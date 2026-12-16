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

use core_external\external_api;

/**
 * Tests for category timed roles.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_timedroles\manager
 * @covers     \local_timedroles\notifier
 * @covers     \local_timedroles\observer
 * @covers     \local_timedroles\external\search_users
 */
final class category_test extends \advanced_testcase {
    /** @var \core_course_category */
    protected $category;
    /** @var \stdClass course inside a sub-category */
    protected $course;
    /** @var \stdClass the person covering */
    protected $user;
    /** @var int */
    protected $now;

    /**
     * Category > sub-category > course, and someone to give a role to.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->category = $gen->create_category(['name' => 'Cert III']);
        $sub = $gen->create_category(['parent' => $this->category->id]);
        $this->course = $gen->create_course(['category' => $sub->id]);
        $this->user = $gen->create_user();
        $this->now = time();
    }

    /**
     * Role id by shortname.
     *
     * @param string $shortname
     * @return int
     */
    protected function role(string $shortname): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname]);
    }

    /**
     * Teaching roles are never offered, even when ticked in the setting; oversight roles are.
     */
    public function test_teaching_roles_never_offered(): void {
        $context = \context_coursecat::instance($this->category->id);

        // Defaults: Manager and Course creator.
        $roles = array_keys(manager::assignable_roles($context));
        $this->assertContains($this->role('manager'), $roles);
        $this->assertContains($this->role('coursecreator'), $roles);
        $this->assertNotContains($this->role('editingteacher'), $roles);
        $this->assertNotContains($this->role('teacher'), $roles);
        $this->assertNotContains($this->role('student'), $roles);

        // An admin ticks Teacher and a role copied from it: still not offered.
        $copy = $this->getDataGenerator()->create_role(['shortname' => 'covertutor', 'archetype' => 'editingteacher']);
        set_role_contextlevels($copy, [CONTEXT_COURSECAT, CONTEXT_COURSE]);
        $ticked = [$this->role('editingteacher'), $copy, $this->role('manager')];
        set_config('categoryroles', implode(',', $ticked), 'local_timedroles');
        $roles = array_keys(manager::assignable_roles($context));
        $this->assertEquals([$this->role('manager')], $roles);

        // A custom oversight role with no archetype can be allowed.
        $lead = $this->getDataGenerator()->create_role(['shortname' => 'programlead', 'archetype' => '']);
        set_role_contextlevels($lead, [CONTEXT_COURSECAT]);
        set_config('categoryroles', (string) $lead, 'local_timedroles');
        $this->assertEquals([$lead], array_keys(manager::assignable_roles($context)));
    }

    /**
     * Giving a teaching role at category level is refused, with a clear message.
     */
    public function test_teaching_role_refused(): void {
        set_config('categoryroles', (string) $this->role('editingteacher'), 'local_timedroles');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorcategoryteachingrole', 'local_timedroles'));
        manager::create_in_category(
            $this->category->id,
            $this->user->id,
            $this->role('editingteacher'),
            $this->now - 10,
            $this->now + 3600
        );
    }

    /**
     * Course-level timed roles can still use teaching roles.
     */
    public function test_course_teaching_roles_unaffected(): void {
        $this->getDataGenerator()->enrol_user($this->user->id, $this->course->id, 'student');
        $id = manager::create($this->course->id, $this->user->id, $this->role('teacher'), $this->now - 10, $this->now + 3600);
        $this->assertNotEmpty($id);
    }

    /**
     * The role applies in courses inside the category (and its sub-categories) and goes at expiry.
     */
    public function test_role_applies_to_courses_inside_and_expires(): void {
        global $DB;
        $coursecontext = \context_course::instance($this->course->id);
        $this->assertFalse(has_capability('moodle/course:update', $coursecontext, $this->user));

        $id = manager::create_in_category(
            $this->category->id,
            $this->user->id,
            $this->role('manager'),
            $this->now - 10,
            $this->now + 3600,
            'Covering program manager'
        );
        $record = $DB->get_record('local_timedroles', ['id' => $id]);
        $this->assertEquals(0, $record->courseid);
        $this->assertEquals(\context_coursecat::instance($this->category->id)->id, $record->contextid);
        $this->assertEquals(manager::STATUS_ACTIVE, $record->status);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertTrue(has_capability('moodle/course:update', $coursecontext, $this->user));

        manager::process_due($this->now + 3601);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(has_capability('moodle/course:update', $coursecontext, $this->user));
        $this->assertEquals(manager::STATUS_EXPIRED, $DB->get_field('local_timedroles', 'status', ['id' => $id]));
    }

    /**
     * Notifications name the category, and events link to the category page.
     */
    public function test_notifications_and_events(): void {
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        manager::create_in_category(
            $this->category->id,
            $this->user->id,
            $this->role('manager'),
            $this->now - 10,
            $this->now + 3600
        );

        $sent = $messages->get_messages();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('the Cert III category', $sent[0]->subject);

        $started = array_values(array_filter(
            $events->get_events(),
            fn($e) => $e instanceof event\timed_role_started
        ))[0];
        $this->assertStringContainsString('/local/timedroles/category.php', $started->get_url()->out(false));
        $this->assertStringContainsString("the category with id '{$this->category->id}'", $started->get_description());
    }

    /**
     * Someone with category rights can manage; someone with only course rights can't.
     */
    public function test_permissions(): void {
        $gen = $this->getDataGenerator();
        $context = \context_coursecat::instance($this->category->id);
        $catmanager = $gen->create_user();
        $gen->role_assign($this->role('manager'), $catmanager->id, $context->id);
        $teacher = $gen->create_and_enrol($this->course, 'editingteacher');

        $this->setUser($catmanager);
        $this->assertTrue(manager::can_manage($this->user->id, $this->role('manager'), $context));
        $this->assertFalse(manager::can_manage($this->user->id, $this->role('editingteacher'), $context));

        $this->setUser($teacher);
        $this->assertFalse(manager::can_manage($this->user->id, $this->role('manager'), $context));
    }

    /**
     * A role taken off the setting later can still be ended.
     */
    public function test_existing_can_be_ended_after_setting_change(): void {
        global $DB;
        $context = \context_coursecat::instance($this->category->id);
        $id = manager::create_in_category(
            $this->category->id,
            $this->user->id,
            $this->role('coursecreator'),
            $this->now - 10,
            $this->now + 3600
        );
        set_config('categoryroles', (string) $this->role('manager'), 'local_timedroles');
        manager::revoke($id, $context->id);
        $this->assertEquals(manager::STATUS_REVOKED, $DB->get_field('local_timedroles', 'status', ['id' => $id]));
    }

    /**
     * Deleting the category removes its timed roles.
     */
    public function test_category_deleted(): void {
        global $DB;
        $id = manager::create_in_category(
            $this->category->id,
            $this->user->id,
            $this->role('manager'),
            $this->now - 10,
            $this->now + 3600
        );
        \core_course_category::get($this->category->id)->delete_full(false);
        $this->assertFalse($DB->record_exists('local_timedroles', ['id' => $id]));
    }

    /**
     * The user search finds people for someone who can manage the category, and refuses others.
     */
    public function test_search_users(): void {
        $gen = $this->getDataGenerator();
        $gen->create_user(['firstname' => 'Morgan', 'lastname' => 'Findme']);
        $context = \context_coursecat::instance($this->category->id);

        $result = external_api::clean_returnvalue(
            external\search_users::execute_returns(),
            external\search_users::execute($context->id, 'Findme')
        );
        $this->assertCount(1, $result);
        $this->assertStringContainsString('Morgan Findme', $result[0]['label']);

        // Too short.
        $this->assertEquals([], external\search_users::execute($context->id, 'F'));

        // Someone without rights in the category.
        $this->setUser($gen->create_user());
        $this->expectException(\required_capability_exception::class);
        external\search_users::execute($context->id, 'Findme');
    }
}
