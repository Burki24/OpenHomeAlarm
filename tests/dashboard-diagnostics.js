'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const assets = path.join(__dirname, '../OpenHomeAlarm/visualization');
const html = fs.readFileSync(path.join(assets, 'index.html'), 'utf8');
const app = fs.readFileSync(path.join(assets, 'app.js'), 'utf8');

function createElement() {
    return {
        children: [],
        dataset: {},
        addEventListener() {},
        setAttribute(name, value) { this[name] = value; },
        replaceChildren() { this.children = []; },
        append(...nodes) { this.children.push(...nodes); },
        appendChild(node) { this.children.push(node); }
    };
}

for (const mode of ['tile', 'ipsview']) {
    const elements = new Map(Array.from(html.matchAll(/\bid="([^"]+)"/g), (match) => [match[1], createElement()]));
    const context = vm.createContext({
        document: {getElementById: (id) => elements.get(id), createElement, addEventListener() {}},
        window: {
            SYMC_VISUALIZATION: {mode, runtime: {}},
            addEventListener() {},
            matchMedia: () => ({}),
            setTimeout: () => 1
        },
        state: {
            DefaultPartition: 'main',
            Partitions: {main: {ID: 'main', Name: 'Main'}, garage: {ID: 'garage', Name: 'Garage'}},
            RecentEventsSummary: [
                {Time: Date.UTC(2026, 11, 9, 13, 30, 42) / 1000, Event: 'armed', PartitionID: 'main'},
                {Time: Date.UTC(2026, 11, 9, 13, 30, 57) / 1000, Event: 'armed', PartitionID: 'main'}
            ],
            Diagnostics: {
                Items: [
                    {Kind: 'sensor', Status: 'triggered', PartitionID: 'main'},
                    {Kind: 'sensor', Status: 'disabled', PartitionID: 'main'},
                    {Kind: 'fault', Status: 'triggered', PartitionID: 'main'},
                    {Kind: 'fault', Status: 'disabled', PartitionID: 'main'},
                    {Kind: 'sensor', Status: 'ready', PartitionID: 'garage'}
                ]
            }
        }
    });
    vm.runInContext(app, context);
    vm.runInContext('ohaRenderDiagnostics(ohaSelectedState(state)); ohaRenderEventHistory(ohaSelectedState(state));', context);

    assert.equal(elements.get('diagnosticsCount').textContent, '1 problem', mode);
    assert.equal(elements.get('diagnosticsTriggeredCount').textContent, '1', mode);
    assert.equal(elements.get('diagnosticsDisabledCount').textContent, '1', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge')['aria-label'], 'Triggered sensors: 1', mode);
    assert.equal(elements.get('diagnosticsDisabledBadge')['aria-label'], 'Disabled sensors: 1', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge').dataset.active, 'true', mode);
    const details = elements.get('eventHistoryList').children.map((row) => row.children[1].children[1].textContent);
    assert.match(details[0], /:42\b/, mode);
    assert.match(details[1], /:57\b/, mode);

    vm.runInContext('ohaSelectedPartitionID = "garage"; ohaRenderDiagnostics(ohaSelectedState(state));', context);
    assert.equal(elements.get('diagnosticsCount').textContent, 'No problems', mode);
    assert.equal(elements.get('diagnosticsTriggeredCount').textContent, '0', mode);
    assert.equal(elements.get('diagnosticsDisabledCount').textContent, '0', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge').title, 'Triggered sensors: 0', mode);
    assert.equal(elements.get('diagnosticsDisabledBadge').title, 'Disabled sensors: 0', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge').dataset.active, 'false', mode);
}

console.log('OpenHomeAlarm dashboard diagnostics and event time checks passed.');
