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
 * Answering a question with the mouse, a finger and the keyboard, and looking at the result.
 *
 * @module     qtype_timeline/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, load, seen, send, settle, texts} from './kit/moodle.mjs';
import {canvas, hands, open} from './board.mjs';

/** Opens a page with questions. */
const attempt = async(...configs) => {
    open(`<form id="responseform">${configs.map((config, index) => canvas(`board${index + 1}`, config)).join('')}</form>`);
    document.querySelectorAll('[data-region="qtype_timeline-root"]').forEach((root, index) => {
        root.id = `board${index + 1}`;
    });
    const {init} = await load('student_timeline');
    const boards = [];
    for (let number = 1; number <= configs.length; number++) {
        await init(`board${number}`);
        const board = hands(document.getElementById(`board${number}`));
        boards.push({...board, answer: () => {
            const text = board.region('answer').value;
            return text === '' ? null : JSON.parse(text);
        }});
    }
    await settle();
    return boards;
};

test('Opening a page changes no answer, and titles stay text', async() => {
    const [board] = await attempt({});
    assert.equal(board.answer(), null);
    assert.deepEqual(seen.changed ?? [], []);
    assert.equal(board.root.querySelector('img'), null);
    assert.equal(board.card(3).querySelector('.qtype_timeline-cardtitle').textContent, '<img src=x onerror=alert(1)>');
});

test('A card is dragged to the axis and back, and the answer follows', async() => {
    const [board] = await attempt({});
    let changes = 0;
    document.querySelector('form').addEventListener('change', () => changes++);
    await board.drag(1, 42.3);
    assert.deepEqual(board.answer(), {p: {1: {x: 42}}, e: []});
    assert.equal(changes, 1);
    send(board.card(1), 'pointerdown', {clientX: board.pixel(42), clientY: 300});
    send(document, 'pointermove', {clientX: 200, clientY: 40});
    send(document, 'pointerup', {clientX: 200, clientY: 40});
    assert.equal(board.answer(), null);
    assert.ok(board.inBank(1));
});

test('A drag that the system takes away leaves the card where it was', async() => {
    const [board] = await attempt({response: {p: {1: {x: 10}}, e: []}});
    send(board.card(1), 'pointerdown', {clientX: 120, clientY: 300});
    send(document, 'pointermove', {clientX: 500, clientY: 300});
    assert.ok(board.root.querySelector('.qtype_timeline-shadow'));
    send(document, 'pointercancel', {clientX: 500, clientY: 300});
    assert.equal(board.root.querySelector('.qtype_timeline-shadow'), null);
    assert.match(board.label(1), /10 pH/);
});

test('A second finger neither moves nor drops the card that the first one holds', async() => {
    const [board] = await attempt({});
    send(board.card(1), 'click');
    send(board.card(1), 'pointerdown', {clientX: 5, clientY: 5, pointerId: 1, pointerType: 'touch'});
    send(document, 'pointermove', {clientX: board.pixel(20), clientY: 300, pointerId: 1, pointerType: 'touch'});
    send(document, 'pointermove', {clientX: board.pixel(90), clientY: 300, pointerId: 2, pointerType: 'touch'});
    send(document, 'pointerup', {clientX: board.pixel(90), clientY: 300, pointerId: 2, pointerType: 'touch'});
    assert.equal(board.answer(), null);
    send(document, 'pointerup', {clientX: board.pixel(20), clientY: 300, pointerId: 1, pointerType: 'touch'});
    assert.deepEqual(board.answer().p, {1: {x: 20}});
});

test('A finger that only scrolls the page moves no card, a tap and a second tap place it', async() => {
    const [board] = await attempt({});
    await board.drag(1, 50, {pointerType: 'touch'});
    assert.equal(board.answer(), null);
    send(board.card(1), 'click');
    send(board.region('viewport').firstElementChild, 'click', {clientX: board.pixel(70), clientY: 300});
    assert.deepEqual(board.answer().p, {1: {x: 70}});
});

test('The keyboard places, moves, stretches and returns a card', async() => {
    const [board] = await attempt({});
    const card = board.card(2);
    card.focus();
    key(card, 'Enter');
    assert.deepEqual(board.answer().p[2], {x: 50, x2: 60});
    key(card, 'ArrowRight');
    key(card, 'ArrowLeft', {shiftKey: true});
    assert.deepEqual(board.answer().p[2], {x: 59, x2: 69});
    key(card, 'e');
    key(card, 'ArrowRight');
    assert.deepEqual(board.answer().p[2], {x: 59, x2: 79});
    assert.ok(document.activeElement === card);
    key(card, 'Delete');
    assert.equal(board.answer(), null);
    // The end of a card that came back to the axis is not moved by surprise.
    key(card, 'z', {ctrlKey: true});
    key(card, 'ArrowRight', {shiftKey: true});
    assert.deepEqual(board.answer().p[2], {x: 60, x2: 80});
});

test('After Undo has taken a card away, the arrow keys move the whole card again', async() => {
    const [board] = await attempt({});
    const card = board.card(2);
    card.focus();
    key(card, 'Enter');
    key(card, 'e');
    key(card, 'z', {ctrlKey: true});
    key(card, 'Enter');
    key(card, 'ArrowRight');
    assert.deepEqual(board.answer().p[2], {x: 60, x2: 70});
});

test('A key that is held down acts once', async() => {
    const [board] = await attempt({response: {p: {1: {x: 10}, 2: {x: 30, x2: 40}, 3: {x: 60}}, e: []}});
    const hold = (number, name) => [false, true, true].forEach((repeat) => send(board.card(number), 'keydown', {key: name, repeat}));
    hold(2, 'e');
    key(board.card(2), 'ArrowRight');
    assert.deepEqual(board.answer().p[2], {x: 30, x2: 50});
    // Enter on the second card ends the arrow. It must not start the next one from there.
    await board.press('connect');
    hold(1, 'Enter');
    hold(2, 'Enter');
    hold(3, 'Enter');
    assert.deepEqual(board.answer().e, [[1, 2, 0]]);
});

test('Arrows get a label, can be changed in the list and go with their card', async() => {
    const [board] = await attempt({response: {p: {1: {x: 10}, 2: {x: 30, x2: 40}}, e: []}});
    key(board.card(1), 'c');
    key(board.card(2), 'Enter');
    assert.deepEqual(board.answer().e, [[1, 2, 0]]);
    assert.match(board.region('edgelist').textContent, /p<0\.05 & more/);
    choose(board.region('edgelist').querySelector('select'), '1');
    assert.deepEqual(board.answer().e, [[1, 2, 1]]);
    key(board.card(1), 'Delete');
    assert.deepEqual(board.answer(), {p: {2: {x: 30, x2: 40}}, e: []});
    key(board.card(2), 'z', {ctrlKey: true});
    assert.deepEqual(board.answer().e, [[1, 2, 1]]);
});

test('Two questions on one page do not touch each other', async() => {
    const [one, two] = await attempt({}, {});
    one.card(1).focus();
    key(one.card(1), 'Enter');
    await two.drag(3, 20);
    assert.deepEqual(Object.keys(one.answer().p), ['1']);
    assert.deepEqual(two.answer().p, {3: {x: 20}});
    key(two.card(3), 'z', {ctrlKey: true});
    assert.equal(two.answer(), null);
    assert.ok(one.answer());
});

test('A finished question cannot be changed and shows its feedback as text', async() => {
    const review = {cards: {1: {status: 'incorrect', statustext: 'Wrong', target: 20, deltatext: 'Off by 5',
        feedback: 'Only if p<0.05 <b>!</b>'}}, edges: {}, missed: [{from: 1, to: 2, label: 'A & B', feedback: 'n<30'}]};
    const [board] = await attempt({readonly: true, review, response: {p: {1: {x: 25}, 2: {x: 30, x2: 40}}, e: []}});
    assert.equal(board.region('answer'), null);
    key(board.card(1), 'ArrowRight');
    key(board.card(1), 'Delete');
    await board.drag(1, 90);
    assert.match(board.label(1), /25 pH/);
    key(board.card(1), 'Enter');
    assert.match(board.region('feedbackbox').textContent, /Only if p<0\.05 <b>!<\/b>/);
    assert.equal(board.region('feedbackbox').querySelector('b'), null);
    assert.ok(board.region('edgelist').textContent.includes(texts.edgemissed));
    assert.match(board.region('edgelist').textContent, /n<30/);
});
