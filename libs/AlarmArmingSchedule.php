<?php

declare(strict_types=1);

namespace Burki24\OpenHomeAlarm;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use UnexpectedValueException;

/** Normalizes weekly automatic-arming schedules and selects entries due now. */
final class AlarmArmingSchedule
{
    private const DAY_FIELDS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'
    ];

    private const MODES = ['home', 'away', 'night'];

    /** @return list<array<string, bool|string>> */
    public static function schedules(string $encodedSchedules): array
    {
        if (trim($encodedSchedules) === '') {
            return [];
        }

        try {
            $schedules = json_decode($encodedSchedules, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException('Invalid automatic arming schedule JSON.', 0, $exception);
        }
        if (!is_array($schedules) || !array_is_list($schedules)) {
            throw new UnexpectedValueException('Automatic arming schedules must be a list.');
        }

        $normalized = [];
        foreach ($schedules as $index => $schedule) {
            if (!is_array($schedule)) {
                throw new UnexpectedValueException('Every automatic arming schedule must be an object.');
            }

            $enabled = $schedule['Enabled'] ?? true;
            $bypassActiveSensors = $schedule['BypassActiveSensors'] ?? false;
            $name = $schedule['Name'] ?? '';
            $time = $schedule['Time'] ?? '';
            $mode = $schedule['Mode'] ?? 'away';
            if (!is_bool($enabled) || !is_bool($bypassActiveSensors) || !is_string($name) || !is_string($time) || !is_string($mode)) {
                throw new UnexpectedValueException('Invalid automatic arming schedule field type.');
            }

            $days = [];
            foreach (self::DAY_FIELDS as $field) {
                $value = $schedule[$field] ?? false;
                if (!is_bool($value)) {
                    throw new UnexpectedValueException('Automatic arming weekdays must be boolean values.');
                }
                $days[$field] = $value;
            }

            $name = trim($name);
            $time = trim($time);
            $mode = strtolower(trim($mode));
            if (preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $time) !== 1) {
                throw new UnexpectedValueException('Automatic arming time must use the HH:MM format.');
            }
            if (!in_array($mode, self::MODES, true)) {
                throw new UnexpectedValueException('Invalid automatic arming mode.');
            }
            if ($enabled && !in_array(true, $days, true)) {
                throw new UnexpectedValueException('Enabled automatic arming schedules require at least one weekday.');
            }

            $normalized[] = array_merge([
                'Enabled' => $enabled,
                'Name'    => $name !== '' ? $name : sprintf('Schedule %d', $index + 1)
            ], $days, ['Time' => $time, 'Mode' => $mode, 'BypassActiveSensors' => $bypassActiveSensors]);
        }

        return $normalized;
    }

    /**
     * @param list<array<string, bool|string>> $schedules
     *
     * @return list<array<string, bool|string>>
     */
    public static function due(array $schedules, int $isoWeekday, string $time): array
    {
        $dayField = self::DAY_FIELDS[$isoWeekday] ?? null;
        if ($dayField === null) {
            return [];
        }

        return array_values(array_filter(
            $schedules,
            static fn (array $schedule): bool => $schedule['Enabled'] === true
                && $schedule[$dayField] === true
                && $schedule['Time'] === $time
        ));
    }

    /** Return the next ten local calendar occurrences, without consuming execution markers. */
    public static function upcoming(array $schedules, DateTimeImmutable $now): array
    {
        $enabled = array_filter($schedules, static fn (array $schedule): bool => $schedule['Enabled']);
        if ($enabled === []) {
            return [];
        }

        $utc = new DateTimeZone('UTC');
        $day = $now->setTime(0, 0);
        $result = [];
        // Twelve weeks cover ten weekly occurrences even if a local minute is skipped.
        for ($i = 0; $i < 84 && count($result) < 10; ++$i) {
            $tomorrow = $day->modify('+1 day');
            $offsets = array_unique([$day->getOffset(), $tomorrow->getOffset()]);
            $field = self::DAY_FIELDS[(int) $day->format('N')];
            $today = [];
            foreach ($enabled as $schedule) {
                if (!$schedule[$field]) {
                    continue;
                }
                $minute = $day->format('Y-m-d') . ' ' . $schedule['Time'];
                $wallTime = new DateTimeImmutable($minute, $utc);
                // Round-trip both offsets on clock changes. A local minute may occur zero or twice.
                foreach ($offsets as $offset) {
                    $at = $day->setTimestamp($wallTime->getTimestamp() - $offset);
                    if ($at > $now && $at->format('Y-m-d H:i') === $minute) {
                        $today[] = ['At' => $at, 'Weekday' => $field] + $schedule;
                    }
                }
            }
            usort($today, static fn (array $a, array $b): int => $a['At'] <=> $b['At']);
            array_push($result, ...$today);
            $day = $tomorrow;
        }

        return array_slice($result, 0, 10);
    }

    /** @param array<string, bool|string> $schedule */
    public static function executionKey(array $schedule, string $localMinute): string
    {
        $identity = $schedule;
        if (($identity['BypassActiveSensors'] ?? false) === false) {
            unset($identity['BypassActiveSensors']);
        }

        return hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR)) . ':' . $localMinute;
    }
}
