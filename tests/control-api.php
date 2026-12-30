<?php

declare(strict_types=1);

require_once __DIR__ . '/symcon-runtime.php';

const VARIABLE_PRESENTATION_VALUE_PRESENTATION = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
const VARIABLETYPE_STRING = 3;
const VM_UPDATE = 10603;

$testAdministrator = false;

function IPS_IsAdministrator(): bool
{
    global $testAdministrator;

    return $testAdministrator;
}

/** @var array<int,array<string,mixed>> */
$testVariables = [
    2001 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => '', 'VariableChanged' => 100, 'VariableUpdated' => 110],
    2002 => ['VariableType' => 0, 'VariableCustomProfile' => '', 'VariableProfile' => '', 'VariableChanged' => 120, 'VariableUpdated' => 130],
    2003 => ['VariableType' => 3, 'VariableCustomProfile' => '', 'VariableProfile' => ''],
    2004 => ['VariableType' => 1, 'VariableCustomProfile' => '', 'VariableProfile' => '']
];

/** @var array<int,mixed> */
$testValues = [
    2001 => false,
    2002 => false,
    2003 => 'IDLE',
    2004 => 0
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

function IPS_GetObject(int $objectID): array
{
    return ['ParentID' => 0, 'ObjectIsReadOnly' => false];
}

$testObjectNames = [];

function IPS_GetName(int $id): string
{
    global $testObjectNames;

    return $testObjectNames[$id];
}

function IPS_SetName(int $id, string $name): bool
{
    global $testObjectNames;
    $testObjectNames[$id] = $name;

    return true;
}

function SetValueString(int $variableID, string $value): bool
{
    global $testValues;

    $testValues[$variableID] = $value;

    return true;
}

class IPSModuleStrict
{
    /** @var array<string,string> */
    private array $buffers = [];

    /** @var array<string,mixed> */
    private array $properties = [];

    /** @var array<string,int|string> */
    private array $attributes = [];

    /** @var array<string,array{interval:int,script:string}> */
    private array $timers = [];

    /** @var array<string,mixed> */
    private array $currentValues = [];

    /** @var array<int,list<int>> */
    private array $messages = [];

    /** @var array<string,mixed> */
    private array $writtenValues = [];

    /** @var array<string,array{Name:string,Type:string,Position:int}> */
    private array $registeredVariables = [];

    /** @var array<string,int> */
    private array $variableIDs = [];

    /** @var list<string> */
    private array $unregisteredVariables = [];

    private mixed $visualizationValue = null;

    private int $status = 102;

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

    public function TestSetAttributeString(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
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

    public function TestStatus(): int
    {
        return $this->status;
    }

    /** @return array<string,int> */
    public function TestTimers(): array
    {
        return array_map(static fn (array $timer): int => $timer['interval'], $this->timers);
    }

    /** @return array<int,list<int>> */
    public function TestMessages(): array
    {
        return $this->messages;
    }

    public function TestVisualizationValue(): mixed
    {
        return $this->visualizationValue;
    }

    /** @return array<string,array{Name:string,Type:string,Position:int}> */
    public function TestRegisteredVariables(): array
    {
        return $this->registeredVariables;
    }

    /** @return list<string> */
    public function TestUnregisteredVariables(): array
    {
        return $this->unregisteredVariables;
    }

    public function GetIDForIdent(string $ident): int|false
    {
        global $testObjectNames;

        if (!isset($this->registeredVariables[$ident])) {
            return false;
        }
        if (!isset($this->variableIDs[$ident])) {
            $id = 10000 + count($testObjectNames);
            $this->variableIDs[$ident] = $id;
            $testObjectNames[$id] = &$this->registeredVariables[$ident]['Name'];
        }

        return $this->variableIDs[$ident];
    }

    protected function GetBuffer(string $name): string
    {
        return $this->buffers[$name] ?? '';
    }

    protected function SetBuffer(string $name, string $data): bool
    {
        $this->buffers[$name] = $data;

        return true;
    }

    protected function SetStatus(int $status): bool
    {
        $this->status = $status;

        return true;
    }

    protected function SetVisualizationType(int $type): bool
    {
        return true;
    }

    protected function UpdateVisualizationValue(mixed $data): bool
    {
        $this->visualizationValue = $data;

        return true;
    }

    protected function SendDebug(string $message, string $data, int $format): bool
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

    protected function ReadPropertyString(string $name): string
    {
        return $this->properties[$name] ?? '';
    }

    protected function RegisterVariableInteger(string $ident, string $name, array $presentation, int $position): bool
    {
        $created = !isset($this->registeredVariables[$ident]);
        $this->registeredVariables[$ident] ??= ['Name' => $name, 'Type' => 'integer', 'Position' => $position];

        return $created;
    }

    protected function RegisterVariableBoolean(string $ident, string $name, array $presentation, int $position): bool
    {
        $created = !isset($this->registeredVariables[$ident]);
        $this->registeredVariables[$ident] = ['Name' => $name, 'Type' => 'boolean', 'Position' => $position];

        return $created;
    }

    protected function RegisterVariableString(string $ident, string $name, array $presentation, int $position): bool
    {
        $created = !isset($this->registeredVariables[$ident]);
        $this->registeredVariables[$ident] ??= ['Name' => $name, 'Type' => 'string', 'Position' => $position];

        return $created;
    }

    protected function UnregisterVariable(string $ident): bool
    {
        unset($this->registeredVariables[$ident], $this->currentValues[$ident], $this->variableIDs[$ident]);
        $this->unregisteredVariables[] = $ident;

        return true;
    }

    protected function ReloadForm(): void
    {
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
        $this->messages[$senderID] = array_values(array_diff($this->messages[$senderID] ?? [], [$messageID]));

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
}

function assertControlApi(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once dirname(__DIR__) . '/OpenHomeAlarm/module.php';

$invalidPartitionInstance = new OpenHomeAlarm();
$invalidPartitionInstance->Create();
$invalidPartitionInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":false,"ID":"main","Name":"Main area","Default":true},{"Enabled":true,"ID":"garage","Name":"Garage","Default":false}]'
);
$invalidPartitionInstance->ApplyChanges();
assertControlApi(
    $invalidPartitionInstance->TestStatus() === 201,
    'ApplyChanges must report a disabled main partition through a controlled instance status.'
);
$invalidPartitionForm = json_decode(
    $invalidPartitionInstance->GetConfigurationForm(),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    is_array($invalidPartitionForm),
    'An invalid partition configuration must keep the configuration form available for repair.'
);

$duplicatePartitionInstance = new OpenHomeAlarm();
$duplicatePartitionInstance->Create();
$duplicatePartitionInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"Ground floor"},{"Enabled":true,"ID":"area","Name":"Basement"},{"Enabled":true,"ID":"area","Name":"Upper floor"}]'
);
$duplicatePartitionInstance->ApplyChanges();
assertControlApi(
    $duplicatePartitionInstance->TestStatus() === 201,
    'ApplyChanges must reject duplicate partition IDs through the partition status.'
);
$duplicatePartitionForm = json_decode(
    $duplicatePartitionInstance->GetConfigurationForm(),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$duplicatePartitionStatus = array_values(array_filter(
    $duplicatePartitionForm['status'] ?? [],
    static fn (mixed $status): bool => is_array($status) && ($status['code'] ?? null) === 201
));
assertControlApi(
    count($duplicatePartitionStatus) === 1
        && str_contains($duplicatePartitionStatus[0]['caption'] ?? '', '"area"')
        && str_contains($duplicatePartitionStatus[0]['caption'] ?? '', 'already exists')
        && str_contains($duplicatePartitionStatus[0]['caption'] ?? '', 'unique ID'),
    'Status 201 must name the duplicate partition ID and tell the user how to correct it: '
        . json_encode($duplicatePartitionStatus, JSON_UNESCAPED_SLASHES)
);
$partitionList = null;
$pendingElements = $duplicatePartitionForm['elements'] ?? [];
while ($pendingElements !== []) {
    $element = array_shift($pendingElements);
    if (!is_array($element)) {
        continue;
    }
    if (($element['name'] ?? null) === 'Partitions') {
        $partitionList = $element;
        break;
    }
    foreach ($element['items'] ?? [] as $item) {
        $pendingElements[] = $item;
    }
}
assertControlApi(
    is_array($partitionList) && is_string($partitionList['form'] ?? null),
    'The partition list must generate a row-specific validation form.'
);
$Partitions = ['ID' => ''];
$newPartitionForm = eval($partitionList['form']);
$newPartitionIDField = array_values(array_filter(
    $newPartitionForm,
    static fn (mixed $field): bool => is_array($field) && ($field['name'] ?? null) === 'ID'
))[0] ?? null;
assertControlApi(
    is_array($newPartitionIDField)
        && preg_match('/' . $newPartitionIDField['validate'] . '/', 'area') === 0
        && preg_match('/' . $newPartitionIDField['validate'] . '/', 'garage') === 1,
    'Adding a partition must reject an already configured ID before the row can be confirmed.'
);
$Partitions = ['ID' => 'main'];
$existingPartitionForm = eval($partitionList['form']);
$existingPartitionIDField = array_values(array_filter(
    $existingPartitionForm,
    static fn (mixed $field): bool => is_array($field) && ($field['name'] ?? null) === 'ID'
))[0] ?? null;
assertControlApi(
    is_array($existingPartitionIDField)
        && preg_match('/' . $existingPartitionIDField['validate'] . '/', 'main') === 1,
    'Editing a uniquely configured partition must continue to allow its own ID.'
);

$missingMainPartitionInstance = new OpenHomeAlarm();
$missingMainPartitionInstance->Create();
$missingMainPartitionInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"house","Name":"House"}]'
);
$missingMainPartitionInstance->TestSetPropertyString(
    'Sensors',
    '[{"Enabled":true,"PartitionID":"house","VariableID":0,"SensorType":0}]'
);
$missingMainPartitionInstance->ApplyChanges();
assertControlApi(
    $missingMainPartitionInstance->TestStatus() === 201,
    'ApplyChanges must report a missing main partition through a controlled instance status.'
);
$missingMainForm = json_decode(
    $missingMainPartitionInstance->GetConfigurationForm(),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    is_array($missingMainForm),
    'A missing main partition must keep the configuration form available for repair.'
);
assertControlApi(
    is_array($missingMainPartitionInstance->GetSensorEditForm(['PartitionID' => 'house']))
        && is_array($missingMainPartitionInstance->GetFaultInputEditForm(['PartitionID' => 'house'])),
    'Sensor and fault editors must remain available while the main partition is repaired.'
);

$invalidAssignmentInstance = new OpenHomeAlarm();
$invalidAssignmentInstance->Create();
$invalidAssignmentInstance->TestSetPropertyString(
    'Sensors',
    '[{"Enabled":true,"PartitionID":"unknown","VariableID":0,"SensorType":0}]'
);
$invalidAssignmentInstance->ApplyChanges();
assertControlApi(
    $invalidAssignmentInstance->TestStatus() === 202,
    'ApplyChanges must report an unknown sensor partition through a controlled instance status.'
);
$invalidAssignmentInstance->TestSetPropertyString('Sensors', '[]');
$invalidAssignmentInstance->ApplyChanges();
assertControlApi(
    $invalidAssignmentInstance->TestStatus() === 102,
    'A corrected sensor partition assignment must restore the active instance status.'
);

$partitionStatusInstance = new OpenHomeAlarm();
$partitionStatusInstance->Create();
assertControlApi(
    ($partitionStatusInstance->TestRegisteredVariables()['Mode']['Name'] ?? null) === 'Main system – Mode'
        && ($partitionStatusInstance->TestRegisteredVariables()['State']['Name'] ?? null) === 'Main system – State'
        && ($partitionStatusInstance->TestRegisteredVariables()['DelayRemaining']['Name'] ?? null) === 'Main system – Delay remaining'
        && ($partitionStatusInstance->TestRegisteredVariables()['DelaySource']['Name'] ?? null) === 'Main system – Delay source',
    'The legacy global variables must explicitly identify the complete alarm system.'
);
$partitionStatusInstance->TestSetPropertyInteger('ExitDelaySeconds', 30);
$partitionStatusInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"Garage","Default":false}]'
);
$partitionStatusInstance->ApplyChanges();
$garagePrefix = 'Partition_' . bin2hex('garage') . '_';
$registeredPartitionVariables = $partitionStatusInstance->TestRegisteredVariables();
assertControlApi(
    ($registeredPartitionVariables[$garagePrefix . 'Mode']['Name'] ?? null) === 'Garage – Mode'
        && ($registeredPartitionVariables[$garagePrefix . 'State']['Name'] ?? null) === 'Garage – State'
        && ($registeredPartitionVariables[$garagePrefix . 'DelayRemaining']['Name'] ?? null) === 'Garage – Delay remaining'
        && ($registeredPartitionVariables[$garagePrefix . 'DelaySource']['Name'] ?? null) === 'Garage – Delay source',
    'Every configured non-main area must receive one flat, collision-free status-variable set.'
);
assertControlApi(
    $partitionStatusInstance->ArmPartition('garage', 'away', 30),
    'The partition status-variable test must start a delayed arming.'
);
$partitionStatusValues = $partitionStatusInstance->TestWrittenValues();
assertControlApi(
    ($partitionStatusValues[$garagePrefix . 'Mode'] ?? null) === 2
        && ($partitionStatusValues[$garagePrefix . 'State'] ?? null) === 1
        && ($partitionStatusValues[$garagePrefix . 'DelayRemaining'] ?? 0) > 0,
    'A non-main area must publish mode, state and the running countdown through its own variables.'
);
assertControlApi(
    $partitionStatusInstance->DisarmPartition('garage'),
    'The partition status-variable test must disarm the area before changing its configuration.'
);
$customNames = [];
foreach (['Mode', 'State', 'DelayRemaining', 'DelaySource', $garagePrefix . 'State', $garagePrefix . 'DelaySource'] as $ident) {
    $id = $partitionStatusInstance->GetIDForIdent($ident);
    $customNames[$ident] = $id;
    IPS_SetName($id, 'Custom ' . $ident);
}
$partitionStatusInstance->ApplyChanges();
foreach ($customNames as $ident => $id) {
    assertControlApi(IPS_GetName($id) === 'Custom ' . $ident, 'Applying unchanged settings must preserve custom status names.');
}
$partitionStatusInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"Workshop","Default":false}]'
);
$partitionStatusInstance->ApplyChanges();
assertControlApi(
    ($partitionStatusInstance->TestRegisteredVariables()[$garagePrefix . 'Mode']['Name'] ?? null) === 'Workshop – Mode',
    'Renaming an area must update the visible variable names while retaining the technical idents.'
);
$partitionStatusInstance->ApplyChanges();
foreach ($customNames as $ident => $id) {
    assertControlApi(
        $partitionStatusInstance->GetIDForIdent($ident) === $id && IPS_GetName($id) === 'Custom ' . $ident,
        'An area rename must preserve the identity and name of each manually renamed variable.'
    );
}
$partitionStatusInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true}]'
);
$partitionStatusInstance->ApplyChanges();
$partitionStatusValues = $partitionStatusInstance->TestWrittenValues();
assertControlApi(
    ($partitionStatusValues[$garagePrefix . 'Mode'] ?? null) === 0
        && ($partitionStatusValues[$garagePrefix . 'State'] ?? null) === 0
        && ($partitionStatusValues[$garagePrefix . 'DelayRemaining'] ?? null) === 0
        && ($partitionStatusValues[$garagePrefix . 'DelaySource'] ?? null) === '',
    'Removing an area must retain its variables and reset them to neutral values.'
);
$partitionStatusForm = json_decode(
    $partitionStatusInstance->GetConfigurationForm(),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    str_contains(json_encode($partitionStatusForm['actions'] ?? [], JSON_THROW_ON_ERROR), 'Workshop'),
    'The instance form must offer an explicit cleanup action for retained variables of a removed area.'
);
$partitionStatusInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"New garage","Default":false}]'
);
$partitionStatusInstance->ApplyChanges();
assertControlApi(
    ($partitionStatusInstance->TestRegisteredVariables()[$garagePrefix . 'Mode']['Name'] ?? null) === 'New garage – Mode',
    'Recreating the same technical area ID before cleanup must reuse and rename the retained variables.'
);
assertControlApi(
    IPS_GetName($customNames[$garagePrefix . 'State']) === 'Custom ' . $garagePrefix . 'State',
    'Reactivating an area must preserve its custom status names.'
);
$configuredCleanupRejected = false;
try {
    $partitionStatusInstance->DeleteRetainedPartitionStatusVariables('garage');
} catch (RuntimeException) {
    $configuredCleanupRejected = true;
}
assertControlApi(
    $configuredCleanupRejected,
    'Cleanup must refuse to delete variables while their alarm area is configured again.'
);
$partitionStatusInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true}]'
);
$partitionStatusInstance->ApplyChanges();
assertControlApi(
    $partitionStatusInstance->DeleteRetainedPartitionStatusVariables('garage'),
    'Confirmed cleanup must delete the retained variable set.'
);
assertControlApi(
    count(array_intersect(
        $partitionStatusInstance->TestUnregisteredVariables(),
        [$garagePrefix . 'Mode', $garagePrefix . 'State', $garagePrefix . 'DelayRemaining', $garagePrefix . 'DelaySource']
    )) === 4,
    'Confirmed cleanup must unregister all four retained partition variables.'
);

/** @return array<string,mixed> */
function controlSensor(
    int $variableID,
    string $triggerValue,
    bool $enabled = true,
    bool $armHome = false,
    bool $armAway = false,
    bool $armNight = false
): array {
    return [
        'Enabled'      => $enabled,
        'Name'         => 'Test ' . $variableID,
        'VariableID'   => $variableID,
        'SensorType'   => 0,
        'TriggerValue' => $triggerValue,
        'ArmHome'      => $armHome,
        'ArmAway'      => $armAway,
        'ArmNight'     => $armNight,
        'EntryDelay'   => false
    ];
}

$instance = new OpenHomeAlarm();
$instance->Create();
$instance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$instance->TestSetPropertyInteger('EntryDelaySeconds', 0);

$sensors = [
    [
        'Enabled'      => true,
        'Name'         => 'Front door',
        'VariableID'   => 2001,
        'SensorType'   => 0,
        'TriggerValue' => 'true',
        'ArmHome'      => true,
        'ArmAway'      => false,
        'ArmNight'     => false,
        'AlwaysActive' => false,
        'ExitDelay'    => false,
        'EntryDelay'   => true
    ],
    [
        'Enabled'      => true,
        'Name'         => 'Hall motion',
        'VariableID'   => 2002,
        'SensorType'   => 1,
        'TriggerValue' => 'true',
        'ArmHome'      => false,
        'ArmAway'      => true,
        'ArmNight'     => false,
        'AlwaysActive' => false,
        'ExitDelay'    => false,
        'EntryDelay'   => false
    ]
];
$instance->TestSetPropertyString('Sensors', json_encode($sensors, JSON_THROW_ON_ERROR));

global $testValues;
$testValues[2001] = true;
$testValues[2002] = false;

$state = json_decode($instance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(($state['ApiVersion'] ?? null) === 3, 'The passage-aware control API must expose schema version 3.');
assertControlApi(
    ($state['Passage'] ?? null) === ['Active' => false, 'Phase' => '', 'Sensor' => '', 'RemainingSeconds' => 0],
    'The control API must expose an inactive passage state without internal variable IDs.'
);
assertControlApi(($state['DefaultPartition'] ?? null) === 'main', 'The control API must identify the default partition.');
assertControlApi(
    ($state['Partitions']['main']['ID'] ?? null) === 'main'
    && ($state['Partitions']['main']['Name'] ?? null) === 'Main area'
    && ($state['Partitions']['main']['Default'] ?? null) === true,
    'The default partition must expose its stable identity in the control state.'
);
assertControlApi(
    ($state['Partitions']['main']['State']['Name'] ?? null) === 'disarmed',
    'Slice 1 must publish the existing runtime as the default partition state.'
);
assertControlApi(
    ($state['Partitions']['main']['Delay']['Deadline'] ?? null) === 0,
    'A disarmed partition must expose an inactive countdown deadline.'
);
$partitionMetadata = json_decode($instance->GetPartitions(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionMetadata[0]['ID'] ?? null) === 'main'
    && ($partitionMetadata[0]['Default'] ?? null) === true,
    'The public partition metadata API must expose the configured default partition.'
);
assertControlApi(
    ($state['Mode']['Name'] ?? null) === 'none' && ($state['State']['Name'] ?? null) === 'disarmed',
    'The initial control state must expose stable machine-readable mode and state names.'
);
assertControlApi(($state['Capabilities']['CodeRequired'] ?? null) === false, 'An empty code must not require a codepad.');
assertControlApi(
    ($state['CodeProtection']['Locked'] ?? null) === false
        && ($state['CodeProtection']['RemainingAttempts'] ?? null) === 5,
    'Disabled code protection must expose a safe, unlocked default state.'
);
assertControlApi(($state['Capabilities']['CanManageBypasses'] ?? null) === true, 'Bypasses must be manageable while disarmed.');
assertControlApi(($state['Modes']['home']['Ready'] ?? null) === false, 'The triggered Home sensor must block Home.');
assertControlApi(($state['Modes']['home']['CanArm'] ?? null) === false, 'A blocked Home mode must not be armable.');
assertControlApi(($state['Modes']['away']['Ready'] ?? null) === true, 'The inactive Away sensor must leave Away ready.');
assertControlApi(($state['Modes']['away']['CanArm'] ?? null) === true, 'A ready mode must be armable while disarmed.');
assertControlApi(
    ($state['Modes']['home']['Blockers'][0] ?? null) === [
        'Kind'       => 'sensor',
        'VariableID' => 2001,
        'Name'       => 'Front door',
        'Reason'     => 'triggered',
        'Bypassable' => true
    ],
    'The control API must expose structured sensor blockers including the variable ID required for bypass controls.'
);

assertControlApi($instance->BypassSensor(2001) === true, 'A user-facing blocker must be bypassable through the existing API.');
$state = json_decode($instance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(($state['Modes']['home']['Ready'] ?? null) === true, 'Bypassing the Home blocker must make Home ready.');
assertControlApi(
    ($state['BypassedSensors'][0] ?? null) === ['VariableID' => 2001, 'Name' => 'Front door'],
    'The control API must expose bypassed sensors as structured data.'
);

assertControlApi($instance->Arm('unsupported') === false, 'Unknown control API mode names must be rejected safely.');
assertControlApi($instance->Arm('away') === true, 'The generic control API must arm a ready Away mode.');
$state = json_decode($instance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($state['Mode']['Name'] ?? null) === 'away' && ($state['State']['Name'] ?? null) === 'armed',
    'Generic Away arming must be reflected by the control state.'
);
assertControlApi(($state['Modes']['home']['CanArm'] ?? null) === false, 'No arming command may be offered while the system is already active.');
assertControlApi(($state['Capabilities']['CanDisarm'] ?? null) === true, 'An armed system must always expose disarming as available.');
assertControlApi($instance->Arm('home') === false, 'The control API must reject re-arming while the system is not disarmed.');
assertControlApi($instance->DisarmWithCode('') === true, 'An empty configured code must allow user-facing disarming without a codepad.');

$instance->TestSetPropertyString('DisarmCode', '2468');
$state = json_decode($instance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(($state['Capabilities']['CodeRequired'] ?? null) === true, 'A configured disarm code must be announced to the visualization.');
assertControlApi(
    ($state['CodeProtection']['Locked'] ?? null) === false
        && ($state['CodeProtection']['MaxAttempts'] ?? null) === 5,
    'Configured code protection must expose its lockout capability.'
);
assertControlApi(!str_contains($instance->GetControlState(), '2468'), 'The configured disarm code must never be exposed by the control API.');

$faults = [
    [
        'Enabled'      => true,
        'Name'         => 'Control cabinet tamper',
        'VariableID'   => 2004,
        'FaultType'    => 0,
        'TriggerValue' => '1',
        'BlockArming'  => true,
        'TriggerAlarm' => false
    ]
];
$testValues[2004] = 1;
$instance->TestSetPropertyString('FaultInputs', json_encode($faults, JSON_THROW_ON_ERROR));
$state = json_decode($instance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(($state['Modes']['away']['Ready'] ?? null) === false, 'A blocking fault must block every arming mode in the control state.');
$awayBlockers = $state['Modes']['away']['Blockers'] ?? [];
assertControlApi(count($awayBlockers) === 1, 'The Away mode must expose the blocking fault exactly once.');
assertControlApi(
    $awayBlockers[0] === [
        'Kind'         => 'fault',
        'VariableID'   => 2004,
        'Name'         => 'Control cabinet tamper',
        'FaultType'    => 0,
        'Reason'       => 'active',
        'BlockArming'  => true,
        'TriggerAlarm' => false,
        'Bypassable'   => false
    ],
    'Fault blockers must be structured and explicitly non-bypassable.'
);
assertControlApi(
    ($state['Faults']['Blocking'][0]['Name'] ?? null) === 'Control cabinet tamper',
    'The control state must expose active blocking faults separately for status views.'
);
$diagnostics = json_decode($instance->GetDiagnostics(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($state['Diagnostics']['ApiVersion'] ?? null) === 1
        && ($state['Diagnostics']['Items'][0]['Name'] ?? null) === 'Front door',
    'The shared control state must carry the same diagnostics contract for native and IPSView rendering.'
);
assertControlApi(
    ($diagnostics['ApiVersion'] ?? null) === 1
        && ($diagnostics['GeneratedAt'] ?? 0) > 0,
    'The public diagnostics API must expose a versioned and timestamped snapshot.'
);
assertControlApi(
    ($diagnostics['Summary']['Total'] ?? null) === 3
        && ($diagnostics['Summary']['Ready'] ?? null) === 1
        && ($diagnostics['Summary']['Triggered'] ?? null) === 2
        && ($diagnostics['Summary']['Problems'] ?? null) === 1
        && ($diagnostics['Summary']['Healthy'] ?? null) === false,
    'The diagnostics API must summarize configured sensors and fault inputs.'
);
assertControlApi(
    ($diagnostics['Items'][0] ?? null) === [
        'Kind'         => 'sensor',
        'Name'         => 'Front door',
        'VariableID'   => 2001,
        'PartitionID'  => 'main',
        'Enabled'      => true,
        'Monitored'    => true,
        'Status'       => 'triggered',
        'Active'       => true,
        'LastChanged'  => 100,
        'LastUpdated'  => 110
    ],
    'Diagnostics must expose stable sensor identity, state and Symcon timestamps without raw values.'
);

$partitionInstance = new OpenHomeAlarm();
$partitionInstance->Create();
$partitionInstance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$partitionInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"Garage","Default":false}]'
);
$partitionSensors = [
    array_merge(controlSensor(2001, 'true', true, true), ['PartitionID' => 'main']),
    array_merge(controlSensor(2002, 'true', true, true, true), ['PartitionID' => 'garage'])
];
$testValues[2001] = false;
$testValues[2002] = false;
$partitionInstance->TestSetPropertyString('Sensors', json_encode($partitionSensors, JSON_THROW_ON_ERROR));
$partitionInstance->ApplyChanges();
assertControlApi(!$partitionInstance->ArmPartition('unknown', 'away'), 'Unknown partitions must be rejected safely.');
assertControlApi($partitionInstance->ArmPartition('garage', 'away'), 'A non-default partition must still arm independently.');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed',
    'Arming a non-default partition must leave the main/default partition unchanged.'
);
$partitionEvents = json_decode($partitionInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionEvents[0]['Event'] ?? null) === 'armed'
        && ($partitionEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionEvents[0]['Mode'] ?? null) === 2
        && ($partitionEvents[0]['State'] ?? null) === 2,
    'A direct non-default partition arming must create a complete armed event.'
);
assertControlApi($partitionInstance->DisarmPartition('garage'), 'A non-default partition must disarm independently.');
assertControlApi($partitionInstance->ArmPartition('main', 'home'), 'The main/default partition must arm every enabled area.');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'armed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed',
    'Arming the main/default partition must arm all enabled areas.'
);
$partitionEvents = json_decode($partitionInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionEvents[0]['Event'] ?? null) === 'armed'
        && ($partitionEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionEvents[0]['Mode'] ?? null) === 1
        && ($partitionEvents[0]['State'] ?? null) === 2,
    'Arming the complete system must also record each non-default partition.'
);
assertControlApi($partitionInstance->DisarmPartition('main'), 'The main/default partition must disarm through the partition API.');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'disarmed',
    'Disarming the main/default partition must disarm all enabled areas.'
);
$testValues[2002] = true;
$testValues[2001] = false;
assertControlApi(
    !$partitionInstance->ArmPartition('main', 'home'),
    'A blocker in one enabled area must prevent the main/default partition from arming any area.'
);
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'disarmed',
    'A blocked main/default arming attempt must leave every area unchanged.'
);
assertControlApi(
    !$partitionInstance->ArmPartition('garage', 'away'),
    'A blocked non-default partition must reject arming independently.'
);
$partitionEvents = json_decode($partitionInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionEvents[0]['Event'] ?? null) === 'arm_rejected'
        && ($partitionEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionEvents[0]['Mode'] ?? null) === 2
        && ($partitionEvents[0]['State'] ?? null) === 0,
    'A rejected non-default partition arming must be retained in its event history.'
);
$partitionInstance->RequestAction('ArmPartition', '{"PartitionID":"garage","Value":"away"}');
$publishedPartitionState = json_decode(
    (string) $partitionInstance->TestVisualizationValue(),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($publishedPartitionState['Partitions']['garage']['RecentEvents'][0]['Event'] ?? null) === 'arm_rejected',
    'A rejected visualization action must immediately publish its newly appended history entry.'
);
$testValues[2002] = false;
assertControlApi($partitionInstance->ArmPartition('main', 'home'), 'The main/default partition must arm all ready areas.');
$testValues[2002] = true;
$partitionInstance->MessageSink(2, 2002, VM_UPDATE, [true, true, false]);
$testValues[2001] = true;
$partitionInstance->MessageSink(3, 2001, VM_UPDATE, [true, true, false]);
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['Alarm']['OutputActive'] ?? null) === true
        && ($partitionState['Partitions']['garage']['Alarm']['OutputActive'] ?? null) === true
        && ($partitionState['Alarm']['OutputActive'] ?? null) === true,
    'Two partition alarms must contribute to the aggregated alarm output.'
);
$partitionEvents = json_decode($partitionInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionEvents[0]['Event'] ?? null) === 'alarm'
        && ($partitionEvents[0]['PartitionID'] ?? null) === 'main'
        && ($partitionEvents[0]['Mode'] ?? null) === 1
        && ($partitionEvents[0]['State'] ?? null) === 4,
    'Partition alarm events must retain their partition, mode and alarm state.'
);
assertControlApi(
    $partitionInstance->ResetAlarmOutputPartition('main'),
    'One partition alarm output must be resettable independently.'
);
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['Alarm']['OutputActive'] ?? null) === false
        && ($partitionState['Partitions']['garage']['Alarm']['OutputActive'] ?? null) === true
        && ($partitionState['Alarm']['OutputActive'] ?? null) === true,
    'Resetting one partition must retain another partition and the aggregated output.'
);
assertControlApi($partitionInstance->DisarmPartition('main'), 'The main/default partition must disarm every alarm partition.');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Alarm']['OutputActive'] ?? null) === false,
    'Disarming the main/default partition must reset all active areas and their outputs.'
);
assertControlApi($partitionInstance->ClearAlarmMemoryPartition('garage'), 'One additional partition memory must remain independently acknowledgeable.');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['Alarm']['MemoryActive'] ?? null) === true
        && ($partitionState['Partitions']['garage']['Alarm']['MemoryActive'] ?? null) === false
        && ($partitionState['Alarm']['MemoryActive'] ?? null) === true,
    'Acknowledging one additional partition must preserve every other area memory and the aggregate summary.'
);
assertControlApi($partitionInstance->ClearAlarmMemoryPartition('main'), 'The complete-system memory must be acknowledgeable through main.');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Alarm']['OutputActive'] ?? null) === false
        && ($partitionState['Alarm']['MemoryActive'] ?? null) === false
        && ($partitionState['Partitions']['main']['Alarm']['MemoryActive'] ?? null) === false
        && ($partitionState['Partitions']['garage']['Alarm']['MemoryActive'] ?? null) === false,
    'Acknowledging main must clear the aggregate and every partition-local alarm memory.'
);
$partitionInstance->RequestAction('ArmPartition', '{"PartitionID":"garage","Value":"night"}');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed',
    'The visualization action bridge must arm only its explicitly selected partition.'
);
$partitionEvents = json_decode($partitionInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionEvents[0]['Event'] ?? null) === 'armed'
        && ($partitionEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionEvents[0]['Mode'] ?? null) === 3
        && ($partitionEvents[0]['State'] ?? null) === 2,
    'Visualization-triggered partition arming must create the same armed event as the script API.'
);
$partitionInstance->RequestAction('DisarmPartition', '{"PartitionID":"garage","Value":null}');
$partitionState = json_decode($partitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionState['Partitions']['garage']['State']['Name'] ?? null) === 'disarmed',
    'The visualization action bridge must disarm its explicitly selected partition.'
);
assertControlApi(
    array_reduce(
        $partitionState['Partitions']['garage']['RecentEvents'] ?? [],
        static fn (bool $valid, array $event): bool => $valid && $event['PartitionID'] === 'garage',
        true
    ),
    'Each visualization partition must expose only its own recent events.'
);

$multiPartitionInstance = new OpenHomeAlarm();
$multiPartitionInstance->Create();
$multiPartitionInstance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$multiPartitionInstance->TestSetPropertyString('DisarmCode', '2468');
$multiPartitionInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"Garage","Default":false},{"Enabled":true,"ID":"shed","Name":"Shed","Default":false}]'
);
$multiPartitionInstance->TestSetPropertyString('Sensors', json_encode([
    array_merge(controlSensor(2001, 'true', true, false, true), ['PartitionID' => 'garage']),
    array_merge(controlSensor(2002, 'true', true, false, true), ['PartitionID' => 'shed'])
], JSON_THROW_ON_ERROR));
$testValues[2001] = false;
$testValues[2002] = true;
$multiPartitionInstance->ApplyChanges();
assertControlApi(
    !$multiPartitionInstance->ArmPartitions(['garage', 'shed'], 'away', 0),
    'A blocker in one selected area must reject the complete multi-area arming request.'
);
$multiPartitionState = json_decode($multiPartitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($multiPartitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($multiPartitionState['Partitions']['garage']['State']['Name'] ?? null) === 'disarmed'
        && ($multiPartitionState['Partitions']['shed']['State']['Name'] ?? null) === 'disarmed',
    'Rejected multi-area arming must not leave a partially armed selection.'
);
$testValues[2002] = false;
assertControlApi(
    $multiPartitionInstance->ArmPartitions(['garage', 'shed', 'garage'], 'away', 0),
    'Two ready areas must arm together while duplicate IDs remain harmless.'
);
$multiPartitionState = json_decode($multiPartitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($multiPartitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($multiPartitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed'
        && ($multiPartitionState['Partitions']['shed']['State']['Name'] ?? null) === 'armed',
    'A multi-area subset must not alter the unselected main area.'
);
assertControlApi(
    $multiPartitionInstance->DisarmPartitions(['garage', 'shed']),
    'A selected multi-area subset must disarm together through the trusted automation API.'
);
assertControlApi(
    !$multiPartitionInstance->ArmPartitions(['garage', 'unknown'], 'away', 0),
    'An unknown member must reject a multi-area request before any area changes.'
);
$multiPartitionInstance->RequestAction(
    'ArmPartitions',
    '{"PartitionIDs":["garage","shed"],"Value":"night","BypassActiveSensors":false}'
);
$multiPartitionState = json_decode($multiPartitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($multiPartitionState['Partitions']['garage']['Mode']['Name'] ?? null) === 'night'
        && ($multiPartitionState['Partitions']['shed']['Mode']['Name'] ?? null) === 'night',
    'The shared visualization bridge must arm the selected subset through the same atomic API.'
);
$multiPartitionInstance->RequestAction(
    'DisarmPartitionWithCode',
    '{"PartitionID":"main","Value":"0000"}'
);
$multiPartitionState = json_decode($multiPartitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($multiPartitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($multiPartitionState['Partitions']['garage']['State']['Name'] ?? null) === 'armed'
        && ($multiPartitionState['Partitions']['shed']['State']['Name'] ?? null) === 'armed',
    'An invalid main-area code must not disarm any member of an armed subset.'
);
$multiPartitionInstance->RequestAction(
    'DisarmPartitionWithCode',
    '{"PartitionID":"main","Value":"2468"}'
);
$multiPartitionState = json_decode($multiPartitionInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($multiPartitionState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed'
        && ($multiPartitionState['Partitions']['garage']['State']['Name'] ?? null) === 'disarmed'
        && ($multiPartitionState['Partitions']['shed']['State']['Name'] ?? null) === 'disarmed',
    'One valid main-area code must disarm every member of an armed subset.'
);

$partitionDelayInstance = new OpenHomeAlarm();
$partitionDelayInstance->Create();
$partitionDelayInstance->TestSetPropertyInteger('ExitDelaySeconds', 60);
$partitionDelayInstance->TestSetPropertyInteger('EntryDelaySeconds', 15);
$partitionDelayInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"Garage","Default":false}]'
);
$testValues[2001] = false;
$testValues[2002] = false;
$partitionDelayInstance->TestSetPropertyString('Sensors', json_encode([
    array_merge(controlSensor(2001, 'true', true, false, true), ['PartitionID' => 'main']),
    array_merge(controlSensor(2002, 'true', true, false, true), ['PartitionID' => 'garage', 'EntryDelay' => true])
], JSON_THROW_ON_ERROR));
$partitionDelayInstance->ApplyChanges();
assertControlApi(
    $partitionDelayInstance->ArmPartition('garage', 'away', 0),
    'A partition API call must accept an explicit zero exit delay.'
);
$partitionDelayState = json_decode($partitionDelayInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayState['Partitions']['garage']['State']['Name'] ?? null) === 'armed',
    'A zero partition exit delay must arm the selected partition immediately.'
);
assertControlApi($partitionDelayInstance->DisarmPartition('garage'), 'The partition delay test must disarm the selected partition.');
assertControlApi(
    $partitionDelayInstance->ArmPartition('garage', 'away', 15),
    'A partition API call must accept a positive exit-delay override.'
);
$partitionDelayState = json_decode($partitionDelayInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayState['Partitions']['garage']['State']['Name'] ?? null) === 'exit_delay',
    'A positive partition exit-delay override must start the exit delay for the selected partition.'
);
assertControlApi(
    ($partitionDelayState['Partitions']['garage']['Delay']['Deadline'] ?? 0) > time(),
    'A running partition delay must expose its absolute deadline for smooth client-side rendering.'
);
$partitionDelayEvents = json_decode($partitionDelayInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayEvents[0]['Event'] ?? null) === 'exit_delay_started'
        && ($partitionDelayEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionDelayEvents[0]['Mode'] ?? null) === 2
        && ($partitionDelayEvents[0]['State'] ?? null) === 1,
    'A non-default partition exit delay must be recorded with its area and mode.'
);
assertControlApi($partitionDelayInstance->DisarmPartition('garage'), 'The overridden partition delay must be cancellable by disarming.');
assertControlApi(
    $partitionDelayInstance->ArmPartition('garage', 'away', null),
    'A partition API call must accept the configured exit delay through null.'
);
$partitionDelayState = json_decode($partitionDelayInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayState['Partitions']['garage']['State']['Name'] ?? null) === 'exit_delay',
    'A null partition exit delay must use the configured exit delay.'
);
assertControlApi($partitionDelayInstance->DisarmPartition('garage'), 'The configured partition delay must be cancellable by disarming.');
assertControlApi(
    !$partitionDelayInstance->ArmPartition('garage', 'away', -1),
    'Negative partition exit-delay values must be rejected.'
);
assertControlApi(
    $partitionDelayInstance->ArmPartition('main', 'away', 0),
    'The main partition must forward its exit-delay override to every enabled partition.'
);
$partitionDelayState = json_decode($partitionDelayInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayState['Partitions']['main']['State']['Name'] ?? null) === 'armed'
        && ($partitionDelayState['Partitions']['garage']['State']['Name'] ?? null) === 'armed',
    'A zero exit-delay override through main must arm every enabled partition immediately.'
);
$testValues[2002] = true;
$partitionDelayInstance->MessageSink(4, 2002, VM_UPDATE, [true, true, false]);
$partitionDelayEvents = json_decode($partitionDelayInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayEvents[0]['Event'] ?? null) === 'entry_delay_started'
        && ($partitionDelayEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionDelayEvents[0]['Mode'] ?? null) === 2
        && ($partitionDelayEvents[0]['State'] ?? null) === 3
        && ($partitionDelayEvents[0]['Source'] ?? null) === 'Test 2002',
    'An entry delay in a non-default partition must be retained in its event history.'
);
assertControlApi(
    $partitionDelayInstance->DisarmPartition('garage'),
    'The entry-delay partition must be disarmable before testing its completed exit delay.'
);
$testValues[2002] = false;
assertControlApi(
    $partitionDelayInstance->ArmPartition('garage', 'away', 15),
    'The partition runtime test must start a delayed arming.'
);
$partitionDelayInstance->TestSetAttributeString('PartitionRuntime', json_encode([
    'garage' => [
        'Mode'             => 2,
        'State'            => 1,
        'Deadline'         => time() - 1,
        'DelaySource'      => '',
        'PendingSourceID'  => 0
    ]
], JSON_THROW_ON_ERROR));
$partitionDelayInstance->UpdatePartitionRuntime();
$partitionDelayEvents = json_decode($partitionDelayInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayEvents[0]['Event'] ?? null) === 'armed'
        && ($partitionDelayEvents[0]['PartitionID'] ?? null) === 'garage'
        && ($partitionDelayEvents[0]['Mode'] ?? null) === 2
        && ($partitionDelayEvents[0]['State'] ?? null) === 2,
    'A completed non-default partition exit delay must be retained as an armed event.'
);
assertControlApi($partitionDelayInstance->DisarmPartition('garage'), 'The completed delayed partition must be disarmable.');
assertControlApi(
    $partitionDelayInstance->ArmPartition('garage', 'away', 15),
    'The partition runtime test must start a delayed arming before its final readiness check.'
);
$testValues[2002] = true;
$partitionDelayInstance->TestSetAttributeString('PartitionRuntime', json_encode([
    'garage' => [
        'Mode'             => 2,
        'State'            => 1,
        'Deadline'         => time() - 1,
        'DelaySource'      => '',
        'PendingSourceID'  => 0
    ]
], JSON_THROW_ON_ERROR));
$partitionDelayInstance->UpdatePartitionRuntime();
$partitionDelayEvents = json_decode($partitionDelayInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($partitionDelayEvents[0]['Event'] ?? null) === 'disarmed'
        && ($partitionDelayEvents[1]['Event'] ?? null) === 'arm_cancelled'
        && ($partitionDelayEvents[1]['PartitionID'] ?? null) === 'garage'
        && ($partitionDelayEvents[1]['Mode'] ?? null) === 2
        && ($partitionDelayEvents[1]['State'] ?? null) === 1,
    'A non-default partition that fails its final readiness check must retain cancellation and disarming events.'
);

$sharedSensorInstance = new OpenHomeAlarm();
$sharedSensorInstance->Create();
$sharedSensorInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House","Default":true},{"Enabled":true,"ID":"garage","Name":"Garage","Default":false}]'
);
$sharedSensor = array_merge(controlSensor(2001, 'true', true, false, true), [
    'Partition_main'   => true,
    'Partition_garage' => true
]);
$testValues[2001] = true;
$sharedSensorInstance->TestSetPropertyString('Sensors', json_encode([$sharedSensor], JSON_THROW_ON_ERROR));
$sharedSensorInstance->ApplyChanges();
$sharedState = json_decode($sharedSensorInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($sharedState['Partitions']['main']['Modes']['away']['Ready'] ?? null) === false
        && ($sharedState['Partitions']['garage']['Modes']['away']['Ready'] ?? null) === false,
    'One sensor assigned to multiple areas must independently block every assigned area.'
);
assertControlApi(
    $sharedSensorInstance->BypassSensorPartition('garage', 2001),
    'A shared sensor must be bypassable in one selected area.'
);
$sharedState = json_decode($sharedSensorInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($sharedState['Partitions']['main']['Modes']['away']['Ready'] ?? null) === false
        && ($sharedState['Partitions']['garage']['Modes']['away']['Ready'] ?? null) === true,
    'A per-area bypass must not bypass the same sensor in another assigned area.'
);
$sharedSensorInstance->RequestAction('BypassSensorPartition', '{"PartitionID":"main","Value":2001}');
$sharedState = json_decode($sharedSensorInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($sharedState['Partitions']['main']['Modes']['away']['Ready'] ?? null) === true,
    'The visualization action bridge must accept the complete partition bypass payload.'
);

/** @return array<string,mixed> */
function externalAlarmEvent(string $eventID, string $sourceID, ?int $occurredAt = null): array
{
    return [
        'ApiVersion' => 1,
        'EventID'    => $eventID,
        'SourceID'   => $sourceID,
        'EventType'  => 'alarm',
        'OccurredAt' => $occurredAt ?? time()
    ];
}

$externalEventInstance = new OpenHomeAlarm();
$externalEventInstance->Create();
$externalEventInstance->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"outside","Name":"Outside"}]'
);
$externalEventInstance->TestSetPropertyInteger('ExternalAlarmEventApiEnabled', 1);
$externalEventInstance->TestSetPropertyString('ExternalAlarmEventSources', json_encode([
    [
        'Enabled'     => true,
        'SourceID'    => 'frigate.front-door.person',
        'Name'        => 'Person at front door',
        'PartitionID' => 'outside',
        'ArmHome'     => false,
        'ArmAway'     => true,
        'ArmNight'    => true
    ]
], JSON_THROW_ON_ERROR));
$externalEventInstance->ApplyChanges();
$externalApi = json_decode($externalEventInstance->GetExternalAlarmEventApi(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($externalApi['ApiVersion'] ?? null) === 1
        && ($externalApi['Enabled'] ?? null) === true
        && ($externalApi['Sources'][0]['SourceID'] ?? null) === 'frigate.front-door.person'
        && !isset($externalApi['Token']),
    'External event discovery must expose its independent API version and approved sources without the token.'
);
$externalForm = json_decode($externalEventInstance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$findExternalFormElement = static function (array $elements, string $name) use (&$findExternalFormElement): ?array
{
    foreach ($elements as $element) {
        if (!is_array($element)) {
            continue;
        }
        if (($element['name'] ?? null) === $name) {
            return $element;
        }
        if (isset($element['items']) && is_array($element['items'])) {
            $found = $findExternalFormElement($element['items'], $name);
            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
};
$externalSourceList = $findExternalFormElement($externalForm['elements'] ?? [], 'ExternalAlarmEventSources');
$externalHookField = $findExternalFormElement($externalForm['actions'] ?? [], 'ExternalAlarmEventHook');
$externalTokenField = $findExternalFormElement($externalForm['actions'] ?? [], 'ExternalAlarmEventToken');
assertControlApi(
    is_array($externalSourceList)
        && (($externalSourceList['form'][3]['options'][1]['value'] ?? null) === 'outside')
        && ($externalHookField['value'] ?? null) === '/hook/openhomealarm-events/0/v1/events'
        && preg_match('/^[a-f0-9]{64}$/', (string) ($externalTokenField['value'] ?? '')) === 1,
    'The instance form must provide area choices plus its concrete versioned hook and confidential token.'
);
$rotatedExternalToken = $externalEventInstance->RotateExternalAlarmEventToken();
assertControlApi(
    preg_match('/^[a-f0-9]{64}$/', $rotatedExternalToken) === 1,
    'An explicit token rotation must create a cryptographically sized access token.'
);
assertControlApi(
    $externalEventInstance->ArmPartition('outside', 'away', 0),
    'The external event acceptance test must arm its target area.'
);
try {
    $externalEventInstance->RotateExternalAlarmEventToken();
    throw new RuntimeException('Token rotation while an alarm area is active must be rejected.');
} catch (RuntimeException $exception) {
    assertControlApi(
        str_contains($exception->getMessage(), 'only be changed while all alarm partitions are disarmed'),
        'Token rotation while armed needs an actionable rejection reason.'
    );
}
$acceptedEventJSON = json_encode(
    externalAlarmEvent('frigate-accepted-1', 'frigate.front-door.person'),
    JSON_THROW_ON_ERROR
);
$acceptedResult = json_decode(
    $externalEventInstance->TriggerExternalAlarmEvent($acceptedEventJSON),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($acceptedResult['Status'] ?? null) === 'accepted'
        && ($acceptedResult['PartitionID'] ?? null) === 'outside'
        && ($acceptedResult['State'] ?? null) === 'alarm',
    'A fresh event from an approved source must trigger its armed target area immediately.'
);
$externalState = json_decode($externalEventInstance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($externalState['Partitions']['outside']['State']['Name'] ?? null) === 'alarm'
        && ($externalState['Partitions']['main']['State']['Name'] ?? null) === 'disarmed',
    'An external event must alarm only its configured area.'
);
$externalHistory = json_decode($externalEventInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR);
assertControlApi(
    ($externalHistory[0]['Event'] ?? null) === 'alarm'
        && ($externalHistory[0]['PartitionID'] ?? null) === 'outside'
        && ($externalHistory[0]['Source'] ?? null) === 'External alarm: Person at front door',
    'Accepted external events must retain their configured source and area in the event history.'
);
$duplicateResult = json_decode(
    $externalEventInstance->TriggerExternalAlarmEvent($acceptedEventJSON),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($duplicateResult['Status'] ?? null) === 'duplicate'
        && count(json_decode($externalEventInstance->GetEventHistory(), true, 512, JSON_THROW_ON_ERROR)) === count($externalHistory),
    'A retried EventID must not retrigger alarm actions or add another event-history entry.'
);
$alreadyAlarmResult = json_decode(
    $externalEventInstance->TriggerExternalAlarmEvent(json_encode(
        externalAlarmEvent('frigate-already-alarm-1', 'frigate.front-door.person'),
        JSON_THROW_ON_ERROR
    )),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($alreadyAlarmResult['Status'] ?? null) === 'already_in_alarm',
    'A new external event must not retrigger an area which is already in alarm.'
);

$ignoredExternalEvent = new OpenHomeAlarm();
$ignoredExternalEvent->Create();
$ignoredExternalEvent->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"outside","Name":"Outside"}]'
);
$ignoredExternalEvent->TestSetPropertyInteger('ExternalAlarmEventApiEnabled', 1);
$ignoredExternalEvent->TestSetPropertyString('ExternalAlarmEventSources', json_encode([
    [
        'Enabled'     => true,
        'SourceID'    => 'blueiris.driveway.person',
        'Name'        => 'Driveway person',
        'PartitionID' => 'outside',
        'ArmHome'     => false,
        'ArmAway'     => true,
        'ArmNight'    => false
    ]
], JSON_THROW_ON_ERROR));
$ignoredExternalEvent->ApplyChanges();
$disarmedEventJSON = json_encode(
    externalAlarmEvent('blueiris-consumed-disarmed-1', 'blueiris.driveway.person'),
    JSON_THROW_ON_ERROR
);
$disarmedResult = json_decode(
    $ignoredExternalEvent->TriggerExternalAlarmEvent($disarmedEventJSON),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($disarmedResult['Status'] ?? null) === 'partition_not_armed',
    'An external event must not arm or alarm a disarmed area.'
);
assertControlApi($ignoredExternalEvent->ArmPartition('outside', 'away', 0), 'The ignored-event test must arm afterwards.');
$consumedResult = json_decode(
    $ignoredExternalEvent->TriggerExternalAlarmEvent($disarmedEventJSON),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($consumedResult['Status'] ?? null) === 'duplicate'
        && (json_decode($ignoredExternalEvent->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['outside']['State']['Name'] ?? null) === 'armed',
    'An event consumed while disarmed must never trigger later after the area becomes armed.'
);
assertControlApi($ignoredExternalEvent->DisarmPartition('outside'), 'The mode restriction test must reset its area.');
assertControlApi($ignoredExternalEvent->ArmPartition('outside', 'home', 0), 'The mode restriction test must arm Home.');
$modeDeniedResult = json_decode(
    $ignoredExternalEvent->TriggerExternalAlarmEvent(json_encode(
        externalAlarmEvent('blueiris-home-denied-1', 'blueiris.driveway.person'),
        JSON_THROW_ON_ERROR
    )),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($modeDeniedResult['Status'] ?? null) === 'mode_not_allowed'
        && (json_decode($ignoredExternalEvent->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['outside']['State']['Name'] ?? null) === 'armed',
    'An external source must not alarm an arming mode which was not approved for it.'
);
try {
    $ignoredExternalEvent->TriggerExternalAlarmEvent(json_encode(
        externalAlarmEvent('unknown-source-1', 'unknown.camera'),
        JSON_THROW_ON_ERROR
    ));
    throw new RuntimeException('An unknown external source must be rejected.');
} catch (UnexpectedValueException $exception) {
    assertControlApi(
        str_contains($exception->getMessage(), 'is not configured'),
        'Unknown external sources need an actionable rejection reason.'
    );
}

$disabledExternalEvent = new OpenHomeAlarm();
$disabledExternalEvent->Create();
$disabledResult = json_decode(
    $disabledExternalEvent->TriggerExternalAlarmEvent('{invalid'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($disabledResult['Status'] ?? null) === 'api_disabled',
    'A disabled external event API must not parse or act on incoming data.'
);

$invalidExternalConfiguration = new OpenHomeAlarm();
$invalidExternalConfiguration->Create();
$invalidExternalConfiguration->TestSetPropertyString('ExternalAlarmEventSources', '[{"SourceID":"duplicate","PartitionID":"main"},{"SourceID":"duplicate","PartitionID":"main"}]');
$invalidExternalConfiguration->ApplyChanges();
assertControlApi(
    $invalidExternalConfiguration->TestStatus() === 206,
    'Invalid or duplicate external source permissions must have a dedicated instance status.'
);

$restartDuplicate = new OpenHomeAlarm();
$restartDuplicate->Create();
$restartDuplicate->TestSetPropertyString(
    'Partitions',
    '[{"Enabled":true,"ID":"main","Name":"House"},{"Enabled":true,"ID":"outside","Name":"Outside"}]'
);
$restartDuplicate->TestSetPropertyInteger('ExternalAlarmEventApiEnabled', 1);
$restartDuplicate->TestSetPropertyString('ExternalAlarmEventSources', json_encode([
    [
        'Enabled'     => true,
        'SourceID'    => 'frigate.restart',
        'Name'        => 'Restart camera',
        'PartitionID' => 'outside',
        'ArmAway'     => true
    ]
], JSON_THROW_ON_ERROR));
$restartEvent = externalAlarmEvent('restart-persisted-event-1', 'frigate.restart');
$restartDuplicate->TestSetAttributeString('ExternalAlarmEventReceipts', json_encode([
    hash('sha256', "frigate.restart\0restart-persisted-event-1") => time()
], JSON_THROW_ON_ERROR));
$restartDuplicate->ApplyChanges();
assertControlApi($restartDuplicate->ArmPartition('outside', 'away', 0), 'The restart replay test must arm its area.');
$restartResult = json_decode(
    $restartDuplicate->TriggerExternalAlarmEvent(json_encode($restartEvent, JSON_THROW_ON_ERROR)),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($restartResult['Status'] ?? null) === 'duplicate'
        && (json_decode($restartDuplicate->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['outside']['State']['Name'] ?? null) === 'armed',
    'A replay receipt must survive restart and suppress the repeated external event.'
);

$mainExternalEvent = new OpenHomeAlarm();
$mainExternalEvent->Create();
$mainExternalEvent->TestSetPropertyInteger('ExternalAlarmEventApiEnabled', 1);
$mainExternalEvent->TestSetPropertyString('ExternalAlarmEventSources', json_encode([
    [
        'Enabled'     => true,
        'SourceID'    => 'blueiris.house',
        'Name'        => 'House camera',
        'PartitionID' => 'main',
        'ArmAway'     => true
    ]
], JSON_THROW_ON_ERROR));
$mainExternalEvent->ApplyChanges();
assertControlApi($mainExternalEvent->ArmPartition('main', 'away', 0), 'The main external event test must arm the complete system.');
$mainExternalResult = json_decode(
    $mainExternalEvent->TriggerExternalAlarmEvent(json_encode(
        externalAlarmEvent('blueiris-main-event-1', 'blueiris.house'),
        JSON_THROW_ON_ERROR
    )),
    true,
    512,
    JSON_THROW_ON_ERROR
);
assertControlApi(
    ($mainExternalResult['Status'] ?? null) === 'accepted'
        && (json_decode($mainExternalEvent->GetControlState(), true, 512, JSON_THROW_ON_ERROR)['Partitions']['main']['State']['Name'] ?? null) === 'alarm',
    'An approved external source mapped to main must use the established main-area alarm path.'
);

$ipsViewOutput = new class() extends OpenHomeAlarm {
    public int $InstanceID = 12345;

    protected function MaintainVariable(string $ident, string $name, int $type, array $presentation, int $position, bool $keep): bool
    {
        throw new RuntimeException('A moved WebContent output must be retained by ID rather than recreated.');
    }
};
$ipsViewOutput->Create();
$ipsViewOutput->TestSetAttributeString('IPSViewHTMLVariableIDs', '{"IPSViewAlarm":"2003"}');
$testValues[2003] = '<script id="oha-ipsview-config" type="application/json">{}</script><script>location.replace(url)</script>';
$ipsViewOutput->ApplyChanges();
assertControlApi($testValues[2003] === '', 'Disabling IPSView must clear the old generated loader even for a moved output.');
assertControlApi($ipsViewOutput->TestVisualizationValue() !== null, 'Disabling IPSView must continue publishing the tile state.');
$testValues[2003] = '<p>Custom content</p>';
$ipsViewOutput->ApplyChanges();
assertControlApi($testValues[2003] === '<p>Custom content</p>', 'Disabled IPSView must preserve unrelated HTML.');
$ipsViewOutput->TestSetPropertyInteger('EnableIPSView', 1);
$ipsViewOutput->ApplyChanges();
assertControlApi(str_contains($testValues[2003], '<div data-oha-ipsview-loader>'), 'Re-enabling IPSView must republish to the existing output ID.');
$ipsViewOutput->TestSetPropertyInteger('EnableIPSView', 0);
$ipsViewOutput->ApplyChanges();
assertControlApi($testValues[2003] === '', 'Disabling IPSView must also clear the revised generated wrapper.');

$maintenance = new OpenHomeAlarm();
$maintenance->Create();
$testValues[2001] = false;
$testValues[2002] = false;
$maintenance->TestSetPropertyString('Partitions', json_encode([
    ['Enabled' => true, 'ID' => 'main', 'Name' => 'Main', 'Default' => true],
    ['Enabled' => true, 'ID' => 'garage', 'Name' => 'Garage']
], JSON_THROW_ON_ERROR));
$maintenance->TestSetPropertyInteger('EntryDelaySeconds', 60);
$maintenance->TestSetPropertyInteger('ExitDelaySeconds', 0);
$maintenanceSensors = json_encode([
    array_replace(controlSensor(2001, 'true', true, false, true), ['PartitionID' => 'garage', 'EntryDelay' => true]),
    array_replace(controlSensor(2002, 'true'), ['PartitionID' => 'garage', 'AlwaysActive' => true])
], JSON_THROW_ON_ERROR);
$maintenance->TestSetPropertyString('Sensors', $maintenanceSensors);
$maintenance->TestSetPropertyString('FaultInputs', json_encode([
    [
        'Enabled'      => true,
        'PartitionID'  => 'main',
        'Name'         => 'Tamper',
        'VariableID'   => 2003,
        'FaultType'    => 0,
        'TriggerValue' => 'TAMPER',
        'TriggerAlarm' => true
    ]
], JSON_THROW_ON_ERROR));
$testValues[2003] = 'IDLE';
$maintenance->TestSetPropertyInteger('ExternalAlarmEventApiEnabled', 1);
$maintenance->TestSetPropertyString('ExternalAlarmEventSources', json_encode([
    ['Enabled' => true, 'SourceID' => 'frigate.garage', 'Name' => 'Garage camera', 'PartitionID' => 'garage', 'ArmAway' => true]
], JSON_THROW_ON_ERROR));
$maintenance->ApplyChanges();
$maintenanceState = static fn (): array => json_decode($maintenance->GetControlState(), true, 512, JSON_THROW_ON_ERROR);
$cannotPause = static function (string $reason) use ($maintenance): void
{
    try {
        $maintenance->RequestAction('SetMaintenancePaused', true);
    } catch (RuntimeException $exception) {
        assertControlApi(str_contains($exception->getMessage(), $reason), 'Pause denial must explain the blocker.');

        return;
    }
    throw new RuntimeException('The pause should have been denied.');
};
$cannotPause('administrator');
$testAdministrator = true;
$runtimeAdmission = new ReflectionMethod(OpenHomeAlarm::class, 'WriteRuntimeAdmission');
$runtimeAdmission->invoke($maintenance, ['Active' => 1, 'Switching' => false]);
$cannotPause('another operation');
$runtimeAdmission->invoke($maintenance, ['Active' => 0, 'Switching' => false]);
assertControlApi($maintenance->ArmPartition('garage', 'away', 60), 'The pause test must start a separate area countdown.');
$cannotPause('Exit delay');
assertControlApi($maintenance->DisarmPartition('garage'), 'The area must be disarmable after a refused pause.');
assertControlApi($maintenance->ArmPartition('garage', 'away', 0), 'The pause test must arm the garage.');
$cannotPause('Armed');
$testValues[2001] = true;
$maintenance->MessageSink(time(), 2001, VM_UPDATE, [true]);
$cannotPause('Entry delay');
assertControlApi($maintenance->DisarmPartition('garage'), 'The entry delay must remain disarmable.');
$testValues[2001] = false;
$testValues[2002] = true;
$maintenance->MessageSink(time(), 2002, VM_UPDATE, [true]);
$cannotPause('Alarm');
$testValues[2002] = false;
assertControlApi($maintenance->DisarmPartition('garage'), 'The 24/7 alarm must remain disarmable.');
assertControlApi($maintenanceState()['Alarm']['MemoryActive'], 'The alarm history fixture must have an unacknowledged alarm.');
$maintenance->RequestAction('SetMaintenancePaused', true);
$pausedState = $maintenanceState();
assertControlApi(
    $pausedState['MaintenancePaused'] && $maintenance->TestStatus() === 104
        && !$pausedState['Partitions']['garage']['Modes']['away']['CanArm']
        && !$pausedState['Capabilities']['CanClearAlarmMemory']
        && $pausedState['Alarm']['MemoryActive']
        && array_filter($maintenance->TestTimers()) === []
        && ($maintenance->TestMessages()[2002] ?? []) === [],
    'Maintenance must stop timers and subscriptions, suppress control capabilities and retain alarm memory.'
);
$testValues[2002] = true;
$testValues[2003] = 'TAMPER';
$maintenance->MessageSink(time(), 2002, VM_UPDATE, [true]);
$maintenance->MessageSink(time(), 2003, VM_UPDATE, ['TAMPER']);
$maintenance->CheckSensorIntegrity();
$maintenance->CheckAutomaticArming();
$maintenance->CompleteEntryDelay();
$maintenance->RequestAction('ArmPartition', '{"PartitionID":"garage","Value":"away"}');
assertControlApi(
    !$maintenance->ArmAway() && !$maintenance->ArmPartitions(['garage'], 'away', 0)
        && !$maintenance->DisarmWithCode('9999') && !$maintenance->ClearAlarmMemory(),
    'Scripting entry points must reject control actions while paused.'
);
$pausedEvent = externalAlarmEvent('garage-paused-event', 'frigate.garage');
$sendMaintenanceEvent = static fn (array $event): string => json_decode(
    $maintenance->TriggerExternalAlarmEvent(json_encode($event, JSON_THROW_ON_ERROR)),
    true,
    512,
    JSON_THROW_ON_ERROR
)['Status'];
assertControlApi($sendMaintenanceEvent($pausedEvent) === 'maintenance_paused', 'External events must be ignored during maintenance.');
$maintenance->ApplyChanges();
$maintenance->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
assertControlApi(
    $maintenanceState()['MaintenancePaused'] && $maintenanceState()['Partitions']['garage']['State']['Name'] === 'disarmed'
        && $maintenanceState()['State']['Name'] === 'disarmed'
        && ($maintenance->TestMessages()[2002] ?? []) === [],
    'Configuration apply and kernel startup must preserve the pause with a triggered 24/7 sensor.'
);
$maintenance->TestSetPropertyString('Sensors', '{invalid');
try {
    $maintenance->RequestAction('SetMaintenancePaused', false);
    throw new LogicException('Invalid configuration must prevent resuming.');
} catch (RuntimeException $exception) {
    assertControlApi(str_contains($exception->getMessage(), 'could not resume'), 'Resume failure must point to the invalid instance status.');
}
assertControlApi($maintenanceState()['MaintenancePaused'], 'A failed resume must leave monitoring paused.');
$maintenance->TestSetPropertyString('Sensors', $maintenanceSensors);
$maintenance->RequestAction('SetMaintenancePaused', false);
assertControlApi(
    !$maintenanceState()['MaintenancePaused'] && $maintenanceState()['Partitions']['garage']['State']['Name'] === 'alarm'
        && $maintenanceState()['Partitions']['main']['State']['Name'] === 'alarm'
        && $maintenance->TestStatus() === 102 && in_array(VM_UPDATE, $maintenance->TestMessages()[2002] ?? [], true)
        && $maintenance->TestTimers()['SensorIntegrity'] > 0,
    'Resume must restore timers and subscriptions and immediately evaluate the active 24/7 sensor and newly active tamper input.'
);
$testValues[2002] = false;
$testValues[2003] = 'IDLE';
$maintenance->Disarm();
$maintenance->MessageSink(time(), 2003, VM_UPDATE, ['IDLE']);
$resumedAt = (new ReflectionMethod(OpenHomeAlarm::class, 'ReadAttributeInteger'))->invoke($maintenance, 'MaintenanceResumedAt');
$nextScheduleTime = $resumedAt + 60;
$maintenance->TestSetPropertyString('AutomaticArmingSchedules', json_encode([
    ['Enabled' => true, date('l', $resumedAt) => true, 'Time' => date('H:i', $resumedAt), 'Mode' => 'away'],
    ['Enabled' => true, date('l', $nextScheduleTime) => true, 'Time' => date('H:i', $nextScheduleTime), 'Mode' => 'away']
], JSON_THROW_ON_ERROR));
$executeAutomaticArmingAt = new ReflectionMethod(OpenHomeAlarm::class, 'ExecuteAutomaticArmingAt');
$executeAutomaticArmingAt->invoke($maintenance, $resumedAt);
assertControlApi($maintenanceState()['State']['Name'] === 'disarmed', 'The automatic schedule due in the resume minute must not be replayed.');
$executeAutomaticArmingAt->invoke($maintenance, $nextScheduleTime);
assertControlApi($maintenanceState()['State']['Name'] === 'armed', 'A subsequent automatic schedule must still arm the installation.');
$maintenance->Disarm();
assertControlApi($maintenance->ArmPartition('garage', 'away', 0), 'The garage must be armable after resuming.');
assertControlApi(
    $sendMaintenanceEvent($pausedEvent) === 'event_before_resume'
        && $maintenanceState()['Partitions']['garage']['State']['Name'] === 'armed',
    'Replaying the paused event after re-arming must not raise an alarm.'
);
assertControlApi(
    $sendMaintenanceEvent(externalAlarmEvent('garage-new-event', 'frigate.garage', time() + 1)) === 'accepted',
    'A fresh approved event can trigger an alarm once monitoring has resumed.'
);
assertControlApi(
    in_array('maintenance_paused', array_column($maintenanceState()['RecentEvents'], 'Event'), true)
        && in_array('maintenance_resumed', array_column($maintenanceState()['RecentEvents'], 'Event'), true),
    'The event history must retain both maintenance transitions.'
);

require __DIR__ . '/visu-toolkit.php';

fwrite(STDOUT, "OpenHomeAlarm control API checks passed.\n");
