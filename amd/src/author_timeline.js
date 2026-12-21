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
 * Visual editor on the question form: every change is written into the form fields and back.
 *
 * @module     qtype_timeline/author_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {parseInterval, parseValue} from 'qtype_timeline/axis';
import {Canvas, edgeKey, fill, loadStrings} from 'qtype_timeline/canvas_engine';

const STRINGS = ['authorfixaxis', 'authormorerows', 'authornocards', 'authornoemptycard', 'authorproblems', 'cardnumber',
    'cardtarget'];

/**
 * Connects the canvas with the question form.
 */
class AuthorEditor {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Root element of the visual editor.
     * @param {object} strings Language strings.
     */
    constructor(root, strings) {
        this.root = root;
        this.form = root.closest('form');
        this.strings = strings;
        this.cleared = new Map();
        this.canvas = new Canvas(root, strings, (change) => this.write(change));
        let timer = null;
        ['input', 'change'].forEach((type) => this.form.addEventListener(type, (event) => {
            if (!this.writing && !root.contains(event.target)) {
                clearTimeout(timer);
                timer = setTimeout(() => this.read(), 200);
            }
        }));
        this.region('addcard').addEventListener('click', () => this.addCard());
        this.read();
    }

    /**
     * Finds a region of the editor.
     *
     * @param {string} name Region name.
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Finds a form field.
     *
     * @param {string} name Field name.
     * @param {number|null} row Row of a repeated field.
     * @returns {HTMLElement|null}
     */
    field(name, row = null) {
        const full = row === null ? name : `${name}[${row}]`;
        // Checkboxes come with a hidden field of the same name.
        return this.form.querySelector(`input[type="checkbox"][name="${full}"]`) || this.form.querySelector(`[name="${full}"]`);
    }

    /**
     * Value of a form field.
     *
     * @param {string} name Field name.
     * @param {number|null} row Row of a repeated field.
     * @returns {string}
     */
    value(name, row = null) {
        const field = this.field(name, row);
        if (!field) {
            return '';
        }
        if (field.type === 'checkbox') {
            return field.checked ? '1' : '';
        }
        return field.value.trim();
    }

    /**
     * Changes a form field.
     *
     * @param {string} name Field name.
     * @param {number} row Row of the field.
     * @param {string|number} value New value.
     */
    set(name, row, value) {
        const field = this.field(name, row);
        if (field && field.value !== String(value)) {
            this.writing = true;
            field.value = value;
            field.dispatchEvent(new Event('change', {bubbles: true}));
            this.writing = false;
        }
    }

    /**
     * Rows of a repeated field.
     *
     * @param {string} name Field name.
     * @returns {number[]}
     */
    rows(name) {
        const rows = [];
        while (this.field(name, rows.length)) {
            rows.push(rows.length);
        }
        return rows;
    }

    /**
     * Reads the axis settings.
     *
     * @param {string} mode Timeline mode.
     * @returns {object|null} Null when the settings are not valid yet.
     */
    readAxis(mode) {
        if (mode === 'causal') {
            return {type: 'none', min: 0, max: 1, tick: 1, minortick: 0, unit: '', snap: false};
        }
        const type = this.value('axistype');
        const min = parseValue(type, this.value('axismin'));
        const max = parseValue(type, this.value('axismax'));
        const tick = parseInterval(this.value('tickinterval'), type);
        if (min === null || max === null || max <= min || !tick || (max - min) / tick > 400) {
            return null;
        }
        const minor = parseInterval(this.value('minortickinterval'), type) || 0;
        const minortick = minor < tick && (max - min) / (minor || 1) <= 4000 ? minor : 0;
        return {type, min, max, tick, minortick, unit: ['date', 'datetime'].includes(type) ? '' : this.value('axisunit'),
            snap: this.value('snaptoticks') !== ''};
    }

    /**
     * Reads the relationship labels.
     *
     * @returns {string[]}
     */
    readLabels() {
        const labels = this.value('relationtypes').split('\n').map((label) => label.trim()).filter(Boolean);
        return [...new Set(labels)].slice(0, 20);
    }

    /**
     * Reads the arrows as [from, to, label].
     *
     * @param {string[]} labels Relationship labels.
     * @returns {Array}
     */
    readEdges(labels) {
        return this.rows('edgefrom')
            .map((row) => [Number(this.value('edgefrom', row)), Number(this.value('edgeto', row)),
                labels.indexOf(this.value('edgelabel', row))])
            .filter(([from, to]) => from && to && from !== to);
    }

    /**
     * Reads the position of a card.
     *
     * @param {object} axis Axis settings.
     * @param {number} row Card row.
     * @returns {object|null}
     */
    readPlace(axis, row) {
        if (axis.type === 'none') {
            const x = parseInterval(this.value('nodelayoutx', row));
            const y = parseInterval(this.value('nodelayouty', row));
            return x === null || y === null ? null : {x, y};
        }
        const x = parseValue(axis.type, this.value('nodetarget', row));
        if (x === null || x < axis.min || x > axis.max) {
            return null;
        }
        const place = {x, l: Number(this.value('nodelane', row))};
        const end = this.readEnd(axis, row);
        if (end !== null && end > x) {
            place.x2 = end;
        }
        return place;
    }

    /**
     * Reads the end of a period.
     *
     * @param {object} axis Axis settings.
     * @param {number} row Card row.
     * @returns {number|null} Null for a card that marks a single point.
     */
    readEnd(axis, row) {
        const end = axis.type === 'none' ? null : parseValue(axis.type, this.value('nodetargetend', row));
        return end === null || end < axis.min || end > axis.max ? null : end;
    }

    /**
     * Reads the form and redraws the canvas.
     */
    read() {
        const mode = this.value('timelinemode');
        const axis = this.readAxis(mode);
        const cards = this.rows('nodetitle').filter((row) => this.value('nodetitle', row) !== '')
            .map((row) => ({number: row + 1, title: this.value('nodetitle', row), html: '',
                distractor: this.value('nodedistractor', row) !== '',
                duration: Boolean(axis) && this.value('nodedistractor', row) === '' && this.readEnd(axis, row) !== null}));
        this.region('canvasarea').hidden = !axis || !cards.length;
        this.message(cards.length ? '' : this.strings.authornocards);
        if (!axis) {
            this.message(this.strings.authorfixaxis);
            this.problems([]);
            return;
        }
        const places = {};
        cards.filter((card) => !card.distractor).forEach((card) => {
            const place = this.readPlace(axis, card.number - 1);
            if (place) {
                places[card.number] = place;
            }
        });
        const lanes = ['swimlane', 'hybrid'].includes(mode) ? this.rows('lanelabel')
            .map((row) => ({number: row + 1, label: this.value('lanelabel', row), color: this.value('lanecolor', row)}))
            .filter((lane) => lane.label !== '')
            .map((lane) => ({...lane, color: /^#[0-9a-f]{6}$/i.test(lane.color) ? lane.color : ''})) : [];
        const labels = this.readLabels();
        this.canvas.load({
            mode, axis, lanes, labels, cards,
            orientation: this.value('orientation'),
            author: true,
            readonly: false,
            response: {p: places, e: this.readEdges(labels)},
            tolerances: cards.map((card) => [card.number,
                parseInterval(this.value('nodetolerance', card.number - 1), axis.type) || 0]),
        });
        this.problems(cards.filter((card) => !card.distractor && !places[card.number] && axis.type !== 'none'
            && this.value('nodetarget', card.number - 1) !== ''));
    }

    /**
     * Shows or hides the message above the canvas.
     *
     * @param {string} text Message, empty to hide it.
     */
    message(text) {
        this.region('message').textContent = text;
        this.region('message').hidden = text === '';
    }

    /**
     * Lists the cards whose target is not a valid position.
     *
     * @param {Array} cards Cards.
     */
    problems(cards) {
        const region = this.region('problems');
        region.hidden = !cards.length;
        region.textContent = cards.length ? this.strings.authorproblems + ' ' + cards.map((card) =>
            `${fill(this.strings.cardnumber, card.number)} (${card.title}): ${this.strings.cardtarget}`).join('; ') : '';
    }

    /**
     * Writes a change on the canvas into the form.
     *
     * @param {object} change Change reported by the canvas.
     */
    write(change) {
        const writers = {
            place: () => this.writePlace(change.number),
            unplace: () => this.writeUnplace(change),
            tolerance: () => this.set('nodetolerance', change.number - 1,
                this.canvas.axis.formatDistance(this.canvas.tolerances.get(change.number))),
            edgeadd: () => this.writeNewEdge(change.edge),
            edgeremove: () => this.clearEdge(change.edge),
            edgelabel: () => this.writeEdgeLabel(change.edge),
            restore: () => this.writeState(change.before),
        };
        writers[change.type]();
    }

    /**
     * Writes the position of a card.
     *
     * @param {number} number Card number.
     */
    writePlace(number) {
        const place = this.canvas.places.get(number);
        const row = number - 1;
        if (!this.canvas.axis.real) {
            this.set('nodelayoutx', row, place.x);
            this.set('nodelayouty', row, place.y);
            return;
        }
        this.set('nodetarget', row, this.canvas.axis.formatInput(place.x));
        // Without snapping the field holds a rounded value.
        place.x = parseValue(this.canvas.axis.type, this.value('nodetarget', row)) ?? place.x;
        if (place.x2 !== undefined) {
            this.set('nodetargetend', row, this.canvas.axis.formatInput(place.x2));
            place.x2 = parseValue(this.canvas.axis.type, this.value('nodetargetend', row)) ?? place.x2;
        }
        if (place.l) {
            this.set('nodelane', row, place.l);
        }
        this.problems([]);
    }

    /**
     * Clears the position of a card and its arrows.
     *
     * @param {object} change Change with the card number and the removed arrows.
     */
    writeUnplace(change) {
        const fields = this.canvas.axis.real ? ['nodetarget'] : ['nodelayoutx', 'nodelayouty'];
        fields.forEach((name) => this.set(name, change.number - 1, ''));
        change.removed.forEach((edge) => this.clearEdge(edge));
    }

    /**
     * Writes all differences between an earlier state and the canvas, after undo or redo.
     *
     * @param {object} before Earlier state.
     */
    writeState(before) {
        const {places, edges, tolerances} = this.canvas;
        const find = (list, edge) => list.find((other) => edgeKey(other) === edgeKey(edge));
        before.edges.filter((edge) => !find(edges, edge)).forEach((edge) => this.clearEdge(edge));
        this.canvas.cards.forEach((card, number) => {
            if (places.has(number)) {
                this.writePlace(number);
            } else if (before.places.has(number)) {
                this.writeUnplace({number, removed: []});
            }
            if (tolerances.get(number) !== before.tolerances.get(number)) {
                this.set('nodetolerance', number - 1, this.canvas.axis.formatDistance(tolerances.get(number) || 0));
            }
        });
        edges.forEach((edge) => {
            if (find(before.edges, edge)) {
                this.writeEdgeLabel(edge);
            } else {
                this.writeNewEdge(edge);
            }
        });
    }

    /**
     * Finds the row of an arrow.
     *
     * @param {object} edge Arrow.
     * @returns {number|undefined}
     */
    edgeRow(edge) {
        return this.rows('edgefrom').find((row) => Number(this.value('edgefrom', row)) === edge.from
            && Number(this.value('edgeto', row)) === edge.to);
    }

    /**
     * Writes a new arrow into the first free row.
     *
     * @param {object} edge Arrow.
     */
    writeNewEdge(edge) {
        const free = this.rows('edgefrom')
            .find((row) => !Number(this.value('edgefrom', row)) && !Number(this.value('edgeto', row)));
        if (free === undefined) {
            const missing = this.canvas.edges.filter((item) => this.edgeRow(item) === undefined);
            this.message(fill(this.strings.authormorerows, missing.length));
            return;
        }
        this.set('edgefrom', free, edge.from);
        this.set('edgeto', free, edge.to);
        // An arrow that comes back gets its weight and feedback again.
        Object.entries(this.cleared.get(edgeKey(edge)) || {}).forEach(([name, value]) => this.set(name, free, value));
        this.writeEdgeLabel(edge);
    }

    /**
     * Writes the label of an arrow.
     *
     * @param {object} edge Arrow.
     */
    writeEdgeLabel(edge) {
        const row = this.edgeRow(edge);
        if (row !== undefined) {
            this.set('edgelabel', row, this.canvas.labels[edge.label] || '');
        }
    }

    /**
     * Clears the row of an arrow.
     *
     * @param {object} edge Arrow.
     */
    clearEdge(edge) {
        const row = this.edgeRow(edge);
        if (row === undefined) {
            return;
        }
        const kept = {edgeweight: this.value('edgeweight', row), edgefeedback: this.value('edgefeedback', row)};
        this.cleared.set(edgeKey(edge), kept);
        const empty = {edgefrom: 0, edgeto: 0, edgelabel: '', edgefeedback: '', edgeweight: 1};
        Object.entries(empty).forEach(([name, value]) => this.set(name, row, value));
    }

    /**
     * Moves the focus to the first unused card row.
     */
    addCard() {
        const row = this.rows('nodetitle').find((candidate) => this.value('nodetitle', candidate) === '');
        if (row === undefined) {
            this.message(this.strings.authornoemptycard);
            return;
        }
        this.field('nodetitle', row).focus();
    }
}

/**
 * Starts the visual editor.
 */
export const init = async() => {
    const root = document.querySelector('[data-region="qtype_timeline-author"]');
    if (!root) {
        return;
    }
    const pending = new Pending('qtype_timeline/author_timeline:init');
    const strings = await loadStrings(STRINGS);
    new AuthorEditor(root, strings);
    pending.resolve();
};
