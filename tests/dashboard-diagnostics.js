'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const assets = path.join(__dirname, '../OpenHomeAlarm/visualization');
const html = fs.readFileSync(path.join(assets, 'index.html'), 'utf8');
const app = fs.readFileSync(path.join(assets, 'app.js'), 'utf8');
const german = JSON.parse(fs.readFileSync(path.join(assets, '../locale.json'), 'utf8')).translations.de;
const modes = {home: {Value: 1}, away: {Value: 2}, night: {Value: 3}};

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
            SYMC_VISUALIZATION: {mode, runtime: {}, translations: {}},
            addEventListener() {},
            matchMedia: () => ({}),
            setTimeout: () => 1
        },
        state: {
            DefaultPartition: 'main',
            Partitions: {
                main: {ID: 'main', Name: 'Main', Modes: modes, Mode: {Name: 'none', Value: 0}},
                garage: {
                    ID: 'garage', Name: 'Garage', Modes: modes, Mode: {Name: 'away', Value: 2},
                    RecentEvents: [
                        {Event: 'armed', PartitionID: 'garage', Mode: 3},
                        {Event: 'disarmed', PartitionID: 'garage', Mode: 1},
                        {Event: 'armed', PartitionID: 'garage', Mode: 1}
                    ]
                }
            },
            RecentEventsSummary: [
                {Time: Date.UTC(2026, 11, 9, 13, 30, 42) / 1000, Event: 'armed', PartitionID: 'main',
                    Mode: 1, PartitionCount: 2, Source: 'Timer', ClientName: 'Tablet'},
                {Time: Date.UTC(2026, 11, 9, 13, 30, 57) / 1000, Event: 'armed', PartitionID: 'garage', Mode: 2},
                {Event: 'armed', PartitionID: 'main'},
                {Event: 'armed', PartitionID: 'main', Mode: 0},
                {Event: 'armed', PartitionID: 'main', Mode: 99}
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
    vm.runInContext('ohaState = state; ohaRenderDiagnostics(ohaSelectedState(state)); ohaRenderEventHistory(ohaSelectedState(state));', context);

    assert.equal(elements.get('diagnosticsCount').textContent, '1 problem', mode);
    assert.equal(elements.get('diagnosticsTriggeredCount').textContent, '1', mode);
    assert.equal(elements.get('diagnosticsDisabledCount').textContent, '1', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge')['aria-label'], 'Triggered sensors: 1', mode);
    assert.equal(elements.get('diagnosticsDisabledBadge')['aria-label'], 'Disabled sensors: 1', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge').dataset.active, 'true', mode);
    const titles = () => elements.get('eventHistoryList').children.map((row) => row.children[1].children[0].textContent);
    assert.deepEqual(titles(), [
        'Main: System armed (Home)', 'Garage: System armed (Away)',
        'Main: System armed', 'Main: System armed', 'Main: System armed'
    ], mode);
    const details = elements.get('eventHistoryList').children.map((row) => row.children[1].children[1].textContent);
    assert.match(details[0], /Event source: Timer · 2 areas · Operating device: Tablet/, mode);
    assert.match(details[0], /:42\b/, mode);
    assert.match(details[1], /:57\b/, mode);

    vm.runInContext('ohaSelectedPartitionID = "garage"; ohaRenderDiagnostics(ohaSelectedState(state));', context);
    assert.equal(elements.get('diagnosticsCount').textContent, 'No problems', mode);
    assert.equal(elements.get('diagnosticsTriggeredCount').textContent, '0', mode);
    assert.equal(elements.get('diagnosticsDisabledCount').textContent, '0', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge').title, 'Triggered sensors: 0', mode);
    assert.equal(elements.get('diagnosticsDisabledBadge').title, 'Disabled sensors: 0', mode);
    assert.equal(elements.get('diagnosticsTriggeredBadge').dataset.active, 'false', mode);

    Object.assign(context.window.SYMC_VISUALIZATION.translations, german);
    context.state.ModePresentation = {home: {Label: '  Daheim  ', Visible: false}};
    vm.runInContext('ohaRenderEventHistory(ohaSelectedState(state));', context);
    assert.deepEqual(titles(), [
        'Garage: Anlage scharfgeschaltet (Nacht)',
        'Garage: Anlage unscharf geschaltet',
        'Garage: Anlage scharfgeschaltet (Daheim)'
    ], mode);

    const source = 'Rauchmelder <DG> & ' + 'Schlafzimmer'.repeat(12);
    const cases = [
        ['alarm', 'alarm'], ['alarm_retriggered', 'alarm'], ['fault_activated', 'fault'],
        ['fault_cleared', 'success'], ['arm_rejected', 'warning'], ['disarm_code_rejected', 'warning'],
        ['sensor_auto_bypassed', 'warning'], ['armed', 'success'], ['disarmed', 'info'],
        ['entry_delay_started', 'info'], ['passage_granted', 'info'], ['alarm_action_executed', 'neutral'],
        ['alarm_notification_sent', 'neutral'], ['unknown', 'neutral']
    ];
    context.state.Partitions.garage.RecentEvents = cases.map(([Event]) => ({
        Event, PartitionID: 'garage', Source: source, ClientName: 'Tablet', Time: 1700000000
    }));
    vm.runInContext('ohaRenderEventHistory(ohaSelectedState(state));', context);
    const rows = elements.get('eventHistoryList').children;
    const symbols = new Map();
    for (const [index, [event, tone]] of cases.entries()) {
        const [marker, copy] = rows[index].children;
        assert.equal(rows[index].dataset.tone, tone, mode + ' ' + event);
        assert.equal(marker['aria-hidden'], 'true', mode);
        symbols.set(tone, marker.children[0].className);
        const detail = copy.children.at(-1).textContent;
        if (['alarm', 'alarm_retriggered', 'fault_activated', 'fault_cleared'].includes(event)) {
            assert.equal(copy.children[1].className, 'oha-history-source', mode);
            assert.equal(copy.children[1].textContent, 'Quelle: ' + source, mode);
            assert.ok(!detail.includes(source), mode);
        } else {
            assert.ok(detail.includes(source), mode);
        }
        assert.match(detail, /Bediengerät: Tablet . .*:\d\d:\d\d/, mode);
    }
    assert.equal(new Set(symbols.values()).size, 6, mode);
    assert.equal(titles()[0], 'Garage: Alarm ausgelöst', mode);
    context.state.Partitions.garage.RecentEvents = [{Event: 'alarm', Source: '  '}];
    vm.runInContext('ohaRenderEventHistory(ohaSelectedState(state));', context);
    assert.equal(elements.get('eventHistoryList').children[0].children[1].children.length, 2, mode);
}

console.log('OpenHomeAlarm dashboard diagnostics and event time checks passed.');
