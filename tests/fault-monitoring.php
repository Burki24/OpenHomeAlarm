<?php

declare(strict_types=1);

require_once __DIR__ . '/symcon-runtime.php';

const VARIABLE_PRESENTATION_VALUE_PRESENTATION = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
const VM_UPDATE = 10603;

/** @var array<int,array<string,mixed>> */
$testVariables = [
    9001 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    9002 => ['VariableType' => 3, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    9003 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => '']
];

/** @var array<int,mixed> */
$testValues = [
    9001 => false,
    9002 => 'OK',
    9003 => false
];

/** @var list<array{actionID:string,parameters:array<string,mixed>}> */
$testActions = [];

function IPS_VariableExists(int $variableID): bool
{
    global $testVariables;

    return array_key_exists($variableID, $testVariables);
}

function IPS_GetName(int $variableID): string
{
    return 'Contact ' . $variableID;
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

function GetValueFormattedEx(int $variableID, mixed $value): string
{
    return match ($value) {
        'OK'    => 'Online',
        'FAULT' => 'Offline',
        default => (string) $value
    };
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

function IPS_ObjectExists(int $objectID): bool
{
    return IPS_VariableExists($objectID) || ($objectID >= 9100 && $objectID < 9200);
}

class IPSModuleStrict
{
    public int $referenceWrites = 0;
    public bool $referenceFailure = false;
    /** @var array<int,true> */
    private array $references = [];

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

    private int $status = 102;

    public function GetReferenceList(): array
    {
        ksort($this->references);
        return array_keys($this->references);
    }

    public function TestPause(): void
    {
        $this->WriteAttributeInteger('MaintenancePaused', 1);
    }

    public function Create(): void
    {
    }

    public function Destroy(): void
    {
    }

    public function ApplyChanges(): void
    {
    }

    public function TestSetPropertyString(string $name, string $value): void
    {
        $this->properties[$name] = $value;
    }

    public function TestSetPropertyInteger(string $name, int $value): void
    {
        $this->properties[$name] = $value;
    }

    /** @return array<string,mixed> */
    public function TestWrittenValues(): array
    {
        return $this->writtenValues;
    }

    /** @return array<string,int|string> */
    public function TestAttributes(): array
    {
        return $this->attributes;
    }

    public function TestSetAttributeString(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
    }

    public function TestClearWrittenValues(): void
    {
        $this->writtenValues = [];
    }

    public function TestStatus(): int
    {
        return $this->status;
    }

    /** @return array<int,list<int>> */
    public function TestMessages(): array
    {
        ksort($this->messages);

        return $this->messages;
    }

    protected function RegisterReference(int $id): bool
    {
        if ($this->referenceFailure) {
            throw new RuntimeException('Reference registration unavailable.');
        }
        ++$this->referenceWrites;
        $this->references[$id] = true;
        return true;
    }

    protected function UnregisterReference(int $id): bool
    {
        ++$this->referenceWrites;
        unset($this->references[$id]);
        return true;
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
        $value = $this->attributes[$name] ?? 0;

        return is_int($value) ? $value : 0;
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
        if (!isset($this->messages[$senderID])) {
            return true;
        }

        $this->messages[$senderID] = array_values(array_filter(
            $this->messages[$senderID],
            static fn (int $registeredMessage): bool => $registeredMessage !== $messageID
        ));
        if ($this->messages[$senderID] === []) {
            unset($this->messages[$senderID]);
        }

        return true;
    }

    /** @return array<int,list<int>> */
    protected function GetMessageList(): array
    {
        return $this->messages;
    }

    protected function UpdateFormField(string $field, string $parameter, mixed $value): bool
    {
        return true;
    }

    protected function SetStatus(int $status): void
    {
        $this->status = $status;
    }

    protected function SendDebug(string $message, string $data, int $format): bool
    {
        return true;
    }
}

function assertFaultMonitoring(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once dirname(__DIR__) . '/OpenHomeAlarm/module.php';

/** @return array<string,mixed> */
function faultInput(
    int $variableID,
    string $name,
    int $faultType,
    string $triggerValue,
    bool $blockArming,
    bool $triggerAlarm,
    string $triggerCondition = 'equals'
): array {
    return [
        'Enabled'          => true,
        'Name'             => $name,
        'VariableID'       => $variableID,
        'FaultType'        => $faultType,
        'TriggerCondition' => $triggerCondition,
        'TriggerValue'     => $triggerValue,
        'BlockArming'      => $blockArming,
        'TriggerAlarm'     => $triggerAlarm
    ];
}

$faultAction = json_encode([
    'actionID'   => '{AAAAAAAA-AAAA-AAAA-AAAA-AAAAAAAAAAAA}',
    'parameters' => ['VALUE' => true]
], JSON_THROW_ON_ERROR);
$faultClearedAction = json_encode([
    'actionID'   => '{BBBBBBBB-BBBB-BBBB-BBBB-BBBBBBBBBBBB}',
    'parameters' => ['VALUE' => false]
], JSON_THROW_ON_ERROR);

$instance = new OpenHomeAlarm();
$instance->Create();
$instance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$instance->TestSetPropertyString('FaultAction', $faultAction);
$instance->TestSetPropertyString('FaultClearedAction', $faultClearedAction);
$instance->TestSetPropertyString('AlarmEscalationSteps', json_encode([[
    'Enabled'           => true,
    'Name'              => '24/7 fault output',
    'DelaySeconds'      => 0,
    'Action'            => ['actionID' => '{CCCCCCCC-CCCC-CCCC-CCCC-CCCCCCCCCCCC}', 'parameters' => ['VALUE' => true]],
    'ApplyHome'         => false,
    'ApplyAway'         => false,
    'ApplyNight'        => false,
    'ApplyAlwaysActive' => true
]], JSON_THROW_ON_ERROR));
$instance->TestSetPropertyString(
    'FaultInputs',
    json_encode([
        faultInput(9001, 'Sabotage Zentrale', 0, 'true', true, true),
        faultInput(9002, 'Funkverbindung', 2, 'FAULT', true, false),
        faultInput(9003, 'Batterie Fenster', 1, 'true', false, false)
    ], JSON_THROW_ON_ERROR)
);
$instance->TestClearWrittenValues();
$instance->ApplyChanges();
assertFaultMonitoring(
    $instance->TestMessages() === [
        0    => [IPS_KERNELSTARTED],
        9001 => [VM_UPDATE, OM_UNREGISTER],
        9002 => [VM_UPDATE, OM_UNREGISTER],
        9003 => [VM_UPDATE, OM_UNREGISTER]
    ],
    'Every enabled fault input must be monitored continuously.'
);
assertFaultMonitoring(
    ($instance->TestWrittenValues()['ReadyAway'] ?? null) === true,
    'Healthy blocking fault inputs must not affect arming readiness.'
);

// A non-alarming communication fault must be published and block every arming mode.
global $testValues, $testActions;
$testValues[9002] = 'FAULT';
$instance->TestClearWrittenValues();
$instance->MessageSink(1, 9002, VM_UPDATE, ['FAULT', true, false]);
$written = $instance->TestWrittenValues();
assertFaultMonitoring(($written['SystemFault'] ?? null) === true, 'An active fault must set SystemFault.');
assertFaultMonitoring(($written['ActiveFaults'] ?? null) === 'Funkverbindung', 'ActiveFaults must expose the configured name.');
assertFaultMonitoring(($written['BlockingFaults'] ?? null) === 'Funkverbindung', 'BlockingFaults must expose arming blockers.');
assertFaultMonitoring(
    ($written['ReadyHome'] ?? null) === false
    && ($written['ReadyAway'] ?? null) === false
    && ($written['ReadyNight'] ?? null) === false,
    'A blocking system fault must block every arming mode.'
);
assertFaultMonitoring(!array_key_exists('State', $written), 'A non-alarming fault must not enter the Alarm state.');
assertFaultMonitoring(count($testActions) === 1, 'A newly active fault must run the configured fault action once.');
assertFaultMonitoring(
    $testActions[0]['actionID'] === '{AAAAAAAA-AAAA-AAAA-AAAA-AAAAAAAAAAAA}',
    'The configured fault action must be preserved.'
);
assertFaultMonitoring($instance->ArmAway() === false, 'A blocking fault must reject arming.');

// A normal-value rule remains healthy at the configured value and triggers on every deviation.
$normalValueInstance = new OpenHomeAlarm();
$normalValueInstance->Create();
$normalValueInstance->TestSetPropertyString(
    'FaultInputs',
    json_encode([
        faultInput(9002, 'Velux Status', 3, 'OK', true, false, 'not_equals')
    ], JSON_THROW_ON_ERROR)
);
$testValues[9002] = 'OK';
$normalValueInstance->ApplyChanges();
assertFaultMonitoring(
    ($normalValueInstance->TestWrittenValues()['SystemFault'] ?? null) === false,
    'A fault input using a normal-value rule must remain healthy at the configured normal value.'
);
$testValues[9002] = 'BLOCKED';
$normalValueInstance->TestClearWrittenValues();
$normalValueInstance->MessageSink(1, 9002, VM_UPDATE, ['BLOCKED', true, false]);
assertFaultMonitoring(
    ($normalValueInstance->TestWrittenValues()['SystemFault'] ?? null) === true,
    'A fault input using a normal-value rule must trigger on a different value.'
);
$testValues[9002] = 'OK';
$normalValueInstance->TestClearWrittenValues();
$normalValueInstance->MessageSink(1, 9002, VM_UPDATE, ['OK', true, false]);
assertFaultMonitoring(
    ($normalValueInstance->TestWrittenValues()['SystemFault'] ?? null) === false,
    'Returning to the configured normal value must clear the fault.'
);
$testValues[9002] = 'FAULT';

// Re-evaluating the same active condition must not duplicate events/actions.
$instance->ApplyChanges();
assertFaultMonitoring(count($testActions) === 1, 'ApplyChanges must not repeat an already active fault action.');

// Clearing the fault restores readiness and runs the clear action.
$testValues[9002] = 'OK';
$instance->TestClearWrittenValues();
$instance->MessageSink(2, 9002, VM_UPDATE, ['OK', true, true]);
$written = $instance->TestWrittenValues();
assertFaultMonitoring(($written['SystemFault'] ?? null) === false, 'Clearing the last fault must reset SystemFault.');
assertFaultMonitoring(($written['ActiveFaults'] ?? null) === '', 'Clearing the last fault must empty ActiveFaults.');
assertFaultMonitoring(($written['BlockingFaults'] ?? null) === '', 'Clearing the last blocking fault must empty BlockingFaults.');
assertFaultMonitoring(($written['ReadyAway'] ?? null) === true, 'Clearing a blocking fault must restore readiness.');
assertFaultMonitoring(count($testActions) === 2, 'Clearing a fault must run the configured clear action once.');
assertFaultMonitoring(
    $testActions[1]['actionID'] === '{BBBBBBBB-BBBB-BBBB-BBBB-BBBBBBBBBBBB}',
    'The configured fault-cleared action must be preserved.'
);

// Clearing one of several active faults must not signal an all-clear prematurely.
$testValues[9002] = 'OK';
$testValues[9003] = false;
$multipleFaults = new OpenHomeAlarm();
$multipleFaults->Create();
$multipleFaults->TestSetPropertyInteger('ExitDelaySeconds', 0);
$multipleFaults->TestSetPropertyString('FaultAction', $faultAction);
$multipleFaults->TestSetPropertyString('FaultClearedAction', $faultClearedAction);
$multipleFaults->TestSetPropertyString(
    'FaultInputs',
    json_encode([
        faultInput(9002, 'Funkverbindung', 2, 'FAULT', false, false),
        faultInput(9003, 'Batterie Fenster', 1, 'true', false, false)
    ], JSON_THROW_ON_ERROR)
);
$multipleFaults->ApplyChanges();
$testActions = [];

$testValues[9002] = 'FAULT';
$multipleFaults->MessageSink(10, 9002, VM_UPDATE, ['FAULT', true, false]);
$testValues[9003] = true;
$multipleFaults->MessageSink(11, 9003, VM_UPDATE, [true, true, false]);
assertFaultMonitoring(count($testActions) === 2, 'Every newly active fault must still run the configured fault action.');

$testValues[9002] = 'OK';
$multipleFaults->TestClearWrittenValues();
$multipleFaults->MessageSink(12, 9002, VM_UPDATE, ['OK', true, true]);
$multipleWritten = $multipleFaults->TestWrittenValues();
assertFaultMonitoring(
    ($multipleWritten['SystemFault'] ?? null) === true
    && ($multipleWritten['ActiveFaults'] ?? null) === 'Batterie Fenster',
    'Clearing one of several active faults must keep the aggregate system fault active.'
);
assertFaultMonitoring(
    count($testActions) === 2,
    'Clearing one of several active faults must not run the configured all-clear action.'
);

$multipleFaults->ApplyChanges();
assertFaultMonitoring(
    count($testActions) === 2,
    'ApplyChanges with a remaining active fault must not run the configured all-clear action.'
);

$testValues[9003] = false;
$multipleFaults->TestClearWrittenValues();
$multipleFaults->MessageSink(13, 9003, VM_UPDATE, [false, true, true]);
$multipleWritten = $multipleFaults->TestWrittenValues();
assertFaultMonitoring(
    ($multipleWritten['SystemFault'] ?? null) === false
    && ($multipleWritten['ActiveFaults'] ?? null) === '',
    'Clearing the last active fault must clear the aggregate system fault.'
);
assertFaultMonitoring(
    count($testActions) === 3
    && $testActions[2]['actionID'] === '{BBBBBBBB-BBBB-BBBB-BBBB-BBBBBBBBBBBB}',
    'Clearing the last active fault must run the configured all-clear action exactly once.'
);

// A tamper input configured for alarm is 24/7 and alarms even while disarmed.
$testValues[9001] = true;
$instance->TestClearWrittenValues();
$instance->MessageSink(3, 9001, VM_UPDATE, [true, true, false]);
$written = $instance->TestWrittenValues();
assertFaultMonitoring(($written['State'] ?? null) === 4, 'A fault configured for alarm must alarm immediately.');
assertFaultMonitoring(($written['AlarmMemory'] ?? null) === true, 'A fault alarm must set the alarm memory.');
assertFaultMonitoring(
    ($written['LastAlarmSource'] ?? null) === 'Sabotage Zentrale',
    'A fault alarm must preserve the configured fault name as alarm source.'
);
assertFaultMonitoring(($written['LastFaultSource'] ?? null) === 'Sabotage Zentrale', 'LastFaultSource must track the new fault.');
assertFaultMonitoring(is_string($written['LastFaultTime'] ?? null) && $written['LastFaultTime'] !== '', 'LastFaultTime must be published.');
assertFaultMonitoring(
    array_column(array_slice($testActions, -2), 'actionID') === [
        '{AAAAAAAA-AAAA-AAAA-AAAA-AAAAAAAAAAAA}',
        '{CCCCCCCC-CCCC-CCCC-CCCC-CCCCCCCCCCCC}'
    ],
    'An alarm-triggering fault must execute escalation actions assigned to the 24/7 source category.'
);
$faultAlarmStates = json_decode(
    (string) $instance->TestAttributes()['PartitionAlarms'],
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertFaultMonitoring(
    ($faultAlarmStates['main']['AlarmSources'] ?? null) === ['always_active'],
    'An alarm-triggering fault must persist its 24/7 source category.'
);

// Missing variables are fail-safe faults for status/blocking, but do not create Alarm without a positive value match.
$missing = new OpenHomeAlarm();
$missing->Create();
$missing->TestSetPropertyInteger('ExitDelaySeconds', 0);
$missing->TestSetPropertyString(
    'FaultInputs',
    json_encode([
        faultInput(9999, 'Gateway nicht erreichbar', 2, 'true', true, true)
    ], JSON_THROW_ON_ERROR)
);
$missing->TestClearWrittenValues();
$missing->ApplyChanges();
$missingWritten = $missing->TestWrittenValues();
assertFaultMonitoring(($missingWritten['SystemFault'] ?? null) === true, 'A missing configured fault variable must be reported.');
assertFaultMonitoring(($missingWritten['BlockingFaults'] ?? null) === 'Gateway nicht erreichbar', 'A missing blocking fault input must block arming.');
assertFaultMonitoring(!array_key_exists('State', $missingWritten), 'An unreadable fault input must not trigger the main alarm by itself.');

// Different source IDs with the same name must stay visible as separate faults.
$sameNames = new OpenHomeAlarm();
$sameNames->Create();
$sameNames->TestSetPropertyString(
    'FaultInputs',
    json_encode([
        faultInput(9002, 'Funkverbindung', 2, 'FAULT', true, false),
        faultInput(9003, 'Funkverbindung', 1, 'true', true, false)
    ], JSON_THROW_ON_ERROR)
);
$testValues[9002] = 'FAULT';
$testValues[9003] = true;
$sameNames->ApplyChanges();
$sameNamesWritten = $sameNames->TestWrittenValues();
assertFaultMonitoring(
    ($sameNamesWritten['ActiveFaults'] ?? null) === 'Funkverbindung, Funkverbindung',
    'Different fault variable IDs with the same label must remain separate without visible IDs.'
);
assertFaultMonitoring(
    ($sameNamesWritten['BlockingFaults'] ?? null) === 'Funkverbindung, Funkverbindung',
    'Different blocking fault IDs with the same label must not collapse into one entry.'
);

// Duplicate positive variable IDs are rejected without crashing ApplyChanges.
$duplicate = new OpenHomeAlarm();
$duplicate->Create();
$duplicate->TestSetPropertyString(
    'FaultInputs',
    json_encode([
        faultInput(9001, 'A', 0, 'true', false, false),
        faultInput(9001, 'B', 4, 'true', false, false)
    ], JSON_THROW_ON_ERROR)
);
$duplicate->ApplyChanges();
assertFaultMonitoring(
    $duplicate->TestStatus() === 202,
    'Duplicate fault input variable IDs must produce a controlled invalid-configuration status.'
);
$duplicateControlState = json_decode($duplicate->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertFaultMonitoring(
    ($duplicateControlState['Configuration']['Valid'] ?? true) === false
        && str_contains(
            (string) ($duplicateControlState['Configuration']['Message'] ?? ''),
            'same variable is assigned to more than one fault input'
        )
        && ($duplicateControlState['Modes']['away']['CanArm'] ?? true) === false
        && ($duplicateControlState['Diagnostics']['Summary']['Problems'] ?? 0) === 1,
    'A duplicate fault input must keep control polling available, block arming and expose an actionable diagnostic.'
);
$duplicateForm = json_decode($duplicate->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$duplicateStatusCaption = '';
foreach ($duplicateForm['status'] ?? [] as $status) {
    if (($status['code'] ?? null) === 202) {
        $duplicateStatusCaption = (string) ($status['caption'] ?? '');
        break;
    }
}
assertFaultMonitoring(
    str_contains($duplicateStatusCaption, 'same variable is assigned to more than one fault input')
        && str_contains($duplicateStatusCaption, 'Remove the duplicate row'),
    'Status 202 must explain the concrete duplicate and correction instead of only naming a generic invalid configuration.'
);
$duplicateDiagnostics = json_decode($duplicate->GetDiagnostics(), true, 512, JSON_THROW_ON_ERROR);
assertFaultMonitoring(
    ($duplicateDiagnostics['Summary']['Problems'] ?? 0) === 1
        && ($duplicateDiagnostics['Items'][0]['Kind'] ?? null) === 'configuration',
    'The public diagnostics snapshot must report an invalid duplicate as a problem instead of throwing the normalizer exception.'
);

// Functionally identical sensor rows are rejected without crashing ApplyChanges.
$duplicateSensors = new OpenHomeAlarm();
$duplicateSensors->Create();
$duplicateSensors->TestSetPropertyString(
    'Sensors',
    json_encode([
        [
            'Name'           => 'Front door',
            'VariableID'     => 9001,
            'Partition_main' => true,
            'ArmAway'        => true,
            'EntryDelay'     => true
        ],
        [
            'Name'           => 'Renamed front door',
            'VariableID'     => 9001,
            'Partition_main' => true,
            'ArmAway'        => true,
            'EntryDelay'     => true
        ]
    ], JSON_THROW_ON_ERROR)
);
$duplicateSensors->ApplyChanges();
assertFaultMonitoring(
    $duplicateSensors->TestStatus() === 202,
    'Functionally identical sensor rows must produce a controlled invalid-configuration status.'
);
$duplicateSensorControlState = json_decode($duplicateSensors->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertFaultMonitoring(
    ($duplicateSensorControlState['Configuration']['Valid'] ?? true) === false
        && str_contains(
            (string) ($duplicateSensorControlState['Configuration']['Message'] ?? ''),
            'identical sensor row exists more than once'
        )
        && ($duplicateSensorControlState['Modes']['home']['Ready'] ?? true) === false,
    'An identical sensor row must produce a stable, visibly blocked control state instead of a polling exception.'
);

// Invalid schedules and alarm actions need their own actionable status instead of a sensor/fault error.
$invalidSchedule = new OpenHomeAlarm();
$invalidSchedule->Create();
$invalidSchedule->TestSetPropertyString(
    'AutomaticArmingSchedules',
    json_encode([[
        'Enabled'   => true,
        'Name'      => 'No weekday',
        'Monday'    => false,
        'Tuesday'   => false,
        'Wednesday' => false,
        'Thursday'  => false,
        'Friday'    => false,
        'Saturday'  => false,
        'Sunday'    => false,
        'Time'      => '08:00',
        'Mode'      => 'away'
    ]], JSON_THROW_ON_ERROR)
);
$invalidSchedule->ApplyChanges();
assertFaultMonitoring(
    $invalidSchedule->TestStatus() === 203,
    'Invalid automatic arming schedules must produce their dedicated configuration status.'
);

$invalidSignalGenerator = new OpenHomeAlarm();
$invalidSignalGenerator->Create();
$invalidSignalGenerator->TestSetPropertyString(
    'AlarmEscalationSteps',
    json_encode([[
        'Enabled'      => true,
        'Name'         => 'Immediate alarm actions',
        'DelaySeconds' => 0,
        'Actions'      => [[
            'Enabled'           => true,
            'Name'              => 'Hall strobe',
            'Action'            => [
                'actionID'   => '{11111111-1111-1111-1111-111111111111}',
                'parameters' => ['VALUE' => true]
            ],
            'ResetMode'         => 0,
            'ResetAction'       => '',
            'SignalGenerator'   => true,
            'ApplicableTo'      => 'normal',
            'ApplyHome'         => true,
            'ApplyAway'         => false,
            'ApplyNight'        => true,
            'ApplyAlwaysActive' => true
        ]]
    ]], JSON_THROW_ON_ERROR)
);
$invalidSignalGenerator->ApplyChanges();
assertFaultMonitoring(
    $invalidSignalGenerator->TestStatus() === 204,
    'A signal generator without reset must produce the dedicated alarm-action status.'
);

/**
 * @param array<string,mixed> $action
 */
function detailedAlarmActionStatusCaption(array $action): string
{
    $instance = new OpenHomeAlarm();
    $instance->Create();
    $instance->TestSetPropertyString(
        'AlarmEscalationSteps',
        json_encode([[
            'Enabled'      => true,
            'Name'         => 'Detailed validation',
            'DelaySeconds' => 0,
            'Actions'      => [$action]
        ]], JSON_THROW_ON_ERROR)
    );
    $instance->ApplyChanges();
    assertFaultMonitoring(
        $instance->TestStatus() === 204,
        sprintf('Invalid alarm action "%s" must produce status 204.', $action['Name'] ?? '')
    );
    $form = json_decode($instance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    foreach ($form['status'] ?? [] as $status) {
        if (($status['code'] ?? null) === 204) {
            return (string) ($status['caption'] ?? '');
        }
    }

    return '';
}

$validAlarmAction = [
    'Enabled'           => true,
    'Name'              => 'Test action',
    'Action'            => [
        'actionID'   => '{11111111-1111-1111-1111-111111111111}',
        'parameters' => ['VALUE' => true]
    ],
    'ResetMode'         => 0,
    'ResetAction'       => '',
    'SignalGenerator'   => false,
    'ApplicableTo'      => 'normal',
    'ApplyHome'         => true,
    'ApplyAway'         => false,
    'ApplyNight'        => false,
    'ApplyAlwaysActive' => false
];

$missingActionCaption = detailedAlarmActionStatusCaption(array_replace(
    $validAlarmAction,
    ['Name' => 'Empty hallway action', 'Action' => '']
));
assertFaultMonitoring(
    str_contains($missingActionCaption, 'Empty hallway action')
        && str_contains($missingActionCaption, 'no action is selected')
        && str_contains($missingActionCaption, 'Open the row'),
    'Status 204 must name the row and explain how to select a missing action.'
);

$invalidAutomaticResetCaption = detailedAlarmActionStatusCaption(array_replace(
    $validAlarmAction,
    [
        'Name'      => 'Spoken warning',
        'Action'    => [
            'actionID'   => '{11111111-1111-1111-1111-111111111111}',
            'parameters' => ['VALUE' => 'Alarm']
        ],
        'ResetMode' => 1
    ]
));
assertFaultMonitoring(
    str_contains($invalidAutomaticResetCaption, 'Spoken warning')
        && str_contains($invalidAutomaticResetCaption, 'Invert Boolean automatically')
        && str_contains($invalidAutomaticResetCaption, 'Use custom reset action'),
    'Status 204 must explain that automatic inversion only works for Boolean set-value actions.'
);

$missingCustomResetCaption = detailedAlarmActionStatusCaption(array_replace(
    $validAlarmAction,
    ['Name' => 'Outside strobe', 'ResetMode' => 2]
));
assertFaultMonitoring(
    str_contains($missingCustomResetCaption, 'Outside strobe')
        && str_contains($missingCustomResetCaption, 'Use custom reset action')
        && str_contains($missingCustomResetCaption, 'no reset action is selected'),
    'Status 204 must explain how to complete a missing custom reset action.'
);

$signalGeneratorCaption = detailedAlarmActionStatusCaption(array_replace(
    $validAlarmAction,
    ['Name' => 'Hall strobe', 'SignalGenerator' => true]
));
assertFaultMonitoring(
    str_contains($signalGeneratorCaption, 'Hall strobe')
        && str_contains($signalGeneratorCaption, 'Signal generator')
        && str_contains($signalGeneratorCaption, 'No reset')
        && str_contains($signalGeneratorCaption, 'Invert Boolean automatically')
        && str_contains($signalGeneratorCaption, 'Use custom reset action'),
    'Status 204 must name a signal generator and list both valid reset choices.'
);

$missingCategoryCaption = detailedAlarmActionStatusCaption(array_replace(
    $validAlarmAction,
    [
        'Name'              => 'Unassigned siren',
        'ApplyHome'         => false,
        'ApplyAway'         => false,
        'ApplyNight'        => false,
        'ApplyAlwaysActive' => false
    ]
));
assertFaultMonitoring(
    str_contains($missingCategoryCaption, 'Unassigned siren')
        && str_contains($missingCategoryCaption, 'no trigger category is selected')
        && str_contains($missingCategoryCaption, 'Home, Away, Night or 24/7'),
    'Status 204 must list the exact trigger categories required by an unassigned action.'
);

// Configuration form and dynamic fault-value selection must expose the new system-monitoring controls.
$form = json_decode($instance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$systemPanel = null;
foreach ($form['elements'] ?? [] as $element) {
    if (($element['type'] ?? null) === 'ExpansionPanel' && ($element['caption'] ?? null) === 'System monitoring') {
        $systemPanel = $element;
        break;
    }
}
assertFaultMonitoring(is_array($systemPanel), 'A18 must add a System monitoring panel.');
$faultList = null;
$faultImporter = null;
foreach ($systemPanel['items'] ?? [] as $item) {
    if (($item['type'] ?? null) === 'List' && ($item['name'] ?? null) === 'FaultInputs') {
        $faultList = $item;
    }
    if (($item['type'] ?? null) === 'PopupButton' && ($item['name'] ?? null) === 'FaultInputImport') {
        $faultImporter = $item;
    }
}
assertFaultMonitoring(is_array($faultList), 'System monitoring must contain the FaultInputs list.');
assertFaultMonitoring(
    is_array($faultImporter)
        && ($faultImporter['caption'] ?? null) === 'Find and add fault inputs'
        && str_contains(json_encode($faultImporter, JSON_THROW_ON_ERROR), 'FaultImportCandidates')
        && str_contains(
            (string) ($faultImporter['popup']['buttons'][0]['onClick'] ?? ''),
            'OHA_AddFaultInputCandidates'
        ),
    'System monitoring must offer bulk variable search with its add action in the popup footer.'
);
assertFaultMonitoring(
    in_array('PartitionID', array_column($faultList['columns'] ?? [], 'name'), true),
    'Fault input configuration must expose its alarm partition.'
);
$faultColumns = array_column($faultList['columns'] ?? [], null, 'name');
assertFaultMonitoring(
    ($faultColumns['PartitionID']['visible'] ?? true) === false
        && ($faultColumns['PartitionName']['caption'] ?? null) === 'Alarm partition'
        && ($faultColumns['PartitionName']['save'] ?? true) === false,
    'Fault input rows must persist the technical partition ID but display the configured partition name.'
);
assertFaultMonitoring(
    in_array('TriggerCondition', array_column($faultList['columns'] ?? [], 'name'), true),
    'Fault input configuration must expose exact-value and normal-value rules.'
);
assertFaultMonitoring(
    str_contains(json_encode($faultImporter, JSON_THROW_ON_ERROR), 'FaultImportTriggerCondition'),
    'The bulk fault importer must expose the common evaluation rule.'
);
assertFaultMonitoring(
    isset($faultList['values']) && is_array($faultList['values']) && count($faultList['values']) === 3,
    'Nested fault lists must receive their default rule and partition labels.'
);
assertFaultMonitoring(
    array_column($faultList['values'], 'PartitionName') === ['Main area', 'Main area', 'Main area'],
    'Fault input list helper values must resolve technical IDs to readable partition names.'
);
$editForm = $instance->GetFaultInputEditForm(faultInput(9002, 'Funkverbindung', 2, 'FAULT', true, false));
$rawValueField = null;
$displayValueField = null;
$partitionSelection = null;
$conditionSelection = null;
$variableSelection = null;
$partitionName = null;
foreach ($editForm as $field) {
    if (($field['name'] ?? null) === 'TriggerValue') {
        $rawValueField = $field;
    }
    if (($field['name'] ?? null) === 'TriggerValueDisplay') {
        $displayValueField = $field;
    }
    if (($field['name'] ?? null) === 'PartitionID') {
        $partitionSelection = $field;
    }
    if (($field['name'] ?? null) === 'TriggerCondition') {
        $conditionSelection = $field;
    }
    if (($field['name'] ?? null) === 'VariableID') {
        $variableSelection = $field;
    }
    if (($field['name'] ?? null) === 'PartitionName') {
        $partitionName = $field;
    }
}
assertFaultMonitoring(
    ($partitionSelection['type'] ?? null) === 'Select'
    && ($partitionSelection['value'] ?? null) === 'main',
    'Fault input editor must resolve empty assignments to the default partition.'
);
assertFaultMonitoring(
    ($partitionSelection['onChange'] ?? null) === 'OHA_UpdateFaultPartitionNameForm($id, $PartitionID);'
        && ($partitionName['visible'] ?? true) === false
        && ($partitionName['value'] ?? null) === 'Main area',
    'Changing a fault partition must update the readable draft-row name before saving.'
);
assertFaultMonitoring(
    ($conditionSelection['type'] ?? null) === 'Select'
        && ($conditionSelection['value'] ?? null) === 'equals'
        && array_column($conditionSelection['options'] ?? [], 'value') === ['equals', 'not_equals'],
    'Fault input editor must offer exact-value and normal-value evaluation.'
);
assertFaultMonitoring(
    ($variableSelection['type'] ?? null) === 'SelectVariable'
        && ($variableSelection['width'] ?? null) === '100%',
    'Fault input editor must provide enough width to identify the selected variable path.'
);

$orphanedFaultEditForm = $instance->GetFaultInputEditForm(array_merge(
    faultInput(9002, 'Funkverbindung', 2, 'FAULT', true, false),
    ['PartitionID' => 'schuppen']
));
$orphanedPartitionSelection = null;
foreach ($orphanedFaultEditForm as $field) {
    if (($field['name'] ?? null) === 'PartitionID') {
        $orphanedPartitionSelection = $field;
        break;
    }
}
assertFaultMonitoring(
    ($orphanedPartitionSelection['value'] ?? null) === 'schuppen'
        && in_array('schuppen', array_column($orphanedPartitionSelection['options'] ?? [], 'value'), true),
    'Fault input editor must keep an orphaned partition visible until the user selects a valid area.'
);
assertFaultMonitoring(
    ($rawValueField['value'] ?? null) === 'FAULT'
        && ($rawValueField['type'] ?? null) === 'ValidationTextBox'
        && ($rawValueField['onChange'] ?? null) === 'OHA_UpdateFaultTriggerValueForm($id, $VariableID, $TriggerValue);',
    'The fault editor must restore and edit the stored raw value.'
);
assertFaultMonitoring(
    ($displayValueField['visible'] ?? false) === true
        && ($displayValueField['caption'] ?? null) === 'Symcon display value: Offline',
    'The fault editor must display the Symcon caption of the raw value.'
);

$history = json_decode($instance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
$events = array_column($history, 'Event');
assertFaultMonitoring(in_array('fault_activated', $events, true), 'Fault activation must be written to event history.');
assertFaultMonitoring(in_array('fault_cleared', $events, true), 'Fault clearing must be written to event history.');

$testValues[9003] = false;
$areaFault = new OpenHomeAlarm();
$areaFault->Create();
$areaFault->TestSetPropertyString('Partitions', json_encode([
    ['ID' => 'main', 'Name' => 'House'], ['ID' => 'garage', 'Name' => 'Garage']
], JSON_THROW_ON_ERROR));
$areaFault->TestSetPropertyString('FaultInputs', json_encode([
    faultInput(9003, 'Garage tamper', 0, 'true', false, true) + ['PartitionID' => 'garage']
], JSON_THROW_ON_ERROR));
$areaFault->ApplyChanges();
foreach ([true, false] as $value) {
    $testValues[9003] = $value;
    $areaFault->MessageSink(1, 9003, VM_UPDATE, [$value, true, false]);
}
$state = json_decode($areaFault->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
$garageEvents = $state['Partitions']['garage']['RecentEvents'];
assertFaultMonitoring(
    array_column($garageEvents, 'Event') === ['fault_cleared', 'alarm', 'fault_activated']
    && $garageEvents[0]['State'] === $state['Partitions']['garage']['State']['Value']
    && $state['Partitions']['main']['RecentEvents'] === [],
    'Tamper, alarm and recovery must refer to the same partition and its actual state.'
);

$shared = new OpenHomeAlarm();
$shared->Create();
$shared->TestSetPropertyString('Partitions', json_encode([
    ['ID' => 'main', 'Name' => 'House'], ['ID' => 'garage', 'Name' => 'Garage'], ['ID' => 'shed', 'Name' => 'Shed']
], JSON_THROW_ON_ERROR));
$shared->TestSetPropertyString('Sensors', json_encode([
    ['VariableID' => 9003, 'Name' => 'Door', 'ArmAway' => true, 'Partition_garage' => true, 'Partition_shed' => true],
    ['VariableID' => 9003, 'Name' => 'Night', 'ArmNight' => true, 'Partition_garage' => true],
    ['VariableID' => 9003, 'Name' => 'Unused', 'Enabled' => false, 'Partition_main' => true]
], JSON_THROW_ON_ERROR));
$shared->TestSetPropertyString('FaultAction', $faultAction);
$shared->TestSetPropertyString('FaultClearedAction', $faultClearedAction);
$shared->referenceFailure = true;
$shared->ApplyChanges();
assertFaultMonitoring(
    $shared->GetReferenceList() === [] && $shared->TestMessages()[9003] === [VM_UPDATE, OM_UNREGISTER],
    'A reference registration failure must not block live monitoring.'
);
$shared->referenceFailure = false;
$shared->CheckSensorIntegrity();
assertFaultMonitoring($shared->GetReferenceList() === [9003], 'A failed registration must be retried.');
$testActions = [];
$removed = $testVariables[9003];
unset($testVariables[9003]);
$shared->MessageSink(2, 9003, OM_UNREGISTER, []);
assertFaultMonitoring($shared->GetReferenceList() === [], 'Unavailable objects must be dropped from the reference list.');
$testVariables[9003] = $removed;
$shared->CheckSensorIntegrity();
$sharedState = json_decode($shared->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
foreach (['garage', 'shed'] as $area) {
    assertFaultMonitoring(
        array_column($sharedState['Partitions'][$area]['RecentEvents'], 'Event') === ['fault_cleared', 'fault_activated'],
        'Each affected partition must receive one loss and one recovery per sensor.'
    );
}
assertFaultMonitoring(
    $sharedState['Partitions']['main']['RecentEvents'] === [] && count($testActions) === 2
    && $shared->GetReferenceList() === [9003],
    'Shared sensors must recover their reference and run fault actions once per transition.'
);

// One physical variable can be assigned both as a shared sensor and as a separate fault input.
// The original names and areas must survive a permanent replacement, including a kernel start.
foreach ([false, true] as $legacy) {
    $replacement = new OpenHomeAlarm();
    $replacement->Create();
    $replacement->TestSetPropertyString('Partitions', json_encode([
        ['ID' => 'main'], ['ID' => 'garage'], ['ID' => 'shed']
    ], JSON_THROW_ON_ERROR));
    $replacement->TestSetPropertyString('FaultAction', $faultAction);
    $replacement->TestSetPropertyString('FaultClearedAction', $faultClearedAction);
    $assignReplacement = static function (int $id) use ($replacement): void
    {
        $replacement->TestSetPropertyString('Sensors', json_encode([
            ['VariableID' => $id, 'Name' => 'Window', 'Partition_garage' => true, 'Partition_shed' => true]
        ], JSON_THROW_ON_ERROR));
        $replacement->TestSetPropertyString('FaultInputs', json_encode([
            faultInput($id, 'Tamper', 0, 'true', false, false) + ['PartitionID' => 'garage']
        ], JSON_THROW_ON_ERROR));
        $replacement->ApplyChanges();
    };
    $testValues[9001] = $testValues[9003] = false;
    $testActions = [];
    $assignReplacement(9003);
    unset($testVariables[9003]);
    $replacement->MessageSink(4, 9003, OM_UNREGISTER, []);
    $replacement->MessageSink(0, 0, IPS_KERNELSTARTED, []);
    assertFaultMonitoring(count($testActions) === 2, 'Restarting must not repeat either fault action.');
    if ($legacy) {
        $replacement->TestSetAttributeString('ActiveFaultSources', '[]');
        $replacement->TestSetAttributeString('UnavailableSensorSources', 'invalid');
    }
    $assignReplacement(9001);
    $replacement->ApplyChanges();
    $replacement->CheckSensorIntegrity();
    $events = json_decode($replacement->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
    $cleared = [];
    foreach ($events as $entry) {
        if ($entry['Event'] === 'fault_cleared') {
            $cleared[] = [$entry['PartitionID'], $entry['Source']];
        }
    }
    sort($cleared);
    assertFaultMonitoring(
        $cleared === [['garage', 'Sensor unavailable: Window'], ['garage', 'Tamper'], ['shed', 'Sensor unavailable: Window']],
        'Each original assignment must receive exactly one all-clear with its own source after replacement.'
    );
    assertFaultMonitoring(
        count($testActions) === 3 && $replacement->GetReferenceList() === [9001]
        && $replacement->TestAttributes()['ActiveFaultSources'] === '[]'
        && $replacement->TestAttributes()['UnavailableSensorSources'] === '[]',
        'The last recovery runs one action and releases only obsolete references and source metadata.'
    );
    $testVariables[9003] = $removed;
}

// Blank sensor labels resolve to the last known object name, even after OM_UNREGISTER.
$unnamed = new OpenHomeAlarm();
$unnamed->Create();
$unnamed->TestSetPropertyString('Sensors', '[{"VariableID":9003,"Name":""}]');
$unnamed->ApplyChanges();
unset($testVariables[9003]);
$unnamed->MessageSink(5, 9003, OM_UNREGISTER, []);
$unnamed->TestSetPropertyString('Sensors', '[{"VariableID":9001,"Name":"New contact"}]');
$unnamed->ApplyChanges();
$events = json_decode($unnamed->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertFaultMonitoring(
    array_column($events, 'Source') === ['Sensor unavailable: Contact 9003', 'Sensor unavailable: Contact 9003']
    && $unnamed->TestAttributes()['InputVariableNames'] === '[]',
    'Removing an unnamed contact must preserve its old name in the log and discard stale name lookups.'
);
$testVariables[9003] = $removed;

// All configured uses count, even when monitoring is paused or a row is disabled.
$referenceTest = new OpenHomeAlarm();
$referenceTest->Create();
$referenceTest->TestSetPropertyString('Sensors', json_encode([
    ['Enabled' => false, 'VariableID' => 9001, 'Name' => 'Contact'],
    ['Enabled' => false, 'VariableID' => 9003, 'Name' => 'Contact']
], JSON_THROW_ON_ERROR));
$referenceTest->TestSetPropertyString('FaultInputs', json_encode([
    ['Enabled' => false, 'VariableID' => 9001]
], JSON_THROW_ON_ERROR));
$referenceTest->TestSetPropertyInteger('PassageEndScript', 9100);
$referenceTest->TestSetPropertyInteger('PushNotificationTileID', 9101);
$targetAction = static fn (mixed $id): string => json_encode([
    'actionID' => 'Test', 'parameters' => ['TARGET' => $id, 'PARENT' => 9198, 'VALUE' => 9199]
], JSON_THROW_ON_ERROR);
$referenceTest->TestSetPropertyString('CountdownStartAction', $targetAction('9102'));
$referenceTest->TestSetPropertyString('CountdownAction', $targetAction('9199 invalid'));
$referenceTest->TestSetPropertyString('CountdownEndAction', $targetAction(9106));
$referenceTest->TestSetPropertyString('FullyDisarmedAction', $targetAction(9107));
$referenceTest->TestSetPropertyString('FaultClearedAction', $targetAction(9108));
$referenceTest->TestSetPropertyString('FaultAction', json_encode([
    ['Enabled' => false, 'Action' => $targetAction(9103)], ['Action' => $targetAction(9999)]
], JSON_THROW_ON_ERROR));
$referenceTest->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Enabled' => false, 'Actions' => json_encode([[
        'Enabled' => false, 'Action' => $targetAction(9104), 'ResetMode' => 2, 'ResetAction' => $targetAction(9105)
    ]], JSON_THROW_ON_ERROR)]
], JSON_THROW_ON_ERROR));
$referenceTest->ApplyChanges();
$referenceTest->ApplyChanges();
$referenceTest->MessageSink(0, 0, IPS_KERNELSTARTED, []);
assertFaultMonitoring(
    $referenceTest->GetReferenceList() === [9001, 9003, 9100, 9101, 9102, 9103, 9104, 9105, 9106, 9107, 9108]
    && $referenceTest->referenceWrites === 11 && !isset($referenceTest->TestMessages()[9001]),
    'Register only existing configured targets once, never action values or parent IDs.'
);
$referenceTest->TestPause();
$referenceTest->TestSetPropertyString('Sensors', '[]');
$referenceTest->TestSetPropertyString('AlarmEscalationSteps', '[]');
$referenceTest->ApplyChanges();
assertFaultMonitoring(
    $referenceTest->GetReferenceList() === [9001, 9100, 9101, 9102, 9103, 9106, 9107, 9108],
    'Maintenance must retain references that are still configured, including shared variables.'
);
$referenceTest->TestSetPropertyString('FaultInputs', '[]');
$referenceTest->ApplyChanges();
assertFaultMonitoring(!in_array(9001, $referenceTest->GetReferenceList(), true), 'Remove the last reference.');

$locale = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/locale.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$translations = $locale['translations']['de'] ?? [];
foreach (['System monitoring', 'Tamper and fault inputs', 'Block arming', 'Trigger alarm (24/7)', 'System fault', 'Active faults', 'Blocking faults'] as $translationKey) {
    assertFaultMonitoring(isset($translations[$translationKey]), 'Missing German translation for ' . $translationKey . '.');
}

fwrite(STDOUT, "OpenHomeAlarm fault and tamper monitoring checks passed.\n");
