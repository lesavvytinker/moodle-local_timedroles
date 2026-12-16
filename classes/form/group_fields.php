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

namespace local_timedroles\form;

/**
 * The "Groups while covering" fields and the "Current groups" panel, shared by the assign and
 * edit forms.
 *
 * Custom data used: 'groups' (id => name), 'groupings' (id => name) and 'seeallroleids'
 * (ids of roles that can see all groups anyway).
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait group_fields {
    /**
     * Add the group and grouping pickers, if there is anything to pick.
     *
     * @param int|null $fixedroleid the role, when it can't be changed on this form (edit form)
     */
    protected function add_group_fields(?int $fixedroleid = null): void {
        $mform = $this->_form;
        $groups = $this->_customdata['groups'] ?? [];
        $groupings = $this->_customdata['groupings'] ?? [];
        if (!$groups && !$groupings) {
            return;
        }

        $mform->addElement('header', 'groupsheader', get_string('groupsheader', 'local_timedroles'));
        $mform->addElement('static', 'groupsintro', '', get_string('groupsintro', 'local_timedroles'));

        if ($groups) {
            $mform->addElement('autocomplete', 'groupids', get_string('groups'), $groups, [
                'multiple' => true,
                'noselectionstring' => get_string('groupsnone', 'local_timedroles'),
            ]);
            $mform->addHelpButton('groupids', 'groupids', 'local_timedroles');
        }
        if ($groupings) {
            $mform->addElement('autocomplete', 'groupingids', get_string('groupings', 'group'), $groupings, [
                'multiple' => true,
                'noselectionstring' => get_string('groupsnone', 'local_timedroles'),
            ]);
            $mform->addHelpButton('groupingids', 'groupingids', 'local_timedroles');
        }

        // Warn when the role can see every group anyway, so limiting groups won't limit what they see.
        $seeall = array_map('intval', $this->_customdata['seeallroleids'] ?? []);
        $warning = \html_writer::div(get_string('groupsseeall', 'local_timedroles'), 'alert alert-warning mb-0');
        if ($fixedroleid !== null) {
            if (in_array($fixedroleid, $seeall, true)) {
                $mform->addElement('static', 'groupsseeall', '', $warning);
            }
        } else if ($seeall) {
            $mform->addElement('static', 'groupsseeall', '', $warning);
            $others = array_diff(array_map('intval', array_keys($this->_customdata['roles'] ?? [])), $seeall);
            if ($others) {
                $mform->hideIf('groupsseeall', 'roleid', 'in', implode('|', $others));
            }
        }
    }

    /**
     * Add the "Current groups" panel, shown on the right of the page by amd/src/current_groups.js.
     *
     * Custom data used: 'currentgroups' (userid => list of groups, see manager::get_current_groups())
     * and 'groupslimited' (whether only the current user's own groups are listed). Nothing is added
     * if 'currentgroups' is null (the course has no groups).
     *
     * @param int|null $fixeduserid the user, when it can't be changed on this form (edit form)
     */
    protected function add_current_groups_panel(?int $fixeduserid = null): void {
        if (!isset($this->_customdata['currentgroups'])) {
            return;
        }
        $hide = \html_writer::tag('button', '<span aria-hidden="true">&times;</span>', [
            'type' => 'button',
            'class' => 'btn-close close ms-auto ml-auto',
            'data-action' => 'hide',
            'aria-label' => get_string('currentgroups_hide', 'local_timedroles'),
            'title' => get_string('currentgroups_hide', 'local_timedroles'),
        ]);
        $heading = \html_writer::div(
            \html_writer::tag('h5', get_string('currentgroups', 'local_timedroles'), ['class' => 'mb-0 h6']) . $hide,
            'card-header d-flex align-items-center'
        );
        $footer = !empty($this->_customdata['groupslimited'])
            ? \html_writer::div(get_string('currentgroups_limited', 'local_timedroles'), 'card-footer small text-muted')
            : '';
        $attrs = [
            'id' => 'local-timedroles-currentgroups',
            'class' => 'card local-timedroles-groupspanel',
            'role' => 'complementary',
            'aria-live' => 'polite',
            'aria-label' => get_string('currentgroups', 'local_timedroles'),
            'hidden' => 'hidden',
            'data-groups' => json_encode((object) $this->_customdata['currentgroups']),
            'data-str-none' => get_string('currentgroups_none', 'local_timedroles'),
            'data-str-groupings' => get_string('currentgroups_groupings', 'local_timedroles', '{$a}'),
            'data-str-timed' => get_string('currentgroups_timed', 'local_timedroles', '{$a}'),
        ];
        if ($fixeduserid !== null) {
            $attrs['data-userid'] = $fixeduserid;
        }
        $panel = \html_writer::div(
            $heading . \html_writer::div('', 'card-body', ['data-region' => 'groups']) . $footer,
            '',
            $attrs
        );
        $this->_form->addElement('html', $panel);
    }

    /**
     * The chosen group and grouping ids from submitted form data.
     *
     * @param \stdClass $data
     * @return array [int[] groupids, int[] groupingids]
     */
    public static function get_group_selection(\stdClass $data): array {
        return [
            array_map('intval', (array) ($data->groupids ?? [])),
            array_map('intval', (array) ($data->groupingids ?? [])),
        ];
    }

    /**
     * Whether this form shows the group fields at all.
     *
     * @return bool
     */
    public function has_group_fields(): bool {
        return !empty($this->_customdata['groups']) || !empty($this->_customdata['groupings']);
    }
}
