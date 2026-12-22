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
 * Small helpers for drawing: SVG elements, stacking of cards and arrow curves.
 *
 * @module     qtype_timeline/drawing
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const GAP = 8;
// Room for the ports beside the outermost cards.
const MARGIN = 16;

/**
 * Creates an SVG element.
 *
 * @param {string} name Tag name.
 * @param {object} attributes Attributes.
 * @param {string} text Text content.
 * @returns {SVGElement}
 */
export const svg = (name, attributes = {}, text = '') => {
    const element = document.createElementNS('http://www.w3.org/2000/svg', name);
    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
    if (text !== '') {
        element.textContent = text;
    }
    return element;
};

/**
 * Creates an HTML element.
 *
 * @param {string} name Tag name.
 * @param {string} className Classes.
 * @param {string} text Text content.
 * @returns {HTMLElement}
 */
export const html = (name, className = '', text = '') => {
    const element = document.createElement(name);
    element.className = className;
    element.textContent = text;
    return element;
};

/**
 * Stacks boxes in rows so that none overlap while each stays as close to its pin as possible.
 *
 * Sets left and rise (distance of the box bottom from the baseline) on every item.
 *
 * @param {Array} items Items with pin, width and height.
 * @param {number} stagewidth Width of the stage.
 * @returns {number} Height of all rows.
 */
export const stagger = (items, stagewidth) => {
    const rows = [];
    [...items].sort((a, b) => a.pin - b.pin).forEach((item) => {
        item.left = Math.max(MARGIN, Math.min(stagewidth - item.width - MARGIN, item.pin - item.width / 2));
        let row = rows.find((candidate) => candidate.right + GAP <= item.left);
        if (!row) {
            row = {items: [], height: 0};
            rows.push(row);
        }
        row.right = item.left + item.width;
        row.height = Math.max(row.height, item.height);
        row.items.push(item);
    });
    let rise = 0;
    rows.forEach((row) => {
        row.items.forEach((item) => {
            item.rise = rise;
        });
        rise += row.height + GAP;
    });
    return rise;
};

/**
 * Whether the straight way between two points crosses a box.
 *
 * @param {object} box Box with left, top, width and height.
 * @param {object} start Point with x and y.
 * @param {object} end Point with x and y, right of the start.
 * @returns {boolean}
 */
const crosses = (box, start, end) => {
    const left = Math.max(box.left, start.x + 1);
    const right = Math.min(box.left + box.width, end.x - 1);
    if (left >= right) {
        return false;
    }
    const at = (x) => start.y + (x - start.x) / (end.x - start.x) * (end.y - start.y);
    const ys = [at(left), at(right)];
    return Math.max(...ys) > box.top - 4 && Math.min(...ys) < box.top + box.height + 4;
};

/**
 * Place on the upper or lower edge of a box from which the way out is clear.
 *
 * @param {object} box Box with left, top, width and height.
 * @param {Array} boxes All boxes.
 * @param {boolean} above Whether the arrow passes above.
 * @param {Array} shares Preferred places as shares of the width, best first.
 * @returns {number} Horizontal position.
 */
const exitOf = (box, boxes, above, shares) => {
    const outside = boxes.filter((other) => other !== box && (above ? other.top < box.top : other.top > box.top));
    const isClear = (x) => !outside.some((other) => x > other.left - 6 && x < other.left + other.width + 6);
    const places = shares.map((share) => box.left + share * box.width);
    return places.find(isClear) ?? places[0];
};

/**
 * Way around the boxes between two cards, from edge to edge.
 *
 * @param {object} from Box with left, top, width and height.
 * @param {object} to Box with left, top, width and height.
 * @param {Array} boxes All boxes, including the two connected ones.
 * @param {number} lift Extra distance that keeps several arrows apart.
 * @returns {object} Path of the line, path of the arrow head and position of the label.
 */
const detour = (from, to, boxes, lift) => {
    const left = Math.min(from.left, to.left);
    const right = Math.max(from.left + from.width, to.left + to.width);
    const upper = Math.min(from.top, to.top);
    const lower = Math.max(from.top + from.height, to.top + to.height);
    const near = boxes.filter((box) => box.left < right && box.left + box.width > left
        && box.top + box.height > upper - 60 && box.top < lower + 60);
    const over = Math.min(...near.map((box) => box.top)) - 14 - lift;
    const above = over >= 14;
    const pass = above ? over : Math.max(...near.map((box) => box.top + box.height)) + 24 + lift;
    const start = {x: exitOf(from, boxes, above, [0.6, 0.85, 0.15, 0.4]), y: above ? from.top : from.top + from.height};
    const end = {x: exitOf(to, boxes, above, [0.4, 0.15, 0.85, 0.6]), y: above ? to.top - 1 : to.top + to.height + 1};
    const down = above ? 1 : -1;
    const turn = Math.min(10, Math.abs(end.x - start.x) / 2) * Math.sign(end.x - start.x);
    return {
        line: `M ${start.x} ${start.y} V ${pass + 10 * down} Q ${start.x} ${pass}, ${start.x + turn} ${pass}`
            + ` H ${end.x - turn} Q ${end.x} ${pass}, ${end.x} ${pass + 10 * down} V ${end.y - 8 * down}`,
        head: `M ${end.x} ${end.y} l -5 ${-11 * down} h 10 z`,
        x: (start.x + end.x) / 2,
        y: pass - 5,
    };
};

/**
 * Geometry of an arrow between two boxes.
 *
 * It runs from the right side of the first to the left side of the second if nothing is in between.
 *
 * @param {object} from Box with left, top, width and height.
 * @param {object} to Box with left, top, width and height.
 * @param {Array} boxes All boxes the arrow should not cross.
 * @param {number} lift Extra distance that keeps several arrows apart.
 * @returns {object} Path of the line, path of the arrow head and position of the label.
 */
export const arrow = (from, to, boxes, lift) => {
    const start = {x: from.left + from.width, y: from.top + from.height / 2};
    const end = {x: to.left - 1, y: to.top + to.height / 2};
    if (end.x < start.x + 24 || boxes.some((box) => crosses(box, start, end))) {
        return detour(from, to, boxes, lift);
    }
    const tip = {x: end.x - 8, y: end.y};
    const bend = Math.max(12, (end.x - start.x) / 2);
    return {
        line: `M ${start.x} ${start.y} C ${start.x + bend} ${start.y}, ${tip.x - bend} ${tip.y}, ${tip.x} ${tip.y}`,
        head: `M ${end.x} ${end.y} l -11 -5 v 10 z`,
        x: (start.x + end.x) / 2,
        y: (start.y + end.y) / 2 - 6,
    };
};

/**
 * Swaps the axes of a path made by arrow() and mirrors it, so that "above" becomes "to the right".
 *
 * @param {string} path Path with the commands M, C, Q, H, V, l, h, v and z.
 * @param {number} width Width of the stage.
 * @returns {string}
 */
const turnPath = (path, width) => path.replace(/([a-zA-Z])([^a-zA-Z]*)/g, (match, command, numbers) => {
    const values = (numbers.match(/-?[\d.]+/g) || []).map(Number);
    const turned = {H: 'V', V: 'H', h: 'v', v: 'h'}[command] || command;
    if (command === 'H' || command === 'h') {
        return `${turned} ${values[0]} `;
    }
    if (command === 'V' || command === 'v') {
        return `${turned} ${command === 'V' ? width - values[0] : -values[0]} `;
    }
    const pairs = [];
    for (let i = 0; i < values.length; i += 2) {
        pairs.push(`${command === 'l' ? -values[i + 1] : width - values[i + 1]} ${values[i]}`);
    }
    return `${turned} ${pairs.join(', ')} `;
});

/**
 * Geometry of an arrow for a vertical axis.
 *
 * It runs from the lower side of the first box to the upper side of the second, or around the right side of the boxes.
 *
 * @param {object} from Box with left, top, width and height.
 * @param {object} to Box with left, top, width and height.
 * @param {Array} boxes All boxes the arrow should not cross, including the two connected ones.
 * @param {number} lift Extra distance that keeps several arrows apart.
 * @param {number} width Width of the stage.
 * @returns {object} Path of the line, path of the arrow head, position and alignment of the label.
 */
export const turnedArrow = (from, to, boxes, lift, width) => {
    const turned = new Map(boxes.concat(from, to).map((box) =>
        [box, {left: box.top, top: width - box.left - box.width, width: box.height, height: box.width}]));
    const shape = arrow(turned.get(from), turned.get(to), [...turned.values()], lift);
    const x = width - shape.y;
    return {
        line: turnPath(shape.line, width),
        head: turnPath(shape.head, width),
        x: x > width / 2 ? x - 10 : x + 4,
        y: shape.x + 4,
        anchor: x > width / 2 ? 'end' : 'start',
    };
};

/**
 * Moves boxes along a vertical axis until none overlap, each as close to its pin as possible.
 *
 * Boxes that would overlap form a block, which is placed at the mean of the wanted positions. Sets top on every item.
 *
 * @param {Array} items Items with pin and height.
 * @param {number} low Upper limit of the first box.
 * @param {number} high Lower limit of the last box.
 * @param {number} gap Distance between boxes.
 */
export const settle = (items, low, high, gap) => {
    const blocks = [];
    let used = 0;
    const mean = (block) => block.sum / block.items.length;
    [...items].sort((a, b) => a.pin - b.pin || a.number - b.number).forEach((item) => {
        item.before = used;
        blocks.push({sum: item.pin - item.height / 2 - used, items: [item]});
        used += item.height + gap;
        while (blocks.length > 1 && mean(blocks[blocks.length - 1]) < mean(blocks[blocks.length - 2])) {
            const last = blocks.pop();
            const block = blocks[blocks.length - 1];
            block.sum += last.sum;
            block.items.push(...last.items);
        }
    });
    const highest = Math.max(low, high - used + gap);
    blocks.forEach((block) => {
        const start = Math.max(low, Math.min(highest, mean(block)));
        block.items.forEach((item) => {
            item.top = start + item.before;
        });
    });
};

/**
 * Moves overlapping boxes down until every box is visible.
 *
 * @param {Array} boxes Boxes with left, top, width and height; top is changed.
 * @returns {number} Lower end of the lowest box.
 */
export const separate = (boxes) => {
    const settled = [];
    [...boxes].sort((a, b) => a.top - b.top || a.left - b.left).forEach((box) => {
        const hits = (other) => box.left < other.left + other.width + GAP && other.left < box.left + box.width + GAP
            && box.top < other.top + other.height + GAP && other.top < box.top + box.height + GAP;
        for (let other = settled.find(hits); other; other = settled.find(hits)) {
            box.top = other.top + other.height + GAP;
        }
        settled.push(box);
    });
    return Math.max(0, ...settled.map((box) => box.top + box.height));
};
