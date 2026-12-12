// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Submits a filter form as soon as one of its menus changes.
 *
 * @module     local_aiquizremedial/autosubmit
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Initialise.
 *
 * @param {string} selector CSS selector of the form
 */
export const init = (selector) => {
    const form = document.querySelector(selector);
    if (!form) {
        return;
    }
    form.querySelectorAll('select').forEach((sel) => {
        sel.addEventListener('change', () => form.submit());
    });
};
