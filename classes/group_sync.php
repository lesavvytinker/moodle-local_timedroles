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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/group/lib.php');

/**
 * Timed groups: puts the holder of a timed role into chosen groups (or all the groups in chosen
 * groupings) while the timed role is active, and takes them out again when it ends.
 *
 * Memberships are added with component 'local_timedroles' and itemid = timed role id, so:
 * - nobody can remove them by hand in the Groups page while the cover is running;
 * - we only ever remove memberships we added. If the user was already in a group, they are left
 *   in it afterwards.
 *
 * Everything goes through sync(), which works out which groups the user should be in for a timed
 * role right now and fixes up the difference. It is called when a timed role starts, ends or is
 * changed, and when a grouping it uses changes.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_sync {
    /** @var string Table holding the chosen groups and groupings. */
    public const TABLE = 'local_timedroles_groups';

    /**
     * The groups and groupings chosen for a timed role.
     *
     * @param int $timedroleid
     * @return array [int[] groupids, int[] groupingids]
     */
    public static function get_selection(int $timedroleid): array {
        global $DB;
        $groupids = [];
        $groupingids = [];
        foreach ($DB->get_records(self::TABLE, ['timedroleid' => $timedroleid]) as $row) {
            if ($row->groupid) {
                $groupids[] = (int) $row->groupid;
            }
            if ($row->groupingid) {
                $groupingids[] = (int) $row->groupingid;
            }
        }
        sort($groupids);
        sort($groupingids);
        return [$groupids, $groupingids];
    }

    /**
     * Replace the groups and groupings chosen for a timed role. Does not sync memberships.
     *
     * Ids that don't belong to the course are dropped.
     *
     * @param \stdClass $record timed role record
     * @param int[] $groupids
     * @param int[] $groupingids
     * @return bool whether the selection changed
     */
    public static function save_selection(\stdClass $record, array $groupids, array $groupingids): bool {
        global $DB;
        $groupids = self::filter_ids('groups', (int) $record->courseid, $groupids);
        $groupingids = self::filter_ids('groupings', (int) $record->courseid, $groupingids);
        if ([$groupids, $groupingids] === self::get_selection((int) $record->id)) {
            return false;
        }

        $DB->delete_records(self::TABLE, ['timedroleid' => $record->id]);
        foreach ($groupids as $groupid) {
            $DB->insert_record(self::TABLE, ['timedroleid' => $record->id, 'groupid' => $groupid, 'groupingid' => 0]);
        }
        foreach ($groupingids as $groupingid) {
            $DB->insert_record(self::TABLE, ['timedroleid' => $record->id, 'groupid' => 0, 'groupingid' => $groupingid]);
        }
        return true;
    }

    /**
     * Keep only ids of groups or groupings in the given course, sorted and unique.
     *
     * @param string $table 'groups' or 'groupings'
     * @param int $courseid
     * @param int[] $ids
     * @return int[]
     */
    protected static function filter_ids(string $table, int $courseid, array $ids): array {
        global $DB;
        $ids = array_filter(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['courseid'] = $courseid;
        $valid = $DB->get_fieldset_select($table, 'id', "courseid = :courseid AND id $insql", $params);
        $valid = array_map('intval', $valid);
        sort($valid);
        return $valid;
    }

    /**
     * The groups the user should be in because of this timed role right now.
     *
     * Empty unless the timed role is active. Groupings are expanded to their current groups.
     *
     * @param \stdClass $record timed role record
     * @return int[]
     */
    public static function wanted_groupids(\stdClass $record): array {
        global $DB;
        if ((int) $record->status !== manager::STATUS_ACTIVE) {
            return [];
        }
        [$groupids, $groupingids] = self::get_selection((int) $record->id);
        if ($groupingids) {
            [$insql, $params] = $DB->get_in_or_equal($groupingids, SQL_PARAMS_NAMED);
            $ingroupings = $DB->get_fieldset_select('groupings_groups', 'groupid', "groupingid $insql", $params);
            $groupids = array_merge($groupids, array_map('intval', $ingroupings));
        }
        $groupids = array_values(array_unique($groupids));
        sort($groupids);
        return $groupids;
    }

    /**
     * Bring the user's group memberships for this timed role in line with what it should be now.
     *
     * Adds memberships for wanted groups the user isn't in, and removes memberships this timed
     * role added that are no longer wanted. If another active timed role of the same user still
     * wants that group, the membership is handed over to it instead of being removed.
     *
     * @param \stdClass $record timed role record
     */
    public static function sync(\stdClass $record): void {
        global $DB;
        $userid = (int) $record->userid;
        $wanted = self::wanted_groupids($record);

        foreach ($wanted as $groupid) {
            if (!groups_is_member($groupid, $userid)) {
                groups_add_member($groupid, $userid, manager::COMPONENT, (int) $record->id);
            }
        }

        $ours = $DB->get_records('groups_members', [
            'userid' => $userid,
            'component' => manager::COMPONENT,
            'itemid' => $record->id,
        ]);
        foreach ($ours as $member) {
            $groupid = (int) $member->groupid;
            if (in_array($groupid, $wanted, true)) {
                continue;
            }
            $other = self::other_record_wanting($record, $groupid);
            if ($other) {
                $DB->set_field('groups_members', 'itemid', $other, ['id' => $member->id]);
            } else {
                groups_remove_member($groupid, $userid);
            }
        }
    }

    /**
     * Another active timed role of the same user in the same course that wants this group.
     *
     * @param \stdClass $record
     * @param int $groupid
     * @return int|null its id
     */
    protected static function other_record_wanting(\stdClass $record, int $groupid): ?int {
        global $DB;
        $others = $DB->get_records_select(
            'local_timedroles',
            'courseid = :courseid AND userid = :userid AND status = :active AND id <> :id',
            [
                'courseid' => $record->courseid,
                'userid' => $record->userid,
                'active' => manager::STATUS_ACTIVE,
                'id' => $record->id,
            ]
        );
        foreach ($others as $other) {
            if (in_array($groupid, self::wanted_groupids($other), true)) {
                return (int) $other->id;
            }
        }
        return null;
    }

    /**
     * Re-sync every active timed role that uses one of these groupings.
     *
     * @param int[] $groupingids
     */
    public static function sync_by_groupings(array $groupingids): void {
        global $DB;
        if (!$groupingids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($groupingids, SQL_PARAMS_NAMED);
        $params['active'] = manager::STATUS_ACTIVE;
        $sql = "SELECT DISTINCT tr.*
                  FROM {local_timedroles} tr
                  JOIN {" . self::TABLE . "} g ON g.timedroleid = tr.id
                 WHERE tr.status = :active AND g.groupingid $insql";
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            self::sync($record);
        }
    }

    /**
     * Group and grouping names for showing in the list of timed roles.
     *
     * @param int[] $timedroleids
     * @return array timedroleid => string[] names (groupings first, labelled as such)
     */
    public static function get_names(array $timedroleids): array {
        global $DB;
        if (!$timedroleids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($timedroleids, SQL_PARAMS_NAMED);
        $sql = "SELECT s.id, s.timedroleid, s.groupid, s.groupingid, g.name AS groupname, gg.name AS groupingname
                  FROM {" . self::TABLE . "} s
             LEFT JOIN {groups} g ON g.id = s.groupid
             LEFT JOIN {groupings} gg ON gg.id = s.groupingid
                 WHERE s.timedroleid $insql
              ORDER BY s.groupingid DESC, gg.name, g.name";
        $names = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            if ($row->groupingid && $row->groupingname !== null) {
                $names[$row->timedroleid][] = get_string(
                    'groupinglabel',
                    'local_timedroles',
                    format_string($row->groupingname)
                );
            } else if ($row->groupid && $row->groupname !== null) {
                $names[$row->timedroleid][] = format_string($row->groupname);
            }
        }
        return $names;
    }

    /**
     * Take a timed role's group memberships away and forget its selection. Used when deleting.
     *
     * @param \stdClass $record
     */
    public static function delete_for_record(\stdClass $record): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['timedroleid' => $record->id]);
        $copy = clone $record;
        $copy->status = manager::STATUS_EXPIRED;
        self::sync($copy);
    }
}
