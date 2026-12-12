<?php

declare(strict_types=1);

namespace Burki24\OpenHomeAlarm;

use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;
use UnexpectedValueException;

/** Read-only commissioning actions. Never call the runtime event or action handlers here. */
trait AlarmCommissioningChecks
{
    private function RunCommissioningCheck(string $action, mixed $value): void
    {
        if ($action === 'SimulateSensorInput') {
            $this->UpdateFormField('ProbeResult', 'caption', $this->EvaluateSensorProbe($value));

            return;
        }
        if ($value !== true) {
            throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
        }
        $rows = [];
        if ($action === 'InspectFaultInputs') {
            $prefix = 'FaultInspection';
            try {
                $rows = $this->InspectFaultInputs();
                $caption = $rows === [] ? $this->Translate('No fault inputs configured.') : sprintf($this->Translate('Read at %s'), date('H:i:s'));
            } catch (UnexpectedValueException $error) {
                $caption = $this->ConfigurationErrorMessage('fault', $error);
            }
        } elseif ($action === 'PreviewAutomaticArming') {
            $prefix = 'ArmingPreview';
            try {
                $rows = $this->ArmingPreviewRows();
                $caption = $rows === [] ? $this->Translate('No enabled schedules.') : sprintf($this->Translate('Server time zone: %s'), date_default_timezone_get());
                if ($this->IsMaintenancePaused()) {
                    $caption .= ' ' . $this->Translate('Maintenance is active. Scheduled arming is paused.');
                }
            } catch (UnexpectedValueException) {
                $caption = $this->Translate('Check the time (HH:MM), mode and weekdays of all enabled schedules.');
            }
        } else {
            $prefix = 'ConfigurationCheck';
            $report = $this->BuildConfigurationCheck();
            $rows = $report['Checks'];
            $caption = sprintf($this->Translate('%d errors, %d warnings. Checked at %s.'), $report['Errors'], $report['Warnings'], date('H:i:s', $report['GeneratedAt']));
        }
        $this->UpdateFormField($prefix . 'Rows', 'values', json_encode($rows, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->UpdateFormField($prefix . 'Status', 'caption', $caption);
    }

    /** Bind the form selection to one specific saved assignment, even if a variable has multiple rules. */
    private function SensorProbeKey(int $index, array $sensor): string
    {
        return hash('sha256', json_encode([$index, $sensor], JSON_THROW_ON_ERROR));
    }

    private function SensorProbeOptions(): array
    {
        try {
            $sensors = $this->ReadConfiguredSensors();
            $areas = array_column($this->ReadConfiguredPartitions(), 'Name', 'ID');
        } catch (UnexpectedValueException) {
            return [['caption' => $this->Translate('Check the saved sensors and areas first.'), 'value' => '']];
        }
        $options = [];
        foreach ($sensors as $index => $sensor) {
            $options[] = [
                'caption' => sprintf('%d. %s · %s (#%d)', $index + 1, $areas[$sensor['PartitionID']], $this->ResolveSensorDisplayName($sensor), $sensor['VariableID']),
                'value'   => $this->SensorProbeKey($index, $sensor)
            ];
        }

        return $options ?: [['caption' => $this->Translate('No saved sensors'), 'value' => '']];
    }

    private function EvaluateSensorProbe(mixed $value): string
    {
        $parameters = is_string($value) ? json_decode($value, true, 4) : null;
        if (!is_array($parameters) || !array_is_list($parameters) || count($parameters) !== 2
            || !is_string($parameters[0]) || !is_string($parameters[1])) {
            throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
        }
        try {
            $sensors = $this->ReadConfiguredSensors();
        } catch (UnexpectedValueException $error) {
            return $this->ConfigurationErrorMessage('sensor', $error);
        }
        foreach ($sensors as $index => $sensor) {
            if ($this->SensorProbeKey($index, $sensor) !== $parameters[0]) {
                continue;
            }
            $type = $this->GetSymconVariable($sensor['VariableID'])['VariableType'] ?? null;
            if (!is_int($type)) {
                return $this->Translate('Variable missing');
            }
            $input = AlarmTriggerValue::parse($type, $parameters[1]);
            // A PHP integer cast saturates on overflow. Compare significant digits after parsing.
            $overflow = is_int($input) && ltrim((string) $input, '-0') !== ltrim(trim($parameters[1]), '-0');
            if ($input === null || $overflow || (is_float($input) && !is_finite($input))) {
                return $this->Translate('Invalid test value') . ' · ' . $this->Translate(match ($type) {
                    0       => 'Use true, false, 1 or 0.',
                    1       => 'Enter a whole number.',
                    2       => 'Enter a number with a decimal point.',
                    default => 'Unsupported variable type.'
                });
            }
            $trigger = AlarmTriggerValue::isTriggered($type, $sensor['TriggerValue'], $input, $sensor['TriggerCondition']);
            $result = match ($trigger) {
                true  => 'Would trigger',
                false => 'Would not trigger',
                null  => 'Invalid saved value'
            };
            $rule = $this->Translate($sensor['TriggerCondition'] === AlarmTriggerValue::CONDITION_EQUALS ? 'Trigger value' : 'Normal value');
            $caption = sprintf(
                '%s · %s %s · %s %s · %s',
                $this->ResolveSensorDisplayName($sensor),
                $this->Translate('Test value (raw)'),
                $this->RawValueText($parameters[1], $type),
                $rule,
                $this->RawValueText($sensor['TriggerValue'], $type),
                $this->Translate($result)
            );
            if (!$sensor['Enabled'] || !$this->IsSensorMonitored($sensor)) {
                $caption .= ' · ' . $this->Translate('Sensor not monitored');
            }

            return $caption;
        }

        return $this->Translate('Select a saved sensor. Reopen the form if the configuration changed.');
    }

    private function RawValueText(string $raw, ?int $type): string
    {
        return $type === 3 || $raw === '' ? json_encode($raw, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : $raw;
    }

    /** Read once so the displayed value and rule result refer to the same observation. */
    private function InspectInput(array $input): array
    {
        $id = $input['VariableID'];
        $type = $this->GetSymconVariable($id)['VariableType'] ?? null;
        $reading = ['Current' => '–', 'Reference' => $this->RawValueText($input['TriggerValue'], $type)];
        if (!$input['Enabled']) {
            return $reading + ['Result' => 'Disabled'];
        }
        if (!is_int($type)) {
            return $reading + ['Result' => 'Variable missing'];
        }
        try {
            $value = GetValue($id);
            $raw = AlarmTriggerValue::toStorageString($value, $type);
        } catch (Throwable) {
            return $reading + ['Result' => 'Unreadable'];
        }
        if ($raw === null) {
            return $reading + ['Result' => 'Unreadable'];
        }
        $reading['Current'] = $this->RawValueText($raw, $type);
        $trigger = AlarmTriggerValue::isTriggered($type, $input['TriggerValue'], $value, $input['TriggerCondition']);

        return $reading + ['Result' => match ($trigger) {
            true  => 'Triggered',
            false => 'Ready',
            null  => 'Invalid saved value'
        }];
    }

    private function InspectFaultInputs(): array
    {
        $areas = array_column($this->ReadConfiguredPartitions(), 'Name', 'ID');
        $rows = [];
        foreach ($this->ReadConfiguredFaultInputs() as $input) {
            $reading = $this->InspectInput($input);
            $rows[] = [
                'Name'      => $this->ResolveFaultDisplayName($input),
                'Area'      => $areas[$input['PartitionID']],
                'Current'   => $reading['Current'],
                'Reference' => $reading['Reference'],
                'Rule'      => $this->Translate($input['TriggerCondition'] === AlarmTriggerValue::CONDITION_EQUALS ? 'Fault value' : 'Normal value'),
                'Result'    => $this->Translate(match ($reading['Result']) {
                    'Triggered' => 'Fault active',
                    'Ready'     => 'No fault',
                    default     => $reading['Result']
                })
            ];
        }

        return $rows;
    }

    private function ArmingPreviewRows(): array
    {
        $rows = [];
        foreach (AlarmArmingSchedule::upcoming($this->ReadConfiguredAutomaticArmingSchedules(), new DateTimeImmutable()) as $entry) {
            $at = $entry['At'];
            $rows[] = [
                'Name'    => $entry['Name'],
                'Weekday' => $this->Translate($entry['Weekday']),
                'Date'    => $at->format('d.m.Y'),
                'Time'    => $at->format('H:i'),
                'Offset'  => $at->format('P'),
                'Mode'    => $this->InspectionModeLabel($entry['Mode']),
                'Bypass'  => $this->Translate($entry['BypassActiveSensors'] ? 'Yes' : 'No')
            ];
        }

        return $rows;
    }

    /** Keep raw readings, serialized actions and credentials out of both report formats. */
    private function BuildConfigurationCheck(): array
    {
        $findings = ['Error' => [], 'Warning' => [], 'Info' => []];
        $add = function (string $level, string $section, string $detail) use (&$findings): void
        {
            $findings[$level][] = [
                'Level'   => $this->Translate($level),
                'Section' => $this->Translate($section),
                'Detail'  => $detail
            ];
        };
        try {
            $partitions = array_filter($this->ReadConfiguredPartitions(), static fn (array $area): bool => $area['Enabled']);
            $add('Info', 'Alarm partitions', sprintf($this->Translate('Enabled areas: %d'), count($partitions)));
            $areas = array_column($partitions, 'Name', 'ID');
            $this->CheckInputAssignments($areas, false, $add);
            $this->CheckInputAssignments($areas, true, $add);
        } catch (UnexpectedValueException $error) {
            $add('Error', 'Alarm partitions', $this->PartitionConfigurationStatusCaption($error));
            $add('Info', 'Sensors and triggers', $this->Translate('Correct the areas before checking sensors and fault inputs.'));
        }

        $duration = $this->ReadDelaySeconds(self::PROPERTY_ALARM_DURATION_SECONDS);
        $this->CheckEscalationSettings($duration, $add);
        $this->CheckNotificationSettings($duration, $add);
        try {
            $enabled = array_filter($this->ReadConfiguredAutomaticArmingSchedules(), static fn (array $row): bool => $row['Enabled']);
            $add('Info', 'Automatic arming', sprintf($this->Translate('Enabled schedules: %d'), count($enabled)));
            if ($enabled && $this->IsMaintenancePaused()) {
                $add('Info', 'Automatic arming', $this->Translate('Maintenance is active. Scheduled arming is paused.'));
            }
        } catch (UnexpectedValueException) {
            $add('Error', 'Automatic arming', $this->Translate('Check the time (HH:MM), mode and weekdays of all enabled schedules.'));
        }

        return [
            'GeneratedAt' => time(),
            'Errors'      => count($findings['Error']),
            'Warnings'    => count($findings['Warning']),
            'Checks'      => array_merge(...array_values($findings))
        ];
    }

    private function CheckInputAssignments(array $areas, bool $faults, callable $add): void
    {
        $section = $faults ? 'Fault inputs' : 'Sensors and triggers';
        try {
            $inputs = $faults ? $this->ReadConfiguredFaultInputs() : $this->ReadConfiguredSensors();
        } catch (UnexpectedValueException $error) {
            $add('Error', $section, $this->ConfigurationErrorMessage($faults ? 'fault' : 'sensor', $error));

            return;
        }

        $count = 0;
        $modes = ['home' => false, 'away' => false, 'night' => false];
        foreach ($inputs as $input) {
            if (!$input['Enabled']) {
                continue;
            }
            $name = $areas[$input['PartitionID']] . ' · ' . ($faults ? $this->ResolveFaultDisplayName($input) : $this->ResolveSensorDisplayName($input));
            if (!$faults && !$this->IsSensorMonitored($input)) {
                $add('Warning', $section, sprintf($this->Translate('%s has no monitoring mode. Select a mode or disable the sensor.'), $name));
                continue;
            }
            ++$count;
            $result = $this->InspectInput($input)['Result'];
            if (!in_array($result, ['Ready', 'Triggered'], true)) {
                $hint = match ($result) {
                    'Variable missing' => 'Variable missing. Select an existing variable.',
                    'Unreadable'       => 'Cannot read the variable. Check the source.',
                    default            => 'Check the saved raw value and variable type.'
                };
                $add('Error', $section, $name . ' · ' . $this->Translate($hint));
                continue;
            }
            if ($faults && $result === 'Triggered') {
                $add('Warning', $section, $name . ' · ' . $this->Translate('Fault active. Check the input and its rule.'));
            }
            if (!$faults && !$input['AlwaysActive']) {
                foreach ($modes as $mode => $covered) {
                    $modes[$mode] = $covered || $input['Arm' . ucfirst($mode)];
                }
            }
        }
        $add('Info', $section, sprintf($this->Translate('Enabled assignments checked: %d'), $count));
        if (!$faults) {
            foreach ($modes as $mode => $covered) {
                if (!$covered) {
                    $add('Warning', 'Arming modes', sprintf(
                        $this->Translate('%s has no usable regular sensor. Check the sensor assignments if you use this mode.'),
                        $this->InspectionModeLabel($mode)
                    ));
                }
            }
        }
    }

    private function CheckEscalationSettings(int $duration, callable $add): void
    {
        $section = 'Alarm escalation actions';
        try {
            // The production parser validates both automatic and custom signal resets.
            $steps = $this->ReadConfiguredAlarmEscalationSteps();
        } catch (UnexpectedValueException $error) {
            $add('Error', $section, $error instanceof AlarmEscalationConfigurationException
                ? $this->AlarmActionConfigurationStatusCaption($error)
                : $this->Translate('Check the saved escalation settings.'));

            return;
        }
        $actions = 0;
        $signals = 0;
        foreach ($steps as $index => $step) {
            if (!$step['Enabled']) {
                continue;
            }
            foreach ($step['Actions'] as $action) {
                if ($action['Enabled']) {
                    ++$actions;
                    $signals += (int) $action['SignalGenerator'];
                }
            }
            if ($duration > 0 && $step['DelaySeconds'] >= $duration) {
                $add('Warning', $section, sprintf(
                    $this->Translate('%s starts after %d s. Select a delay shorter than the alarm duration of %d s.'),
                    $step['Name'] ?: '#' . ($index + 1),
                    $step['DelaySeconds'],
                    $duration
                ));
            }
        }
        $add('Info', $section, sprintf($this->Translate('Enabled actions: %d. Signal generators with reset: %d.'), $actions, $signals));
    }

    private function CheckNotificationSettings(int $duration, callable $add): void
    {
        foreach ([
            ['Symcon push notification', self::PROPERTY_PUSH_NOTIFICATION_MODE, self::PROPERTY_PUSH_NOTIFICATION_DELAY_SECONDS],
            ['Pushover (direct)', self::PROPERTY_PUSHOVER_NOTIFICATION_MODE, self::PROPERTY_PUSHOVER_DELAY_SECONDS]
        ] as [$section, $modeProperty, $delayProperty]) {
            $mode = $this->ReadPropertyInteger($modeProperty);
            if ($mode === 0) {
                $add('Info', $section, $this->Translate('Disabled'));
                continue;
            }
            if (!in_array($mode, [1, 2], true)) {
                $add('Error', $section, $this->Translate('Select a valid notification mode.'));
                continue;
            }
            if ($modeProperty === self::PROPERTY_PUSH_NOTIFICATION_MODE) {
                $id = $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID);
                try {
                    $target = $id > 0 && IPS_InstanceExists($id) ? IPS_GetInstance($id) : null;
                } catch (Throwable) {
                    $target = null;
                }
                if (($target['ModuleInfo']['ModuleID'] ?? '') !== '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}'
                    || ($target['InstanceStatus'] ?? null) !== 102) {
                    $add('Error', $section, $this->Translate('Select an existing, active tile visualization for Symcon push.'));
                    continue;
                }
            } elseif (!$this->HasValidPushoverCredentials()) {
                $add('Error', $section, $this->Translate('Check the format of the Pushover application token and user key.'));
                continue;
            }
            $delay = min(AlarmEscalationPlan::MAX_DELAY_SECONDS, max(0, $this->ReadPropertyInteger($delayProperty)));
            if ($mode === 2 && $duration > 0 && $delay >= $duration) {
                $add('Warning', $section, sprintf(
                    $this->Translate('%s starts after %d s. Select a delay shorter than the alarm duration of %d s.'),
                    $this->Translate($section),
                    $delay,
                    $duration
                ));
            } else {
                $add('Info', $section, $this->Translate('Destination configured. Delivery was not tested.'));
            }
        }
    }

    private function InspectionModeLabel(string $mode): string
    {
        return match ($mode) {
            'home'  => $this->ConfiguredModeLabel(self::PROPERTY_HOME_MODE_LABEL, 'Home'),
            'away'  => $this->ConfiguredModeLabel(self::PROPERTY_AWAY_MODE_LABEL, 'Away'),
            'night' => $this->ConfiguredModeLabel(self::PROPERTY_NIGHT_MODE_LABEL, 'Night')
        };
    }
}
