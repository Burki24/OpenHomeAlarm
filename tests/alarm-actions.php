<?php

declare(strict_types=1);

require_once __DIR__ . '/symcon-runtime.php';

const VARIABLE_PRESENTATION_VALUE_PRESENTATION = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
const VM_UPDATE = 10603;

/** @var array<int,array<string,mixed>> */
$testVariables = [
    4001 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    4002 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => '']
];

/** @var array<int,mixed> */
$testValues = [
    4001 => false,
    4002 => false
];

/** @var list<array{actionID:string,parameters:array<string,mixed>}> */
$testActions = [];

$testPendingConfigurationChanges = false;
$testResetConfigurationChanges = 0;
/** @var list<array{tileID:int,title:string,message:string,icon:string,sound:string,targetID:int}> */
$testPushNotifications = [];

function VISU_PostNotificationEx(
    int $tileID,
    string $title,
    string $message,
    string $icon,
    string $sound,
    int $targetID
): int|false {
    global $testPushNotifications;

    if (($GLOBALS['rejectTestNotification'] ?? false) || strlen($title) > 32 || strlen($message) > 256) {
        return false;
    }

    $testPushNotifications[] = [
        'tileID'   => $tileID,
        'title'    => $title,
        'message'  => $message,
        'icon'     => $icon,
        'sound'    => $sound,
        'targetID' => $targetID
    ];

    return count($testPushNotifications);
}

function IPS_HasChanges(int $instanceID): bool
{
    global $testPendingConfigurationChanges;

    return $testPendingConfigurationChanges;
}

function IPS_ResetChanges(int $instanceID): bool
{
    global $testPendingConfigurationChanges, $testResetConfigurationChanges;

    $testPendingConfigurationChanges = false;
    ++$testResetConfigurationChanges;

    return true;
}

function IPS_VariableExists(int $variableID): bool
{
    global $testVariables;

    return array_key_exists($variableID, $testVariables);
}

/** @return array<string,mixed> */
function IPS_GetVariable(int $variableID): array
{
    global $testVariables;

    if (!array_key_exists($variableID, $testVariables)) {
        throw new RuntimeException('Unknown test variable.');
    }

    return $testVariables[$variableID];
}

/** @return array<string,mixed> */
function IPS_GetVariablePresentation(int $variableID): array
{
    return [];
}

/** @return array<string,mixed> */
function IPS_GetVariableProfile(string $profileName): array
{
    return ['Associations' => []];
}

function GetValue(int $variableID): mixed
{
    global $testValues;

    if (!array_key_exists($variableID, $testValues)) {
        throw new RuntimeException('No test value available.');
    }

    return $testValues[$variableID];
}

/** @param array<string,mixed> $parameters */
function IPS_RunAction(string $actionID, array $parameters): bool
{
    global $testActions;

    $testActions[] = [
        'actionID'   => $actionID,
        'parameters' => $parameters
    ];

    return true;
}

class IPSModuleStrict
{
    public int $InstanceID = 0;

    /** @var list<array{field:string,parameter:string,value:mixed}> */
    private array $formUpdates = [];

    /** @var list<string> */
    private array $reloadedForms = [];

    /** @var array<string,mixed> */
    private array $properties = [];

    /** @var array<string,int|string> */
    private array $attributes = [];

    /** @var array<string,array{interval:int,script:string}> */
    private array $timers = [];

    /** @var array<int,list<int>> */
    private array $messages = [];

    /** @var array<string,mixed> */
    private array $writtenValues = [];

    /** @var array<string,mixed> */
    private array $currentValues = [];

    public function Create(): void
    {
    }

    public function Destroy(): void
    {
    }

    public function ApplyChanges(): void
    {
    }

    public function Migrate(string $JSONData): string
    {
        return $JSONData;
    }

    public function TestSetPropertyString(string $name, string $value): void
    {
        $this->properties[$name] = $value;
    }

    public function TestSetPropertyInteger(string $name, int $value): void
    {
        $this->properties[$name] = $value;
    }

    public function TestSetCurrentValue(string $ident, mixed $value): void
    {
        $this->currentValues[$ident] = $value;
    }

    /** @return array<string,mixed> */
    public function TestWrittenValues(): array
    {
        return $this->writtenValues;
    }

    public function TestClearWrittenValues(): void
    {
        $this->writtenValues = [];
    }

    /** @return array<string,int|string> */
    public function TestAttributes(): array
    {
        return $this->attributes;
    }

    /** @return array<string,array{interval:int,script:string}> */
    public function TestTimers(): array
    {
        return $this->timers;
    }

    /** @return list<array{field:string,parameter:string,value:mixed}> */
    public function TestFormUpdates(): array
    {
        return $this->formUpdates;
    }

    /** @return list<string> */
    public function TestReloadedForms(): array
    {
        return $this->reloadedForms;
    }

    public function TestSetAttributeString(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
    }

    public function TestSetAttributeInteger(string $name, int $value): void
    {
        $this->attributes[$name] = $value;
    }

    protected function SetVisualizationType(int $type): bool
    {
        return true;
    }

    protected function UpdateVisualizationValue(mixed $data): bool
    {
        return true;
    }

    protected function RegisterPropertyString(string $name, string $default): void
    {
        if (!array_key_exists($name, $this->properties)) {
            $this->properties[$name] = $default;
        }
    }

    protected function RegisterPropertyInteger(string $name, int $default): void
    {
        if (!array_key_exists($name, $this->properties)) {
            $this->properties[$name] = $default;
        }
    }

    protected function RegisterPropertyBoolean(string $name, bool $default): void
    {
        $this->RegisterPropertyInteger($name, $default ? 1 : 0);
    }

    protected function ReadPropertyBoolean(string $name): bool
    {
        return $this->ReadPropertyInteger($name) === 1;
    }

    protected function RegisterPropertyFloat(string $name, float $default): void
    {
    }

    protected function ReadPropertyFloat(string $name): float
    {
        return 0.0;
    }

    protected function ReadPropertyString(string $name): string
    {
        $value = $this->properties[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    protected function ReadPropertyInteger(string $name): int
    {
        $value = $this->properties[$name] ?? 0;

        return is_int($value) ? $value : 0;
    }

    protected function RegisterAttributeInteger(string $name, int $default): void
    {
        if (!array_key_exists($name, $this->attributes)) {
            $this->attributes[$name] = $default;
        }
    }

    protected function RegisterAttributeString(string $name, string $default): void
    {
        if (!array_key_exists($name, $this->attributes)) {
            $this->attributes[$name] = $default;
        }
    }
    protected function ReadAttributeInteger(string $name): int
    {
        return $this->attributes[$name] ?? 0;
    }

    protected function ReadAttributeString(string $name): string
    {
        $value = $this->attributes[$name] ?? '';

        return is_string($value) ? $value : '';
    }
    protected function WriteAttributeInteger(string $name, int $value): void
    {
        $this->attributes[$name] = $value;
    }

    protected function WriteAttributeString(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
    }
    protected function RegisterTimer(string $name, int $interval, string $script): bool
    {
        $this->timers[$name] = ['interval' => $interval, 'script' => $script];

        return true;
    }

    protected function SetTimerInterval(string $name, int $interval): bool
    {
        $this->timers[$name]['interval'] = $interval;

        return true;
    }

    protected function RegisterVariableInteger(string $ident, string $name, array $presentation, int $position): bool
    {
        return true;
    }

    protected function RegisterVariableBoolean(string $ident, string $name, array $presentation, int $position): bool
    {
        return true;
    }

    protected function RegisterVariableString(string $ident, string $name, array $presentation, int $position): bool
    {
        return true;
    }

    protected function SetValue(string $ident, mixed $value): void
    {
        $this->writtenValues[$ident] = $value;
        $this->currentValues[$ident] = $value;
    }

    protected function GetValue(string $ident): mixed
    {
        return $this->currentValues[$ident] ?? null;
    }

    protected function Translate(string $text): string
    {
        return $text;
    }

    protected function RegisterMessage(int $senderID, int $messageID): bool
    {
        $this->messages[$senderID] ??= [];
        if (!in_array($messageID, $this->messages[$senderID], true)) {
            $this->messages[$senderID][] = $messageID;
        }

        return true;
    }

    protected function UnregisterMessage(int $senderID, int $messageID): bool
    {
        return true;
    }

    /** @return array<int,list<int>> */
    protected function GetMessageList(): array
    {
        return $this->messages;
    }

    protected function UpdateFormField(string $field, string $parameter, mixed $value): bool
    {
        $this->formUpdates[] = [
            'field'     => $field,
            'parameter' => $parameter,
            'value'     => $value
        ];

        return true;
    }

    protected function ReloadForm(): bool
    {
        $this->reloadedForms[] = $this->GetConfigurationForm();

        return true;
    }

    protected function SendDebug(string $message, string $data, int $format): bool
    {
        return true;
    }
}

function assertAlarmAction(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once dirname(__DIR__) . '/OpenHomeAlarm/module.php';

final class TestablePushoverOpenHomeAlarm extends OpenHomeAlarm
{
    /** @var list<array{url:string,parameters:array<string,string|int>}> */
    private array $pushoverRequests = [];

    /** @var list<string> */
    private array $pushoverResponses = [];

    public function TestQueuePushoverResponse(string $response): void
    {
        $this->pushoverResponses[] = $response;
    }

    /** @return list<array{url:string,parameters:array<string,string|int>}> */
    public function TestPushoverRequests(): array
    {
        return $this->pushoverRequests;
    }

    protected function SetStatus(int $status): bool
    {
        return true;
    }

    /** @param array<string,string|int> $parameters */
    protected function PerformPushoverRequest(string $url, array $parameters): string
    {
        $this->pushoverRequests[] = ['url' => $url, 'parameters' => $parameters];
        if ($this->pushoverResponses === []) {
            throw new RuntimeException('Missing queued Pushover response.');
        }

        return array_shift($this->pushoverResponses);
    }

    /** @return array<string,mixed> */
    protected function LoadConfigurationForm(): array
    {
        return json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/form.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }
}

/** @return array<string,mixed> */
function alarmActionSensor(int $variableID, bool $entryDelay): array
{
    return [
        'Enabled'      => true,
        'Name'         => 'Test ' . $variableID,
        'VariableID'   => $variableID,
        'SensorType'   => 0,
        'TriggerValue' => 'true',
        'ArmHome'      => false,
        'ArmAway'      => true,
        'ArmNight'     => false,
        'EntryDelay'   => $entryDelay
    ];
}

/**
 * @param list<array<string,mixed>> $elements
 *
 * @return array<string,mixed>|null
 */
function findAlarmActionFormField(array $elements, string $name): ?array
{
    foreach ($elements as $element) {
        if (!is_array($element)) {
            continue;
        }
        if (($element['name'] ?? null) === $name) {
            return $element;
        }
        foreach (['items', 'form'] as $childField) {
            if (isset($element[$childField]) && is_array($element[$childField])) {
                $found = findAlarmActionFormField($element[$childField], $name);
                if ($found !== null) {
                    return $found;
                }
            }
        }
    }

    return null;
}

/**
 * @param list<array<string,mixed>> $elements
 *
 * @return list<array<string,mixed>>
 */
function collectAlarmActionExpansionPanels(array $elements): array
{
    $panels = [];
    foreach ($elements as $element) {
        if (!is_array($element)) {
            continue;
        }
        if (($element['type'] ?? null) === 'ExpansionPanel') {
            $panels[] = $element;
        }
        if (isset($element['items']) && is_array($element['items'])) {
            array_push($panels, ...collectAlarmActionExpansionPanels($element['items']));
        }
    }

    return $panels;
}

$alarmAction = json_encode([
    'actionID'   => '{11111111-1111-1111-1111-111111111111}',
    'parameters' => [
        'TARGET'      => 5001,
        'ENVIRONMENT' => 'Default',
        'PARENT'      => 6001,
        'VALUE'       => true
    ]
], JSON_THROW_ON_ERROR);
$countdownStartAction = json_encode([
    'actionID'   => '{33333333-3333-3333-3333-222222222222}',
    'parameters' => [
        'TARGET'      => 5002,
        'ENVIRONMENT' => 'Default',
        'PARENT'      => 6001,
        'VALUE'       => true
    ]
], JSON_THROW_ON_ERROR);
$countdownAction = json_encode([
    'actionID'   => '{33333333-3333-3333-3333-333333333333}',
    'parameters' => [
        'TARGET'      => 5002,
        'ENVIRONMENT' => 'Default',
        'PARENT'      => 6001,
        'VALUE'       => true
    ]
], JSON_THROW_ON_ERROR);
$countdownEndAction = json_encode([
    'actionID'   => '{33333333-3333-3333-3333-444444444444}',
    'parameters' => [
        'TARGET'      => 5002,
        'ENVIRONMENT' => 'Default',
        'PARENT'      => 6001,
        'VALUE'       => false
    ]
], JSON_THROW_ON_ERROR);
$fullyDisarmedAction = json_encode([
    'actionID'   => '{77777777-7777-7777-7777-777777777777}',
    'parameters' => [
        'TARGET'      => 5003,
        'ENVIRONMENT' => 'Default',
        'PARENT'      => 6001,
        'VALUE'       => true
    ]
], JSON_THROW_ON_ERROR);

// The post-disarm action belongs to the complete-system transition, not to
// every area command. It therefore runs once only after the last active area
// has become disarmed.
$testActions = [];
$fullyDisarmed = new OpenHomeAlarm();
$fullyDisarmed->Create();
$fullyDisarmed->TestSetPropertyInteger('ExitDelaySeconds', 0);
$fullyDisarmed->TestSetPropertyString('FullyDisarmedAction', $fullyDisarmedAction);
$fullyDisarmed->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage'],
    ['Enabled' => true, 'ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
assertAlarmAction(
    $fullyDisarmed->ArmPartitions(['garage', 'shed'], 'away', 0),
    'Two areas must arm before testing the complete-system disarm transition.'
);
$fullyDisarmed->DisarmPartition('garage');
assertAlarmAction(
    $testActions === [],
    'Disarming one area must not run the post-disarm action while another area remains active.'
);
$fullyDisarmed->DisarmPartition('garage');
assertAlarmAction(
    $testActions === [],
    'Repeatedly disarming an already disarmed area must not run the post-disarm action.'
);
$fullyDisarmed->DisarmPartition('shed');
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{77777777-7777-7777-7777-777777777777}'],
    'Disarming the last active area must run the post-disarm action exactly once.'
);
$fullyDisarmed->DisarmPartition('shed');
assertAlarmAction(count($testActions) === 1, 'An already fully disarmed system must not repeat the action.');
assertAlarmAction(
    $fullyDisarmed->ArmPartitions(['garage', 'shed'], 'away', 0),
    'The area group must arm again for grouped disarming.'
);
$fullyDisarmed->DisarmPartitions(['garage', 'shed']);
assertAlarmAction(
    count($testActions) === 2,
    'Disarming several areas together must run the post-disarm action only once.'
);
assertAlarmAction($fullyDisarmed->ArmAway(0), 'Main must arm before testing global disarming.');
$fullyDisarmed->Disarm();
assertAlarmAction(
    count($testActions) === 3,
    'Global disarming of main and mirrored areas must run the post-disarm action only once.'
);
$fullyDisarmed->Disarm();
assertAlarmAction(count($testActions) === 3, 'Repeated global disarming must not run the action.');

// Countdown actions remain independent of escalation actions.
$testActions = [];
$testValues[4001] = false;
$testValues[4002] = false;
$delayedInstance = new OpenHomeAlarm();
$delayedInstance->Create();
$delayedInstance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$delayedInstance->TestSetPropertyInteger('EntryDelaySeconds', 10);
$delayedInstance->TestSetPropertyString('CountdownAction', $countdownAction);
$delayedInstance->TestSetPropertyString('CountdownEndAction', $countdownEndAction);
$delayedInstance->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4002, true)], JSON_THROW_ON_ERROR)
);
$delayedInstance->TestClearWrittenValues();
assertAlarmAction($delayedInstance->ArmAway() === true, 'Delayed alarm action test must arm successfully.');
$testValues[4002] = true;
$delayedInstance->MessageSink(3, 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    count($testActions) === 1
    && $testActions[0]['actionID'] === '{33333333-3333-3333-3333-333333333333}',
    'Entry-delay start must run the optional countdown action, but not the alarm action.'
);
$entryDeadline = (int) ($delayedInstance->TestAttributes()['EntryDelayDeadline'] ?? 0);
$runCountdownStep = new ReflectionMethod(OpenHomeAlarm::class, 'RunCountdownActionStep');
$runCountdownStep->invoke($delayedInstance, $entryDeadline, 10);
assertAlarmAction(count($testActions) === 1, 'The same countdown step must not run twice.');
$runCountdownStep->invoke($delayedInstance, $entryDeadline, 9);
assertAlarmAction(
    count($testActions) === 2
    && $testActions[1]['actionID'] === '{33333333-3333-3333-3333-333333333333}',
    'A new positive countdown value must run the configured action once.'
);
$delayedInstance->CompleteEntryDelay();
assertAlarmAction(
    count($testActions) === 3
    && $testActions[2]['actionID'] === '{33333333-3333-3333-3333-444444444444}'
    && ($testActions[2]['parameters']['VALUE'] ?? null) === false,
    'Entry-delay expiry must execute the explicit countdown end action exactly once.'
);
$delayedInstance->Disarm();
assertAlarmAction(count($testActions) === 3, 'A completed countdown must not execute its end action again while disarming.');

// A dedicated start action supports one-shot feedback without enabling the
// action that deliberately runs on every positive countdown second.
$testActions = [];
$startOnlyCountdown = new OpenHomeAlarm();
$startOnlyCountdown->Create();
$startOnlyCountdown->TestSetPropertyInteger('ExitDelaySeconds', 5);
$startOnlyCountdown->TestSetPropertyString('CountdownStartAction', $countdownStartAction);
$startOnlyCountdown->TestSetPropertyString('Sensors', json_encode([
    alarmActionSensor(4001, false)
], JSON_THROW_ON_ERROR));
assertAlarmAction($startOnlyCountdown->ArmAway(), 'A countdown with only a start action must begin.');
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{33333333-3333-3333-3333-222222222222}'],
    'The optional countdown start action must run exactly once without enabling per-second output.'
);
$startOnlyCountdown->ApplyChanges();
assertAlarmAction(count($testActions) === 1, 'ApplyChanges must not repeat a countdown start action.');
$startOnlyCountdown->Disarm();
assertAlarmAction(count($testActions) === 1, 'A start-only countdown must not invent a completion action.');

// Independently controlled areas use the same start, per-second and end
// actions as main. Areas started together form one shared countdown action run.
$testActions = [];
$partitionCountdown = new OpenHomeAlarm();
$partitionCountdown->Create();
$partitionCountdown->TestSetPropertyInteger('ExitDelaySeconds', 5);
$partitionCountdown->TestSetPropertyString('CountdownStartAction', $countdownStartAction);
$partitionCountdown->TestSetPropertyString('CountdownAction', $countdownAction);
$partitionCountdown->TestSetPropertyString('CountdownEndAction', $countdownEndAction);
$partitionCountdown->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage'],
    ['Enabled' => true, 'ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
assertAlarmAction(
    $partitionCountdown->ArmPartitions(['garage', 'shed'], 'away', 5),
    'A jointly selected area countdown must begin.'
);
assertAlarmAction(
    array_column($testActions, 'actionID') === [
        '{33333333-3333-3333-3333-222222222222}',
        '{33333333-3333-3333-3333-333333333333}'
    ],
    'Jointly started areas must execute one start action and one first countdown step, not one pair per area.'
);
$beforeApply = json_decode($partitionCountdown->TestAttributes()['PartitionCountdownActionRuntime'], true, 512, JSON_THROW_ON_ERROR);
$partitionCountdown->ApplyChanges();
$partitionCountdownRuntime = json_decode(
    (string) ($partitionCountdown->TestAttributes()['PartitionCountdownActionRuntime'] ?? '[]'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
// Reapplying can cross a real second. Only a decrease in the persisted
// remaining time permits a single new tick for the shared countdown.
$key = array_key_first($beforeApply);
assertAlarmAction(count($beforeApply) === 1 && array_keys($partitionCountdownRuntime) === [$key], 'Keep the shared countdown across ApplyChanges.');
$previousRemaining = $beforeApply[$key]['LastRemaining'];
$currentRemaining = $partitionCountdownRuntime[$key]['LastRemaining'];
$tickID = '{33333333-3333-3333-3333-333333333333}';
assertAlarmAction(
    $currentRemaining <= $previousRemaining
    && array_column(array_slice($testActions, 2), 'actionID') === ($currentRemaining < $previousRemaining ? [$tickID] : []),
    'ApplyChanges must not repeat active area countdown actions.'
);
$afterApply = count($testActions);
foreach ($partitionCountdownRuntime as &$countdownRuntime) {
    ++$countdownRuntime['LastRemaining'];
}
unset($countdownRuntime);
$partitionCountdown->TestSetAttributeString(
    'PartitionCountdownActionRuntime',
    json_encode($partitionCountdownRuntime, JSON_THROW_ON_ERROR)
);
$lastStepAt = time();
$partitionCountdown->UpdatePartitionRuntime();
assertAlarmAction(
    array_column(array_slice($testActions, $afterApply), 'actionID') === [$tickID],
    'A new positive second of an area countdown must execute the configured countdown action once.'
);
$partitionCountdown->DisarmPartitions(['garage', 'shed']);
// While the first area is disarmed the second can still emit one regular tick
// if the wall clock crosses a second boundary. Completion must always be last.
$cancellation = array_column(array_slice($testActions, $afterApply + 1), 'actionID');
$endActionID = '{33333333-3333-3333-3333-444444444444}';
assertAlarmAction(
    $cancellation === [$endActionID]
    || (time() > $lastStepAt && $cancellation === [$tickID, $endActionID]),
    'Cancelling a jointly started area countdown must execute its end action exactly once.'
);
$afterCancellation = count($testActions);
$partitionCountdown->DisarmPartitions(['garage', 'shed']);
assertAlarmAction(count($testActions) === $afterCancellation, 'Repeated area disarming must not duplicate the countdown end action.');
assertAlarmAction(
    $partitionCountdown->ArmPartition('garage', 'away', 5),
    'A single area countdown must be restartable after controlled cancellation.'
);
$partitionRuntime = json_decode(
    (string) ($partitionCountdown->TestAttributes()['PartitionRuntime'] ?? '[]'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$partitionRuntime['garage']['Deadline'] = time() - 1;
$partitionCountdown->TestSetAttributeString(
    'PartitionRuntime',
    json_encode($partitionRuntime, JSON_THROW_ON_ERROR)
);
$partitionCountdown->UpdatePartitionRuntime();
assertAlarmAction(
    array_column(array_slice($testActions, $afterCancellation), 'actionID') === [
        '{33333333-3333-3333-3333-222222222222}',
        '{33333333-3333-3333-3333-333333333333}',
        '{33333333-3333-3333-3333-444444444444}'
    ],
    'A regularly completed single area countdown must run start, first step and end action exactly once.'
);

$testActions = [];
$mainAreaCountdown = new OpenHomeAlarm();
$mainAreaCountdown->Create();
$mainAreaCountdown->TestSetPropertyString('CountdownStartAction', $countdownStartAction);
$mainAreaCountdown->TestSetPropertyString('CountdownAction', $countdownAction);
$mainAreaCountdown->TestSetPropertyString('CountdownEndAction', $countdownEndAction);
$mainAreaCountdown->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage'],
    ['Enabled' => true, 'ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
assertAlarmAction($mainAreaCountdown->ArmAway(5), 'A main countdown with mirrored areas must begin.');
$mainAreaCountdown->Disarm();
assertAlarmAction(
    array_column($testActions, 'actionID') === [
        '{33333333-3333-3333-3333-222222222222}',
        '{33333333-3333-3333-3333-333333333333}',
        '{33333333-3333-3333-3333-444444444444}'
    ],
    'Mirrored area states must not duplicate the main countdown actions while disarming.'
);

$testActions = [];
$partitionEntryCountdown = new OpenHomeAlarm();
$partitionEntryCountdown->Create();
$partitionEntryCountdown->TestSetPropertyInteger('ExitDelaySeconds', 0);
$partitionEntryCountdown->TestSetPropertyInteger('EntryDelaySeconds', 5);
$partitionEntryCountdown->TestSetPropertyString('CountdownStartAction', $countdownStartAction);
$partitionEntryCountdown->TestSetPropertyString('CountdownAction', $countdownAction);
$partitionEntryCountdown->TestSetPropertyString('CountdownEndAction', $countdownEndAction);
$partitionEntryCountdown->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage']
], JSON_THROW_ON_ERROR));
$partitionEntryCountdown->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, true), ['PartitionID' => 'garage'])
], JSON_THROW_ON_ERROR));
$testValues[4001] = false;
assertAlarmAction($partitionEntryCountdown->ArmPartition('garage', 'away', 0), 'The area must arm before its entry-delay test.');
$testValues[4001] = true;
$partitionEntryCountdown->MessageSink(70, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === [
        '{33333333-3333-3333-3333-222222222222}',
        '{33333333-3333-3333-3333-333333333333}'
    ],
    'A single area entry delay must execute one start action and its first countdown step.'
);
$partitionEntryCountdown->DisarmPartition('garage');
assertAlarmAction(
    count($testActions) === 3
    && $testActions[2]['actionID'] === '{33333333-3333-3333-3333-444444444444}',
    'Cancelling a single area entry delay must execute its end action exactly once.'
);
$testValues[4001] = false;

$testActions = [];
$cancelledCountdown = new OpenHomeAlarm();
$cancelledCountdown->Create();
$cancelledCountdown->TestSetPropertyInteger('ExitDelaySeconds', 5);
$cancelledCountdown->TestSetPropertyString('CountdownAction', $countdownAction);
$cancelledCountdown->TestSetPropertyString('CountdownEndAction', $countdownEndAction);
$cancelledCountdown->TestSetPropertyString('Sensors', json_encode([
    alarmActionSensor(4001, false)
], JSON_THROW_ON_ERROR));
assertAlarmAction($cancelledCountdown->ArmAway(), 'A cancellable exit countdown must start.');
assertAlarmAction(count($testActions) === 1, 'A begun exit countdown must execute its first positive step.');
$cancelledCountdown->TestSetAttributeInteger('ExitDelayDeadline', time() + 4);
$cancelledCountdown->ApplyChanges();
assertAlarmAction(count($testActions) === 1, 'ApplyChanges must restore countdown status without executing another countdown action.');
$cancelledCountdown->Disarm();
assertAlarmAction(
    count($testActions) === 2
    && $testActions[1]['actionID'] === '{33333333-3333-3333-3333-444444444444}',
    'Controlled cancellation must execute the countdown end action exactly once.'
);
$cancelledCountdown->Disarm();
assertAlarmAction(count($testActions) === 2, 'Repeated cancellation must not duplicate the countdown end action.');

// Optional action Lists may contain multiple independently enabled native actions.
$testActions = [];
$listCountdownInstance = new OpenHomeAlarm();
$listCountdownInstance->Create();
$listCountdownInstance->TestSetPropertyString('CountdownAction', json_encode([
    ['Enabled' => true, 'Name' => 'Countdown', 'Action' => $countdownAction],
    ['Enabled' => false, 'Name' => 'Disabled', 'Action' => $alarmAction]
], JSON_THROW_ON_ERROR));
$runCountdownStep->invoke($listCountdownInstance, time() + 10, 10);
assertAlarmAction(
    count($testActions) === 1
    && $testActions[0]['actionID'] === '{33333333-3333-3333-3333-333333333333}',
    'Optional action Lists must execute every enabled action and ignore disabled rows.'
);

// A broken optional countdown action must never block the delay state machine.
$testActions = [];
$testValues[4001] = false;
$brokenCountdownInstance = new OpenHomeAlarm();
$brokenCountdownInstance->Create();
$brokenCountdownInstance->TestSetPropertyInteger('ExitDelaySeconds', 5);
$brokenCountdownInstance->TestSetPropertyString('CountdownAction', '{invalid json');
$brokenCountdownInstance->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction(
    $brokenCountdownInstance->ArmAway() === true
    && ($brokenCountdownInstance->TestWrittenValues()['State'] ?? null) === 1,
    'A broken countdown action must not block the normal exit-delay state.'
);
assertAlarmAction($testActions === [], 'An invalid countdown action must not call IPS_RunAction.');

// Escalation steps execute once relative to the global alarm start and stop with the alarm output.
$testActions = [];
$testValues[4001] = false;
$immediateEscalationAction = json_encode([
    'actionID'   => '{44444444-4444-4444-4444-444444444444}',
    'parameters' => ['VALUE' => 'immediate']
], JSON_THROW_ON_ERROR);
$delayedEscalationAction = json_encode([
    'actionID'   => '{55555555-5555-5555-5555-555555555555}',
    'parameters' => ['VALUE' => 'delayed']
], JSON_THROW_ON_ERROR);
$escalationInstance = new OpenHomeAlarm();
$escalationInstance->Create();
$escalationInstance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$escalationInstance->TestSetPropertyInteger('EntryDelaySeconds', 0);
$escalationInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => true, 'Name' => 'Immediate', 'DelaySeconds' => 0, 'Action' => $immediateEscalationAction],
    [
        'Enabled'      => true,
        'Name'         => 'Delayed stage',
        'DelaySeconds' => 60,
        'Actions'      => [[
            'Enabled' => true,
            'Name'    => 'Delayed output',
            'Action'  => $delayedEscalationAction
        ]]
    ]
], JSON_THROW_ON_ERROR));
$escalationInstance->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($escalationInstance->ArmAway(), 'Escalation test must arm successfully.');
$testValues[4001] = true;
$escalationInstance->MessageSink(30, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    count($testActions) === 1
    && $testActions[0]['actionID'] === '{44444444-4444-4444-4444-444444444444}',
    'A zero-delay escalation step must execute once when the alarm starts.'
);
$escalationHistory = json_decode($escalationInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
$escalationActionEvents = array_values(array_filter(
    $escalationHistory,
    static fn (array $event): bool => ($event['Event'] ?? null) === 'alarm_action_executed'
));
assertAlarmAction(
    ($escalationActionEvents[0]['Source'] ?? null) === 'Immediate'
    && ($escalationActionEvents[0]['PartitionID'] ?? null) === '',
    'An alarm action whose step and action names match must be logged once as a system-wide event.'
);
assertAlarmAction(
    ($escalationInstance->TestTimers()['AlarmEscalation']['interval'] ?? 0) > 0,
    'A pending delayed escalation step must schedule the shared timer.'
);
$escalationInstance->ProcessAlarmEscalation();
assertAlarmAction(count($testActions) === 1, 'A processed escalation step must not execute twice.');
$escalationRuntime = json_decode(
    (string) ($escalationInstance->TestAttributes()['AlarmEscalationRuntime'] ?? '[]'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$escalationRuntime['StartedAt'] = time() - 120;
$escalationInstance->TestSetAttributeString(
    'AlarmEscalationRuntime',
    json_encode($escalationRuntime, JSON_THROW_ON_ERROR)
);
$escalationInstance->ProcessAlarmEscalation();
assertAlarmAction(
    count($testActions) === 2
    && $testActions[1]['actionID'] === '{55555555-5555-5555-5555-555555555555}',
    'An elapsed delayed escalation step must execute through the public timer callback.'
);
$escalationHistory = json_decode($escalationInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
$escalationActionEvents = array_values(array_filter(
    $escalationHistory,
    static fn (array $event): bool => ($event['Event'] ?? null) === 'alarm_action_executed'
));
assertAlarmAction(
    ($escalationActionEvents[0]['Source'] ?? null) === 'Delayed stage: Delayed output'
    && ($escalationActionEvents[0]['PartitionID'] ?? null) === '',
    'Different escalation step and action names must remain visible on one system-wide history entry.'
);
$escalationInstance->ProcessAlarmEscalation();
assertAlarmAction(count($testActions) === 2, 'A delayed escalation step must remain exactly-once after execution.');
assertAlarmAction($escalationInstance->ResetAlarmOutput(), 'The active alarm output must remain resettable.');
assertAlarmAction(
    ($escalationInstance->TestTimers()['AlarmEscalation']['interval'] ?? -1) === 0
    && ($escalationInstance->TestAttributes()['AlarmEscalationRuntime'] ?? '') === '[]',
    'Ending the last alarm output must cancel and clear its escalation cycle.'
);

// Native tile push notifications may be sent immediately without requiring a PHP action row.
$testPushNotifications = [];
$testValues[4001] = false;
$immediatePush = new OpenHomeAlarm();
$immediatePush->Create();
$immediatePush->TestSetPropertyInteger('ExitDelaySeconds', 0);
$immediatePush->TestSetPropertyInteger('EntryDelaySeconds', 0);
$immediatePush->TestSetPropertyInteger('PushNotificationMode', 1);
$immediatePush->TestSetPropertyInteger('PushNotificationTileID', 12345);
$immediatePush->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($immediatePush->ArmAway(), 'Immediate-push test must arm successfully.');
$testValues[4001] = true;
$immediatePush->MessageSink(34, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    $testPushNotifications === [[
        'tileID'   => 12345,
        'title'    => 'Intrusion alarm Main area!',
        'message'  => 'Sensor Test 4001 triggered.',
        'icon'     => 'Alert',
        'sound'    => 'siren',
        'targetID' => 0
    ]],
    'An immediate native push notification must include the affected area and triggering sensor.'
);
$pushHistory = json_decode($immediatePush->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
$pushEvents = array_values(array_filter(
    $pushHistory,
    static fn (array $event): bool => ($event['Event'] ?? null) === 'alarm_notification_sent'
));
assertAlarmAction(
    ($pushEvents[0]['Source'] ?? null) === 'Symcon push notification'
    && ($pushEvents[0]['PartitionID'] ?? null) === '',
    'A successfully sent native push notification must be visible as a system-wide event in the history.'
);
$immediatePush->ProcessAlarmEscalation();
assertAlarmAction(count($testPushNotifications) === 1, 'An immediate native push notification must be sent only once per alarm cycle.');

// Symcon validates the UTF-8 byte length of title and message. Multibyte
// truncation markers and source names must therefore remain within the limits.
$testPushNotifications = [];
$testValues[4001] = false;
$longPush = new OpenHomeAlarm();
$longPush->Create();
$longPush->TestSetPropertyInteger('ExitDelaySeconds', 0);
$longPush->TestSetPropertyInteger('EntryDelaySeconds', 0);
$longPush->TestSetPropertyInteger('PushNotificationMode', 1);
$longPush->TestSetPropertyInteger('PushNotificationTileID', 12345);
$longPush->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Überwachungsbereich mit einem sehr langen Namen']
], JSON_THROW_ON_ERROR));
$longPush->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), [
        'Name' => str_repeat('Fenster Südflügel ', 20)
    ])
], JSON_THROW_ON_ERROR));
assertAlarmAction($longPush->ArmAway(), 'Long native-push test must arm successfully.');
$testValues[4001] = true;
$longPush->MessageSink(341, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    count($testPushNotifications) === 1
        && strlen($testPushNotifications[0]['title']) <= 32
        && strlen($testPushNotifications[0]['message']) <= 256
        && preg_match('//u', $testPushNotifications[0]['title']) === 1
        && preg_match('//u', $testPushNotifications[0]['message']) === 1
        && str_ends_with($testPushNotifications[0]['title'], '…')
        && str_ends_with($testPushNotifications[0]['message'], '…'),
    'Native push text must remain valid UTF-8 and within Symcon byte limits after truncation.'
);

// The delayed mode shares the escalation timer but does not require a user-defined action.
$testPushNotifications = [];
$testValues[4001] = false;
$delayedPush = new OpenHomeAlarm();
$delayedPush->Create();
$delayedPush->TestSetPropertyInteger('ExitDelaySeconds', 0);
$delayedPush->TestSetPropertyInteger('EntryDelaySeconds', 0);
$delayedPush->TestSetPropertyInteger('PushNotificationMode', 2);
$delayedPush->TestSetPropertyInteger('PushNotificationTileID', 23456);
$delayedPush->TestSetPropertyInteger('PushNotificationDelaySeconds', 60);
$delayedPush->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($delayedPush->ArmAway(), 'Delayed-push test must arm successfully.');
$testValues[4001] = true;
$delayedPush->MessageSink(35, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    $testPushNotifications === []
    && ($delayedPush->TestTimers()['AlarmEscalation']['interval'] ?? 0) > 0,
    'A delayed native push notification must schedule the shared escalation timer without sending immediately.'
);
$delayedPushRuntime = json_decode(
    (string) ($delayedPush->TestAttributes()['AlarmEscalationRuntime'] ?? '[]'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$delayedPushRuntime['StartedAt'] = time() - 120;
$delayedPush->TestSetAttributeString(
    'AlarmEscalationRuntime',
    json_encode($delayedPushRuntime, JSON_THROW_ON_ERROR)
);
$delayedPush->ProcessAlarmEscalation();
assertAlarmAction(
    count($testPushNotifications) === 1
    && $testPushNotifications[0]['tileID'] === 23456
    && $testPushNotifications[0]['message'] === 'Sensor Test 4001 triggered.',
    'An elapsed native push delay must send the notification through the escalation timer.'
);

// Pushover is sent directly without requiring a third-party Symcon module.
$testValues[4001] = false;
$invalidPushoverConnection = new TestablePushoverOpenHomeAlarm();
$invalidPushoverConnection->Create();
assertAlarmAction(
    !$invalidPushoverConnection->TestPushover()
        && $invalidPushoverConnection->TestPushoverRequests() === [],
    'The Pushover connection test must reject missing credentials without starting a network request.'
);

$pushoverConnectionTest = new TestablePushoverOpenHomeAlarm();
$pushoverConnectionTest->Create();
$pushoverConnectionTest->TestSetPropertyString('PushoverApplicationToken', str_repeat('T', 30));
$pushoverConnectionTest->TestSetPropertyString('PushoverUserKey', str_repeat('K', 30));
$pushoverConnectionTest->TestQueuePushoverResponse('{"status":1,"request":"connection-test"}');
assertAlarmAction(
    $pushoverConnectionTest->TestPushover()
        && ($pushoverConnectionTest->TestPushoverRequests()[0]['parameters']['priority'] ?? null) === 0
        && ($pushoverConnectionTest->TestPushoverRequests()[0]['parameters']['title'] ?? null) === 'OpenHomeAlarm test',
    'The public Pushover connection test must send a harmless normal-priority message.'
);

$pushover = new TestablePushoverOpenHomeAlarm();
$pushover->Create();
$pushover->TestSetPropertyInteger('ExitDelaySeconds', 0);
$pushover->TestSetPropertyInteger('EntryDelaySeconds', 0);
$pushover->TestSetPropertyInteger('PushoverNotificationMode', 1);
$pushover->TestSetPropertyString('PushoverApplicationToken', str_repeat('A', 30));
$pushover->TestSetPropertyString('PushoverUserKey', str_repeat('U', 30));
$pushover->TestSetPropertyString('PushoverDevice', 'iphone');
$pushover->TestSetPropertyInteger('PushoverPriority', 1);
$pushover->TestSetPropertyString('PushoverSound', 'siren');
$pushover->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
$pushover->TestQueuePushoverResponse('{"status":1,"request":"test-request"}');
assertAlarmAction($pushover->ArmAway(), 'Pushover test must arm successfully.');
$testValues[4001] = true;
$pushover->MessageSink(36, 4001, VM_UPDATE, [true, true, false]);
$pushoverRequests = $pushover->TestPushoverRequests();
assertAlarmAction(
    $pushoverRequests === [[
        'url'        => 'https://api.pushover.net/1/messages.json',
        'parameters' => [
            'token'    => str_repeat('A', 30),
            'user'     => str_repeat('U', 30),
            'title'    => 'Intrusion alarm Main area!',
            'message'  => 'Sensor Test 4001 triggered.',
            'priority' => 1,
            'device'   => 'iphone',
            'sound'    => 'siren'
        ]
    ]],
    'A direct Pushover alarm must include credentials, alarm context, priority and optional routing fields.'
);
$pushover->ProcessAlarmEscalation();
assertAlarmAction(
    count($pushover->TestPushoverRequests()) === 1,
    'A direct Pushover notification must be attempted only once per alarm cycle.'
);

$testValues[4001] = false;
$rejectedPushover = new TestablePushoverOpenHomeAlarm();
$rejectedPushover->Create();
$rejectedPushover->TestSetPropertyInteger('ExitDelaySeconds', 0);
$rejectedPushover->TestSetPropertyInteger('EntryDelaySeconds', 0);
$rejectedPushover->TestSetPropertyInteger('PushoverNotificationMode', 1);
$rejectedPushover->TestSetPropertyString('PushoverApplicationToken', str_repeat('R', 30));
$rejectedPushover->TestSetPropertyString('PushoverUserKey', str_repeat('S', 30));
$rejectedPushover->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
$rejectedPushover->TestQueuePushoverResponse('{"status":0,"errors":["application token is invalid"]}');
assertAlarmAction($rejectedPushover->ArmAway(), 'Rejected-Pushover test must arm successfully.');
$testValues[4001] = true;
$rejectedPushover->MessageSink(38, 4001, VM_UPDATE, [true, true, false]);
$rejectedPushoverState = json_decode($rejectedPushover->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    ($rejectedPushoverState['Alarm']['OutputActive'] ?? false) === true
        && count($rejectedPushover->TestPushoverRequests()) === 1,
    'A rejected Pushover request must not interrupt the alarm state or create uncontrolled retries.'
);

// Emergency Pushover retries are cancelled when the alarm is disarmed.
$testValues[4001] = false;
$emergencyPushover = new TestablePushoverOpenHomeAlarm();
$emergencyPushover->Create();
$emergencyPushover->TestSetPropertyInteger('ExitDelaySeconds', 0);
$emergencyPushover->TestSetPropertyInteger('EntryDelaySeconds', 0);
$emergencyPushover->TestSetPropertyInteger('PushoverNotificationMode', 1);
$emergencyPushover->TestSetPropertyString('PushoverApplicationToken', str_repeat('B', 30));
$emergencyPushover->TestSetPropertyString('PushoverUserKey', str_repeat('V', 30));
$emergencyPushover->TestSetPropertyInteger('PushoverPriority', 2);
$emergencyPushover->TestSetPropertyInteger('PushoverEmergencyRetrySeconds', 60);
$emergencyPushover->TestSetPropertyInteger('PushoverEmergencyExpireSeconds', 1800);
$emergencyPushover->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
$emergencyPushover->TestQueuePushoverResponse('{"status":1,"request":"alarm-request","receipt":"receipt-123"}');
$emergencyPushover->TestQueuePushoverResponse('{"status":1,"request":"cancel-request"}');
assertAlarmAction($emergencyPushover->ArmAway(), 'Emergency Pushover test must arm successfully.');
$testValues[4001] = true;
$emergencyPushover->MessageSink(37, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    ($emergencyPushover->TestPushoverRequests()[0]['parameters']['retry'] ?? null) === 60
        && ($emergencyPushover->TestPushoverRequests()[0]['parameters']['expire'] ?? null) === 1800
        && ($emergencyPushover->TestAttributes()['PushoverEmergencyReceipt'] ?? '') === 'receipt-123',
    'Emergency Pushover notifications must persist their receipt and configured retry window.'
);
assertAlarmAction($emergencyPushover->Disarm(), 'Disarming after an emergency Pushover alarm must succeed.');
$emergencyRequests = $emergencyPushover->TestPushoverRequests();
assertAlarmAction(
    count($emergencyRequests) === 2
        && $emergencyRequests[1] === [
            'url'        => 'https://api.pushover.net/1/receipts/receipt-123/cancel.json',
            'parameters' => ['token' => str_repeat('B', 30)]
        ]
        && ($emergencyPushover->TestAttributes()['PushoverEmergencyReceipt'] ?? 'missing') === '',
    'Disarming must cancel Pushover emergency retries and clear the persisted receipt after success.'
);

// Symcon persists each row of the current escalation form as one flat action.
$testActions = [];
$testValues[4001] = false;
$flatSignalGenerator = new OpenHomeAlarm();
$flatSignalGenerator->Create();
$flatSignalGenerator->TestSetPropertyInteger('ExitDelaySeconds', 0);
$flatSignalGenerator->TestSetPropertyInteger('EntryDelaySeconds', 0);
$flatSignalGenerator->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'         => true,
    'Name'            => 'Form siren',
    'DelaySeconds'    => 0,
    'Action'          => ['actionID' => '{FORM-SIREN}', 'parameters' => ['VALUE' => true]],
    'ResetMode'       => 1,
    'ResetAction'     => '',
    'SignalGenerator' => true
]], JSON_THROW_ON_ERROR));
$flatSignalGenerator->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($flatSignalGenerator->ArmAway(), 'The flat-form signal-generator test must arm successfully.');
$testValues[4001] = true;
$flatSignalGenerator->MessageSink(31, 4001, VM_UPDATE, [true, true, false]);
$flatSignalState = json_decode($flatSignalGenerator->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    count($testActions) === 1
        && $testActions[0]['parameters']['VALUE'] === true
        && $flatSignalState['Alarm']['SignalGeneratorActive'] === true
        && $flatSignalState['Capabilities']['CanStopSignalGenerator'] === true,
    'A signal generator saved by the real Symcon form must expose its separate stop control.'
);
$flatSignalGenerator->TestSetPropertyString('DisarmCode', '1234');
assertAlarmAction(
    !$flatSignalGenerator->StopSignalGeneratorWithCode('0000') && count($testActions) === 1,
    'A configured code must reject stopping a signal generator without the correct code.'
);
assertAlarmAction(
    $flatSignalGenerator->StopSignalGeneratorWithCode('1234'),
    'The flat-form signal generator must be stoppable with the configured code.'
);
assertAlarmAction(
    count($testActions) === 2 && $testActions[1]['parameters']['VALUE'] === false,
    'Stopping a flat-form signal generator must execute its inverse Boolean action.'
);

// One escalation step may execute multiple actions and automatically invert Boolean set-value actions on reset.
$testActions = [];
$testValues[4001] = false;
$multiEscalation = new OpenHomeAlarm();
$multiEscalation->Create();
$multiEscalation->TestSetPropertyInteger('ExitDelaySeconds', 0);
$multiEscalation->TestSetPropertyInteger('EntryDelaySeconds', 0);
$multiEscalation->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'      => true,
    'Name'         => 'Outputs',
    'DelaySeconds' => 0,
    'Actions'      => [
        [
            'Enabled'      => true,
            'Name'         => 'Light',
            'Action'       => ['actionID' => '{LIGHT}', 'parameters' => ['VALUE' => true]],
            'ResetEnabled' => true
        ],
        [
            'Enabled'         => true,
            'Name'            => 'Siren',
            'Action'          => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]],
            'ResetEnabled'    => true,
            'SignalGenerator' => true
        ],
        [
            'Enabled'     => true,
            'Name'        => 'Shutter',
            'Action'      => ['actionID' => '{SHUTTER}', 'parameters' => ['VALUE' => 2]],
            'ResetMode'   => 2,
            'ResetAction' => ['actionID' => '{SHUTTER}', 'parameters' => ['VALUE' => 0]]
        ]
    ]
]], JSON_THROW_ON_ERROR));
$multiEscalation->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($multiEscalation->ArmAway(), 'Multiple-action escalation test must arm successfully.');
$testValues[4001] = true;
$multiEscalation->MessageSink(32, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    count($testActions) === 3
    && array_column($testActions, 'actionID') === ['{LIGHT}', '{SIREN}', '{SHUTTER}']
    && array_column(array_column($testActions, 'parameters'), 'VALUE') === [true, true, 2],
    'A due escalation step must execute all configured actions.'
);
$signalGeneratorState = json_decode($multiEscalation->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $signalGeneratorState['Alarm']['SignalGeneratorActive'] === true
    && $signalGeneratorState['Capabilities']['CanStopSignalGenerator'] === true,
    'A successfully executed signal generator must publish its active state and remain stoppable.'
);
assertAlarmAction($multiEscalation->StopSignalGenerator(), 'An active signal generator must be stoppable without resetting the alarm output.');
assertAlarmAction(
    count($testActions) === 4
    && $testActions[3]['actionID'] === '{SIREN}'
    && $testActions[3]['parameters']['VALUE'] === false,
    'Stopping the signal generator must execute only the siren reset action.'
);
$multiEscalationState = json_decode($multiEscalation->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $multiEscalationState['Alarm']['OutputActive'] === true
    && $multiEscalationState['Alarm']['SignalGeneratorActive'] === false
    && $multiEscalationState['Capabilities']['CanStopSignalGenerator'] === false,
    'Silencing a signal generator must retain the alarm output while hiding the already consumed silence control.'
);
assertAlarmAction($multiEscalation->ResetAlarmOutput(), 'Multiple escalation actions must remain resettable.');
assertAlarmAction(
    count($testActions) === 6
    && array_column(array_slice($testActions, 4), 'actionID') === ['{SHUTTER}', '{LIGHT}']
    && array_column(array_column(array_slice($testActions, 4), 'parameters'), 'VALUE') === [0, false],
    'Reset must preserve an already silenced signal generator and reset the remaining actions in reverse execution order.'
);

// The shared signal-generator state must only expose the stop control in an
// area whose alarm output is active.
$testActions = [];
$testValues[4001] = false;
$areaSignalGenerator = new OpenHomeAlarm();
$areaSignalGenerator->Create();
$areaSignalGenerator->TestSetPropertyInteger('ExitDelaySeconds', 0);
$areaSignalGenerator->TestSetPropertyInteger('EntryDelaySeconds', 0);
$areaSignalGenerator->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"Main area","Default":true},{"Enabled":true,"ID":"schuppen","Name":"Schuppen","Default":false}]'
);
$areaSignalGenerator->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'      => true,
    'Name'         => 'Area output',
    'DelaySeconds' => 0,
    'Actions'      => [[
        'Enabled'         => true,
        'Name'            => 'Area siren',
        'Action'          => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]],
        'ResetEnabled'    => true,
        'SignalGenerator' => true
    ]]
]], JSON_THROW_ON_ERROR));
$areaSignalGenerator->TestSetPropertyString(
    'Sensors',
    json_encode([
        array_merge(alarmActionSensor(4001, false), ['PartitionID' => 'schuppen'])
    ], JSON_THROW_ON_ERROR)
);
assertAlarmAction(
    $areaSignalGenerator->ArmPartition('main', 'away'),
    'The area signal-generator test must arm all areas through main.'
);
$testValues[4001] = true;
$areaSignalGenerator->MessageSink(33, 4001, VM_UPDATE, [true, true, false]);
$areaSignalState = json_decode($areaSignalGenerator->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $areaSignalState['Alarm']['SignalGeneratorActive'] === true
    && $areaSignalState['Partitions']['schuppen']['Alarm']['SignalGeneratorActive'] === true
    && $areaSignalState['Partitions']['schuppen']['Capabilities']['CanStopSignalGenerator'] === true
    && $areaSignalState['Partitions']['main']['Alarm']['SignalGeneratorActive'] === false
    && $areaSignalState['Partitions']['main']['Capabilities']['CanStopSignalGenerator'] === false,
    'The signal-generator control must follow the alarmed area instead of the currently selected area.'
);

// A running alarm must retain its dedicated signal-generator control even when
// an update or restored installation has lost the escalation runtime cache.
$testActions = [];
$testValues[4001] = false;
$missingEscalationRuntime = new OpenHomeAlarm();
$missingEscalationRuntime->Create();
$missingEscalationRuntime->TestSetPropertyInteger('ExitDelaySeconds', 0);
$missingEscalationRuntime->TestSetPropertyInteger('EntryDelaySeconds', 0);
$missingEscalationRuntime->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'      => true,
    'Name'         => 'Outputs',
    'DelaySeconds' => 0,
    'Actions'      => [[
        'Enabled'         => true,
        'Name'            => 'Siren',
        'Action'          => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]],
        'ResetEnabled'    => true,
        'SignalGenerator' => true
    ]]
]], JSON_THROW_ON_ERROR));
$missingEscalationRuntime->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($missingEscalationRuntime->ArmAway(), 'Missing-runtime signal-generator test must arm successfully.');
$testValues[4001] = true;
$missingEscalationRuntime->MessageSink(32, 4001, VM_UPDATE, [true, true, false]);
$missingEscalationRuntime->TestSetAttributeString('AlarmEscalationRuntime', '[]');
$missingRuntimeState = json_decode($missingEscalationRuntime->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $missingRuntimeState['Alarm']['SignalGeneratorActive'] === true
    && $missingRuntimeState['Capabilities']['CanStopSignalGenerator'] === true,
    'The explicit signal-generator state must remain available when the escalation runtime cache is missing.'
);
assertAlarmAction(
    $missingEscalationRuntime->StopSignalGenerator()
    && count($testActions) === 2
    && $testActions[1]['actionID'] === '{SIREN}'
    && $testActions[1]['parameters']['VALUE'] === false,
    'Stopping without a runtime cache must execute the configured signal-generator reset action.'
);
$missingRuntimeState = json_decode($missingEscalationRuntime->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $missingRuntimeState['Alarm']['SignalGeneratorActive'] === false
    && $missingRuntimeState['Capabilities']['CanStopSignalGenerator'] === false,
    'The signal-generator control must disappear after the configured fallback reset was executed.'
);

// Silencing a delayed signal generator must prevent it from starting later in
// the same alarm cycle.
$testActions = [];
$testValues[4001] = false;
$pendingSignalGenerator = new OpenHomeAlarm();
$pendingSignalGenerator->Create();
$pendingSignalGenerator->TestSetPropertyInteger('ExitDelaySeconds', 0);
$pendingSignalGenerator->TestSetPropertyInteger('EntryDelaySeconds', 0);
$pendingSignalGenerator->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'      => true,
    'Name'         => 'Delayed output',
    'DelaySeconds' => 60,
    'Actions'      => [[
        'Enabled'         => true,
        'Name'            => 'Delayed siren',
        'Action'          => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]],
        'ResetEnabled'    => true,
        'SignalGenerator' => true
    ]]
]], JSON_THROW_ON_ERROR));
$pendingSignalGenerator->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($pendingSignalGenerator->ArmAway(), 'Pending signal-generator test must arm successfully.');
$testValues[4001] = true;
$pendingSignalGenerator->MessageSink(32, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    $pendingSignalGenerator->StopSignalGenerator()
    && count($testActions) === 1
    && $testActions[0]['parameters']['VALUE'] === false,
    'A pending signal generator must be silenced through its configured reset action.'
);
$pendingRuntime = json_decode($pendingSignalGenerator->TestAttributes()['AlarmEscalationRuntime'], true, 512, JSON_THROW_ON_ERROR);
$pendingRuntime['StartedAt'] = time() - 61;
$pendingSignalGenerator->TestSetAttributeString('AlarmEscalationRuntime', json_encode($pendingRuntime, JSON_THROW_ON_ERROR));
$pendingSignalGenerator->ProcessAlarmEscalation();
assertAlarmAction(
    count($testActions) === 1,
    'A signal generator silenced earlier in the alarm cycle must not start when its delay expires.'
);

// Disarming directly from Alarm must execute the same escalation reset actions.
$testActions = [];
$testValues[4001] = false;
$disarmEscalation = new OpenHomeAlarm();
$disarmEscalation->Create();
$disarmEscalation->TestSetPropertyInteger('ExitDelaySeconds', 0);
$disarmEscalation->TestSetPropertyInteger('EntryDelaySeconds', 0);
$disarmEscalation->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'      => true,
    'Name'         => 'Disarm outputs',
    'DelaySeconds' => 0,
    'Actions'      => [
        [
            'Enabled'     => true,
            'Name'        => 'Light',
            'Action'      => ['actionID' => '{LIGHT}', 'parameters' => ['VALUE' => true]],
            'ResetMode'   => 1,
            'ResetAction' => ''
        ],
        [
            'Enabled'     => true,
            'Name'        => 'Shutter',
            'Action'      => ['actionID' => '{SHUTTER}', 'parameters' => ['VALUE' => 2]],
            'ResetMode'   => 2,
            'ResetAction' => ['actionID' => '{SHUTTER}', 'parameters' => ['VALUE' => 0]]
        ]
    ]
]], JSON_THROW_ON_ERROR));
$disarmEscalation->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($disarmEscalation->ArmAway(), 'Disarm escalation test must arm successfully.');
$testValues[4001] = true;
$disarmEscalation->MessageSink(33, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction($disarmEscalation->Disarm(), 'Disarming an active alarm must succeed.');
assertAlarmAction(
    count($testActions) === 4
    && array_column($testActions, 'actionID') === ['{LIGHT}', '{SHUTTER}', '{SHUTTER}', '{LIGHT}']
    && array_column(array_column($testActions, 'parameters'), 'VALUE') === [true, 2, 0, false],
    'Disarming must execute custom and inverted escalation reset actions in reverse execution order.'
);

// ApplyChanges and a service restart use the persisted absolute start without repeating completed steps.
$testActions = [];
$testValues[4001] = false;
$restoredEscalation = new OpenHomeAlarm();
$restoredEscalation->Create();
$restoredEscalation->TestSetPropertyInteger('ExitDelaySeconds', 0);
$restoredEscalation->TestSetPropertyInteger('EntryDelaySeconds', 0);
$restoredEscalation->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => true, 'Name' => 'Restored', 'DelaySeconds' => 60, 'Action' => $delayedEscalationAction]
], JSON_THROW_ON_ERROR));
$restoredEscalation->TestSetPropertyString(
    'Sensors',
    json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR)
);
assertAlarmAction($restoredEscalation->ArmAway(), 'Restart escalation test must arm successfully.');
$testValues[4001] = true;
$restoredEscalation->MessageSink(31, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction($testActions === [], 'A future escalation step must not execute at alarm start.');
$restoredRuntime = json_decode(
    (string) ($restoredEscalation->TestAttributes()['AlarmEscalationRuntime'] ?? '[]'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$restoredRuntime['StartedAt'] = time() - 120;
$restoredEscalation->TestSetAttributeString(
    'AlarmEscalationRuntime',
    json_encode($restoredRuntime, JSON_THROW_ON_ERROR)
);
$restoredEscalation->ApplyChanges();
assertAlarmAction(
    count($testActions) === 1
    && $testActions[0]['actionID'] === '{55555555-5555-5555-5555-555555555555}',
    'ApplyChanges must execute an overdue persisted escalation step once.'
);
$restoredEscalation->ApplyChanges();
assertAlarmAction(count($testActions) === 1, 'Repeated recovery must not repeat an executed escalation step.');

$form = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/form.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertAlarmAction(
    findAlarmActionFormField($form['elements'] ?? [], 'AlarmAction') === null
    && findAlarmActionFormField($form['elements'] ?? [], 'AlarmResetAction') === null
    && findAlarmActionFormField($form['elements'] ?? [], 'DisarmAfterAlarmAction') === null
    && findAlarmActionFormField($form['elements'] ?? [], 'FaultAction') !== null
    && findAlarmActionFormField($form['elements'] ?? [], 'FaultClearedAction') !== null
    && findAlarmActionFormField($form['elements'] ?? [], 'FullyDisarmedAction') !== null
    && findAlarmActionFormField($form['elements'] ?? [], 'CountdownStartAction') !== null
    && findAlarmActionFormField($form['elements'] ?? [], 'CountdownAction') !== null
    && findAlarmActionFormField($form['elements'] ?? [], 'CountdownEndAction') !== null,
    'Removed global alarm-action selectors must be absent from the configuration form.'
);
assertAlarmAction(
    findAlarmActionFormField($form['elements'] ?? [], 'AlarmActionEnabled') === null
    && findAlarmActionFormField($form['elements'] ?? [], 'AlarmResetActionEnabled') === null
    && findAlarmActionFormField($form['elements'] ?? [], 'DisarmAfterAlarmActionEnabled') === null,
    'Global alarm-action configuration must be removed completely.'
);
foreach (['FaultAction', 'FaultClearedAction', 'FullyDisarmedAction', 'CountdownStartAction', 'CountdownAction', 'CountdownEndAction'] as $actionName) {
    $action = findAlarmActionFormField($form['elements'] ?? [], $actionName);
    assertAlarmAction(
        is_array($action)
        && ($action['type'] ?? null) === 'List'
        && ($action['add'] ?? null) === true
        && ($action['delete'] ?? null) === true,
        'Optional action ' . $actionName . ' must be an empty-safe native action List.'
    );
}

$dynamicFormInstance = new OpenHomeAlarm();
$dynamicFormInstance->Create();
$dynamicFormInstance->TestSetPropertyString('CountdownStartAction', $countdownStartAction);
$dynamicFormInstance->TestSetPropertyString('CountdownAction', $countdownAction);
$dynamicFormInstance->TestSetPropertyString('CountdownEndAction', $countdownEndAction);
$dynamicFormInstance->TestSetPropertyString('FullyDisarmedAction', $fullyDisarmedAction);
$dynamicFormInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'      => true,
    'Name'         => 'Legacy step',
    'DelaySeconds' => 0,
    'Action'       => $alarmAction
]], JSON_THROW_ON_ERROR));
$dynamicForm = json_decode($dynamicFormInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
foreach ([
    'OpenHomeAlarmTileColorGuide'    => 'color-guide-tile.image',
    'OpenHomeAlarmIPSViewColorGuide' => 'color-guide-ipsview.image'
] as $guideName => $assetName) {
    $guideImage = findAlarmActionFormField($dynamicForm['elements'] ?? [], $guideName);
    assertAlarmAction(
        is_array($guideImage)
        && ($guideImage['type'] ?? null) === 'Image'
        && ($guideImage['width'] ?? null) === '100%'
        && ($guideImage['image'] ?? null) === trim((string) file_get_contents(
            dirname(__DIR__) . '/OpenHomeAlarm/visualization/' . $assetName
        )),
        'GetConfigurationForm must embed the responsive ' . $guideName . ' asset exactly once.'
    );
}
assertAlarmAction(
    findAlarmActionFormField($dynamicForm['elements'] ?? [], 'AlarmAction') === null,
    'GetConfigurationForm must not expose removed global alarm-action fields.'
);
$dynamicEscalationList = findAlarmActionFormField($dynamicForm['elements'] ?? [], 'AlarmEscalationSteps');
$dynamicEscalationValues = $dynamicEscalationList['values'] ?? [];
assertAlarmAction(
    count($dynamicEscalationValues) === 1
    && ($dynamicEscalationValues[0]['Name'] ?? null) === 'Legacy step'
    && ($dynamicEscalationValues[0]['Action'] ?? null) === $alarmAction
    && ($dynamicEscalationValues[0]['ResetMode'] ?? null) === 0
    && ($dynamicEscalationValues[0]['ResetAction'] ?? null) === ''
    && ($dynamicEscalationValues[0]['ApplicableTo'] ?? null) === 'always'
    && ($dynamicEscalationValues[0]['ApplyHome'] ?? null) === true
    && ($dynamicEscalationValues[0]['ApplyAway'] ?? null) === true
    && ($dynamicEscalationValues[0]['ApplyNight'] ?? null) === true
    && ($dynamicEscalationValues[0]['ApplyAlwaysActive'] ?? null) === true,
    'GetConfigurationForm must expose a legacy single action as one directly editable escalation row.'
);
$legacySignalFormInstance = new OpenHomeAlarm();
$legacySignalFormInstance->Create();
$legacySignalFormInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'         => true,
    'Name'            => 'Legacy siren',
    'DelaySeconds'    => 0,
    'Action'          => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]],
    'ResetMode'       => 1,
    'SignalGenerator' => true,
    'ApplicableTo'    => 'always'
]], JSON_THROW_ON_ERROR));
$legacySignalForm = json_decode($legacySignalFormInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    (findAlarmActionFormField($legacySignalForm['elements'] ?? [], 'AlarmEscalationSteps')['values'][0]['ApplicableTo'] ?? null) === 'normal',
    'Existing signal generators set to Always must display their effective normal-only behavior.'
);
$incompleteEscalationFormInstance = new OpenHomeAlarm();
$incompleteEscalationFormInstance->Create();
$incompleteEscalationFormInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    [
        'Enabled'         => true,
        'Name'            => 'Siren',
        'DelaySeconds'    => 0,
        'Action'          => $alarmAction,
        'ResetMode'       => 0,
        'ResetAction'     => '',
        'SignalGenerator' => true,
        'ApplicableTo'    => 'always'
    ],
    [
        'Enabled'         => true,
        'Name'            => 'Light',
        'DelaySeconds'    => 0,
        'Action'          => $alarmAction,
        'ResetMode'       => 2,
        'ResetAction'     => '',
        'SignalGenerator' => false
    ]
], JSON_THROW_ON_ERROR));
$incompleteEscalationForm = json_decode(
    $incompleteEscalationFormInstance->GetConfigurationForm(),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$incompleteEscalationValues = findAlarmActionFormField(
    $incompleteEscalationForm['elements'] ?? [],
    'AlarmEscalationSteps'
)['values'] ?? [];
assertAlarmAction(
    count($incompleteEscalationValues) === 2
    && ($incompleteEscalationValues[0]['SignalGenerator'] ?? null) === true
    && ($incompleteEscalationValues[0]['ApplicableTo'] ?? null) === 'normal'
    && ($incompleteEscalationValues[0]['ResetMode'] ?? null) === 0
    && ($incompleteEscalationValues[1]['ResetMode'] ?? null) === 2
    && ($incompleteEscalationValues[1]['ResetAction'] ?? null) === '',
    'Incomplete signal-generator and custom-reset rows must remain editable without breaking the configuration form.'
);
$automaticResetForm = $dynamicFormInstance->GetAlarmEscalationEditForm([
    'ResetMode' => 1
]);
assertAlarmAction(
    findAlarmActionFormField($automaticResetForm, 'ResetAction') === null,
    'Boolean automatic reset must omit the custom SelectAction so an empty action cannot fail validation.'
);
$normalActionForm = $dynamicFormInstance->GetAlarmEscalationEditForm([
    'SignalGenerator' => false,
    'ApplicableTo'    => 'silent',
    'ApplyAway'       => false
]);
$normalApplicability = findAlarmActionFormField($normalActionForm, 'ApplicableTo');
assertAlarmAction(
    ($normalApplicability['visible'] ?? null) === true
    && ($normalApplicability['value'] ?? null) === 'silent'
    && array_column($normalApplicability['options'] ?? [], 'caption') === [
        'Normal only', 'Silent only', 'Normal and silent'
    ]
    && (findAlarmActionFormField($normalActionForm, 'SignalGeneratorApplicabilityHint')['visible'] ?? null) === false,
    'Non-signal actions must offer explicit normal, silent and shared applicability choices.'
);
assertAlarmAction(
    (findAlarmActionFormField($normalActionForm, 'ApplyHome')['value'] ?? null) === true
    && (findAlarmActionFormField($normalActionForm, 'ApplyAway')['value'] ?? null) === false
    && (findAlarmActionFormField($normalActionForm, 'ApplyNight')['value'] ?? null) === true
    && (findAlarmActionFormField($normalActionForm, 'ApplyAlwaysActive')['value'] ?? null) === true,
    'The escalation editor must preserve every source-category checkbox and default missing legacy fields to enabled.'
);
$signalActionForm = $dynamicFormInstance->GetAlarmEscalationEditForm([
    'SignalGenerator' => true,
    'ApplicableTo'    => 'always'
]);
assertAlarmAction(
    (findAlarmActionFormField($signalActionForm, 'ApplicableTo')['visible'] ?? null) === false
    && (findAlarmActionFormField($signalActionForm, 'ApplicableTo')['value'] ?? null) === 'normal'
    && (findAlarmActionFormField($signalActionForm, 'SignalGeneratorApplicabilityHint')['visible'] ?? null) === true
    && (findAlarmActionFormField($signalActionForm, 'SignalGenerator')['onChange'] ?? null)
        === 'OHA_UpdateAlarmEscalationApplicabilityForm($id, $SignalGenerator);',
    'Signal generators must hide the redundant choice and explain their fixed normal-alarm behavior.'
);
$dynamicFormInstance->UpdateAlarmEscalationApplicabilityForm(true);
assertAlarmAction(
    array_slice($dynamicFormInstance->TestFormUpdates(), -3) === [
        ['field' => 'ApplicableTo', 'parameter' => 'value', 'value' => 'normal'],
        ['field' => 'ApplicableTo', 'parameter' => 'visible', 'value' => false],
        ['field' => 'SignalGeneratorApplicabilityHint', 'parameter' => 'visible', 'value' => true]
    ],
    'Enabling the signal-generator switch must immediately force normal applicability and hide the choice.'
);
$dynamicFormInstance->UpdateAlarmEscalationApplicabilityForm(false);
assertAlarmAction(
    array_slice($dynamicFormInstance->TestFormUpdates(), -2) === [
        ['field' => 'ApplicableTo', 'parameter' => 'visible', 'value' => true],
        ['field' => 'SignalGeneratorApplicabilityHint', 'parameter' => 'visible', 'value' => false]
    ],
    'Disabling the signal-generator switch must restore the applicability choice.'
);
$customResetForm = $dynamicFormInstance->GetAlarmEscalationEditForm([
    'ResetMode'   => 2,
    'ResetAction' => json_encode([
        'actionID'   => '{SHUTTER}',
        'parameters' => ['VALUE' => 0]
    ], JSON_THROW_ON_ERROR)
]);
$customResetSelector = findAlarmActionFormField($customResetForm, 'ResetAction');
assertAlarmAction(
    is_array($customResetSelector)
    && ($customResetSelector['type'] ?? null) === 'SelectAction'
    && ($customResetSelector['targetID'] ?? null) === -2
    && json_decode((string) ($customResetSelector['value'] ?? ''), true, 512, JSON_THROW_ON_ERROR) === [
        'actionID'   => '{SHUTTER}',
        'parameters' => ['VALUE' => 0]
    ],
    'A custom reset mode must expose its stored native Symcon reset action selector.'
);

assertAlarmAction(
    findAlarmActionFormField($dynamicForm['elements'] ?? [], 'AlarmResetAction') === null,
    'Removed global alarm-reset selectors must never be injected.'
);

$dynamicForm = json_decode($dynamicFormInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$expansionPanels = collectAlarmActionExpansionPanels($dynamicForm['elements'] ?? []);
assertAlarmAction(
    $expansionPanels !== []
        && array_filter($expansionPanels, static fn (array $panel): bool => ($panel['expanded'] ?? false) !== false) === [],
    'Every configuration expansion panel must be collapsed initially.'
);
$alarmNotificationPanels = array_values(array_filter(
    $expansionPanels,
    static fn (array $panel): bool => ($panel['caption'] ?? null) === 'Alarm notifications'
));
assertAlarmAction(
    count($alarmNotificationPanels) === 1
        && array_map(
            static fn (array $panel): mixed => $panel['caption'] ?? null,
            array_values(array_filter(
                $alarmNotificationPanels[0]['items'] ?? [],
                static fn (mixed $item): bool => is_array($item) && ($item['type'] ?? null) === 'ExpansionPanel'
            ))
        ) === ['Symcon push notifications', 'Pushover (direct)'],
    'Alarm notifications must group the native Symcon push and direct Pushover settings as separate topics.'
);
foreach ([
    'PushoverNotificationMode',
    'PushoverNotificationApplicableTo',
    'PushoverApplicationToken',
    'PushoverUserKey',
    'PushoverDevice',
    'PushoverPriority',
    'PushoverSound',
    'PushoverDelaySeconds',
    'PushoverEmergencyRetrySeconds',
    'PushoverEmergencyExpireSeconds'
] as $pushoverFieldName) {
    assertAlarmAction(
        findAlarmActionFormField($dynamicForm['elements'] ?? [], $pushoverFieldName) !== null,
        'The configuration form must expose every direct Pushover setting.'
    );
}
foreach (['PushNotificationApplicableTo', 'PushoverNotificationApplicableTo'] as $applicabilityFieldName) {
    $field = findAlarmActionFormField($dynamicForm['elements'] ?? [], $applicabilityFieldName);
    assertAlarmAction(
        ($field['type'] ?? null) === 'Select'
        && array_column($field['options'] ?? [], 'value') === ['normal', 'silent', 'always'],
        'Each notification channel must independently offer normal, silent and combined alarm responses.'
    );
}
$pushTileField = findAlarmActionFormField($dynamicForm['elements'] ?? [], 'PushNotificationTileID');
assertAlarmAction(
    ($pushTileField['type'] ?? null) === 'SelectInstance'
        && ($pushTileField['validModules'] ?? null) === ['{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}'],
    'The native push target must be selected from the available tile visualization instances.'
);
$moduleReadme = (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/README.md');
assertAlarmAction(
    str_contains($moduleReadme, 'direkt aus dem Symcon-Instanzbaum')
        && str_contains($moduleReadme, '#### Pushover direkt verwenden')
        && str_contains($moduleReadme, 'OHA_TestPushover($InstanzID)')
        && str_contains($moduleReadme, 'Notfall mit Quittierung (`2`)')
        && str_contains($moduleReadme, 'Konfigurationssicherung enthält sie'),
    'The module README must document direct Pushover setup, priorities, testing and credential handling.'
);
$dynamicCountdownAction = findAlarmActionFormField($dynamicForm['elements'] ?? [], 'CountdownAction');
$dynamicCountdownStartAction = findAlarmActionFormField($dynamicForm['elements'] ?? [], 'CountdownStartAction');
$dynamicFullyDisarmedAction = findAlarmActionFormField($dynamicForm['elements'] ?? [], 'FullyDisarmedAction');
assertAlarmAction(
    is_array($dynamicCountdownStartAction)
    && ($dynamicCountdownStartAction['type'] ?? null) === 'List'
    && ($dynamicCountdownStartAction['values'][0]['Name'] ?? null) === 'Configured action'
    && ($dynamicCountdownStartAction['values'][0]['Action'] ?? null) === $countdownStartAction
    && is_array($dynamicCountdownAction)
    && ($dynamicCountdownAction['type'] ?? null) === 'List'
    && ($dynamicCountdownAction['values'][0]['Name'] ?? null) === 'Configured action'
    && ($dynamicCountdownAction['values'][0]['Action'] ?? null) === $countdownAction,
    'GetConfigurationForm must migrate a previously configured optional action into its editable List.'
);
assertAlarmAction(
    is_array($dynamicFullyDisarmedAction)
    && ($dynamicFullyDisarmedAction['type'] ?? null) === 'List'
    && ($dynamicFullyDisarmedAction['values'][0]['Name'] ?? null) === 'Configured action'
    && ($dynamicFullyDisarmedAction['values'][0]['Action'] ?? null) === $fullyDisarmedAction,
    'GetConfigurationForm must expose the configured post-disarm action as an editable List.'
);

$lockedFormInstance = new OpenHomeAlarm();
$lockedFormInstance->Create();
$lockedFormInstance->TestSetCurrentValue('Mode', 2);
$lockedFormInstance->TestSetCurrentValue('State', 2);
$lockedForm = json_decode($lockedFormInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$updateWarning = findAlarmActionFormField($lockedForm['elements'], 'ArmedUpdateWarning');
assertAlarmAction(
    ($updateWarning['type'] ?? null) === 'Label'
        && str_contains($updateWarning['caption'] ?? '', 'ALL alarm partitions must be disarmed')
        && str_contains($updateWarning['caption'] ?? '', 'Module Control')
        && str_contains($updateWarning['caption'] ?? '', 'Symcon Module Store'),
    'An active partition must show the update warning at the top of the configuration form.'
);
$disarmedWarningInstance = new OpenHomeAlarm();
$disarmedWarningInstance->Create();
$disarmedForm = json_decode($disarmedWarningInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    findAlarmActionFormField($disarmedForm['elements'], 'ArmedUpdateWarning') === null,
    'The conditional update warning must be absent when all partitions are disarmed.'
);
foreach (['Partitions', 'ExitDelaySeconds', 'CountdownStartAction', 'CountdownAction', 'CountdownEndAction', 'FullyDisarmedAction', 'AlarmEscalationSteps', 'AutoRearmAfterAlarm', 'PushNotificationApplicableTo', 'PushoverNotificationMode', 'PushoverNotificationApplicableTo'] as $fieldName) {
    $field = findAlarmActionFormField($lockedForm['elements'] ?? [], $fieldName);
    assertAlarmAction(
        is_array($field) && ($field['enabled'] ?? null) === false,
        'Every alarm configuration field must be disabled while an alarm partition is active.'
    );
}
$lockedCountdown = findAlarmActionFormField($lockedForm['elements'] ?? [], 'CountdownAction');
assertAlarmAction(
    ($lockedCountdown['add'] ?? null) === false && ($lockedCountdown['delete'] ?? null) === false,
    'Active alarm partitions must disable adding and deleting optional actions.'
);
assertAlarmAction(
    str_contains((string) ($lockedForm['elements'][0]['caption'] ?? ''), 'instance configuration is locked'),
    'The locked configuration form must explain that disarming is required before editing alarm settings.'
);
$reloadCountBeforeRejectedChange = count($lockedFormInstance->TestReloadedForms());
$testPendingConfigurationChanges = true;
$resetCountBeforeRejectedChange = $testResetConfigurationChanges;
$lockedFormInstance->ApplyChanges();
assertAlarmAction(
    $testPendingConfigurationChanges === false
        && $testResetConfigurationChanges === $resetCountBeforeRejectedChange + 1,
    'ApplyChanges must discard pending configuration changes when an alarm partition became active.'
);
assertAlarmAction(
    count($lockedFormInstance->TestReloadedForms()) === $reloadCountBeforeRejectedChange + 1,
    'Rejecting a stale configuration form must reload it with the active-state lock.'
);

// Reproduce an older v2 snapshot: the optional post-disarm action was not included.
$snapshotInstance = new OpenHomeAlarm();
$snapshotInstance->Create();
$snapshotInstance->ApplyChanges();
$currentSnapshot = $snapshotInstance->TestAttributes()['AppliedSecurityConfiguration'];
$currentSecurity = json_decode(substr($currentSnapshot, 3), true, 512, JSON_THROW_ON_ERROR);
$legacySecurity = $currentSecurity;
unset($legacySecurity['FullyDisarmedAction']);
$legacySnapshot = 'v2:' . json_encode($legacySecurity, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$legacyPersistence = ['configuration' => $currentSecurity, 'attributes' => ['AppliedSecurityConfiguration' => $legacySnapshot, 'Other' => 'keep']];

$snapshotInstance->TestSetAttributeString('AppliedSecurityConfiguration', $legacySnapshot);
$snapshotInstance->TestSetCurrentValue('Mode', 2);
$snapshotInstance->TestSetCurrentValue('State', 2);
$legacySnapshotBlocked = false;
try {
    $snapshotInstance->ApplyChanges();
} catch (RuntimeException $exception) {
    $legacySnapshotBlocked = str_contains($exception->getMessage(), 'all alarm partitions are disarmed');
}
assertAlarmAction($legacySnapshotBlocked, 'The old snapshot must reproduce the armed ApplyChanges guard failure before migration.');

$migratedSnapshotJSON = $snapshotInstance->Migrate(json_encode($legacyPersistence, JSON_THROW_ON_ERROR));
assertAlarmAction($migratedSnapshotJSON !== '', 'A legacy v2 snapshot missing FullyDisarmedAction must migrate.');
$migratedSnapshot = json_decode($migratedSnapshotJSON, true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $migratedSnapshot['attributes']['AppliedSecurityConfiguration'] === $currentSnapshot
        && $migratedSnapshot['configuration'] === $legacyPersistence['configuration']
        && $migratedSnapshot['attributes']['Other'] === 'keep',
    'Migration must add only the historic no-action baseline in the canonical position and preserve configuration.'
);
assertAlarmAction($snapshotInstance->Migrate($migratedSnapshotJSON) === '', 'Snapshot migration must be idempotent.');

$snapshotInstance->TestSetAttributeString('AppliedSecurityConfiguration', $migratedSnapshot['attributes']['AppliedSecurityConfiguration']);
$snapshotInstance->TestSetCurrentValue('Mode', 2);
$snapshotInstance->TestSetCurrentValue('State', 2);
$actionsBeforeSnapshotCheck = count($testActions);
$snapshotStateBefore = json_decode($snapshotInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
$snapshotInstance->ApplyChanges();
assertAlarmAction(count($testActions) === $actionsBeforeSnapshotCheck, 'Applying unchanged migrated settings must not execute alarm or disarm actions.');

$snapshotStateAfter = json_decode($snapshotInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction($snapshotStateBefore['State'] === $snapshotStateAfter['State'] && $snapshotStateBefore['Mode'] === $snapshotStateAfter['Mode'], 'Snapshot migration must preserve the existing armed mode and state.');

foreach (['FullyDisarmedAction' => $fullyDisarmedAction, 'Sensors' => '[{"VariableID":9999}]'] as $property => $value) {
    $snapshotInstance->TestSetPropertyString($property, $value);
    $blocked = false;
    try {
        $snapshotInstance->ApplyChanges();
    } catch (RuntimeException $exception) {
        $blocked = str_contains($exception->getMessage(), 'all alarm partitions are disarmed');
    }
    assertAlarmAction($blocked, 'Actual security changes must remain blocked after snapshot migration: ' . $property);
    assertAlarmAction($snapshotInstance->TestAttributes()['AppliedSecurityConfiguration'] === $currentSnapshot, 'Rejected changes must not rewrite the applied baseline.');
    $snapshotInstance->TestSetPropertyString($property, $currentSecurity[$property]);
}
$withNewAction = $legacyPersistence;
$withNewAction['configuration']['FullyDisarmedAction'] = $fullyDisarmedAction;
$withNewActionMigrated = json_decode($snapshotInstance->Migrate(json_encode($withNewAction, JSON_THROW_ON_ERROR)), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $withNewActionMigrated['configuration']['FullyDisarmedAction'] === $fullyDisarmedAction
        && json_decode(substr($withNewActionMigrated['attributes']['AppliedSecurityConfiguration'], 3), true, 512, JSON_THROW_ON_ERROR)['FullyDisarmedAction'] === 'false',
    'Migration must never adopt a newly configured action into the previously applied baseline.'
);
foreach (['v2:{invalid', 'v1:{}', 'v2:[]', 'v2:{}'] as $invalidSnapshot) {
    $invalidPersistence = $legacyPersistence;
    $invalidPersistence['attributes']['AppliedSecurityConfiguration'] = $invalidSnapshot;
    assertAlarmAction($snapshotInstance->Migrate(json_encode($invalidPersistence, JSON_THROW_ON_ERROR)) === '', 'Unrecognized or invalid snapshots must not acquire a new baseline.');
}
$existingActionSnapshot = $legacyPersistence;
$existingActionSnapshot['attributes']['AppliedSecurityConfiguration'] = 'v2:' . json_encode(array_replace($currentSecurity, ['FullyDisarmedAction' => $fullyDisarmedAction]), JSON_THROW_ON_ERROR);
assertAlarmAction($snapshotInstance->Migrate(json_encode($existingActionSnapshot, JSON_THROW_ON_ERROR)) === '', 'An existing post-disarm action in the snapshot must never be replaced.');

$lockTransitionInstance = new OpenHomeAlarm();
$lockTransitionInstance->Create();
$reloadCountBeforeArming = count($lockTransitionInstance->TestReloadedForms());
assertAlarmAction($lockTransitionInstance->ArmAway(), 'The form-lock transition test must arm successfully.');
$armedTransitionForm = json_decode($lockTransitionInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    findAlarmActionFormField($armedTransitionForm['elements'], 'ArmedUpdateWarning') !== null,
    'Arming must show the update warning in the reloaded form.'
);
assertAlarmAction(
    count($lockTransitionInstance->TestReloadedForms()) === $reloadCountBeforeArming + 1,
    'Arming must reload an already open configuration form so its fields become locked.'
);
$reloadCountBeforeDisarming = count($lockTransitionInstance->TestReloadedForms());
assertAlarmAction($lockTransitionInstance->Disarm(), 'The form-lock transition test must disarm successfully.');
$disarmedTransitionForm = json_decode($lockTransitionInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    findAlarmActionFormField($disarmedTransitionForm['elements'], 'ArmedUpdateWarning') === null,
    'Disarming all partitions must remove the conditional update warning.'
);
assertAlarmAction(
    count($lockTransitionInstance->TestReloadedForms()) === $reloadCountBeforeDisarming + 1,
    'Disarming must reload an already open configuration form so its fields become editable again.'
);
$optionalActionForm = $dynamicFormInstance->GetOptionalActionEditForm([
    'Action' => $countdownAction
]);
$optionalActionSelector = findAlarmActionFormField($optionalActionForm, 'Action');
assertAlarmAction(
    is_array($optionalActionSelector)
    && ($optionalActionSelector['type'] ?? null) === 'SelectAction'
    && ($optionalActionSelector['value'] ?? null) === $countdownAction,
    'Optional action editing must retain the previously selected native action.'
);

$locale = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/locale.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$translations = $locale['translations']['de'] ?? [];
foreach ([
    'Alarm escalation',
    'Alarm notifications',
    'Symcon push notifications',
    'Tile visualization',
    'Notify for alarm response',
    'Countdown output',
    'One-time action at countdown start',
    'Action during countdown (every second)',
    'One-time action at countdown end',
    'Actions on new fault',
    'Actions after all faults are cleared',
    'Configured action',
    'Optional. Runs exactly once when an entry or exit delay starts. Use it for a single beep, an announcement or to switch on a continuous signal. If the list is empty, no start action runs.',
    'Optional. Runs once for every remaining second while an entry or exit delay is active. Use it for a remaining-time announcement or a repeating signal. Scripts can read the remaining time, triggering sensor, arming mode and state through OHA_GetControlState(). If the list is empty, no per-second action runs.',
    'Optional. Runs exactly once when a started entry or exit delay ends, both after normal expiry and after controlled cancellation by disarming or granting passage. Use it to switch off a continuous signal, light or status output. If the list is empty, no end action runs.',
    'Optional: Add an action that runs once when a configured fault or a monitored sensor becomes faulty. Typical uses are a notification, spoken warning or warning light. An empty list runs no action.',
    'Optional: Add an action that runs once after the last active fault has been cleared. Typical uses are an all-clear notification or switching off a warning light. An empty list runs no action.'
] as $translationKey) {
    assertAlarmAction(isset($translations[$translationKey]), 'Missing German translation for ' . $translationKey . '.');
}

// A silent area keeps alarm state and notifications while selecting only silent
// and shared actions. A later normal area may start its own eligible actions.
$testActions = [];
$testPushNotifications = [];
$testValues[4001] = false;
$testValues[4002] = false;
$silentAreas = new OpenHomeAlarm();
$silentAreas->Create();
$silentAreas->TestSetPropertyInteger('ExitDelaySeconds', 0);
$silentAreas->TestSetPropertyInteger('EntryDelaySeconds', 0);
$silentAreas->TestSetPropertyInteger('PushNotificationMode', 1);
$silentAreas->TestSetPropertyInteger('PushNotificationTileID', 23456);
$silentAreas->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage', 'SilentByDefault' => true],
    ['Enabled' => true, 'ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
$silentAreas->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), ['PartitionID' => 'garage']),
    array_merge(alarmActionSensor(4002, false), ['PartitionID' => 'shed'])
], JSON_THROW_ON_ERROR));
$silentAreas->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => true, 'Name' => 'Siren', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'SignalGenerator' => true],
    ['Enabled' => true, 'Name' => 'Quiet', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{QUIET}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'ApplicableTo' => 'silent'],
    ['Enabled' => true, 'Name' => 'Normal', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{NORMAL}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'ApplicableTo' => 'normal'],
    ['Enabled' => true, 'Name' => 'Shared', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{SHARED}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'ApplicableTo' => 'always']
], JSON_THROW_ON_ERROR));
assertAlarmAction($silentAreas->ArmPartition('garage', 'away', 0), 'A silent-by-default area must arm.');
$silentState = json_decode($silentAreas->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $silentState['Partitions']['garage']['Silent'] === true
    && $silentState['Partitions']['garage']['SilentByDefault'] === true,
    'The selected silent response must be visible in the area control state.'
);
$testValues[4001] = true;
$silentAreas->MessageSink(50, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{QUIET}', '{SHARED}']
    && count($testPushNotifications) === 1,
    'A silent alarm must run quiet and shared actions plus push, without starting the siren.'
);
$silentAreas->ProcessAlarmEscalation();
assertAlarmAction(count($testActions) === 2, 'A silent alarm must not repeat actions during timer processing.');
$silentAreas->ApplyChanges();
$restoredSilentState = json_decode($silentAreas->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $restoredSilentState['Partitions']['garage']['Silent'] === true
    && count($testActions) === 2,
    'ApplyChanges must preserve the silent response and must not start or repeat alarm actions.'
);
assertAlarmAction($silentAreas->ArmPartition('shed', 'away', 0), 'A second, normal area must arm independently.');
$testValues[4002] = true;
$silentAreas->MessageSink(51, 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column(array_slice($testActions, 2), 'actionID') === ['{SIREN}', '{NORMAL}'],
    'A normal area joining an active silent alarm must start the newly applicable actions exactly once.'
);
$silentAreas->ResetAlarmOutputPartition('shed');
assertAlarmAction(
    array_column(array_slice($testActions, 4), 'actionID') === ['{NORMAL}', '{SIREN}']
    && array_column(array_column(array_slice($testActions, 4), 'parameters'), 'VALUE') === [false, false],
    'When only the silent area remains, reversible normal actions and the siren must stop.'
);
$remainingState = json_decode($silentAreas->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $remainingState['Alarm']['OutputActive'] === true
    && $remainingState['Alarm']['SignalGeneratorActive'] === false,
    'The silent alarm must remain active after the normal area output ends.'
);

$testPushNotifications = [];
$testValues[4001] = false;
$testValues[4002] = false;
$routedNotifications = new TestablePushoverOpenHomeAlarm();
$routedNotifications->Create();
$routedNotifications->TestSetPropertyInteger('ExitDelaySeconds', 0);
$routedNotifications->TestSetPropertyInteger('EntryDelaySeconds', 0);
$routedNotifications->TestSetPropertyInteger('PushNotificationMode', 1);
$routedNotifications->TestSetPropertyInteger('PushNotificationTileID', 23456);
$routedNotifications->TestSetPropertyString('PushNotificationApplicableTo', 'normal');
$routedNotifications->TestSetPropertyInteger('PushoverNotificationMode', 1);
$routedNotifications->TestSetPropertyString('PushoverNotificationApplicableTo', 'silent');
$routedNotifications->TestSetPropertyString('PushoverApplicationToken', str_repeat('N', 30));
$routedNotifications->TestSetPropertyString('PushoverUserKey', str_repeat('U', 30));
$routedNotifications->TestSetPropertyInteger('PushoverPriority', 2);
$routedNotifications->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage', 'SilentByDefault' => true],
    ['Enabled' => true, 'ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
$routedNotifications->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), ['PartitionID' => 'garage']),
    array_merge(alarmActionSensor(4002, false), ['PartitionID' => 'shed'])
], JSON_THROW_ON_ERROR));
$routedNotifications->TestQueuePushoverResponse('{"status":1,"request":"silent-request","receipt":"silent-receipt"}');
$routedNotifications->TestQueuePushoverResponse('{"status":1,"request":"cancel-request"}');
assertAlarmAction($routedNotifications->ArmPartition('garage', 'away', 0), 'Routed-notification test must arm the silent area.');
$testValues[4001] = true;
$routedNotifications->MessageSink(53, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    $testPushNotifications === []
    && count($routedNotifications->TestPushoverRequests()) === 1
    && ($routedNotifications->TestPushoverRequests()[0]['parameters']['title'] ?? null) === 'Intrusion alarm Garage!',
    'A silent alarm must send only the silent Pushover notification with the matching area.'
);
assertAlarmAction($routedNotifications->ArmPartition('shed', 'away', 0), 'Routed-notification test must arm the normal area.');
$testValues[4002] = true;
$routedNotifications->MessageSink(54, 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    count($testPushNotifications) === 1
    && $testPushNotifications[0]['title'] === 'Intrusion alarm Shed!'
    && count($routedNotifications->TestPushoverRequests()) === 1,
    'A later normal alarm must send only the normal push notification and not repeat Pushover.'
);
$routedNotifications->ResetAlarmOutputPartition('garage');
assertAlarmAction(
    count($routedNotifications->TestPushoverRequests()) === 2
    && $routedNotifications->TestPushoverRequests()[1]['url'] === 'https://api.pushover.net/1/receipts/silent-receipt/cancel.json'
    && ($routedNotifications->TestAttributes()['PushoverEmergencyReceipt'] ?? 'missing') === '',
    'Emergency Pushover retries must stop when no matching alarm area remains active.'
);

$testPushNotifications = [];
$testValues[4001] = false;
$testValues[4002] = false;
$delayedRoutedPush = new OpenHomeAlarm();
$delayedRoutedPush->Create();
$delayedRoutedPush->TestSetPropertyInteger('ExitDelaySeconds', 0);
$delayedRoutedPush->TestSetPropertyInteger('EntryDelaySeconds', 0);
$delayedRoutedPush->TestSetPropertyInteger('PushNotificationMode', 2);
$delayedRoutedPush->TestSetPropertyInteger('PushNotificationTileID', 23456);
$delayedRoutedPush->TestSetPropertyInteger('PushNotificationDelaySeconds', 60);
$delayedRoutedPush->TestSetPropertyString('PushNotificationApplicableTo', 'normal');
$delayedRoutedPush->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage', 'SilentByDefault' => true],
    ['Enabled' => true, 'ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
$delayedRoutedPush->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), ['PartitionID' => 'garage']),
    array_merge(alarmActionSensor(4002, false), ['PartitionID' => 'shed'])
], JSON_THROW_ON_ERROR));
assertAlarmAction($delayedRoutedPush->ArmPartition('garage', 'away', 0), 'Delayed routing test must arm the silent area.');
$testValues[4001] = true;
$delayedRoutedPush->MessageSink(55, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    $testPushNotifications === []
    && ($delayedRoutedPush->TestTimers()['AlarmEscalation']['interval'] ?? -1) === 0,
    'A non-matching silent alarm must not schedule a normal-only push notification.'
);
assertAlarmAction($delayedRoutedPush->ArmPartition('shed', 'away', 0), 'Delayed routing test must arm the normal area.');
$testValues[4002] = true;
$delayedRoutedPush->MessageSink(56, 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    ($delayedRoutedPush->TestTimers()['AlarmEscalation']['interval'] ?? 0) > 0,
    'A matching area joining the alarm must schedule its delayed push notification.'
);
$delayedRoutedPushRuntime = json_decode(
    (string) $delayedRoutedPush->TestAttributes()['AlarmEscalationRuntime'],
    true,
    512,
    JSON_THROW_ON_ERROR
);
$delayedRoutedPushRuntime['StartedAt'] = time() - 120;
$delayedRoutedPush->TestSetAttributeString(
    'AlarmEscalationRuntime',
    json_encode($delayedRoutedPushRuntime, JSON_THROW_ON_ERROR)
);
$delayedRoutedPush->ProcessAlarmEscalation();
assertAlarmAction(
    count($testPushNotifications) === 1
    && $testPushNotifications[0]['title'] === 'Intrusion alarm Shed!',
    'An elapsed normal-only push delay must name the matching normal area, not the silent area.'
);

$testActions = [];
$testValues[4001] = false;
$normalOverride = new OpenHomeAlarm();
$normalOverride->Create();
$normalOverride->TestSetPropertyInteger('ExitDelaySeconds', 0);
$normalOverride->TestSetPropertyInteger('EntryDelaySeconds', 0);
$normalOverride->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage', 'SilentByDefault' => true]
], JSON_THROW_ON_ERROR));
$normalOverride->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), ['PartitionID' => 'garage'])
], JSON_THROW_ON_ERROR));
$normalOverride->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'   => true, 'Name' => 'Siren', 'DelaySeconds' => 0,
    'Action'    => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]],
    'ResetMode' => 1, 'SignalGenerator' => true
]], JSON_THROW_ON_ERROR));
assertAlarmAction($normalOverride->ArmPartition('garage', 'away', 0, false), 'A command must override the silent area default.');
$testValues[4001] = true;
$normalOverride->MessageSink(52, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{SIREN}']
    && json_decode($normalOverride->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['garage']['Silent'] === false,
    'The normal override must enable the siren and remain visible in control state.'
);

$globalSilentDefaults = new OpenHomeAlarm();
$globalSilentDefaults->Create();
$globalSilentDefaults->TestSetPropertyInteger('ExitDelaySeconds', 0);
$globalSilentDefaults->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main', 'SilentByDefault' => true],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage', 'SilentByDefault' => false]
], JSON_THROW_ON_ERROR));
assertAlarmAction($globalSilentDefaults->ArmAway(0), 'Global arming with mixed area defaults must succeed.');
$mixedDefaultsState = json_decode($globalSilentDefaults->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $mixedDefaultsState['Partitions']['main']['Silent'] === true
    && $mixedDefaultsState['Partitions']['garage']['Silent'] === false,
    'Global arming without an override must respect each area default.'
);
assertAlarmAction($globalSilentDefaults->Disarm(), 'Global disarming before an override must succeed.');
assertAlarmAction($globalSilentDefaults->ArmAway(0, true), 'Global silent override must arm.');
$globalOverrideState = json_decode($globalSilentDefaults->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(
    $globalOverrideState['Partitions']['main']['Silent'] === true
    && $globalOverrideState['Partitions']['garage']['Silent'] === true,
    'A global explicit silent override must apply to every area.'
);

$testActions = [];
$testValues[4001] = false;
$silentAroundClock = new OpenHomeAlarm();
$silentAroundClock->Create();
$silentAroundClock->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main', 'SilentByDefault' => true]
], JSON_THROW_ON_ERROR));
$silentAroundClock->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), ['AlwaysActive' => true])
], JSON_THROW_ON_ERROR));
$silentAroundClock->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => true, 'Name' => 'Siren', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'SignalGenerator' => true],
    ['Enabled' => true, 'Name' => 'Quiet', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{QUIET}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'ApplicableTo' => 'silent']
], JSON_THROW_ON_ERROR));
$testValues[4001] = true;
$silentAroundClock->MessageSink(53, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{SIREN}']
    && json_decode($silentAroundClock->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['main']['Silent'] === false,
    'A disarmed 24/7 sensor must always start a normal alarm, even in an area configured silent by default.'
);

$testActions = [];
$testPushNotifications = [];
$testValues[4001] = false;
$testValues[4002] = false;
$safetyOverridesSilent = new OpenHomeAlarm();
$safetyOverridesSilent->Create();
$safetyOverridesSilent->TestSetPropertyInteger('ExitDelaySeconds', 0);
$safetyOverridesSilent->TestSetPropertyInteger('EntryDelaySeconds', 0);
$safetyOverridesSilent->TestSetPropertyInteger('PushNotificationMode', 1);
$safetyOverridesSilent->TestSetPropertyInteger('PushNotificationTileID', 23456);
$safetyOverridesSilent->TestSetPropertyString('PushNotificationApplicableTo', 'normal');
$safetyOverridesSilent->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main', 'SilentByDefault' => true]
], JSON_THROW_ON_ERROR));
$safetyOverridesSilent->TestSetPropertyString('Sensors', json_encode([
    alarmActionSensor(4001, false),
    array_merge(alarmActionSensor(4002, false), ['AlwaysActive' => true])
], JSON_THROW_ON_ERROR));
$safetyOverridesSilent->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => true, 'Name' => 'Siren', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'SignalGenerator' => true],
    ['Enabled' => true, 'Name' => 'Quiet', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{QUIET}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'ApplicableTo' => 'silent']
], JSON_THROW_ON_ERROR));
assertAlarmAction($safetyOverridesSilent->ArmAway(0, true), 'A silent area with a 24/7 safety sensor must arm.');
$testValues[4001] = true;
$safetyOverridesSilent->MessageSink(54, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{QUIET}'] && $testPushNotifications === [],
    'A regular sensor in the silent area must still trigger only silent actions and notifications.'
);
$testValues[4002] = true;
$safetyOverridesSilent->MessageSink(55, 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{QUIET}', '{QUIET}', '{SIREN}']
    && array_column(array_column($testActions, 'parameters'), 'VALUE') === [true, false, true]
    && count($testPushNotifications) === 1
    && $testPushNotifications[0]['message'] === 'Sensor Test 4002 triggered.'
    && json_decode($safetyOverridesSilent->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['main']['Silent'] === false,
    'A 24/7 safety sensor must promote an active silent alarm to normal and notify the normal-only channel.'
);

$testActions = [];
$testValues[4001] = false;
$safetyInSeparateArea = new OpenHomeAlarm();
$safetyInSeparateArea->Create();
$safetyInSeparateArea->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage', 'SilentByDefault' => true]
], JSON_THROW_ON_ERROR));
$safetyInSeparateArea->TestSetPropertyString('Sensors', json_encode([
    array_merge(alarmActionSensor(4001, false), [
        'PartitionID' => 'garage', 'AlwaysActive' => true,
        'ArmHome'     => false, 'ArmAway' => false, 'ArmNight' => false
    ])
], JSON_THROW_ON_ERROR));
$safetyInSeparateArea->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => true, 'Name' => 'Siren', 'DelaySeconds' => 0, 'Action' => ['actionID' => '{SIREN}', 'parameters' => ['VALUE' => true]], 'ResetMode' => 1, 'SignalGenerator' => true]
], JSON_THROW_ON_ERROR));
$testValues[4001] = true;
$safetyInSeparateArea->MessageSink(56, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{SIREN}']
    && json_decode($safetyInSeparateArea->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['garage']['Silent'] === false,
    'A 24/7 sensor in a separate silent-default area must still cause a normal alarm without arming.'
);

$testActions = [];
$testValues[4001] = false;
$testValues[4002] = false;
$sourceCategoryRouting = new OpenHomeAlarm();
$sourceCategoryRouting->Create();
$sourceCategoryRouting->TestSetPropertyInteger('ExitDelaySeconds', 0);
$sourceCategoryRouting->TestSetPropertyInteger('EntryDelaySeconds', 0);
$sourceCategoryRouting->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage']
], JSON_THROW_ON_ERROR));
$sourceCategoryRouting->TestSetPropertyString('Sensors', json_encode([
    alarmActionSensor(4001, false),
    array_merge(alarmActionSensor(4002, false), [
        'PartitionID' => 'garage', 'AlwaysActive' => true,
        'ArmHome'     => false, 'ArmAway' => false, 'ArmNight' => false
    ])
], JSON_THROW_ON_ERROR));
$sourceCategoryRouting->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    [
        'Enabled'   => true, 'Name' => 'Away output', 'DelaySeconds' => 0,
        'Action'    => ['actionID' => '{AWAY}', 'parameters' => ['VALUE' => true]],
        'ApplyHome' => false, 'ApplyAway' => true, 'ApplyNight' => false, 'ApplyAlwaysActive' => false
    ],
    [
        'Enabled'   => true, 'Name' => '24/7 output', 'DelaySeconds' => 0,
        'Action'    => ['actionID' => '{ALWAYS}', 'parameters' => ['VALUE' => true]],
        'ApplyHome' => false, 'ApplyAway' => false, 'ApplyNight' => false, 'ApplyAlwaysActive' => true
    ]
], JSON_THROW_ON_ERROR));
assertAlarmAction($sourceCategoryRouting->ArmPartition('main', 'away', 0), 'The source-routing test must arm main in Away mode.');
$testValues[4001] = true;
$sourceCategoryRouting->MessageSink(57, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{AWAY}'],
    'An Away sensor must execute only escalation actions assigned to Away.'
);
$testValues[4002] = true;
$sourceCategoryRouting->MessageSink(58, 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{AWAY}', '{ALWAYS}'],
    'A later 24/7 alarm must add its matching action without repeating the already executed Away action.'
);
$persistedSourceCategories = json_decode(
    (string) $sourceCategoryRouting->TestAttributes()['PartitionAlarms'],
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertAlarmAction(
    ($persistedSourceCategories['main']['AlarmSources'] ?? null) === ['away']
    && ($persistedSourceCategories['garage']['AlarmSources'] ?? null) === ['always_active'],
    'Every alarm area must persist its active source categories for restart-safe routing.'
);
$sourceCategoryRouting->ApplyChanges();
assertAlarmAction(
    array_column($testActions, 'actionID') === ['{AWAY}', '{ALWAYS}'],
    'ApplyChanges must restore source-category routing without repeating completed actions.'
);

fwrite(STDOUT, "OpenHomeAlarm alarm action checks passed.\n");
