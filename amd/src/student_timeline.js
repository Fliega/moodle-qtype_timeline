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
 * Timeline canvas of a question attempt: keeps the answer field in step with the canvas.
 *
 * @module     qtype_timeline/student_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {Canvas, loadStrings} from 'qtype_timeline/canvas_engine';

/**
 * Response in the form the server stores.
 *
 * @param {Canvas} canvas Canvas.
 * @returns {string} JSON, or an empty string when nothing is placed.
 */
const serialise = (canvas) => {
    if (!canvas.places.size) {
        return '';
    }
    return JSON.stringify({
        p: Object.fromEntries(canvas.places),
        e: canvas.edges.map((edge) => [edge.from, edge.to, edge.label]),
    });
};

/**
 * Starts the canvas of one question.
 *
 * @param {string} id Id of the root element.
 */
export const init = async(id) => {
    const root = document.getElementById(id);
    if (!root) {
        return;
    }
    const pending = new Pending('qtype_timeline/student_timeline:init');
    const strings = await loadStrings();
    const answer = root.querySelector('[data-region="answer"]');
    const canvas = new Canvas(root, strings, () => {
        answer.value = serialise(canvas);
        answer.dispatchEvent(new Event('change', {bubbles: true}));
    });
    canvas.load(JSON.parse(root.dataset.config));
    pending.resolve();
};
