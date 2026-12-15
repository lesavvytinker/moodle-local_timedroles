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
 * Shows the chosen user's current groups in a panel on the right of the form.
 *
 * On the assign form it follows the user picker; on the edit form the user is fixed
 * (data-userid on the panel).
 *
 * @module     local_timedroles/current_groups
 * @copyright  2026 Daniel Maloney
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';

/**
 * Make an element with a class and text.
 *
 * @param {string} tag
 * @param {string} className
 * @param {string} text
 * @returns {HTMLElement}
 */
const make = (tag, className, text) => {
    const el = document.createElement(tag);
    if (className) {
        el.className = className;
    }
    if (text) {
        el.textContent = text;
    }
    return el;
};

/**
 * Set up the panel.
 *
 * @param {string} panelId id of the panel holding the group data
 * @param {string|null} selectId id of the user select, or null when the user is fixed
 */
export const init = (panelId, selectId) => {
    const panel = document.getElementById(panelId);
    if (!panel) {
        return;
    }
    const select = selectId ? document.getElementById(selectId) : null;
    const body = panel.querySelector('[data-region="groups"]');
    const hide = panel.querySelector('[data-action="hide"]');

    let groups = {};
    try {
        groups = JSON.parse(panel.dataset.groups || '{}');
    } catch (e) {
        return;
    }

    // Hidden by the user until they pick someone else.
    let dismissed = false;

    const render = (userid) => {
        body.textContent = '';
        const list = groups[userid] || [];
        if (!list.length) {
            body.appendChild(make('p', 'mb-0 text-muted', panel.dataset.strNone));
            return;
        }
        const ul = make('ul', 'list-unstyled mb-0');
        list.forEach((group) => {
            const li = make('li', 'mb-2');
            li.appendChild(make('div', 'fw-bold font-weight-bold', group.name));
            if (group.groupings.length) {
                li.appendChild(make('div', 'small text-muted',
                    panel.dataset.strGroupings.replace('{$a}', group.groupings.join(', '))));
            }
            if (group.until) {
                li.appendChild(make('span', 'badge bg-info text-white badge-info',
                    panel.dataset.strTimed.replace('{$a}', group.until)));
            }
            ul.appendChild(li);
        });
        body.appendChild(ul);
    };

    const update = () => {
        const userid = select ? select.value : panel.dataset.userid;
        const show = Boolean(userid) && !dismissed;
        if (show) {
            render(userid);
        }
        panel.hidden = !show;
        // Lets styles.css make room for the panel so it doesn't cover the page.
        document.body.classList.toggle('local-timedroles-groupspanel-open', show);
    };

    if (hide) {
        hide.addEventListener('click', () => {
            dismissed = true;
            update();
        });
    }
    if (select) {
        // The autocomplete fires change through jQuery, so listen the same way.
        $(select).on('change', () => {
            dismissed = false;
            update();
        });
    }
    update();
};
