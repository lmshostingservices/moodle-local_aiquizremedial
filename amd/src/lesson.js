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
 * Revision module page: language picker (shows the chosen language's lesson and narration)
 * and voiceover auto-play when the site turns it on.
 *
 * @module     local_aiquizremedial/lesson
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Start playing an audio element, once the browser has enough of it if needed.
 *
 * @param {HTMLAudioElement} aud
 */
const play = (aud) => {
    const onready = () => {
        aud.removeEventListener('canplaythrough', onready);
        aud.play().catch(() => null);
    };
    aud.addEventListener('canplaythrough', onready);
    aud.play().catch(() => null);
};

/**
 * Auto-play an audio element by id.
 *
 * @param {string} id
 */
export const autoplay = (id) => {
    const aud = document.getElementById(id);
    if (aud) {
        play(aud);
    }
};

/**
 * Language picker.
 *
 * @param {Object} audio map of language code to narration URL ('' when there is none)
 * @param {boolean} autoplayon play the narration after switching language
 */
export const init = (audio, autoplayon) => {
    const sel = document.getElementById('aiqr-lang-select');
    if (!sel) {
        return;
    }
    sel.addEventListener('change', () => {
        const lang = sel.value;
        document.querySelectorAll('#aiqr-lesson .aiqr-lesson-lang').forEach((el) => {
            el.hidden = el.getAttribute('data-lang') !== lang;
        });
        const aud = document.getElementById('aiqr-audio-main');
        if (!aud) {
            return;
        }
        if (audio[lang]) {
            aud.src = audio[lang];
            aud.load();
            aud.hidden = false;
            if (autoplayon) {
                aud.play().catch(() => null);
            }
        } else {
            aud.pause();
            aud.hidden = true;
        }
    });
};
