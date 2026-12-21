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
 * Undo and redo for the canvas.
 *
 * @module     qtype_timeline/history
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const LIMIT = 100;

/**
 * States of the canvas before and after the current one.
 */
export class History {
    /**
     * Constructor.
     *
     * @param {object} state Current state.
     */
    constructor(state) {
        this.reset(state);
    }

    /**
     * Forgets all steps.
     *
     * @param {object} state Current state.
     */
    reset(state) {
        this.present = state;
        this.past = [];
        this.future = [];
        this.gesture = null;
    }

    /**
     * Adds a step.
     *
     * @param {object} state State after the change.
     * @param {object|null} gesture Changes of the same gesture, such as one drag, count as one step.
     */
    record(state, gesture = null) {
        if (!gesture || gesture !== this.gesture) {
            this.past.push(this.present);
            this.past.splice(0, this.past.length - LIMIT);
        }
        this.present = state;
        this.future = [];
        this.gesture = gesture;
    }

    /**
     * Goes one step back.
     *
     * @returns {object|null} State to show, null if there is none.
     */
    undo() {
        return this.travel(this.past, this.future);
    }

    /**
     * Repeats a step that was undone.
     *
     * @returns {object|null} State to show, null if there is none.
     */
    redo() {
        return this.travel(this.future, this.past);
    }

    /**
     * Moves the current state to one list and takes a state from the other.
     *
     * @param {Array} source List to take the state from.
     * @param {Array} target List that gets the current state.
     * @returns {object|null}
     */
    travel(source, target) {
        if (!source.length) {
            return null;
        }
        target.push(this.present);
        this.present = source.pop();
        this.gesture = null;
        return this.present;
    }
}
