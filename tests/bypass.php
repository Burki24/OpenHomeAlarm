<?php

declare(strict_types=1);

require_once __DIR__ . '/symcon-runtime.php';

const VARIABLE_PRESENTATION_VALUE_PRESENTATION = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
const VM_UPDATE = 10603;

/** @var array<int,array<string,mixed>> */
$testVariables = [
    7001 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    7002 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    7003 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    7004 => ['VariableType' => 1, 'VariableCustomProfile' => '', 'VariableProfile' => '']
];

/** @var array<int,mixed> */
$testValues = [
    7001 => true,
    7002 => false,
    7003 => false,
    7004 => 2
];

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

$passageScriptCalls = [];

function IPS_ScriptExists(int $scriptID): bool
{
    return $scriptID === 9401;
}

function IPS_RunScriptEx(int $scriptID, array $parameters): bool
{
    global $passageScriptCalls;
    $passageScriptCalls[] = [$scriptID, $parameters];

    return true;
}

class IPSModuleStrict
{
    /** @var array<string,mixed> */
    private array $properties = [];

    /** @var array<string,int|string> */
    private array $attributes = [];

    /** @var array<string,array{interval:int,script:string}> */
    private array $timers = [];

    /** @var array<string,mixed> */
    private array $values = [];

    /** @var array<int,list<int>> */
    private array $messages = [];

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

    public function TestValue(string $ident): mixed
    {
        return $this->values[$ident] ?? null;
    }

    public function TestAttributeString(string $name): string
    {
        $value = $this->attributes[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    public function TestTimerInterval(string $name): int
    {
        return $this->timers[$name]['interval'] ?? 0;
    }

    public function TestSetAttributeString(string $name, string $value): void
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
        $this->values[$ident] = $value;
    }

    protected function GetValue(string $ident): mixed
    {
        return $this->values[$ident] ?? null;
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
        unset($this->messages[$senderID]);

        return true;
    }

    /** @return array<int,list<int>> */
    protected function GetMessageList(): array
    {
        return $this->messages;
    }

    protected function Translate(string $text): string
    {
        return $text;
    }

    protected function SendDebug(string $message, string $data, int $format): bool
    {
        return true;
    }
}

function assertBypass(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once dirname(__DIR__) . '/OpenHomeAlarm/module.php';

/** @return array<string,mixed> */
function bypassSensor(
    int $variableID,
    string $name,
    bool $armHome = false,
    bool $armAway = false,
    bool $armNight = false,
    bool $alwaysActive = false,
    bool $enabled = true,
    bool $allowAutomaticBypass = false,
    bool $allowPassage = false,
    bool $entryDelay = false,
    string $triggerValue = 'true',
    string $triggerCondition = 'equals'
): array {
    return [
        'Enabled'              => $enabled,
        'Name'                 => $name,
        'VariableID'           => $variableID,
        'SensorType'           => 0,
        'TriggerCondition'     => $triggerCondition,
        'TriggerValue'         => $triggerValue,
        'ArmHome'              => $armHome,
        'ArmAway'              => $armAway,
        'ArmNight'             => $armNight,
        'AlwaysActive'         => $alwaysActive,
        'AllowAutomaticBypass' => $allowAutomaticBypass,
        'AllowPassage'         => $allowPassage,
        'EntryDelay'           => $entryDelay
    ];
}

$instance = new OpenHomeAlarm();
$instance->Create();
$instance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$instance->TestSetPropertyInteger('EntryDelaySeconds', 0);

$sensors = [
    bypassSensor(7001, 'Haustür', armHome: true, armAway: true),
    bypassSensor(7002, 'Rauchmelder', alwaysActive: true),
    bypassSensor(7003, 'Küchenfenster', armAway: true),
    bypassSensor(9999, 'Defekter Nachtkontakt', armNight: true)
];
$instance->TestSetPropertyString('Sensors', json_encode($sensors, JSON_THROW_ON_ERROR));
$instance->ApplyChanges();

assertBypass($instance->TestValue('ReadyHome') === false, 'The triggered Home sensor must initially block Home.');
assertBypass($instance->TestValue('ReadyAway') === false, 'The triggered shared sensor must initially block Away.');
assertBypass($instance->TestValue('ReadyNight') === false, 'A missing Night sensor must fail safe before bypassing.');

assertBypass($instance->BypassSensor(7001) === true, 'A normal arming sensor must be bypassable while disarmed.');
assertBypass($instance->TestValue('BypassedSensors') === 'Haustür (main)', 'The bypass status must expose sensor and partition.');
assertBypass($instance->TestValue('ReadyHome') === true, 'Bypassing the only Home blocker must make Home ready.');
assertBypass($instance->TestValue('ReadyAway') === true, 'Bypassing the shared blocker must make Away ready.');
assertBypass(
    json_decode($instance->TestAttributeString('BypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === ['main:7001'],
    'The bypassed sensor assignment must be stored persistently.'
);

assertBypass($instance->BypassSensor(9999) === true, 'A missing configured arming sensor must remain explicitly bypassable.');
assertBypass($instance->TestValue('ReadyNight') === true, 'Bypassing a missing Night sensor must make Night ready.');
assertBypass(
    $instance->TestValue('BypassedSensors') === 'Haustür (main), Defekter Nachtkontakt (main)',
    'Multiple bypasses must be published in deterministic sensor order.'
);

$sameNames = new OpenHomeAlarm();
$sameNames->Create();
$sameNames->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Fenster', armHome: true),
    bypassSensor(7003, 'Fenster', armAway: true)
], JSON_THROW_ON_ERROR));
$sameNames->ApplyChanges();
assertBypass($sameNames->BypassSensor(7001), 'The first equally named sensor must be bypassable by ID.');
assertBypass($sameNames->BypassSensor(7003), 'The second equally named sensor must be bypassable by ID.');
assertBypass(
    $sameNames->TestValue('BypassedSensors') === 'Fenster (main), Fenster (main)',
    'Equal sensor names must not hide different bypassed sources or expose IDs.'
);

assertBypass($instance->BypassSensor(7002) === false, 'A 24/7 sensor must never be bypassable.');
assertBypass($instance->ArmHome() === true, 'Home arming must succeed with its blocker bypassed.');
assertBypass($instance->TestValue('State') === 2, 'The system must enter Armed after successful bypass-assisted arming.');
assertBypass($instance->BypassSensor(7003) === false, 'New bypasses must be rejected while armed.');
assertBypass($instance->RemoveSensorBypass(7001) === false, 'Existing bypasses must be immutable while armed.');
assertBypass($instance->ClearSensorBypasses() === false, 'All bypasses must not be clearable while armed.');

$instance->MessageSink(1, 7001, VM_UPDATE, [true, true, 0]);
assertBypass($instance->TestValue('State') === 2, 'A bypassed sensor update must not trigger an alarm while armed.');

assertBypass($instance->Disarm() === true, 'Disarming must always succeed.');
assertBypass($instance->TestValue('State') === 0 && $instance->TestValue('Mode') === 0, 'Disarming must return to None/Disarmed.');
assertBypass($instance->TestValue('BypassedSensors') === '', 'Disarming must clear every temporary bypass.');
assertBypass(
    json_decode($instance->TestAttributeString('BypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'The persistent bypass list must be empty after disarming.'
);
assertBypass($instance->TestValue('ReadyHome') === false, 'After bypass cleanup, the still-triggered Home sensor must block Home again.');
assertBypass($instance->TestValue('ReadyNight') === false, 'After bypass cleanup, the missing Night sensor must block Night again.');

assertBypass($instance->BypassSensor(7003) === true, 'Another normal sensor must be bypassable while disarmed.');
assertBypass($instance->RemoveSensorBypass(7003) === true, 'One bypass must be removable while disarmed.');
assertBypass($instance->TestValue('BypassedSensors') === '', 'Removing the last bypass must clear the status text.');

assertBypass($instance->BypassSensor(7003) === true, 'The sensor must be bypassable again for the clear-all test.');
assertBypass($instance->ClearSensorBypasses() === true, 'ClearSensorBypasses must succeed while disarmed.');
assertBypass($instance->TestValue('BypassedSensors') === '', 'ClearSensorBypasses must clear the published bypass list.');

$instance->BypassSensor(7003);
$reconfiguredSensors = [
    bypassSensor(7001, 'Haustür', armHome: true, armAway: true),
    bypassSensor(7002, 'Rauchmelder', alwaysActive: true),
    bypassSensor(7003, 'Küchenfenster', armAway: true, alwaysActive: true)
];
$instance->TestSetPropertyString('Sensors', json_encode($reconfiguredSensors, JSON_THROW_ON_ERROR));
$instance->ApplyChanges();
assertBypass(
    json_decode($instance->TestAttributeString('BypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'ApplyChanges must remove a bypass when that sensor becomes 24/7 active.'
);
assertBypass($instance->TestValue('BypassedSensors') === '', 'Stale bypass status must be cleared after reconfiguration.');

$automatic = new OpenHomeAlarm();
$automatic->Create();
$automatic->TestSetPropertyInteger('ExitDelaySeconds', 0);
$automatic->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Bedroom window', armNight: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$automatic->ApplyChanges();
assertBypass($automatic->ArmNight() === false, 'Existing arming calls must still reject an active sensor.');
assertBypass($automatic->ArmNight(null, null, true) === true, 'An opted-in active sensor may be bypassed for one arming call.');
assertBypass(
    json_decode($automatic->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === ['main:7001'],
    'Automatic bypass assignments must be persisted separately from manual bypasses.'
);
$automaticState = json_decode($automatic->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(($automaticState['BypassedSensors'][0]['Automatic'] ?? false) === true, 'The control API must identify automatic bypasses.');
$automatic->ApplyChanges();
assertBypass($automatic->TestValue('State') === 2, 'An active bypassed sensor must not alarm after ApplyChanges.');
assertBypass($automatic->TestValue('BypassedSensors') !== '', 'An automatic bypass must remain visible after ApplyChanges.');
$testValues[7001] = false;
$automatic->MessageSink(1, 7001, VM_UPDATE, [false, true, 0]);
assertBypass($automatic->TestValue('State') === 2, 'Returning to normal must not itself trigger an alarm.');
assertBypass($automatic->TestValue('BypassedSensors') === '', 'The automatic bypass must end at the first normal value.');
assertBypass(
    json_decode($automatic->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'Restoring monitoring must clear the persisted automatic bypass.'
);
$testValues[7001] = true;
$automatic->MessageSink(1, 7001, VM_UPDATE, [true, false, 0]);
assertBypass($automatic->TestValue('State') === 4, 'A new trigger after restoration must raise the alarm.');
$events = json_decode($automatic->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(in_array('sensor_auto_bypassed', array_column($events, 'Event'), true), 'Automatic bypass creation must be logged.');
assertBypass(in_array('sensor_auto_bypass_restored', array_column($events, 'Event'), true), 'Automatic bypass restoration must be logged.');
$automatic->Disarm();

$normalValueBypass = new OpenHomeAlarm();
$normalValueBypass->Create();
$normalValueBypass->TestSetPropertyInteger('ExitDelaySeconds', 0);
$normalValueBypass->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(
        7004,
        'Multi-state window',
        armAway: true,
        allowAutomaticBypass: true,
        triggerValue: '0',
        triggerCondition: 'not_equals'
    )
], JSON_THROW_ON_ERROR));
$normalValueBypass->ApplyChanges();
assertBypass(
    $normalValueBypass->ArmAway(null, null, true) === true,
    'A permitted multi-state sensor outside its normal value may be bypassed for one arming call.'
);
$testValues[7004] = 0;
$normalValueBypass->MessageSink(1, 7004, VM_UPDATE, [0, true, 2]);
assertBypass(
    json_decode($normalValueBypass->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'A multi-state automatic bypass must end when the configured normal value returns.'
);
$normalValueBypass->Disarm();

$testValues[7003] = true;
$notPermitted = new OpenHomeAlarm();
$notPermitted->Create();
$notPermitted->TestSetPropertyInteger('ExitDelaySeconds', 0);
$notPermitted->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Allowed window', armAway: true, allowAutomaticBypass: true),
    bypassSensor(7003, 'Protected door', armAway: true)
], JSON_THROW_ON_ERROR));
$notPermitted->ApplyChanges();
assertBypass($notPermitted->ArmAway(null, null, true) === false, 'An unapproved active sensor must still block arming.');
assertBypass($notPermitted->TestValue('State') === 0, 'Rejected arming must leave the system disarmed.');
assertBypass(
    json_decode($notPermitted->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'A rejected arming attempt must not leave an automatic bypass behind.'
);

$unavailable = new OpenHomeAlarm();
$unavailable->Create();
$unavailable->TestSetPropertyInteger('ExitDelaySeconds', 0);
$unavailable->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(9999, 'Missing window', armAway: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$unavailable->ApplyChanges();
assertBypass($unavailable->ArmAway(null, null, true) === false, 'An unavailable sensor must never be automatically bypassed.');

$testValues[7002] = true;
$blockingFault = new OpenHomeAlarm();
$blockingFault->Create();
$blockingFault->TestSetPropertyInteger('ExitDelaySeconds', 0);
$blockingFault->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Allowed window', armAway: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$blockingFault->TestSetPropertyString('FaultInputs', json_encode([[
    'Enabled'   => true, 'Name' => 'Door tamper', 'VariableID' => 7002,
    'FaultType' => 0, 'TriggerValue' => 'true', 'BlockArming' => true, 'TriggerAlarm' => false
]], JSON_THROW_ON_ERROR));
$blockingFault->ApplyChanges();
assertBypass($blockingFault->ArmAway(null, null, true) === false, 'A blocking fault must prevent bypass-assisted arming.');
assertBypass(
    json_decode($blockingFault->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'A blocking fault must not leave a proposed automatic bypass behind.'
);
$testValues[7002] = false;

$scheduled = new OpenHomeAlarm();
$scheduled->Create();
$scheduled->TestSetPropertyInteger('ExitDelaySeconds', 0);
$scheduled->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Scheduled window', armNight: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$scheduledMinute = mktime(2, 35, 0, 9, 26, 2026);
$schedule = [
    'Enabled' => true, 'Name' => 'Night check', 'Time' => '02:35',
    'Mode'    => 'night', 'BypassActiveSensors' => true
];
foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $weekday) {
    $schedule[$weekday] = true;
}
$scheduled->TestSetPropertyString('AutomaticArmingSchedules', json_encode([$schedule], JSON_THROW_ON_ERROR));
$scheduled->ApplyChanges();
$executeSchedule = new ReflectionMethod(OpenHomeAlarm::class, 'ExecuteAutomaticArmingAt');
$executeSchedule->invoke($scheduled, $scheduledMinute);
assertBypass($scheduled->TestValue('State') === 2, 'An opted-in weekly schedule must arm with an eligible active sensor.');
assertBypass(
    json_decode($scheduled->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === ['main:7001'],
    'The weekly schedule must use the same persistent automatic-bypass path as the public API.'
);
$scheduled->Disarm();

$delayed = new OpenHomeAlarm();
$delayed->Create();
$delayed->TestSetPropertyInteger('ExitDelaySeconds', 30);
$delayed->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Open window', armNight: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$delayed->ApplyChanges();
assertBypass($delayed->ArmNight(null, null, true), 'An opted-in active sensor may start an exit delay.');
assertBypass($delayed->TestValue('State') === 1, 'The normal exit delay must remain active.');
$delayed->CompleteExitDelay();
assertBypass($delayed->TestValue('State') === 2, 'A still-open approved contact must not cancel arming at the end of the exit delay.');
$testValues[7001] = false;
$delayed->ApplyChanges();
assertBypass($delayed->TestValue('State') === 2, 'A normal contact on restart must keep the system armed.');
assertBypass(
    json_decode($delayed->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'ApplyChanges must restore monitoring if the bypassed contact has returned to normal.'
);
$testValues[7001] = true;
$delayed->MessageSink(1, 7001, VM_UPDATE, [true, false, 0]);
assertBypass($delayed->TestValue('State') === 4, 'A contact re-opened after restart must alarm.');
$delayed->Disarm();

$strictSchedule = new OpenHomeAlarm();
$strictSchedule->Create();
$strictSchedule->TestSetPropertyInteger('ExitDelaySeconds', 0);
$strictSchedule->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Scheduled window', armNight: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$schedule['BypassActiveSensors'] = false;
$strictSchedule->TestSetPropertyString('AutomaticArmingSchedules', json_encode([$schedule], JSON_THROW_ON_ERROR));
$strictSchedule->ApplyChanges();
$executeSchedule->invoke($strictSchedule, $scheduledMinute);
assertBypass($strictSchedule->TestValue('State') === 0, 'A schedule without the option must still reject the active sensor.');

$partitioned = new OpenHomeAlarm();
$partitioned->Create();
$partitioned->TestSetPropertyInteger('ExitDelaySeconds', 0);
$partitioned->TestSetPropertyString('Partitions', '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"garage","Name":"Garage"}]');
$partitioned->TestSetPropertyString('Sensors', json_encode([
    array_merge(bypassSensor(7001, 'Main window', armAway: true, allowAutomaticBypass: true), ['Partition_main' => true]),
    array_merge(bypassSensor(7003, 'Garage door', armAway: true), ['Partition_garage' => true])
], JSON_THROW_ON_ERROR));
$partitioned->ApplyChanges();
assertBypass($partitioned->ArmAway(null, null, true) === false, 'A blocked area must prevent partial global arming.');
assertBypass(
    json_decode($partitioned->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'Global arming failure must not persist bypasses in another area.'
);
assertBypass($partitioned->ArmPartition('main', 'away', 0, null, true) === false, 'The main area must still represent the complete system.');
assertBypass($partitioned->ArmPartition('garage', 'away', 0, null, true) === false, 'A protected garage contact must block its area.');

$partitioned->TestSetPropertyString('Sensors', json_encode([
    array_merge(bypassSensor(7001, 'Main window', armAway: true, allowAutomaticBypass: true), ['Partition_main' => true]),
    array_merge(bypassSensor(7003, 'Garage door', armAway: true, allowAutomaticBypass: true), ['Partition_garage' => true])
], JSON_THROW_ON_ERROR));
$partitioned->ApplyChanges();
assertBypass($partitioned->ArmPartition('garage', 'away', 0, null, true) === true, 'A single area may bypass its own approved contact.');
assertBypass(
    json_decode($partitioned->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === ['garage:7003'],
    'An area-local arming call must not bypass the same or another sensor in main.'
);
$partitionState = json_decode($partitioned->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed',
    'Arming one area must leave main disarmed.'
);
$testValues[7003] = false;
$partitioned->MessageSink(1, 7003, VM_UPDATE, [false, true, 0]);
assertBypass(
    json_decode($partitioned->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'An area-local automatic bypass must end when its sensor returns to normal.'
);
$testValues[7003] = true;
$partitioned->MessageSink(1, 7003, VM_UPDATE, [true, false, 0]);
$partitionState = json_decode($partitioned->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'alarm', 'A re-opened garage contact must alarm its area.');
$partitioned->DisarmPartition('garage');
assertBypass($partitioned->ArmAway(0, null, true) === true, 'Global arming may bypass approved active contacts in every area.');
assertBypass(
    json_decode($partitioned->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === ['garage:7003', 'main:7001'],
    'Global arming must retain separate bypass assignments for every area.'
);
$partitioned->Disarm();
assertBypass(
    json_decode($partitioned->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'Disarming all areas must remove every automatic bypass.'
);

$lostSensor = new OpenHomeAlarm();
$lostSensor->Create();
$lostSensor->TestSetPropertyInteger('ExitDelaySeconds', 0);
$lostSensor->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Lost window', armAway: true, allowAutomaticBypass: true)
], JSON_THROW_ON_ERROR));
$lostSensor->ApplyChanges();
assertBypass($lostSensor->ArmAway(null, null, true), 'The unavailable-sensor test requires an armed bypass.');
$savedVariable = $testVariables[7001];
unset($testVariables[7001]);
$lostSensor->MessageSink(1, 7001, OM_UNREGISTER, []);
assertBypass(
    json_decode($lostSensor->TestAttributeString('AutoBypassedSensorIDs'), true, 512, JSON_THROW_ON_ERROR) === [],
    'A sensor that becomes unavailable must not remain automatically bypassed.'
);
assertBypass($lostSensor->TestValue('SystemFault') === true, 'A lost automatically bypassed sensor must still be reported as a system fault.');
$testVariables[7001] = $savedVariable;

$testValues[7001] = false;
$testValues[7002] = false;
$passage = new OpenHomeAlarm();
$passage->Create();
$passage->TestSetPropertyInteger('ExitDelaySeconds', 0);
$passage->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Front door', armAway: true, allowPassage: true),
    bypassSensor(7002, 'Kitchen window', armAway: true)
], JSON_THROW_ON_ERROR));
$passage->ApplyChanges();
assertBypass($passage->GrantPassage(7001) === false, 'Passage must be rejected while the area is disarmed.');
assertBypass($passage->ArmAway(), 'The passage test requires an armed area.');
assertBypass($passage->GrantPassage(7002) === false, 'A sensor without explicit passage permission must be rejected.');
assertBypass($passage->GrantPassage(7001, 0) === false, 'A zero passage timeout must be rejected.');
assertBypass($passage->GrantPassage(7001, 3601) === false, 'An excessive passage timeout must be rejected.');
assertBypass($passage->GrantPassage(7001, 120), 'An approved sensor must receive one passage release while armed.');
$passageState = json_decode($passage->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    ($passageState['Passage']['Active'] ?? false) === true
    && ($passageState['Passage']['Phase'] ?? null) === 'waiting'
    && ($passageState['Passage']['Sensor'] ?? null) === 'Front door'
    && !array_key_exists('VariableID', $passageState['Passage']),
    'The control state must publish the waiting passage without exposing its source ID.'
);
assertBypass($passage->GrantPassage(7001) === false, 'An active release must not be extended by repeated calls.');
$testValues[7001] = true;
$passage->MessageSink(1, 7001, VM_UPDATE, [true, false, 0]);
assertBypass($passage->TestValue('State') === 2, 'Opening the released sensor must keep the area armed.');
$passage->ApplyChanges();
assertBypass($passage->TestValue('State') === 2, 'A triggered passage release must survive ApplyChanges without raising an alarm.');
$passageState = json_decode($passage->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(($passageState['Passage']['Phase'] ?? null) === 'triggered', 'The passage phase must survive restart recovery.');
$testValues[7001] = false;
$passage->ApplyChanges();
$passageState = json_decode($passage->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(($passageState['Passage']['Active'] ?? true) === false, 'Restart recovery must complete a passage whose sensor returned to normal while offline.');
$testValues[7001] = true;
$passage->MessageSink(1, 7001, VM_UPDATE, [true, false, 0]);
assertBypass($passage->TestValue('State') === 4, 'Reopening after a completed passage must raise the normal alarm.');
$passage->Disarm();

$testValues[7001] = false;
$testValues[7002] = false;
$otherSensor = new OpenHomeAlarm();
$otherSensor->Create();
$otherSensor->TestSetPropertyInteger('ExitDelaySeconds', 0);
$otherSensor->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Front door', armAway: true, allowPassage: true),
    bypassSensor(7002, 'Kitchen window', armAway: true)
], JSON_THROW_ON_ERROR));
$otherSensor->ApplyChanges();
assertBypass($otherSensor->ArmAway() && $otherSensor->GrantPassage(7001), 'The independent-sensor test requires an active release.');
$testValues[7002] = true;
$otherSensor->MessageSink(1, 7002, VM_UPDATE, [true, false, 0]);
assertBypass($otherSensor->TestValue('State') === 4, 'A passage release must never suppress another sensor.');
$otherSensor->Disarm();

$testValues[7001] = false;
$entryPassage = new OpenHomeAlarm();
$entryPassage->Create();
$entryPassage->TestSetPropertyInteger('ExitDelaySeconds', 0);
$entryPassage->TestSetPropertyInteger('EntryDelaySeconds', 30);
$entryPassage->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Front door', armHome: true, allowPassage: true, entryDelay: true)
], JSON_THROW_ON_ERROR));
$entryPassage->ApplyChanges();
assertBypass($entryPassage->ArmHome(), 'The entry-delay passage test requires Home to be armed.');
$testValues[7001] = true;
$entryPassage->MessageSink(1, 7001, VM_UPDATE, [true, false, 0]);
assertBypass($entryPassage->TestValue('State') === 3, 'The protected door must first start its normal entry delay.');
$testValues[7001] = false;
assertBypass($entryPassage->GrantPassage(7001), 'A trusted automation must be able to acknowledge the matching entry delay.');
assertBypass($entryPassage->TestValue('State') === 2, 'Acknowledging passage must restore Armed without disarming.');
$entryState = json_decode($entryPassage->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    ($entryState['Passage']['Active'] ?? true) === false,
    'Acknowledging an entry delay after the door has closed must not authorize another future opening.'
);
$entryPassage->Disarm();

$testValues[7001] = false;
$timeoutPassage = new OpenHomeAlarm();
$timeoutPassage->Create();
$timeoutPassage->TestSetPropertyInteger('ExitDelaySeconds', 0);
$timeoutPassage->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Front door', armAway: true, allowPassage: true)
], JSON_THROW_ON_ERROR));
$timeoutPassage->ApplyChanges();
assertBypass($timeoutPassage->ArmAway() && $timeoutPassage->GrantPassage(7001), 'The timeout test requires an active passage release.');
$testValues[7001] = true;
$timeoutPassage->MessageSink(1, 7001, VM_UPDATE, [true, false, 0]);
$runtime = json_decode($timeoutPassage->TestAttributeString('PassageRuntime'), true, 512, JSON_THROW_ON_ERROR);
$runtime['main']['Deadline'] = time() - 1;
$timeoutPassage->TestSetAttributeString('PassageRuntime', json_encode($runtime, JSON_THROW_ON_ERROR));
$timeoutPassage->UpdatePassageRuntime();
assertBypass($timeoutPassage->TestValue('State') === 4, 'An open sensor at passage timeout must raise the normal alarm immediately.');

$testValues[7001] = false;
$waitingExpiry = new OpenHomeAlarm();
$waitingExpiry->Create();
$waitingExpiry->TestSetPropertyInteger('ExitDelaySeconds', 0);
$waitingExpiry->TestSetPropertyString('Sensors', json_encode([
    bypassSensor(7001, 'Front door', armAway: true, allowPassage: true)
], JSON_THROW_ON_ERROR));
$waitingExpiry->ApplyChanges();
assertBypass($waitingExpiry->ArmAway() && $waitingExpiry->GrantPassage(7001), 'The waiting-expiry test requires an active release.');
$runtime = json_decode($waitingExpiry->TestAttributeString('PassageRuntime'), true, 512, JSON_THROW_ON_ERROR);
$runtime['main']['Deadline'] = time() - 1;
$waitingExpiry->TestSetAttributeString('PassageRuntime', json_encode($runtime, JSON_THROW_ON_ERROR));
$waitingExpiry->UpdatePassageRuntime();
$waitingState = json_decode($waitingExpiry->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    $waitingExpiry->TestValue('State') === 2 && ($waitingState['Passage']['Active'] ?? true) === false,
    'An unused passage release must expire without changing the armed state.'
);

$testValues[7003] = false;
$partitionPassage = new OpenHomeAlarm();
$partitionPassage->Create();
$partitionPassage->TestSetPropertyInteger('ExitDelaySeconds', 0);
$partitionPassage->TestSetPropertyString('Partitions', '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"garage","Name":"Garage"}]');
$partitionPassage->TestSetPropertyString('Sensors', json_encode([
    array_merge(
        bypassSensor(7003, 'Garage door', armAway: true, allowPassage: true),
        ['Partition_main' => false, 'Partition_garage' => true]
    )
], JSON_THROW_ON_ERROR));
$partitionPassage->ApplyChanges();
assertBypass($partitionPassage->ArmPartition('garage', 'away', 0), 'The garage must arm independently for its passage test.');
assertBypass($partitionPassage->GrantPassagePartition('garage', 7003, 90), 'A passage release must be assignable to one non-default area.');
$testValues[7003] = true;
$partitionPassage->MessageSink(1, 7003, VM_UPDATE, [true, false, 0]);
$partitionState = json_decode($partitionPassage->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
    && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed'
    && ($partitionState['Partitions']['garage']['Passage']['Phase'] ?? null) === 'triggered',
    'An area-local passage must leave other areas unchanged and its own area armed.'
);
$testValues[7003] = false;
$partitionPassage->MessageSink(1, 7003, VM_UPDATE, [false, true, 0]);
$partitionState = json_decode($partitionPassage->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(($partitionState['Partitions']['garage']['Passage']['Active'] ?? true) === false, 'Closing must complete an area-local passage.');
assertBypass($partitionPassage->GrantPassagePartition('garage', 7003), 'The garage must accept another release after completing the first.');
$partitionPassage->DisarmPartition('garage');
assertBypass(
    json_decode($partitionPassage->TestAttributeString('PassageRuntime'), true, 512, JSON_THROW_ON_ERROR) === [],
    'Disarming an area must clear its pending passage release.'
);

$testValues[7003] = false;
$multiPassage = new OpenHomeAlarm();
$multiPassage->Create();
$multiPassage->TestSetPropertyInteger('PassageEndScript', 9401);
$multiPassage->TestSetPropertyInteger('ExitDelaySeconds', 0);
$multiPassage->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"garage","Name":"Garage"},{"Enabled":true,"ID":"shed","Name":"Shed"}]'
);
$multiPassage->TestSetPropertyString('Sensors', json_encode([
    array_merge(
        bypassSensor(7003, 'Shared door', armAway: true, allowPassage: true),
        ['Partition_main' => false, 'Partition_garage' => true, 'Partition_shed' => true]
    )
], JSON_THROW_ON_ERROR));
$multiPassage->ApplyChanges();
assertBypass($multiPassage->ArmPartitions(['garage', 'shed'], 'away', 0), 'Both shared-door areas must arm for the multi-passage test.');
assertBypass(
    !$multiPassage->GrantPassagePartitions(['garage', 'main', 'shed'], 7003, 90),
    'One invalid target must reject a multi-area passage without creating partial grants.'
);
assertBypass(
    json_decode($multiPassage->TestAttributeString('PassageRuntime'), true, 512, JSON_THROW_ON_ERROR) === [],
    'Rejected multi-area passage must leave every selected area protected.'
);
assertBypass(
    $multiPassage->GrantPassagePartitions(['garage', 'shed'], 7003, 90),
    'The same approved sensor must be releasable atomically in two armed areas.'
);
$multiPassageRuntime = json_decode($multiPassage->TestAttributeString('PassageRuntime'), true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    array_keys($multiPassageRuntime) === ['garage', 'shed'],
    'A valid multi-area passage must create matching releases only for the requested areas.'
);
$testValues[7003] = true;
$multiPassage->MessageSink(time(), 7003, VM_UPDATE, [true, false, 0]);
$testValues[7003] = false;
$multiPassage->MessageSink(time(), 7003, VM_UPDATE, [false, true, 0]);
$multiPassage->UpdatePassageRuntime();
assertBypass(
    $passageScriptCalls === [] && $multiPassage->TestAttributeString('PassageRuntime') === '[]'
        && $multiPassage->TestTimerInterval('PassageRuntime') > 0,
    'Closing must end monitoring bypass immediately and leave the script waiting for its original deadline.'
);
$pendingPassageScripts = json_decode($multiPassage->TestAttributeString('PendingPassageEndScripts') ?: '[]', true, 512, JSON_THROW_ON_ERROR);
assertBypass(
    ($pendingPassageScripts[7003]['Deadline'] ?? null) === $multiPassageRuntime['garage']['Deadline'],
    'The optional script must retain the original deadline after closing.'
);
$multiPassage->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
assertBypass(
    $passageScriptCalls === []
        && json_decode($multiPassage->TestAttributeString('PendingPassageEndScripts'), true, 512, JSON_THROW_ON_ERROR) === $pendingPassageScripts
        && $multiPassage->TestTimerInterval('PassageRuntime') > 0,
    'Restart before the deadline must retain the original script deadline and reschedule its timer.'
);
$pendingPassageScripts[7003]['Deadline'] = time() - 1;
$multiPassage->TestSetAttributeString('PendingPassageEndScripts', json_encode($pendingPassageScripts, JSON_THROW_ON_ERROR));
$multiPassage->UpdatePassageRuntime();
$multiPassage->UpdatePassageRuntime();
assertBypass(
    count($passageScriptCalls) === 1
        && $passageScriptCalls[0][0] === 9401
        && $passageScriptCalls[0][1]['OHA_PASSAGE_SENSOR_ID'] === 7003
        && $passageScriptCalls[0][1]['OHA_PASSAGE_SENSOR_NAME'] === 'Shared door'
        && $multiPassage->TestTimerInterval('PassageRuntime') === 0,
    'A closed contact shared by two areas must start the script exactly once with the contact as the source.'
);

$createPassageScriptFixture = static function (int $contactID = 7001, string $triggerValue = 'true', string $condition = 'equals'): OpenHomeAlarm
{
    $module = new OpenHomeAlarm();
    $module->Create();
    $module->TestSetPropertyInteger('PassageEndScript', 9401);
    $module->TestSetPropertyString('Sensors', json_encode([
        array_replace(bypassSensor($contactID, 'Door', armAway: true, allowPassage: true), [
            'TriggerValue'     => $triggerValue,
            'TriggerCondition' => $condition
        ])
    ], JSON_THROW_ON_ERROR));
    $module->ApplyChanges();
    assertBypass($module->ArmAway(0) && $module->GrantPassage($contactID, 90), 'The script test requires an approved main-area passage.');

    return $module;
};
$makePassageScriptDue = static function (OpenHomeAlarm $module, int $contactID = 7001): void
{
    foreach (['PassageRuntime', 'PendingPassageEndScripts'] as $attribute) {
        $stored = json_decode($module->TestAttributeString($attribute), true, 512, JSON_THROW_ON_ERROR);
        $key = $attribute === 'PassageRuntime' ? 'main' : $contactID;
        if (isset($stored[$key])) {
            $stored[$key]['Deadline'] = time() - 1;
            $module->TestSetAttributeString($attribute, json_encode($stored, JSON_THROW_ON_ERROR));
        }
    }
};
$passageScriptCalls = [];
foreach (['opened', 'unreadable', 'disarmed', 'restart after deadline'] as $scenario) {
    $testValues[7001] = false;
    $scriptPassage = $createPassageScriptFixture();
    switch ($scenario) {
        case 'opened':
            $testValues[7001] = true;
            $scriptPassage->MessageSink(time(), 7001, VM_UPDATE, [true, false, 0]);
            break;
        case 'unreadable':
            unset($testValues[7001]);
            break;
        case 'disarmed':
            $scriptPassage->Disarm();
            assertBypass($scriptPassage->TestAttributeString('PendingPassageEndScripts') === '[]', 'Disarming must cancel the pending script.');
            break;
    }
    $makePassageScriptDue($scriptPassage);
    if ($scenario === 'restart after deadline') {
        $scriptPassage->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
    }
    $scriptPassage->UpdatePassageRuntime();
    assertBypass($passageScriptCalls === [], 'The script must not start when the passage is ' . $scenario . '.');
    if ($scenario === 'opened') {
        assertBypass($scriptPassage->TestValue('State') === 4, 'An open door must still trigger the normal timeout alarm.');
    }
}

$testValues[7004] = 2;
$ambiguousContact = $createPassageScriptFixture(7004, '1');
$makePassageScriptDue($ambiguousContact, 7004);
$ambiguousContact->UpdatePassageRuntime();
assertBypass($passageScriptCalls === [], 'A value other than an explicitly configured closed state cannot authorize a non-Boolean contact.');
$explicitClosedContact = $createPassageScriptFixture(7004, '2', 'not_equals');
$makePassageScriptDue($explicitClosedContact, 7004);
$explicitClosedContact->ApplyChanges();
$explicitClosedContact->UpdatePassageRuntime();
assertBypass(
    count($passageScriptCalls) === 1 && $passageScriptCalls[0][1]['OHA_PASSAGE_SENSOR_ID'] === 7004,
    'An unchanged, explicitly closed contact may start the script once at the deadline, including after applying the configuration.'
);

$passageEvents = json_decode($passage->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertBypass(in_array('passage_granted', array_column($passageEvents, 'Event'), true), 'Passage creation must be logged.');
assertBypass(in_array('passage_started', array_column($passageEvents, 'Event'), true), 'Passage start must be logged.');
assertBypass(in_array('passage_completed', array_column($passageEvents, 'Event'), true), 'Passage completion must be logged.');

fwrite(STDOUT, "OpenHomeAlarm sensor bypass and passage checks passed.\n");
