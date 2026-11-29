'use strict';

const assert = require('node:assert/strict');
const {dashboardURL, start} = require('../OpenHomeAlarm/visualization/ipsview-loader.js');

const configuration = {
    path: '/hook/openhomealarm/12345',
    token: 'a'.repeat(32)
};
const opaqueIPSViewDocument = {
    location: {origin: 'null', href: 'data:text/html,OpenHomeAlarm'},
    document: {baseURI: 'http://symcon.example.invalid:3777/console/'},
    parent: null
};

assert.equal(
    dashboardURL(configuration, opaqueIPSViewDocument),
    'http://symcon.example.invalid:3777/hook/openhomealarm/12345?view=dashboard&token=' + 'a'.repeat(32),
    'An opaque IPSView WebContent document must resolve the dashboard against its Symcon HTTP base.'
);
assert.equal(
    dashboardURL(configuration, {location: {origin: 'https://symcon.example.invalid'}, document: {}}),
    'https://symcon.example.invalid/hook/openhomealarm/12345?view=dashboard&token=' + 'a'.repeat(32),
    'A normal HTTP document must preserve its Symcon origin.'
);
assert.equal(
    dashboardURL({...configuration, path: '//foreign.example.invalid/hook'}, opaqueIPSViewDocument),
    null,
    'A protocol-relative or foreign endpoint must be rejected.'
);
assert.equal(
    dashboardURL({...configuration, token: 'invalid'}, opaqueIPSViewDocument),
    null,
    'An invalid dashboard token must be rejected before navigation.'
);
assert.equal(
    dashboardURL(configuration, {location: {origin: 'null', href: 'data:text/html,test'}, document: {baseURI: 'data:text/html,test'}}),
    null,
    'A missing Symcon HTTP origin must remain a visible loader error path.'
);

function loaderContext(href, standalone = true, config = configuration) {
    const message = {hidden: true, textContent: ''};
    const frame = {hidden: true, src: ''};
    const configElement = {textContent: JSON.stringify(config)};
    const navigations = [];
    const body = {childElementCount: standalone ? 1 : 3};
    const root = {
        dataset: {},
        parentElement: standalone ? body : {},
        querySelector(selector) {
            return {
                '[data-oha-ipsview-config]': configElement,
                '[data-oha-ipsview-error]': message,
                '[data-oha-ipsview-frame]': frame
            }[selector] ?? null;
        }
    };
    const location = new URL(href);
    const environment = {
        location: {
            protocol: location.protocol,
            origin: location.origin,
            href,
            replace(url) {
                navigations.push(url);
            }
        },
        document: {
            body,
            baseURI: 'http://symcon.example.invalid:3777/console/',
            getElementById(id) {
                return {'oha-ipsview-config': configElement, 'oha-ipsview-error': message}[id] ?? null;
            }
        }
    };
    return {environment, root, message, frame, navigations};
}

const native = loaderContext('data:text/html,OpenHomeAlarm');
start(native.environment, native.root);
assert.equal(
    native.navigations[0],
    dashboardURL(configuration, native.environment),
    'An isolated native WebContent document must navigate to the stable dashboard origin.'
);
assert.equal(native.message.hidden, true);
assert.equal(native.frame.hidden, true);
assert.equal(native.root.dataset.ohaIpsviewLayout, undefined);

const webFront = loaderContext('https://symcon.example.invalid/webfront/', false);
const second = {...configuration, path: '/hook/openhomealarm/23456', token: 'b'.repeat(32)};
const secondOutput = loaderContext(webFront.environment.location.href, false, second);
start(webFront.environment, webFront.root);
start(webFront.environment, secondOutput.root);
assert.deepEqual(webFront.navigations, [], 'Inline WebContent must not navigate the WebFront host.');
assert.equal(webFront.frame.src, dashboardURL(configuration, webFront.environment));
assert.equal(secondOutput.frame.src, dashboardURL(second, webFront.environment));
assert.equal(webFront.frame.hidden, false);
assert.equal(secondOutput.frame.hidden, false);
assert.equal(webFront.root.dataset.ohaIpsviewLayout, 'container');
assert.equal(secondOutput.root.dataset.ohaIpsviewLayout, 'container');

for (const [href, standalone, layout] of [
    ['https://symcon.example.invalid/view/', true, 'viewport'],
    ['about:srcdoc', false, 'container']
]) {
    const embedded = loaderContext(href, standalone);
    start(embedded.environment, embedded.root);
    assert.deepEqual(embedded.navigations, [], 'Only dedicated non-HTTP loader documents may be replaced.');
    assert.equal(embedded.frame.src, dashboardURL(configuration, embedded.environment));
    assert.equal(embedded.root.dataset.ohaIpsviewLayout, layout);
}

const invalid = loaderContext('https://symcon.example.invalid/webfront/', false, {...configuration, token: 'invalid'});
start(invalid.environment, invalid.root);
assert.deepEqual(invalid.navigations, []);
assert.equal(invalid.frame.src, '');
assert.equal(invalid.message.hidden, false, 'Invalid dashboard configuration must only show a local error.');
assert.equal(invalid.root.dataset.ohaIpsviewLayout, undefined);

const detached = loaderContext('https://symcon.example.invalid/webfront/', false);
start(detached.environment, null);
assert.deepEqual(detached.navigations, [], 'A script with no loader element must never navigate the host.');

console.log('IPSView loader tests passed.');
