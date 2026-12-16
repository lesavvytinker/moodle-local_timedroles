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
 * Event observers that keep the tables tidy, and keep timed group memberships up to date when
 * groups and groupings change.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Remove records for a deleted course.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        manager::delete_records_select('courseid = :courseid', ['courseid' => $event->objectid]);
    }

    /**
     * Remove category-level timed roles for a deleted category. (Its courses, if deleted too,
     * fire course_deleted themselves.)
     *
     * @param \core\event\course_category_deleted $event
     */
    public static function course_category_deleted(\core\event\course_category_deleted $event): void {
        manager::delete_records_select('contextid = :contextid', ['contextid' => $event->contextid]);
    }

    /**
     * Remove records for a deleted role.
     *
     * @param \core\event\role_deleted $event
     */
    public static function role_deleted(\core\event\role_deleted $event): void {
        manager::delete_records_select('roleid = :roleid', ['roleid' => $event->objectid]);
    }

    /**
     * Remove records for a deleted user and anonymise ones they set up.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        manager::delete_records_select('userid = :userid', ['userid' => $event->objectid]);
        $DB->set_field('local_timedroles', 'assignedby', 0, ['assignedby' => $event->objectid]);
        $DB->delete_records('local_timedroles_pause', ['userid' => $event->objectid]);
        $DB->set_field('local_timedroles_pause', 'createdby', 0, ['createdby' => $event->objectid]);
    }

    /**
     * A group was deleted: forget it. Core has already removed its members.
     *
     * @param \core\event\group_deleted $event
     */
    public static function group_deleted(\core\event\group_deleted $event): void {
        global $DB;
        $DB->delete_records(group_sync::TABLE, ['groupid' => $event->objectid]);
    }

    /**
     * A grouping was deleted: forget it, and take people out of groups they were only in because
     * of it.
     *
     * @param \core\event\grouping_deleted $event
     */
    public static function grouping_deleted(\core\event\grouping_deleted $event): void {
        global $DB;
        $timedroleids = $DB->get_fieldset_select(
            group_sync::TABLE,
            'timedroleid',
            'groupingid = :groupingid',
            ['groupingid' => $event->objectid]
        );
        $DB->delete_records(group_sync::TABLE, ['groupingid' => $event->objectid]);
        if (!$timedroleids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($timedroleids), SQL_PARAMS_NAMED);
        $params['active'] = manager::STATUS_ACTIVE;
        foreach ($DB->get_records_select('local_timedroles', "status = :active AND id $insql", $params) as $record) {
            group_sync::sync($record);
        }
    }

    /**
     * A group was added to or taken out of a grouping: people covering that grouping join or leave it.
     *
     * @param \core\event\base $event grouping_group_assigned or grouping_group_unassigned
     */
    public static function grouping_changed(\core\event\base $event): void {
        group_sync::sync_by_groupings([(int) $event->objectid]);
    }
}
