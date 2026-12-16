<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_timedroles;

/**
 * Creates, activates and ends timed role assignments.
 *
 * Roles are assigned with component 'local_timedroles' and itemid = record id, so each timed
 * assignment is its own role_assignments row. Removing it never touches the user's normal
 * (manual or enrolment-owned) role assignments, even for the same role.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var int Waiting for its start time. */
    public const STATUS_SCHEDULED = 0;
    /** @var int Role currently assigned. */
    public const STATUS_ACTIVE = 1;
    /** @var int Ended automatically at timeend. */
    public const STATUS_EXPIRED = 2;
    /** @var int Ended early by a teacher/manager. */
    public const STATUS_REVOKED = 3;

    /** @var string Component used for role assignments. */
    public const COMPONENT = 'local_timedroles';

    /**
     * @var string[] Role archetypes that can never be given at category level. A category role
     * gives permissions but not enrolment, so teaching and learning roles don't work there: the
     * person wouldn't show as a teacher, couldn't be in groups and wouldn't get notifications.
     * Use course-level timed roles for teaching cover instead.
     */
    public const CATEGORY_BLOCKED_ARCHETYPES = ['editingteacher', 'teacher', 'student', 'guest', 'user', 'frontpage'];

    /** @var string[] Default shortnames for the "roles that can be given at category level" setting. */
    public const CATEGORY_DEFAULT_ROLES = ['manager', 'coursecreator'];

    /**
     * The groups the current user is limited to in a course, or null if they can see everyone.
     *
     * Only applies in separate groups mode without moodle/site:accessallgroups. An empty array
     * means the user can't see anyone.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return int[]|null
     */
    public static function visible_groupids(\stdClass $course, \context_course $context): ?array {
        global $USER;
        if (
            (int) groups_get_course_groupmode($course) !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return null;
        }
        $groups = groups_get_all_groups($course->id, $USER->id, $course->defaultgroupingid, 'g.id');
        return array_map('intval', array_keys($groups));
    }

    /**
     * Whether the current user can see a user in this course, given separate groups.
     *
     * @param int $userid
     * @param \stdClass $course
     * @param \context_course $context
     * @return bool
     */
    public static function can_see_user(int $userid, \stdClass $course, \context_course $context): bool {
        global $DB;
        $groupids = self::visible_groupids($course, $context);
        if ($groupids === null) {
            return true;
        }
        if (!$groupids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        return $DB->record_exists_select('groups_members', "userid = :userid AND groupid $insql", $params);
    }

    /**
     * Whether a role is a teaching or learning role (or based on one), so can't be used at category level.
     *
     * @param int $roleid
     * @return bool
     */
    public static function is_teaching_role(int $roleid): bool {
        global $DB;
        $archetype = $DB->get_field('role', 'archetype', ['id' => $roleid]);
        return $archetype === false || in_array($archetype, self::CATEGORY_BLOCKED_ARCHETYPES, true);
    }

    /**
     * The roles allowed at category level by the site setting, never including teaching roles.
     *
     * @return int[]
     */
    public static function category_allowed_roleids(): array {
        global $DB;
        $config = get_config('local_timedroles', 'categoryroles');
        if ($config === false) {
            // Setting never saved yet: use the defaults.
            [$insql, $params] = $DB->get_in_or_equal(self::CATEGORY_DEFAULT_ROLES);
            $roleids = $DB->get_fieldset_select('role', 'id', "shortname $insql", $params);
        } else {
            $roleids = array_filter(explode(',', $config));
        }
        $roleids = array_map('intval', $roleids);
        return array_values(array_filter($roleids, fn($id) => !self::is_teaching_role($id)));
    }

    /**
     * Roles the current user may give with a timed role in this context.
     *
     * In a course: the roles they may assign there. In a category: only roles the site allows at
     * category level, that Moodle allows in categories, and that they may assign there.
     *
     * @param \context $context course or category context
     * @return array roleid => name
     */
    public static function assignable_roles(\context $context): array {
        $roles = get_assignable_roles($context, ROLENAME_ALIAS);
        if ($context->contextlevel == CONTEXT_COURSECAT) {
            $allowed = self::category_allowed_roleids();
            $roles = array_filter($roles, fn($id) => in_array((int) $id, $allowed, true), ARRAY_FILTER_USE_KEY);
        }
        return $roles;
    }

    /**
     * Whether the current user may set up, change or end a timed role of this role for this user.
     *
     * They need the plugin and role-assign capabilities and the role must be one they may give
     * here (see assignable_roles()). In a course in separate groups mode the user must also be in
     * one of their groups.
     *
     * @param int $userid the user holding (or getting) the timed role
     * @param int $roleid
     * @param \context $context course or category context
     * @param bool $existing true for changing or ending a timed role that already exists. In a
     *     category, it can then still be changed or ended after an admin takes its role off the
     *     category roles setting.
     * @return bool
     */
    public static function can_manage(int $userid, int $roleid, \context $context, bool $existing = false): bool {
        if (!in_array((int) $context->contextlevel, [CONTEXT_COURSE, CONTEXT_COURSECAT], true)) {
            return false;
        }
        if (!has_all_capabilities(['local/timedroles:manage', 'moodle/role:assign'], $context)) {
            return false;
        }
        $roles = $existing ? get_assignable_roles($context) : self::assignable_roles($context);
        if (!array_key_exists($roleid, $roles)) {
            return false;
        }
        if ($context->contextlevel == CONTEXT_COURSECAT) {
            return true;
        }
        return self::can_see_user($userid, get_course($context->instanceid), $context);
    }

    /**
     * Throw if the current user may not manage this timed role.
     *
     * @param int $userid
     * @param int $roleid
     * @param \context $context course or category context
     * @param bool $existing see can_manage()
     */
    public static function require_can_manage(int $userid, int $roleid, \context $context, bool $existing = false): void {
        if (!$existing && $context->contextlevel == CONTEXT_COURSECAT && self::is_teaching_role($roleid)) {
            throw new \moodle_exception('errorcategoryteachingrole', 'local_timedroles');
        }
        if (!self::can_manage($userid, $roleid, $context, $existing)) {
            throw new \required_capability_exception($context, 'moodle/role:assign', 'nopermissions', '');
        }
    }

    /**
     * The groups and groupings the current user may put someone in with a timed role.
     *
     * Needs moodle/course:managegroups. Someone limited to their own groups (separate groups mode,
     * no access to all groups) can only pick their own groups, and no groupings.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return array [groupid => name, groupingid => name]; both empty if they can't use timed groups
     */
    public static function assignable_groups(\stdClass $course, \context_course $context): array {
        if (!has_capability('moodle/course:managegroups', $context)) {
            return [[], []];
        }
        $limited = self::visible_groupids($course, $context);
        $groups = [];
        foreach (groups_get_all_groups($course->id, 0, 0, 'g.id, g.name') as $g) {
            if ($limited === null || in_array((int) $g->id, $limited, true)) {
                $groups[(int) $g->id] = format_string($g->name, true, ['context' => $context]);
            }
        }
        $groupings = [];
        if ($limited === null) {
            foreach (groups_get_all_groupings($course->id) as $gg) {
                $groupings[(int) $gg->id] = format_string($gg->name, true, ['context' => $context]);
            }
        }
        return [$groups, $groupings];
    }

    /**
     * Check a requested group selection against what the current user may choose.
     *
     * Anything already chosen that this user can't see or choose (e.g. set up by an admin) is kept.
     *
     * @param \context_course $context
     * @param int[] $groupids requested
     * @param int[] $groupingids requested
     * @param int $timedroleid existing record, or 0 for a new one
     * @return array [int[] groupids, int[] groupingids] to save
     */
    protected static function check_group_selection(
        \context_course $context,
        array $groupids,
        array $groupingids,
        int $timedroleid = 0
    ): array {
        [$allowedgroups, $allowedgroupings] = self::assignable_groups(get_course($context->instanceid), $context);
        [$oldgroups, $oldgroupings] = $timedroleid ? group_sync::get_selection($timedroleid) : [[], []];

        $merge = function (array $requested, array $old, array $allowed): array {
            $requested = array_map('intval', $requested);
            foreach ($requested as $id) {
                if (!isset($allowed[$id]) && !in_array($id, $old, true)) {
                    throw new \required_capability_exception(
                        \context_system::instance(),
                        'moodle/course:managegroups',
                        'nopermissions',
                        ''
                    );
                }
            }
            // Keep what was already chosen that this user isn't allowed to change.
            $keep = array_filter($old, fn($id) => !isset($allowed[$id]));
            return array_values(array_unique(array_merge($requested, $keep)));
        };
        return [
            $merge($groupids, $oldgroups, $allowedgroups),
            $merge($groupingids, $oldgroupings, $allowedgroupings),
        ];
    }

    /**
     * Create a timed role assignment. Activates immediately if the start time has passed.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $roleid
     * @param int $timestart
     * @param int $timeend
     * @param string $note
     * @param int[] $groupids groups to put the user in while the role is active
     * @param int[] $groupingids groupings (all their groups) to put the user in while the role is active
     * @return int new record id
     */
    public static function create(
        int $courseid,
        int $userid,
        int $roleid,
        int $timestart,
        int $timeend,
        string $note = '',
        array $groupids = [],
        array $groupingids = []
    ): int {
        $context = \context_course::instance($courseid);
        return self::create_in_context($context, $userid, $roleid, $timestart, $timeend, $note, $groupids, $groupingids);
    }

    /**
     * Create a timed role assignment in a course category (and so in every course and
     * sub-category inside it). Only for oversight roles: teaching roles are refused.
     *
     * @param int $categoryid
     * @param int $userid
     * @param int $roleid
     * @param int $timestart
     * @param int $timeend
     * @param string $note
     * @return int new record id
     */
    public static function create_in_category(
        int $categoryid,
        int $userid,
        int $roleid,
        int $timestart,
        int $timeend,
        string $note = ''
    ): int {
        $context = \context_coursecat::instance($categoryid);
        return self::create_in_context($context, $userid, $roleid, $timestart, $timeend, $note);
    }

    /**
     * Create a timed role assignment in a course or category context.
     *
     * @param \context $context
     * @param int $userid
     * @param int $roleid
     * @param int $timestart
     * @param int $timeend
     * @param string $note
     * @param int[] $groupids courses only
     * @param int[] $groupingids courses only
     * @return int new record id
     */
    protected static function create_in_context(
        \context $context,
        int $userid,
        int $roleid,
        int $timestart,
        int $timeend,
        string $note = '',
        array $groupids = [],
        array $groupingids = []
    ): int {
        global $DB, $USER;

        if ($timeend <= $timestart) {
            throw new \coding_exception('timeend must be after timestart');
        }
        $holder = \core_user::get_user($userid);
        if (!$holder || $holder->deleted || isguestuser($holder)) {
            throw new \moodle_exception('invaliduser');
        }
        self::require_can_manage($userid, $roleid, $context);
        $iscourse = $context->contextlevel == CONTEXT_COURSE;
        if (!$iscourse) {
            $groupids = [];
            $groupingids = [];
        } else if ($groupids || $groupingids) {
            [$groupids, $groupingids] = self::check_group_selection($context, $groupids, $groupingids);
        }
        $now = time();

        $record = (object) [
            'courseid' => $iscourse ? (int) $context->instanceid : 0,
            'contextid' => $context->id,
            'userid' => $userid,
            'roleid' => $roleid,
            'timestart' => $timestart,
            'timeend' => $timeend,
            'status' => self::STATUS_SCHEDULED,
            'note' => \core_text::substr($note, 0, 255),
            'assignedby' => $USER->id ?? 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record->id = $DB->insert_record('local_timedroles', $record);
        group_sync::save_selection($record, $groupids, $groupingids);
        event\timed_role_created::create_from_record($record)->trigger();

        if ($timestart <= $now && $timeend > $now) {
            self::activate($record);
        }
        return $record->id;
    }

    /**
     * Assign the role for a scheduled record.
     *
     * @param \stdClass $record
     */
    public static function activate(\stdClass $record): void {
        global $DB;
        role_assign($record->roleid, $record->userid, $record->contextid, self::COMPONENT, $record->id);
        $record->status = self::STATUS_ACTIVE;
        $record->timemodified = time();
        $DB->update_record('local_timedroles', (object) [
            'id' => $record->id,
            'status' => $record->status,
            'timemodified' => $record->timemodified,
        ]);
        group_sync::sync($record);
        event\timed_role_started::create_from_record($record)->trigger();
        self::notify(fn() => notifier::role_started($record));
    }

    /**
     * Run a notification without letting a mail problem stop role processing.
     *
     * @param callable $callback
     */
    protected static function notify(callable $callback): void {
        try {
            $callback();
        } catch (\Throwable $e) {
            debugging('local_timedroles notification failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Remove the role for a record and mark it expired or revoked.
     *
     * @param \stdClass $record
     * @param int $status STATUS_EXPIRED or STATUS_REVOKED
     */
    public static function finish(\stdClass $record, int $status): void {
        global $DB;
        // Only removes the row this plugin created; other assignments of the same role are untouched.
        $wasactive = (int) $record->status === self::STATUS_ACTIVE;
        role_unassign($record->roleid, $record->userid, $record->contextid, self::COMPONENT, $record->id);
        $record->status = $status;
        $record->timemodified = time();
        $DB->update_record('local_timedroles', (object) [
            'id' => $record->id,
            'status' => $record->status,
            'timemodified' => $record->timemodified,
        ]);
        // Status is no longer active, so this takes away the groups this timed role added.
        group_sync::sync($record);

        $revoked = $status === self::STATUS_REVOKED;
        if ($revoked) {
            event\timed_role_revoked::create_from_record($record)->trigger();
        } else {
            event\timed_role_expired::create_from_record($record)->trigger();
        }
        // Only tell people a role has ended if it was ever actually in place.
        if ($wasactive) {
            self::notify(fn() => notifier::role_ended($record, $revoked));
        }
    }

    /**
     * End a timed role early. Checks the record belongs to the given context.
     *
     * @param int $id
     * @param int $contextid
     */
    public static function revoke(int $id, int $contextid): void {
        global $DB;
        $record = $DB->get_record('local_timedroles', ['id' => $id, 'contextid' => $contextid], '*', MUST_EXIST);
        self::require_can_manage((int) $record->userid, (int) $record->roleid, \context::instance_by_id($contextid), true);
        if (in_array((int) $record->status, [self::STATUS_SCHEDULED, self::STATUS_ACTIVE])) {
            self::finish($record, self::STATUS_REVOKED);
        }
    }

    /**
     * Change the dates or reason of a scheduled or active timed role.
     *
     * The start time can only change while the role is still scheduled. Moving the start time
     * into the past starts the role straight away; moving the end time into the past ends it.
     *
     * @param int $id
     * @param int $contextid the course or category context the record must belong to
     * @param int $timestart ignored once the role has started
     * @param int $timeend
     * @param string $note
     * @param int[]|null $groupids new group selection, or null to leave it as it is
     * @param int[]|null $groupingids new grouping selection, or null to leave it as it is
     */
    public static function update(
        int $id,
        int $contextid,
        int $timestart,
        int $timeend,
        string $note = '',
        ?array $groupids = null,
        ?array $groupingids = null
    ): void {
        global $DB;

        $record = $DB->get_record('local_timedroles', ['id' => $id, 'contextid' => $contextid], '*', MUST_EXIST);
        self::require_can_manage((int) $record->userid, (int) $record->roleid, \context::instance_by_id($contextid), true);
        $status = (int) $record->status;
        if (!in_array($status, [self::STATUS_SCHEDULED, self::STATUS_ACTIVE])) {
            throw new \moodle_exception('errornotchangeable', 'local_timedroles');
        }
        if ($status === self::STATUS_ACTIVE) {
            $timestart = (int) $record->timestart;
        }
        if ($timeend <= $timestart) {
            throw new \coding_exception('timeend must be after timestart');
        }

        $groupschanged = false;
        $iscourse = \context::instance_by_id($contextid)->contextlevel == CONTEXT_COURSE;
        if ($iscourse && ($groupids !== null || $groupingids !== null)) {
            [$oldgroups, $oldgroupings] = group_sync::get_selection((int) $record->id);
            [$groupids, $groupingids] = self::check_group_selection(
                \context::instance_by_id($contextid),
                $groupids ?? $oldgroups,
                $groupingids ?? $oldgroupings,
                (int) $record->id
            );
            $groupschanged = group_sync::save_selection($record, $groupids, $groupingids);
        }

        $old = clone $record;
        $record->timestart = $timestart;
        $record->timeend = $timeend;
        $record->note = \core_text::substr($note, 0, 255);
        $record->timemodified = time();
        $DB->update_record('local_timedroles', $record);

        event\timed_role_updated::create_from_record($record, [
            'oldtimestart' => (int) $old->timestart,
            'oldtimeend' => (int) $old->timeend,
            'groupschanged' => $groupschanged,
        ])->trigger();

        $now = time();
        if ($timeend <= $now) {
            self::finish($record, self::STATUS_EXPIRED);
        } else if ($status === self::STATUS_SCHEDULED && $timestart <= $now) {
            self::activate($record);
        } else if ($status === self::STATUS_ACTIVE) {
            if ($groupschanged) {
                group_sync::sync($record);
            }
            if ((int) $old->timeend !== $timeend) {
                self::notify(fn() => notifier::role_changed($record, $old));
            }
        }
    }

    /**
     * Scheduled task work: start due assignments, end expired ones.
     *
     * @param int|null $now
     * @return array [activated count, expired count]
     */
    public static function process_due(?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $activated = 0;
        $expired = 0;

        // End anything past its end time (active, or scheduled that never started).
        $select = 'status IN (:s1, :s2) AND timeend <= :now';
        $params = ['s1' => self::STATUS_SCHEDULED, 's2' => self::STATUS_ACTIVE, 'now' => $now];
        foreach ($DB->get_records_select('local_timedroles', $select, $params) as $record) {
            self::finish($record, self::STATUS_EXPIRED);
            $expired++;
        }

        // Start scheduled assignments whose start time has arrived.
        $select = 'status = :s AND timestart <= :now AND timeend > :now2';
        $params = ['s' => self::STATUS_SCHEDULED, 'now' => $now, 'now2' => $now];
        foreach ($DB->get_records_select('local_timedroles', $select, $params) as $record) {
            self::activate($record);
            $activated++;
        }

        return [$activated, $expired];
    }

    /**
     * Delete records, removing any role assignments and timed group memberships still in place.
     *
     * @param string $select SQL fragment
     * @param array $params
     */
    public static function delete_records_select(string $select, array $params): void {
        global $DB;
        foreach ($DB->get_records_select('local_timedroles', $select, $params) as $record) {
            if ((int) $record->status === self::STATUS_ACTIVE) {
                role_unassign($record->roleid, $record->userid, $record->contextid, self::COMPONENT, $record->id);
            }
            // Delete one at a time, so group memberships are never handed over to a record that is
            // about to go too.
            $DB->delete_records('local_timedroles', ['id' => $record->id]);
            group_sync::delete_for_record($record);
        }
    }

    /**
     * The groups each user is in right now, for the "Current groups" panel.
     *
     * Someone limited to their own groups (separate groups, no access to all groups) only sees
     * those groups listed.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param int[] $userids
     * @return array userid => list of ['name' => string, 'groupings' => string[], 'until' => string|null]
     *               where 'until' is set when a timed role put them in the group
     */
    public static function get_current_groups(\stdClass $course, \context_course $context, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $limited = self::visible_groupids($course, $context);
        if ($limited === []) {
            return [];
        }

        [$usql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['courseid'] = $course->id;
        $params['component'] = self::COMPONENT;
        $sql = "SELECT gm.id, gm.userid, gm.groupid, g.name, tr.timeend
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
             LEFT JOIN {local_timedroles} tr ON gm.component = :component AND tr.id = gm.itemid
                 WHERE g.courseid = :courseid AND gm.userid $usql
              ORDER BY g.name, g.id";
        $members = $DB->get_records_sql($sql, $params);

        // Which groupings each group is in.
        $groupings = [];
        $sql = "SELECT gg.id, gg.groupid, gp.name
                  FROM {groupings_groups} gg
                  JOIN {groupings} gp ON gp.id = gg.groupingid
                 WHERE gp.courseid = :courseid
              ORDER BY gp.name";
        foreach ($DB->get_records_sql($sql, ['courseid' => $course->id]) as $row) {
            $groupings[(int) $row->groupid][] = format_string($row->name, true, ['context' => $context]);
        }

        $fmt = get_string('strftimedatetimeshort', 'langconfig');
        $plain = fn(string $s): string => html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8');
        $map = [];
        foreach ($members as $m) {
            $groupid = (int) $m->groupid;
            if ($limited !== null && !in_array($groupid, $limited, true)) {
                continue;
            }
            $map[(int) $m->userid][] = [
                'name' => $plain(format_string($m->name, true, ['context' => $context])),
                'groupings' => array_map($plain, $groupings[$groupid] ?? []),
                'until' => $m->timeend ? userdate($m->timeend, $fmt) : null,
            ];
        }
        return $map;
    }

    /**
     * The roles each user currently has in a course, as plain-text labels.
     *
     * Timed roles from this plugin are labelled with their end time; roles inherited from a
     * category or the site are labelled with where they come from.
     *
     * @param \context_course $context
     * @param int[] $userids
     * @return array userid => string[] role labels (users with no roles are left out)
     */
    public static function get_current_roles(\context_course $context, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }

        // Course-level roles plus any inherited from the category or site (e.g. a category manager).
        [$ctxsql, $ctxparams] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'ctx');
        [$usql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT ra.id, ra.userid, ra.roleid, ra.contextid, ra.component, tr.timeend
                  FROM {role_assignments} ra
             LEFT JOIN {local_timedroles} tr ON ra.component = :component AND tr.id = ra.itemid
                 WHERE ra.contextid $ctxsql AND ra.userid $usql
              ORDER BY ra.userid, ra.roleid";
        $params = ['component' => self::COMPONENT] + $ctxparams + $uparams;

        $rolenames = role_get_names($context, ROLENAME_ALIAS, true);
        $fmt = get_string('strftimedatetimeshort', 'langconfig');
        $plain = fn(string $s): string => html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8');
        $map = [];

        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $ra) {
            $name = $plain($rolenames[$ra->roleid] ?? '?');
            if ($ra->component === self::COMPONENT && $ra->timeend) {
                $name = get_string(
                    'rolelabeltimed',
                    'local_timedroles',
                    (object) ['role' => $name, 'timeend' => userdate($ra->timeend, $fmt)]
                );
            } else if ((int) $ra->contextid !== (int) $context->id) {
                $from = \context::instance_by_id($ra->contextid, IGNORE_MISSING);
                $name = get_string(
                    'rolelabelinherited',
                    'local_timedroles',
                    (object) ['role' => $name, 'context' => $from ? $plain($from->get_context_name()) : '?']
                );
            }
            $map[(int) $ra->userid][] = $name;
        }
        $rs->close();

        return array_map(fn($names) => array_values(array_unique($names)), $map);
    }

    /**
     * Status label.
     *
     * @param int $status
     * @return string
     */
    public static function status_name(int $status): string {
        $map = [
            self::STATUS_SCHEDULED => 'statusscheduled',
            self::STATUS_ACTIVE => 'statusactive',
            self::STATUS_EXPIRED => 'statusexpired',
            self::STATUS_REVOKED => 'statusrevoked',
        ];
        return get_string($map[$status] ?? 'statusexpired', 'local_timedroles');
    }
}
