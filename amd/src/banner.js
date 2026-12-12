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
 * Places the revision banner or teacher buttons near the top of the page and, while revision
 * modules are being made, asks the server every 15 seconds whether they are ready.
 *
 * @module     local_aiquizremedial/banner
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

const POLL_MS = 15000;
const RETRY_MS = 30000;
const MAX_TRIES = 60;

/**
 * Move an element to the top of the main region (after the quiz summary when there is one).
 *
 * @param {HTMLElement} el
 * @param {boolean} afterinfo place after the quiz summary/info box when present
 */
const place = (el, afterinfo) => {
    const info = afterinfo
        ? document.querySelector('#region-main .quizreviewsummary, #region-main .quizattemptsummary, #region-main .quizinfo')
        : null;
    if (info && info.parentNode) {
        info.parentNode.insertBefore(el, info.nextSibling);
        return;
    }
    const main = document.querySelector('#region-main [role=main], #region-main .card-body, #region-main');
    if (main) {
        main.insertBefore(el, main.firstChild);
    }
};

/**
 * Ask the server for the learner's counts until more modules are ready, then reload.
 *
 * @param {Object} args web service arguments (courseid, quizid, attemptid, kcid)
 * @param {number} readynow modules ready when the page was made
 */
const poll = (args, readynow) => {
    let tries = 0;
    const check = () => {
        tries++;
        if (tries > MAX_TRIES) {
            return;
        }
        Ajax.call([{methodname: 'local_aiquizremedial_get_summary', args: args}])[0]
            .then((d) => {
                if (d.ready > readynow || (d.generating === 0 && d.pendingumbrellas === 0)) {
                    window.location.reload();
                } else {
                    setTimeout(check, POLL_MS);
                }
                return d;
            })
            .catch(() => {
                setTimeout(check, RETRY_MS);
            });
    };
    setTimeout(check, POLL_MS);
};

/**
 * Initialise a banner or a teacher button bar.
 *
 * @param {string} id element id
 * @param {boolean} afterinfo place after the quiz summary when present
 * @param {Object|null} pollargs web service arguments, or null when nothing is being made
 * @param {number} readynow modules ready when the page was made
 */
export const init = (id, afterinfo, pollargs, readynow) => {
    const el = document.getElementById(id);
    if (el) {
        place(el, afterinfo);
    }
    if (pollargs) {
        poll(pollargs, readynow);
    }
};

/**
 * Poll only (the learner's module list, which reloads itself when modules are ready).
 *
 * @param {Object} pollargs web service arguments
 * @param {number} readynow modules ready when the page was made
 */
export const watch = (pollargs, readynow) => {
    poll(pollargs, readynow);
};
