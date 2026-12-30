'use strict';

const ohaVisualization = window.SYMC_VISUALIZATION && typeof window.SYMC_VISUALIZATION === 'object'
    ? window.SYMC_VISUALIZATION
    : {};
const ohaTranslations = ohaVisualization.translations && typeof ohaVisualization.translations === 'object'
    ? ohaVisualization.translations
    : {};
const ohaOptions = ohaVisualization.options && typeof ohaVisualization.options === 'object'
    ? ohaVisualization.options
    : {};
const ohaIPSViewConfig = ohaVisualization.mode === 'ipsview'
    && ohaVisualization.runtime
    && typeof ohaVisualization.runtime === 'object'
    ? ohaVisualization.runtime
    : null;

const ohaSelectedPartitionStorageKey = Number(ohaOptions.instanceId) > 0
    ? `OpenHomeAlarm.SelectedPartition.${Number(ohaOptions.instanceId)}`
    : '';
const ohaClientNameStorageKey = Number(ohaOptions.instanceId) > 0
    ? `OpenHomeAlarm.ClientName.${Number(ohaOptions.instanceId)}`
    : '';

let ohaState = ohaVisualization.state ?? null;
let ohaSelectedPartitionID = ohaReadStoredPartitionID();
let ohaClientName = ohaReadStoredClientName();
let ohaArmPartitionIDs = [];
let ohaArmTargetSelectionExplicit = false;
let ohaCodeBuffer = '';
let ohaCodeBusy = false;
let ohaCodeAction = 'DisarmPartitionWithCode';
let ohaCodeRequestTimer = null;
let ohaCodeLockTimer = null;
let ohaIPSViewPollTimer = null;
let ohaIPSViewPendingRequests = 0;
let ohaPartitionLayoutFrame = null;
let ohaCountdownDisplayTimer = null;
let ohaCountdownDeadlineMilliseconds = 0;
let ohaPartitionCountdownDisplayTimer = null;
const ohaSystemEventTypes = new Set([
    'alarm_action_executed',
    'alarm_notification_sent'
]);

function ohaTranslate(text) {
    if (typeof translate === 'function') {
        return translate(text);
    }

    const translated = ohaTranslations[text];
    return typeof translated === 'string' ? translated : text;
}

function ohaOptionEnabled(name) {
    return ohaOptions[name] !== false;
}

function ohaReadStoredPartitionID() {
    if (ohaSelectedPartitionStorageKey === '') {
        return '';
    }

    try {
        const partitionID = window.localStorage.getItem(ohaSelectedPartitionStorageKey) ?? '';
        return /^[a-z][a-z0-9_-]{0,31}$/.test(partitionID) ? partitionID : '';
    } catch (_error) {
        return '';
    }
}

function ohaStoreSelectedPartitionID(partitionID) {
    if (ohaSelectedPartitionStorageKey === '' || !/^[a-z][a-z0-9_-]{0,31}$/.test(partitionID)) {
        return;
    }

    try {
        window.localStorage.setItem(ohaSelectedPartitionStorageKey, partitionID);
    } catch (_error) {
        // Client-side persistence is optional in embedded WebViews.
    }
}

function ohaNormalizeClientName(clientName) {
    if (typeof clientName !== 'string') {
        return '';
    }

    return Array.from(
        clientName
            .replace(/[\u0000-\u001F\u007F-\u009F\u200B-\u200F\u202A-\u202E\u2060-\u206F\uFEFF\s]+/g, ' ')
            .trim()
    ).slice(0, 64).join('');
}

function ohaReadStoredClientName() {
    if (ohaClientNameStorageKey === '') {
        return '';
    }

    try {
        return ohaNormalizeClientName(window.localStorage.getItem(ohaClientNameStorageKey) ?? '');
    } catch (_error) {
        return '';
    }
}

function ohaStoreClientName(clientName) {
    if (ohaClientNameStorageKey === '') {
        return false;
    }

    const normalized = ohaNormalizeClientName(clientName);
    try {
        if (normalized === '') {
            window.localStorage.removeItem(ohaClientNameStorageKey);
        } else {
            window.localStorage.setItem(ohaClientNameStorageKey, normalized);
        }
        ohaClientName = normalized;

        return true;
    } catch (_error) {
        return false;
    }
}

function ohaStateCaption(name) {
    const captions = {
        disarmed: 'Disarmed',
        exit_delay: 'Exit delay',
        armed: 'Armed',
        entry_delay: 'Entry delay',
        alarm: 'Alarm'
    };

    return ohaTranslate(captions[name] ?? 'Unknown state');
}

function ohaModeCaption(name) {
    const configuredLabel = ohaState?.ModePresentation?.[name]?.Label;
    if (typeof configuredLabel === 'string' && configuredLabel.trim() !== '') {
        return configuredLabel.trim();
    }

    const captions = {
        none: 'No arming mode',
        home: 'Home',
        away: 'Away',
        night: 'Night'
    };

    return ohaTranslate(captions[name] ?? 'Unknown mode');
}

function ohaReasonCaption(reason) {
    const captions = {
        triggered: 'Triggered',
        unavailable: 'Unavailable',
        active: 'Active',
        configuration_error: 'Invalid configuration'
    };

    return ohaTranslate(captions[reason] ?? reason);
}

function ohaEventCaption(eventName) {
    const captions = {
        arm_rejected: 'Arming rejected',
        automatic_arming_succeeded: 'Automatic arming succeeded',
        automatic_arming_rejected: 'Automatic arming rejected',
        arm_cancelled: 'Arming cancelled',
        exit_delay_started: 'Exit delay started',
        armed: 'System armed',
        entry_delay_started: 'Entry delay started',
        alarm: 'Alarm triggered',
        alarm_retriggered: 'Alarm retriggered',
        alarm_output_reset: 'Alarm output reset',
        alarm_rearmed: 'Alarm re-armed',
        false_alarm_reset: 'False alarm reset',
        disarmed: 'System disarmed',
        disarm_code_rejected: 'Disarm code rejected',
        disarm_code_locked: 'Code entry locked',
        sensor_bypassed: 'Sensor bypassed',
        sensor_auto_bypassed: 'Sensor automatically bypassed',
        sensor_auto_bypass_restored: 'Automatic sensor bypass ended',
        sensor_bypass_removed: 'Sensor bypass restored',
        sensor_bypasses_cleared: 'All bypasses cleared',
        passage_granted: 'Passage granted',
        passage_started: 'Passage started',
        passage_completed: 'Passage completed',
        passage_expired: 'Passage expired',
        alarm_memory_cleared: 'Alarm memory acknowledged',
        fault_activated: 'System fault detected',
        fault_cleared: 'System fault cleared',
        alarm_action_executed: 'Alarm action executed',
        alarm_notification_sent: 'Alarm notification sent',
        maintenance_paused: 'Alarm monitoring paused',
        maintenance_resumed: 'Alarm monitoring resumed'
    };

    return ohaTranslate(captions[eventName] ?? eventName);
}

function ohaEventSource(event) {
    let source = typeof event?.Source === 'string' ? event.Source.trim() : '';
    if (source === '') {
        return '';
    }

    if (event?.Event === 'alarm_action_executed') {
        const separator = source.indexOf(':');
        if (separator >= 0 && source.indexOf(':', separator + 1) < 0) {
            const stepName = source.slice(0, separator).trim();
            const actionName = source.slice(separator + 1).trim();

            if (stepName !== '' && stepName === actionName) {
                source = actionName;
            }
        }
    }

    return `${ohaTranslate('Event source')}: ${source}`;
}

function ohaEventClientName(event) {
    const clientName = typeof event?.ClientName === 'string' ? event.ClientName.trim() : '';

    return clientName === '' ? '' : `${ohaTranslate('Operating device')}: ${clientName}`;
}

function ohaEventPartitionCount(event) {
    const partitionCount = Number(event?.PartitionCount);

    return Number.isInteger(partitionCount) && partitionCount > 1
        ? `${partitionCount} ${ohaTranslate('areas')}`
        : '';
}

function ohaFormatEventTime(timestamp, showSeconds = false) {
    const numericTimestamp = Number(timestamp);
    if (!Number.isFinite(numericTimestamp) || numericTimestamp <= 0) {
        return '';
    }

    return new Intl.DateTimeFormat(undefined, {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: showSeconds ? '2-digit' : undefined
    }).format(new Date(numericTimestamp * 1000));
}

function ohaDiagnosticStatusCaption(status) {
    const captions = {
        ready: 'Ready',
        triggered: 'Triggered',
        missing: 'Missing',
        unreadable: 'Unreadable',
        disabled: 'Disabled'
    };

    return ohaTranslate(captions[status] ?? status);
}

function ohaDiagnosticProblemCount(items) {
    return items.filter((item) => (
        ['missing', 'unreadable'].includes(item.Status)
        || (item.Kind === 'fault' && item.Status === 'triggered')
    )).length;
}

function ohaDiagnosticProblemCaption(count) {
    if (count === 0) {
        return ohaTranslate('No problems');
    }
    if (count === 1) {
        return ohaTranslate('1 problem');
    }

    return ohaTranslate('%s problems').replace('%s', String(count));
}

function ohaStateIcon(name) {
    const icons = {
        disarmed: 'fa-shield',
        exit_delay: 'fa-timer',
        armed: 'fa-lock',
        entry_delay: 'fa-key',
        alarm: 'fa-bell'
    };

    return icons[name] ?? 'fa-shield';
}

function ohaAvailablePartitions(state = ohaState) {
    return state?.Partitions && typeof state.Partitions === 'object'
        ? Object.values(state.Partitions).filter((partition) => partition && typeof partition.ID === 'string')
        : [];
}

function ohaPartitionName(partitionID, state = ohaState) {
    if (typeof partitionID !== 'string' || partitionID === '') {
        return '';
    }

    const partition = ohaAvailablePartitions(state).find((item) => item.ID === partitionID);

    return partition?.Name || partitionID;
}

function ohaSelectedState(state = ohaState) {
    const partitions = ohaAvailablePartitions(state);
    if (partitions.length === 0) {
        return state;
    }

    const fallbackID = typeof state.DefaultPartition === 'string' ? state.DefaultPartition : partitions[0].ID;
    if (!partitions.some((partition) => partition.ID === ohaSelectedPartitionID)) {
        ohaSelectedPartitionID = fallbackID;
        ohaStoreSelectedPartitionID(ohaSelectedPartitionID);
    }
    const partition = state.Partitions[ohaSelectedPartitionID] ?? partitions[0];
    const recentEvents = partition.ID === fallbackID
        ? (Array.isArray(state.RecentEventsSummary) ? state.RecentEventsSummary : [])
        : (Array.isArray(partition.RecentEvents) ? partition.RecentEvents : []);
    const diagnosticItems = Array.isArray(state.Diagnostics?.Items)
        ? state.Diagnostics.Items.filter((item) => item.PartitionID === partition.ID)
        : [];
    const diagnosticProblems = ohaDiagnosticProblemCount(diagnosticItems);

    return {
        ...partition,
        Alarm: partition.ID === fallbackID ? state.Alarm : partition.Alarm,
        Capabilities: partition.ID === fallbackID ? state.Capabilities : partition.Capabilities,
        ApiVersion: state.ApiVersion,
        DefaultPartition: state.DefaultPartition,
        Partitions: state.Partitions,
        RecentEvents: recentEvents,
        Diagnostics: {
            ...(state.Diagnostics ?? {}),
            Items: diagnosticItems,
            Summary: { ...(state.Diagnostics?.Summary ?? {}), Problems: diagnosticProblems }
        },
        Configuration: state.Configuration,
        ModePresentation: state.ModePresentation,
        Interaction: state.Interaction
    };
}

function ohaSchedulePartitionNavHeight() {
    if (ohaPartitionLayoutFrame !== null) {
        window.cancelAnimationFrame(ohaPartitionLayoutFrame);
    }

    ohaPartitionLayoutFrame = window.requestAnimationFrame(() => {
        ohaPartitionLayoutFrame = null;
        const nav = document.getElementById('partitionNav');
        nav.style.removeProperty('height');

        if (nav.hidden || document.documentElement.classList.contains('oha-ipsview')
            || !window.matchMedia('(max-width: 620px)').matches) {
            return;
        }

        const styles = window.getComputedStyle(nav);
        const children = Array.from(nav.children).filter((child) => !child.hidden);
        const gap = Number.parseFloat(styles.rowGap || styles.gap) || 0;
        const padding = (Number.parseFloat(styles.paddingTop) || 0)
            + (Number.parseFloat(styles.paddingBottom) || 0);
        const border = (Number.parseFloat(styles.borderTopWidth) || 0)
            + (Number.parseFloat(styles.borderBottomWidth) || 0);
        const contentHeight = children.reduce(
            (height, child) => height + Math.ceil(child.getBoundingClientRect().height),
            0
        );
        const measuredHeight = Math.max(
            68,
            Math.ceil(contentHeight + Math.max(0, children.length - 1) * gap + padding + border)
        );
        nav.style.height = `${measuredHeight}px`;
    });
}

function ohaRenderPartitions(state) {
    const nav = document.getElementById('partitionNav');
    const tabs = document.getElementById('partitionTabs');
    const partitions = ohaAvailablePartitions(state);
    nav.hidden = partitions.length <= 1;
    document.getElementById('ohaRoot').dataset.partitionSelectorVisible = nav.hidden ? 'false' : 'true';
    tabs.replaceChildren();
    if (nav.hidden) {
        ohaClearPartitionCountdownDisplayTimer();
        ohaSchedulePartitionNavHeight();
        return;
    }

    document.getElementById('partitionKicker').textContent = ohaTranslate('Alarm partition');
    document.getElementById('partitionLabel').textContent = ohaTranslate('Select alarm partition');
    for (const partition of partitions) {
        const control = document.createElement('div');
        const button = document.createElement('button');
        const targetToggle = document.createElement('button');
        const stateName = partition.State?.Name ?? 'disarmed';
        const hasFault = Boolean(partition.Faults?.Active);
        const hasAlarmMemory = Boolean(partition.Alarm?.MemoryActive);
        const partitionName = partition.Name || partition.ID;
        const countdownActive = partition.ID !== state.DefaultPartition
            && (stateName === 'exit_delay' || stateName === 'entry_delay');
        control.className = 'oha-partition-control';
        control.dataset.active = partition.ID === ohaSelectedPartitionID ? 'true' : 'false';
        control.dataset.state = stateName;
        control.dataset.countdownActive = countdownActive ? 'true' : 'false';
        button.className = 'oha-partition-tab';
        button.type = 'button';
        button.dataset.partitionId = partition.ID;
        button.dataset.active = partition.ID === ohaSelectedPartitionID ? 'true' : 'false';
        button.dataset.state = stateName;
        button.dataset.fault = hasFault ? 'true' : 'false';
        button.dataset.alarmMemory = hasAlarmMemory ? 'true' : 'false';
        button.setAttribute('aria-pressed', button.dataset.active);
        const statusDescription = [partitionName];
        if (!countdownActive) {
            statusDescription.push(ohaStateCaption(stateName));
        }
        if (hasFault) {
            statusDescription.push(ohaTranslate('System fault active'));
        }
        if (hasAlarmMemory) {
            statusDescription.push(ohaTranslate('Alarm stored'));
        }
        const indicator = document.createElement('span');
        indicator.className = 'oha-partition-status';
        indicator.setAttribute('aria-hidden', 'true');
        const stateIcon = document.createElement('i');
        stateIcon.className = `fa-light ${ohaStateIcon(stateName)}`;
        indicator.appendChild(stateIcon);
        const label = document.createElement('span');
        label.className = 'oha-partition-name';
        label.textContent = partitionName;
        const badges = document.createElement('span');
        badges.className = 'oha-partition-badges';
        badges.setAttribute('aria-hidden', 'true');
        if (hasFault) {
            const faultBadge = document.createElement('span');
            faultBadge.className = 'oha-partition-badge oha-partition-badge-fault';
            const faultIcon = document.createElement('i');
            faultIcon.className = 'fa-light fa-triangle-exclamation';
            faultBadge.appendChild(faultIcon);
            badges.appendChild(faultBadge);
        }
        if (hasAlarmMemory) {
            const memoryBadge = document.createElement('span');
            memoryBadge.className = 'oha-partition-badge oha-partition-badge-memory';
            const memoryIcon = document.createElement('i');
            memoryIcon.className = 'fa-light fa-bell';
            memoryBadge.appendChild(memoryIcon);
            badges.appendChild(memoryBadge);
        }
        if (countdownActive) {
            const countdown = document.createElement('span');
            const deadline = Math.max(0, Number(partition.Delay?.Deadline) || 0);
            const remaining = Math.max(0, Number(partition.Delay?.Remaining) || 0);
            countdown.className = 'oha-partition-countdown';
            countdown.dataset.partitionCountdownDeadline = String(
                deadline > 0 ? deadline * 1000 : Date.now() + (remaining * 1000)
            );
            countdown.setAttribute('aria-hidden', 'true');
            countdown.textContent = `${remaining} s`;
            badges.appendChild(countdown);
            statusDescription.push(`${ohaStateCaption(stateName)} ${remaining} s`);
        }
        button.setAttribute('aria-label', statusDescription.join(', '));
        button.title = statusDescription.join(' · ');
        button.append(indicator, label, badges);
        targetToggle.className = 'oha-partition-target-toggle';
        targetToggle.type = 'button';
        targetToggle.dataset.armTargetId = partition.ID;
        targetToggle.setAttribute('aria-pressed', 'false');
        targetToggle.hidden = true;
        const targetIcon = document.createElement('i');
        targetIcon.className = 'fa-light fa-check';
        targetIcon.setAttribute('aria-hidden', 'true');
        targetToggle.appendChild(targetIcon);
        control.append(button, targetToggle);
        tabs.appendChild(control);
    }
    ohaRefreshPartitionCountdownDisplays();
    ohaSchedulePartitionNavHeight();
}

function ohaRequestPartitionAction(action, value = null) {
    const partitionID = ohaSelectedState()?.ID ?? ohaState?.DefaultPartition ?? '';
    const payload = { PartitionID: partitionID, Value: value };
    if (action === 'ArmPartition') {
        const targetIDs = ohaResolvedArmPartitionIDs();
        if (targetIDs.length > 0) {
            payload.PartitionID = targetIDs[0];
            if (!targetIDs.includes(partitionID)) {
                ohaSelectedPartitionID = targetIDs[0];
                ohaStoreSelectedPartitionID(ohaSelectedPartitionID);
            }
        }
        if (targetIDs.length > 1) {
            action = 'ArmPartitions';
            payload.PartitionIDs = targetIDs;
            delete payload.PartitionID;
        }
        const selection = document.getElementById('armDelivery')?.dataset.selection ?? 'default';
        if (selection !== 'default') {
            payload.Silent = selection === 'silent';
        }
        payload.BypassActiveSensors = document.getElementById('armBypass')?.dataset.enabled === 'true';
    }
    ohaRequestAction(action, JSON.stringify(payload));
}

function ohaResolvedArmPartitionIDs() {
    const partitions = ohaAvailablePartitions(ohaState);
    const valid = new Set(partitions.map((partition) => partition.ID));
    let selected = ohaArmPartitionIDs.filter((partitionID) => valid.has(partitionID));
    if (selected.length === 0) {
        selected = [ohaSelectedState()?.ID ?? ohaState?.DefaultPartition ?? ''];
    }
    const defaultID = ohaState?.DefaultPartition ?? '';
    if (selected.includes(defaultID)) {
        selected = [defaultID];
    }
    ohaArmPartitionIDs = Array.from(new Set(selected.filter(Boolean)));
    return ohaArmPartitionIDs;
}

function ohaArmTargetStates() {
    const targetIDs = ohaResolvedArmPartitionIDs();
    if (targetIDs.includes(ohaState?.DefaultPartition ?? '')) {
        return ohaAvailablePartitions(ohaState)
            .map((partition) => ohaState?.Partitions?.[partition.ID])
            .filter((partition) => partition && typeof partition === 'object');
    }
    return targetIDs
        .map((partitionID) => ohaState?.Partitions?.[partitionID])
        .filter((partition) => partition && typeof partition === 'object');
}

function ohaRenderArmTargets(canSelectTargets) {
    const targetPanel = document.getElementById('armTargets');
    const partitions = ohaAvailablePartitions(ohaState);
    targetPanel.hidden = partitions.length < 3 || !canSelectTargets;
    const selected = new Set(ohaResolvedArmPartitionIDs());
    document.getElementById('armTargetsLabel').textContent = ohaTranslate('Outline = displayed area');
    document.getElementById('armTargetsHint').textContent = ohaTranslate('Check = arm together');
    for (const toggle of document.querySelectorAll('[data-arm-target-id]')) {
        const partitionID = toggle.dataset.armTargetId ?? '';
        const isSelected = selected.has(partitionID);
        const control = toggle.closest('.oha-partition-control');
        toggle.hidden = targetPanel.hidden;
        toggle.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        toggle.setAttribute(
            'aria-label',
            ohaTranslate('Include %s when arming').replace('%s', ohaPartitionName(partitionID))
        );
        if (control) {
            control.dataset.targetVisible = targetPanel.hidden ? 'false' : 'true';
            control.dataset.targetSelected = isSelected ? 'true' : 'false';
        }
    }
    ohaSchedulePartitionNavHeight();
}

function ohaAllModesReady(state) {
    return Boolean(state.Modes?.home?.Ready && state.Modes?.away?.Ready && state.Modes?.night?.Ready);
}

function ohaAnyModeReady(state) {
    return Boolean(state.Modes?.home?.Ready || state.Modes?.away?.Ready || state.Modes?.night?.Ready);
}

function ohaHeroMessage(state) {
    switch (state.State.Name) {
        case 'disarmed':
            if (state.Faults?.Active) {
                return ohaTranslate('Check active system faults before arming.');
            }
            if (ohaAllModesReady(state)) {
                return ohaTranslate('All arming modes are ready.');
            }
            if (ohaAnyModeReady(state)) {
                return ohaTranslate('Choose one of the available arming modes.');
            }
            return ohaTranslate('Resolve the blocking sensors before arming.');

        case 'exit_delay':
            return ohaTranslate('Leave the secured area before the countdown ends.');

        case 'armed':
            return ohaTranslate('Monitoring is active for the selected arming mode.');

        case 'entry_delay':
            return state.Delay?.Source
                ? `${ohaTranslate('Source')}: ${state.Delay.Source}`
                : ohaTranslate('Disarm the system before the countdown ends.');

        case 'alarm':
            if (state.Alarm?.LastSource) {
                return `${ohaTranslate('Source')}: ${state.Alarm.LastSource}`;
            }
            return ohaTranslate('An alarm has been triggered.');

        default:
            return '';
    }
}

function ohaHeroEyebrow(state) {
    if (state.State.Name === 'alarm') {
        return ohaTranslate('Security alarm');
    }
    if (state.State.Name === 'entry_delay' || state.State.Name === 'exit_delay') {
        return ohaTranslate('Countdown');
    }
    return ohaTranslate('Security status');
}

function ohaClearCountdownDisplayTimer() {
    if (ohaCountdownDisplayTimer !== null) {
        window.clearTimeout(ohaCountdownDisplayTimer);
        ohaCountdownDisplayTimer = null;
    }
}

function ohaClearPartitionCountdownDisplayTimer() {
    if (ohaPartitionCountdownDisplayTimer !== null) {
        window.clearTimeout(ohaPartitionCountdownDisplayTimer);
        ohaPartitionCountdownDisplayTimer = null;
    }
}

function ohaRefreshPartitionCountdownDisplays() {
    ohaClearPartitionCountdownDisplayTimer();
    let hasActiveCountdown = false;
    document.querySelectorAll('[data-partition-countdown-deadline]').forEach((countdown) => {
        const deadline = Math.max(0, Number(countdown.dataset.partitionCountdownDeadline) || 0);
        const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        const control = countdown.closest('.oha-partition-control');
        countdown.textContent = `${remaining} s`;
        countdown.hidden = remaining <= 0;
        if (control) {
            control.dataset.countdownActive = remaining > 0 ? 'true' : 'false';
        }
        hasActiveCountdown ||= remaining > 0;
    });

    if (hasActiveCountdown) {
        ohaPartitionCountdownDisplayTimer = window.setTimeout(ohaRefreshPartitionCountdownDisplays, 200);
    }
}

function ohaRefreshCountdownDisplay() {
    ohaClearCountdownDisplayTimer();
    if (ohaCountdownDeadlineMilliseconds <= 0) {
        return;
    }

    const remaining = Math.max(0, Math.ceil((ohaCountdownDeadlineMilliseconds - Date.now()) / 1000));
    document.getElementById('delayRemaining').textContent = String(remaining);
    if (remaining > 0) {
        ohaCountdownDisplayTimer = window.setTimeout(ohaRefreshCountdownDisplay, 200);
    }
}

function ohaStartCountdownDisplay(state) {
    ohaClearCountdownDisplayTimer();
    const deadline = Math.max(0, Number(state.Delay?.Deadline) || 0);
    const remaining = Math.max(0, Number(state.Delay?.Remaining) || 0);
    ohaCountdownDeadlineMilliseconds = deadline > 0
        ? deadline * 1000
        : Date.now() + (remaining * 1000);
    ohaRefreshCountdownDisplay();
}

function ohaRefreshVisibleCountdown() {
    if (document.visibilityState === 'hidden') {
        return;
    }

    const state = ohaSelectedState();
    if (['exit_delay', 'entry_delay'].includes(state?.State?.Name)) {
        ohaStartCountdownDisplay(state);
    }
    ohaRefreshPartitionCountdownDisplays();
}

function ohaRenderHero(state) {
    const root = document.getElementById('ohaRoot');
    const stateName = state.State.Name;
    const paused = Boolean(ohaState.MaintenancePaused);
    const countdownActive = stateName === 'exit_delay' || stateName === 'entry_delay';

    root.dataset.state = paused ? 'maintenance' : stateName;
    document.getElementById('heroEyebrow').textContent = ohaHeroEyebrow(state);
    document.getElementById('stateLabel').textContent = paused ? ohaTranslate('Maintenance mode') : ohaStateCaption(stateName);
    document.getElementById('heroMessage').textContent = paused
        ? ohaTranslate('Monitoring is paused for all areas. This includes 24/7 sensors and fault inputs.')
        : ohaHeroMessage(state);
    document.getElementById('modeLabel').textContent = ohaModeCaption(state.Mode.Name);
    const stateIcon = document.querySelector('#stateIcon i');
    if (stateIcon) {
        stateIcon.className = `fa-light ${paused ? 'fa-pause' : ohaStateIcon(stateName)}`;
    }

    const countdown = document.getElementById('heroCountdown');
    countdown.hidden = !countdownActive;
    if (countdownActive) {
        ohaStartCountdownDisplay(state);
        document.getElementById('countdownUnit').textContent = ohaTranslate('Seconds');
    } else {
        ohaClearCountdownDisplayTimer();
        ohaCountdownDeadlineMilliseconds = 0;
    }
}

function ohaRenderMode(modeName, modeState) {
    const button = document.querySelector(`.oha-mode-button[data-mode="${modeName}"]`);
    if (!button) {
        return;
    }

    button.hidden = ohaState?.ModePresentation?.[modeName]?.Visible === false;

    button.dataset.ready = modeState.Ready ? 'true' : 'false';
    button.dataset.canArm = modeState.CanArm ? 'true' : 'false';
    button.setAttribute('aria-disabled', modeState.CanArm ? 'false' : 'true');

    const title = button.querySelector('[data-role="mode-title"]');
    if (title) {
        title.textContent = ohaModeCaption(modeName);
    }

    const readiness = button.querySelector('[data-role="readiness"]');
    if (readiness) {
        readiness.textContent = ohaTranslate(modeState.Ready ? 'Ready' : 'Not ready');
    }

    const blockers = button.querySelector('[data-role="blockers"]');
    if (blockers) {
        blockers.replaceChildren();
        const items = Array.isArray(modeState.Blockers) ? modeState.Blockers : [];
        blockers.dataset.empty = items.length === 0 ? 'true' : 'false';

        if (items.length === 0) {
            blockers.textContent = ohaTranslate('No blocking sensors');
        } else {
            for (const blocker of items.slice(0, 2)) {
                const line = document.createElement('span');
                line.className = 'oha-blocker';
                line.textContent = `${blocker.Name} · ${ohaReasonCaption(blocker.Reason)}`;
                blockers.appendChild(line);
            }

            if (items.length > 2) {
                const more = document.createElement('span');
                more.className = 'oha-blocker';
                more.textContent = `+${items.length - 2} ${ohaTranslate('more')}`;
                blockers.appendChild(more);
            }
        }
    }

    const action = button.querySelector('[data-role="mode-action"]');
    if (action) {
        if (modeState.CanArm) {
            action.textContent = ohaTranslate('Activate');
        } else if (button.dataset.active === 'true') {
            action.textContent = ohaTranslate('Active');
        } else if (ohaSelectedState()?.State?.Name === 'disarmed') {
            action.textContent = ohaTranslate('Blocked');
        } else {
            action.textContent = ohaTranslate('Deactivate first to change mode');
        }
    }
}

function ohaUniqueBlockers(blockers) {
    const seen = new Set();
    return blockers.filter((blocker) => {
        const variableID = Number(blocker.VariableID) || 0;
        const identity = variableID > 0
            ? `${blocker.Kind ?? 'sensor'}:${variableID}:${blocker.Reason ?? ''}`
            : `${blocker.Kind ?? 'sensor'}:${blocker.Name ?? ''}:${blocker.Reason ?? ''}`;
        if (seen.has(identity)) {
            return false;
        }
        seen.add(identity);
        return true;
    });
}

function ohaRenderArming(state) {
    const section = document.getElementById('armingSection');
    const targetStates = ohaArmTargetStates();
    const isDisarmed = targetStates.every((target) => target.State?.Name === 'disarmed');
    const activeModes = Array.from(new Set(targetStates.map((target) => target.Mode?.Name ?? 'none')));
    const activeMode = activeModes.length === 1 ? activeModes[0] : 'none';

    section.hidden = false;
    document.getElementById('armingKicker').textContent = ohaTranslate('Arming modes');
    document.getElementById('armingTitle').textContent = ohaTranslate(isDisarmed ? 'Select security mode' : 'Security zones');
    document.getElementById('armingHint').textContent = isDisarmed
        ? ohaTranslate('Select a ready mode to arm')
        : `${ohaTranslate('Active mode')}: ${ohaModeCaption(activeMode)} · ${ohaTranslate(state.Silent ? 'Silent alarm' : 'Normal alarm')}`;

    const delivery = document.getElementById('armDelivery');
    if (delivery.dataset.partitionId !== state.ID || (isDisarmed && delivery.dataset.wasDisarmed === 'false')) {
        delivery.dataset.selection = 'default';
    }
    delivery.dataset.partitionId = state.ID;
    delivery.dataset.wasDisarmed = isDisarmed ? 'true' : 'false';
    const showAlarmResponseSelection = ohaOptionEnabled('showAlarmResponseSelection');
    if (!showAlarmResponseSelection) {
        delivery.dataset.selection = 'default';
    }
    delivery.hidden = !isDisarmed || !showAlarmResponseSelection;
    document.getElementById('armDeliveryLabel').textContent = ohaTranslate('Alarm response');
    const defaultResponses = Array.from(new Set(targetStates.map((target) => Boolean(target.SilentByDefault))));
    document.getElementById('armDeliveryDefault').textContent = defaultResponses.length === 1
        ? `${ohaTranslate('Area default')}: ${ohaTranslate(defaultResponses[0] ? 'Silent' : 'Normal')}`
        : ohaTranslate('Individual area defaults');
    const selectedSilent = (delivery.dataset.selection ?? 'default') === 'default'
        ? Boolean(state.SilentByDefault)
        : delivery.dataset.selection === 'silent';
    const deliverySwitch = delivery.querySelector('[data-delivery-switch]');
    deliverySwitch.setAttribute('aria-label', ohaTranslate('Silent alarm'));
    deliverySwitch.setAttribute('aria-checked', selectedSilent ? 'true' : 'false');
    deliverySwitch.disabled = !isDisarmed;
    document.getElementById('armDeliveryValue').textContent = ohaTranslate(selectedSilent ? 'Silent' : 'Normal');

    const bypass = document.getElementById('armBypass');
    const hasBypassableBlocker = targetStates.some((target) => ['home', 'away', 'night'].some((modeName) =>
        Array.isArray(target.Modes?.[modeName]?.Blockers)
        && target.Modes[modeName].Blockers.some((blocker) => blocker.Bypassable === true)
    ));
    if (bypass.dataset.partitionId !== state.ID || !isDisarmed) {
        bypass.dataset.enabled = 'false';
    }
    bypass.dataset.partitionId = state.ID;
    const showAutomaticBypassSelection = ohaOptionEnabled('showAutomaticBypassSelection');
    if (!showAutomaticBypassSelection) {
        bypass.dataset.enabled = 'false';
    }
    bypass.hidden = !isDisarmed || !hasBypassableBlocker || !showAutomaticBypassSelection;
    document.getElementById('armBypassLabel').textContent = ohaTranslate('Arm with permitted active sensors');
    document.getElementById('armBypassHint').textContent = ohaTranslate('Only sensors explicitly permitted for automatic bypass are ignored once.');
    const bypassSwitch = bypass.querySelector('[data-bypass-switch]');
    const bypassEnabled = bypass.dataset.enabled === 'true';
    bypassSwitch.setAttribute('aria-label', ohaTranslate('Bypass permitted active sensors once'));
    bypassSwitch.setAttribute('aria-checked', bypassEnabled ? 'true' : 'false');
    bypassSwitch.disabled = !isDisarmed;
    document.getElementById('armBypassValue').textContent = ohaTranslate(bypassEnabled ? 'Enabled' : 'Disabled');

    ohaRenderArmTargets(isDisarmed);

    for (const modeName of ['home', 'away', 'night']) {
        const button = document.querySelector(`.oha-mode-button[data-mode="${modeName}"]`);
        if (button) {
            button.dataset.active = !isDisarmed && activeMode === modeName ? 'true' : 'false';
            button.setAttribute('aria-pressed', button.dataset.active);
        }
        const modeStates = targetStates.map((target) => target.Modes?.[modeName]).filter(Boolean);
        const blockers = ohaUniqueBlockers(modeStates.flatMap(
            (modeState) => Array.isArray(modeState.Blockers) ? modeState.Blockers : []
        ));
        const ready = modeStates.length > 0 && modeStates.every((modeState) => modeState.Ready);
        const canArm = modeStates.length > 0 && modeStates.every((modeState) => {
            if (modeState.CanArm) {
                return true;
            }
            const modeBlockers = Array.isArray(modeState.Blockers) ? modeState.Blockers : [];
            return bypassEnabled
                && modeBlockers.length > 0
                && modeBlockers.every((blocker) => blocker.Bypassable === true);
        });
        ohaRenderMode(modeName, {
            Ready: ready,
            CanArm: canArm,
            Blockers: blockers
        });
    }
}

function ohaRenderSummary(state) {
    const activeMode = state.Mode?.Name ?? 'none';
    const activeModeState = state.Modes?.[activeMode] ?? null;
    const monitoringActive = state.State?.Name !== 'disarmed';

    document.getElementById('summaryModeLabel').textContent = ohaTranslate('Arming mode');
    document.getElementById('summaryModeValue').textContent = ohaModeCaption(activeMode);

    document.getElementById('summaryMonitoringLabel').textContent = ohaTranslate('Monitoring');
    document.getElementById('summaryMonitoringValue').textContent = ohaTranslate(
        ohaState.MaintenancePaused ? 'Paused' : (monitoringActive ? 'Active' : (ohaAnyModeReady(state) ? 'Ready' : 'Not ready'))
    );

    document.getElementById('summaryFaultLabel').textContent = ohaTranslate('System status');
    document.getElementById('summaryFaultValue').textContent = ohaTranslate(
        state.Faults?.Active ? 'Fault active' : 'No fault'
    );

    document.getElementById('summaryMemoryLabel').textContent = ohaTranslate('Alarm memory');
    document.getElementById('summaryMemoryValue').textContent = ohaTranslate(
        state.Alarm?.MemoryActive ? 'Stored' : 'Empty'
    );

    const monitoringCard = document.getElementById('summaryMonitoringValue').closest('.oha-status-card');
    if (monitoringCard) {
        monitoringCard.dataset.tone = monitoringActive || activeModeState?.Ready ? 'success' : 'warning';
    }

    const faultCard = document.getElementById('summaryFaultValue').closest('.oha-status-card');
    if (faultCard) {
        faultCard.dataset.tone = state.Faults?.Active ? 'warning' : 'success';
    }

    const memoryCard = document.getElementById('summaryMemoryValue').closest('.oha-status-card');
    if (memoryCard) {
        memoryCard.dataset.tone = state.Alarm?.MemoryActive ? 'warning' : 'neutral';
    }
}

function ohaRenderAlarmMemory(state) {
    const panel = document.getElementById('alarmMemoryPanel');
    const memoryActive = Boolean(state.Alarm?.MemoryActive);
    const alarmActive = state.State.Name === 'alarm';

    panel.hidden = !memoryActive || alarmActive;
    if (panel.hidden) {
        return;
    }

    document.getElementById('alarmMemoryTitle').textContent = ohaTranslate('Alarm memory');
    const parts = [];
    if (state.Alarm?.LastSource) {
        parts.push(state.Alarm.LastSource);
    }
    if (state.Alarm?.LastTime) {
        parts.push(state.Alarm.LastTime);
    }
    document.getElementById('alarmMemoryDetail').textContent = parts.join(' · ') || ohaTranslate('Alarm stored');

    const clearButton = document.getElementById('clearAlarmMemoryButton');
    const canClear = Boolean(state.Capabilities?.CanClearAlarmMemory);
    clearButton.hidden = !canClear;
    clearButton.dataset.enabled = canClear ? 'true' : 'false';
    document.getElementById('clearAlarmMemoryLabel').textContent = ohaTranslate('Acknowledge');
}

function ohaRenderFaults(state) {
    const panel = document.getElementById('faultPanel');
    const faults = Array.isArray(state.Faults?.Items) ? state.Faults.Items : [];

    panel.hidden = !state.Faults?.Active;
    if (panel.hidden) {
        return;
    }

    document.getElementById('faultTitle').textContent = ohaTranslate('System fault');
    document.getElementById('faultDetail').textContent = faults.length > 0
        ? faults.map((fault) => `${fault.Name} · ${ohaReasonCaption(fault.Reason)}`).join(', ')
        : ohaTranslate('System fault active');
}

function ohaRenderBypasses(state) {
    const panel = document.getElementById('bypassPanel');
    const bypassed = Array.isArray(state.BypassedSensors) ? state.BypassedSensors : [];

    panel.hidden = bypassed.length === 0;
    if (panel.hidden) {
        return;
    }

    document.getElementById('bypassTitle').textContent = ohaTranslate('Bypassed sensors');
    document.getElementById('bypassDetail').textContent = bypassed.map((sensor) =>
        sensor.Automatic ? `${sensor.Name} (${ohaTranslate('Until normal state')})` : sensor.Name
    ).join(', ');

    const clearButton = document.getElementById('clearBypassesButton');
    const canClear = Boolean(state.Capabilities?.CanManageBypasses);
    clearButton.hidden = !canClear;
    clearButton.dataset.enabled = canClear ? 'true' : 'false';
    document.getElementById('clearBypassesLabel').textContent = ohaTranslate('Restore all');
}

function ohaRenderPassage(state) {
    const panel = document.getElementById('passagePanel');
    const passage = state.Passage && typeof state.Passage === 'object' ? state.Passage : {};

    panel.hidden = !passage.Active;
    if (panel.hidden) {
        return;
    }

    document.getElementById('passageTitle').textContent = ohaTranslate('Temporary passage');
    const phase = passage.Phase === 'triggered' ? 'Passage in progress' : 'Waiting for passage';
    const remaining = Math.max(0, Number(passage.RemainingSeconds) || 0);
    document.getElementById('passageDetail').textContent = [
        passage.Sensor || ohaTranslate('Unknown sensor'),
        ohaTranslate(phase),
        `${remaining} ${ohaTranslate('seconds')}`
    ].join(' · ');
}

function ohaCollectSensorOperations(state) {
    const operations = new Map();
    for (const modeName of ['home', 'away', 'night']) {
        const blockers = Array.isArray(state.Modes?.[modeName]?.Blockers)
            ? state.Modes[modeName].Blockers
            : [];

        for (const blocker of blockers) {
            const key = `${blocker.Kind ?? 'unknown'}:${Number(blocker.VariableID) || 0}`;
            const existing = operations.get(key);
            if (existing) {
                if (!existing.Modes.includes(modeName)) {
                    existing.Modes.push(modeName);
                }
                existing.Bypassable = existing.Bypassable || Boolean(blocker.Bypassable);
                continue;
            }

            operations.set(key, {
                Kind: blocker.Kind ?? 'sensor',
                VariableID: Number(blocker.VariableID) || 0,
                Name: blocker.Name ?? ohaTranslate('Unknown sensor'),
                Reason: blocker.Reason ?? 'active',
                Bypassable: Boolean(blocker.Bypassable),
                Modes: [modeName],
                Bypassed: false
            });
        }
    }

    const bypassed = Array.isArray(state.BypassedSensors) ? state.BypassedSensors : [];
    for (const sensor of bypassed) {
        operations.set(`bypassed:${Number(sensor.VariableID) || 0}`, {
            Kind: 'sensor',
            VariableID: Number(sensor.VariableID) || 0,
            Name: sensor.Name ?? ohaTranslate('Unknown sensor'),
            Reason: 'bypassed',
            Bypassable: false,
            Modes: [],
            Bypassed: true,
            Automatic: Boolean(sensor.Automatic)
        });
    }

    return Array.from(operations.values());
}

function ohaCreateOperationButton(action, value, caption, tone = 'neutral') {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'oha-row-action';
    button.dataset.operation = action;
    button.dataset.operationValue = String(value);
    button.dataset.tone = tone;
    button.dataset.enabled = 'true';
    button.textContent = ohaTranslate(caption);

    return button;
}

function ohaRenderSensorManagement(state) {
    const panel = document.getElementById('sensorManagementPanel');
    const list = document.getElementById('sensorManagementList');
    const operations = ohaCollectSensorOperations(state);

    panel.hidden = Boolean(ohaState.MaintenancePaused) || operations.length === 0;
    list.replaceChildren();
    if (panel.hidden) {
        return;
    }

    document.getElementById('sensorManagementKicker').textContent = ohaTranslate('Security zones');
    document.getElementById('sensorManagementTitle').textContent = ohaTranslate('Sensor management');
    document.getElementById('sensorManagementCount').textContent = String(operations.length);

    for (const operation of operations) {
        const row = document.createElement('div');
        row.className = 'oha-operation-row';
        row.dataset.tone = operation.Bypassed ? 'bypass' : (operation.Kind === 'fault' ? 'warning' : 'danger');

        const icon = document.createElement('span');
        icon.className = 'oha-operation-icon';
        icon.setAttribute('aria-hidden', 'true');
        const iconElement = document.createElement('i');
        iconElement.className = `fa-light ${operation.Bypassed
            ? 'fa-eye-slash'
            : (operation.Kind === 'fault' ? 'fa-triangle-exclamation' : 'fa-door-open')}`;
        icon.appendChild(iconElement);

        const copy = document.createElement('div');
        copy.className = 'oha-operation-copy';
        const title = document.createElement('strong');
        title.textContent = operation.Name;
        const detail = document.createElement('span');
        if (operation.Bypassed) {
            detail.textContent = ohaTranslate(operation.Automatic ? 'Until normal state' : 'Temporarily bypassed');
        } else {
            const modeLabels = operation.Modes.map((mode) => ohaModeCaption(mode)).join(', ');
            detail.textContent = `${ohaReasonCaption(operation.Reason)}${modeLabels ? ` · ${modeLabels}` : ''}`;
        }
        copy.append(title, detail);

        row.append(icon, copy);
        if (operation.Bypassed && state.Capabilities?.CanManageBypasses) {
            row.append(ohaCreateOperationButton(
                'RemoveSensorBypassPartition',
                JSON.stringify({ PartitionID: state.ID ?? ohaSelectedPartitionID, Value: operation.VariableID }),
                'Restore',
                'accent'
            ));
        } else if (
            operation.Kind === 'sensor'
            && operation.Bypassable
            && state.Capabilities?.CanManageBypasses
        ) {
            row.append(ohaCreateOperationButton(
                'BypassSensorPartition',
                JSON.stringify({ PartitionID: state.ID ?? ohaSelectedPartitionID, Value: operation.VariableID }),
                'Bypass once',
                'warning'
            ));
        }

        list.appendChild(row);
    }
}

const ohaHistoryIcons = {
    alarm: 'fa-bell',
    fault: 'fa-triangle-exclamation',
    warning: 'fa-ban',
    success: 'fa-check',
    info: 'fa-circle-info',
    neutral: 'fa-wave-pulse'
};

function ohaHistoryTone(event) {
    switch (event) {
        case 'alarm':
        case 'alarm_retriggered':
            return 'alarm';
        case 'fault_activated':
            return 'fault';
        case 'arm_rejected':
        case 'automatic_arming_rejected':
        case 'disarm_code_rejected':
        case 'disarm_code_locked':
        case 'sensor_bypassed':
        case 'sensor_auto_bypassed':
        case 'maintenance_paused':
            return 'warning';
        case 'armed':
        case 'automatic_arming_succeeded':
        case 'alarm_rearmed':
        case 'fault_cleared':
        case 'maintenance_resumed':
            return 'success';
        case 'disarmed':
        case 'exit_delay_started':
        case 'entry_delay_started':
        case 'passage_granted':
        case 'passage_started':
        case 'passage_completed':
        case 'passage_expired':
            return 'info';
        default:
            return 'neutral';
    }
}

function ohaRenderEventHistory(state) {
    const panel = document.getElementById('eventHistoryPanel');
    const list = document.getElementById('eventHistoryList');
    const events = Array.isArray(state.RecentEvents) ? state.RecentEvents : [];

    panel.hidden = !ohaOptionEnabled('showEventHistory') || events.length === 0;
    list.replaceChildren();
    if (panel.hidden) {
        return;
    }

    document.getElementById('eventHistoryKicker').textContent = ohaTranslate('System log');
    document.getElementById('eventHistoryTitle').textContent = ohaTranslate('Recent activity');

    for (const event of events) {
        const row = document.createElement('div');
        row.className = 'oha-history-row';
        const tone = ohaHistoryTone(event.Event);
        row.dataset.tone = tone;
        if (event.Event === 'disarmed') row.dataset.event = 'disarmed';

        const marker = document.createElement('span');
        marker.className = 'oha-history-marker';
        marker.setAttribute('aria-hidden', 'true');
        const icon = document.createElement('i');
        icon.className = `fa-light ${ohaHistoryIcons[tone]}`;
        marker.append(icon);

        const copy = document.createElement('div');
        copy.className = 'oha-history-copy';
        const title = document.createElement('strong');
        const scopeName = ohaSystemEventTypes.has(event.Event)
            ? ohaTranslate('System')
            : (typeof event.PartitionID === 'string' && event.PartitionID !== ''
                ? ohaPartitionName(event.PartitionID, state)
                : '');
        title.textContent = [scopeName, ohaEventCaption(event.Event)].filter(Boolean).join(': ');
        if (event.Event === 'armed' && Number.isInteger(event.Mode)) {
            const mode = ['home', 'away', 'night'].find((name) => state.Modes?.[name]?.Value === event.Mode);
            if (mode) {
                title.textContent += ` (${ohaModeCaption(mode)})`;
            }
        }
        copy.append(title);
        const source = ohaEventSource(event);
        const highlightSource = tone === 'alarm' || tone === 'fault' || event.Event === 'fault_cleared';
        if (highlightSource && source) {
            const trigger = document.createElement('b');
            trigger.className = 'oha-history-source';
            trigger.textContent = source;
            copy.append(trigger);
        }
        const detail = document.createElement('span');
        detail.textContent = [
            highlightSource ? '' : source,
            ohaEventPartitionCount(event),
            ohaEventClientName(event),
            ohaFormatEventTime(event.Time, true)
        ]
            .filter(Boolean)
            .join(' · ');
        copy.append(detail);
        row.append(marker, copy);
        list.appendChild(row);
    }
}

function ohaRenderDiagnostics(state) {
    const panel = document.getElementById('diagnosticsPanel');
    const list = document.getElementById('diagnosticsList');
    const diagnostics = state.Diagnostics && typeof state.Diagnostics === 'object'
        ? state.Diagnostics
        : null;
    const items = Array.isArray(diagnostics?.Items) ? diagnostics.Items : [];

    panel.hidden = !ohaOptionEnabled('showDiagnostics') || items.length === 0;
    list.replaceChildren();
    if (panel.hidden) {
        return;
    }

    document.getElementById('diagnosticsKicker').textContent = ohaTranslate('System diagnostics');
    document.getElementById('diagnosticsTitle').textContent = ohaTranslate('Inputs and communication');
    const problemCount = Math.max(0, Number(diagnostics.Summary?.Problems) || 0);
    const problemCaption = ohaDiagnosticProblemCaption(problemCount);
    const problemIndicator = document.getElementById('diagnosticsCount');
    problemIndicator.textContent = problemCaption;
    problemIndicator.dataset.problems = problemCount > 0 ? 'true' : 'false';
    problemIndicator.setAttribute('aria-label', problemCaption);
    problemIndicator.title = problemCaption;

    const triggeredSensors = items.filter((item) => item.Kind === 'sensor' && item.Status === 'triggered').length;
    const disabledSensors = items.filter((item) => item.Kind === 'sensor' && item.Status === 'disabled').length;
    for (const [prefix, count, caption] of [
        ['diagnosticsTriggered', triggeredSensors, 'Triggered sensors: %s'],
        ['diagnosticsDisabled', disabledSensors, 'Disabled sensors: %s']
    ]) {
        const label = ohaTranslate(caption).replace('%s', String(count));
        const badge = document.getElementById(prefix + 'Badge');
        badge.setAttribute('aria-label', label);
        badge.title = label;
        badge.dataset.active = String(count > 0);
        document.getElementById(prefix + 'Count').textContent = String(count);
    }

    for (const item of items) {
        const row = document.createElement('div');
        row.className = 'oha-diagnostic-row';
        row.dataset.status = item.Status;
        row.dataset.kind = item.Kind;

        const icon = document.createElement('span');
        icon.className = 'oha-operation-icon';
        icon.setAttribute('aria-hidden', 'true');
        const iconElement = document.createElement('i');
        iconElement.className = `fa-light ${item.Kind === 'fault' ? 'fa-triangle-exclamation' : 'fa-wave-pulse'}`;
        icon.appendChild(iconElement);

        const copy = document.createElement('div');
        copy.className = 'oha-operation-copy';
        const title = document.createElement('strong');
        title.textContent = item.Name;
        const timestamp = Number(item.LastChanged) > 0 ? item.LastChanged : item.LastUpdated;
        const detail = document.createElement('span');
        detail.textContent = [
            ohaDiagnosticStatusCaption(item.Status),
            ohaPartitionName(item.PartitionID, state),
            ohaFormatEventTime(timestamp)
        ].filter(Boolean).join(' · ');
        copy.append(title, detail);
        row.append(icon, copy);
        list.appendChild(row);
    }
}

function ohaUpdateOperationsLayout() {
    const grid = document.getElementById('operationsGrid');
    const visiblePanels = Array.from(grid.querySelectorAll('.oha-operation-panel'))
        .filter((panel) => !panel.hidden)
        .length;

    grid.hidden = visiblePanels === 0;
    grid.dataset.visiblePanels = String(visiblePanels);
}

function ohaCanDisarmAllPartitions(state) {
    const defaultID = ohaState?.DefaultPartition ?? '';
    if (!defaultID || state?.ID !== defaultID) {
        return false;
    }

    return ohaAvailablePartitions(ohaState).some((partition) => {
        const stateName = partition.State?.Name ?? 'disarmed';
        const modeName = partition.Mode?.Name ?? 'none';
        return stateName !== 'disarmed' || modeName !== 'none';
    });
}

function ohaCanDisarm(state = ohaSelectedState()) {
    const stateName = state?.State?.Name ?? 'disarmed';
    const modeName = state?.Mode?.Name ?? 'none';

    return stateName !== 'disarmed' || modeName !== 'none' || ohaCanDisarmAllPartitions(state);
}

function ohaDisarmCaption(state) {
    return state?.ID === (ohaState?.DefaultPartition ?? '')
        ? ohaTranslate('Deactivate all areas')
        : ohaTranslate('Deactivate');
}

function ohaCodeProtectionLocked(state = ohaState) {
    return Boolean(state?.CodeProtection?.Locked);
}

function ohaCodeInputAllowed() {
    const selectedState = ohaSelectedState();
    return Boolean(
        selectedState?.Capabilities?.CodeRequired
        && !ohaCodeProtectionLocked(selectedState)
        && ohaCanDisarm(selectedState)
    );
}

function ohaRenderInlineCodepad(state) {
    const panel = document.getElementById('inlineCodepad');
    const locked = ohaCodeProtectionLocked(state);
    const enabled = Boolean(state.Capabilities?.CodeRequired && !locked && ohaCanDisarm(state));
    const codeRequired = Boolean(state.Capabilities?.CodeRequired);

    panel.hidden = !codeRequired || !ohaCanDisarm(state);
    document.getElementById('ohaRoot').dataset.codepadVisible = panel.hidden ? 'false' : 'true';
    panel.dataset.enabled = enabled ? 'true' : 'false';
    document.getElementById('inlineCodepadKicker').textContent = ohaTranslate('Security control');
    document.getElementById('inlineCodepadTitle').textContent = ohaTranslate('Code pad');
    document.getElementById('inlineCodepadState').textContent = ohaTranslate(
        locked ? 'Blocked' : (enabled ? 'Active' : 'Inactive')
    );

    if (locked) {
        document.getElementById('inlineCodepadHint').textContent = ohaTranslate('Code entry is temporarily locked.');
    } else if (enabled) {
        document.getElementById('inlineCodepadHint').textContent = ohaTranslate('Enter the 4 to 8 digit disarm code.');
    } else if (codeRequired) {
        document.getElementById('inlineCodepadHint').textContent = ohaTranslate('Code entry becomes available when disarming is possible.');
    } else {
        document.getElementById('inlineCodepadHint').textContent = ohaTranslate('Code protection is not enabled.');
    }

    const disarmCaption = ohaDisarmCaption(state);
    document.getElementById('inlineDisarmLabel').textContent = disarmCaption;
    document.getElementById('inlineCodepadConfirm').setAttribute('aria-label', disarmCaption);
    const canStopSignalGenerator = Boolean(state.Capabilities?.CanStopSignalGenerator);
    const inlineStopSignalGenerator = document.getElementById('inlineStopSignalGenerator');
    inlineStopSignalGenerator.hidden = !canStopSignalGenerator;
    inlineStopSignalGenerator.dataset.enabled = enabled && canStopSignalGenerator ? 'true' : 'false';
    document.getElementById('inlineStopSignalGeneratorLabel').textContent = ohaTranslate('Stop signal generator');
    const canResetFalseAlarm = Boolean(state.Capabilities?.CanResetFalseAlarm);
    const inlineResetFalseAlarm = document.getElementById('inlineResetFalseAlarm');
    inlineResetFalseAlarm.hidden = !canResetFalseAlarm;
    inlineResetFalseAlarm.dataset.enabled = enabled && canResetFalseAlarm ? 'true' : 'false';
    document.getElementById('inlineResetFalseAlarmLabel').textContent = ohaTranslate('Reset false alarm');
    ohaUpdateCodepad();
}

function ohaRenderDisarm(state) {
    const bar = document.getElementById('controlBar');
    const button = document.getElementById('disarmButton');
    const label = document.getElementById('disarmButtonLabel');
    const codeHint = document.getElementById('codeHint');
    const codeRequired = Boolean(state.Capabilities?.CodeRequired);
    const codeLocked = ohaCodeProtectionLocked(state);
    const canDisarm = ohaCanDisarm(state);
    const resetAlarmOutputButton = document.getElementById('resetAlarmOutputButton');
    const canResetAlarmOutput = Boolean(state.Capabilities?.CanResetAlarmOutput);
    const resetFalseAlarmButton = document.getElementById('resetFalseAlarmButton');
    const canResetFalseAlarm = Boolean(state.Capabilities?.CanResetFalseAlarm);
    const stopSignalGeneratorButton = document.getElementById('stopSignalGeneratorButton');
    const canStopSignalGenerator = Boolean(state.Capabilities?.CanStopSignalGenerator);
    const modalStopSignalGenerator = document.getElementById('codepadStopSignalGenerator');
    const modalResetFalseAlarm = document.getElementById('codepadResetFalseAlarm');
    const disarmCaption = ohaDisarmCaption(state);

    bar.hidden = !canDisarm;
    bar.dataset.codeRequired = codeRequired ? 'true' : 'false';

    if (!canDisarm) {
        ohaCloseCodepad();
        return;
    }

    document.getElementById('controlTitle').textContent = ohaTranslate('System control');
    stopSignalGeneratorButton.hidden = !canStopSignalGenerator || codeRequired;
    stopSignalGeneratorButton.dataset.enabled = canStopSignalGenerator ? 'true' : 'false';
    modalStopSignalGenerator.hidden = !canStopSignalGenerator || !codeRequired;
    modalStopSignalGenerator.dataset.enabled = canStopSignalGenerator && codeRequired && !codeLocked ? 'true' : 'false';
    document.getElementById('stopSignalGeneratorLabel').textContent = ohaTranslate('Stop signal generator');
    resetAlarmOutputButton.hidden = !canResetAlarmOutput;
    resetAlarmOutputButton.dataset.enabled = canResetAlarmOutput ? 'true' : 'false';
    document.getElementById('resetAlarmOutputLabel').textContent = ohaTranslate('Reset alarm actions');
    resetFalseAlarmButton.hidden = !canResetFalseAlarm || codeRequired;
    resetFalseAlarmButton.dataset.enabled = canResetFalseAlarm ? 'true' : 'false';
    modalResetFalseAlarm.hidden = !canResetFalseAlarm || !codeRequired;
    modalResetFalseAlarm.dataset.enabled = canResetFalseAlarm && codeRequired && !codeLocked ? 'true' : 'false';
    document.getElementById('resetFalseAlarmLabel').textContent = ohaTranslate('Reset false alarm');
    codeHint.hidden = !codeRequired;
    codeHint.textContent = codeRequired
        ? ohaTranslate(codeLocked ? 'Code entry is temporarily locked.' : 'Code required for disarming')
        : '';
    button.dataset.enabled = codeLocked ? 'false' : 'true';
    button.setAttribute('aria-disabled', codeLocked ? 'true' : 'false');
    button.dataset.codeRequired = codeRequired ? 'true' : 'false';
    button.setAttribute('aria-label', disarmCaption);
    label.textContent = disarmCaption;
    document.getElementById('modalDisarmLabel').textContent = disarmCaption;
    document.getElementById('codepadConfirm').setAttribute('aria-label', disarmCaption);
}

function ohaRenderStaticText() {
    document.getElementById('refreshButton').setAttribute('aria-label', ohaTranslate('Refresh'));
    document.getElementById('statusGrid').setAttribute('aria-label', ohaTranslate('System overview'));
    document.getElementById('codepadTitle').textContent = ohaTranslate('Disarm system');
    document.getElementById('codepadHint').textContent = ohaTranslate('Enter the 4 to 8 digit disarm code.');
    document.getElementById('codepadClose').setAttribute('aria-label', ohaTranslate('Cancel code entry'));
    document.getElementById('codepadDelete').setAttribute('aria-label', ohaTranslate('Delete last digit'));
    document.getElementById('codepadClear').setAttribute('aria-label', ohaTranslate('Clear code entry'));
    document.getElementById('codepadConfirm').setAttribute('aria-label', ohaTranslate('Deactivate'));
    document.getElementById('modalDisarmLabel').textContent = ohaTranslate('Deactivate');
    document.getElementById('codepadStopSignalGenerator').setAttribute('aria-label', ohaTranslate('Stop signal generator'));
    document.getElementById('modalStopSignalGeneratorLabel').textContent = ohaTranslate('Stop signal generator');
    document.getElementById('codepadResetFalseAlarm').setAttribute('aria-label', ohaTranslate('Reset false alarm'));
    document.getElementById('modalResetFalseAlarmLabel').textContent = ohaTranslate('Reset false alarm');
    document.getElementById('codepadGrid').setAttribute('aria-label', ohaTranslate('Code pad'));
    document.getElementById('inlineCodepad').setAttribute('aria-label', ohaTranslate('Code pad'));
    document.getElementById('inlineCodepadDelete').setAttribute('aria-label', ohaTranslate('Delete last digit'));
    document.getElementById('inlineCodepadClear').setAttribute('aria-label', ohaTranslate('Clear code entry'));
    document.getElementById('inlineCodepadConfirm').setAttribute('aria-label', ohaTranslate('Deactivate'));
    document.getElementById('inlineCodepadGrid').setAttribute('aria-label', ohaTranslate('Code pad'));
    document.getElementById('clientNameButtonLabel').textContent = ohaTranslate('Operating device');
    document.getElementById('clientSettingsTitle').textContent = ohaTranslate('Name this operating device');
    document.getElementById('clientSettingsDescription').textContent = ohaTranslate('This name is stored only on this device and is sent with actions from this visualization. It does not grant permissions.');
    document.getElementById('clientSettingsClose').setAttribute('aria-label', ohaTranslate('Cancel'));
    document.getElementById('clientNameInputLabel').textContent = ohaTranslate('Device name');
    document.getElementById('clientNameInput').setAttribute('placeholder', ohaTranslate('e.g. Tablet hallway'));
    document.getElementById('clientNameHint').textContent = ohaTranslate('Leave empty to remove the stored name.');
    document.getElementById('clientSettingsCancel').textContent = ohaTranslate('Cancel');
    document.getElementById('clientSettingsSave').textContent = ohaTranslate('Save');
    ohaRenderClientSettings();
}

function ohaRender() {
    if (!ohaState || Number(ohaState.ApiVersion) !== 3) {
        return;
    }

    const selectedState = ohaSelectedState();
    ohaRenderStaticText();
    ohaRenderPartitions(ohaState);
    ohaRenderHero(selectedState);
    ohaRenderSummary(selectedState);
    ohaRenderAlarmMemory(selectedState);
    ohaRenderFaults(selectedState);
    ohaRenderBypasses(selectedState);
    ohaRenderPassage(selectedState);
    ohaRenderSensorManagement(selectedState);
    ohaRenderEventHistory(selectedState);
    ohaRenderDiagnostics(selectedState);
    ohaUpdateOperationsLayout();
    document.getElementById('armingSection').hidden = Boolean(ohaState.MaintenancePaused);
    ohaRenderArming(selectedState);
    if (ohaState.MaintenancePaused) {
        ohaRenderArmTargets(false);
    }
    ohaRenderInlineCodepad(selectedState);
    ohaRenderDisarm(selectedState);
    ohaScheduleCodeLockRefresh(selectedState);
}

// Solid badges and active controls need readable text even for very bright palettes.
function ohaUpdateToolkitContrast() {
    const root = document.documentElement;
    const style = getComputedStyle(root);
    for (const [key, role] of [['error', 'danger'], ['warning', 'warning'], ['violet', 'accent']]) {
        const hex = style.getPropertyValue('--visu-toolkit-' + key).trim();
        const property = '--oha-toolkit-on-' + role;
        if (!/^#[0-9a-f]{6}$/i.test(hex)) {
            root.style.removeProperty(property);
            continue;
        }
        const [r, g, b] = hex.slice(1).match(/../g).map(pair => {
            const v = parseInt(pair, 16) / 255;
            return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
        });
        const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;
        root.style.setProperty(property, luminance > 0.179 ? '#000000' : '#ffffff');
    }
}

async function ohaIPSViewRequest(action, value) {
    if (!ohaIPSViewConfig?.endpoint || !ohaIPSViewConfig?.token) {
        throw new Error('IPSView transport is not configured.');
    }

    const body = new URLSearchParams();
    body.set('token', String(ohaIPSViewConfig.token));
    body.set('action', action);
    body.set('value', JSON.stringify(value));
    body.set('clientName', ohaClientName);
    if (action === 'GetState' && typeof ohaIPSViewConfig.paletteVersion === 'string') {
        body.set('paletteVersion', ohaIPSViewConfig.paletteVersion);
    }

    ohaIPSViewPendingRequests += 1;
    try {
        const response = await fetch(String(ohaIPSViewConfig.endpoint), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: body.toString(),
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const payload = await response.json();
        if (!response.ok || payload?.Error) {
            throw new Error(payload?.Error || `HTTP ${response.status}`);
        }

        if (action === 'GetState' && ohaIsControlStatePayload(payload)
            && typeof payload.PaletteStyle === 'string' && typeof payload.PaletteVersion === 'string') {
            document.getElementById('oha-ipsview-style').textContent = payload.PaletteStyle;
            ohaIPSViewConfig.paletteVersion = payload.PaletteVersion;
            ohaUpdateToolkitContrast();
        }
        handleMessage(payload);
        return payload;
    } finally {
        ohaIPSViewPendingRequests = Math.max(0, ohaIPSViewPendingRequests - 1);
    }
}

function ohaNativeActionEnvelope(value) {
    return JSON.stringify({
        Transport: 'openhomealarm-visualization',
        Version: 1,
        Value: value,
        ClientName: ohaClientName
    });
}

function ohaHandleTransportError(ident, error) {
    console.error('OpenHomeAlarm IPSView request failed:', error);
    if (ident !== 'DisarmWithCode') {
        return;
    }

    ohaClearCodeRequestTimer();
    ohaCodeBusy = false;
    ohaSetCodeError(ohaTranslate('No response from the alarm system. Please try again.'));
    ohaUpdateCodepad();
}

function ohaRequestAction(ident, value) {
    if (ohaState?.MaintenancePaused && !['RefreshVisualization', 'ExportEventHistory', 'ExportDiagnostics'].includes(ident)) {
        return;
    }
    if (typeof requestAction === 'function') {
        requestAction(ident, ohaNativeActionEnvelope(value));
        return;
    }

    if (ohaIPSViewConfig) {
        void ohaIPSViewRequest(ident === 'RefreshVisualization' ? 'GetState' : ident, value)
            .catch((error) => ohaHandleTransportError(ident, error));
    }
}

function ohaIPSViewPollInterval() {
    if (document.visibilityState === 'hidden') {
        return Math.max(5000, Number(ohaIPSViewConfig?.hiddenPollInterval) || 15000);
    }

    const selectedState = ohaSelectedState();
    const stateName = selectedState?.State?.Name ?? '';
    if (stateName === 'exit_delay' || stateName === 'entry_delay' || ohaCodeProtectionLocked(selectedState)) {
        return Math.max(500, Number(ohaIPSViewConfig?.activePollInterval) || 1000);
    }

    return Math.max(1000, Number(ohaIPSViewConfig?.pollInterval) || 3000);
}

function ohaScheduleIPSViewPoll(delay = null) {
    if (!ohaIPSViewConfig) {
        return;
    }

    if (ohaIPSViewPollTimer !== null) {
        window.clearTimeout(ohaIPSViewPollTimer);
    }
    ohaIPSViewPollTimer = window.setTimeout(ohaPollIPSViewState, delay ?? ohaIPSViewPollInterval());
}

async function ohaPollIPSViewState() {
    ohaIPSViewPollTimer = null;
    if (ohaIPSViewPendingRequests > 0) {
        ohaScheduleIPSViewPoll(500);
        return;
    }

    try {
        await ohaIPSViewRequest('GetState', null);
    } catch (error) {
        console.error('OpenHomeAlarm IPSView refresh failed:', error);
    } finally {
        ohaScheduleIPSViewPoll();
    }
}

function ohaHandleModeButton(button) {
    if (!(button instanceof HTMLElement)) {
        return;
    }

    if (button.dataset.canArm === 'true') {
        ohaRequestPartitionAction('ArmPartition', button.dataset.mode ?? '');
        return;
    }

    if (ohaSelectedState()?.State?.Name !== 'disarmed') {
        const hint = document.getElementById('armingHint');
        if (hint) {
            hint.textContent = ohaTranslate('Deactivate first to change mode');
        }
    }
}

function ohaInlineCodepadVisible() {
    const inlineCodepad = document.getElementById('inlineCodepad');
    return inlineCodepad !== null && window.getComputedStyle(inlineCodepad).display !== 'none';
}

function ohaFocusInlineCodepad() {
    if (!ohaCodeInputAllowed() || !ohaInlineCodepadVisible()) {
        return false;
    }

    document.querySelector('#inlineCodepad [data-code-digit="1"]')?.focus();
    return true;
}

function ohaHandleDisarmButton() {
    const selectedState = ohaSelectedState();
    if (!ohaCanDisarm(selectedState) || ohaCodeProtectionLocked(selectedState)) {
        return;
    }

    if (selectedState?.Capabilities?.CodeRequired) {
        ohaCodeAction = 'DisarmPartitionWithCode';
        if (!ohaFocusInlineCodepad()) {
            ohaOpenCodepad();
        }
        return;
    }

    ohaRequestPartitionAction('DisarmPartition');
}

function ohaHandleFalseAlarmReset() {
    const selectedState = ohaSelectedState();
    if (selectedState?.Capabilities?.CodeRequired) {
        ohaCodeAction = 'ResetFalseAlarmPartitionWithCode';
        if (!ohaFocusInlineCodepad()) {
            ohaOpenCodepad();
        }
        return;
    }

    ohaRequestPartitionAction('ResetFalseAlarmPartition');
}

function ohaClearCodeRequestTimer() {
    if (ohaCodeRequestTimer !== null) {
        window.clearTimeout(ohaCodeRequestTimer);
        ohaCodeRequestTimer = null;
    }
}

function ohaClearCodeLockTimer() {
    if (ohaCodeLockTimer !== null) {
        window.clearTimeout(ohaCodeLockTimer);
        ohaCodeLockTimer = null;
    }
}

function ohaScheduleCodeLockRefresh(state) {
    ohaClearCodeLockTimer();
    if (!ohaCodeProtectionLocked(state)) {
        return;
    }

    const remaining = Math.max(0, Number(state.CodeProtection?.LockoutRemaining) || 0);
    ohaCodeLockTimer = window.setTimeout(() => {
        ohaCodeLockTimer = null;
        ohaRequestAction('RefreshVisualization', true);
    }, Math.max(250, (remaining + 1) * 1000));
}

function ohaSetCodeError(message) {
    for (const error of document.querySelectorAll('[data-code-error]')) {
        error.hidden = message === '';
        error.textContent = message;
    }
}

function ohaUpdateCodepad() {
    const inputAllowed = ohaCodeInputAllowed();

    for (const display of document.querySelectorAll('[data-code-display]')) {
        const digits = display.querySelectorAll('.oha-code-dot');
        digits.forEach((dot, index) => {
            dot.dataset.filled = index < ohaCodeBuffer.length ? 'true' : 'false';
        });
        display.setAttribute(
            'aria-label',
            `${ohaTranslate('Code entry')}: ${ohaCodeBuffer.length} ${ohaTranslate('digits entered')}`
        );
    }

    const confirmEnabled = inputAllowed && !ohaCodeBusy && ohaCodeBuffer.length >= 4 && ohaCodeBuffer.length <= 8;
    for (const button of document.querySelectorAll('[data-code-confirm]')) {
        button.dataset.enabled = confirmEnabled ? 'true' : 'false';
        button.setAttribute('aria-disabled', confirmEnabled ? 'false' : 'true');
    }

    const editEnabled = inputAllowed && !ohaCodeBusy && ohaCodeBuffer.length > 0;
    for (const button of document.querySelectorAll('[data-code-delete], [data-code-clear]')) {
        button.dataset.enabled = editEnabled ? 'true' : 'false';
        button.setAttribute('aria-disabled', editEnabled ? 'false' : 'true');
    }

    const digitEnabled = inputAllowed && !ohaCodeBusy && ohaCodeBuffer.length < 8;
    for (const button of document.querySelectorAll('[data-code-digit]')) {
        button.dataset.enabled = digitEnabled ? 'true' : 'false';
        button.setAttribute('aria-disabled', digitEnabled ? 'false' : 'true');
    }
}

function ohaResetCodeEntry() {
    ohaClearCodeRequestTimer();
    ohaCodeBuffer = '';
    ohaCodeBusy = false;
    ohaSetCodeError('');
    ohaUpdateCodepad();
}

function ohaRenderClientSettings() {
    const button = document.getElementById('clientNameButton');
    const tileButton = document.getElementById('clientNameTileButton');
    button.hidden = !ohaIPSViewConfig;
    tileButton.hidden = Boolean(ohaIPSViewConfig);
    const value = ohaClientName === '' ? ohaTranslate('Not named') : ohaClientName;
    const description = `${ohaTranslate('Operating device')}: ${value}`;
    document.getElementById('clientNameButtonValue').textContent = value;
    button.setAttribute('aria-label', description);
    button.setAttribute('title', description);
    tileButton.setAttribute('aria-label', description);
    tileButton.setAttribute('title', description);
}

function ohaOpenClientSettings() {
    ohaCloseCodepad();
    const overlay = document.getElementById('clientSettingsOverlay');
    const input = document.getElementById('clientNameInput');
    const error = document.getElementById('clientNameError');
    input.value = ohaClientName;
    error.hidden = true;
    error.textContent = '';
    overlay.hidden = false;
    document.body.classList.add('oha-modal-open');
    window.requestAnimationFrame(() => {
        input.focus();
        input.select();
    });
}

function ohaCloseClientSettings() {
    document.getElementById('clientSettingsOverlay').hidden = true;
    document.body.classList.remove('oha-modal-open');
}

function ohaSaveClientSettings() {
    const input = document.getElementById('clientNameInput');
    const error = document.getElementById('clientNameError');
    if (!ohaStoreClientName(input.value)) {
        error.textContent = ohaTranslate('The name could not be stored on this device.');
        error.hidden = false;
        return;
    }

    ohaRenderClientSettings();
    ohaCloseClientSettings();
}

function ohaOpenCodepad(action = 'DisarmPartitionWithCode') {
    if (!ohaCodeInputAllowed()) {
        return;
    }

    ohaCloseClientSettings();
    const overlay = document.getElementById('codepadOverlay');
    ohaCodeAction = action;
    ohaResetCodeEntry();
    overlay.hidden = false;
    document.body.classList.add('oha-modal-open');

    window.requestAnimationFrame(() => {
        document.querySelector('#codepadOverlay [data-code-digit="1"]')?.focus();
    });
}

function ohaCloseCodepad() {
    const overlay = document.getElementById('codepadOverlay');
    if (overlay) {
        overlay.hidden = true;
    }
    document.body.classList.remove('oha-modal-open');
    ohaResetCodeEntry();
}

function ohaAppendCodeDigit(digit) {
    if (!ohaCodeInputAllowed() || ohaCodeBusy || !/^[0-9]$/.test(digit) || ohaCodeBuffer.length >= 8) {
        return;
    }

    ohaCodeBuffer += digit;
    ohaSetCodeError('');
    ohaUpdateCodepad();
}

function ohaDeleteCodeDigit() {
    if (!ohaCodeInputAllowed() || ohaCodeBusy || ohaCodeBuffer.length === 0) {
        return;
    }

    ohaCodeBuffer = ohaCodeBuffer.slice(0, -1);
    ohaSetCodeError('');
    ohaUpdateCodepad();
}

function ohaClearCodeEntry() {
    if (!ohaCodeInputAllowed() || ohaCodeBusy || ohaCodeBuffer.length === 0) {
        return;
    }

    ohaCodeBuffer = '';
    ohaSetCodeError('');
    ohaUpdateCodepad();
}

function ohaSubmitCode(requestedAction = null) {
    if (!ohaCodeInputAllowed() || ohaCodeBusy || ohaCodeBuffer.length < 4 || ohaCodeBuffer.length > 8) {
        return;
    }

    const codeAction = requestedAction || ohaCodeAction;
    const code = ohaCodeBuffer;
    ohaCodeBuffer = '';
    ohaCodeBusy = true;
    ohaSetCodeError('');
    ohaUpdateCodepad();
    if (codeAction === 'DisarmPartitionWithCode') {
        ohaRequestPartitionAction('DisarmPartitionWithCode', code);
    } else if (codeAction === 'StopSignalGeneratorWithCode') {
        ohaRequestAction('StopSignalGeneratorWithCode', code);
    } else {
        ohaRequestPartitionAction(codeAction, code);
    }

    ohaClearCodeRequestTimer();
    ohaCodeRequestTimer = window.setTimeout(() => {
        ohaCodeRequestTimer = null;
        if (ohaCodeBusy) {
            ohaCodeBusy = false;
            ohaSetCodeError(ohaTranslate('No response from the alarm system. Please try again.'));
            ohaUpdateCodepad();
        }
    }, 5000);
}

function ohaHandleInteraction(interaction) {
    if (!interaction) {
        return;
    }

    if (interaction.Type === 'event_history_export') {
        ohaDownloadEventHistory(interaction);
        return;
    }
    if (interaction.Type === 'diagnostics_export') {
        ohaDownloadDiagnostics(interaction);
        return;
    }

    if (interaction.Type !== 'disarm_code') {
        return;
    }

    ohaClearCodeRequestTimer();
    ohaCodeBusy = false;
    ohaCodeBuffer = '';

    if (interaction.Success === false) {
        ohaSetCodeError(ohaTranslate(
            interaction.Reason === 'locked'
                ? 'Code entry is temporarily locked.'
                : 'Code not accepted. Please try again.'
        ));
    } else {
        ohaSetCodeError('');
    }
    ohaUpdateCodepad();
}

function ohaDownloadEventHistory(interaction) {
    ohaDownloadData(interaction, 'openhomealarm-events');
}

function ohaDownloadDiagnostics(interaction) {
    ohaDownloadData(interaction, 'openhomealarm-diagnostics');
}

function ohaDownloadData(interaction, fallbackBase) {
    const format = interaction?.Format === 'csv' ? 'csv' : 'json';
    const fallbackFilename = `${fallbackBase}.${format}`;
    const filename = typeof interaction?.Filename === 'string'
        && /^[a-z0-9._-]+$/i.test(interaction.Filename)
        ? interaction.Filename
        : fallbackFilename;
    let content = typeof interaction?.Content === 'string' ? interaction.Content : '';
    let mimeType = 'application/json;charset=utf-8';

    if (format === 'csv') {
        content = `\uFEFF${content}`;
        mimeType = 'text/csv;charset=utf-8';
    } else {
        try {
            content = JSON.stringify(JSON.parse(content), null, 2);
        } catch (_error) {
            return;
        }
    }

    const blob = new Blob([content], { type: mimeType });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.hidden = true;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 0);
}

function ohaFindInteractiveControl(event) {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
        return null;
    }

    return target.closest(
        '[data-code-digit], [data-code-delete], [data-code-clear], [data-code-confirm], '
        + '[data-partition-id], [data-arm-target-id], [data-delivery-switch], [data-bypass-switch], [data-action="arm"], [data-operation], '
        + '#disarmButton, #refreshButton, #codepadClose, #clientNameButton, #clientNameTileButton, #clientSettingsClose, #clientSettingsCancel, #clientSettingsSave'
    );
}

function ohaActivateCodeControl(control) {
    if (!(control instanceof HTMLElement)) {
        return;
    }

    if (control.matches('[data-code-digit]')) {
        ohaAppendCodeDigit(control.getAttribute('data-code-digit') ?? '');
        return;
    }

    if (control.matches('[data-code-delete]')) {
        ohaDeleteCodeDigit();
        return;
    }

    if (control.matches('[data-code-clear]')) {
        ohaClearCodeEntry();
        return;
    }

    if (control.matches('[data-code-confirm]')) {
        ohaSubmitCode(control.dataset.codeAction ?? null);
    }
}

function ohaHandleInteractiveClick(event) {
    const control = ohaFindInteractiveControl(event);
    if (!control) {
        return;
    }

    // Use the normal click event as the single source of truth. Symcon's tile
    // surface can suppress pointer events while still delivering click events.
    // Handling the click in the document capture phase makes every control work
    // before a parent tile handler can consume the event.
    event.preventDefault();

    if (control.matches('[data-code-digit], [data-code-delete], [data-code-clear], [data-code-confirm]')) {
        ohaActivateCodeControl(control);
        return;
    }

    if (control.matches('[data-action="arm"]')) {
        ohaHandleModeButton(control);
        return;
    }

    if (control.matches('[data-delivery-switch]')) {
        const state = ohaSelectedState();
        if (state?.State?.Name === 'disarmed') {
            const nextSilent = control.getAttribute('aria-checked') !== 'true';
            const delivery = document.getElementById('armDelivery');
            delivery.dataset.selection = nextSilent === Boolean(state.SilentByDefault)
                ? 'default'
                : (nextSilent ? 'silent' : 'normal');
            ohaRenderArming(state);
        }
        return;
    }

    if (control.matches('[data-bypass-switch]')) {
        const state = ohaSelectedState();
        if (state?.State?.Name === 'disarmed') {
            const bypass = document.getElementById('armBypass');
            bypass.dataset.enabled = bypass.dataset.enabled === 'true' ? 'false' : 'true';
            ohaRenderArming(state);
        }
        return;
    }

    if (control.matches('[data-arm-target-id]')) {
        if (!ohaArmTargetStates().every((target) => target.State?.Name === 'disarmed')) {
            return;
        }
        const partitionID = control.dataset.armTargetId ?? '';
        const defaultID = ohaState?.DefaultPartition ?? '';
        if (partitionID === defaultID) {
            ohaArmPartitionIDs = [defaultID];
        } else {
            let selected = ohaResolvedArmPartitionIDs().filter((id) => id !== defaultID);
            selected = selected.includes(partitionID)
                ? selected.filter((id) => id !== partitionID)
                : [...selected, partitionID];
            ohaArmPartitionIDs = selected.length > 0 ? selected : [partitionID];
        }
        ohaArmTargetSelectionExplicit = true;
        ohaRender();
        return;
    }

    if (control.matches('[data-partition-id]')) {
        ohaSelectedPartitionID = control.dataset.partitionId ?? '';
        ohaStoreSelectedPartitionID(ohaSelectedPartitionID);
        if (!ohaArmTargetSelectionExplicit) {
            ohaArmPartitionIDs = ohaSelectedPartitionID ? [ohaSelectedPartitionID] : [];
        }
        ohaCloseCodepad();
        ohaRender();
        return;
    }

    if (control.matches('[data-operation]')) {
        if (control.dataset.enabled !== 'true') {
            return;
        }
        const action = control.dataset.operation ?? '';
        if (action === 'ExportEventHistory' || action === 'ExportDiagnostics') {
            ohaRequestAction(action, control.dataset.format ?? '');
            return;
        }
        if (action === 'ClearAlarmMemory') {
            ohaRequestPartitionAction('ClearAlarmMemoryPartition');
        } else if (action === 'StopSignalGenerator') {
            ohaRequestAction('StopSignalGenerator', true);
        } else if (action === 'ResetAlarmOutput') {
            ohaRequestPartitionAction('ResetAlarmOutputPartition');
        } else if (action === 'ResetFalseAlarm') {
            ohaHandleFalseAlarmReset();
        } else if (action === 'ClearSensorBypasses') {
            ohaRequestPartitionAction('ClearSensorBypassesPartition');
        } else {
            ohaRequestAction(action, control.dataset.operationValue ?? true);
        }
        return;
    }

    if (control.id === 'disarmButton') {
        ohaHandleDisarmButton();
        return;
    }

    if (control.id === 'refreshButton') {
        ohaRequestAction('RefreshVisualization', true);
        return;
    }

    if (control.id === 'clientNameButton' || control.id === 'clientNameTileButton') {
        ohaOpenClientSettings();
        return;
    }

    if (control.id === 'clientSettingsSave') {
        ohaSaveClientSettings();
        return;
    }

    if (control.id === 'clientSettingsClose' || control.id === 'clientSettingsCancel') {
        ohaCloseClientSettings();
        return;
    }

    if (control.id === 'codepadClose') {
        ohaCloseCodepad();
        return;
    }
}

function ohaBindInteractions() {
    document.addEventListener('click', ohaHandleInteractiveClick, true);
}

function ohaIsControlStatePayload(state) {
    return Boolean(
        state
        && typeof state === 'object'
        && Number(state.ApiVersion) === 3
        && typeof state.State?.Name === 'string'
        && typeof state.Mode?.Name === 'string'
        && state.Capabilities
        && typeof state.Capabilities === 'object'
        && typeof state.Capabilities.CodeRequired === 'boolean'
        && state.Modes
        && typeof state.Modes === 'object'
    );
}

function handleMessage(data) {
    let nextState = data;
    if (typeof data === 'string') {
        try {
            nextState = JSON.parse(data);
        } catch (_error) {
            return;
        }
    }

    // Keep the last complete control state until a new complete control-state
    // payload arrives. HTML-SDK can deliver unrelated/partial messages; replacing
    // ohaState with those would leave the rendered armed view visible while all
    // controls reject input until another full state update arrives.
    if (!ohaIsControlStatePayload(nextState)) {
        return;
    }

    const previousStateName = ohaSelectedState(ohaState)?.State?.Name ?? null;
    ohaState = nextState;
    const nextStateName = ohaSelectedState(nextState)?.State?.Name ?? null;

    if (nextStateName === 'disarmed' && previousStateName !== 'disarmed') {
        ohaResetCodeEntry();
    }

    ohaRender();
    ohaHandleInteraction(nextState?.Interaction);
}

document.getElementById('codepadOverlay').addEventListener('click', (event) => {
    if (event.target === event.currentTarget && !ohaCodeBusy) {
        ohaCloseCodepad();
    }
});

document.getElementById('clientSettingsOverlay').addEventListener('click', (event) => {
    if (event.target === event.currentTarget) {
        ohaCloseClientSettings();
    }
});

document.addEventListener('keydown', (event) => {
    const clientSettingsOverlay = document.getElementById('clientSettingsOverlay');
    if (!clientSettingsOverlay.hidden) {
        if (event.key === 'Escape') {
            event.preventDefault();
            ohaCloseClientSettings();
        } else if (event.key === 'Enter' && event.target === document.getElementById('clientNameInput')) {
            event.preventDefault();
            ohaSaveClientSettings();
        }
        return;
    }

    const overlay = document.getElementById('codepadOverlay');
    const inlineCodepad = document.getElementById('inlineCodepad');
    const overlayOpen = !overlay.hidden;
    const inlineFocused = inlineCodepad.contains(document.activeElement);

    if ((!overlayOpen && !inlineFocused) || !ohaCodeInputAllowed()) {
        return;
    }

    if (/^[0-9]$/.test(event.key)) {
        event.preventDefault();
        ohaAppendCodeDigit(event.key);
        return;
    }

    if (event.key === 'Backspace') {
        event.preventDefault();
        ohaDeleteCodeDigit();
        return;
    }

    if (event.key === 'Enter') {
        event.preventDefault();
        ohaSubmitCode();
        return;
    }

    if (event.key === 'Escape' && !ohaCodeBusy) {
        event.preventDefault();
        if (overlayOpen) {
            ohaCloseCodepad();
        } else {
            ohaResetCodeEntry();
        }
    }
});

const ohaDesktopCodepadQuery = window.matchMedia('(min-width: 900px)');
if (typeof ohaDesktopCodepadQuery.addEventListener === 'function') {
    ohaDesktopCodepadQuery.addEventListener('change', (event) => {
        if (event.matches && !document.getElementById('codepadOverlay').hidden) {
            ohaCloseCodepad();
        }
    });
}

window.addEventListener('resize', ohaSchedulePartitionNavHeight, { passive: true });
document.addEventListener('DOMContentLoaded', ohaUpdateToolkitContrast);
window.addEventListener('visu-toolkit-colors', ohaUpdateToolkitContrast);
if (document.fonts?.ready) {
    document.fonts.ready.then(ohaSchedulePartitionNavHeight);
}

document.addEventListener('visibilitychange', ohaRefreshVisibleCountdown);
window.addEventListener('focus', ohaRefreshVisibleCountdown);

if (ohaIPSViewConfig) {
    document.addEventListener('visibilitychange', () => ohaScheduleIPSViewPoll(100));
    window.addEventListener('focus', () => ohaScheduleIPSViewPoll(100));
}

ohaBindInteractions();
ohaRender();
ohaScheduleIPSViewPoll(250);
