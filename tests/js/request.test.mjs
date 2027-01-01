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
 * What happens to a request when the server is away, slow or broken, or when the session has ended.
 *
 * @module     qtype_studylab/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, page, refusal, seen, server, settle} from './kit/moodle.mjs';

const RUN = 'qtype_studylab_run_study';
const config = () => stubsOfMoodle('core/config');

/** A server that knows only the new key, after a login of this person in another tab. */
const newlogin = (user = 3) => server.answers({
    [RUN]: ({known}) => {
        if (config().sesskey !== 'fresh') {
            throw refusal('invalidsesskey');
        }
        return {view: known};
    },
    'page.php': `<script>M.cfg = {"sesskey":"fresh","userId":${user}}</script>`,
});

const start = () => {
    page('<form><input type="hidden" name="sesskey" value="key"></form>');
    return load('request');
};

afterEach(() => mock.timers.reset());

test('after a new login in another tab the request goes through, and the form can be sent', async() => {
    const {request} = await start();
    newlogin();
    assert.deepEqual(await request(RUN, {known: 1}), {view: 1});
    assert.equal(document.querySelector('input').value, 'fresh');
});

test('two requests that fail at the same moment after a new login both go through', async() => {
    const {request} = await start();
    newlogin();
    assert.deepEqual(await Promise.all([request(RUN, {known: 1}), request(RUN, {known: 2})]), [{view: 1}, {view: 2}]);
});

test('nothing is sent in the name of the next person at the same computer', async() => {
    const {request, cause} = await start();
    newlogin(44);
    await assert.rejects(request(RUN, {}), (error) => cause(error) === 'session');
    assert.deepEqual([server.named(RUN).length, config().sesskey, document.querySelector('input').value], [1, 'key', 'key']);
});

test('a refusal of the question is not repeated', async() => {
    const {request, cause} = await start();
    server.answers({[RUN]: refusal('error:norunsleft', 'You have run all your studies')});
    await assert.rejects(request(RUN, {}), (error) => cause(error) === '' && error.message === 'You have run all your studies');
    assert.equal(server.requests.length, 1);
});

for (const [state, reason] of [['refused', 'server'], ['down', 'server'], ['garbage', 'server'], ['loggedout', 'session']]) {
    test(`server ${state}: the request fails and the page stays`, async() => {
        const {request, cause} = await start();
        server.state = state;
        await assert.rejects(request(RUN, {}), (error) => cause(error) === reason);
        assert.deepEqual([seen.signin, seen.went], [[], []]);
    });
}

test('a server that never answers is given up after half a minute', async() => {
    const {request, cause} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    let failed = null;
    request(RUN, {}).catch((error) => {
        failed = cause(error);
    });
    await settle();
    mock.timers.tick(29000);
    await settle();
    assert.equal(failed, null);
    mock.timers.tick(1000);
    await settle();
    assert.equal(failed, 'server');
});
