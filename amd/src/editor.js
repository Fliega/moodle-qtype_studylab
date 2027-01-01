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
 * Fields for the details of a study in the editing form. The text field with the definition stays the source of truth.
 *
 * @module     qtype_studylab/editor
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {alert as showAlert, exception, saveCancelPromise} from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {el} from 'qtype_studylab/dom';
import {request, cause} from 'qtype_studylab/request';

const STORY = ['question', 'background', 'treatment', 'treated', 'other', 'nothing', 'placebo', 'units', 'population', 'easy',
    'drawn'];

/** Numbers with the place where they are in the definition. */
const NUMBERS = {
    effect: ['outcome', 'effect'], relevant: ['outcome', 'relevant'], mean: ['outcome', 'mean'], sd: ['outcome', 'sd'],
    expectation: ['distortion', 'expectation'], observer: ['distortion', 'observer'], trend: ['distortion', 'trend'],
    budget: ['budget'], price: ['participants', 'price'], max: ['participants', 'max'],
};

const OWN = ['editor:story', 'editor:numbers', 'editor:influences', 'editor:influencesinfo', 'editor:checking', 'editor:broken',
    'editor:replace', 'editor:usetemplate', 'editor:failed', 'ui:errorserver', 'ui:errorsession',
    'field:outcomename', 'field:outcomeunit', 'field:name', 'field:onoutcome', 'field:onchoice',
    'field:measurable', 'field:costs', 'template'];

/**
 * The fields of one form.
 */
class Editor {
    /**
     * Set up the fields.
     *
     * @param {HTMLElement} root Element of the editor.
     * @param {Number} contextid Context of the question category.
     * @param {Object} texts Language strings by name.
     * @param {Boolean} returned Whether the form came back with a message.
     */
    constructor(root, contextid, texts, returned) {
        this.root = root;
        this.contextid = contextid;
        this.texts = texts;
        this.form = root.closest('form');
        this.source = this.form.elements.definition;
        this.fields = root.querySelector('[data-qtstl-fields]');
        this.report = root.querySelector('[data-qtstl-report]');
        this.template = this.form.elements.template;
        this.changed = returned || this.template.value === '';
        this.current = this.template.value;
        this.untouched = this.own();
        this.source.addEventListener('change', () => {
            this.changed = true;
            this.build();
        });
        this.template.addEventListener('change', () => this.useTemplate());
        root.querySelector('[data-qtstl-check]').addEventListener('click', () => this.check());
        this.build();
        // Most people never need the text, so it moves to the details. They open when something in it is wrong.
        const details = root.querySelector('details');
        const item = document.getElementById('fitem_id_definition');
        details.append(item);
        details.open = Boolean(item.querySelector('.is-invalid'));
        root.hidden = false;
    }

    /**
     * Ask the server.
     *
     * @param {String} method Name of the web service without the plugin.
     * @param {Object} args Arguments.
     * @return {Promise<Object>}
     */
    ask(method, args) {
        return request(`qtype_studylab_${method}`, {contextid: this.contextid, ...args});
    }

    /**
     * Tell why the server gave no result.
     *
     * @param {Error|Object} error What was thrown.
     */
    fail(error) {
        const reason = cause(error);
        if (reason) {
            showAlert(this.texts['editor:failed'], this.texts[`ui:error${reason}`]);
        } else {
            exception(error);
        }
    }

    /**
     * Name and question text as they are now.
     *
     * @return {String}
     */
    own() {
        const field = this.form.elements['questiontext[text]'];
        window.tinyMCE?.get(field.id)?.save();
        // Visual editors write the same text with other tags and entities.
        const words = new DOMParser().parseFromString(field.value, 'text/html').body.textContent;
        return [this.form.elements.name.value, words].map((text) => text.replace(/\s+/g, ' ').trim()).join('\n');
    }

    /**
     * Take a template.
     */
    async useTemplate() {
        const name = this.template.value;
        if (!name) {
            return;
        }
        if (this.changed || this.own() !== this.untouched) {
            try {
                await saveCancelPromise(this.texts.template, this.texts['editor:replace'],
                    this.texts['editor:usetemplate']);
            } catch (cancelled) {
                this.template.value = this.current;
                return;
            }
        }
        const pending = new Pending('qtype_studylab/template');
        try {
            const template = await this.ask('use_template', {name});
            if (this.template.value !== name) {
                // Another template was chosen in the meantime, for example with the arrow keys. Its own request fills the form.
                pending.resolve();
                return;
            }
            this.source.value = template.definition;
            this.form.elements.name.value = template.title;
            this.setQuestionText(template.questiontext);
            this.current = name;
            this.changed = false;
            this.untouched = this.own();
            this.report.replaceChildren();
            this.build();
        } catch (error) {
            if (this.template.value === name) {
                this.template.value = this.current;
                this.fail(error);
            }
        }
        pending.resolve();
    }

    /**
     * Write the question text, also into a visual editor.
     *
     * @param {String} html Text.
     */
    setQuestionText(html) {
        const field = this.form.elements['questiontext[text]'];
        field.value = html;
        const visual = window.tinyMCE?.get(field.id);
        if (visual) {
            visual.setContent(html);
            visual.save();
        }
        field.dispatchEvent(new Event('change', {bubbles: true}));
    }

    /**
     * Check the study and show how it behaves.
     */
    async check() {
        const pending = new Pending('qtype_studylab/check');
        this.report.textContent = this.texts['editor:checking'];
        try {
            const {html} = await this.ask('check_definition', {definition: this.source.value});
            Templates.replaceNodeContents(this.report, html, '');
        } catch (error) {
            this.report.replaceChildren();
            this.fail(error);
        }
        pending.resolve();
    }

    /**
     * Build the fields from the text.
     */
    build() {
        try {
            this.definition = JSON.parse(this.source.value);
            this.fields.replaceChildren(this.story(), this.numbers(), this.influences());
        } catch (error) {
            this.fields.replaceChildren(el('p', {'class': 'alert alert-warning'}, this.texts['editor:broken']));
        }
    }

    /**
     * Change the definition and write it to the text field.
     *
     * @param {Function} change Changes this.definition.
     */
    write(change) {
        change(this.definition);
        this.changed = true;
        this.source.value = JSON.stringify(this.definition, null, 4);
    }

    /**
     * A field with its label.
     *
     * @param {String} label Label.
     * @param {String|Number|Boolean} value Value.
     * @param {Function} change Gets the new value.
     * @return {Element}
     */
    field(label, value, change) {
        const type = {number: 'number', 'boolean': 'checkbox'}[typeof value] ?? 'text';
        const input = el(type === 'text' && String(value).length > 60 ? 'textarea' : 'input', {
            type: type === 'text' ? null : type,
            step: type === 'number' ? 'any' : null,
            'class': type === 'checkbox' ? 'form-check-input position-static' : 'form-control',
            change: () => {
                if (type === 'checkbox') {
                    change(input.checked);
                } else if (type === 'text') {
                    change(input.value);
                } else if (Number.isFinite(input.valueAsNumber)) {
                    value = input.valueAsNumber;
                    change(value);
                } else {
                    // Empty, or not a number for this browser: show what is still in the study.
                    input.value = value;
                }
            },
        });
        if (type === 'checkbox') {
            input.checked = value;
        } else {
            input.value = value;
        }
        return el('label', {'class': 'qtstl-field'}, el('span', {}, label), input);
    }

    /**
     * Texts of the story.
     *
     * @return {Element}
     */
    story() {
        const {story, outcome} = this.definition;
        return el('fieldset', {}, el('legend', {'class': 'h6'}, this.texts['editor:story']),
            STORY.map((name) => this.field(this.texts[`story:${name}`], story[name] ?? '', (value) => this.write(() => {
                story[name] = value;
            }))),
            ['name', 'unit'].map((name) => this.field(this.texts[`field:outcome${name}`], outcome[name] ?? '',
                (value) => this.write(() => {
                    outcome[name] = value;
                }))));
    }

    /**
     * Numbers of the hidden model and prices.
     *
     * @return {Element}
     */
    numbers() {
        return el('fieldset', {}, el('legend', {'class': 'h6'}, this.texts['editor:numbers']),
            Object.entries(NUMBERS).map(([name, path]) => {
                const last = path[path.length - 1];
                const holder = path.length > 1 ? this.definition[path[0]] : this.definition;
                return this.field(this.texts[`field:${name}`], Number(holder[last] ?? 0), (value) => this.write(() => {
                    holder[last] = value;
                }));
            }));
    }

    /**
     * Hidden influences.
     *
     * @return {Element}
     */
    influences() {
        const {outcome, choosing, variables} = this.definition;
        // An empty object comes from the server as an empty list, which would lose its entries.
        [outcome, choosing].forEach((holder) => {
            holder.causes = {...holder.causes};
        });
        const strength = (label, causes, id) => this.field(label, Number(causes[id] ?? 0), (value) => this.write(() => {
            causes[id] = value;
        }));
        return el('fieldset', {}, el('legend', {'class': 'h6'}, this.texts['editor:influences']),
            el('p', {'class': 'qtstl-small'}, this.texts['editor:influencesinfo']),
            variables.map((variable) => el('div', {'class': 'qtstl-influence', role: 'group', 'aria-label': variable.name},
                this.field(this.texts['field:name'], variable.name, (value) => this.write(() => {
                    variable.name = value;
                })),
                strength(this.texts['field:onoutcome'], outcome.causes, variable.id),
                variable.moved ? null : strength(this.texts['field:onchoice'], choosing.causes, variable.id),
                this.field(this.texts['field:costs'], Number(variable.price ?? 0), (value) => this.write(() => {
                    variable.price = value;
                })),
                this.field(this.texts['field:measurable'], Boolean(variable.measurable ?? true), (value) => this.write(() => {
                    variable.measurable = value;
                })))));
    }
}

/**
 * Start the editor.
 *
 * @param {String} id Id of its element.
 * @param {Number} contextid Context of the question category.
 * @param {Boolean} returned Whether the form came back with a message.
 */
export const init = async(id, contextid, returned = false) => {
    const pending = new Pending('qtype_studylab/editor');
    try {
        const names = [...OWN, ...STORY.map((name) => `story:${name}`), ...Object.keys(NUMBERS).map((name) => `field:${name}`)];
        const strings = await getStrings(names.map((key) => ({key, component: 'qtype_studylab'})));
        const texts = Object.fromEntries(names.map((name, i) => [name, strings[i]]));
        new Editor(document.getElementById(id), contextid, texts, returned);
    } catch (error) {
        exception(error);
    }
    pending.resolve();
};
