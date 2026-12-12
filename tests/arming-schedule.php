<?php

declare(strict_types=1);

use Burki24\OpenHomeAlarm\AlarmArmingSchedule;

require_once dirname(__DIR__) . '/libs/AlarmArmingSchedule.php';

function assertArmingSchedule(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$calendar = AlarmArmingSchedule::schedules(json_encode([
    ['Name' => 'Weekday', 'Monday' => true, 'Time' => '07:15', 'Mode' => 'away'],
    ['Name' => 'Night', 'Sunday' => true, 'Time' => '22:30', 'Mode' => 'night'],
    ['Name' => 'Off', 'Enabled' => false, 'Sunday' => true, 'Time' => '21:00'],
    ['Name' => 'Second', 'Monday' => true, 'Time' => '07:15', 'Mode' => 'home']
], JSON_THROW_ON_ERROR));
$zone = new DateTimeZone('Europe/Berlin');
$next = AlarmArmingSchedule::upcoming($calendar, new DateTimeImmutable('2026-12-13 22:30:15', $zone));
assertArmingSchedule(
    count($next) === 10 && array_slice(array_column($next, 'Name'), 0, 3) === ['Weekday', 'Second', 'Night'],
    'Preview must skip the current minute and disabled plans, cross week boundaries and preserve ties.'
);
assertArmingSchedule(
    $next[0]['At']->format('Y-m-d H:i') === '2026-12-14 07:15' && $next[2]['At']->format('Y-m-d H:i') === '2026-12-20 22:30',
    'Preview uses local scheduled times.'
);
$dst = AlarmArmingSchedule::schedules('[{"Sunday":true,"Time":"02:30"}]');
$spring = AlarmArmingSchedule::upcoming($dst, new DateTimeImmutable('2026-03-29 01:59', $zone));
assertArmingSchedule($spring[0]['At']->format('Y-m-d H:i') === '2026-04-05 02:30', 'Never invent a trigger in the missing spring hour.');
$autumn = AlarmArmingSchedule::upcoming($dst, new DateTimeImmutable('2026-10-25 01:59', $zone));
assertArmingSchedule(
    $autumn[0]['At']->format('H:i P') === '02:30 +02:00' && $autumn[1]['At']->format('H:i P') === '02:30 +01:00',
    'The repeated autumn hour must retain both actual calendar times.'
);
assertArmingSchedule(AlarmArmingSchedule::upcoming([], new DateTimeImmutable()) === [], 'No schedules means no dates.');

$schedules = AlarmArmingSchedule::schedules(json_encode([
    [
        'Enabled' => true, 'Name' => ' Workday away ',
        'Monday'  => true, 'Tuesday' => true, 'Wednesday' => true, 'Thursday' => true,
        'Friday'  => true, 'Saturday' => false, 'Sunday' => false,
        'Time'    => ' 08:15 ', 'Mode' => 'AWAY', 'BypassActiveSensors' => true
    ],
    [
        'Enabled' => false, 'Name' => '',
        'Monday'  => true, 'Tuesday' => false, 'Wednesday' => false, 'Thursday' => false,
        'Friday'  => false, 'Saturday' => false, 'Sunday' => false,
        'Time'    => '22:00', 'Mode' => 'night'
    ]
], JSON_THROW_ON_ERROR));

assertArmingSchedule($schedules[0]['Name'] === 'Workday away', 'Schedule names must be trimmed.');
assertArmingSchedule($schedules[0]['Mode'] === 'away', 'Schedule modes must be normalized.');
assertArmingSchedule($schedules[0]['BypassActiveSensors'] === true, 'Opted-in schedules must retain their active-sensor policy.');
assertArmingSchedule($schedules[1]['BypassActiveSensors'] === false, 'Existing schedules must remain strict by default.');
assertArmingSchedule($schedules[1]['Name'] === 'Schedule 2', 'Empty schedule names need a stable fallback.');
assertArmingSchedule(count(AlarmArmingSchedule::due($schedules, 1, '08:15')) === 1, 'Configured schedules must become due.');
assertArmingSchedule(AlarmArmingSchedule::due($schedules, 6, '08:15') === [], 'Unconfigured weekdays must not become due.');
assertArmingSchedule(AlarmArmingSchedule::due($schedules, 1, '22:00') === [], 'Disabled schedules must never become due.');

$firstKey = AlarmArmingSchedule::executionKey($schedules[0], '2026-08-24 08:15');
$secondKey = AlarmArmingSchedule::executionKey($schedules[0], '2026-08-24 08:15');
$nextMinuteKey = AlarmArmingSchedule::executionKey($schedules[0], '2026-08-24 08:16');
assertArmingSchedule($firstKey === $secondKey, 'Execution keys must be stable for the same local minute.');
assertArmingSchedule($firstKey !== $nextMinuteKey, 'Execution keys must change for another minute.');
assertArmingSchedule(
    AlarmArmingSchedule::executionKey($schedules[1], '2026-08-24 22:00')
        === hash('sha256', json_encode(array_diff_key($schedules[1], ['BypassActiveSensors' => true]), JSON_THROW_ON_ERROR)) . ':2026-08-24 22:00',
    'Existing strict schedules must retain their pre-upgrade execution keys.'
);

foreach ([
    '[{"Enabled":true,"Monday":true,"Time":"24:00","Mode":"away"}]',
    '[{"Enabled":true,"Monday":true,"Time":"08:00","Mode":"invalid"}]',
    '[{"Enabled":true,"Monday":true,"Time":"08:00","Mode":"away","BypassActiveSensors":"true"}]',
    '[{"Enabled":true,"Time":"08:00","Mode":"away"}]'
] as $invalidConfiguration) {
    try {
        AlarmArmingSchedule::schedules($invalidConfiguration);
        throw new RuntimeException('Invalid schedule configuration must be rejected.');
    } catch (UnexpectedValueException) {
    }
}

$form = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/form.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$scheduleList = null;
foreach ($form['elements'] ?? [] as $element) {
    foreach ($element['items'] ?? [] as $item) {
        if (($item['name'] ?? null) === 'AutomaticArmingSchedules') {
            $scheduleList = $item;
        }
    }
}
assertArmingSchedule(
    is_array($scheduleList) && ($scheduleList['type'] ?? null) === 'List',
    'Automatic arming schedules must be configurable as a list.'
);
$columnNames = array_column($scheduleList['columns'] ?? [], 'name');
foreach (['Enabled', 'Name', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'Time', 'Mode', 'BypassActiveSensors'] as $columnName) {
    assertArmingSchedule(in_array($columnName, $columnNames, true), sprintf('Schedule column %s is missing.', $columnName));
}

$moduleSource = (string) file_get_contents(dirname(__DIR__) . '/OpenHomeAlarm/module.php');
assertArmingSchedule(
    str_contains($moduleSource, "'OHA_CheckAutomaticArming(\$_IPS[\\'TARGET\\']);'"),
    'The automatic arming timer must use the generated public Symcon wrapper.'
);
assertArmingSchedule(
    str_contains($moduleSource, 'public function CheckAutomaticArming(): void'),
    'The automatic arming timer callback must remain public.'
);

fwrite(STDOUT, "OpenHomeAlarm automatic arming schedule checks passed.\n");
