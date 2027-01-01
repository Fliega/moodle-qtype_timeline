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
 * A page with a timeline, for the tests. The axis from 0 to 100 lies between the pixels 30 and 930.
 *
 * @module     qtype_timeline/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {page, send, settle, stub, template, texts} from './kit/moodle.mjs';

/** Sizes of the parts of the page, which a test without a screen does not have. */
const box = (element) => {
    const has = (name) => element.classList?.contains(`qtype_timeline-${name}`);
    if (has('bankwrap') || has('bank')) {
        return {x: 0, y: 0, width: 960, height: 90};
    }
    if (has('viewport')) {
        return {x: 0, y: 100, width: 960, height: 400};
    }
    if (has('stage')) {
        return {x: -(element.parentElement?.scrollLeft ?? 0), y: 100, width: 960, height: 400};
    }
    return has('card') ? {x: 0, y: 0, width: 140, height: 50} : undefined;
};

/** Prepares the page for the modules. Texts with a place for a value are filled in by the modules themselves. */
export const open = (html) => {
    page(html);
    Object.defineProperty(window.Element.prototype, 'box', {configurable: true, get() {
        return box(this);
    }});
    Object.assign(window.Element.prototype, {scrollLeft: 0, scrollTop: 0});
    const own = (key) => (key in texts ? texts[key] : key);
    stub('core/str', {getString: async(key) => own(key), getStrings: async(list) => list.map(({key}) => own(key))});
};

/** What a person does with the canvas in an element. */
export const hands = (root) => {
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    const card = (number) => root.querySelector(`[data-card="${number}"]`);
    const pixel = (value) => 30 + value * 9;
    return {
        root, region, card, pixel,
        says: () => region('live').textContent,
        label: (number) => card(number).getAttribute('aria-label'),
        inBank: (number) => region('bank').contains(card(number)),
        press: async(name) => {
            region(name).click();
            await settle();
        },
        /** Moves a card to a value, with the finger or the mouse that has the given number. */
        drag: async(number, value, options = {}) => {
            send(card(number), 'pointerdown', {clientX: 5, clientY: 5, ...options});
            send(document, 'pointermove', {clientX: pixel(value), clientY: 300, ...options});
            send(document, 'pointerup', {clientX: pixel(value), clientY: 300, ...options});
            await new Promise((resolve) => {
                setTimeout(resolve);
            });
        },
    };
};

export const AXIS = {type: 'numeric', min: 0, max: 100, tick: 10, minortick: 1, unit: 'pH', snap: true};

/** Prints the canvas of an attempt like the server. */
export const canvas = (id, config = {}, name = `q1:${id}_answer`) => {
    const whole = {mode: 'hybrid', orientation: 'horizontal', axis: AXIS, lanes: [], labels: ['Direct cause', 'A & B'],
        response: {p: {}, e: []}, readonly: false, cards: ['Lemon', 'p<0.05 & more', '<img src=x onerror=alert(1)>'].map(
            (title, index) => ({number: index + 1, title, html: '', duration: index === 1})), ...config};
    return template('canvas', {uniqid: id, config: JSON.stringify(whole), fieldname: whole.readonly ? '' : name, value: '',
        hasedges: true, hasperiods: true, editable: !whole.readonly, author: false, banklabel: 'Cards to place', summary: ''});
};
