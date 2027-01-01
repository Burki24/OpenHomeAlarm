<?php

declare(strict_types=1);

require_once __DIR__ . '/symcon-runtime.php';

function assertVisualization(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$module = file_get_contents($root . '/OpenHomeAlarm/module.php');
$html = file_get_contents($root . '/OpenHomeAlarm/visualization/index.html');
$css = file_get_contents($root . '/OpenHomeAlarm/visualization/style.css');
$javascript = file_get_contents($root . '/OpenHomeAlarm/visualization/app.js');
$configurationForm = file_get_contents($root . '/OpenHomeAlarm/form.json');
$adapter = file_get_contents($root . '/libs/AlarmVisualizationAdapter.php');
$locale = json_decode(
    (string) file_get_contents($root . '/OpenHomeAlarm/locale.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);

assertVisualization(is_string($module), 'module.php must be readable.');
assertVisualization(is_string($adapter), 'AlarmVisualizationAdapter.php must be readable.');
assertVisualization(is_string($html) && $html !== '', 'Visualization HTML must be present.');
assertVisualization(is_string($css) && $css !== '', 'Visualization CSS must be present.');
assertVisualization(is_string($javascript) && $javascript !== '', 'Visualization JavaScript must be present.');

assertVisualization(
    str_contains($module, "require_once __DIR__ . '/../libs/helper/VisualizationAssetHelper.php';"),
    'VisualizationAssetHelper must be required.'
);
assertVisualization(
    str_contains($module, "require_once __DIR__ . '/../libs/helper/IPSViewHTMLPageHelper.php';")
        && str_contains($module, 'use \\Burki24\\SymconModuleHelper\\IPSViewHTMLPageHelper;')
        && str_contains($module, '$this->RenderVisualizationHTMLPage($ipsView, ['),
    'Native and IPSView documents must use the shared HTML page helper.'
);
assertVisualization(
    str_contains($module, "require_once __DIR__ . '/../libs/helper/VisualizationThemeConfigurationHelper.php';")
        && str_contains($module, 'use \\Burki24\\SymconModuleHelper\\VisualizationThemeConfigurationHelper;')
        && str_contains($module, '$this->RegisterVisualizationThemeProperties();')
        && str_contains($module, '$this->InsertVisualizationDesigners(')
        && str_contains($module, '$this->VisualizationThemeCSS()'),
    'The visualization must use the configurable shared Symcon theme helper.'
);
assertVisualization(
    str_contains($module, 'use \\Burki24\\SymconModuleHelper\\VisualizationAssetHelper;'),
    'VisualizationAssetHelper trait must be used.'
);
assertVisualization(
    str_contains($module, '$this->SetVisualizationType(1);'),
    'HTML-SDK visualization must be enabled.'
);
assertVisualization(
    str_contains($module, 'public function GetVisualizationTile(): string'),
    'GetVisualizationTile must be implemented.'
);
assertVisualization(
    str_contains($module, 'public function RequestAction(string $Ident, mixed $Value): void'),
    'Visualization RequestAction gateway must be implemented.'
);
assertVisualization(
    str_contains($module, '$this->UpdateVisualizationValue($this->GetControlState());'),
    'Live control-state updates must send the JSON control state as a scalar string.'
);
assertVisualization(
    !str_contains($module, '$this->UpdateVisualizationValue($state);'),
    'UpdateVisualizationValue must not receive a decoded PHP array.'
);

foreach ([
    '{{HTML_LANGUAGE}}',
    '{{HTML_CLASSES}}',
    '{{VIEWPORT_CONTENT}}',
    '{{ROOT_FONT_SIZE}}',
    '{{VISUALIZATION_THEME}}',
    '{{MODULE_STYLE}}',
    '{{IPSVIEW_STYLE}}',
    '{{BOOTSTRAP_JSON}}',
    '{{MODULE_SCRIPT}}'
] as $placeholder) {
    assertVisualization(
        str_contains($html, $placeholder),
        'HTML must contain the shared page placeholder ' . $placeholder . '.'
    );
}
assertVisualization(
    str_contains($html, 'window.SYMC_VISUALIZATION = {{BOOTSTRAP_JSON}};')
        && !str_contains($html, 'window.OHA_INITIAL_STATE')
        && !str_contains($html, 'window.OHA_IPSVIEW')
        && !str_contains($html, 'window.OHA_TRANSLATIONS'),
    'The template must use the shared visualization bootstrap only.'
);
assertVisualization(
    str_contains($javascript, 'const ohaVisualization = window.SYMC_VISUALIZATION')
        && str_contains($javascript, 'const ohaOptions = ohaVisualization.options')
        && str_contains($javascript, 'let ohaState = ohaVisualization.state ?? null;'),
    'The application must initialize from the shared visualization bootstrap.'
);
assertVisualization(
    str_contains($module, "private const PROPERTY_SHOW_EVENT_HISTORY = 'ShowEventHistory';")
        && str_contains($module, "private const PROPERTY_SHOW_DIAGNOSTICS = 'ShowDiagnostics';")
        && str_contains($module, "private const PROPERTY_SHOW_ALARM_RESPONSE_SELECTION = 'ShowAlarmResponseSelection';")
        && str_contains($module, "private const PROPERTY_SHOW_AUTOMATIC_BYPASS_SELECTION = 'ShowAutomaticBypassSelection';")
        && str_contains($module, "'showEventHistory'")
        && str_contains($module, "'showDiagnostics'")
        && str_contains($module, "'showAlarmResponseSelection'")
        && str_contains($module, "'showAutomaticBypassSelection'"),
    'Dashboard visibility settings must be registered and delivered to both visualization variants.'
);
assertVisualization(str_contains($javascript, 'function handleMessage(data)'), 'HTML-SDK handleMessage must be implemented.');
assertVisualization(
    substr_count($javascript, 'Number(') >= 2
        && str_contains($javascript, 'Number(ohaState.ApiVersion) !== 3')
        && str_contains($javascript, 'Number(state.ApiVersion) === 3')
        && !str_contains($javascript, 'ApiVersion) === 1')
        && !str_contains($javascript, 'ApiVersion) !== 1'),
    'Native and IPSView rendering must accept the passage-aware control API version 3.'
);
assertVisualization(
    !str_contains($javascript, '.innerHTML ='),
    'Visualization state must be rendered without assigning HTML strings.'
);
assertVisualization(
    str_contains($html, 'id="passagePanel"')
    && str_contains($javascript, 'function ohaRenderPassage(state)')
    && str_contains($javascript, 'ohaRenderPassage(selectedState);'),
    'Tile and IPSView must visibly identify an active temporary passage release.'
);
assertVisualization(str_contains($javascript, "ohaRequestPartitionAction('ArmPartition'"), 'Visualization must arm the selected partition through RequestAction.');
assertVisualization(str_contains($javascript, "ohaRequestPartitionAction('DisarmPartition'"), 'Visualization must disarm the selected partition through RequestAction.');
assertVisualization(
    str_contains($html, 'class="oha-arm-delivery"')
        && str_contains($html, 'data-delivery-switch')
        && str_contains($html, 'role="switch"')
        && !str_contains($html, '<select id="armDeliveryMode"'),
    'Alarm response must use a clickable switch instead of a native select in both embedded views.'
);
assertVisualization(
    str_contains($html, 'id="armBypass"')
        && str_contains($html, 'data-bypass-switch')
        && str_contains($javascript, 'payload.BypassActiveSensors')
        && str_contains($javascript, 'modeBlockers.every((blocker) => blocker.Bypassable === true)')
        && str_contains($module, '$Value[\'BypassActiveSensors\']'),
    'Tile and IPSView must offer one-time automatic bypass only through the validated backend option.'
);
assertVisualization(
    str_contains($html, 'id="armTargets"')
        && !str_contains($html, 'id="armTargetList"')
        && str_contains($javascript, 'function ohaResolvedArmPartitionIDs()')
        && !str_contains($javascript, 'ohaPartitionList(')
        && str_contains($javascript, 'ohaAvailablePartitions(ohaState)')
        && str_contains($javascript, "const control = document.createElement('div');")
        && str_contains($javascript, "targetToggle.className = 'oha-partition-target-toggle';")
        && str_contains($javascript, 'targetToggle.dataset.armTargetId = partition.ID;')
        && str_contains($javascript, 'control.append(button, targetToggle);')
        && str_contains($javascript, 'payload.PartitionID = targetIDs[0];')
        && str_contains($javascript, 'if (!targetIDs.includes(partitionID))')
        && str_contains($javascript, 'ohaSelectedPartitionID = targetIDs[0];')
        && str_contains($javascript, "action = 'ArmPartitions'")
        && str_contains($module, "case 'ArmPartitions':"),
    'Tile and IPSView must arm the exact selected targets and follow a participating area for its countdown.'
);
assertVisualization(
    preg_match('/<nav[^>]+id="partitionNav"[\s\S]*?id="partitionTabs"[\s\S]*?id="armTargets"[\s\S]*?<\/nav>\s*<section[^>]+id="armingSection"/', $html) === 1,
    'The multi-area arming selector must sit directly below the area tabs inside the framed area selector.'
);
assertVisualization(
    str_contains($javascript, 'function ohaRenderArmTargets(canSelectTargets)')
        && str_contains($javascript, 'targetPanel.hidden = partitions.length < 3 || !canSelectTargets;')
        && str_contains($javascript, "document.querySelectorAll('[data-arm-target-id]')")
        && str_contains($javascript, 'toggle.hidden = targetPanel.hidden;')
        && str_contains($javascript, 'ohaRenderArmTargets(isDisarmed);'),
    'Integrated multi-area selectors must only be visible while all selected target areas are disarmed.'
);
assertVisualization(
    str_contains($javascript, 'const ready = modeStates.length > 0 && modeStates.every((modeState) => modeState.Ready);')
        && str_contains($javascript, 'Ready: ready,')
        && !str_contains($javascript, 'Ready: canArm,'),
    'An active area must retain its real readiness instead of being shown as not ready only because re-arming is unavailable.'
);
assertVisualization(
    preg_match('/<div class="oha-arming-controls">\s*<div class="oha-section-heading oha-section-heading-compact">[\s\S]*?<div class="oha-arm-delivery"[\s\S]*?<div class="oha-mode-grid">/', $html) === 1
        && str_contains($css, '.oha-arming-controls {')
        && str_contains($css, 'html.oha-ipsview .oha-arming-controls {'),
    'Arming heading, alarm response and mode cards must share one styled control group in tile and IPSView.'
);
assertVisualization(
    preg_match('/<div class="oha-arm-options">[\s\S]*?id="armDelivery"[\s\S]*?id="armBypass"[\s\S]*?<\/div>\s*<div class="oha-mode-grid">/', $html) === 1
        && preg_match('/\.oha-arm-options \{[^}]*grid-template-columns: repeat\(auto-fit, minmax\(min\(320px, 100%\), 1fr\)\);/s', $css) === 1
        && preg_match('/\.oha-arm-delivery \{[^}]*display: grid;[^}]*grid-template-columns: minmax\(0, 1fr\) auto;/s', $css) === 1
        && preg_match('/\.oha-arm-delivery \{[^}]*flex-wrap:/s', $css) !== 1,
    'Alarm response and optional sensor bypass must share a responsive row while keeping every switch aligned at the right edge.'
);
assertVisualization(
    str_contains($javascript, "control.matches('[data-delivery-switch]')")
        && str_contains($javascript, 'delivery.dataset.selection')
        && str_contains($javascript, "control.getAttribute('aria-checked') !== 'true'")
        && str_contains($javascript, 'nextSilent === Boolean(state.SilentByDefault)')
        && str_contains($javascript, "deliverySwitch.setAttribute('aria-checked', selectedSilent ? 'true' : 'false')")
        && str_contains($javascript, "payload.Silent = selection === 'silent'"),
    'The silent-alarm switch must toggle, return to area default and pass the selected response into the arming payload.'
);
assertVisualization(
    str_contains($css, 'html.oha-ipsview .oha-arm-delivery')
        && str_contains($css, '.oha-delivery-switch[aria-checked="true"]'),
    'IPSView and tile switches must use the shared panel and active-control design.'
);
assertVisualization(
    str_contains($javascript, 'JSON.stringify(payload)')
        && str_contains($javascript, 'PartitionID: partitionID, Value: value'),
    'Partition visualization commands must cross the native RequestAction boundary as scalar JSON strings.'
);
assertVisualization(
    str_contains($html, 'id="partitionNav"')
        && str_contains($javascript, 'function ohaRenderPartitions(state)')
        && str_contains($javascript, '[data-partition-id], [data-arm-target-id], [data-delivery-switch]')
        && str_contains($javascript, "ohaRequestPartitionAction('ArmPartition'")
        && str_contains($javascript, "ohaRequestPartitionAction('DisarmPartition'")
        && str_contains($module, "case 'ArmPartition':")
        && str_contains($module, "case 'DisarmPartition':"),
    'Native and IPSView controls must keep one explicit display area while allowing an explicit arming subset.'
);
assertVisualization(
    str_contains($javascript, 'button.dataset.state = stateName;')
        && str_contains($javascript, "button.dataset.fault = hasFault ? 'true' : 'false';")
        && str_contains($javascript, "button.dataset.alarmMemory = hasAlarmMemory ? 'true' : 'false';")
        && str_contains($javascript, "button.setAttribute('aria-label', statusDescription.join(', '));")
        && str_contains($javascript, 'stateIcon.className = `fa-light ${ohaStateIcon(stateName)}`;')
        && str_contains($javascript, "faultIcon.className = 'fa-light fa-triangle-exclamation';")
        && str_contains($javascript, "memoryIcon.className = 'fa-light fa-bell';")
        && str_contains($css, '.oha-partition-tab[data-state="armed"]')
        && str_contains($css, '.oha-partition-tab[data-state="alarm"]')
        && str_contains($css, '.oha-partition-badge-fault')
        && str_contains($css, '.oha-partition-badge-memory'),
    'Partition tabs must expose armed, delay, alarm, fault and alarm-memory states without relying on color alone.'
);
assertVisualization(
    str_contains($css, '.oha-partition-control {')
        && str_contains($css, '.oha-partition-control[data-active="true"]')
        && str_contains($css, '.oha-partition-target-toggle[aria-pressed="true"]')
        && str_contains($css, '.oha-arm-target-legend {'),
    'Each area pill must distinguish the displayed area from its independent shared-arming selection.'
);
assertVisualization(
    str_contains($javascript, 'partition.ID !== state.DefaultPartition')
        && str_contains($javascript, "countdown.className = 'oha-partition-countdown';")
        && str_contains($javascript, 'countdown.dataset.partitionCountdownDeadline')
        && str_contains($javascript, 'function ohaRefreshPartitionCountdownDisplays()')
        && str_contains($javascript, "control.dataset.countdownActive = remaining > 0 ? 'true' : 'false';")
        && str_contains($css, '.oha-partition-control[data-countdown-active="true"]::before')
        && str_contains($css, 'conic-gradient(')
        && str_contains($css, 'animation: oha-partition-countdown-orbit 1.35s linear infinite;')
        && preg_match('/@media \(prefers-reduced-motion: reduce\).*?\.oha-partition-control\[data-countdown-active="true"\]::before.*?animation: none;/s', $css) === 1,
    'Non-main area countdowns must show a locally updated compact remaining time and an accessible reduced-motion countdown border.'
);
assertVisualization(
    str_contains($javascript, "ohaRequestPartitionAction('DisarmPartitionWithCode', code);")
        && str_contains($module, "case 'DisarmPartitionWithCode':")
        && str_contains($module, '$this->DisarmPartitionWithCode($Value[\'PartitionID\'], $Value[\'Value\'])'),
    'Code-protected visualization disarming must target the selected partition.'
);
assertVisualization(
    str_contains($javascript, 'ResetFalseAlarmPartitionWithCode')
        && str_contains($module, "case 'ResetFalseAlarmPartitionWithCode':")
        && str_contains($adapter, "'ResetFalseAlarmPartitionWithCode'"),
    'Code-protected false-alarm resets must use the code-protected partition action.'
);
assertVisualization(
    str_contains($html, 'id="inlineStopSignalGenerator"')
        && str_contains($html, 'id="codepadStopSignalGenerator"')
        && str_contains($javascript, 'StopSignalGeneratorWithCode')
        && str_contains($module, "case 'StopSignalGeneratorWithCode':")
        && str_contains($adapter, "'StopSignalGeneratorWithCode'"),
    'Code-protected signal-generator stops must be available from both codepads.'
);
assertVisualization(
    str_contains($html, 'id="inlineResetFalseAlarm"')
        && str_contains($html, 'id="codepadResetFalseAlarm"')
        && str_contains($html, 'data-code-action="ResetFalseAlarmPartitionWithCode"')
        && str_contains($module, "case 'ResetFalseAlarmPartitionWithCode':"),
    'Code-protected false-alarm resets must be available from both codepads.'
);
foreach ([
    'BypassSensorPartition',
    'RemoveSensorBypassPartition',
    'ClearSensorBypasses',
    'ClearAlarmMemory',
    'ResetAlarmOutput',
    'ResetFalseAlarm',
    'StopSignalGenerator'
] as $operation) {
    assertVisualization(
        str_contains($module, "case '" . $operation . "':"),
        'Visualization RequestAction must support ' . $operation . '.'
    );
    assertVisualization(
        str_contains($html, 'data-operation="' . $operation . '"')
            || str_contains($javascript, "'" . $operation . "'"),
        'Visualization controls must expose ' . $operation . '.'
    );
}
assertVisualization(
    str_contains($javascript, "document.addEventListener('click', ohaHandleInteractiveClick, true);")
        && str_contains($javascript, "if (control.id === 'refreshButton')")
        && str_contains($javascript, "ohaRequestAction('RefreshVisualization', true);"),
    'Visualization actions must use the shared capture-phase click dispatcher.'
);

assertVisualization(str_contains($html, 'class="oha-hero"'), 'Visualization must use a state-focused hero area.');
assertVisualization(str_contains($html, 'id="armingSection"'), 'Visualization must provide a dedicated arming section.');
assertVisualization(str_contains($html, 'id="contextGrid"'), 'Visualization must provide contextual status cards.');
assertVisualization(str_contains($javascript, 'function ohaRenderHero(state)'), 'Visualization must render the main state contextually.');
assertVisualization(
    str_contains($html, 'class="oha-mode-button"')
        && !str_contains($html, 'onclick=')
        && str_contains($javascript, "if (control.matches('[data-action=\"arm\"]'))")
        && str_contains($javascript, 'ohaHandleModeButton(control);')
        && str_contains($javascript, "button.dataset.canArm = modeState.CanArm ? 'true' : 'false';")
        && !str_contains($javascript, 'button.disabled = !modeState.CanArm;')
        && str_contains($javascript, 'button.dataset.active = !isDisarmed'),
    'Arming modes must be rendered as direct full-width controls through the shared click dispatcher and without native disabled buttons.'
);
assertVisualization(
    strpos($html, 'id="statusHero"') < strpos($html, 'id="partitionNav"')
        && strpos($html, 'id="partitionNav"') < strpos($html, 'id="armingSection"')
        && strpos($html, 'id="armingSection"') < strpos($html, 'id="controlBar"')
        && strpos($html, 'id="controlBar"') < strpos($html, 'id="statusGrid"'),
    'Security status must precede the framed area selector and arming controls, followed by secondary status information.'
);
assertVisualization(
    str_contains($html, 'class="oha-partition-heading"')
        && str_contains($html, 'id="partitionKicker"')
        && str_contains($html, 'class="oha-partition-title" id="partitionLabel"')
        && preg_match('/\.oha-partition-nav \{[^}]*border: var\(--oha-border-width\) solid var\(--oha-border\);/s', $css) === 1
        && preg_match('/\.oha-arming-controls \{[^}]*border: var\(--oha-border-width\) solid var\(--oha-border\);/s', $css) === 1
        && str_contains($css, 'html.oha-ipsview .oha-partition-nav {')
        && str_contains($css, 'html.oha-ipsview .oha-arming-controls > .oha-section-heading {')
        && preg_match('/"hero codepad"\s*"partitions codepad"\s*"arming codepad"/', $css) === 1,
    'Both views must frame the area selector and group the arming heading with its controls in status-first order.'
);
assertVisualization(str_contains($html, 'id="statusGrid"'), 'Visualization must provide a compact always-visible system overview.');
assertVisualization(str_contains($html, 'id="sensorManagementPanel"'), 'Visualization must provide contextual sensor management.');
assertVisualization(str_contains($html, 'id="eventHistoryPanel"'), 'Visualization must provide recent security events.');
assertVisualization(str_contains($html, 'id="diagnosticsPanel"'), 'Visualization must provide shared input diagnostics.');
assertVisualization(
    !str_contains($html, 'data-operation="ExportEventHistory"')
        && !str_contains($html, 'data-operation="ExportDiagnostics"')
        && str_contains((string) $configurationForm, '"download": "openhomealarm-events.json"')
        && str_contains((string) $configurationForm, '"download": "openhomealarm-events.csv"')
        && str_contains((string) $configurationForm, '"download": "openhomealarm-diagnostics.json"')
        && str_contains((string) $configurationForm, '"download": "openhomealarm-diagnostics.csv"')
        && str_contains((string) $configurationForm, '"download": "openhomealarm-configuration-backup.json"'),
    'Exports must be available in the instance form instead of the tile or IPSView.'
);
assertVisualization(
    str_contains($javascript, 'function ohaRenderSensorManagement(state)')
        && str_contains($javascript, 'function ohaRenderEventHistory(state)')
        && str_contains($javascript, 'function ohaRenderDiagnostics(state)')
        && str_contains($module, "'RecentEvents'"),
    'Sensor operations and recent security events must be rendered from the backend control state.'
);
assertVisualization(
    str_contains($module, '$action = $this->DecodeVisualizationActionEnvelope($Value);')
        && str_contains($module, '$interaction = $this->ExecuteVisualizationActionForClient(')
        && str_contains($module, '$this->PublishVisualizationState($interaction);')
        && !str_contains($module, 'if ($Ident === \'RefreshVisualization\' || $interaction !== null)'),
    'Every native visualization action must publish its final state so newly appended history entries appear immediately.'
);
assertVisualization(
    str_contains($javascript, 'const recentEvents = partition.ID === fallbackID')
        && str_contains($javascript, '? (Array.isArray(state.RecentEventsSummary) ? state.RecentEventsSummary : [])')
        && str_contains($javascript, ': (Array.isArray(partition.RecentEvents) ? partition.RecentEvents : [])')
        && str_contains($javascript, 'RecentEvents: recentEvents')
        && str_contains($javascript, 'Alarm: partition.ID === fallbackID ? state.Alarm : partition.Alarm')
        && str_contains($javascript, 'Capabilities: partition.ID === fallbackID ? state.Capabilities : partition.Capabilities')
        && str_contains($javascript, 'ohaSystemEventTypes.has(event.Event)')
        && str_contains($javascript, "ohaTranslate('System')")
        && str_contains($javascript, 'ohaPartitionName(event.PartitionID, state)')
        && str_contains($javascript, "ohaTranslate('Event source')")
        && str_contains($javascript, 'ohaEventSource(event)')
        && str_contains($javascript, 'ohaEventPartitionCount(event)')
        && str_contains($javascript, "join(': ')"),
    'The system log must use summarized complete-system events for main, area-specific raw events elsewhere and visibly label event sources.'
);
assertVisualization(
    str_contains($javascript, "panel.hidden = !ohaOptionEnabled('showEventHistory') || events.length === 0;")
        && str_contains($javascript, "panel.hidden = !ohaOptionEnabled('showDiagnostics') || items.length === 0;")
        && str_contains($javascript, "ohaOptionEnabled('showAlarmResponseSelection')")
        && str_contains($javascript, "ohaOptionEnabled('showAutomaticBypassSelection')")
        && str_contains($javascript, "delivery.dataset.selection = 'default';")
        && str_contains($javascript, "bypass.dataset.enabled = 'false';"),
    'Hidden dashboard controls must disappear without retaining an invisible arming override.'
);
assertVisualization(
    str_contains($javascript, 'OpenHomeAlarm.SelectedPartition.${Number(ohaOptions.instanceId)}')
        && str_contains($javascript, 'function ohaReadStoredPartitionID()')
        && str_contains($javascript, 'function ohaStoreSelectedPartitionID(partitionID)')
        && str_contains($javascript, 'ohaStoreSelectedPartitionID(ohaSelectedPartitionID);'),
    'The last displayed partition must be retained per module instance on the local client.'
);
assertVisualization(
    str_contains($javascript, 'OpenHomeAlarm.ClientName.${Number(ohaOptions.instanceId)}')
        && str_contains($javascript, 'function ohaReadStoredClientName()')
        && str_contains($javascript, 'function ohaStoreClientName(clientName)')
        && str_contains($html, 'id="clientNameTileButton"')
        && str_contains($javascript, 'function ohaNativeActionEnvelope(value)')
        && str_contains($javascript, "Transport: 'openhomealarm-visualization'")
        && str_contains($javascript, 'requestAction(ident, ohaNativeActionEnvelope(value));')
        && str_contains($module, 'DecodeVisualizationActionEnvelope($Value)')
        && str_contains($javascript, 'function ohaEventClientName(event)')
        && str_contains($javascript, "ohaTranslate('Operating device')")
        && str_contains($javascript, 'ohaEventClientName(event)'),
    'Tile and IPSView operating-device names must remain local per instance, cross the appropriate transport and appear separately from event sources.'
);
assertVisualization(
    strpos($html, 'id="clientNameTileButton"') < strpos($html, 'id="refreshButton"'),
    'The tile operating-device settings button must appear directly before the refresh button.'
);
assertVisualization(
    str_contains($module, 'private const EVENT_HISTORY_LIMIT = 200;')
        && str_contains($module, 'private const RECENT_EVENT_DISPLAY_LIMIT = 200;')
        && substr_count($module, 'self::RECENT_EVENT_DISPLAY_LIMIT') === 3,
    'The persistent history and shared control state must expose up to 200 global and partition-specific events.'
);
assertVisualization(
    str_contains($javascript, 'button.dataset.operationValue = String(value);')
        && str_contains($javascript, 'ohaRequestAction(action, control.dataset.operationValue ?? true);')
        && !str_contains($javascript, 'const variableID = Number(control.dataset.variableId) || 0;'),
    'Partition sensor operations must forward their complete JSON payload instead of reducing it to a boolean.'
);
assertVisualization(
    preg_match('/\x27Diagnostics\x27\s*=>\s*\$diagnostics/', $module) === 1
        && str_contains($javascript, 'const items = Array.isArray(diagnostics?.Items) ? diagnostics.Items : [];')
        && str_contains($javascript, 'ohaRenderDiagnostics(selectedState);')
        && str_contains($css, '.oha-diagnostic-row[data-status="missing"]'),
    'Native and IPSView dashboards must render the shared diagnostics payload and highlight unavailable inputs.'
);
assertVisualization(
    str_contains($javascript, 'ohaState.MaintenancePaused')
        && str_contains($javascript, "ohaTranslate('Monitoring is paused for all areas. This includes 24/7 sensors and fault inputs.')")
        && str_contains($css, '.oha-shell[data-state="maintenance"] .oha-hero'),
    'Both dashboards must display the maintenance warning from the shared control state.'
);
assertVisualization(
    str_contains($javascript, 'function ohaDiagnosticProblemCount(items)')
        && str_contains($javascript, "item.Kind === 'fault' && item.Status === 'triggered'")
        && str_contains($javascript, 'function ohaDiagnosticProblemCaption(count)')
        && str_contains($javascript, "ohaTranslate('No problems')")
        && str_contains($javascript, "ohaTranslate('%s problems')"),
    'Partition diagnostics must count active fault inputs and describe the problem count in plain language.'
);
assertVisualization(
    str_contains($javascript, 'function ohaPartitionName(partitionID, state = ohaState)')
        && str_contains($javascript, 'ohaPartitionName(item.PartitionID, state)'),
    'Diagnostic entries must show the user-defined alarm area name instead of its technical ID.'
);
assertVisualization(
    str_contains($module, "'ModePresentation' => \$this->ModePresentation()")
        && str_contains($javascript, 'ohaState?.ModePresentation?.[name]?.Label')
        && str_contains($javascript, 'button.hidden = ohaState?.ModePresentation?.[modeName]?.Visible === false;')
        && str_contains((string) $configurationForm, 'HomeModeLabel')
        && str_contains((string) $configurationForm, 'ShowNightMode'),
    'Tile and IPSView must share configurable arming-mode labels and card visibility without changing technical mode keys.'
);
assertVisualization(
    str_contains($css, '.oha-diagnostic-row[data-status="disabled"]')
        && str_contains($css, 'background: var(--oha-control-inactive);')
        && str_contains($css, 'color: var(--oha-text-inactive);'),
    'Disabled diagnostics must use the neutral inactive role instead of the green ready-state styling.'
);
assertVisualization(
    str_contains($css, '--oha-accent: var(--visu-toolkit-design-accent, var(--visu-toolkit-violet, var(--symc-accent)));')
        && str_contains($css, '--oha-bg: var(--symc-background);')
        && str_contains($css, '--oha-heading: var(--symc-heading);')
        && str_contains($css, '--oha-subheading: var(--symc-subheading);')
        && str_contains($css, 'html.oha-ipsview {')
        && str_contains($css, '--oha-accent: var(--ipsview-role-accent);')
        && str_contains($css, '--oha-bg: var(--ipsview-role-view-background);'),
    'The native tile must consume shared Symcon tokens while IPSView consumes the universal style tokens.'
);
assertVisualization(str_contains($javascript, 'function ohaRenderSummary(state)'), 'Visualization must render the system overview from the control state.');
assertVisualization(
    str_contains($javascript, 'function ohaUpdateOperationsLayout()')
        && str_contains($javascript, 'grid.dataset.visiblePanels = String(visiblePanels);')
        && str_contains($css, '.oha-operations-grid[data-visible-panels="1"]'),
    'Visualization must expand a single operation panel to the available width.'
);
assertVisualization(
    str_contains($css, '@media (min-width: 861px)')
        && str_contains($css, 'grid-template-columns: repeat(3, minmax(0, 1fr));')
        && !str_contains(
            $css,
            '.oha-operations-grid[data-visible-panels="3"] .oha-operation-panel:last-child'
        ),
    'Three operation panels must remain equally wide until the layout changes directly to one column.'
);
assertVisualization(
    str_contains($css, '@media (min-width: 900px) and (max-width: 1250px)')
        && str_contains($css, '.oha-shell[data-codepad-visible="true"] .oha-hero-meta'),
    'Visualization must reflow the hero while the inline code pad narrows the content area.'
);
assertVisualization(
    str_contains($css, 'container-type: inline-size;')
        && str_contains($css, 'font-size: clamp(1.65rem, 5cqi, 2.75rem);')
        && str_contains($css, 'font-size: clamp(2.1rem, 7cqi, 4.1rem);'),
    'Visualization must scale the hero typography against the available hero width.'
);
assertVisualization(
    str_contains($css, '.oha-topbar-actions {')
        && str_contains($css, 'position: sticky;')
        && str_contains($css, 'box-shadow: 0 -14px 0 14px var(--oha-bg);')
        && !str_contains($css, 'box-shadow: 0 0 0 14px var(--oha-bg);'),
    'Visualization must shield the sticky Symcon tile title without covering the following desktop content.'
);
assertVisualization(
    str_contains($html, 'id="tileScrollContent"')
        && str_contains($css, '.oha-scroll-content {')
        && str_contains($css, 'html:not(.oha-ipsview) .oha-shell')
        && str_contains($css, 'overscroll-behavior-y: contain;')
        && str_contains($css, 'height: 100dvh;'),
    'Native tiles must provide an internal scroll region instead of moving the host navigation.'
);
assertVisualization(
    preg_match('/html:not\(\.oha-ipsview\) \.oha-shell \{[^}]*grid-auto-rows: max-content;/s', $css) === 1,
    'Scrollable native tiles must size each dashboard row to its content so framed area controls cannot overlap the arming section.'
);
assertVisualization(
    preg_match('/@media \(max-width: 620px\) \{.*?html:not\(\.oha-ipsview\) \.oha-shell \{.*?overflow: hidden;/s', $css) === 1
        && preg_match('/html:not\(\.oha-ipsview\) \.oha-topbar-actions \{\s+position: static;/s', $css) === 1
        && preg_match('/html:not\(\.oha-ipsview\) \.oha-scroll-content \{.*?overflow-y: auto;/s', $css) === 1
        && preg_match('/\.oha-partition-nav \{\s+height: auto;\s+min-height: 68px;/s', $css) === 1
        && preg_match('/\.oha-partition-tabs \{.*?display: grid;.*?grid-template-columns: repeat\(auto-fit, minmax\(130px, 1fr\)\);.*?grid-auto-rows: minmax\(34px, auto\);.*?overflow: visible;/s', $css) === 1
        && preg_match('/\.oha-partition-tab \{.*?width: 100%;.*?max-width: 100%;.*?white-space: normal;/s', $css) === 1
        && preg_match('/html:not\(\.oha-ipsview\) \.oha-hero \{\s+min-height: 154px;/s', $css) === 1
        && str_contains($css, 'min-height: 46px;')
        && str_contains($css, 'scroll-padding-inline: 4px;'),
    'Mobile tiles and IPSView must grow wrapped area controls dynamically without horizontal scrolling while tiles reserve space for security status.'
);
assertVisualization(
    preg_match('/function ohaRenderArmTargets\(canSelectTargets\) \{[\s\S]*?ohaSchedulePartitionNavHeight\(\);\s*\}/', $javascript) === 1,
    'Showing or hiding the multi-area legend must remeasure the mobile partition frame after its content changes.'
);
assertVisualization(
    preg_match('/@media \(max-width: 620px\) \{.*?\.oha-shell\[data-state="exit_delay"\] \.oha-hero.*?grid-template-columns: 42px minmax\(0, 1fr\) auto;/s', $css) === 1
        && str_contains($css, 'font-size: clamp(1.1rem, 5.5cqi, 1.55rem);')
        && preg_match('/\.oha-shell\[data-state="exit_delay"\] \.oha-hero-meta.*?grid-column: 3;.*?grid-row: 1;/s', $css) === 1,
    'Mobile countdown states must keep responsive status text and the remaining time together in the visible hero row.'
);
assertVisualization(
    str_contains($javascript, 'function ohaStartCountdownDisplay(state)')
        && str_contains($javascript, 'Number(state.Delay?.Deadline)')
        && str_contains($javascript, 'ohaCountdownDeadlineMilliseconds - Date.now()')
        && str_contains($javascript, 'ohaRefreshPartitionCountdownDisplays();')
        && str_contains($javascript, "document.addEventListener('visibilitychange', ohaRefreshVisibleCountdown)"),
    'The visible countdown must advance locally from the backend deadline and resynchronize after iOS visibility changes.'
);
assertVisualization(
    str_contains($javascript, 'function ohaUniqueBlockers(blockers)')
        && str_contains($javascript, 'ohaUniqueBlockers(modeStates.flatMap('),
    'The combined main-area readiness view must display a shared physical blocker only once.'
);
assertVisualization(
    str_contains($javascript, 'function ohaCanDisarmAllPartitions(state)')
        && str_contains($javascript, "ohaTranslate('Deactivate all areas')")
        && str_contains($javascript, "ohaRequestPartitionAction('DisarmPartition')"),
    'Selecting main must expose the existing global disarm action whenever any alarm area is active.'
);
assertVisualization(
    str_contains($javascript, 'function ohaSchedulePartitionNavHeight()')
        && str_contains($javascript, 'child.getBoundingClientRect().height')
        && str_contains($javascript, 'contentHeight + Math.max(0, children.length - 1) * gap + padding + border')
        && str_contains($javascript, 'nav.style.height = `${measuredHeight}px`;')
        && str_contains($javascript, "window.addEventListener('resize', ohaSchedulePartitionNavHeight"),
    'Mobile partition navigation must measure the whole framed selector to keep following content below it in WebViews.'
);
assertVisualization(str_contains($javascript, 'panel.hidden = !memoryActive || alarmActive;'), 'Alarm memory must only be shown when contextually relevant.');
assertVisualization(str_contains($javascript, 'panel.hidden = !state.Faults?.Active;'), 'System faults must only be shown when active.');
assertVisualization(!str_contains($html, 'oha-notice'), 'Legacy permanently sized notice panels must not remain in the dashboard.');

$translations = $locale['translations']['de'] ?? [];
foreach ([
    'Acknowledge',
    'Restore all',
    'Temporarily bypassed',
    'Restore',
    'Bypass once',
    'Sensor management',
    'System log',
    'Event source',
    'areas',
    'Recent activity',
    'System diagnostics',
    'Inputs and communication',
    'Deactivate all areas',
    'No problems',
    '1 problem',
    '%s problems',
    'Missing',
    'Unreadable',
    'Disabled',
    'Reset alarm actions',
    'Alarm triggered',
    'Reset alarm output',
    'Alarm output reset',
    'System disarmed',
    'Outline = displayed area',
    'Check = arm together',
    'Include %s when arming',
    'Sensor bypassed',
    'Alarm memory acknowledged',
    'System fault detected',
    'System fault cleared'
] as $translationKey) {
    assertVisualization(
        isset($translations[$translationKey]),
        'Missing German visualization translation for ' . $translationKey . '.'
    );
}

fwrite(STDOUT, "OpenHomeAlarm visualization foundation checks passed.\n");
