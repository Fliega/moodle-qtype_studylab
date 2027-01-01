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
 * A question on the page of a quiz and the editing form, as the tests need them.
 *
 * @module     qtype_studylab/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {readFileSync} from 'node:fs';
import {load, page, settle, template, text, type} from './kit/moodle.mjs';

const ROOT = new URL('../../', import.meta.url);
const read = (name) => readFileSync(new URL(name, ROOT), 'utf8');

/** Texts of the workspace, in the list of renderer.php and with the words of the story. */
const ui = () => {
    const list = /const TEXTS = \[(.*?)\];/s.exec(read('renderer.php'))[1];
    const words = {number: '{number}', total: '{total}', reason: '{reason}', units: 'adults', outcome: 'blood pressure'};
    return Object.fromEntries([...list.matchAll(/'([^']+)'/g)].map(([, name]) => [name, text(`ui:${name}`, undefined, words)]));
};

const option = (value, title, price = 0, more = {}) => ({value, title, text: '', price, impossible: '', says: `${title}.`, ...more});
const choice = (name, options) => ({name, title: `Choice of ${name}`, term: name, help: 'Help', options});

/** What the server sends for a question with a budget of 100 coins. */
const task = () => ({
    usageid: 7, slot: 1, planfirst: false, runsleft: 2, studies: 0, answer: {}, study: null, analysis: null, relevantvalue: 5, budget: 100,
    question: 'Does a new tablet help if p<0.05 & n>30?', background: '', relevant: 'A difference of 5 matters.', ui: ui(),
    choices: [
        choice('structure', [option('random', 'Chance decides', 10), option('ownchoice', 'They decide'),
            option('beforeafter', 'Before and after', 0, {impossible: 'The plant has one harvest.'})]),
        choice('comparison', [option('nothing', 'Nothing'), option('placebo', 'A sugar tablet', 20)]),
        choice('blinding', [option('open', 'Everybody knows'), option('both', 'Nobody knows', 10)]),
        choice('sampling', [option('volunteers', 'Volunteers')]),
    ],
    texts: {measured: {title: 'What do you record?', term: 't', help: 'h'}, participants: {title: 'How many people?', term: 't', help: 'h'}},
    measurable: [{value: 'age', title: 'Age', price: 5}, {value: 'severity', title: 'Pressure <b>before</b>', price: 5}],
    participants: {min: 10, max: 60, price: 1, start: 30, one: 'people', two: 'people in each group'},
    kinds: {1: [{value: 'change', title: 'Look at the change'}], 2: [{value: 'groups', title: 'Compare the groups'}, {value: 'adjusted', title: 'Keep something equal'}]},
    statements: ['evidence', 'weak'].map((name) => ({name, title: `About ${name}`, options: [
        {value: `${name}1`, title: `First ${name}`}, {value: `${name}2`, title: `Second ${name}`}, {value: 'none', title: `None ${name}`}]})),
});

/** A study as run_study returns it. */
export const study = (number = 1, more = {}) => ({
    plan: {structure: 'ownchoice', sampling: 'volunteers', measured: ['age'], participants: 30}, sentence: 'They decide.', binary: false,
    axis: 'Pressure (mmHg)', ends: ['0.012', '0.048'], number, runsleft: 2 - number, download: null,
    groups: [{label: 'Tablet', text: 'on average 0.02', mean: 0.02, count: 2, values: [0.012, 0.03]},
        {label: 'Others', text: 'on average 0.04', mean: 0.04, count: 2, values: [0.03, 0.048]}],
    table: {headers: ['Tablet', 'Others'], rows: [{name: 'Age', cells: ['50', '51']}]}, ...more,
});

/** A comparison as analyse returns it. */
export const comparison = (kind = 'groups', adjust = []) => ({
    kind, adjust, looks: 'One comparison', difference: `Difference: 6 (${[kind, ...adjust].join(' ')})`, interval: 'From 2 to 10', low: 2, high: 10, estimate: 6, terms: 'Welch',
    reading: [{value: 'a', title: 'The best estimate is 6'}, {value: 'b', title: 'Of all people'}],
});

/** Opens the page of a quiz with these questions. Each entry changes the settings of one question. */
export const attempt = async(...questions) => {
    const configs = (questions.length ? questions : [{}]).map((more, i) => ({...task(), slot: i + 1, ...more}));
    page(`<form id="responseform"><input type="hidden" name="sesskey" value="key">${configs.map((config) => template('workspace', {
        inputname: `q7:${config.slot}_answer`, answer: '', config: JSON.stringify(config),
    }).replace('uniq1', `q${config.slot}`)).join('')}</form>`);
    const {init} = await load('workspace');
    return configs.map(({slot}) => {
        init(`q${slot}`);
        const root = document.getElementById(`q${slot}`);
        const button = (title) => {
            const found = [...root.querySelectorAll('button')].find((one) => one.textContent.startsWith(title));
            if (!found) {
                throw new Error(`There is no button "${title}" in: ${root.textContent}`);
            }
            return found;
        };
        return {
            root, button,
            async press(...titles) {
                for (const title of titles) {
                    button(title).click();
                    await settle();
                }
            },
            people(number) {
                const field = root.querySelector('input[type="range"]');
                type(field, String(number));
                field.dispatchEvent(new Event('change', {bubbles: true}));
            },
            get heading() {
                return root.querySelector('[data-qtstl-heading]').textContent;
            },
            get message() {
                return root.querySelector('.qtstl-message').textContent;
            },
            get outdated() {
                return root.querySelector('.qtstl-outdated').textContent;
            },
            get answer() {
                return JSON.parse(root.querySelector('[data-qtstl-answer]').value || 'null');
            },
        };
    });
};

/** Goes through the plan of a question until the button that runs the study. */
export const plan = async(question) => {
    await question.press('Start planning', 'They decide', 'Next', 'Age', 'Next', 'My plan is ready');
};

/** The definition that a template holds. */
export const definition = (name = 'bloodpressure') => JSON.parse(read(`library/${name}.json`));

/** Opens the editing form. */
export const form = async({source = JSON.stringify(definition()), chosen = 'bloodpressure', returned = false} = {}) => {
    page(`<form><input name="name" value="Blood pressure tablet"><textarea id="qt" name="questiontext[text]">&lt;p&gt;Plan a study.&lt;/p&gt;</textarea>
        <select name="template"><option value="">Keep</option><option value="bloodpressure">Blood pressure</option><option value="coffee">Coffee</option>
        <option value="webpage">Web page</option></select>${template('editor').replace('uniq1', 'ed')}
        <div id="fitem_id_definition"><textarea name="definition"></textarea></div></form>`);
    const fields = document.querySelector('form').elements;
    fields.template.value = chosen;
    fields.definition.value = source;
    await (await load('editor')).init('ed', 5, returned);
    return {
        fields,
        root: document.getElementById('ed'),
        get study() {
            return JSON.parse(fields.definition.value);
        },
        field: (label, place = document) => [...place.querySelectorAll('.qtstl-field')].find((one) => one.textContent === label).querySelector('input, textarea'),
    };
};
