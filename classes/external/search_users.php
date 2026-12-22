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

namespace local_timedroles\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Search for people to give a category-level timed role to.
 *
 * Uses Moodle's own user search, so it only finds people the current user is allowed to see
 * (everyone for admins; for a category manager, people enrolled in courses where they can view
 * user details) and only searches identity fields they may see.
 *
 * @package    local_timedroles
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_users extends external_api {
    /** @var int Most people returned. */
    public const MAX = 30;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Category context id'),
            'query' => new external_value(PARAM_RAW, 'Search text'),
        ]);
    }

    /**
     * Search.
     *
     * @param int $contextid
     * @param string $query
     * @return array
     */
    public static function execute(int $contextid, string $query): array {
        global $CFG;
        ['contextid' => $contextid, 'query' => $query] = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'query' => $query]
        );
        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        if ($context->contextlevel != CONTEXT_COURSECAT) {
            throw new \invalid_parameter_exception('Not a category context');
        }
        require_capability('local/timedroles:manage', $context);
        require_capability('moodle/role:assign', $context);

        $query = trim($query);
        if (\core_text::strlen($query) < 2) {
            return [];
        }

        $identityfields = \core_user\fields::get_identity_fields($context);
        $result = [];
        foreach (\core_user::search($query, null, self::MAX) as $user) {
            if ($user->deleted || isguestuser($user) || (int) $user->id === (int) $CFG->siteguest) {
                continue;
            }
            $identity = [];
            foreach ($identityfields as $field) {
                if (isset($user->$field) && $user->$field !== '') {
                    $identity[] = $user->$field;
                }
            }
            $result[] = [
                'id' => (int) $user->id,
                'label' => fullname($user) . ($identity ? ' (' . implode(', ', $identity) . ')' : ''),
            ];
        }
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'User id'),
            'label' => new external_value(PARAM_TEXT, 'Name and identity fields'),
        ]));
    }
}
