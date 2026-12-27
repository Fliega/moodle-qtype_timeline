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
 * Requests of the editing form.
 *
 * The module core/ajax leads to the login page when the session has ended, and everything typed into the form is lost.
 * Here the request fails with a message, and the form stays open.
 *
 * @module     qtype_timeline/request
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/** Longest wait for a reply, in milliseconds. */
const TIMEOUT = 60000;

/**
 * Calls a web service.
 *
 * @param {String} methodname Name of the function.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>} Result.
 */
export const request = async(methodname, args) => {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), TIMEOUT);
    try {
        const response = await fetch(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: abort.signal,
        });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        const reply = await response.json();
        const result = Array.isArray(reply) ? reply[0] : reply;
        if (result.error) {
            throw result.exception ?? result;
        }
        return result.data;
    } finally {
        clearTimeout(timer);
    }
};
