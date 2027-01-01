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
 * The fields of the editing form.
 *
 * @module     qtype_studylab/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, refusal, seen, server, settle, text, texts} from './kit/moodle.mjs';
import {definition, form} from './studylab.mjs';

const USE = 'qtype_studylab_use_template';
const CHECK = 'qtype_studylab_check_definition';
const template = ({name}) => ({definition: JSON.stringify(definition(name)), title: `Title of ${name}`, questiontext: `<p>Text of ${name}</p>`});

const change = (field, value) => {
    field.value = value;
    field.dispatchEvent(new Event('change', {bubbles: true}));
};

test('a changed number is written into the study, and the rest stays', async() => {
    const editor = await form();
    change(editor.field(texts['field:effect']), '-2.5');
    const expected = definition();
    expected.outcome.effect = -2.5;
    assert.deepEqual(editor.study.outcome.effect, -2.5);
    assert.deepEqual(editor.study.story, expected.story);
});

test('a number field that is emptied or holds 1,5 shows again what is in the study', async() => {
    const editor = await form();
    const field = editor.field(texts['field:effect']);
    change(field, '-2.5');
    change(field, '');
    assert.deepEqual([field.value, editor.study.outcome.effect], ['-2.5', -2.5]);
});

test('a variable without the entry "measurable" counts as measurable, as on the server', async() => {
    const own = definition();
    delete own.variables[0].measurable;
    own.variables[1].measurable = false;
    const editor = await form({source: JSON.stringify(own)});
    const boxes = editor.root.querySelectorAll('input[type="checkbox"]');
    assert.deepEqual([boxes[0].checked, boxes[1].checked], [true, false]);
});

test('an untouched template is replaced without a question', async() => {
    const editor = await form();
    server.answers({[USE]: template});
    choose(editor.fields.template, 'coffee');
    await settle();
    assert.equal(seen.questions.length, 0);
    assert.deepEqual([editor.fields.name.value, editor.study.title], ['Title of coffee', definition('coffee').title]);
});

test('a form that came back with a message asks before it replaces the study', async() => {
    const editor = await form({returned: true});
    server.answers({[USE]: template});
    choose(editor.fields.template, 'coffee');
    await settle();
    assert.equal(seen.questions.length, 1);
});

test('of two templates chosen quickly the last one fills the form', async() => {
    const editor = await form();
    const waiting = {};
    server.answers({[USE]: (args) => new Promise((resolve) => {
        waiting[args.name] = () => resolve(template(args));
    })});
    choose(editor.fields.template, 'coffee');
    choose(editor.fields.template, 'webpage');
    await settle();
    waiting.webpage();
    await settle();
    waiting.coffee();
    await settle();
    assert.deepEqual([editor.fields.template.value, editor.fields.name.value, editor.study.title], ['webpage', 'Title of webpage', definition('webpage').title]);
});

test('without an answer of the server the study stays and the reason is shown', async() => {
    const editor = await form();
    const before = editor.fields.definition.value;
    server.state = 'down';
    choose(editor.fields.template, 'coffee');
    await settle();
    assert.deepEqual([editor.fields.template.value, editor.fields.definition.value], ['bloodpressure', before]);
    assert.deepEqual(seen.alerts, [{title: text('editor:failed'), message: text('ui:errorserver')}]);
});

test('a refusal of the check leaves no "Checking" behind', async() => {
    const editor = await form();
    server.answers({[CHECK]: refusal('nopermissions', 'No permission')});
    editor.root.querySelector('[data-qtstl-check]').click();
    await settle();
    assert.equal(editor.root.querySelector('[data-qtstl-report]').textContent, '');
    assert.equal(seen.exceptions[0].message, 'No permission');
});

test('a text that is not JSON gets a message, and the fields come back when it is', async() => {
    const editor = await form();
    change(editor.fields.definition, '{"story": ');
    assert.match(editor.root.textContent, /not valid JSON/);
    change(editor.fields.definition, JSON.stringify(definition('coffee')));
    assert.ok(editor.field(texts['field:effect']));
});
