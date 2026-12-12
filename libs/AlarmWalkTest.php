<?php

declare(strict_types=1);

namespace Burki24\OpenHomeAlarm;

/** Tracks one observation window. Never stores trigger values or changes the monitored inputs. */
final class AlarmWalkTest
{
    /** Keep separate assignments and rules for the same variable. */
    public static function start(
        array $sensors,
        array $faults,
        array $areas,
        string $areaID,
        int $minutes,
        bool $notify,
        int $now,
        callable $name,
        callable $state
    ): array {
        $excluded = self::excludedVariables($sensors, $faults);
        $rows = [];
        foreach ($sensors as $index => $sensor) {
            if (!$sensor['Enabled'] || !AlarmSensorMonitor::isMonitored($sensor)
                || isset($excluded[$sensor['VariableID']])
                || ($areaID !== 'main' && $areaID !== $sensor['PartitionID'])) {
                continue;
            }

            $rows[$index] = [
                'VariableID'  => $sensor['VariableID'],
                'Name'        => $name($sensor),
                'Area'        => $areas[$sensor['PartitionID']],
                'Active'      => $state($sensor),
                'TriggeredAt' => 0,
                'ResetAt'     => 0
            ];
        }

        return [
            'Status'             => 'running',
            'AreaID'             => $areaID,
            'Area'               => $areas[$areaID],
            'StartedAt'          => $now,
            'Deadline'           => $now + 60 * $minutes,
            'StoppedAt'          => 0,
            'Notify'             => $notify,
            'NotificationFailed' => false,
            'Rows'               => $rows
        ];
    }

    /** Evaluate the event value, including short pulses that are already over when handled. */
    public static function record(array &$test, array $sensors, int $variableID, ?int $type, mixed $value, int $timestamp): bool
    {
        if ($timestamp < $test['StartedAt'] || $timestamp >= $test['Deadline']) {
            return false;
        }
        $changed = false;
        foreach ($test['Rows'] as $index => &$row) {
            $sensor = $sensors[$index] ?? [];
            if ($row['VariableID'] !== $variableID || ($sensor['VariableID'] ?? null) !== $variableID) {
                continue;
            }
            $active = $type === null ? null : AlarmTriggerValue::isTriggered(
                $type,
                $sensor['TriggerValue'],
                $value,
                $sensor['TriggerCondition']
            );
            if ($row['Active'] === $active) {
                continue;
            }
            $changed = true;
            if (self::observe($row, $active, $timestamp) && $test['Notify'] && !isset($test['Confirmed'][$variableID])) {
                $test['Pending'][] = $row['Name'];
                $test['Confirmed'][$variableID] = true;
            }
        }
        unset($row);

        return $changed;
    }

    public static function result(array $row): string
    {
        return match (true) {
            $row['Active'] === null => 'Unavailable',
            $row['Active']          => $row['TriggeredAt'] > 0 ? 'Waiting for reset' : 'Return to normal first',
            $row['ResetAt'] > 0     => 'Passed',
            default                 => 'Pending'
        };
    }

    /** @return array<string,mixed> */
    public static function report(array $test): array
    {
        $sensors = [];
        $passed = 0;
        foreach ($test['Rows'] as $row) {
            $result = self::result($row);
            if ($result === 'Passed') {
                $passed++;
            }
            $sensors[] = [
                'Name'        => $row['Name'],
                'Area'        => $row['Area'],
                'TriggeredAt' => $row['TriggeredAt'],
                'ResetAt'     => $row['ResetAt'],
                'Result'      => $result
            ];
        }

        return [
            'Status'    => $test['Status'],
            'Area'      => $test['Area'],
            'StartedAt' => $test['StartedAt'],
            'Deadline'  => $test['Deadline'],
            'StoppedAt' => $test['StoppedAt'],
            'Passed'    => $passed,
            'Sensors'   => $sensors
        ];
    }

    /** @return array<int,true> Exclude shared IDs even when their 24/7 role is in another area. */
    private static function excludedVariables(array $sensors, array $faults): array
    {
        $excluded = [];
        foreach ($sensors as $sensor) {
            if ($sensor['Enabled'] && $sensor['AlwaysActive']) {
                $excluded[$sensor['VariableID']] = true;
            }
        }
        foreach ($faults as $fault) {
            if ($fault['Enabled'] && $fault['TriggerAlarm']) {
                $excluded[$fault['VariableID']] = true;
            }
        }

        return $excluded;
    }

    /** A pre-existing trigger or an unreadable baseline never qualifies as a new trigger. */
    private static function observe(array &$row, ?bool $active, int $timestamp): bool
    {
        $previous = $row['Active'];
        $row['Active'] = $active;
        if ($active === null) {
            $row['TriggeredAt'] = 0;
            $row['ResetAt'] = 0;

            return false;
        }
        if ($active === true && $previous === false) {
            $first = $row['TriggeredAt'] === 0;
            $row['TriggeredAt'] = $timestamp;
            $row['ResetAt'] = 0;

            return $first;
        }
        if ($active === false && $previous === true && $row['TriggeredAt'] > 0) {
            $row['ResetAt'] = $timestamp;
        }

        return false;
    }
}
