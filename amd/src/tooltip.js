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
 * Tooltips for the Quiz Insights charts (elements with data-aiqr-tip).
 *
 * @module     local_aiquizremedial/tooltip
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Initialise.
 */
export const init = () => {
    const root = document.querySelector('.aiqr-ins');
    if (!root || root.dataset.tipready) {
        return;
    }
    root.dataset.tipready = '1';
    const tip = document.createElement('div');
    tip.className = 'aiqr-tooltip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    document.body.appendChild(tip);
    const show = (el) => {
        tip.textContent = el.getAttribute('data-aiqr-tip');
        tip.hidden = false;
        const r = el.getBoundingClientRect();
        const tw = tip.offsetWidth;
        const th = tip.offsetHeight;
        const left = Math.max(8, Math.min(window.innerWidth - tw - 8, r.left + r.width / 2 - tw / 2));
        let top = r.top - th - 10;
        if (top < 8) {
            top = r.bottom + 10;
        }
        tip.style.left = (left + window.scrollX) + 'px';
        tip.style.top = (top + window.scrollY) + 'px';
    };
    const hide = () => {
        tip.hidden = true;
    };
    const find = (e) => (e.target && e.target.closest ? e.target.closest('[data-aiqr-tip]') : null);
    root.addEventListener('mouseover', (e) => {
        const el = find(e);
        if (el) {
            show(el);
        }
    });
    root.addEventListener('mouseout', (e) => {
        if (find(e)) {
            hide();
        }
    });
    root.addEventListener('focusin', (e) => {
        const el = find(e);
        if (el) {
            show(el);
        }
    });
    root.addEventListener('focusout', hide);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            hide();
        }
    });
    window.addEventListener('scroll', hide, {passive: true});
};
