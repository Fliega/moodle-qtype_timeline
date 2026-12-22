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
 * Geometry of the canvas: one class for each direction of the axis and one for the free canvas.
 *
 * @module     qtype_timeline/layout
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {arrow, html, separate, settle, stagger, svg, turnedArrow} from 'qtype_timeline/drawing';

const PREFIX = 'qtype_timeline-';
const PAD = 30;
const FREEHEIGHT = 420;
// Vertical axis: distance of pins and cards from the left side of a lane, and the least width of a card.
const PINLEFT = 12;
const CARDLEFT = 34;
const CARDMIN = 100;

const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

/**
 * What all layouts have in common. Zooming and the overview strip work from left to right by default.
 */
class Layout {
    /**
     * Constructor.
     *
     * @param {Canvas} canvas Canvas.
     */
    constructor(canvas) {
        this.canvas = canvas;
    }

    /**
     * Whether the axis runs from top to bottom.
     *
     * @returns {boolean}
     */
    get vertical() {
        return false;
    }

    /**
     * Length of the stage in the direction of the zoom.
     *
     * @returns {number}
     */
    get extent() {
        return this.canvas.width;
    }

    /**
     * Visible part of the stage in the direction of the zoom.
     *
     * @returns {number}
     */
    get visible() {
        return this.canvas.viewport.clientWidth;
    }

    /**
     * Scroll position in the direction of the zoom.
     *
     * @returns {number}
     */
    get scroll() {
        return this.canvas.viewport.scrollLeft;
    }

    set scroll(value) {
        this.canvas.viewport.scrollLeft = value;
    }

    /**
     * Distance of a point on the screen from the start of the visible part.
     *
     * @param {object} point Point with clientX and clientY.
     * @returns {number}
     */
    offset(point) {
        return point.clientX - this.canvas.viewport.getBoundingClientRect().left;
    }

    /**
     * Position on the stage for a point on the screen.
     *
     * @param {object} point Point with clientX and clientY.
     * @returns {object} Point with x and y.
     */
    onStage(point) {
        const rect = this.canvas.stage.getBoundingClientRect();
        return {x: point.clientX - rect.left, y: point.clientY - rect.top};
    }

    /**
     * Sets the width of the stage, before the cards are measured.
     */
    measure() {
        this.canvas.width = Math.round(this.canvas.viewport.clientWidth * this.canvas.zoom);
    }

    /**
     * Geometry of an arrow.
     *
     * @param {object} from Box of the first card.
     * @param {object} to Box of the second card.
     * @param {Array} boxes Boxes the arrow should not cross.
     * @param {number} lift Extra distance that keeps several arrows apart.
     * @returns {object}
     */
    arrow(from, to, boxes, lift) {
        return arrow(from, to, boxes, lift);
    }

    /**
     * Shows where a dragged card would land.
     */
    mark() {
        // The free canvas needs no marker, the card itself shows the place.
    }

    /**
     * Draws what lies above the cards.
     */
    overlay() {
        // Nothing by default.
    }

    /**
     * Keeps labels in view after scrolling.
     */
    follow() {
        // Nothing by default.
    }
}

/**
 * Free canvas of a causal chain.
 */
export class FreeLayout extends Layout {
    /**
     * Positions the cards.
     */
    draw() {
        const {canvas} = this;
        canvas.height = Math.round(Math.max(FREEHEIGHT, canvas.viewport.clientWidth * 0.45) * canvas.zoom);
        canvas.places.forEach((place, number) => {
            const {element} = canvas.cards.get(number);
            const width = element.offsetWidth;
            const height = element.offsetHeight;
            const left = 12 + place.x * (canvas.width - width - 24);
            const top = 8 + (place.y ?? 0.5) * Math.max(0, canvas.height - height - 16);
            canvas.boxes.set(number, {left, top, width, height, pin: left + width / 2});
        });
        // On narrow screens the cards are wider than the space between them.
        canvas.height = Math.max(canvas.height, Math.ceil(separate([...canvas.boxes.values()])) + 8);
        canvas.boxes.forEach((box, number) => {
            const {element} = canvas.cards.get(number);
            element.style.left = box.left + 'px';
            element.style.top = box.top + 'px';
        });
    }

    /**
     * Distance between the pointer and the point that decides where a dragged card lands.
     *
     * @param {PointerEvent} start Pointer event.
     * @param {object|undefined} box Box of the card, if it is on the canvas.
     * @param {DOMRect} rect Card on the screen.
     * @returns {object}
     */
    grab(start, box, rect) {
        return box ? {x: this.onStage(start).x - box.pin, y: start.clientY - rect.top - rect.height / 2} : {x: 0, y: 0};
    }

    /**
     * Raw position for a point on the screen.
     *
     * @param {object} point Point with clientX and clientY.
     * @param {HTMLElement} element Card element.
     * @returns {object}
     */
    placeAt(point, element) {
        const {x, y} = this.onStage(point);
        const width = element.offsetWidth;
        const height = element.offsetHeight;
        return {x: (x - width / 2 - 12) / (this.canvas.width - width - 24),
            y: (y - height / 2 - 8) / (this.canvas.height - height - 16)};
    }

    /**
     * Raw position in the middle of the visible part, away from other cards.
     *
     * @returns {object}
     */
    middle() {
        const {viewport, width, height, places} = this.canvas;
        const centre = {x: (viewport.scrollLeft + viewport.clientWidth / 2) / width,
            y: (viewport.scrollTop + viewport.clientHeight / 2) / height};
        const taken = [...places.values()];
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
     * Raw position after an arrow key.
     *
     * @param {object} place Current position.
     * @param {number[]} delta Steps to the right and down.
     * @param {boolean} fine Whether to use small steps.
     * @returns {object}
     */
    nudge(place, delta, fine) {
        const step = fine ? 0.01 : 0.05;
        return {x: place.x + delta[0] * step, y: place.y + delta[1] * step};
    }
}

/**
 * What both directions of an axis have in common.
 */
class AxisLayout extends Layout {
    /**
     * Lanes to draw, a single one without a number if the question has none.
     *
     * @returns {Array}
     */
    get lanes() {
        return this.canvas.lanes.length ? this.canvas.lanes : [{number: null, label: ''}];
    }

    /**
     * Pixel of an axis value on the stage.
     *
     * @param {number} value Axis value.
     * @returns {number}
     */
    toPixel(value) {
        const {min, max} = this.canvas.axis;
        return this.start + (value - min) / (max - min) * (this.end - this.start);
    }

    /**
     * Axis value of a pixel on the stage.
     *
     * @param {number} pixel Pixel.
     * @returns {number}
     */
    toValue(pixel) {
        const {min, max} = this.canvas.axis;
        return min + (pixel - this.start) / (this.end - this.start) * (max - min);
    }

    /**
     * Axis value for a point on the screen.
     *
     * @param {object} point Point with clientX and clientY.
     * @returns {number}
     */
    valueAt(point) {
        const {x, y} = this.onStage(point);
        return this.toValue(this.vertical ? y : x);
    }

    /**
     * Everything that takes part in the layout: placed cards and review outlines.
     *
     * @returns {Array}
     */
    collect() {
        const {canvas} = this;
        const items = [];
        const add = (element, value, lane, number, ghost, end) => items.push({element, value, number, ghost, end,
            lane: canvas.laneOf(lane), width: element.offsetWidth, height: element.offsetHeight});
        canvas.places.forEach((place, number) => add(canvas.cards.get(number).element, place.x, place.l, number, false,
            place.x2));
        canvas.ghosts.forEach((ghost, number) => {
            const info = canvas.review.cards[number];
            add(ghost, info.target, info.targetlane, number, true, info.targetend);
        });
        return items;
    }

    /**
     * Moves a card or outline to its place and draws its pin and leader line.
     *
     * @param {object} item Layout item with left, top and band.
     * @param {object} pin Point of the pin.
     * @param {object} joint Point where the leader line meets the card.
     */
    put(item, pin, joint) {
        const {canvas} = this;
        const {left, top, width, height} = item;
        item.element.style.left = left + 'px';
        item.element.style.top = top + 'px';
        item.point = pin;
        const state = item.ghost ? 'ghost' : canvas.stateOf(item.number);
        if (item.ghost) {
            canvas.outlines.push({left, top, width, height});
        } else {
            canvas.boxes.set(item.number, {left, top, width, height, pin: item.pin, band: item.band});
            this.drawTolerance(item);
        }
        if (item.end !== undefined && item.end !== null) {
            canvas.back.append(svg('rect', {...this.period(item.band, item.value, item.end), rx: 4,
                'class': `${PREFIX}period ${PREFIX}is-${state}`}));
        }
        canvas.back.append(
            svg('line', {x1: pin.x, y1: pin.y, x2: joint.x, y2: joint.y, 'class': `${PREFIX}leader ${PREFIX}is-${state}`}),
            svg('circle', {cx: pin.x, cy: pin.y, r: 5, 'class': `${PREFIX}pin ${PREFIX}is-${state}`})
        );
    }

    /**
     * Point on the line of the pins of a lane for an axis value.
     *
     * @param {object} band Lane band.
     * @param {number} value Axis value.
     * @returns {object} Point with x and y.
     */
    point(band, value) {
        const pixel = this.toPixel(value);
        return this.vertical ? {x: band.base, y: pixel} : {x: pixel, y: band.base};
    }

    /**
     * Bar of a period along the line of the pins.
     *
     * @param {object} band Lane band.
     * @param {number} from Start value.
     * @param {number} to End value.
     * @returns {object} Rectangle.
     */
    period(band, from, to) {
        const start = this.point(band, from);
        const end = this.point(band, to);
        return this.vertical ? {x: start.x - 4, y: start.y, width: 8, height: Math.max(0, end.y - start.y)}
            : {x: start.x, y: start.y - 4, width: Math.max(0, end.x - start.x), height: 8};
    }

    /**
     * Start and end of the tolerance zone of a card.
     *
     * @param {number} number Card number.
     * @returns {number[]} Pixels.
     */
    zone(number) {
        const {axis, places, tolerances} = this.canvas;
        const {x} = places.get(number);
        const tolerance = tolerances.get(number) || 0;
        return [-1, 1].map((side) => this.toPixel(clamp(x + side * tolerance, axis.min, axis.max)));
    }

    /**
     * Draws the tolerance zone of a card in the author editor.
     *
     * @param {object} item Layout item.
     */
    drawTolerance(item) {
        if (this.canvas.author) {
            const [from, to] = this.zone(item.number);
            this.canvas.back.append(svg('rect', {...this.stripe(item.band, from, to), 'class': PREFIX + 'tolerance'}));
        }
    }

    /**
     * Connects misplaced cards with their right position in review.
     *
     * @param {Array} items Layout items.
     */
    drawDeltas(items) {
        items.filter((item) => item.ghost && this.canvas.places.has(item.number)).forEach((ghost) => {
            const card = items.find((item) => !item.ghost && item.number === ghost.number);
            this.canvas.back.append(svg('line', {x1: card.point.x, y1: card.point.y, x2: ghost.point.x, y2: ghost.point.y,
                'class': PREFIX + 'delta'}));
        });
    }

    /**
     * Draws the background of the lanes.
     */
    drawBands() {
        if (!this.canvas.lanes.length) {
            return;
        }
        this.bands.forEach((band, index) => {
            const {left, top, width, height, lane} = band;
            const alternate = index % 2 ? ` ${PREFIX}lanealt` : '';
            this.canvas.back.append(svg('rect', {x: left, y: top, width, height, 'class': `${PREFIX}lane${alternate}`}));
            if (lane.color) {
                this.canvas.back.append(svg('rect', {...this.colourBar(band), fill: lane.color}));
            }
        });
    }

    /**
     * Major ticks with their labels, without the labels that would touch the one before.
     *
     * @param {Function} needed Space needed for a label, given the length of the longest one.
     * @returns {Array} Ticks with pixel and text.
     */
    majorTicks(needed) {
        const {axis} = this.canvas;
        const ticks = axis.ticks(axis.tick).map((value) => ({pixel: this.toPixel(value), text: axis.format(value)}));
        const space = needed(Math.max(...ticks.map((tick) => tick.text.length)));
        const every = ticks.length > 1 ? Math.max(1, Math.ceil(space / (ticks[1].pixel - ticks[0].pixel))) : 1;
        return ticks.map((tick, index) => ({...tick, text: index % every === 0 ? tick.text : ''}));
    }

    /**
     * Pixels of the minor ticks, none if they are too close together.
     *
     * @returns {number[]}
     */
    minorTicks() {
        const {axis} = this.canvas;
        const values = axis.ticks(axis.minortick, 4000);
        return values.length && (this.end - this.start) / values.length >= 3 ? values.map((value) => this.toPixel(value)) : [];
    }

    /**
     * Raw position for a point on the screen.
     *
     * @param {object} point Point with clientX and clientY.
     * @returns {object}
     */
    placeAt(point) {
        const {x, y} = this.onStage(point);
        const band = this.bands.find((candidate) => (this.vertical ? x < candidate.left + candidate.width
            : y < candidate.top + candidate.height)) || this.bands[this.bands.length - 1];
        return {x: this.valueAt(point), l: band.lane.number};
    }

    /**
     * Raw position after an arrow key: along the axis, or to the next lane.
     *
     * @param {object} place Current position.
     * @param {number[]} delta Steps to the right and down.
     * @param {boolean} fine Whether to use small steps.
     * @returns {object}
     */
    nudge(place, delta, fine) {
        const {axis, lanes} = this.canvas;
        const [along, across] = this.vertical ? [delta[1], delta[0]] : delta;
        const index = lanes.findIndex((lane) => lane.number === this.canvas.laneOf(place.l));
        const lane = lanes[clamp(index + across, 0, Math.max(0, lanes.length - 1))];
        return {x: place.x + along * (fine ? axis.fineStep : axis.tick), l: lane ? lane.number : undefined};
    }

    /**
     * Shows where a dragged card would land.
     *
     * @param {object} place Position.
     */
    mark(place) {
        const lane = this.canvas.laneOf(place.l);
        const band = this.bands.find((candidate) => candidate.lane.number === lane);
        const {left, top, width, height} = band;
        this.canvas.marker.append(
            svg('rect', {x: left, y: top, width, height, 'class': PREFIX + 'dropband'}),
            ...this.markLine(this.toPixel(place.x), band, this.canvas.axis.format(place.x))
        );
    }
}

/**
 * Axis from left to right below the lanes.
 */
export class HorizontalLayout extends AxisLayout {
    /**
     * Sets the width of the stage and the ends of the axis.
     */
    measure() {
        super.measure();
        this.start = PAD;
        this.end = this.canvas.width - PAD;
    }

    /**
     * Lays out the lanes, cards and axis.
     */
    draw() {
        const {canvas} = this;
        const items = this.collect();
        const haslanes = canvas.lanes.length > 0;
        // Arrows pass above the cards, so they get some room there.
        const header = (haslanes ? 24 : 6) + (canvas.hasedges ? 56 : 0);
        let top = 0;
        items.forEach((item) => {
            item.pin = this.toPixel(item.value);
        });
        this.bands = this.lanes.map((lane) => {
            const inlane = items.filter((item) => item.lane === lane.number);
            const height = Math.max(haslanes ? 92 : 170, header + stagger(inlane, canvas.width) + 26);
            const band = {lane, left: 0, top, width: canvas.width, height, base: top + height - 8};
            top += height;
            return band;
        });
        this.drawBands();
        items.forEach((item) => {
            item.band = this.bands.find((band) => band.lane.number === item.lane);
            item.top = item.band.base - 18 - item.rise - item.height;
            this.put(item, {x: item.pin, y: item.band.base}, {x: item.pin, y: item.top + item.height});
        });
        this.drawLabels();
        this.drawTicks(top);
        this.drawDeltas(items);
        canvas.height = top + 44;
    }

    /**
     * Coloured bar of a lane.
     *
     * @param {object} band Lane band.
     * @returns {object}
     */
    colourBar(band) {
        return {x: 0, y: band.top, width: 6, height: band.height};
    }

    /**
     * Part of a lane between two pixels of the axis.
     *
     * @param {object} band Lane band.
     * @param {number} from Start.
     * @param {number} to End.
     * @returns {object}
     */
    stripe(band, from, to) {
        return {x: from, y: band.top + 2, width: to - from, height: band.height - 4};
    }

    /**
     * Writes the names of the lanes.
     */
    drawLabels() {
        this.labels = this.canvas.lanes.length ? this.bands.map((band) =>
            svg('text', {y: band.top + 17, 'class': PREFIX + 'lanelabel'}, band.lane.label)) : [];
        this.canvas.back.append(...this.labels);
        this.follow();
    }

    /**
     * Keeps the names of the lanes at the left side of the visible part.
     */
    follow() {
        (this.labels || []).forEach((label) => label.setAttribute('x', this.scroll + 14));
    }

    /**
     * Draws the axis line with its ticks and labels.
     *
     * @param {number} top Vertical position.
     */
    drawTicks(top) {
        const {back, width} = this.canvas;
        const line = (x1, x2, y1, y2, name) => back.append(svg('line', {x1, x2, y1, y2, 'class': PREFIX + name}));
        line(this.start, this.end, top + 4, top + 4, 'axisline');
        this.minorTicks().forEach((x) => line(x, x, top + 4, top + 9, 'tick'));
        let widest = 0;
        this.majorTicks((length) => {
            widest = length * 7.5 + 10;
            return widest;
        }).forEach(({pixel, text}, index) => {
            line(pixel, pixel, top + 4, top + 15, 'tick');
            if (text) {
                const last = pixel + widest / 2 > width ? 'end' : 'middle';
                back.append(svg('text', {x: index ? pixel : pixel - 6, y: top + 30, 'text-anchor': index ? last : 'start',
                    'class': PREFIX + 'ticklabel'}, text));
            }
        });
    }

    /**
     * Line and value at the place where a card would land.
     *
     * @param {number} x Pixel on the axis.
     * @param {object} band Lane band.
     * @param {string} text Value.
     * @returns {SVGElement[]}
     */
    markLine(x, band, text) {
        return [
            svg('line', {x1: x, x2: x, y1: band.top, y2: this.bands[this.bands.length - 1].base + 12,
                'class': PREFIX + 'dropline'}),
            svg('text', {x: clamp(x, 40, this.canvas.width - 40), y: band.top + 14, 'text-anchor': 'middle',
                'class': PREFIX + 'dropvalue'}, text),
        ];
    }

    /**
     * Tolerance handles of a card.
     *
     * @param {number} number Card number.
     * @param {object} band Lane band.
     * @param {number} size Size of the target area across the zone.
     * @returns {Array} Visible bar and target area for each side.
     */
    handles(number, band, size) {
        return this.zone(number).map((x, side) => ({
            bar: {x: side ? x : x - 8, y: band.base - 22, width: 8, height: 20},
            area: {x: side ? x : x - size, y: band.base - 12 - size / 2, width: size, height: size},
        }));
    }

    /**
     * Distance between the pointer and the point that decides where a dragged card lands.
     *
     * @param {PointerEvent} start Pointer event.
     * @param {object|undefined} box Box of the card, if it is on the canvas.
     * @param {DOMRect} rect Card on the screen.
     * @returns {object}
     */
    grab(start, box, rect) {
        // Placed cards keep the distance between pointer and pin, cards from the bank land under the pointer.
        return box ? {x: this.onStage(start).x - box.pin, y: start.clientY - rect.top - rect.height / 2} : {x: 0, y: 0};
    }

    /**
     * Raw position in the middle of the visible part.
     *
     * @returns {object}
     */
    middle() {
        return {x: this.toValue(this.scroll + this.visible / 2)};
    }
}

/**
 * Axis from top to bottom at the left side of the lanes.
 *
 * Cards stand beside their pin and move along the axis if they would overlap. A lane grows with its cards, so every card stays
 * readable on a phone.
 */
export class VerticalLayout extends AxisLayout {
    get vertical() {
        return true;
    }

    get extent() {
        return this.canvas.height;
    }

    get visible() {
        return this.canvas.viewport.clientHeight;
    }

    get scroll() {
        return this.canvas.viewport.scrollTop;
    }

    set scroll(value) {
        this.canvas.viewport.scrollTop = value;
    }

    /**
     * Distance of a point on the screen from the top of the visible part.
     *
     * @param {object} point Point with clientX and clientY.
     * @returns {number}
     */
    offset(point) {
        return point.clientY - this.canvas.viewport.getBoundingClientRect().top;
    }

    /**
     * Sets the widths of the axis, lanes and cards.
     */
    measure() {
        const {axis, lanes, viewport, stage, hasedges, touch} = this.canvas;
        const longest = Math.max(...axis.ticks(axis.tick).map((value) => axis.format(value).length));
        this.axiswidth = Math.min(120, Math.round(longest * 7.5 + 24));
        // Arrows pass at the right side of the cards.
        let gutter = touch ? 12 : 16;
        if (hasedges) {
            gutter = 48;
        }
        const room = (viewport.clientWidth - this.axiswidth) / Math.max(1, lanes.length);
        this.column = Math.floor(Math.max(CARDLEFT + CARDMIN + gutter, room));
        this.canvas.width = this.axiswidth + this.column * Math.max(1, lanes.length);
        stage.style.setProperty(`--${PREFIX}cardwidth`, Math.min(280, this.column - CARDLEFT - gutter) + 'px');
    }

    /**
     * Lays out the lanes, cards and axis.
     */
    draw() {
        const {canvas} = this;
        const items = this.collect();
        const gap = canvas.touch ? 12 : 8;
        this.header = canvas.lanes.length ? 30 : 0;
        this.start = this.header + 26;
        this.bands = this.lanes.map((lane, index) => ({lane, left: this.axiswidth + index * this.column, top: 0,
            width: this.column, base: this.axiswidth + index * this.column + PINLEFT}));
        const groups = this.bands.map((band) => items.filter((item) => item.lane === band.lane.number));
        const needed = Math.max(...groups.map((group) => group.reduce((sum, item) => sum + item.height + gap, 0)));
        const base = canvas.narrow ? 560 : clamp(canvas.viewport.clientWidth * 0.6, 480, 640);
        canvas.height = Math.round(Math.max(base * canvas.zoom, this.header + needed + 16));
        this.end = canvas.height - 26;
        this.bands.forEach((band) => {
            band.height = canvas.height;
        });
        this.drawBands();
        items.forEach((item) => {
            item.pin = this.toPixel(item.value);
        });
        groups.forEach((group, index) => {
            settle(group, this.header + 6, canvas.height - 6, gap);
            group.forEach((item) => {
                item.band = this.bands[index];
                item.left = item.band.left + CARDLEFT;
                this.put(item, {x: item.band.base, y: item.pin}, {x: item.left, y: item.top + item.height / 2});
            });
        });
        this.drawDeltas(items);
    }

    /**
     * Coloured bar of a lane.
     *
     * @param {object} band Lane band.
     * @returns {object}
     */
    colourBar(band) {
        return {x: band.left, y: 0, width: 4, height: band.height};
    }

    /**
     * Part of a lane between two pixels of the axis.
     *
     * @param {object} band Lane band.
     * @param {number} from Start.
     * @param {number} to End.
     * @returns {object}
     */
    stripe(band, from, to) {
        return {x: band.left + 2, y: from, width: band.width - 4, height: to - from};
    }

    /**
     * Draws the axis and the names of the lanes above the cards, so that both stay in view while scrolling.
     */
    overlay() {
        const {front, width, height, lanes} = this.canvas;
        const line = (x1, x2, y1, y2, name) => svg('line', {x1, x2, y1, y2, 'class': PREFIX + name});
        const right = this.axiswidth;
        this.scale = svg('g', {'class': PREFIX + 'scale'});
        this.scale.append(svg('rect', {x: 0, y: 0, width: right, height, 'class': PREFIX + 'cover'}),
            line(right, right, this.start, this.end, 'axisline'),
            ...this.minorTicks().map((y) => line(right - 5, right, y, y, 'tick')));
        this.majorTicks(() => 18).forEach(({pixel, text}) => {
            this.scale.append(line(right - 11, right, pixel, pixel, 'tick'));
            if (text) {
                this.scale.append(svg('text', {x: right - 15, y: pixel + 4, 'text-anchor': 'end', 'class': PREFIX + 'ticklabel'},
                    text));
            }
        });
        this.names = svg('g');
        if (lanes.length) {
            const letters = Math.floor((this.column - 20) / 7.5);
            this.names.append(svg('rect', {x: 0, y: 0, width, height: this.header, 'class': PREFIX + 'cover'}),
                ...this.bands.map(({left, lane: {label}}) => svg('text', {x: left + 10, y: 20, 'class': PREFIX + 'lanelabel'},
                    label.length > letters ? label.slice(0, letters - 1) + '…' : label)));
        }
        front.append(this.scale, this.names);
        this.follow();
    }

    /**
     * Keeps the axis and the names of the lanes in view.
     */
    follow() {
        const {scrollLeft, scrollTop} = this.canvas.viewport;
        if (this.scale) {
            this.scale.setAttribute('transform', `translate(${scrollLeft} 0)`);
            this.names.setAttribute('transform', `translate(0 ${scrollTop})`);
        }
    }

    /**
     * Geometry of an arrow: from the lower to the upper side, or around the right side of the cards.
     *
     * @param {object} from Box of the first card.
     * @param {object} to Box of the second card.
     * @param {Array} boxes Boxes the arrow should not cross.
     * @param {number} lift Extra distance that keeps several arrows apart.
     * @returns {object}
     */
    arrow(from, to, boxes, lift) {
        return turnedArrow(from, to, boxes, lift, this.canvas.width);
    }

    /**
     * Line and value at the place where a card would land.
     *
     * @param {number} y Pixel on the axis.
     * @param {object} band Lane band.
     * @param {string} text Value.
     * @returns {SVGElement[]}
     */
    markLine(y, band, text) {
        const name = band.lane.label ? `${text} · ${band.lane.label}` : text;
        return [
            svg('line', {x1: this.axiswidth, x2: band.left + band.width, y1: y, y2: y, 'class': PREFIX + 'dropline'}),
            svg('text', {x: band.left + 10, y: y < this.start + 14 ? y + 16 : y - 6, 'class': PREFIX + 'dropvalue'}, name),
        ];
    }

    /**
     * Tolerance handles of a card.
     *
     * @param {number} number Card number.
     * @param {object} band Lane band.
     * @param {number} size Size of the target area across the zone.
     * @returns {Array} Visible bar and target area for each side.
     */
    handles(number, band, size) {
        return this.zone(number).map((y, side) => ({
            bar: {x: band.base - 10, y: side ? y : y - 8, width: 20, height: 8},
            area: {x: band.base - size / 2, y: side ? y : y - size, width: size, height: size},
        }));
    }

    /**
     * Distance between the pointer and the point that decides where a dragged card lands.
     *
     * @param {PointerEvent} start Pointer event.
     * @param {object|undefined} box Box of the card, if it is on the canvas.
     * @returns {object}
     */
    grab(start, box) {
        return {x: 0, y: box ? this.onStage(start).y - box.pin : 0};
    }

    /**
     * Raw position in the middle of the part that is visible in the window.
     *
     * @returns {object}
     */
    middle() {
        const rect = this.canvas.viewport.getBoundingClientRect();
        const top = Math.max(0, rect.top);
        const bottom = Math.min(window.innerHeight, rect.bottom);
        const middle = bottom > top ? (top + bottom) / 2 : (rect.top + rect.bottom) / 2;
        return {x: this.valueAt({clientX: rect.left, clientY: middle})};
    }
}

/**
 * Element for the overview strip.
 *
 * @param {Canvas} canvas Canvas.
 * @returns {HTMLElement[]} Dots of the cards and the frame of the visible part.
 */
export const overview = (canvas) => {
    const dots = [...canvas.boxes].map(([number, box]) => {
        const dot = html('span', `${PREFIX}dot ${PREFIX}is-${canvas.stateOf(number)}`);
        dot.style.left = box.pin / canvas.width * 100 + '%';
        return dot;
    });
    const frame = html('span', PREFIX + 'window');
    frame.style.left = canvas.layout.scroll / canvas.width * 100 + '%';
    frame.style.width = canvas.layout.visible / canvas.width * 100 + '%';
    return [...dots, frame];
};
