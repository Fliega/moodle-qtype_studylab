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
 * Requests of the question and of the editing form.
 *
 * The module core/ajax leads to the login page when the session has ended, and everything typed since the
 * last save is lost. It also waits without limit. Here the request fails with a message, and the page stays open.
 * After a new login in another tab the page goes on with the key of the new session.
 *
 * @module     qtype_studylab/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/** Longest wait for a reply, in milliseconds. */
const TIMEOUT = 30000;

/** Error codes of an ended session. */
const SESSION = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/**
 * Fetches an address, but not for ever.
 *
 * @param {String} url Address.
 * @param {Object} options Options of fetch.
 * @param {Function} read Reads the body. It counts towards the limit too.
 * @returns {Promise<*>} What read returns.
 */
const load = async(url, options, read) => {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), TIMEOUT);
    try {
        const response = await fetch(url, {...options, signal: abort.signal});
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        return await read(response);
    } finally {
        clearTimeout(timer);
    }
};

/**
 * Takes over the key of a new session after a login in another tab.
 *
 * The key counts only if the same person has logged in: at a shared computer nothing may be sent in the name of the next one.
 * Loading the page also opens the question in the new session, without which the server refuses to run a study.
 *
 * @param {String} used Key of the request that has failed.
 * @returns {Promise<Boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request has failed at the same moment and was quicker.
        return true;
    }
    try {
        const page = await load(window.location.href, {}, (response) => response.text());
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        // The form around the question carries the key as well. With the old one, it could not be sent any more.
        document.querySelectorAll('input[name="sesskey"]').forEach((field) => {
            field.value = key;
        });
        return true;
    } catch (error) {
        return false;
    }
};

/**
 * Sends one request.
 *
 * @param {String} methodname Name of the function.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>} Result.
 */
const send = async(methodname, args) => {
    const reply = await load(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, (response) => response.json());
    const result = Array.isArray(reply) ? reply[0] : reply;
    if (result.error) {
        throw result.exception ?? result;
    }
    return result.data;
};

/**
 * Calls a web service. If the session has been replaced by a new login of the same person, the request is sent once more.
 *
 * @param {String} methodname Name of the function.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>} Result.
 */
export const request = async(methodname, args) => {
    const used = Config.sesskey;
    try {
        return await send(methodname, args);
    } catch (error) {
        if (cause(error) === 'session' && await renewKey(used)) {
            return send(methodname, args);
        }
        throw error;
    }
};

/**
 * Why a request failed.
 *
 * @param {Error|Object} error What was thrown.
 * @returns {String} session, server or, for a message of the server, an empty text.
 */
export const cause = (error) => {
    if (SESSION.includes(error.errorcode)) {
        return 'session';
    }
    return error.errorcode ? '' : 'server';
};
