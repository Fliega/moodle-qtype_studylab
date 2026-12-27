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
 * Drawings of data and results. Each one has a text next to it that says the same.
 *
 * @module     qtype_studylab/plot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {el, svg} from 'qtype_studylab/dom';

const WIDTH = 600;
const EDGE = 16;
const HEIGHT = 74;
const COLUMNS = 48;

/**
 * Dots of all groups on one axis.
 *
 * @param {Object} study Study from the server.
 * @return {Element[]}
 */
const dots = (study) => {
    const all = study.groups.flatMap((group) => group.values);
    const low = Math.min(...all);
    const step = (Math.max(...all) - low) / COLUMNS || 1;
    const x = (value) => EDGE + (value - low) / (step * COLUMNS) * (WIDTH - 2 * EDGE);
    const stacks = study.groups.map((group) => {
        const counts = new Map();
        group.values.forEach((value) => {
            const column = Math.round((value - low) / step);
            counts.set(column, (counts.get(column) || 0) + 1);
        });
        return counts;
    });
    const highest = Math.max(...stacks.flatMap((counts) => [...counts.values()]));
    const rise = Math.min(8, HEIGHT / highest);
    const drawings = study.groups.map((group, index) => {
        const circles = [...stacks[index]].flatMap(([column, count]) => Array.from({length: count}, (unused, i) =>
            svg('circle', {cx: x(low + column * step).toFixed(1), cy: (HEIGHT + 4 - (i + 0.5) * rise).toFixed(1), r: 3.4})));
        const mean = x(group.mean).toFixed(1);
        return el('div', {'class': `qtstl-group qtstl-group${index}`},
            el('p', {}, el('strong', {}, group.label), `: ${group.text}`),
            svg('svg', {viewBox: `0 0 ${WIDTH} ${HEIGHT + 10}`, 'aria-hidden': 'true', focusable: 'false'},
                svg('g', {'class': 'qtstl-dots'}, circles),
                svg('path', {d: `M0 ${HEIGHT + 6}H${WIDTH}`, 'class': 'qtstl-axis'}),
                svg('path', {d: `M${mean} 0V${HEIGHT + 10}`, 'class': 'qtstl-mean'})));
    });
    const ends = [low, low + step * COLUMNS].map((value) => String(Math.round(value * 10) / 10));
    return [...drawings, el('p', {'class': 'qtstl-ends', dir: 'ltr'}, el('span', {}, ends[0]),
        el('span', {dir: 'auto'}, study.axis), el('span', {}, ends[1]))];
};

/**
 * Bars with percentages.
 *
 * @param {Object} study Study from the server.
 * @return {Element[]}
 */
const bars = (study) => study.groups.map((group, index) => el('div', {'class': `qtstl-group qtstl-group${index}`},
    el('p', {}, el('strong', {}, group.label), `: ${group.text}`),
    svg('svg', {viewBox: `0 0 ${WIDTH} 28`, 'aria-hidden': 'true', focusable: 'false', preserveAspectRatio: 'none'},
        svg('rect', {x: 1, y: 1, width: WIDTH - 2, height: 26, 'class': 'qtstl-empty'}),
        svg('rect', {x: 1, y: 1, width: ((WIDTH - 2) * group.mean / 100).toFixed(1), height: 26, 'class': 'qtstl-bar'}))));

/**
 * Data of a study.
 *
 * @param {Object} study Study from the server.
 * @return {Element}
 */
export const data = (study) => el('div', {'class': 'qtstl-plot'}, study.binary ? bars(study) : dots(study));

/**
 * An interval on an axis with 0 and the differences that matter.
 *
 * @param {Object} analysis Result from the server.
 * @param {Number} relevant Smallest difference that matters.
 * @param {String} label What the shaded areas mean.
 * @return {Element}
 */
export const interval = (analysis, relevant, label) => {
    const reach = 1.15 * Math.max(Math.abs(analysis.low), Math.abs(analysis.high), 1.6 * relevant);
    const x = (value) => (WIDTH / 2 + value / reach * (WIDTH / 2 - EDGE)).toFixed(1);
    const text = (value, words, y) => svg('text', {x: x(value), y, 'text-anchor': 'middle'}, words);
    const middle = (relevant + reach) / 2;
    return svg('svg', {viewBox: `0 0 ${WIDTH} 92`, 'class': 'qtstl-interval', 'aria-hidden': 'true', focusable: 'false'},
        svg('rect', {x: x(-reach), y: 20, width: x(-relevant) - x(-reach), height: 46, 'class': 'qtstl-matters'}),
        svg('rect', {x: x(relevant), y: 20, width: x(reach) - x(relevant), height: 46, 'class': 'qtstl-matters'}),
        svg('g', {'class': 'qtstl-label-matters'}, text(-middle, label, 14), text(middle, label, 14)), text(0, '0', 86),
        svg('path', {d: `M${EDGE} 66H${WIDTH - EDGE}M${x(0)} 20V70`, 'class': 'qtstl-axis'}),
        svg('path', {d: `M${x(analysis.low)} 43H${x(analysis.high)}M${x(analysis.low)} 34V52M${x(analysis.high)} 34V52`,
            'class': 'qtstl-range'}),
        svg('circle', {cx: x(analysis.estimate), cy: 43, r: 7, 'class': 'qtstl-estimate'}));
};
