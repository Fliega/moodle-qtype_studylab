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
 * Small helpers that build elements. Texts are always set as text, never as HTML.
 *
 * @module     qtype_studylab/dom
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SVG = 'http://www.w3.org/2000/svg';

/**
 * Fill an element.
 *
 * @param {Element} element Element.
 * @param {Object} attributes Attributes; functions become event listeners.
 * @param {Array} children Elements and texts; empty ones are left out.
 * @return {Element}
 */
const fill = (element, attributes, children) => {
    Object.entries(attributes).forEach(([name, value]) => {
        if (typeof value === 'function') {
            element.addEventListener(name, value);
        } else if (value !== null && value !== false) {
            element.setAttribute(name, value === true ? '' : value);
        }
    });
    element.append(...children.flat(Infinity).filter((child) => child !== null && child !== undefined && child !== ''));
    return element;
};

/**
 * Create an HTML element.
 *
 * @param {String} tag Name.
 * @param {Object} attributes Attributes.
 * @param {...*} children Content.
 * @return {HTMLElement}
 */
export const el = (tag, attributes = {}, ...children) => fill(document.createElement(tag), attributes, children);

/**
 * Create an SVG element.
 *
 * @param {String} tag Name.
 * @param {Object} attributes Attributes.
 * @param {...*} children Content.
 * @return {SVGElement}
 */
export const svg = (tag, attributes = {}, ...children) => fill(document.createElementNS(SVG, tag), attributes, children);
