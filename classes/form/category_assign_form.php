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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form for giving someone an oversight role across a whole category for a set period.
 *
 * Custom data: 'contextid' (category context id) and 'roles' (roleid => name, already limited to
 * roles allowed at category level).
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_assign_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('header', 'assignheader', get_string('categoryassignheader', 'local_timedroles'));

        // People are found by searching, since anyone on the site could be given a category role.
        // Keep the chosen person shown if the form comes back with an error.
        $options = [];
        $chosen = optional_param('userid', 0, PARAM_INT);
        if ($chosen && ($user = \core_user::get_user($chosen)) && !$user->deleted) {
            $options[$user->id] = fullname($user);
        }
        $mform->addElement('autocomplete', 'userid', get_string('user'), $options, [
            'ajax' => 'local_timedroles/user_search',
            'noselectionstring' => get_string('selectuser', 'local_timedroles'),
            'data-contextid' => $this->_customdata['contextid'],
        ]);
        $mform->addRule('userid', null, 'required', null, 'client');
        $mform->addHelpButton('userid', 'categoryuser', 'local_timedroles');

        $mform->addElement('select', 'roleid', get_string('role'), $this->_customdata['roles']);
        $mform->addRule('roleid', null, 'required', null, 'client');

        $mform->addElement('date_time_selector', 'timestart', get_string('timestart', 'local_timedroles'));
        $mform->setDefault('timestart', time());

        $mform->addElement('date_time_selector', 'timeend', get_string('timeend', 'local_timedroles'));
        $mform->setDefault('timeend', time() + WEEKSECS);

        $mform->addElement('text', 'note', get_string('note', 'local_timedroles'), ['size' => 60]);
        $mform->setType('note', PARAM_TEXT);
        $mform->addRule('note', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addHelpButton('note', 'note', 'local_timedroles');

        $this->add_action_buttons(true, get_string('assign', 'local_timedroles'));
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $user = !empty($data['userid']) ? \core_user::get_user((int) $data['userid']) : null;
        if (!$user || $user->deleted || isguestuser($user)) {
            $errors['userid'] = get_string('errorinvaliduser', 'local_timedroles');
        }
        if (empty($this->_customdata['roles'][$data['roleid'] ?? 0])) {
            $errors['roleid'] = get_string('errorrole', 'local_timedroles');
        }
        if ($data['timeend'] <= $data['timestart']) {
            $errors['timeend'] = get_string('errorendbeforestart', 'local_timedroles');
        } else if ($data['timeend'] <= time()) {
            $errors['timeend'] = get_string('errorendinpast', 'local_timedroles');
        }
        return $errors;
    }
}
