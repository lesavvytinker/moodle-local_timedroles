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

/**
 * Library callbacks.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds a "Pause notifications" link to the user's Preferences page (under Miscellaneous).
 *
 * @param navigation_node $navigation
 * @param stdClass $user
 * @param context_user $usercontext
 * @param stdClass $course
 * @param context_course $coursecontext
 */
function local_timedroles_extend_navigation_user_settings(
    navigation_node $navigation,
    stdClass $user,
    context_user $usercontext,
    stdClass $course,
    context_course $coursecontext
): void {
    global $USER;
    if (isguestuser($user) || !empty($user->deleted)) {
        return;
    }
    $capability = ($user->id == $USER->id) ? 'local/timedroles:pauseown' : 'local/timedroles:pauseothers';
    if (!has_capability($capability, $usercontext)) {
        return;
    }
    $navigation->add(
        get_string('pausenotifications', 'local_timedroles'),
        new moodle_url('/local/timedroles/pause.php', ['userid' => $user->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_timedroles_pause'
    );
}

/**
 * Adds a "Timed roles" link to the course navigation (More menu).
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_timedroles_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (!has_all_capabilities(['local/timedroles:manage', 'moodle/role:assign'], $context)) {
        return;
    }
    $navigation->add(
        get_string('pluginname', 'local_timedroles'),
        new moodle_url('/local/timedroles/index.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_timedroles',
        new pix_icon('i/assignroles', '')
    );
}

/**
 * Adds a "Category timed roles" link to the category's settings (More menu on the category page).
 *
 * @param navigation_node $navigation
 * @param context_coursecat $context
 */
function local_timedroles_extend_navigation_category_settings(navigation_node $navigation, context_coursecat $context): void {
    if (!has_all_capabilities(['local/timedroles:manage', 'moodle/role:assign'], $context)) {
        return;
    }
    $navigation->add(
        get_string('categorytimedroles', 'local_timedroles'),
        new moodle_url('/local/timedroles/category.php', ['id' => $context->instanceid]),
        navigation_node::TYPE_SETTING,
        null,
        'local_timedroles_category',
        new pix_icon('i/assignroles', '')
    );
}

/**
 * Group memberships added by a timed role can't be removed by hand while it runs; they are taken
 * away automatically when it ends. Called by groups_remove_member_allowed().
 *
 * @param int $itemid timed role id
 * @param int $groupid
 * @param int $userid
 * @return bool
 */
function local_timedroles_allow_group_member_remove(int $itemid, int $groupid, int $userid): bool {
    return false;
}
