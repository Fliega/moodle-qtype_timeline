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
 * Shared timeline canvas: drawing, zoom and pan, drag and drop, arrows and keyboard control.
 *
 * @module     qtype_timeline/canvas_engine
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {Axis} from 'qtype_timeline/axis';
import {html, svg} from 'qtype_timeline/drawing';
import {History} from 'qtype_timeline/history';
import {FreeLayout, HorizontalLayout, VerticalLayout, overview} from 'qtype_timeline/layout';

const PREFIX = 'qtype_timeline-';
const MAXZOOM = 20;
// Below this width the canvas uses the layout for phones.
const NARROW = 576;
const CONTROLS = 'a, button, input, select, textarea, audio, video, summary, [controls]';

const STRINGKEYS = [
    'bankempty', 'cannotplace', 'cardpickcancelled', 'cardpicked', 'cardpickedplaced', 'cardplaced', 'cardplacedfree',
    'cardplacedlane', 'cardreturned', 'cardunplaced', 'connectcancelled', 'connectchoosesource', 'connectstart',
    'distractortag', 'edgeadded', 'edgedescription', 'edgeexists', 'edgelabelchanged', 'edgelabelfor',
    'edgelistempty', 'edgelistheading', 'edgemissed', 'edgeremoved', 'edgeselected', 'endmodeoff', 'endmodeon', 'nolabel',
    'period', 'portin', 'portout', 'redone', 'removeedge', 'removeedgefor', 'tolerancechanged', 'undone', 'yearbce',
    'zoomlevel'
];

const STATES = {correct: 'correct', near: 'partial', ordered: 'partial', incorrect: 'incorrect',
    distractorplaced: 'incorrect', transitive: 'partial', wronglabel: 'partial'};

const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

/**
 * Loads the language strings of the canvas.
 *
 * @param {string[]} extra Further string keys.
 * @returns {Promise<object>} Strings by key, with their placeholders intact.
 */
export const loadStrings = async(extra = []) => {
    const keys = STRINGKEYS.concat(extra);
    const texts = await getStrings(keys.map((key) => ({key, component: 'qtype_timeline'})));
    return Object.fromEntries(keys.map((key, index) => [key, texts[index]]));
};

/**
 * Fills the placeholders of a language string.
 *
 * @param {string} text String with {$a} or {$a->name} placeholders.
 * @param {string|number|object} a Values.
 * @returns {string}
 */
export const fill = (text, a) => text.replace(/\{\$a(?:->(\w+))?\}/g, (match, name) => String(name ? a[name] : a));

/**
 * Key of an arrow.
 *
 * @param {object} edge Arrow.
 * @returns {string}
 */
export const edgeKey = (edge) => edge.from + '>' + edge.to;

/**
 * The interactive canvas inside one root element.
 */
export class Canvas {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Root element from the canvas or author_canvas template.
     * @param {object} strings Strings from loadStrings().
     * @param {Function} onChange Called with the change after the user changed something.
     */
    constructor(root, strings, onChange) {
        this.root = root;
        this.strings = strings;
        this.onChange = onChange;
        this.zoom = 1;
        this.cards = new Map();
        this.places = new Map();
        this.tolerances = new Map();
        this.edges = [];
        this.boxes = new Map();
        this.ghosts = new Map();
        this.connect = {active: false, sticky: false, from: null};
        this.selected = null;
        this.chosen = null;
        this.endmode = null;
        this.gesture = null;
        this.history = new History(this.snapshot());
        this.region = (name) => root.querySelector(`[data-region="${name}"]`);
        this.viewport = this.region('viewport');
        this.bank = this.region('bank');
        this.stage = html('div', PREFIX + 'stage');
        this.back = svg('svg', {'class': PREFIX + 'back', 'aria-hidden': 'true'});
        this.front = svg('svg', {'class': PREFIX + 'front', 'aria-hidden': 'true'});
        this.marker = svg('g', {'class': PREFIX + 'marker'});
        this.stage.append(this.back, this.front);
        this.viewport.replaceChildren(this.stage);
        root.classList.remove(PREFIX + 'nojs');
        this.listen();
    }

    /**
     * Shows a configuration.
     *
     * @param {object} config Mode, axis, orientation, lanes, labels, cards, response, readonly and optionally review and
     *     tolerances.
     */
    load(config) {
        const before = this.mode && this.fingerprint();
        this.mode = config.mode;
        this.orientation = config.orientation;
        this.axis = new Axis(config.axis, this.strings.yearbce);
        this.lanes = config.lanes;
        this.labels = config.labels;
        this.readonly = config.readonly;
        this.author = Boolean(config.author);
        this.review = config.review || null;
        this.hasedges = ['causal', 'hybrid'].includes(this.mode);
        this.tolerances = new Map(config.tolerances || []);
        this.loadCards(config.cards);
        this.places = new Map(Object.entries(config.response.p || {})
            .map(([number, place]) => [Number(number), {...place}])
            .filter(([number]) => this.cards.has(number)));
        this.edges = (config.response.e || []).map(([from, to, label]) => ({from, to, label}));
        if (this.selected && !this.findEdge(this.selected)) {
            this.selected = null;
        }
        if (!this.cards.has(this.chosen)) {
            this.chosen = null;
        }
        if (!this.places.has(this.connect.from)) {
            this.connect.from = null;
        }
        if (!this.isPeriod(this.endmode) || !this.places.has(this.endmode)) {
            this.endmode = null;
        }
        // Steps recorded for another state cannot be undone any more.
        if (this.fingerprint() !== before) {
            this.history.reset(this.snapshot());
        }
        this.buildGhosts();
        this.buildLabelSelect();
        this.root.classList.toggle(PREFIX + 'readonly', this.readonly);
        this.render();
    }

    /**
     * Creates the card elements, keeping those that did not change.
     *
     * @param {Array} cards Card data.
     */
    loadCards(cards) {
        const old = this.cards;
        this.cards = new Map();
        cards.forEach((card) => {
            const known = old.get(card.number);
            const same = known && known.title === card.title && known.html === card.html
                && known.distractor === card.distractor;
            this.cards.set(card.number, {...card, element: same ? known.element : this.buildCard(card)});
            if (known && !same) {
                known.element.remove();
            }
            old.delete(card.number);
        });
        old.forEach((card) => card.element.remove());
    }

    /**
     * Builds the element of a card.
     *
     * @param {object} card Card data.
     * @returns {HTMLElement}
     */
    buildCard(card) {
        const element = html('div', PREFIX + 'card');
        element.dataset.card = card.number;
        element.tabIndex = 0;
        element.setAttribute('role', 'group');
        element.append(html('div', PREFIX + 'cardtitle', card.title));
        if (card.distractor) {
            element.append(html('span', PREFIX + 'tag', this.strings.distractortag));
        }
        if (card.html) {
            const body = html('div', PREFIX + 'cardbody');
            // The server has already cleaned this HTML with format_text().
            body.innerHTML = card.html;
            element.append(body);
            notifyFilterContentUpdated([body]);
        }
        const status = html('div', PREFIX + 'cardstatus');
        status.hidden = true;
        element.append(status);
        ['in', 'out'].forEach((side) => {
            const port = html('button', PREFIX + 'port ' + PREFIX + 'port' + side);
            port.type = 'button';
            port.tabIndex = -1;
            port.dataset.port = side;
            port.setAttribute('aria-label', fill(this.strings['port' + side], card.title));
            element.append(port);
        });
        return element;
    }

    /**
     * Creates the outlines that mark the right position of misplaced cards in review.
     */
    buildGhosts() {
        this.ghosts.forEach((ghost) => ghost.remove());
        this.ghosts.clear();
        Object.entries(this.review ? this.review.cards : {}).forEach(([key, info]) => {
            const number = Number(key);
            const place = this.places.get(number);
            if (info.target === undefined || !this.cards.has(number)) {
                return;
            }
            const samelane = !info.targetlane || (place && place.l === info.targetlane);
            const sameend = info.targetend === undefined || (place && Math.abs((place.x2 ?? place.x) - info.targetend) < 1e-6);
            if (place && samelane && (info.status === 'correct' || (Math.abs(place.x - info.target) < 1e-6 && sameend))) {
                return;
            }
            const ghost = html('div', PREFIX + 'card ' + PREFIX + 'ghost', this.cards.get(number).title);
            ghost.setAttribute('aria-hidden', 'true');
            this.ghosts.set(number, ghost);
            this.stage.insertBefore(ghost, this.front);
        });
    }

    /**
     * Fills the select with the relationship labels.
     */
    buildLabelSelect() {
        const select = this.region('labelselect');
        const tools = this.region('edgetools');
        if (!select) {
            return;
        }
        tools.hidden = !this.hasedges;
        this.region('labelgroup').hidden = !this.labels.length;
        const value = select.value;
        this.fillLabels(select);
        const first = this.labels.length ? '0' : '-1';
        select.value = value !== '' && Number(value) < this.labels.length ? value : first;
    }

    /**
     * Adds the label options to a select element.
     *
     * @param {HTMLSelectElement} select Select element.
     */
    fillLabels(select) {
        select.replaceChildren(...[this.strings.nolabel].concat(this.labels)
            .map((label, index) => new Option(label, index - 1)));
    }

    // Drawing.

    /**
     * Draws everything for the current state.
     */
    render() {
        const width = this.viewport.clientWidth;
        if (!width || !this.axis) {
            // Hidden, for example in a collapsed form section: the resize observer draws it later.
            return;
        }
        this.adapt(width);
        this.layout.measure();
        this.stage.style.width = this.width + 'px';
        this.sortCards();
        this.boxes.clear();
        this.outlines = [];
        this.back.replaceChildren();
        this.layout.draw();
        this.stage.style.height = this.height + 'px';
        [this.back, this.front].forEach((layer) => {
            layer.setAttribute('width', this.width);
            layer.setAttribute('height', this.height);
        });
        this.drawEdges();
        this.updateCards();
        this.updateTools();
        this.renderEdgeList();
        this.renderMinimap();
    }

    /**
     * Chooses the layout for the width of the canvas.
     *
     * @param {number} width Width in pixels.
     */
    adapt(width) {
        // The margin keeps a scroll bar that comes and goes from switching the layout back and forth.
        const narrow = width < NARROW + (this.narrow ? 24 : 0);
        if (narrow !== this.narrow) {
            this.narrow = narrow;
            this.touch = narrow || window.matchMedia('(pointer: coarse)').matches;
            this.root.classList.toggle(PREFIX + 'narrow', narrow);
            this.root.classList.toggle(PREFIX + 'touch', this.touch);
            this.moveBank();
        }
        const vertical = this.orientation === 'vertical' || (this.orientation === 'auto' && narrow);
        let Type = vertical ? VerticalLayout : HorizontalLayout;
        if (!this.axis.real) {
            Type = FreeLayout;
        }
        if (!(this.layout instanceof Type)) {
            this.layout = new Type(this);
            this.zoom = 1;
            this.stage.style.removeProperty(`--${PREFIX}cardwidth`);
            this.root.classList.toggle(PREFIX + 'vertical', this.layout.vertical);
        }
    }

    /**
     * Puts the bank below the canvas on narrow screens, where it stays at the bottom of the window, and above it on others.
     */
    moveBank() {
        const wrap = this.bank.parentElement;
        const sheet = this.narrow && !this.readonly;
        const focused = wrap.contains(document.activeElement) ? document.activeElement : null;
        wrap.classList.toggle(PREFIX + 'sheet', sheet);
        if (sheet) {
            this.region('minimap').after(wrap);
        } else if (wrap.nextElementSibling !== this.viewport) {
            this.viewport.before(wrap);
        }
        if (focused) {
            focused.focus({preventScroll: true});
        }
    }

    /**
     * Moves the card elements into the bank or the stage, in reading order, without losing the focus.
     */
    sortCards() {
        const focused = this.root.contains(document.activeElement) ? document.activeElement : null;
        const placed = [...this.places.keys()].sort((a, b) => this.places.get(a).x - this.places.get(b).x || a - b);
        const unplaced = [...this.cards.keys()].filter((number) => !this.places.has(number));
        const sync = (parent, numbers, before) => {
            const wanted = numbers.map((number) => this.cards.get(number).element);
            const current = [...parent.children].filter((child) => child.dataset.card);
            if (wanted.length !== current.length || wanted.some((element, index) => element !== current[index])) {
                wanted.forEach((element) => parent.insertBefore(element, before));
            }
        };
        const empty = this.bank.querySelector(`.${PREFIX}bankempty`);
        if (empty) {
            empty.remove();
        }
        sync(this.stage, placed, this.front);
        sync(this.bank, unplaced, null);
        if (!unplaced.length && this.cards.size && !this.readonly) {
            this.bank.append(html('span', PREFIX + 'bankempty', this.strings.bankempty));
        }
        this.bank.querySelectorAll(`.${PREFIX}card`).forEach((element) => element.removeAttribute('style'));
        if (focused && focused !== document.activeElement && this.root.contains(focused)) {
            focused.focus({preventScroll: true});
        }
    }

    /**
     * Number of the lane a card is shown in.
     *
     * @param {number|undefined} lane Stored lane.
     * @returns {number|null}
     */
    laneOf(lane) {
        if (!this.lanes.length) {
            return null;
        }
        return this.lanes.some((candidate) => candidate.number === lane) ? lane : this.lanes[0].number;
    }

    /**
     * Draws the arrows, the tolerance handles and the drop marker layer.
     */
    drawEdges() {
        this.front.replaceChildren(this.marker);
        if (this.hasedges) {
            this.edges.forEach((edge) => this.drawEdge(edge, this.edgeState(edge)));
            (this.review ? this.review.missed : []).forEach((edge) => this.drawEdge(edge, 'missed', edge.label));
        }
        if (this.author && this.axis.real) {
            this.boxes.forEach((box, number) => this.drawHandles(box, number));
        }
        if (!this.readonly) {
            this.boxes.forEach((box, number) => this.drawEndHandle(box, number));
        }
        this.layout.overlay();
    }

    /**
     * Draws the handle that moves the end of a period.
     *
     * @param {object} box Card box.
     * @param {number} number Card number.
     */
    drawEndHandle(box, number) {
        const place = this.places.get(number);
        if (!this.isPeriod(number) || place.x2 === undefined) {
            return;
        }
        const {x, y} = this.layout.point(box.band, place.x2);
        const handle = svg('g', {'class': `${PREFIX}endhandle${this.endmode === number ? ' ' + PREFIX + 'active' : ''}`,
            'data-endhandle': number});
        handle.append(svg('circle', {cx: x, cy: y, r: this.touch ? 22 : 12, 'class': PREFIX + 'handlearea'}),
            svg('circle', {cx: x, cy: y, r: 7}));
        handle.addEventListener('pointerdown', (event) => this.dragEnd(event, number));
        this.front.append(handle);
    }

    /**
     * Draws one arrow.
     *
     * @param {object} edge Arrow.
     * @param {string} state Review state.
     * @param {string} text Label text, when it is not one of the labels of the response.
     */
    drawEdge(edge, state, text = this.labels[edge.label] || '') {
        const from = this.boxes.get(edge.from);
        const to = this.boxes.get(edge.to);
        if (!from || !to) {
            return;
        }
        const obstacles = [...this.boxes.values(), ...this.outlines];
        const shape = this.layout.arrow(from, to, obstacles, (this.front.childElementCount - 1) % 3 * 16);
        const selected = state !== 'missed' && this.selected === edgeKey(edge);
        const group = svg('g', {'class': `${PREFIX}edge ${PREFIX}is-${state}${selected ? ' ' + PREFIX + 'selected' : ''}`});
        group.append(
            svg('path', {d: shape.line, 'class': PREFIX + 'edgehit'}),
            svg('path', {d: shape.line, 'class': PREFIX + 'edgeline'}),
            svg('path', {d: shape.head, 'class': PREFIX + 'edgehead'})
        );
        if (text) {
            group.append(svg('text', {x: shape.x, y: shape.y, 'text-anchor': shape.anchor || 'middle',
                'class': PREFIX + 'edgelabel'}, text));
        }
        group.addEventListener('click', () => this.clickEdge(edge, state));
        this.front.append(group);
    }

    /**
     * Draws the handles that change the tolerance of a card.
     *
     * @param {object} box Card box.
     * @param {number} number Card number.
     */
    drawHandles(box, number) {
        this.layout.handles(number, box.band, this.touch ? 44 : 24).forEach(({bar, area}) => {
            const handle = svg('g', {'class': PREFIX + 'handle', 'data-handle': number});
            handle.append(svg('rect', {...area, 'class': PREFIX + 'handlearea'}), svg('rect', {...bar, rx: 3}));
            handle.addEventListener('pointerdown', (event) => this.dragHandle(event, number));
            this.front.append(handle);
        });
    }

    /**
     * Review state of a card.
     *
     * @param {number} number Card number.
     * @returns {string}
     */
    stateOf(number) {
        const info = this.review && this.review.cards[number];
        const state = (info && STATES[info.status]) || 'neutral';
        return state === 'correct' && info.lanecorrect === false ? 'partial' : state;
    }

    /**
     * Review state of an arrow.
     *
     * @param {object} edge Arrow.
     * @returns {string}
     */
    edgeState(edge) {
        const info = this.review && this.review.edges[edgeKey(edge)];
        return (info && STATES[info.status]) || 'neutral';
    }

    /**
     * Text that describes where a card is.
     *
     * @param {number} number Card number.
     * @returns {string}
     */
    describe(number) {
        const card = this.cards.get(number).title;
        const place = this.places.get(number);
        if (!place) {
            return this.readonly ? card : fill(this.strings.cardunplaced, card);
        }
        if (!this.axis.real) {
            return fill(this.strings.cardplacedfree, {card, x: Math.round(place.x * 100), y: Math.round(place.y * 100)});
        }
        const position = place.x2 === undefined ? this.axis.format(place.x)
            : fill(this.strings.period, {start: this.axis.format(place.x), end: this.axis.format(place.x2)});
        const number2 = this.laneOf(place.l);
        const lane = this.lanes.find((candidate) => candidate.number === number2);
        return lane ? fill(this.strings.cardplacedlane, {card, position, lane: lane.label})
            : fill(this.strings.cardplaced, {card, position});
    }

    /**
     * Updates labels, states and ports of the card elements.
     */
    updateCards() {
        this.cards.forEach(({element}, number) => {
            const info = (this.review && this.review.cards[number]) || {};
            const placed = this.places.has(number);
            const lines = [info.statustext, info.deltatext].filter(Boolean);
            const status = element.querySelector(`.${PREFIX}cardstatus`);
            status.textContent = lines.join(' · ');
            status.hidden = !lines.length;
            ['correct', 'partial', 'incorrect'].forEach((state) =>
                element.classList.toggle(PREFIX + 'is-' + state, placed && this.stateOf(number) === state));
            element.classList.toggle(PREFIX + 'source', this.connect.from === number);
            element.classList.toggle(PREFIX + 'chosen', this.chosen === number);
            element.setAttribute('aria-label', [this.describe(number)].concat(lines).join('. '));
            element.querySelectorAll('[data-port]').forEach((port) => {
                port.hidden = this.readonly || !this.hasedges || !placed;
            });
        });
    }

    /**
     * Updates the state of the toolbar buttons.
     */
    updateTools() {
        this.region('zoomout').disabled = this.zoom <= 1;
        this.region('zoomin').disabled = this.zoom >= MAXZOOM;
        if (this.region('undo')) {
            this.region('undo').disabled = !this.history.past.length;
            this.region('redo').disabled = !this.history.future.length;
        }
        const button = this.region('connect');
        if (button) {
            button.setAttribute('aria-pressed', String(this.connect.active));
            button.classList.toggle('active', this.connect.active);
            this.region('removeedge').hidden = !this.selected;
        }
        this.root.classList.toggle(PREFIX + 'connecting', this.connect.active);
    }

    /**
     * Draws the overview strip shown while zoomed in.
     */
    renderMinimap() {
        const map = this.region('minimap');
        // A vertical axis scrolls like the page and needs no strip.
        map.hidden = this.zoom <= 1 || this.layout.vertical;
        if (map.hidden) {
            return;
        }
        map.replaceChildren(...overview(this));
    }

    /**
     * Lists the arrows as text below the canvas, with controls to change them.
     */
    renderEdgeList() {
        const region = this.region('edgelist');
        region.hidden = !this.hasedges;
        if (region.hidden) {
            return;
        }
        const active = document.activeElement;
        const focus = region.contains(active) ? active.dataset.control : null;
        const list = html('ul', 'list-unstyled mb-0');
        this.edges.forEach((edge) => list.append(this.buildEdgeRow(edge)));
        (this.review ? this.review.missed : []).forEach((edge) => {
            const row = html('li', `${PREFIX}edgerow ${PREFIX}is-missed`);
            row.append(html('span', '', this.describeEdge(edge, edge.label)),
                html('span', PREFIX + 'edgestatus', [this.strings.edgemissed, edge.feedback].filter(Boolean).join('. ')));
            list.append(row);
        });
        const heading = html('div', 'fw-bold small', this.strings.edgelistheading);
        region.replaceChildren(heading, list);
        if (!list.children.length) {
            list.append(html('li', 'small text-body-secondary', this.readonly ? '–' : this.strings.edgelistempty));
        }
        const target = focus && region.querySelector(`[data-control="${CSS.escape(focus)}"]`);
        if (target) {
            target.focus({preventScroll: true});
        }
    }

    /**
     * Text of an arrow such as "Drought → Crop failure (Direct cause)".
     *
     * @param {object} edge Arrow.
     * @param {string} label Label text.
     * @returns {string}
     */
    describeEdge(edge, label = this.labels[edge.label] || '') {
        return fill(this.strings.edgedescription, this.edgeNames(edge)) + (label ? ` (${label})` : '');
    }

    /**
     * Titles of the two cards of an arrow.
     *
     * @param {object} edge Arrow.
     * @returns {object}
     */
    edgeNames(edge) {
        const title = (number) => this.cards.has(number) ? this.cards.get(number).title : '?';
        return {from: title(edge.from), to: title(edge.to)};
    }

    /**
     * Builds a row of the arrow list.
     *
     * @param {object} edge Arrow.
     * @returns {HTMLElement}
     */
    buildEdgeRow(edge) {
        const key = edgeKey(edge);
        const info = (this.review && this.review.edges[key]) || {};
        const row = html('li', `${PREFIX}edgerow ${PREFIX}is-${this.edgeState(edge)}`);
        const name = fill(this.strings.edgedescription, this.edgeNames(edge));
        row.append(html('span', '', this.readonly ? this.describeEdge(edge) : name));
        const status = [info.statustext, info.feedback].filter(Boolean).join('. ');
        if (status) {
            row.append(html('span', PREFIX + 'edgestatus', status));
        }
        if (this.readonly) {
            return row;
        }
        if (this.labels.length) {
            const select = html('select', 'form-select form-select-sm w-auto');
            this.fillLabels(select);
            select.value = edge.label;
            select.dataset.control = 'label' + key;
            select.setAttribute('aria-label', fill(this.strings.edgelabelfor, name));
            select.addEventListener('change', () => this.setEdgeLabel(edge, Number(select.value)));
            row.append(select);
        }
        const remove = html('button', 'btn btn-outline-danger btn-sm', this.strings.removeedge);
        remove.type = 'button';
        remove.dataset.control = 'remove' + key;
        remove.setAttribute('aria-label', fill(this.strings.removeedgefor, name));
        remove.addEventListener('click', () => this.removeEdge(edge));
        row.append(remove);
        return row;
    }

    // Changes.

    /**
     * Announces a message to screen readers.
     *
     * @param {string} text Message.
     */
    announce(text) {
        this.region('live').textContent = text;
    }

    /**
     * Redraws and reports a change.
     *
     * @param {object} change What changed.
     */
    changed(change) {
        this.render();
        this.onChange(change);
        this.history.record(this.snapshot(), this.gesture);
        this.updateTools();
    }

    /**
     * Copy of everything the user can change.
     *
     * @returns {object}
     */
    snapshot() {
        return {
            places: new Map([...this.places].map(([number, place]) => [number, {...place}])),
            edges: this.edges.map((edge) => ({...edge})),
            tolerances: new Map(this.tolerances),
        };
    }

    /**
     * Text that is the same for two states between which nothing relevant changed.
     *
     * @returns {string}
     */
    fingerprint() {
        const {type, min, max} = this.axis;
        return JSON.stringify([
            this.mode, type, min, max, this.lanes.map((lane) => lane.number), this.labels,
            [...this.cards.values()].map((card) => [card.number, card.distractor]),
            [...this.places].map(([number, place]) => [number, place.x, place.y, this.laneOf(place.l), place.x2])
                .sort((a, b) => a[0] - b[0]),
            this.edges.map((edge) => edgeKey(edge) + ':' + edge.label).sort(),
            [...this.tolerances].filter(([, tolerance]) => tolerance).sort((a, b) => a[0] - b[0]),
        ]);
    }

    /**
     * Undoes the last change or repeats an undone one.
     *
     * @param {boolean} back True to undo, false to repeat.
     */
    travel(back) {
        const before = this.snapshot();
        const state = back ? this.history.undo() : this.history.redo();
        if (!state) {
            return;
        }
        const focused = document.activeElement;
        Object.assign(this, {places: new Map([...state.places].map(([number, place]) => [number, {...place}])),
            edges: state.edges.map((edge) => ({...edge})), tolerances: new Map(state.tolerances), chosen: null, selected: null});
        this.connect = {active: false, sticky: false, from: null};
        if (!this.places.has(this.endmode)) {
            this.endmode = null;
        }
        this.render();
        this.onChange({type: 'restore', before});
        this.announce(fill(back ? this.strings.undone : this.strings.redone, this.describeChange(before)));
        // A button loses the focus when it is disabled.
        const buttons = [this.region('undo'), this.region('redo')];
        if (buttons.includes(focused) && focused.disabled) {
            buttons.find((button) => button !== focused).focus({preventScroll: true});
        }
    }

    /**
     * Text about the first difference between an earlier state and the current one.
     *
     * @param {object} before Earlier state.
     * @returns {string}
     */
    describeChange(before) {
        const place = (places, number) => JSON.stringify(places.get(number));
        const moved = [...this.cards.keys()].find((number) => place(before.places, number) !== place(this.places, number));
        if (moved) {
            return this.describe(moved);
        }
        const earlier = new Map(before.edges.map((edge) => [edgeKey(edge), edge]));
        const changed = this.edges.find((edge) => !earlier.has(edgeKey(edge)) || earlier.get(edgeKey(edge)).label !== edge.label);
        if (changed) {
            return earlier.has(edgeKey(changed))
                ? fill(this.strings.edgelabelchanged, this.labels[changed.label] || this.strings.nolabel)
                : fill(this.strings.edgeadded, this.edgeNames(changed));
        }
        const removed = before.edges.find((edge) => !this.findEdge(edgeKey(edge)));
        if (removed) {
            return fill(this.strings.edgeremoved, this.edgeNames(removed));
        }
        const number = [...this.cards.keys()].find((key) => before.tolerances.get(key) !== this.tolerances.get(key));
        return number ? this.describeTolerance(number) : '';
    }

    /**
     * Puts a card on the canvas or moves it.
     *
     * @param {number} number Card number.
     * @param {object} place Position: x and either l (lane) or y.
     */
    place(number, place) {
        const card = this.cards.get(number);
        if (card.distractor) {
            this.announce(fill(this.strings.cannotplace, card.title));
            return;
        }
        this.places.set(number, this.cleanPlace(place, number));
        this.changed({type: 'place', number});
        this.reveal(number);
        this.announce(this.describe(number));
    }

    /**
     * Whether a card stands for a period with a start and an end.
     *
     * @param {number|null} number Card number.
     * @returns {boolean}
     */
    isPeriod(number) {
        const card = this.cards.get(number);
        return Boolean(card && card.duration && this.axis.real);
    }

    /**
     * Brings a position into the allowed range.
     *
     * A period keeps its length when it moves. One that comes from the bank is one major tick long.
     *
     * @param {object} place Raw position.
     * @param {number|null} number Card number, to give a period its end.
     * @returns {object}
     */
    cleanPlace(place, number = null) {
        if (!this.axis.real) {
            const round = (value) => Number(clamp(value, 0, 1).toFixed(5));
            return {x: round(place.x), y: round(place.y ?? 0.5)};
        }
        const clean = {x: this.axis.normalise(place.x)};
        if (this.lanes.length) {
            clean.l = this.laneOf(place.l);
        }
        if (this.isPeriod(number)) {
            const old = this.places.get(number);
            let end = place.x2;
            if (end === undefined) {
                end = old && old.x2 !== undefined ? clean.x + old.x2 - old.x : clean.x + this.axis.tick;
            }
            clean.x2 = this.axis.normalise(Math.max(end, clean.x));
        }
        return clean;
    }

    /**
     * Moves the end of a period.
     *
     * @param {number} number Card number.
     * @param {number} value Raw end.
     */
    setEnd(number, value) {
        const place = this.places.get(number);
        const end = this.axis.normalise(Math.max(value, place.x));
        if (end === place.x2) {
            return;
        }
        this.places.set(number, {...place, x2: end});
        this.changed({type: 'place', number});
        this.announce(this.describe(number));
    }

    /**
     * Drags the end of a period.
     *
     * @param {PointerEvent} start Pointer event.
     * @param {number} number Card number.
     */
    dragEnd(start, number) {
        start.preventDefault();
        start.stopPropagation();
        this.gesture = {};
        this.track(start, (event) => this.setEnd(number, this.layout.valueAt(event)), () => {
            this.gesture = null;
            this.ignoreClick();
        });
    }

    /**
     * Lets the arrow keys move the end of a period, or the whole card again.
     *
     * @param {number} number Card number.
     */
    toggleEndMode(number) {
        if (!this.isPeriod(number) || !this.places.has(number)) {
            return;
        }
        this.endmode = this.endmode === number ? null : number;
        this.drawEdges();
        const title = this.cards.get(number).title;
        this.announce(fill(this.endmode === number ? this.strings.endmodeon : this.strings.endmodeoff, title));
    }

    /**
     * Returns a card to the bank together with its arrows.
     *
     * @param {number} number Card number.
     */
    unplace(number) {
        if (!this.places.delete(number)) {
            return;
        }
        const removed = this.edges.filter((edge) => edge.from === number || edge.to === number);
        this.edges = this.edges.filter((edge) => !removed.includes(edge));
        if (this.connect.from === number) {
            this.connect.from = null;
        }
        if (this.endmode === number) {
            this.endmode = null;
        }
        if (this.selected && !this.findEdge(this.selected)) {
            this.selected = null;
        }
        this.changed({type: 'unplace', number, removed});
        this.announce(fill(this.strings.cardreturned, this.cards.get(number).title));
    }

    /**
     * Scrolls the canvas so that a card is visible.
     *
     * @param {number} number Card number.
     */
    reveal(number) {
        const box = this.boxes.get(number);
        if (!box) {
            return;
        }
        const {scrollLeft, clientWidth, scrollTop, clientHeight} = this.viewport;
        if (box.left < scrollLeft || box.left + box.width > scrollLeft + clientWidth) {
            this.viewport.scrollLeft = box.left + box.width / 2 - clientWidth / 2;
        }
        if (box.top < scrollTop || box.top + box.height > scrollTop + clientHeight) {
            this.viewport.scrollTop = box.top - 40;
        }
        // On narrow screens the page scrolls instead of the canvas.
        const {element} = this.cards.get(number);
        if (this.narrow && element === document.activeElement) {
            element.scrollIntoView({block: 'nearest', inline: 'nearest'});
        }
    }

    /**
     * Finds an arrow by its key.
     *
     * @param {string} key Key.
     * @returns {object|undefined}
     */
    findEdge(key) {
        return this.edges.find((edge) => edgeKey(edge) === key);
    }

    /**
     * Adds an arrow.
     *
     * @param {number} from Cause card number.
     * @param {number} to Effect card number.
     */
    addEdge(from, to) {
        const edge = {from, to, label: this.labels.length ? Number(this.region('labelselect').value) : -1};
        if (this.findEdge(edgeKey(edge))) {
            this.render();
            this.announce(fill(this.strings.edgeexists, this.edgeNames(edge)));
            return;
        }
        this.edges.push(edge);
        this.changed({type: 'edgeadd', edge});
        this.announce(fill(this.strings.edgeadded, this.edgeNames(edge)));
    }

    /**
     * Removes an arrow.
     *
     * @param {object} edge Arrow.
     */
    removeEdge(edge) {
        this.edges = this.edges.filter((candidate) => candidate !== edge);
        if (this.selected === edgeKey(edge)) {
            this.selected = null;
        }
        this.changed({type: 'edgeremove', edge});
        this.announce(fill(this.strings.edgeremoved, this.edgeNames(edge)));
        // The control that had the focus is gone.
        const next = this.region('edgelist').querySelector('button') || this.region('connect');
        next.focus({preventScroll: true});
    }

    /**
     * Changes the label of an arrow.
     *
     * @param {object} edge Arrow.
     * @param {number} label Label index, -1 for none.
     */
    setEdgeLabel(edge, label) {
        edge.label = label;
        this.changed({type: 'edgelabel', edge});
        this.announce(fill(this.strings.edgelabelchanged, this.labels[label] || this.strings.nolabel));
    }

    /**
     * Selects an arrow, or shows its feedback in review.
     *
     * @param {object} edge Arrow.
     * @param {string} state Review state.
     */
    clickEdge(edge, state) {
        if (this.readonly) {
            const info = state === 'missed' ? {statustext: this.strings.edgemissed, feedback: edge.feedback}
                : (this.review && this.review.edges[edgeKey(edge)]) || {};
            const text = state === 'missed' ? this.describeEdge(edge, edge.label) : this.describeEdge(edge);
            this.showFeedback([text, info.statustext, info.feedback]);
            return;
        }
        this.selected = this.selected === edgeKey(edge) ? null : edgeKey(edge);
        this.render();
        if (this.selected) {
            this.region('labelselect').value = edge.label;
            this.region('removeedge').focus({preventScroll: true});
            this.announce(fill(this.strings.edgeselected, this.edgeNames(edge)));
        }
    }

    /**
     * Shows feedback below the canvas.
     *
     * @param {string[]} parts Text parts, empty ones are skipped.
     */
    showFeedback(parts) {
        const box = this.region('feedbackbox');
        if (box) {
            box.textContent = parts.filter(Boolean).join(' · ');
            box.hidden = false;
        }
    }

    /**
     * Changes the tolerance of a card.
     *
     * @param {number} number Card number.
     * @param {number} tolerance New tolerance.
     */
    setTolerance(number, tolerance) {
        const value = Number(clamp(tolerance, 0, this.axis.max - this.axis.min).toFixed(6));
        this.tolerances.set(number, value);
        this.changed({type: 'tolerance', number});
        this.announce(this.describeTolerance(number));
    }

    /**
     * Text about the tolerance of a card.
     *
     * @param {number} number Card number.
     * @returns {string}
     */
    describeTolerance(number) {
        return fill(this.strings.tolerancechanged,
            {card: this.cards.get(number).title, tolerance: this.axis.formatDistance(this.tolerances.get(number) || 0)});
    }

    // Choosing a card first and its place second, for touch screens and for everyone who cannot drag.

    /**
     * Chooses the card that the next click or tap on the canvas places.
     *
     * @param {number|null} number Card number, null for none.
     */
    choose(number) {
        this.chosen = number;
        this.updateCards();
        if (number === null) {
            this.announce(this.strings.cardpickcancelled);
            return;
        }
        const text = this.places.has(number) ? this.strings.cardpickedplaced : this.strings.cardpicked;
        this.announce(fill(text, this.cards.get(number).title));
    }

    /**
     * Uses a click or tap beside the cards as the place for the chosen card.
     *
     * @param {MouseEvent} event Click.
     */
    clickArea(event) {
        const number = this.chosen;
        if (this.readonly || number === null || event.target.closest(`.${PREFIX}edge`)) {
            return;
        }
        this.chosen = null;
        if (this.stage.contains(event.target)) {
            this.place(number, this.layout.placeAt(event, this.cards.get(number).element));
        } else {
            this.unplace(number);
        }
        // Nothing was changed if the card could not be placed or was in the bank already.
        this.updateCards();
    }

    // Arrow drawing mode.

    /**
     * Starts drawing arrows.
     *
     * @param {number|null} from Card the arrow starts from, or null to choose it first.
     * @param {boolean} sticky Whether to stay in this mode after an arrow.
     */
    startConnect(from, sticky) {
        this.connect = {active: true, sticky, from};
        this.chosen = null;
        this.render();
        this.announce(from ? fill(this.strings.connectstart, this.cards.get(from).title) : this.strings.connectchoosesource);
    }

    /**
     * Stops drawing arrows.
     */
    stopConnect() {
        this.connect = {active: false, sticky: false, from: null};
        this.render();
        this.announce(this.strings.connectcancelled);
    }

    /**
     * Uses a card as start or end of an arrow.
     *
     * @param {number} number Card number.
     */
    pick(number) {
        const {from, sticky} = this.connect;
        if (!this.places.has(number) || from === number) {
            return;
        }
        if (!from) {
            this.startConnect(number, sticky);
            return;
        }
        this.connect = {active: sticky, sticky, from: null};
        this.addEdge(from, number);
    }

    // Zoom.

    /**
     * Changes the zoom and keeps a point of the canvas in place.
     *
     * @param {number} zoom New zoom factor.
     * @param {number} anchor Offset in the visible part that stays in place.
     */
    setZoom(zoom, anchor = this.layout.visible / 2) {
        const position = (this.layout.scroll + anchor) / this.layout.extent;
        this.zoom = clamp(zoom, 1, MAXZOOM);
        this.render();
        this.layout.scroll = position * this.layout.extent - anchor;
        this.render();
    }

    // Pointer.

    /**
     * Follows the pointer until it is released. Other fingers on the screen do not take part.
     *
     * @param {PointerEvent} start Event that started the gesture.
     * @param {Function} move Called for every move.
     * @param {Function} end Called with the last event and whether the gesture was completed.
     */
    track(start, move, end) {
        const follow = (event) => {
            if (event.pointerId === start.pointerId) {
                move(event);
            }
        };
        const stop = (event) => {
            if (event.pointerId !== start.pointerId) {
                return;
            }
            document.removeEventListener('pointermove', follow);
            document.removeEventListener('pointerup', stop);
            document.removeEventListener('pointercancel', stop);
            end(event, event.type === 'pointerup');
        };
        document.addEventListener('pointermove', follow);
        document.addEventListener('pointerup', stop);
        document.addEventListener('pointercancel', stop);
    }

    /**
     * Whether a point lies inside an element.
     *
     * @param {HTMLElement} element Element.
     * @param {PointerEvent} event Pointer event.
     * @returns {boolean}
     */
    inside(element, event) {
        const rect = element.getBoundingClientRect();
        return event.clientX >= rect.left && event.clientX <= rect.right
            && event.clientY >= rect.top && event.clientY <= rect.bottom;
    }

    /**
     * Shows where a dragged card would land.
     *
     * @param {object|null} place Position, or null to hide the marker.
     */
    mark(place) {
        this.marker.replaceChildren();
        if (place) {
            this.layout.mark(place);
        }
    }

    /**
     * Starts dragging a card once the pointer has moved a little.
     *
     * @param {PointerEvent} start Pointer event.
     * @param {number} number Card number.
     */
    dragCard(start, number) {
        const {element} = this.cards.get(number);
        const rect = element.getBoundingClientRect();
        const box = this.boxes.get(number);
        const grab = {x: start.clientX - rect.left, y: start.clientY - rect.top};
        const centre = this.layout.grab(start, box, rect);
        let shadow = null;
        const target = (event) => this.cleanPlace(this.layout.placeAt(
            {clientX: event.clientX - centre.x, clientY: event.clientY - centre.y}, element));
        this.track(start, (event) => {
            if (!shadow) {
                if (Math.hypot(event.clientX - start.clientX, event.clientY - start.clientY) < 5) {
                    return;
                }
                shadow = this.createShadow(element, rect.width);
            }
            shadow.style.left = event.clientX - grab.x + 'px';
            shadow.style.top = event.clientY - grab.y + 'px';
            const over = this.inside(this.viewport, event);
            if (over) {
                this.scrollAtEdge(event);
            }
            this.mark(over ? target(event) : null);
        }, (event, completed) => {
            if (!shadow) {
                return;
            }
            shadow.remove();
            element.classList.remove(PREFIX + 'dragging');
            this.mark(null);
            this.chosen = null;
            this.updateCards();
            this.ignoreClick();
            if (completed) {
                this.drop(event, number, target);
            }
        });
    }

    /**
     * Ignores the click that the browser reports at the end of a drag.
     */
    ignoreClick() {
        this.dragged = true;
        setTimeout(() => {
            this.dragged = false;
        });
    }

    /**
     * Finishes a drag.
     *
     * @param {PointerEvent} event Pointer event.
     * @param {number} number Card number.
     * @param {Function} target Position for a pointer event.
     */
    drop(event, number, target) {
        if (this.inside(this.viewport, event)) {
            this.place(number, target(event));
        } else if (this.inside(this.bank.parentElement, event)) {
            this.unplace(number);
        }
    }

    /**
     * Creates the copy of a card that follows the pointer.
     *
     * @param {HTMLElement} element Card element.
     * @param {number} width Width in pixels.
     * @returns {HTMLElement}
     */
    createShadow(element, width) {
        const shadow = element.cloneNode(true);
        shadow.querySelectorAll('[id]').forEach((child) => child.removeAttribute('id'));
        shadow.removeAttribute('data-card');
        shadow.setAttribute('aria-hidden', 'true');
        shadow.classList.add(PREFIX + 'shadow');
        shadow.style.width = width + 'px';
        this.root.append(shadow);
        element.classList.add(PREFIX + 'dragging');
        return shadow;
    }

    /**
     * Scrolls the canvas while a card is held near its edge.
     *
     * @param {PointerEvent} event Pointer event.
     */
    scrollAtEdge(event) {
        const rect = this.viewport.getBoundingClientRect();
        if (event.clientX < rect.left + 30) {
            this.viewport.scrollLeft -= 12;
        } else if (event.clientX > rect.right - 30) {
            this.viewport.scrollLeft += 12;
        }
        if (event.clientY < rect.top + 30) {
            this.viewport.scrollTop -= 12;
        } else if (event.clientY > rect.bottom - 30) {
            this.viewport.scrollTop += 12;
        }
    }

    /**
     * Drags a tolerance handle.
     *
     * @param {PointerEvent} start Pointer event.
     * @param {number} number Card number.
     */
    dragHandle(start, number) {
        start.preventDefault();
        start.stopPropagation();
        const {x} = this.places.get(number);
        const step = this.axis.fineStep;
        this.gesture = {};
        this.track(start, (event) => {
            const value = this.layout.valueAt(event);
            const tolerance = Math.round(Math.abs(value - x) / step) * step;
            if (tolerance !== this.tolerances.get(number)) {
                this.setTolerance(number, tolerance);
            }
        }, () => {
            this.gesture = null;
            this.ignoreClick();
        });
    }

    /**
     * Moves the visible part of the canvas with the pointer.
     *
     * @param {PointerEvent} start Pointer event.
     */
    pan(start) {
        const {scrollLeft, scrollTop} = this.viewport;
        this.track(start, (event) => {
            this.viewport.scrollLeft = scrollLeft - (event.clientX - start.clientX);
            this.viewport.scrollTop = scrollTop - (event.clientY - start.clientY);
        }, (event) => {
            if (Math.hypot(event.clientX - start.clientX, event.clientY - start.clientY) >= 5) {
                this.ignoreClick();
            }
        });
    }

    /**
     * Handles a press on the canvas or the bank.
     *
     * @param {PointerEvent} event Pointer event.
     */
    press(event) {
        if (event.button !== 0 || event.target.closest(CONTROLS)) {
            return;
        }
        const element = event.target.closest('[data-card]');
        if (element && !this.readonly && !this.connect.active) {
            const number = Number(element.dataset.card);
            // A finger scrolls the page unless the card was chosen with a tap before.
            if (event.pointerType === 'mouse' || this.chosen === number) {
                this.dragCard(event, number);
            }
        } else if (!element && this.stage.contains(event.target) && event.pointerType === 'mouse'
                && !event.target.closest(`.${PREFIX}edge`)) {
            this.pan(event);
        }
    }

    /**
     * Handles a click or tap on the canvas or the bank.
     *
     * @param {MouseEvent} event Click.
     */
    click(event) {
        const element = event.target.closest('[data-card]');
        if (this.dragged) {
            return;
        }
        if (!element) {
            this.clickArea(event);
            return;
        }
        const number = Number(element.dataset.card);
        const port = event.target.closest('[data-port]');
        if (this.readonly) {
            this.showCardFeedback(number);
        } else if (this.connect.active) {
            this.pick(number);
        } else if (port && port.dataset.port === 'out') {
            this.startConnect(number, false);
        } else if (!event.target.closest(CONTROLS)) {
            this.choose(this.chosen === number ? null : number);
        }
    }

    /**
     * Shows the feedback of a card in review.
     *
     * @param {number} number Card number.
     */
    showCardFeedback(number) {
        const info = this.review && this.review.cards[number];
        if (info && (info.feedback || info.statustext)) {
            this.showFeedback([this.cards.get(number).title, info.statustext, info.deltatext, info.feedback]);
        }
    }

    // Keyboard.

    /**
     * Handles a key press.
     *
     * @param {KeyboardEvent} event Key press.
     */
    key(event) {
        if (event.ctrlKey || event.metaKey || event.altKey) {
            this.historyKey(event);
            return;
        }
        const oncard = event.target.matches('[data-card]');
        const number = oncard ? Number(event.target.dataset.card) : null;
        if (this.readonly) {
            if (oncard && event.key === 'Enter') {
                this.showCardFeedback(number);
            }
            return;
        }
        const handled = this.commonKey(event) || (oncard && (this.cardKey(event, number) || this.moveKey(event, number)));
        if (handled) {
            event.preventDefault();
        }
    }

    /**
     * Keys for undo and redo.
     *
     * @param {KeyboardEvent} event Key press with a modifier.
     */
    historyKey(event) {
        const key = event.key.toLowerCase();
        if (this.readonly || event.altKey || !['z', 'y'].includes(key)) {
            return;
        }
        event.preventDefault();
        this.travel(key === 'z' && !event.shiftKey);
    }

    /**
     * Keys that work anywhere on the canvas.
     *
     * @param {KeyboardEvent} event Key press.
     * @returns {boolean} Whether the key was used.
     */
    commonKey(event) {
        if (event.key === 'Escape' && this.connect.active) {
            this.stopConnect();
            return true;
        }
        if (event.key === 'Escape' && this.chosen !== null) {
            this.choose(null);
            return true;
        }
        const button = this.region('removeedge');
        if (event.key === 'Delete' && this.selected && event.target === button) {
            this.removeEdge(this.findEdge(this.selected));
            return true;
        }
        return false;
    }

    /**
     * Keys that act on the focused card.
     *
     * @param {KeyboardEvent} event Key press.
     * @param {number} number Card number.
     * @returns {boolean} Whether the key was used.
     */
    cardKey(event, number) {
        const placed = this.places.has(number);
        const actions = {
            'Enter': () => this.activate(number),
            ' ': () => this.activate(number),
            'Delete': () => this.unplace(number),
            'Backspace': () => this.unplace(number),
            'c': () => placed && this.hasedges && this.startConnect(number, false),
            'e': () => this.toggleEndMode(number),
            '+': () => this.nudgeTolerance(number, 1),
            '-': () => this.nudgeTolerance(number, -1),
        };
        const name = event.key.length === 1 ? event.key.toLowerCase() : event.key;
        const action = actions[name];
        // A key that is held down acts once, apart from the tolerance, which goes step by step.
        if (action && (!event.repeat || ['+', '-'].includes(name))) {
            action();
        }
        return Boolean(action);
    }

    /**
     * Enter or Space on a card: finish an arrow, or place the card in the visible area.
     *
     * @param {number} number Card number.
     */
    activate(number) {
        if (this.connect.active) {
            this.pick(number);
        } else if (!this.places.has(number)) {
            this.chosen = null;
            this.place(number, this.layout.middle());
            this.cards.get(number).element.focus({preventScroll: true});
        }
    }

    /**
     * Widens or narrows the tolerance of a card by one step.
     *
     * @param {number} number Card number.
     * @param {number} direction 1 or -1.
     */
    nudgeTolerance(number, direction) {
        if (this.author && this.axis.real && this.places.has(number)) {
            this.setTolerance(number, (this.tolerances.get(number) || 0) + direction * this.axis.fineStep);
        }
    }

    /**
     * Arrow keys on a placed card.
     *
     * @param {KeyboardEvent} event Key press.
     * @param {number} number Card number.
     * @returns {boolean} Whether the key was used.
     */
    moveKey(event, number) {
        const place = this.places.get(number);
        const delta = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[event.key];
        if (!place || !delta) {
            return false;
        }
        if (this.endmode === number && place.x2 !== undefined) {
            // Only the keys along the axis move the end.
            const moved = this.layout.nudge({x: place.x2, l: place.l}, delta, event.shiftKey);
            this.setEnd(number, moved.x);
            return true;
        }
        this.place(number, this.layout.nudge(place, delta, event.shiftKey));
        return true;
    }

    // Events.

    /**
     * Registers all event listeners.
     */
    listen() {
        [this.stage, this.bank].forEach((area) => {
            area.addEventListener('pointerdown', (event) => this.press(event));
            area.addEventListener('click', (event) => this.click(event));
            // Images and links would otherwise start a native drag.
            area.addEventListener('dragstart', (event) => event.preventDefault());
            // Media changes the size of a card when it arrives.
            area.addEventListener('load', () => this.render(), true);
        });
        this.root.addEventListener('keydown', (event) => this.key(event));
        this.listenTools();
        this.listenZoom();
        let width = 0;
        new ResizeObserver(() => {
            if (this.viewport.clientWidth !== width) {
                width = this.viewport.clientWidth;
                this.render();
            }
        }).observe(this.viewport);
    }

    /**
     * Registers the listeners of the undo buttons and arrow tools.
     */
    listenTools() {
        if (this.region('undo')) {
            this.region('undo').addEventListener('click', () => this.travel(true));
            this.region('redo').addEventListener('click', () => this.travel(false));
        }
        const button = this.region('connect');
        if (!button) {
            return;
        }
        button.addEventListener('click', () => {
            if (this.connect.active) {
                this.stopConnect();
            } else {
                this.startConnect(null, true);
            }
        });
        this.region('removeedge').addEventListener('click', () => this.removeEdge(this.findEdge(this.selected)));
        this.region('labelselect').addEventListener('change', (event) => {
            const edge = this.selected && this.findEdge(this.selected);
            if (edge) {
                this.setEdgeLabel(edge, Number(event.target.value));
            }
        });
    }

    /**
     * Registers the listeners for zoom, pinch, scroll and the overview strip.
     */
    listenZoom() {
        const zoom = (factor) => {
            this.setZoom(factor);
            this.announce(fill(this.strings.zoomlevel, Math.round(this.zoom * 100)));
        };
        this.region('zoomin').addEventListener('click', () => zoom(this.zoom * 1.5));
        this.region('zoomout').addEventListener('click', () => zoom(this.zoom / 1.5));
        this.region('zoomfit').addEventListener('click', () => zoom(1));
        this.viewport.addEventListener('wheel', (event) => {
            if (event.ctrlKey) {
                event.preventDefault();
                this.setZoom(this.zoom * Math.exp(-event.deltaY / 300),
                    this.layout.offset(event));
            }
        }, {passive: false});
        this.viewport.addEventListener('scroll', () => {
            this.renderMinimap();
            this.layout.follow();
        });
        this.listenPinch();
        const map = this.region('minimap');
        map.addEventListener('pointerdown', (start) => {
            const move = (event) => {
                const rect = map.getBoundingClientRect();
                this.viewport.scrollLeft = (event.clientX - rect.left) / rect.width * this.width
                    - this.viewport.clientWidth / 2;
            };
            start.preventDefault();
            move(start);
            this.track(start, move, () => undefined);
        });
    }

    /**
     * Registers the listeners for the pinch gesture.
     */
    listenPinch() {
        let pinch = null;
        const distance = (touches) => Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
        this.viewport.addEventListener('touchstart', (event) => {
            pinch = event.touches.length === 2 ? {distance: distance(event.touches), zoom: this.zoom} : null;
        }, {passive: true});
        this.viewport.addEventListener('touchmove', (event) => {
            if (pinch && event.touches.length === 2) {
                event.preventDefault();
                const [one, two] = event.touches;
                this.setZoom(pinch.zoom * distance(event.touches) / pinch.distance, this.layout.offset(
                    {clientX: (one.clientX + two.clientX) / 2, clientY: (one.clientY + two.clientY) / 2}));
            }
        }, {passive: false});
    }
}
