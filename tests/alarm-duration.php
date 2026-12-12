<?php

declare(strict_types=1);

use Burki24\OpenHomeAlarm\AlarmEscalationPlan;

require_once __DIR__ . '/symcon-runtime.php';

const VARIABLE_PRESENTATION_VALUE_PRESENTATION = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
const VM_UPDATE = 10603;

/** @var array<int,array<string,mixed>> */
$testVariables = [
    7001 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => '']
];

/** @var array<int,mixed> */
$testValues = [
    7001 => false
];

/** @var list<array{actionID:string,parameters:array<string,mixed>}> */
$testActions = [];

/** @var null|Closure(string,array<string,mixed>):void */
$testActionCallback = null;
$testIsAdministrator = true;

function IPS_IsAdministrator(): bool
{
    global $testIsAdministrator;

    return $testIsAdministrator;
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
    global $testActions, $testActionCallback;

    $testActions[] = [
        'actionID'   => $actionID,
        'parameters' => $parameters
    ];
    if ($testActionCallback !== null) {
        $testActionCallback($actionID, $parameters);
    }

    return true;
}

class IPSModuleStrict
{
    public string $signalTestCaption = '';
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

    public function TestGetCurrentValue(string $ident): mixed
    {
        return $this->currentValues[$ident] ?? null;
    }

    public function TestSetAttributeInteger(string $name, int $value): void
    {
        $this->attributes[$name] = $value;
    }

    public function TestSetAttributeString(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
    }

    /** @return array<string,array{interval:int,script:string}> */
    public function TestTimers(): array
    {
        return $this->timers;
    }

    /** @return array<string,int|string> */
    public function TestAttributes(): array
    {
        return $this->attributes;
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
        return true;
    }

    /** @return array<int,list<int>> */
    protected function GetMessageList(): array
    {
        return $this->messages;
    }

    protected function UpdateFormField(string $field, string $parameter, mixed $value): bool
    {
        if ($field === 'SignalGeneratorTestResult' && $parameter === 'caption') {
            $this->signalTestCaption = $value;
        }

        return true;
    }

    protected function SendDebug(string $message, string $data, int $format): bool
    {
        return true;
    }
}

function assertAlarmDuration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * @param list<array<string,mixed>> $elements
 *
 * @return array<string,mixed>|null
 */
function findAlarmDurationFormField(array $elements, string $name): ?array
{
    foreach ($elements as $element) {
        if (!is_array($element)) {
            continue;
        }
        if (($element['name'] ?? null) === $name) {
            return $element;
        }
        if (isset($element['items']) && is_array($element['items'])) {
            $found = findAlarmDurationFormField($element['items'], $name);
            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

require_once dirname(__DIR__) . '/OpenHomeAlarm/module.php';

/** @return array<string,mixed> */
function alarmDurationSensor(int $variableID): array
{
    return [
        'Enabled'      => true,
        'Name'         => 'Haustür',
        'VariableID'   => $variableID,
        'SensorType'   => 0,
        'TriggerValue' => 'true',
        'ArmHome'      => false,
        'ArmAway'      => true,
        'ArmNight'     => false,
        'AlwaysActive' => false,
        'ExitDelay'    => false,
        'EntryDelay'   => false
    ];
}

$instance = new OpenHomeAlarm();
$instance->Create();
$instance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$instance->TestSetPropertyInteger('EntryDelaySeconds', 0);
$instance->TestSetPropertyInteger('AlarmDurationSeconds', 3);
$instance->TestSetPropertyString(
    'Sensors',
    json_encode([alarmDurationSensor(7001)], JSON_THROW_ON_ERROR)
);
$instance->TestClearWrittenValues();

$timers = $instance->TestTimers();
assertAlarmDuration(
    ($timers['AlarmDuration']['interval'] ?? null) === 0
    && ($timers['AlarmDuration']['script'] ?? '') === 'OHA_CompleteAlarmDuration($_IPS[\'TARGET\']);',
    'Alarm-duration timer must be registered disabled and call its public callback.'
);

assertAlarmDuration($instance->ArmAway() === true, 'Alarm-duration test must arm successfully.');
global $testValues, $testActions;
$testValues[7001] = true;
$instance->TestClearWrittenValues();
$instance->MessageSink(1, 7001, VM_UPDATE, [true, true, false]);
assertAlarmDuration(
    ($instance->TestWrittenValues()['State'] ?? null) === 4,
    'Triggered sensor must enter Alarm.'
);
assertAlarmDuration(
    ($instance->TestWrittenValues()['AlarmOutputActive'] ?? null) === true,
    'Alarm start must publish an active alarm output.'
);
assertAlarmDuration(
    ($instance->TestTimers()['AlarmDuration']['interval'] ?? null) === 3000,
    'Alarm duration must arm the reset timer with the configured seconds.'
);
assertAlarmDuration(
    ($instance->TestAttributes()['AlarmDurationDeadline'] ?? 0) >= time() + 2
    && ($instance->TestAttributes()['AlarmOutputActive'] ?? 0) === 1,
    'Alarm duration deadline and active state must be persisted.'
);

$instance->CompleteAlarmDuration();
assertAlarmDuration(
    ($instance->TestWrittenValues()['State'] ?? null) === 4,
    'An active triggering sensor must prevent automatic re-arming after the alarm duration.'
);
assertAlarmDuration(
    ($instance->TestWrittenValues()['AlarmOutputActive'] ?? null) === false,
    'Automatic timeout must mark the alarm output inactive.'
);
assertAlarmDuration(
    ($instance->TestTimers()['AlarmDuration']['interval'] ?? null) === 0
    && ($instance->TestAttributes()['AlarmDurationDeadline'] ?? -1) === 0
    && ($instance->TestAttributes()['AlarmOutputActive'] ?? -1) === 0,
    'Automatic timeout must stop and clear the alarm-duration timer state.'
);
$history = json_decode($instance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmDuration(
    ($history[0]['Event'] ?? null) === 'alarm_output_reset'
    && ($history[0]['State'] ?? null) === 4,
    'Alarm-output reset must be recorded when the area is not ready for automatic re-arming.'
);

// Once the sensor is ready again, the false-alarm control restores the old mode.
$testValues[7001] = false;
assertAlarmDuration($instance->ResetFalseAlarm() === true, 'A ready false alarm must be resettable into its previous mode.');
assertAlarmDuration(
    ($instance->TestWrittenValues()['State'] ?? null) === 2,
    'Resetting a ready false alarm must restore Armed instead of disarming the area.'
);

$instance->CompleteAlarmDuration();
assertAlarmDuration($testActions === [], 'Repeated timer callbacks must not execute legacy global actions.');
assertAlarmDuration($instance->ResetAlarmOutput() === false, 'An already reset alarm output must not reset twice.');

$instance->Disarm();
assertAlarmDuration($testActions === [], 'Disarming must not execute removed global actions.');

// A duration of 0 keeps the alarm output active until manual reset or disarm.
$testActions = [];
$testValues[7001] = false;
$manual = new OpenHomeAlarm();
$manual->Create();
$manual->TestSetPropertyInteger('ExitDelaySeconds', 0);
$manual->TestSetPropertyInteger('EntryDelaySeconds', 0);
$manual->TestSetPropertyInteger('AlarmDurationSeconds', 0);
$manual->TestSetPropertyString('Sensors', json_encode([alarmDurationSensor(7001)], JSON_THROW_ON_ERROR));
$manual->TestClearWrittenValues();
assertAlarmDuration($manual->ArmAway() === true, 'Manual-reset test must arm successfully.');
$testValues[7001] = true;
$manual->MessageSink(2, 7001, VM_UPDATE, [true, true, false]);
assertAlarmDuration(
    ($manual->TestTimers()['AlarmDuration']['interval'] ?? null) === 0
    && ($manual->TestWrittenValues()['AlarmOutputActive'] ?? null) === true,
    'Alarm duration 0 must keep the output active without an automatic timer.'
);
assertAlarmDuration($manual->ResetAlarmOutput() === true, 'Manual alarm-output reset must succeed while Alarm is active.');
assertAlarmDuration(
    ($manual->TestWrittenValues()['State'] ?? null) === 4
    && ($manual->TestWrittenValues()['AlarmOutputActive'] ?? null) === false,
    'Manual reset must silence only the alarm output and keep Alarm latched.'
);
assertAlarmDuration($testActions === [], 'Manual reset must not execute removed global actions.');

// A marked sensor must restart an already active alarm cycle when it triggers again.
$testValues[7001] = false;
$retrigger = new OpenHomeAlarm();
$retrigger->Create();
$retrigger->TestSetPropertyInteger('ExitDelaySeconds', 0);
$retrigger->TestSetPropertyInteger('EntryDelaySeconds', 0);
$retrigger->TestSetPropertyInteger('AlarmDurationSeconds', 30);
$retriggerSensor = alarmDurationSensor(7001);
$retriggerSensor['RetriggerAlarm'] = true;
$retrigger->TestSetPropertyString('Sensors', json_encode([$retriggerSensor], JSON_THROW_ON_ERROR));
assertAlarmDuration($retrigger->ArmAway(), 'Retrigger test must arm successfully.');
$testValues[7001] = true;
$retrigger->MessageSink(3, 7001, VM_UPDATE, [true, true, false]);
$testValues[7001] = false;
$retrigger->MessageSink(3, 7001, VM_UPDATE, [false, false, true]);
$testValues[7001] = true;
$retrigger->MessageSink(3, 7001, VM_UPDATE, [true, true, false]);
$retriggerHistory = json_decode($retrigger->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmDuration(
    ($retriggerHistory[0]['Event'] ?? null) === 'alarm_retriggered'
    && ($retrigger->TestTimers()['AlarmDuration']['interval'] ?? 0) > 0,
    'A selected sensor must renew the alarm duration and record the re-trigger while Alarm is active.'
);

// An alarm raised while disarmed must keep monitoring 24/7 sensors without evaluating normal sensors against mode None.
$testVariables[7002] = $testVariables[7001];
$testVariables[7003] = $testVariables[7001];
$testValues = [7001 => false, 7002 => false, 7003 => false];
$unarmedAlarm = new OpenHomeAlarm();
$unarmedAlarm->Create();
$unarmedAlarm->TestSetPropertyInteger('AlarmDurationSeconds', 30);
$unarmedAlarm->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'House'],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage']
], JSON_THROW_ON_ERROR));
$bothPartitions = ['Partition_main' => true, 'Partition_garage' => true];
$unarmedAlarm->TestSetPropertyString('Sensors', json_encode([
    array_replace(alarmDurationSensor(7001), $bothPartitions),
    array_replace(alarmDurationSensor(7002), [
        'Name'           => 'Water sensor',
        'AlwaysActive'   => true,
        'RetriggerAlarm' => true
    ], $bothPartitions),
    array_replace(alarmDurationSensor(7003), [
        'Name'           => 'Motion sensor',
        'RetriggerAlarm' => true
    ], $bothPartitions)
], JSON_THROW_ON_ERROR));
$unarmedAlarm->ApplyChanges();
$testValues[7002] = true;
$unarmedAlarm->MessageSink(4, 7002, VM_UPDATE, [true, true, false]);
$testValues[7002] = false;
$unarmedAlarm->MessageSink(5, 7002, VM_UPDATE, [false, true, true]);

foreach ([false, true] as $restore) {
    if ($restore) {
        $unarmedAlarm->ApplyChanges();
    }
    $historyBefore = $unarmedAlarm->GetEventHistory();
    $alarmsBefore = json_decode($unarmedAlarm->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions'];
    foreach ([7001, 7003] as $sensorID) {
        $testValues[$sensorID] = true;
        $unarmedAlarm->MessageSink(6, $sensorID, VM_UPDATE, [true, true, false]);
    }
    $alarmsAfter = json_decode($unarmedAlarm->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions'];
    foreach (['main', 'garage'] as $partitionID) {
        assertAlarmDuration(
            $alarmsAfter[$partitionID]['Mode']['Name'] === 'none'
            && $alarmsAfter[$partitionID]['State']['Name'] === 'alarm'
            && $alarmsAfter[$partitionID]['Alarm']['OutputActive'] === true
            && $alarmsAfter[$partitionID]['Alarm']['MemoryActive'] === true
            && $alarmsAfter[$partitionID]['Alarm']['LastSource'] === 'Water sensor'
            && $alarmsAfter[$partitionID]['Alarm'] === $alarmsBefore[$partitionID]['Alarm'],
            'Normal sensors must leave the original unarmed 24/7 alarm and its memory intact.'
        );
        assertAlarmDuration(
            $alarmsBefore[$partitionID]['Modes']['away']['Ready'] === true
            && $alarmsAfter[$partitionID]['Modes']['away']['Ready'] === false,
            'Normal sensors must still update arming readiness during an unarmed 24/7 alarm.'
        );
    }
    assertAlarmDuration(
        $unarmedAlarm->GetEventHistory() === $historyBefore,
        'Normal sensors must not log a retrigger during an unarmed 24/7 alarm.'
    );
    foreach ([7001, 7003] as $sensorID) {
        $testValues[$sensorID] = false;
        $unarmedAlarm->MessageSink(7, $sensorID, VM_UPDATE, [false, true, true]);
    }
}

$testValues[7002] = true;
$unarmedAlarm->MessageSink(8, 7002, VM_UPDATE, [true, true, false]);
$unarmedAlarmHistory = json_decode($unarmedAlarm->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
$retriggeredPartitions = array_column(array_filter(
    $unarmedAlarmHistory,
    static fn (array $event): bool => $event['Event'] === 'alarm_retriggered' && $event['Source'] === 'Water sensor'
), 'PartitionID');
sort($retriggeredPartitions);
assertAlarmDuration(
    $retriggeredPartitions === ['garage', 'main'],
    'A 24/7 sensor configured to retrigger must still renew the alarm in every assigned area.'
);

// Persisted deadlines restore the remaining timeout after ApplyChanges/restart.
$testActions = [];
$restart = new OpenHomeAlarm();
$restart->Create();
$restart->TestSetPropertyInteger('AlarmDurationSeconds', 30);
$restart->TestSetCurrentValue('Mode', 2);
$restart->TestSetCurrentValue('State', 4);
$restart->TestSetCurrentValue('AlarmOutputActive', true);
$restart->TestSetAttributeInteger('AlarmOutputActive', 1);
$restart->TestSetAttributeInteger('AlarmDurationDeadline', time() + 20);
$restart->ApplyChanges();
$restoredInterval = $restart->TestTimers()['AlarmDuration']['interval'] ?? 0;
assertAlarmDuration(
    $restoredInterval >= 19000 && $restoredInterval <= 20000,
    'ApplyChanges must restore the remaining alarm-output duration from the persisted deadline.'
);
assertAlarmDuration(
    ($restart->TestWrittenValues()['AlarmOutputActive'] ?? null) === true,
    'Restart recovery must publish that the alarm output is still active.'
);

// An expired persisted deadline is reset immediately and exactly once.
$testActions = [];
$expired = new OpenHomeAlarm();
$expired->Create();
$expired->TestSetPropertyInteger('AlarmDurationSeconds', 30);
$expired->TestSetCurrentValue('Mode', 2);
$expired->TestSetCurrentValue('State', 4);
$expired->TestSetCurrentValue('AlarmOutputActive', true);
$expired->TestSetAttributeInteger('AlarmOutputActive', 1);
$expired->TestSetAttributeInteger('AlarmDurationDeadline', time() - 1);
$expired->ApplyChanges();
assertAlarmDuration($testActions === [], 'An expired alarm deadline must not execute removed global actions during restart recovery.');
assertAlarmDuration(
    $expired->TestGetCurrentValue('State') === 2
    && ($expired->TestWrittenValues()['AlarmOutputActive'] ?? null) === false,
    'Expired deadline recovery must automatically restore a ready area to Armed.'
);

$switchOn = ['actionID' => 'SIREN', 'parameters' => ['TARGET' => 999, 'VALUE' => true]];
$switchOff = ['actionID' => 'SIREN', 'parameters' => ['TARGET' => 999, 'VALUE' => false]];
$encodedOn = json_encode($switchOn, JSON_THROW_ON_ERROR);
$encodedOff = json_encode($switchOff, JSON_THROW_ON_ERROR);
$testRow = ['Name' => 'Sirene', 'Action' => $encodedOn, 'ResetMode' => 1, 'SignalGenerator' => true];
$selection = json_encode([$encodedOn, 1, ''], JSON_THROW_ON_ERROR);
$testInstance = new OpenHomeAlarm();
$testInstance->Create();
$testInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([$testRow], JSON_THROW_ON_ERROR));
$testInstance->ApplyChanges();
$testEditorCaptions = array_column($testInstance->GetAlarmEscalationEditForm($testRow), 'caption');
assertAlarmDuration(
    in_array('Test signal generator', $testEditorCaptions, true)
        && in_array('Stop test', $testEditorCaptions, true)
        && !in_array('Test signal generator', array_column($testInstance->GetAlarmEscalationEditForm(
            array_replace($testRow, ['SignalGenerator' => false])
        ), 'caption'), true),
    'Only the signal generator editor must offer the test and stop controls.'
);
$testActions = [];
$testInstance->RequestAction('StartSignalGeneratorTest', $selection);
assertAlarmDuration(
    $testActions === [$switchOn]
        && $testInstance->TestTimers()['SignalGeneratorTest']['interval'] === 5000
        && $testInstance->TestGetCurrentValue('State') === 0
        && $testInstance->TestGetCurrentValue('AlarmOutputActive') === false
        && json_decode($testInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR) === [],
    'The form test must activate only the saved signal generator without starting an alarm or writing alarm events.'
);
$testInstance->ProcessSignalGeneratorTest();
assertAlarmDuration($testActions === [$switchOn], 'An early timer callback must preserve the test deadline.');
$testInstance->RequestAction('StopSignalGeneratorTest', true);
$testInstance->ProcessSignalGeneratorTest();
assertAlarmDuration(
    $testActions === [$switchOn, $switchOff]
        && $testInstance->TestTimers()['SignalGeneratorTest']['interval'] === 0,
    'Manually stopping a test must reset once even when an old timer callback follows.'
);

$testActions = [];
$testInstance->RequestAction('StartSignalGeneratorTest', $selection);
$pending = json_decode($testInstance->TestAttributes()['SignalGeneratorTest'], true, 512, JSON_THROW_ON_ERROR);
$pending['Deadline'] = time() - 1;
$testInstance->TestSetAttributeString('SignalGeneratorTest', json_encode($pending, JSON_THROW_ON_ERROR));
$testInstance->ProcessSignalGeneratorTest();
$testInstance->ProcessSignalGeneratorTest();
assertAlarmDuration($testActions === [$switchOn, $switchOff], 'The test deadline must automatically reset exactly once.');

$testActions = [];
$testInstance->RequestAction('StartSignalGeneratorTest', $selection);
$testInstance->MessageSink(0, 0, IPS_KERNELSTARTED, []);
assertAlarmDuration($testActions === [$switchOn, $switchOff], 'Kernel startup must reset an interrupted test without reactivating the signal generator.');

$customSwitchOff = ['actionID' => 'STOP_SIREN', 'parameters' => ['TARGET' => 999]];
$encodedCustomReset = json_encode($customSwitchOff, JSON_THROW_ON_ERROR);
$customRow = array_replace($testRow, ['ResetMode' => 2, 'ResetAction' => $encodedCustomReset]);
$testInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([$customRow], JSON_THROW_ON_ERROR));
$testActions = [];
$testInstance->RequestAction(
    'StartSignalGeneratorTest',
    json_encode([$encodedOn, 2, $encodedCustomReset], JSON_THROW_ON_ERROR)
);
$testInstance->TestSetPropertyString('AlarmEscalationSteps', json_encode([$testRow], JSON_THROW_ON_ERROR));
$testInstance->RequestAction('StopSignalGeneratorTest', true);
assertAlarmDuration(
    $testActions === [$switchOn, $customSwitchOff],
    'The test must use the custom reset saved at start even when the configuration later changes.'
);

// A manual test must also work before the saved output is put into service.
$noCategories = ['ApplyHome' => false, 'ApplyAway' => false, 'ApplyNight' => false, 'ApplyAlwaysActive' => false];
$inactive = ['Enabled' => false] + $noCategories;
$bench = new OpenHomeAlarm();
$bench->Create();
$customSelection = json_encode([$encodedOn, 2, $encodedCustomReset], JSON_THROW_ON_ERROR);
foreach ([
    [['Enabled' => false] + $testRow, $selection, $switchOff],
    [$inactive + $testRow, $selection, $switchOff],
    [['Enabled' => false, 'Actions' => [$inactive + $testRow]], $selection, $switchOff],
    [$inactive + $customRow, $customSelection, $customSwitchOff]
] as [$row, $candidate, $expectedReset]) {
    $bench->TestSetPropertyString('AlarmEscalationSteps', json_encode([$row], JSON_THROW_ON_ERROR));
    $bench->ApplyChanges();
    $testActions = [];
    $bench->RequestAction('StartSignalGeneratorTest', $candidate);
    assertAlarmDuration(
        $testActions === [$switchOn] && $bench->TestTimers()['SignalGeneratorTest']['interval'] === 5000
        && str_contains($bench->signalTestCaption, 'Automatic reset'),
        'A saved disabled signal generator with a valid reset is independently testable.'
    );
    $bench->RequestAction('StartSignalGeneratorTest', $candidate);
    assertAlarmDuration(
        str_contains($bench->signalTestCaption, 'already pending') && $testActions === [$switchOn],
        'A second test must not replace the first reset or repeat the action.'
    );
    $bench->RequestAction('StopSignalGeneratorTest', true);
    $bench->ProcessSignalGeneratorTest();
    assertAlarmDuration($testActions === [$switchOn, $expectedReset], 'The disabled test must use only its saved reset once.');
    $plan = AlarmEscalationPlan::steps(json_encode([$row], JSON_THROW_ON_ERROR));
    assertAlarmDuration(
        AlarmEscalationPlan::dueSteps($plan, AlarmEscalationPlan::start(1), 2) === [],
        'A disabled step must stay excluded from normal escalation.'
    );
}

$withoutReset = json_encode([$encodedOn, 0, ''], JSON_THROW_ON_ERROR);
$emptyCustom = json_encode([$encodedOn, 2, ''], JSON_THROW_ON_ERROR);
foreach ([
    [$noCategories + $testRow, $selection, 'disable the row'],
    [$inactive + ['ResetMode' => 0] + $testRow, $withoutReset, 'Select a reset behavior'],
    [$inactive + ['ResetMode' => 2] + $testRow, $emptyCustom, 'Select the custom reset action'],
    [$inactive + ['Action' => $encodedCustomReset] + $testRow, json_encode([$encodedCustomReset, 1, ''], JSON_THROW_ON_ERROR), 'Boolean action'],
    [$inactive + ['SignalGenerator' => false] + $testRow, $selection, 'No matching saved'],
    [$inactive + $customRow, json_encode([$encodedOn, 2, $encodedOff], JSON_THROW_ON_ERROR), 'No matching saved'],
    [$inactive + $testRow, 'not JSON', 'No matching saved'],
    [$inactive + $testRow, json_encode(['{}', 1, ''], JSON_THROW_ON_ERROR), 'No matching saved']
] as [$row, $candidate, $reason]) {
    $bench->TestSetPropertyString('AlarmEscalationSteps', json_encode([$row], JSON_THROW_ON_ERROR));
    $bench->signalTestCaption = '';
    $testActions = [];
    $bench->RequestAction('StartSignalGeneratorTest', $candidate);
    assertAlarmDuration(
        str_contains($bench->signalTestCaption, $reason) && !str_contains($bench->signalTestCaption, 'parameters')
        && !$testActions && $bench->TestTimers()['SignalGeneratorTest']['interval'] === 0,
        'Invalid test must give a specific inline hint and stay idle: ' . $reason
    );
}

$bench->TestSetPropertyString('AlarmEscalationSteps', json_encode([$inactive + $customRow], JSON_THROW_ON_ERROR));
$testActions = [];
$bench->RequestAction('StartSignalGeneratorTest', $customSelection);
$bench->MessageSink(0, 0, IPS_KERNELSTARTED, []);
$bench->ProcessSignalGeneratorTest();
assertAlarmDuration($testActions === [$switchOn, $customSwitchOff], 'Restart must reset a disabled generator test exactly once.');

foreach ([
    [false, 0, $selection, 'administrator'],
    [true, 2, $selection, 'disarmed'],
    [true, 0, json_encode([$encodedOff, 1, ''], JSON_THROW_ON_ERROR), 'saved signal generator']
] as [$administrator, $state, $candidate, $context]) {
    $testIsAdministrator = $administrator;
    $testInstance->TestSetCurrentValue('State', $state);
    $testActions = [];
    $testInstance->signalTestCaption = '';
    $testInstance->RequestAction('StartSignalGeneratorTest', $candidate);
    assertAlarmDuration(str_contains($testInstance->signalTestCaption, $context), 'Explain the rejection in the editor: ' . $context);
    assertAlarmDuration($testActions === [], 'Rejected signal generator test must have no external effect: ' . $context);
}

$testActions = [];
$testCallbackFailures = 0;
$testActionCallback = static function (string $actionID, array $parameters) use (&$testCallbackFailures): void
{
    if ($parameters['VALUE'] === false && $testCallbackFailures++ === 0) {
        throw new RuntimeException('Simulated reset failure.');
    }
};
$testInstance->RequestAction('StartSignalGeneratorTest', $selection);
$testInstance->RequestAction('StopSignalGeneratorTest', true);
assertAlarmDuration(
    ($testInstance->TestAttributes()['SignalGeneratorTestResult'] ?? '') === 'reset_failed',
    'A failed reset must be visible and allow a manual retry.'
);
$testInstance->RequestAction('StopSignalGeneratorTest', true);
$testActionCallback = null;
assertAlarmDuration(
    $testActions === [$switchOn, $switchOff, $switchOff],
    'Manual retry must run only the original saved reset action.'
);

$testValues[7001] = false;
$testSensor = array_replace(alarmDurationSensor(7001), ['AlwaysActive' => true]);
$testInstance->TestSetPropertyString('Sensors', json_encode([$testSensor], JSON_THROW_ON_ERROR));
$testInstance->ApplyChanges();
$testActions = [];
$testActionCallback = static function () use ($testInstance): void
{
    global $testValues, $testActionCallback;

    $testActionCallback = null;
    $testValues[7001] = true;
    $testInstance->MessageSink(0, 7001, VM_UPDATE, [true, true, false]);
};
$testInstance->RequestAction('StartSignalGeneratorTest', $selection);
assertAlarmDuration(
    ($testInstance->TestGetCurrentValue('AlarmOutputActive') ?? false) === true
        && $testActions === [$switchOn],
    'An alarm during the test command must activate without overlapping the test output command.'
);
$testInstance->ProcessAlarmEscalation();
$testInstance->ProcessSignalGeneratorTest();
assertAlarmDuration(
    $testActions === [$switchOn, $switchOff, $switchOn]
        && $testInstance->TestGetCurrentValue('SignalGeneratorActive') === true,
    'The real alarm must take over after test reset and remain active after a stale test timer callback.'
);

$form = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/form.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$alarmPanel = null;
foreach ($form['elements'] ?? [] as $element) {
    if (($element['type'] ?? null) === 'ExpansionPanel' && ($element['caption'] ?? null) === 'Alarm escalation') {
        $alarmPanel = $element;
        break;
    }
}
assertAlarmDuration(is_array($alarmPanel), 'Alarm escalation panel must remain available.');
$fields = [];
foreach ($alarmPanel['items'] ?? [] as $item) {
    if (isset($item['name'])) {
        $fields[$item['name']] = $item;
    }
}
assertAlarmDuration(
    ($fields['AlarmDurationSeconds']['type'] ?? null) === 'NumberSpinner'
    && ($fields['AlarmDurationSeconds']['minimum'] ?? null) === 0,
    'Alarm escalation panel must offer a non-negative alarm duration.'
);
assertAlarmDuration(
    ($fields['AutoRearmAfterAlarm']['type'] ?? null) === 'CheckBox',
    'Alarm escalation panel must expose the enabled-by-default automatic re-arm option.'
);

$locale = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/locale.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$translations = $locale['translations']['de'] ?? [];
foreach (['Alarm escalation', 'Alarm duration (seconds)', 'Alarm output active', 'Alarm output inactive'] as $translationKey) {
    assertAlarmDuration(isset($translations[$translationKey]), 'Missing German translation for ' . $translationKey . '.');
}

fwrite(STDOUT, "OpenHomeAlarm alarm duration and reset checks passed.\n");
