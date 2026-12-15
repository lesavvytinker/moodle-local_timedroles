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
 * Tests for timed groups and groupings.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_timedroles\group_sync
 * @covers     \local_timedroles\observer
 */
final class group_sync_test extends \advanced_testcase {
    /** @var \stdClass */
    protected $course;
    /** @var \stdClass the person covering */
    protected $user;
    /** @var int non-editing teacher role id */
    protected $roleid;
    /** @var int */
    protected $now;

    /**
     * Course with a covering user enrolled as a student.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $this->user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $this->now = time();
    }

    /**
     * Make a group in the test course.
     *
     * @param string $name
     * @return int
     */
    protected function group(string $name): int {
        return (int) $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => $name])->id;
    }

    /**
     * Make a grouping holding the given groups.
     *
     * @param int[] $groupids
     * @return int
     */
    protected function grouping(array $groupids): int {
        $gg = $this->getDataGenerator()->create_grouping(['courseid' => $this->course->id]);
        foreach ($groupids as $groupid) {
            groups_assign_grouping($gg->id, $groupid);
        }
        return (int) $gg->id;
    }

    /**
     * Groups start and end with the timed role, and are locked while it runs.
     */
    public function test_groups_follow_the_timed_role(): void {
        $a = $this->group('A');
        $b = $this->group('B');
        $id = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now + 60, $this->now + 3600, '', [$a]);

        // Not started yet.
        $this->assertFalse(groups_is_member($a, $this->user->id));

        manager::process_due($this->now + 61);
        $this->assertTrue(groups_is_member($a, $this->user->id));
        $this->assertFalse(groups_is_member($b, $this->user->id));
        // Can't be removed by hand while covering.
        $this->assertFalse(groups_remove_member_allowed($a, $this->user->id));

        manager::process_due($this->now + 3601);
        $this->assertFalse(groups_is_member($a, $this->user->id));
        $this->assertEquals([[$a], []], group_sync::get_selection($id));
    }

    /**
     * A group the user was already in is left alone when the cover ends.
     */
    public function test_existing_membership_kept(): void {
        $a = $this->group('A');
        $b = $this->group('B');
        groups_add_member($a, $this->user->id);

        manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$a, $b]);
        $this->assertTrue(groups_is_member($b, $this->user->id));

        manager::process_due($this->now + 3601);
        $this->assertTrue(groups_is_member($a, $this->user->id));
        $this->assertFalse(groups_is_member($b, $this->user->id));
    }

    /**
     * Ending the timed role early takes the groups away too.
     */
    public function test_revoke_removes_groups(): void {
        $a = $this->group('A');
        $id = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$a]);
        $this->assertTrue(groups_is_member($a, $this->user->id));

        manager::revoke($id, \context_course::instance($this->course->id)->id);
        $this->assertFalse(groups_is_member($a, $this->user->id));
    }

    /**
     * Groupings are expanded, and follow groups being added to or taken out of the grouping.
     */
    public function test_grouping_follows_changes(): void {
        $a = $this->group('A');
        $b = $this->group('B');
        $c = $this->group('C');
        $gg = $this->grouping([$a, $b]);

        manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [], [$gg]);
        $this->assertTrue(groups_is_member($a, $this->user->id));
        $this->assertTrue(groups_is_member($b, $this->user->id));
        $this->assertFalse(groups_is_member($c, $this->user->id));

        // Mid-cover changes to the grouping.
        groups_assign_grouping($gg, $c);
        $this->assertTrue(groups_is_member($c, $this->user->id));
        groups_unassign_grouping($gg, $a);
        $this->assertFalse(groups_is_member($a, $this->user->id));

        // Grouping deleted: groups that came only from it go.
        groups_delete_grouping($gg);
        $this->assertFalse(groups_is_member($b, $this->user->id));
        $this->assertFalse(groups_is_member($c, $this->user->id));
    }

    /**
     * Two overlapping covers wanting the same group: the first ending doesn't pull the user out.
     */
    public function test_overlapping_covers_hand_over(): void {
        global $DB;
        $a = $this->group('A');
        $first = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 600, '', [$a]);
        $second = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$a]);

        manager::process_due($this->now + 601);
        $this->assertTrue(groups_is_member($a, $this->user->id));
        $member = $DB->get_record('groups_members', ['groupid' => $a, 'userid' => $this->user->id]);
        $this->assertEquals(manager::COMPONENT, $member->component);
        $this->assertEquals($second, $member->itemid);

        manager::process_due($this->now + 3601);
        $this->assertFalse(groups_is_member($a, $this->user->id));
        $this->assertNotEquals($first, $second);
    }

    /**
     * Changing the groups of a running cover adds and removes straight away.
     */
    public function test_update_changes_groups(): void {
        $a = $this->group('A');
        $b = $this->group('B');
        $context = \context_course::instance($this->course->id);
        $id = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$a]);

        manager::update($id, $context->id, $this->now - 10, $this->now + 3600, '', [$b], []);
        $this->assertFalse(groups_is_member($a, $this->user->id));
        $this->assertTrue(groups_is_member($b, $this->user->id));

        // Null leaves the groups as they are.
        manager::update($id, $context->id, $this->now - 10, $this->now + 7200, 'Extended');
        $this->assertTrue(groups_is_member($b, $this->user->id));
        $this->assertEquals([[$b], []], group_sync::get_selection($id));
    }

    /**
     * Groups from another course are refused.
     */
    public function test_other_course_groups_refused(): void {
        $other = $this->getDataGenerator()->create_course();
        $foreign = (int) $this->getDataGenerator()->create_group(['courseid' => $other->id])->id;
        $this->expectException(\required_capability_exception::class);
        manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$foreign]);
    }

    /**
     * A teacher limited to their own groups can't put someone in other groups.
     */
    public function test_limited_teacher_cannot_pick_other_groups(): void {
        global $DB;
        $a = $this->group('A');
        $b = $this->group('B');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        groups_add_member($a, $teacher->id);
        groups_add_member($a, $this->user->id);

        // Editing teacher, but without access to all groups in this course.
        $context = \context_course::instance($this->course->id);
        $editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $editingteacher, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);

        [$groups, $groupings] = manager::assignable_groups(get_course($this->course->id), $context);
        $this->assertEquals([$a], array_keys($groups));
        $this->assertEquals([], $groupings);

        $this->expectException(\required_capability_exception::class);
        manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$b]);
    }

    /**
     * Deleting a group or the course tidies up.
     */
    public function test_cleanup(): void {
        global $DB;
        $a = $this->group('A');
        $id = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$a]);
        groups_delete_group($a);
        $this->assertFalse($DB->record_exists(group_sync::TABLE, ['timedroleid' => $id]));

        $b = $this->group('B');
        $id2 = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$b]);
        delete_course($this->course, false);
        $this->assertFalse($DB->record_exists(group_sync::TABLE, ['timedroleid' => $id2]));
        $this->assertFalse($DB->record_exists('local_timedroles', ['id' => $id2]));
    }

    /**
     * The "Current groups" panel data: groups, their groupings, and which are timed.
     *
     * @covers \local_timedroles\manager::get_current_groups
     */
    public function test_get_current_groups(): void {
        $a = $this->group('Alpha');
        $b = $this->group('Bravo');
        $gg = $this->grouping([$a]);
        groups_add_member($a, $this->user->id);
        $id = manager::create($this->course->id, $this->user->id, $this->roleid, $this->now - 10, $this->now + 3600, '', [$b]);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $course = get_course($this->course->id);
        $context = \context_course::instance($this->course->id);
        $map = manager::get_current_groups($course, $context, [$this->user->id, $other->id]);

        $this->assertArrayNotHasKey($other->id, $map);
        $this->assertCount(2, $map[$this->user->id]);
        [$first, $second] = $map[$this->user->id];
        $this->assertEquals('Alpha', $first['name']);
        $this->assertCount(1, $first['groupings']);
        $this->assertNull($first['until']);
        $this->assertEquals('Bravo', $second['name']);
        $this->assertEquals([], $second['groupings']);
        $this->assertNotNull($second['until']);
        $this->assertNotEmpty($id);
    }
}
