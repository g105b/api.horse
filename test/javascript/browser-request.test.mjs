import {test, afterEach} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {transformSync} from 'esbuild';

// Load the production ES6 module with a minimal document; networking uses the
// real Fetch/Headers/FormData/ReadableStream implementations provided by Node.
const listeners = new Map();
let handoffElement = null;
globalThis.document = {
    addEventListener(name, callback) { listeners.set(name, callback); },
    querySelector() { return handoffElement; },
};
const source = readFileSync(new URL('../../script/component/browser-request.es6', import.meta.url), 'utf8');
const {code} = transformSync(source, {format: 'esm'});
const {executeBrowserRequest} = await import(`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`);
const originalFetch = globalThis.fetch;
afterEach(() => { globalThis.fetch = originalFetch; });

function request(overrides = {}) {
    return {url: 'http://localhost:8000/api?query=yes', method: 'GET',
        headers: {}, body: null, parameters: null, maxBytes: 1000, ...overrides};
}

test('sends resolved method, headers and body directly; preserves HTTP errors and binary bytes', async () => {
    let calls = 0;
    globalThis.fetch = async (url, options) => {
        calls++;
        assert.equal(url, 'http://localhost:8000/api?query=yes');
        assert.equal(options.method, 'PATCH');
        assert.equal(options.headers.get('authorization'), 'Bearer test');
        assert.equal(options.body, '{"hello":"horse"}');
        assert.equal(options.credentials, 'omit');
        assert.equal(options.mode, 'cors');
        assert.equal(options.targetAddressSpace, 'loopback');
        return new Response(new Uint8Array([0, 137, 255]), {status: 404,
            headers: {'content-type': 'image/png'}});
    };
    const result = await executeBrowserRequest(request({method: 'PATCH',
        headers: {Authorization: 'Bearer test'}, body: '{"hello":"horse"}'}));
    assert.equal(calls, 1);
    assert.equal(result.status, 404);
    assert.deepEqual([...Buffer.from(result.body, 'base64')], [0, 137, 255]);
    assert.ok(result.millisecondsWaiting >= 0);
    assert.ok(result.millisecondsReceiving >= 0);
});

test('multipart preserves repeated fields and delegates boundary creation to browser', async () => {
    globalThis.fetch = async (_url, options) => {
        assert.ok(options.body instanceof FormData);
        assert.deepEqual(options.body.getAll('tag'), ['one', 'two']);
        return new Response('ok');
    };
    await executeBrowserRequest(request({method: 'POST', parameters: [['tag', 'one'], ['tag', 'two']]}));
});

test('network failure never falls back or retries', async () => {
    let calls = 0;
    globalThis.fetch = async () => { calls++; throw new TypeError('Failed to fetch'); };
    await assert.rejects(executeBrowserRequest(request()), /Failed to fetch/);
    assert.equal(calls, 1);
});

test('rejects browser-controlled headers and GET bodies before networking', async () => {
    globalThis.fetch = () => { assert.fail('Must not send an altered request'); };
    await assert.rejects(executeBrowserRequest(request({headers: {Cookie: 'session=test'}})), /browser controls/);
    await assert.rejects(executeBrowserRequest(request({body: 'get body'})), /GET or HEAD/);
});

test('bounds streamed response size', async () => {
    globalThis.fetch = async () => new Response('too large');
    await assert.rejects(executeBrowserRequest(request({maxBytes: 2})), /size limit/);
});

test('HEAD responses without a body can be stored', async () => {
    globalThis.fetch = async () => new Response(null, {status: 204});
    const result = await executeBrowserRequest(request({method: 'HEAD'}));
    assert.equal(result.status, 204);
    assert.equal(result.body, '');
});

test('Flux handoff runs once, retains CSRF token, saves response, and navigates with GET', async () => {
    const NativeFormData = globalThis.FormData;
    const previousLocation = globalThis.location;
    globalThis.FormData = class extends NativeFormData {
        constructor(form) {
            super();
            if(form) this.set('csrf-token', 'fresh-csrf-token');
        }
    };
    let navigation;
    globalThis.location = {replace(url) { navigation = url; }};
    const status = {};
    const button = {};
    const form = {action: 'https://api.horse/request/example',
        querySelector(selector) { return selector === '[data-browser-status]' ? status : button; }};
    handoffElement = {textContent: JSON.stringify(request({token: 'one-time-token'})),
        closest() { return form; }};
    let calls = 0;
    globalThis.fetch = async (url, options) => {
        calls++;
        if(calls === 1) return new Response('local response');
        assert.equal(url, form.action);
        assert.equal(options.body.get('csrf-token'), 'fresh-csrf-token');
        assert.equal(options.body.get('browser-token'), 'one-time-token');
        assert.equal(options.body.get('do'), 'store-browser-response');
        assert.equal(JSON.parse(options.body.get('browser-response')).body, btoa('local response'));
        return {ok: true, redirected: true, url: `${form.action}?browser-saved=1`};
    };
    try {
        const first = listeners.get('flux:after-render')();
        await listeners.get('flux:after-render')();
        await first;
        assert.equal(calls, 2);
        assert.equal(navigation, form.action);
        assert.equal(handoffElement.textContent, '');
        // A later update containing the same descriptor must not re-execute it.
        handoffElement.textContent = JSON.stringify(request({token: 'one-time-token'}));
        await listeners.get('flux:after-render')();
        assert.equal(calls, 2);
    } finally {
        handoffElement = null;
        globalThis.FormData = NativeFormData;
        globalThis.location = previousLocation;
    }
});
