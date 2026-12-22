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
 * Manage category-level timed roles: oversight roles (such as Manager) for a set period across
 * a whole category. Teaching roles are never offered here.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_timedroles\manager;
use local_timedroles\form\category_assign_form;
use local_timedroles\form\edit_form;

$categoryid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$recid = optional_param('recid', 0, PARAM_INT);

require_login();
$category = core_course_category::get($categoryid);
$context = context_coursecat::instance($category->id);
require_capability('local/timedroles:manage', $context);
require_capability('moodle/role:assign', $context);

$url = new moodle_url('/local/timedroles/category.php', ['id' => $category->id]);
$PAGE->set_url($url);
$PAGE->set_category_by_id($category->id);
$PAGE->set_pagelayout('admin');
$categoryname = format_string($category->name, true, ['context' => $context]);
$PAGE->set_title(get_string('categorytimedroles', 'local_timedroles') . ': ' . $categoryname);
$PAGE->set_heading($categoryname);

if ($action === 'revoke' && $recid) {
    require_sesskey();
    manager::revoke($recid, $context->id);
    redirect($url, get_string('revoked', 'local_timedroles'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'edit' && $recid) {
    $record = $DB->get_record('local_timedroles', ['id' => $recid, 'contextid' => $context->id], '*', MUST_EXIST);
    manager::require_can_manage((int) $record->userid, (int) $record->roleid, $context, true);
    if (!in_array((int) $record->status, [manager::STATUS_SCHEDULED, manager::STATUS_ACTIVE])) {
        redirect($url, get_string('errornotchangeable', 'local_timedroles'), null, \core\output\notification::NOTIFY_WARNING);
    }

    $editurl = new moodle_url($url, ['action' => 'edit', 'recid' => $record->id]);
    $rolenames = role_get_names($context, ROLENAME_ALIAS, true);
    $holder = core_user::get_user($record->userid);
    $editform = new edit_form($editurl, [
        'record' => $record,
        'username' => $holder ? fullname($holder) : '-',
        'rolename' => $rolenames[$record->roleid] ?? '-',
    ]);
    $editform->set_data(['timestart' => $record->timestart, 'timeend' => $record->timeend, 'note' => $record->note]);

    if ($editform->is_cancelled()) {
        redirect($url);
    } else if ($data = $editform->get_data()) {
        manager::update(
            $record->id,
            $context->id,
            (int) ($data->timestart ?? $record->timestart),
            (int) $data->timeend,
            (string) ($data->note ?? '')
        );
        redirect($url, get_string('updated', 'local_timedroles'), null, \core\output\notification::NOTIFY_SUCCESS);
    }

    $PAGE->set_url($editurl);
    $PAGE->navbar->add(get_string('categorytimedroles', 'local_timedroles'), $url);
    $PAGE->navbar->add(get_string('editheader', 'local_timedroles'));
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('editheader', 'local_timedroles'));
    echo html_writer::div(get_string('editintro', 'local_timedroles'), 'mb-3');
    $editform->display();
    echo $OUTPUT->footer();
    exit;
}

$roles = manager::assignable_roles($context);
$form = new category_assign_form($url, ['contextid' => $context->id, 'roles' => $roles]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/index.php', ['categoryid' => $category->id]));
} else if ($data = $form->get_data()) {
    manager::create_in_category(
        $category->id,
        (int) $data->userid,
        (int) $data->roleid,
        (int) $data->timestart,
        (int) $data->timeend,
        (string) ($data->note ?? '')
    );
    redirect($url, get_string('created', 'local_timedroles'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('categorytimedroles', 'local_timedroles'));
echo html_writer::div(get_string('categoryintro', 'local_timedroles'), 'mb-3');
echo $OUTPUT->notification(get_string('categoryteachingnote', 'local_timedroles'), 'info', false);

if (empty($roles)) {
    echo $OUTPUT->notification(get_string('categorynoroles', 'local_timedroles'), 'warning');
} else {
    $form->display();
}

echo $OUTPUT->heading(get_string('categorycurrentandpast', 'local_timedroles'), 3);
$records = $DB->get_records('local_timedroles', ['contextid' => $context->id], 'status ASC, timeend ASC');
if (!$records) {
    echo $OUTPUT->notification(get_string('categorynorecords', 'local_timedroles'), 'info');
} else {
    $rolenames = role_get_names($context, ROLENAME_ALIAS, true);
    $userids = array_unique(array_merge(array_column($records, 'userid'), array_column($records, 'assignedby')));
    $people = $DB->get_records_list('user', 'id', $userids);

    $table = new html_table();
    $table->head = [
        get_string('user'), get_string('role'), get_string('timestart', 'local_timedroles'),
        get_string('timeend', 'local_timedroles'), get_string('status'),
        get_string('assignedby', 'local_timedroles'), get_string('note', 'local_timedroles'), get_string('actions'),
    ];
    $fmt = get_string('strftimedatetimeshort', 'langconfig');
    foreach ($records as $r) {
        $actions = '';
        $canchange = in_array((int) $r->status, [manager::STATUS_SCHEDULED, manager::STATUS_ACTIVE])
            && manager::can_manage((int) $r->userid, (int) $r->roleid, $context, true);
        if ($canchange) {
            $editurl = new moodle_url($url, ['action' => 'edit', 'recid' => $r->id]);
            $revokeurl = new moodle_url($url, ['action' => 'revoke', 'recid' => $r->id, 'sesskey' => sesskey()]);
            $actions = html_writer::link($editurl, get_string('edit')) . ' | ' . $OUTPUT->action_link(
                $revokeurl,
                get_string('revoke', 'local_timedroles'),
                new confirm_action(get_string('confirmrevoke', 'local_timedroles'))
            );
        }
        $table->data[] = [
            isset($people[$r->userid]) ? fullname($people[$r->userid]) : '-',
            $rolenames[$r->roleid] ?? '-',
            userdate($r->timestart, $fmt),
            userdate($r->timeend, $fmt),
            manager::status_name((int) $r->status),
            isset($people[$r->assignedby]) ? fullname($people[$r->assignedby]) : '-',
            s($r->note),
            $actions,
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
