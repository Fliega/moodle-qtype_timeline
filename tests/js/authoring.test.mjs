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
 * The visual editor of the question form: fields and canvas, trying the question, checks and files.
 *
 * @module     qtype_timeline/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {choose, key, load, refusal, seen, server, settle, template, texts, type} from './kit/moodle.mjs';
import {hands, open} from './board.mjs';

const TRY = 'qtype_timeline_try_draft';
const CHECK = 'qtype_timeline_check_draft';

const graded = (more = {}) => ({ok: true, message: '', fraction: 0.5, scoretext: '50%', penaltytext: '', edges: [], missed: [],
    cards: [{number: 1, title: '<img src=x> & p<0.05', status: 'correct', statustext: 'Right', badgeclass: 'text-bg-success',
        scoretext: '100%', deltatext: ''}],
    review: JSON.stringify({cards: {1: {status: 'incorrect', statustext: 'Wrong', target: 20}}, edges: {}, missed: []}), ...more});

/** Lets time pass. */
const wait = async(ms) => {
    mock.timers.tick(ms);
    await settle();
};

/** Opens the form of a question with three cards. */
const form = async({before = () => undefined} = {}) => {
    const field = (name, value) => `<input type="text" name="${name}" value="${value}">`;
    const cards = [['Lemon', 10, ''], ['p<0.05 & more', 30, 40], ['Milk', 60, '']].map(([title, target, end], row) =>
        field(`nodetitle[${row}]`, title) + field(`nodetarget[${row}]`, target) + field(`nodetargetend[${row}]`, end)
        + field(`nodetolerance[${row}]`, 2) + field(`nodelane[${row}]`, 0)
        + `<input type="checkbox" name="nodedistractor[${row}]" value="1">`).join('');
    const edges = [0, 1].map((row) => field(`edgefrom[${row}]`, 0) + field(`edgeto[${row}]`, 0) + field(`edgelabel[${row}]`, '')
        + field(`edgeweight[${row}]`, 1) + field(`edgefeedback[${row}]`, '')).join('');
    open(`<form id="mform"><select name="timelinemode"><option value="hybrid" selected></option></select>
        <select name="axistype"><option value="numeric" selected></option></select>${field('axismin', 0)}${field('axismax', 100)}
        ${field('tickinterval', 10)}${field('minortickinterval', 1)}${field('axisunit', '')}
        <input type="checkbox" name="snaptoticks" value="1" checked><textarea name="relationtypes">Cause\nA & B</textarea>
        <select name="orientation"><option value="horizontal" selected></option></select><textarea name="importtable"></textarea>
        ${cards}${edges}${template('import_file', {uniqid: 'file'})}
        ${template('author_canvas', {uniqid: 'editor', contextid: 12, editable: true, author: true, hasedges: true})}</form>`);
    server.answers({[CHECK]: {warnings: []}, [TRY]: graded()});
    before();
    await (await load('author_timeline')).init();
    await wait(600);
    const board = hands(document.querySelector('[data-region="qtype_timeline-author"]'));
    const named = (name) => document.querySelector(`[name="${name}"]`);
    return {...board, named, value: (name) => named(name).value};
};

test.beforeEach(() => mock.timers.enable({apis: ['setTimeout']}));
test.afterEach(() => mock.timers.reset());

test('Canvas and fields follow each other, and Undo takes both back', async() => {
    const editor = await form();
    editor.card(1).focus();
    key(editor.card(1), 'ArrowRight');
    assert.equal(editor.value('nodetarget[0]'), '20');
    key(editor.card(1), '+');
    assert.equal(editor.value('nodetolerance[0]'), '3');
    type(editor.named('nodetarget[2]'), '80');
    await wait(200);
    assert.match(editor.label(3), /80/);
    key(editor.card(1), 'z', {ctrlKey: true});
    assert.equal(editor.value('nodetarget[2]'), '80');

    key(editor.card(1), 'c');
    key(editor.card(3), 'Enter');
    assert.deepEqual([editor.value('edgefrom[0]'), editor.value('edgeto[0]'), editor.value('edgelabel[0]')], ['1', '3', 'Cause']);
    editor.named('edgefeedback[0]').value = 'because p<0.05';
    key(editor.card(3), 'Delete');
    assert.equal(editor.value('edgefrom[0]'), '0');
    assert.equal(editor.value('nodetarget[2]'), '');
    key(editor.card(3), 'z', {ctrlKey: true});
    assert.equal(editor.value('edgefeedback[0]'), 'because p<0.05');
    assert.equal(editor.value('nodetarget[2]'), '80');
});

test('An arrow cannot be drawn from a card whose title was cleared meanwhile', async() => {
    const editor = await form();
    await editor.press('connect');
    key(editor.card(1), 'Enter');
    type(editor.named('nodetitle[0]'), '');
    await wait(200);
    key(editor.card(3), 'Enter');
    assert.equal(editor.value('edgefrom[0]'), '0');
});

test('Trying the question shows the result, and the keyboard goes on from there', async() => {
    const editor = await form();
    await editor.press('viewtry');
    key(editor.card(1), 'Enter');
    editor.region('trycheck').focus();
    await editor.press('trycheck');
    const [{args}] = server.named(TRY);
    assert.deepEqual(JSON.parse(args.response).p, {1: {x: 50}});
    assert.equal(JSON.parse(args.formdata)['nodetitle[1]'], 'p<0.05 & more');
    assert.match(editor.region('tryresult').textContent, /<img src=x> & p<0\.05/);
    assert.equal(editor.region('tryresult').querySelector('img'), null);
    assert.ok(document.activeElement === editor.region('tryagain'));
    await editor.press('tryagain');
    assert.ok(document.activeElement === editor.region('trycheck'));
    assert.match(editor.label(1), /50/);
    // Nothing of it reaches the fields.
    assert.equal(editor.value('nodetarget[0]'), '10');
});

for (const way of ['refused', 'down', 'garbage', 'hanging']) {
    test(`When the server fails (${way}), the try says so in plain words and can be repeated`, async() => {
        const editor = await form();
        await editor.press('viewtry');
        key(editor.card(1), 'Enter');
        server.state = way;
        editor.region('trycheck').click();
        await editor.press('trycheck');
        await wait(60000);
        assert.equal(server.named(TRY).length, 1);
        assert.equal(editor.region('message').textContent, texts.errornoreply);
        assert.equal(editor.region('message').hidden, false);
        assert.deepEqual(seen.exceptions, []);
        server.state = 'ok';
        await editor.press('trycheck');
        assert.equal(editor.region('message').hidden, true);
        assert.equal(editor.region('tryresult').hidden, false);
    });
}

test('A refusal is told in the words of the server', async() => {
    const editor = await form({before: () => server.answers({[TRY]: refusal('nopermissions', 'You may not do this')})});
    await editor.press('viewtry');
    await editor.press('trycheck');
    assert.equal(editor.region('message').textContent, 'You may not do this');
});

test('A result that arrives late does not cover what was done meanwhile', async() => {
    let answer = null;
    const editor = await form({before: () => server.answers({[TRY]: () => new Promise((resolve) => {
        answer = resolve;
    })})});
    await editor.press('viewtry');
    await editor.press('trycheck');
    await editor.press('viewedit');
    answer(graded());
    await settle();
    assert.equal(editor.region('tryresult').hidden, true);
    key(editor.card(1), 'ArrowRight');
    assert.equal(editor.value('nodetarget[0]'), '20');

    await editor.press('viewtry');
    await editor.press('trycheck');
    key(editor.card(3), 'Enter');
    answer(graded());
    await settle();
    assert.equal(editor.region('tryresult').hidden, true);
    assert.equal(editor.region('trycheck').disabled, false);
});

test('Only the newest check is shown', async() => {
    const answers = [];
    const editor = await form();
    server.answers({[CHECK]: () => new Promise((resolve) => {
        answers.push(resolve);
    })});
    type(editor.named('nodetarget[0]'), '500');
    await wait(200);
    await wait(600);
    type(editor.named('nodetarget[0]'), '50');
    await wait(200);
    await wait(600);
    answers[1]({warnings: []});
    await settle();
    answers[0]({warnings: [{card: 1, message: 'outdated'}]});
    await settle();
    assert.equal(editor.region('problems').hidden, true);
});

test('After the login has ended, the form stays, and a page in the background asks nothing', async() => {
    const editor = await form();
    server.state = 'loggedout';
    type(editor.named('nodetarget[0]'), '20');
    await wait(200);
    await wait(600);
    assert.match(editor.region('problems').textContent, /logged out/);
    assert.deepEqual(seen.signin, []);
    const before = server.requests.length;
    choose(editor.named('nodetarget[0]'), '30');
    await wait(200);
    document.visibilityState = 'hidden';
    await wait(5000);
    assert.equal(server.requests.length, before);
    server.state = 'ok';
    document.visibilityState = 'visible';
    document.dispatchEvent(new window.Event('visibilitychange'));
    await wait(600);
    assert.equal(server.requests.length, before + 1);
    assert.equal(editor.region('problems').hidden, true);
});

test('A table is read from a file in UTF-8 and in the character set of Windows, and never in full if it is huge', async() => {
    const editor = await form();
    const input = document.querySelector('input[type="file"]');
    const read = async(...parts) => {
        Object.defineProperty(input, 'files', {configurable: true, value: [new Blob(parts)]});
        choose(input, '');
        for (let round = 0; round < 5; round++) {
            await settle();
        }
        return editor.value('importtable');
    };
    assert.equal(await read('\uFEFFSäure;1,5\nMilk 牛奶;6'), 'Säure;1,5\nMilk 牛奶;6');
    assert.equal(await read(Uint8Array.from([0x53, 0xE4, 0x75, 0x72, 0x65, 0x3B, 0x31])), 'Säure;1');
    assert.equal((await read('x'.repeat(3000000))).length, 500000);
});
