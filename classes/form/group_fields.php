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
 * The "Groups while covering" fields, shared by the assign and edit forms.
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
