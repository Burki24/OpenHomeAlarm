<?php

declare(strict_types=1);

namespace Burki24\OpenHomeAlarm;

/** Render a single, uninterrupted alarm cycle without access to any action executor. */
final class AlarmEscalationSimulation
{
    /** @return list<array{Time:string,Name:string,Result:string}> */
    public static function rows(
        array $steps,
        array $notifications,
        string $source,
        string $response,
        int $duration,
        callable $translate
    ): array {
        $contexts = [['Response' => $response, 'Source' => $source]];
        $events = $notifications;
        foreach ($steps as $step) {
            foreach ($step['Actions'] as $action) {
                $reason = '';
                if (!$step['Enabled'] || !$action['Enabled']) {
                    $reason = 'Disabled';
                } elseif (!AlarmEscalationPlan::appliesTo($action, [$response], $contexts)) {
                    $reason = match (true) {
                        $action['SignalGenerator'] && $response === 'silent'  => 'No signal generators for silent alarms',
                        !AlarmEscalationPlan::appliesTo($action, [$response]) => 'Different alarm response',
                        default                                               => 'Different trigger category'
                    };
                }
                $events[] = [
                    'Name'   => $action['Name'] === $step['Name'] ? $action['Name'] : $step['Name'] . ' / ' . $action['Name'],
                    'Delay'  => $step['DelaySeconds'],
                    'Reason' => $reason,
                    'Reset'  => match ($action['ResetMode']) {
                        1       => 'Automatic Boolean reset',
                        2       => 'Custom reset',
                        default => ''
                    }
                ];
            }
        }

        // Stable sort preserves notification and configuration order within one escalation stage.
        usort($events, static fn (array $a, array $b): int => $a['Delay'] <=> $b['Delay']);
        $scheduled = $resets = $excluded = [];
        foreach ($events as $event) {
            $reason = $event['Reason'];
            if ($reason === '' && $duration > 0 && $event['Delay'] >= $duration) {
                $reason = 'At or after alarm timeout';
            }
            if ($reason !== '') {
                $excluded[] = ['Time' => '–', 'Name' => $event['Name'], 'Result' => $translate($reason)];
                continue;
            }
            $scheduled[] = ['Time' => self::elapsed($event['Delay']), 'Name' => $event['Name'], 'Result' => $translate('Scheduled')];
            if ($event['Reset'] !== '') {
                $resets[] = [
                    'Time'   => $duration > 0 ? self::elapsed($duration) : $translate('On reset'),
                    'Name'   => $event['Name'],
                    'Result' => $translate($event['Reset'])
                ];
            }
        }

        return array_merge($scheduled, array_reverse($resets), $excluded);
    }

    private static function elapsed(int $seconds): string
    {
        return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
