<?php

declare(strict_types=1);

const IM_CHANGESTATUS = 10505;
const IM_CHANGESETTINGS = 10506;

function IPS_InstanceExists(int $id): bool
{
    return $id === 51001;
}

function IPS_GetInstance(int $id): array
{
    return ['ModuleInfo' => ['ModuleID' => '{C0B877FD-7401-CC8A-068A-14DD88B619F5}'], 'InstanceStatus' => 102];
}

function WWXVT_GetColors(int $id): string
{
    return json_encode(['version' => 1, 'roles' => ['error' => $GLOBALS['coreError'], 'warning' => '#FFFF00']], JSON_THROW_ON_ERROR);
}

final class AlarmColorProbe extends OpenHomeAlarm
{
    public int $InstanceID = 51002;
    public array $refs = [];

    protected function GetReferenceList(): array
    {
        return $this->refs;
    }

    protected function RegisterReference(int $id): bool
    {
        $this->refs[] = $id;
        return true;
    }

    protected function UnregisterReference(int $id): bool
    {
        $this->refs = array_values(array_diff($this->refs, [$id]));
        return true;
    }
}

$coreError = '#AF0000';
$colorAlarm = new AlarmColorProbe();
$colorAlarm->Create();
$colorAlarm->TestSetPropertyInteger('VisuToolkitInstance', 51001);
$colorAlarm->ApplyChanges();
assertControlApi($colorAlarm->refs === [51001], 'Keep the core reference when synchronizing alarm dependencies.');
assertControlApi(in_array(OM_UNREGISTER, $colorAlarm->TestMessages()[51001], true), 'Sensor reconciliation must preserve the core subscription.');
assertControlApi(str_contains($colorAlarm->GetVisualizationTile(), '--symc-on-warning:#000000'), 'Bright warning badges require dark text.');
assertControlApi($colorAlarm->Arm('away', 0), 'The linked alarm must remain armable.');
$colorAlarm->TestClearWrittenValues();
$before = $colorAlarm->TestTimers();
$coreError = '#DB3355';
$colorAlarm->MessageSink(time(), 51001, IM_CHANGESETTINGS, []);
$colors = json_decode($colorAlarm->TestVisualizationValue(), true, 16, JSON_THROW_ON_ERROR);
assertControlApi(($colors['colors']['--symc-danger'] ?? '') === $coreError, 'Deliver a palette change to the running tile.');
$colorAlarm->MessageSink(time(), 51001, OM_UNREGISTER, []);
assertControlApi($colorAlarm->refs === [] && !str_contains($colorAlarm->GetVisualizationTile(), $coreError), 'Clear colors when the core disappears.');
assertControlApi($colorAlarm->TestWrittenValues() === [] && $before === $colorAlarm->TestTimers(), 'Color changes must not affect armed state or timers.');
