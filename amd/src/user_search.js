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
 * Search transport for the user picker on the category timed roles form.
 *
 * Used as the 'ajax' option of the autocomplete. The category context id is read from the
 * select's data-contextid attribute.
 *
 * @module     local_timedroles/user_search
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Fetch matching people.
 *
 * @param {string} selector the select element's selector
 * @param {string} query what was typed
 * @param {Function} success
 * @param {Function} failure
 */
export const transport = (selector, query, success, failure) => {
    const select = document.querySelector(selector);
    Ajax.call([{
        methodname: 'local_timedroles_search_users',
        args: {contextid: parseInt(select.dataset.contextid, 10), query: query},
    }])[0].then(success).catch(failure);
};

/**
 * Turn results into autocomplete options.
 *
 * @param {string} selector
 * @param {Array} results
 * @returns {Array}
 */
export const processResults = (selector, results) => results.map((user) => ({value: user.id, label: user.label}));
