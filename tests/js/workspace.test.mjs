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
 * The steps of a student from the plan to the conclusion.
 *
 * @module     qtype_studylab/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {refusal, server, settle, texts} from './kit/moodle.mjs';
import {attempt, comparison, plan, study} from './studylab.mjs';

const RUN = 'qtype_studylab_run_study';
const ANALYSE = 'qtype_studylab_analyse';

const view = (value) => ({view: JSON.stringify(value)});
const works = () => server.answers({
    [RUN]: ({known}) => view(study(known + 1)),
    [ANALYSE]: ({analysis}) => {
        const {kind, adjust} = JSON.parse(analysis);
        return view(comparison(kind, adjust));
    },
});

test('choices that depend on an earlier one come and go with it, and a single option is not asked', async() => {
    const [question] = await attempt();
    await question.press('Start planning');
    assert.match(question.root.textContent, /Choice 1 of 3/);
    await question.press('Chance decides');
    assert.match(question.root.textContent, /Choice 1 of 4/);
    await question.press('Next', 'A sugar tablet');
    assert.match(question.root.textContent, /Choice 2 of 5/);
    await question.press('Next', 'Nobody knows', 'Back', 'Back', 'They decide');
    assert.deepEqual(question.answer.plan, {structure: 'ownchoice', sampling: 'volunteers', measured: []});
});

test('an impossible choice says why and is not taken', async() => {
    const [question] = await attempt();
    await question.press('Start planning', 'Before and after');
    assert.equal(question.message, 'Not possible: The plant has one harvest.');
    assert.equal(question.button('Before and after').getAttribute('aria-pressed'), 'false');
    await question.press('Next');
    assert.equal(question.message, texts['ui:chooseone']);
});

test('the plan cannot cost more than the budget', async() => {
    const [question] = await attempt();
    await question.press('Start planning', 'They decide', 'Next', 'Age', 'Next');
    question.people(50);
    await question.press('My plan is ready');
    assert.match(question.message, /^5 coins too many/);
    question.people(45);
    await question.press('My plan is ready');
    assert.equal(question.heading, texts['ui:runtitle']);
});

test('a study is run, compared and concluded', async() => {
    const [question] = await attempt();
    works();
    await plan(question);
    await question.press('Run my study');
    assert.equal(question.heading, texts['ui:looktitle']);
    await question.press('Keep something equal', 'Draw my conclusion');
    assert.equal(question.message, texts['ui:pickvariable']);
    await question.press('Age', 'Draw my conclusion', 'The best estimate', 'Next', 'First evidence', 'Next', 'First weak', 'Second weak', 'None weak');
    assert.deepEqual(question.answer, {plan: study().plan, analysis: {kind: 'adjusted', adjust: ['age']}, reading: 'a', evidence: 'evidence1', weak: ['none'], study: 1});
    await question.press('Second weak', 'Next');
    assert.deepEqual([question.answer.weak, question.heading], [['weak2'], texts['ui:done']]);
});

test('the ends of the axis are the numbers of the server, also when they are small', async() => {
    const [question] = await attempt({study: study(), studies: 1});
    const ends = question.root.querySelector('.qtstl-ends');
    assert.deepEqual(ends.querySelectorAll('span').map((one) => one.textContent), ['0.012', 'Pressure (mmHg)', '0.048']);
    assert.doesNotMatch(question.root.querySelector('svg').innerHTML + question.root.querySelector('.qtstl-plot').innerHTML, /NaN|Infinity/);
});

for (const [state, reason] of [['refused', 'errorserver'], ['down', 'errorserver'], ['loggedout', 'errorsession']]) {
    test(`server ${state}: the plan stays, the reason is shown, and the next try works`, async() => {
        const [question] = await attempt();
        works();
        await plan(question);
        const before = question.answer;
        server.state = state;
        await question.press('Run my study');
        assert.equal(question.message, texts[`ui:${reason}`]);
        assert.deepEqual([question.answer, question.heading], [before, texts['ui:runtitle']]);
        server.state = 'ok';
        await question.press('Run my study');
        assert.equal(question.heading, texts['ui:looktitle']);
    });
}

test('a double click runs one study', async() => {
    const [question] = await attempt();
    works();
    await plan(question);
    question.button('Run my study').click();
    question.button('Run my study').click();
    await settle();
    assert.equal(server.named(RUN).length, 1);
});

test('a conclusion about a study that another tab has replaced gets a warning that stays', async() => {
    const [question] = await attempt({study: study(), studies: 1, analysis: comparison(), answer: {plan: study().plan, analysis: {kind: 'groups', adjust: []}, reading: 'a'}});
    server.answers({[ANALYSE]: refusal('error:outdated', 'Another study was run')});
    await question.press('Of all people');
    assert.equal(question.outdated, 'Another study was run');
    await question.press('Next');
    assert.equal(question.outdated, 'Another study was run');
});

test('two questions on one page keep their answers apart', async() => {
    const [first, second] = await attempt({}, {});
    works();
    await plan(first);
    await second.press('Start planning', 'Chance decides');
    await first.press('Run my study');
    assert.deepEqual([first.answer.study, second.answer.study], [1, 0]);
    assert.equal(second.answer.plan.structure, 'random');
    assert.deepEqual(server.requests.map(({args}) => args.slot), [1]);
});

test('texts of the author are shown as text', async() => {
    const [question] = await attempt();
    assert.equal(question.heading, 'Does a new tablet help if p<0.05 & n>30?');
    await question.press('Start planning', 'They decide', 'Next');
    assert.ok(question.button('Pressure <b>before</b>'));
});

test('a saved half comparison opens the results again, not the conclusion', async() => {
    const [question] = await attempt({study: study(), studies: 1, answer: {plan: study().plan, analysis: {kind: 'adjusted', adjust: []}, reading: 'a'}});
    assert.equal(question.heading, texts['ui:looktitle']);
    assert.equal(question.button('Keep something equal').getAttribute('aria-pressed'), 'true');
});
