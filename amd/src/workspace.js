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
 * The place where a student plans a study, runs it, looks at the results and draws a conclusion, one decision at a time.
 *
 * @module     qtype_studylab/workspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {el, svg} from 'qtype_studylab/dom';
import * as plot from 'qtype_studylab/plot';
import {request, cause} from 'qtype_studylab/request';

const STEPS = ['question', 'plan', 'run', 'look', 'conclude'];

const ICONS = {
    random: 'M6 6h28v28H6zM14 14h.1M26 14h.1M20 20h.1M14 26h.1M26 26h.1',
    ownchoice: 'M20 6a6 6 0 1 1 0 12a6 6 0 1 1 0-12M8 34c0-8 5-12 12-12s12 4 12 12',
    beforeafter: 'M20 6a14 14 0 1 1 0 28a14 14 0 1 1 0-28M20 12v8l6 4',
    nothing: 'M20 6a14 14 0 1 1 0 28a14 14 0 1 1 0-28M13 20h14',
    placebo: 'M12 13h16a7 7 0 0 1 0 14H12a7 7 0 0 1 0-14M20 13v14',
    open: 'M4 20s6-10 16-10 16 10 16 10-6 10-16 10S4 20 4 20zM20 16a4 4 0 1 1 0 8a4 4 0 1 1 0-8',
    participants: 'M4 18s6 9 16 9 16-9 16-9M10 25l-3 4M20 27v5M30 25l3 4',
    both: 'M4 14s6 9 16 9 16-9 16-9M10 21l-3 4M20 23v5M30 21l3 4M12 34h16',
    volunteers: 'M6 16v8h6l14 8V8L12 16zM32 15v10',
    randomsample: 'M8 11h24M8 20h24M8 29h24',
};

/**
 * One question on the page.
 */
class Workspace {
    /**
     * Set up a question.
     *
     * @param {HTMLElement} root Element of the question.
     */
    constructor(root) {
        this.root = root;
        this.config = JSON.parse(root.dataset.qtstlConfig);
        this.place = root.querySelector('[data-qtstl-place]');
        this.input = root.querySelector('[data-qtstl-answer]');
        this.answer = {plan: {measured: []}, ...this.config.answer};
        this.study = this.config.study;
        this.analysis = this.config.analysis;
        this.runsleft = this.config.runsleft;
        this.studies = this.config.studies;
        this.adjust = this.answer.analysis?.adjust ?? [];
        this.kind = this.answer.analysis?.kind;
        // This stays in the page when a step is drawn again; otherwise screen readers would miss what it says.
        this.live = el('div', {'class': 'qtstl-live', 'aria-live': 'polite'});
        root.append(this.live);
        this.outdated = el('div', {'class': 'qtstl-outdated', role: 'alert'});
        this.place.before(this.outdated);
        // While the student was away, a study may have been run in another tab, or in a window beside this one that stays visible.
        const away = () => {
            this.checked = false;
        };
        away();
        document.addEventListener('visibilitychange', away);
        window.addEventListener('focus', away);
        this.part = 0;
        this.step = 'question';
        if (this.study) {
            // Without a result there is nothing to conclude from: the student was about to choose another comparison.
            this.step = this.analysis && this.answer.reading ? 'conclude' : 'look';
        } else if (this.answer.plan.structure && this.answer.plan.participants) {
            this.step = 'plan';
            this.part = Math.max(0, this.parts().findIndex((part) => !this.isDone(part)));
        }
        this.show(false);
    }

    /**
     * A text of the interface.
     *
     * @param {String} name Name.
     * @param {Object} values Values to fill in.
     * @return {String}
     */
    say(name, values = {}) {
        return this.config.ui[name].replace(/\{(\w+)\}/g, (all, key) => values[key] ?? all);
    }

    /**
     * Write the answer into the form, where the activity saves it.
     */
    save() {
        this.input.value = JSON.stringify({...this.answer, study: this.studies});
        this.input.dispatchEvent(new Event('change', {bubbles: true}));
    }

    /**
     * Options of a choice of the plan, if it applies.
     *
     * @param {Object} choice Choice.
     * @return {Array}
     */
    options(choice) {
        const plan = this.answer.plan;
        const applies = {
            comparison: plan.structure === 'random',
            blinding: plan.structure === 'random' && plan.comparison === 'placebo',
        }[choice.name] ?? true;
        return applies ? choice.options : [];
    }

    /**
     * Decisions of the plan that have to be made.
     *
     * @return {Array}
     */
    parts() {
        const plan = this.answer.plan;
        const parts = this.config.choices.filter((choice) => this.options(choice).length > 1).map((choice) => choice.name);
        if (plan.structure !== 'beforeafter' && this.config.measurable.length) {
            parts.push('measured');
        }
        parts.push('participants');
        return this.config.planfirst ? [...parts, 'announced'] : parts;
    }

    /**
     * Whether a decision was made.
     *
     * @param {String} part Name.
     * @return {Boolean}
     */
    isDone(part) {
        if (part === 'measured') {
            return true;
        }
        if (part === 'announced') {
            const {kind, adjust} = this.answer.announced ?? {};
            return Boolean(kind) && (kind !== 'adjusted' || adjust.length > 0);
        }
        return Boolean(this.answer.plan[part]);
    }

    /**
     * Make choices with a single option and drop those that no longer apply.
     */
    tidy() {
        const plan = this.answer.plan;
        this.config.choices.forEach((choice) => {
            const values = this.options(choice).filter((option) => !option.impossible).map((option) => option.value);
            if (!values.includes(plan[choice.name])) {
                delete plan[choice.name];
            }
            if (values.length === 1) {
                plan[choice.name] = values[0];
            }
        });
        if (plan.structure === 'beforeafter') {
            plan.measured = [];
        }
    }

    /**
     * Number of groups of a plan.
     *
     * @param {Object} plan Plan.
     * @return {Number}
     */
    groups(plan) {
        return plan.structure === 'beforeafter' ? 1 : 2;
    }

    /**
     * Price of the plan.
     *
     * @return {Number}
     */
    cost() {
        const plan = this.answer.plan;
        const options = this.config.choices.flatMap((choice) => choice.options
            .filter((option) => option.value === plan[choice.name]));
        const measured = this.config.measurable.filter((variable) => plan.measured.includes(variable.value));
        return [...options, ...measured].reduce((sum, item) => sum + item.price, 0)
            + (plan.participants ?? 0) * this.groups(plan) * this.config.participants.price;
    }

    /**
     * Show a step.
     *
     * @param {Boolean} focus Whether to move the focus to its heading.
     */
    show(focus = true) {
        const content = {
            question: () => this.showQuestion(),
            plan: () => this.showPlan(),
            run: () => this.showRun(),
            look: () => this.showLook(),
            conclude: () => this.showConclude(),
        }[this.step]();
        this.message = el('p', {'class': 'qtstl-message', role: 'status'});
        this.summary = el('div');
        this.place.replaceChildren(this.progress(), el('div', {'class': 'qtstl-box'}, content, this.message), this.summary,
            el('p', {'class': 'qtstl-foot'}, this.say('saved'), ' ', this.say('invented')));
        this.showSummary();
        if (focus) {
            this.place.querySelector('[data-qtstl-heading]').focus();
        }
    }

    /**
     * Show the step again after a choice and keep the focus on it.
     *
     * @param {String} key Key of the chosen element.
     */
    refresh(key) {
        this.show(false);
        this.place.querySelector(`[data-qtstl-key="${key}"]`)?.focus();
    }

    /**
     * Go to a step.
     *
     * @param {String} step Step.
     * @param {Number} part Part of the step.
     */
    go(step, part = 0) {
        this.step = step;
        this.part = part;
        this.show();
    }

    /**
     * Steps at the top.
     *
     * @return {Element}
     */
    progress() {
        const now = STEPS.indexOf(this.step);
        return el('ol', {'class': 'qtstl-steps', 'aria-label': this.say('steps')}, STEPS.map((step, i) => el('li', {
            'class': i <= now ? 'qtstl-reached' : null,
            'aria-current': i === now ? 'step' : null,
        }, this.say(`step:${step}`))));
    }

    /**
     * Heading of a screen.
     *
     * @param {String} text Text.
     * @param {String} above Small text above.
     * @return {Element[]}
     */
    heading(text, above = '') {
        return [
            above ? el('p', {'class': 'qtstl-small'}, above) : null,
            el('h4', {'class': 'qtstl-heading', tabindex: '-1', 'data-qtstl-heading': true}, text),
        ];
    }

    /**
     * Technical term and explanation of a decision.
     *
     * @param {Object} texts Object with term and help.
     * @return {Element}
     */
    help(texts) {
        return el('details', {'class': 'qtstl-help'}, el('summary', {}, this.say('whatmeans')),
            el('p', {}, texts.help, ` (${this.say('technicalterm')}: ${texts.term})`));
    }

    /**
     * Buttons at the bottom.
     *
     * @param {Function|null} back What the back button does.
     * @param {String} text Text of the main button.
     * @param {Function} next What the main button does.
     * @return {Element}
     */
    buttons(back, text, next) {
        return el('div', {'class': 'qtstl-nav'},
            back ? el('button', {type: 'button', 'class': 'btn btn-link', click: back}, this.say('back')) : null,
            el('button', {type: 'button', 'class': 'btn btn-primary qtstl-main', 'data-qtstl-main': true, click: next}, text));
    }

    /**
     * A large button with one option.
     *
     * @param {Object} option Object with value, title, text, price, impossible and off.
     * @param {Boolean} pressed Whether it is chosen.
     * @param {Function} choose What a click does.
     * @return {Element}
     */
    card(option, pressed, choose) {
        const why = option.impossible ? this.say('impossible', {reason: option.impossible}) : option.off;
        const icon = ICONS[option.value];
        let price = null;
        if (option.price !== undefined && !why) {
            price = option.price ? this.say('coins', {number: option.price}) : this.say('free');
        }
        return el('button', {
            type: 'button',
            'class': 'qtstl-card',
            'aria-pressed': pressed ? 'true' : 'false',
            'aria-disabled': why ? 'true' : null,
            'data-qtstl-key': option.value,
            click: () => (why ? this.tell(why) : choose(option.value)),
        },
        icon ? svg('svg', {viewBox: '0 0 40 40', 'aria-hidden': 'true', focusable: 'false'}, svg('path', {d: icon})) : null,
        el('span', {'class': 'qtstl-words'}, el('strong', {}, option.title), why || option.text
            ? el('span', {}, why || option.text) : null),
        price ? el('span', {'class': 'qtstl-price'}, price) : null);
    }

    /**
     * Say something below the buttons.
     *
     * @param {String} text Text.
     */
    tell(text) {
        this.message.textContent = text;
    }

    /**
     * The plan in words, and the budget as long as it matters.
     */
    showSummary() {
        const plan = this.answer.plan;
        const before = !this.study;
        if (before && !plan.structure) {
            this.summary.replaceChildren();
            return;
        }
        const says = this.study && ['look', 'conclude'].includes(this.step) ? this.study.sentence
            : this.config.choices.flatMap((choice) => choice.options.filter((option) => option.value === plan[choice.name])
                .map((option) => option.says)).join(' ');
        const children = [el('strong', {}, this.say('yourstudy')), el('p', {}, says)];
        if (['plan', 'run'].includes(this.step)) {
            const total = this.config.budget;
            const left = total - this.cost();
            children.push(
                el('p', {'class': 'qtstl-small', 'data-qtstl-budget': true}, left >= 0
                    ? this.say('coinsleft', {number: left, total}) : this.say('coinsmissing', {number: -left})),
                el('div', {'class': 'qtstl-budget', 'aria-hidden': 'true'},
                    el('span', {style: `width: ${Math.min(100, 100 * this.cost() / total)}%`}))
            );
        }
        this.summary.replaceChildren(el('div', {'class': 'qtstl-note'}, children));
    }

    /**
     * First step: what this is about.
     *
     * @return {Array}
     */
    showQuestion() {
        return [
            this.heading(this.config.question),
            this.config.background ? el('p', {}, this.config.background) : null,
            el('p', {}, this.say('startintro')),
            el('p', {'class': 'qtstl-small'}, this.config.relevant),
            this.buttons(null, this.say('start'), () => {
                this.tidy();
                this.go('plan');
            }),
        ];
    }

    /**
     * Second step: one decision of the plan.
     *
     * @return {Array}
     */
    showPlan() {
        const parts = this.parts();
        const part = parts[Math.min(this.part, parts.length - 1)];
        const above = this.say('choicenumber', {number: parts.indexOf(part) + 1, total: parts.length});
        const back = () => (this.part ? this.go('plan', this.part - 1) : this.go('question'));
        const next = () => {
            if (!this.isDone(part)) {
                this.tell(this.say('chooseone'));
            } else if (part === 'participants' && this.cost() > this.config.budget) {
                this.tell(this.say('coinsmissing', {number: this.cost() - this.config.budget}));
            } else if (this.part + 1 < this.parts().length) {
                this.go('plan', this.part + 1);
            } else {
                this.go('run');
            }
        };
        const last = this.part + 1 >= parts.length;
        const buttons = this.buttons(back, this.say(last ? 'planready' : 'next'), next);
        if (part === 'participants') {
            return this.showParticipants(above, buttons);
        }
        if (part === 'measured') {
            return this.showMeasured(above, buttons);
        }
        if (part === 'announced') {
            return this.showAnnounced(above, buttons);
        }
        const choice = this.config.choices.find((item) => item.name === part);
        return [
            this.heading(choice.title, above),
            this.help(choice),
            this.options(choice).map((option) => this.card(option, this.answer.plan[part] === option.value, (value) => {
                this.answer.plan[part] = value;
                delete this.answer.announced;
                this.tidy();
                this.save();
                this.refresh(value);
            })),
            buttons,
        ];
    }

    /**
     * Decision: what else to record.
     *
     * @param {String} above Text above the heading.
     * @param {Element} buttons Buttons.
     * @return {Array}
     */
    showMeasured(above, buttons) {
        const texts = this.config.texts.measured;
        const plan = this.answer.plan;
        return [
            this.heading(texts.title, above),
            this.help(texts),
            el('p', {'class': 'qtstl-small'}, this.say('severalpossible'), ' ', this.say('variablesnone')),
            this.config.measurable.map((variable) => this.card(variable, plan.measured.includes(variable.value), (value) => {
                plan.measured = this.toggle(plan.measured, value);
                delete this.answer.announced;
                this.save();
                this.refresh(value);
            })),
            buttons,
        ];
    }

    /**
     * Decision: how many take part.
     *
     * @param {String} above Text above the heading.
     * @param {Element} buttons Buttons.
     * @return {Array}
     */
    showParticipants(above, buttons) {
        const texts = this.config.texts.participants;
        const limits = this.config.participants;
        const plan = this.answer.plan;
        if (!plan.participants) {
            plan.participants = limits.start;
            this.save();
        }
        const number = el('output', {'class': 'qtstl-number'}, String(plan.participants));
        const field = el('input', {
            type: 'range', min: limits.min, max: limits.max, step: 5, 'aria-label': texts.title, 'class': 'qtstl-slider',
            input: () => {
                plan.participants = Number(field.value);
                number.textContent = field.value;
                this.tell('');
                this.showSummary();
            },
            change: () => this.save(),
        });
        field.value = plan.participants;
        return [
            this.heading(texts.title, above),
            this.help(texts),
            el('p', {}, number, ' ', this.groups(plan) === 1 ? limits.one : limits.two),
            field,
            buttons,
        ];
    }

    /**
     * Decision: how to compare later.
     *
     * @param {String} above Text above the heading.
     * @param {Element} buttons Buttons.
     * @return {Array}
     */
    showAnnounced(above, buttons) {
        const announced = this.answer.announced ?? {kind: null, adjust: []};
        const choose = (kind, adjust, key) => {
            this.answer.announced = {kind, adjust};
            this.save();
            this.refresh(key);
        };
        return [
            this.heading(this.say('announce'), above),
            el('p', {'class': 'qtstl-small'}, this.say('announcehelp')),
            this.kinds(this.answer.plan, announced.kind, (kind) => choose(kind, [], kind)),
            announced.kind === 'adjusted' ? this.equals(this.answer.plan, announced.adjust,
                (id) => choose('adjusted', this.toggle(announced.adjust, id), id)) : null,
            buttons,
        ];
    }

    /**
     * Add something to a list or take it out.
     *
     * @param {Array} list List.
     * @param {String} value Value.
     * @return {Array} New list.
     */
    toggle(list, value) {
        return list.includes(value) ? list.filter((item) => item !== value) : [...list, value];
    }

    /**
     * Ways of comparing.
     *
     * @param {Object} plan Plan.
     * @param {String} chosen Chosen kind.
     * @param {Function} choose Gets the kind.
     * @return {Element[]}
     */
    kinds(plan, chosen, choose) {
        return this.config.kinds[this.groups(plan)].map((kind) => this.card({
            ...kind,
            off: kind.value === 'adjusted' && !plan.measured.length ? this.say('nothingrecorded') : '',
        }, chosen === kind.value, choose));
    }

    /**
     * What to keep equal in a comparison.
     *
     * @param {Object} plan Plan.
     * @param {Array} chosen Chosen variables.
     * @param {Function} choose Gets the id.
     * @return {Element}
     */
    equals(plan, chosen, choose) {
        const variables = this.config.measurable.filter((variable) => plan.measured.includes(variable.value));
        return el('fieldset', {'class': 'qtstl-equals'}, el('legend', {}, this.say('keepequal')),
            variables.map((variable) => this.card({value: variable.value, title: variable.title}, chosen.includes(variable.value),
                choose)));
    }

    /**
     * Third step: run the study.
     *
     * @return {Array}
     */
    showRun() {
        return [
            this.heading(this.say('runtitle')),
            el('p', {}, this.say('runintro')),
            this.buttons(() => this.go('plan', this.parts().length - 1), this.say('runbutton'), () => this.run()),
        ];
    }

    /**
     * Ask the server.
     *
     * @param {String} method Name of the web service without the plugin.
     * @param {Object} args Arguments.
     * @param {Function} use Gets the result.
     * @return {Promise}
     */
    async ask(method, args, use) {
        if (this.busy) {
            return;
        }
        this.busy = true;
        const pending = new Pending(`qtype_studylab/${method}`);
        this.tell(this.say('busy'));
        this.place.setAttribute('aria-busy', 'true');
        try {
            const {usageid, slot} = this.config;
            const result = JSON.parse((await request(`qtype_studylab_${method}`, {usageid, slot, ...args})).view);
            this.busy = false;
            use(result);
        } catch (error) {
            this.busy = false;
            const reason = cause(error);
            if (this.warn(error)) {
                this.tell('');
            } else {
                this.tell(reason ? this.say(`error${reason}`) : this.say('failed', {reason: error.message}));
            }
        }
        this.place.removeAttribute('aria-busy');
        pending.resolve();
    }

    /**
     * Tell the student that this page shows an earlier study than the one that counts.
     *
     * @param {Object} error What the server said.
     * @return {Boolean} Whether that is the case.
     */
    warn(error) {
        const outdated = error.errorcode === 'error:outdated';
        if (outdated) {
            this.outdated.textContent = error.message;
        }
        return outdated;
    }

    /**
     * Find out whether the conclusion is about the latest study: once, and again when the student comes back to the page.
     *
     * @return {Promise}
     */
    async check() {
        if (this.checked) {
            return;
        }
        this.checked = true;
        const pending = new Pending('qtype_studylab/check');
        const {usageid, slot} = this.config;
        const {kind, adjust} = this.answer.analysis;
        try {
            await request('qtype_studylab_analyse', {usageid, slot, analysis: JSON.stringify({kind, adjust}), known: this.studies});
        } catch (error) {
            // Other faults do no harm here, the activity saves the conclusion. The next choice asks again.
            this.checked = false;
            this.warn(error);
        }
        pending.resolve();
    }

    /**
     * Run the study.
     *
     * @return {Promise}
     */
    run() {
        this.tidy();
        return this.ask('run_study', {answer: JSON.stringify(this.answer), known: this.studies}, (study) => {
            this.study = study;
            // The server counts: a study whose answer got lost, or one of another tab, is missing here.
            this.studies = study.number;
            this.outdated.textContent = '';
            this.runsleft = study.runsleft;
            this.analysis = null;
            this.kind = null;
            this.adjust = [];
            this.answer = {plan: {...study.plan}, announced: this.answer.announced};
            this.save();
            this.go('look');
        });
    }

    /**
     * Fourth step: data and comparison.
     *
     * @return {Array}
     */
    showLook() {
        const plan = this.study.plan;
        return [
            this.heading(this.say('looktitle')),
            el('p', {}, this.say(this.study.binary ? 'lookintrobinary' : 'lookintro')),
            plot.data(this.study),
            this.table(),
            this.study.download ? el('p', {}, el('button', {type: 'button', 'class': 'btn btn-secondary',
                click: () => this.download()}, this.say('download'))) : null,
            el('h5', {'class': 'qtstl-subheading'}, this.say('compare')),
            this.kinds(plan, this.kind, (kind) => this.compare(kind, kind === 'adjusted' ? this.adjust : [], kind)),
            this.kind === 'adjusted' ? this.equals(plan, this.adjust,
                (id) => this.compare('adjusted', this.toggle(this.adjust, id), id)) : null,
            this.result(),
            this.runsleft > 0 ? el('p', {}, el('button', {type: 'button', 'class': 'btn btn-secondary',
                click: () => this.go('plan')}, this.say('newstudy'))) : null,
            this.buttons(null, this.say('conclude'), () => (this.analysis?.reading.length
                ? this.go('conclude') : this.tell(this.say(this.kind === 'adjusted' ? 'pickvariable' : 'chooseone')))),
        ];
    }

    /**
     * Averages of what was recorded.
     *
     * @return {Element|null}
     */
    table() {
        const table = this.study.table;
        return table ? el('div', {'class': 'table-responsive'}, el('table', {'class': 'table table-sm'},
            el('caption', {}, this.say('grouptable')),
            el('thead', {}, el('tr', {}, el('td'), table.headers.map((text) => el('th', {scope: 'col'}, text)))),
            el('tbody', {}, table.rows.map((row) => el('tr', {}, el('th', {scope: 'row'}, row.name),
                row.cells.map((text) => el('td', {}, text)))))
        )) : null;
    }

    /**
     * Compare in a certain way.
     *
     * @param {String} kind Kind.
     * @param {Array} adjust Variables to keep equal.
     * @param {String} key Key of the element that was clicked.
     */
    compare(kind, adjust, key) {
        if (this.busy) {
            return;
        }
        if (kind === 'adjusted' && !adjust.length) {
            this.kind = kind;
            this.adjust = adjust;
            this.analysis = null;
            // Stored as it is, so that the choice and the conclusion so far are still there on the next page.
            this.answer.analysis = {kind, adjust};
            this.save();
            this.refresh(key);
            return;
        }
        this.ask('analyse', {analysis: JSON.stringify({kind, adjust}), known: this.studies}, (analysis) => {
            this.kind = kind;
            this.adjust = adjust;
            this.analysis = analysis;
            this.answer.analysis = {kind: analysis.kind, adjust: analysis.adjust};
            this.save();
            this.refresh(key);
            this.live.textContent = analysis.message || `${analysis.difference}. ${analysis.interval}`;
        });
    }

    /**
     * Result of the comparison.
     *
     * @return {Element|null}
     */
    result() {
        const analysis = this.analysis;
        if (!analysis) {
            return null;
        }
        if (analysis.message) {
            return el('div', {'class': 'qtstl-note'}, analysis.message);
        }
        return el('div', {'class': 'qtstl-note'},
            el('p', {}, el('strong', {}, analysis.difference)),
            el('p', {}, analysis.interval),
            el('details', {}, el('summary', {}, this.say('terms')), el('p', {}, analysis.terms), el('p', {}, analysis.looks)));
    }

    /**
     * Save the data as a file.
     */
    download() {
        const {headers, columns} = this.study.download;
        // Spreadsheets take texts that start with these signs for formulas.
        const quote = (text) => `"${String(text).replace(/^[=+\-@]/, "'$&").replace(/"/g, '""')}"`;
        const lines = columns[0].map((unused, i) => columns.map((column) => column[i]).join(','));
        const blob = new Blob([[headers.map(quote).join(','), ...lines].join('\r\n')], {type: 'text/csv'});
        const link = el('a', {href: URL.createObjectURL(blob), download: 'study.csv'});
        document.body.append(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(link.href);
    }

    /**
     * Fifth step: one question of the conclusion.
     *
     * @return {Array}
     */
    showConclude() {
        const reading = {name: 'reading', title: this.say('yourresult'), options: this.analysis.reading};
        const questions = [reading, ...this.config.statements];
        if (this.part >= questions.length) {
            return [this.heading(this.say('done')), el('p', {}, this.say('donetext')),
                this.buttons(null, this.say('back'), () => this.go('conclude', questions.length - 1))];
        }
        const question = questions[this.part];
        const several = question.name === 'weak';
        const chosen = [this.answer[question.name] ?? []].flat();
        const back = () => (this.part ? this.go('conclude', this.part - 1) : this.go('look'));
        return [
            this.heading(question.title, this.say('questionnumber', {number: this.part + 1, total: questions.length})),
            several ? el('p', {'class': 'qtstl-small'}, this.say('severalpossible')) : null,
            question.name === 'evidence' ? this.evidence() : null,
            question.options.map((option) => this.card({value: option.value, title: option.title},
                chosen.includes(option.value), (value) => {
                    this.answer[question.name] = several ? this.weaknesses(chosen, value) : value;
                    this.save();
                    this.refresh(value);
                    this.check();
                })),
            this.buttons(back, this.say('next'), () => (chosen.length
                ? this.go('conclude', this.part + 1) : this.tell(this.say('chooseone')))),
        ];
    }

    /**
     * The result again, for the question about the evidence.
     *
     * @return {Element}
     */
    evidence() {
        return el('div', {'class': 'qtstl-note'}, el('p', {}, this.analysis.difference, '. ', this.analysis.interval),
            plot.interval(this.analysis, this.config.relevantvalue, this.say('mattersaxis')),
            // Small screens have no room for this label inside of the drawing.
            el('p', {'class': 'qtstl-key', 'aria-hidden': 'true'}, this.say('mattersaxis')),
            el('p', {'class': 'qtstl-small'}, this.config.relevant));
    }

    /**
     * Choose a weakness. "None" excludes the others.
     *
     * @param {Array} chosen Chosen so far.
     * @param {String} value Clicked value.
     * @return {Array}
     */
    weaknesses(chosen, value) {
        return value === 'none' ? this.toggle(chosen, value).filter((item) => item === 'none')
            : this.toggle(chosen.filter((item) => item !== 'none'), value);
    }
}

/**
 * Start a question.
 *
 * @param {String} id Id of its element.
 */
export const init = (id) => {
    const root = document.getElementById(id);
    if (root) {
        new Workspace(root);
    }
};
