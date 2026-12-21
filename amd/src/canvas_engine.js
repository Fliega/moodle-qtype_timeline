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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {Axis} from 'qtype_timeline/axis';
import {arrow, html, stagger, svg, separate} from 'qtype_timeline/drawing';

const PREFIX = 'qtype_timeline-';
const PAD = 30;
const MAXZOOM = 20;
const FREEHEIGHT = 420;
const CONTROLS = 'a, button, input, select, textarea, audio, video, summary, [controls]';

const STRINGKEYS = ['bankempty', 'cannotplace', 'cardplaced', 'cardplacedfree', 'cardplacedlane', 'cardreturned', 'cardunplaced',
    'connectcancelled', 'connectchoosesource', 'connectstart', 'distractortag', 'edgeadded', 'edgedescription', 'edgeexists',
    'edgelabelchanged', 'edgelabelfor', 'edgelistempty', 'edgelistheading', 'edgemissed', 'edgeremoved', 'edgeselected',
    'nolabel', 'portin', 'portout', 'removeedge', 'removeedgefor', 'tolerancechanged', 'yearbce', 'zoomlevel'];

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
     * @param {object} config Mode, axis, lanes, labels, cards, response, readonly and optionally review and tolerances.
     */
    load(config) {
        this.mode = config.mode;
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
        this.edges = (config.response.e || []).map(([from, to, label, row]) => ({from, to, label, row}));
        if (this.selected && !this.findEdge(this.selected)) {
            this.selected = null;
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
            if (place && samelane && (info.status === 'correct' || Math.abs(place.x - info.target) < 1e-6)) {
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
        this.width = Math.round(width * this.zoom);
        this.stage.style.width = this.width + 'px';
        this.sortCards();
        this.boxes.clear();
        this.outlines = [];
        this.back.replaceChildren();
        if (this.axis.real) {
            this.layoutAxis();
        } else {
            this.layoutFree();
        }
        this.drawEdges();
        this.updateCards();
        this.updateTools();
        this.renderEdgeList();
        this.renderMinimap();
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
     * Horizontal position of an axis value on the stage.
     *
     * @param {number} value Axis value.
     * @returns {number}
     */
    toPixel(value) {
        return PAD + (value - this.axis.min) / (this.axis.max - this.axis.min) * (this.width - 2 * PAD);
    }

    /**
     * Axis value at a horizontal position of the stage.
     *
     * @param {number} pixel Position.
     * @returns {number}
     */
    toValue(pixel) {
        return this.axis.min + (pixel - PAD) / (this.width - 2 * PAD) * (this.axis.max - this.axis.min);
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
     * Everything that takes part in the axis layout: placed cards and review outlines.
     *
     * @returns {Array}
     */
    collectItems() {
        const items = [];
        const add = (element, x, lane, number, ghost) => items.push({element, number, ghost, lane: this.laneOf(lane),
            pin: this.toPixel(x), width: element.offsetWidth, height: element.offsetHeight});
        this.places.forEach((place, number) => add(this.cards.get(number).element, place.x, place.l, number, false));
        this.ghosts.forEach((ghost, number) => {
            const info = this.review.cards[number];
            add(ghost, info.target, info.targetlane, number, true);
        });
        return items;
    }

    /**
     * Lays out the lanes, cards and axis.
     */
    layoutAxis() {
        const items = this.collectItems();
        const lanes = this.lanes.length ? this.lanes : [{number: null, label: ''}];
        // Arrows pass above the cards, so they get some room there.
        const header = (this.lanes.length ? 24 : 6) + (this.hasedges ? 56 : 0);
        let top = 0;
        this.bands = lanes.map((lane) => {
            const inlane = items.filter((item) => item.lane === lane.number);
            const height = Math.max(this.lanes.length ? 92 : 170, header + stagger(inlane, this.width) + 26);
            const band = {lane, top, height, base: top + height - 8};
            this.drawBand(band);
            inlane.forEach((item) => this.placeItem(item, band));
            top += height;
            return band;
        });
        this.drawTicks(top);
        this.drawDeltas(items);
        this.setHeight(top + 44);
    }

    /**
     * Draws the background of a lane and its label.
     *
     * @param {object} band Lane band.
     */
    drawBand(band) {
        if (!this.lanes.length) {
            return;
        }
        const index = this.lanes.indexOf(band.lane);
        this.back.append(svg('rect', {x: 0, y: band.top, width: this.width, height: band.height,
            'class': PREFIX + 'lane' + (index % 2 ? ' ' + PREFIX + 'lanealt' : '')}));
        if (band.lane.color) {
            this.back.append(svg('rect', {x: 0, y: band.top, width: 6, height: band.height, fill: band.lane.color}));
        }
        const left = this.viewport.scrollLeft + 14;
        this.back.append(svg('text', {x: left, y: band.top + 17, 'class': PREFIX + 'lanelabel'}, band.lane.label));
    }

    /**
     * Positions a card or outline and draws its pin, leader line and tolerance.
     *
     * @param {object} item Layout item.
     * @param {object} band Lane band.
     */
    placeItem(item, band) {
        const top = band.base - 18 - item.rise - item.height;
        item.base = band.base;
        item.element.style.left = item.left + 'px';
        item.element.style.top = top + 'px';
        const state = item.ghost ? 'ghost' : this.stateOf(item.number);
        if (!item.ghost) {
            this.boxes.set(item.number, {left: item.left, top, width: item.width, height: item.height, pin: item.pin, band});
            this.drawTolerance(item, band);
        } else {
            this.outlines.push({left: item.left, top, width: item.width, height: item.height});
        }
        this.back.append(
            svg('line', {x1: item.pin, x2: item.pin, y1: top + item.height, y2: band.base,
                'class': `${PREFIX}leader ${PREFIX}is-${state}`}),
            svg('circle', {cx: item.pin, cy: band.base, r: 5, 'class': `${PREFIX}pin ${PREFIX}is-${state}`})
        );
    }

    /**
     * Draws the tolerance zone of a card in the author editor.
     *
     * @param {object} item Layout item.
     * @param {object} band Lane band.
     */
    drawTolerance(item, band) {
        if (!this.author) {
            return;
        }
        const {x} = this.places.get(item.number);
        const tolerance = this.tolerances.get(item.number) || 0;
        const left = this.toPixel(Math.max(this.axis.min, x - tolerance));
        const right = this.toPixel(Math.min(this.axis.max, x + tolerance));
        this.back.append(svg('rect', {x: left, y: band.top + 2, width: right - left, height: band.height - 4,
            'class': PREFIX + 'tolerance'}));
    }

    /**
     * Draws the axis line with its ticks and labels.
     *
     * @param {number} top Vertical position.
     */
    drawTicks(top) {
        const start = this.toPixel(this.axis.min);
        const end = this.toPixel(this.axis.max);
        this.back.append(svg('line', {x1: start, x2: end, y1: top + 4, y2: top + 4, 'class': PREFIX + 'axisline'}));
        const minors = this.axis.ticks(this.axis.minortick, 4000);
        if (minors.length && (end - start) / minors.length >= 3) {
            minors.forEach((value) => {
                const x = this.toPixel(value);
                this.back.append(svg('line', {x1: x, x2: x, y1: top + 4, y2: top + 9, 'class': PREFIX + 'tick'}));
            });
        }
        // Labels keep clear of each other: skip as many as the widest one needs.
        const ticks = this.axis.ticks(this.axis.tick).map((value) => ({x: this.toPixel(value), text: this.axis.format(value)}));
        const widest = Math.max(...ticks.map((tick) => tick.text.length)) * 7.5 + 10;
        const every = ticks.length > 1 ? Math.max(1, Math.ceil(widest / (ticks[1].x - ticks[0].x))) : 1;
        ticks.forEach((tick, index) => {
            this.back.append(svg('line', {x1: tick.x, x2: tick.x, y1: top + 4, y2: top + 15, 'class': PREFIX + 'tick'}));
            if (index % every === 0) {
                const last = tick.x + widest / 2 > this.width ? 'end' : 'middle';
                const anchor = index === 0 ? 'start' : last;
                const x = index === 0 ? tick.x - 6 : tick.x;
                this.back.append(svg('text', {x, y: top + 30, 'text-anchor': anchor, 'class': PREFIX + 'ticklabel'}, tick.text));
            }
        });
    }

    /**
     * Connects misplaced cards with their right position in review.
     *
     * @param {Array} items Layout items.
     */
    drawDeltas(items) {
        items.filter((item) => item.ghost && this.places.has(item.number)).forEach((ghost) => {
            const card = items.find((item) => !item.ghost && item.number === ghost.number);
            this.back.append(svg('line', {x1: card.pin, y1: card.base, x2: ghost.pin, y2: ghost.base,
                'class': PREFIX + 'delta'}));
        });
    }

    /**
     * Lays out the free canvas of a causal chain.
     */
    layoutFree() {
        this.height = Math.round(Math.max(FREEHEIGHT, this.viewport.clientWidth * 0.45) * this.zoom);
        this.places.forEach((place, number) => {
            const {element} = this.cards.get(number);
            const width = element.offsetWidth;
            const height = element.offsetHeight;
            const left = 12 + place.x * (this.width - width - 24);
            const top = 8 + (place.y ?? 0.5) * Math.max(0, this.height - height - 16);
            this.boxes.set(number, {left, top, width, height, pin: left + width / 2});
        });
        // On narrow screens the cards are wider than the space between them.
        this.height = Math.max(this.height, Math.ceil(separate([...this.boxes.values()])) + 8);
        this.boxes.forEach((box, number) => {
            const {element} = this.cards.get(number);
            element.style.left = box.left + 'px';
            element.style.top = box.top + 'px';
        });
        this.setHeight(this.height);
    }

    /**
     * Sets the height of the stage and its drawing layers.
     *
     * @param {number} height Height in pixels.
     */
    setHeight(height) {
        this.stage.style.height = height + 'px';
        [this.back, this.front].forEach((layer) => {
            layer.setAttribute('width', this.width);
            layer.setAttribute('height', height);
        });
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
        const shape = arrow(from, to, obstacles, (this.front.childElementCount - 1) % 3 * 16);
        const selected = state !== 'missed' && this.selected === edgeKey(edge);
        const group = svg('g', {'class': `${PREFIX}edge ${PREFIX}is-${state}${selected ? ' ' + PREFIX + 'selected' : ''}`});
        group.append(
            svg('path', {d: shape.line, 'class': PREFIX + 'edgehit'}),
            svg('path', {d: shape.line, 'class': PREFIX + 'edgeline'}),
            svg('path', {d: shape.head, 'class': PREFIX + 'edgehead'})
        );
        if (text) {
            group.append(svg('text', {x: shape.x, y: shape.y, 'text-anchor': 'middle', 'class': PREFIX + 'edgelabel'}, text));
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
        const {x} = this.places.get(number);
        const tolerance = this.tolerances.get(number) || 0;
        [-1, 1].forEach((side) => {
            const edge = this.toPixel(clamp(x + side * tolerance, this.axis.min, this.axis.max));
            const handle = svg('rect', {x: edge + side * 4 - 4, y: box.band.base - 22, width: 8, height: 20, rx: 3,
                'class': PREFIX + 'handle', 'data-handle': number, 'data-side': side});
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
        const position = this.axis.format(place.x);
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
        map.hidden = this.zoom <= 1;
        if (map.hidden) {
            return;
        }
        const dots = [...this.boxes].map(([number, box]) => {
            const dot = html('span', `${PREFIX}dot ${PREFIX}is-${this.stateOf(number)}`);
            dot.style.left = box.pin / this.width * 100 + '%';
            return dot;
        });
        const frame = html('span', PREFIX + 'window');
        frame.style.left = this.viewport.scrollLeft / this.width * 100 + '%';
        frame.style.width = this.viewport.clientWidth / this.width * 100 + '%';
        map.replaceChildren(...dots, frame);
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
        this.places.set(number, this.cleanPlace(place));
        this.changed({type: 'place', number});
        this.reveal(number);
        this.announce(this.describe(number));
    }

    /**
     * Brings a position into the allowed range.
     *
     * @param {object} place Raw position.
     * @returns {object}
     */
    cleanPlace(place) {
        if (!this.axis.real) {
            const round = (value) => Number(clamp(value, 0, 1).toFixed(5));
            return {x: round(place.x), y: round(place.y ?? 0.5)};
        }
        const clean = {x: this.axis.normalise(place.x)};
        if (this.lanes.length) {
            clean.l = this.laneOf(place.l);
        }
        return clean;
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
            this.viewport.scrollLeft = box.pin - clientWidth / 2;
        }
        if (box.top < scrollTop || box.top + box.height > scrollTop + clientHeight) {
            this.viewport.scrollTop = box.top - 20;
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
        this.announce(fill(this.strings.tolerancechanged, {card: this.cards.get(number).title, tolerance: value}));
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
     * @param {number} anchor Horizontal offset in the viewport that stays in place.
     */
    setZoom(zoom, anchor = this.viewport.clientWidth / 2) {
        const position = (this.viewport.scrollLeft + anchor) / this.width;
        this.zoom = clamp(zoom, 1, MAXZOOM);
        this.render();
        this.viewport.scrollLeft = position * this.width - anchor;
        this.render();
    }

    // Pointer.

    /**
     * Follows the pointer until it is released.
     *
     * @param {Function} move Called for every move.
     * @param {Function} end Called with the last event and whether the gesture was completed.
     */
    track(move, end) {
        const stop = (event) => {
            document.removeEventListener('pointermove', move);
            document.removeEventListener('pointerup', stop);
            document.removeEventListener('pointercancel', stop);
            end(event, event.type === 'pointerup');
        };
        document.addEventListener('pointermove', move);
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
     * Position on the canvas for a point on the screen.
     *
     * @param {number} clientx Horizontal screen position of the pin.
     * @param {number} clienty Vertical screen position of the card centre.
     * @param {HTMLElement} element Card element.
     * @returns {object}
     */
    placeAt(clientx, clienty, element) {
        const rect = this.stage.getBoundingClientRect();
        const x = clientx - rect.left;
        const y = clienty - rect.top;
        if (!this.axis.real) {
            const width = element.offsetWidth;
            const height = element.offsetHeight;
            return this.cleanPlace({x: (x - width / 2 - 12) / (this.width - width - 24),
                y: (y - height / 2 - 8) / (rect.height - height - 16)});
        }
        const band = this.bands.find((candidate) => y < candidate.top + candidate.height) || this.bands[this.bands.length - 1];
        return this.cleanPlace({x: this.toValue(x), l: band.lane.number});
    }

    /**
     * Shows where a dragged card would land.
     *
     * @param {object|null} place Position, or null to hide the marker.
     */
    mark(place) {
        this.marker.replaceChildren();
        if (!place || !this.axis.real) {
            return;
        }
        const x = this.toPixel(place.x);
        const lane = this.laneOf(place.l);
        const band = this.bands.find((candidate) => candidate.lane.number === lane);
        const bottom = this.bands[this.bands.length - 1].base + 12;
        this.marker.append(
            svg('rect', {x: 0, y: band.top, width: this.width, height: band.height, 'class': PREFIX + 'dropband'}),
            svg('line', {x1: x, x2: x, y1: band.top, y2: bottom, 'class': PREFIX + 'dropline'}),
            svg('text', {x: clamp(x, 40, this.width - 40), y: band.top + 14, 'text-anchor': 'middle',
                'class': PREFIX + 'dropvalue'}, this.axis.format(place.x))
        );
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
        // Placed cards keep the distance between pointer and pin, cards from the bank land under the pointer.
        const centre = box ? {x: start.clientX - this.stage.getBoundingClientRect().left - box.pin, y: grab.y - rect.height / 2}
            : {x: 0, y: 0};
        let shadow = null;
        const target = (event) => this.placeAt(event.clientX - centre.x, event.clientY - centre.y, element);
        this.track((event) => {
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
            this.dragged = true;
            setTimeout(() => {
                this.dragged = false;
            });
            if (completed) {
                this.drop(event, number, target);
            }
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
     * Scrolls the zoomed canvas while a card is held near its edge.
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
        this.track((event) => {
            const value = this.toValue(event.clientX - this.stage.getBoundingClientRect().left);
            const tolerance = Math.round(Math.abs(value - x) / step) * step;
            if (tolerance !== this.tolerances.get(number)) {
                this.setTolerance(number, tolerance);
            }
        }, () => undefined);
    }

    /**
     * Moves the visible part of the canvas with the pointer.
     *
     * @param {PointerEvent} start Pointer event.
     */
    pan(start) {
        const {scrollLeft, scrollTop} = this.viewport;
        this.track((event) => {
            this.viewport.scrollLeft = scrollLeft - (event.clientX - start.clientX);
            this.viewport.scrollTop = scrollTop - (event.clientY - start.clientY);
        }, () => undefined);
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
            this.dragCard(event, Number(element.dataset.card));
        } else if (!element && this.stage.contains(event.target) && event.pointerType === 'mouse'
                && !event.target.closest(`.${PREFIX}edge`)) {
            this.pan(event);
        }
    }

    /**
     * Handles a click on a card or port.
     *
     * @param {MouseEvent} event Click.
     */
    click(event) {
        const element = event.target.closest('[data-card]');
        if (!element || this.dragged) {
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
            '+': () => this.nudgeTolerance(number, 1),
            '-': () => this.nudgeTolerance(number, -1),
        };
        const action = actions[event.key.length === 1 ? event.key.toLowerCase() : event.key];
        if (action) {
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
            this.place(number, this.freeSpot());
            this.cards.get(number).element.focus({preventScroll: true});
        }
    }

    /**
     * A position in the middle of the visible area, away from other cards on the free canvas.
     *
     * @returns {object}
     */
    freeSpot() {
        const middle = (this.viewport.scrollLeft + this.viewport.clientWidth / 2);
        if (this.axis.real) {
            return {x: this.toValue(middle)};
        }
        const centre = {x: middle / this.width, y: (this.viewport.scrollTop + this.viewport.clientHeight / 2) / this.height};
        const taken = [...this.places.values()];
        for (let i = 0; i < 60; i++) {
            const spot = {x: clamp(centre.x + 0.045 * Math.sqrt(i) * Math.cos(i * 2.4) * 2, 0, 1),
                y: clamp(centre.y + 0.06 * Math.sqrt(i) * Math.sin(i * 2.4) * 2, 0, 1)};
            if (taken.every((place) => Math.abs(place.x - spot.x) > 0.22 || Math.abs(place.y - spot.y) > 0.16)) {
                return spot;
            }
        }
        return centre;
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
        if (!this.axis.real) {
            const step = event.shiftKey ? 0.01 : 0.05;
            this.place(number, {x: place.x + delta[0] * step, y: place.y + delta[1] * step});
            return true;
        }
        const index = this.lanes.findIndex((lane) => lane.number === this.laneOf(place.l));
        const lane = this.lanes[clamp(index + delta[1], 0, Math.max(0, this.lanes.length - 1))];
        const step = event.shiftKey ? this.axis.fineStep : this.axis.tick;
        this.place(number, {x: place.x + delta[0] * step, l: lane ? lane.number : undefined});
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
     * Registers the listeners of the arrow tools.
     */
    listenTools() {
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
                    event.clientX - this.viewport.getBoundingClientRect().left);
            }
        }, {passive: false});
        this.viewport.addEventListener('scroll', () => {
            this.renderMinimap();
            this.back.querySelectorAll(`.${PREFIX}lanelabel`).forEach((label) =>
                label.setAttribute('x', this.viewport.scrollLeft + 14));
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
            this.track(move, () => undefined);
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
                const centre = (event.touches[0].clientX + event.touches[1].clientX) / 2;
                this.setZoom(pinch.zoom * distance(event.touches) / pinch.distance,
                    centre - this.viewport.getBoundingClientRect().left);
            }
        }, {passive: false});
    }
}
