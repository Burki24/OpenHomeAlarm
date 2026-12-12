<?php

declare(strict_types=1);

require_once __DIR__ . '/alarm-actions.php';

function IPS_IsAdministrator(): bool
{
    return $GLOBALS['commissioningAdmin'] ?? true;
}

function testField(OpenHomeAlarm $instance, string $name): mixed
{
    foreach (array_reverse($instance->TestFormUpdates()) as $update) {
        if ($update['field'] === $name) {
            return $update['parameter'] === 'values'
                ? json_decode($update['value'], true, 512, JSON_THROW_ON_ERROR)
                : $update['value'];
        }
    }

    throw new RuntimeException('Missing form update for ' . $name);
}

function rejectCommissioning(callable $run): void
{
    try {
        $run();
    } catch (RuntimeException | InvalidArgumentException $expected) {
        return;
    }
    throw new RuntimeException('Unsafe commissioning request was accepted.');
}

$testValues = [4001 => false, 4002 => false];
$testActions = $testPushNotifications = [];
$panel = new TestablePushoverOpenHomeAlarm();
$panel->Create();
$panel->ApplyChanges();
$form = json_decode($panel->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(findAlarmActionFormField($form['actions'], 'Commissioning') !== null, 'Missing commissioning panel.');
$panel->RequestAction('TestSymconPush', true);
assertAlarmAction(!$testPushNotifications && str_contains(testField($panel, 'PushTestResult'), 'tile'), 'Missing tile must be explained.');
$panel->TestSetPropertyInteger('PushNotificationMode', 2);
$panel->TestSetPropertyInteger('PushNotificationDelaySeconds', 15);
$panel->TestSetPropertyInteger('PushNotificationTileID', 12345);
$panel->ApplyChanges();
$before = [$panel->GetEventHistory(), $panel->TestTimers(), $panel->TestAttributes()];
$commissioningAdmin = false;
rejectCommissioning(fn () => $panel->RequestAction('TestSymconPush', true));
$commissioningAdmin = true;
rejectCommissioning(fn () => $panel->RequestAction('TestSymconPush', 12345));
$panel->RequestAction('TestSymconPush', true);
assertAlarmAction(
    count($testPushNotifications) === 1 && $testPushNotifications[0]['tileID'] === 12345
    && $testPushNotifications[0]['sound'] !== 'siren' && str_contains($testPushNotifications[0]['title'], 'test')
    && $before === [$panel->GetEventHistory(), $panel->TestTimers(), $panel->TestAttributes()],
    'A test push must be immediate, marked and independent from the alarm cycle.'
);

$testPushNotifications = [];
$panel->TestSetPropertyString('Partitions', json_encode([
    ['ID' => 'main', 'Name' => 'Main'],
    ['ID' => 'house', 'Name' => 'House', 'SilentByDefault' => true]
], JSON_THROW_ON_ERROR));
$panel->TestSetPropertyString('Sensors', json_encode([
    ['PartitionID' => 'house'] + alarmActionSensor(4001, false),
    alarmActionSensor(4002, false),
    ['PartitionID' => 'house'] + alarmActionSensor(4999, false)
], JSON_THROW_ON_ERROR));
$panel->ApplyChanges();
$walk = json_encode(['house', 5, false], JSON_THROW_ON_ERROR);
$panel->RequestAction('StartWalkTest', $walk);
$rows = testField($panel, 'WalkTestRows');
assertAlarmAction(count($rows) === 2 && $rows[0]['Area'] === 'House' && $rows[1]['Result'] === 'Unavailable', 'Only sensors in the selected area belong to the walk test.');
rejectCommissioning(fn () => $panel->RequestAction('StartWalkTest', $walk));
$panel->ProcessWalkTest();
$panel->MessageSink(time(), 4002, VM_UPDATE, [true, true, false]);
assertAlarmAction(testField($panel, 'WalkTestRows')[0]['Result'] === 'Pending', 'Other areas must not advance the test.');
// A short pulse can already have returned to normal before Symcon delivers the first update.
$panel->MessageSink(17, 4001, VM_UPDATE, [true, true, false]);
assertAlarmAction(testField($panel, 'WalkTestRows')[0]['Result'] === 'Waiting for reset', 'A trigger alone must not qualify.');
$panel->MessageSink(18, 4001, VM_UPDATE, [false, true, true]);
$live = json_decode($panel->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction(findAlarmActionFormField($live['actions'], 'WalkTestRows')['values'][0]['Result'] === 'Passed', 'Reopening must show the live result.');
$panel->RequestAction('StopWalkTest', true);
$report = json_decode($panel->ExportWalkTest(), true, 512, JSON_THROW_ON_ERROR);
assertAlarmAction($report['Status'] === 'stopped' && $report['Passed'] === 1 && count($report['Sensors']) === 2
    && !str_contains($panel->ExportWalkTest(), 'TriggerValue') && !$testActions && !$testPushNotifications
    && $panel->TestTimers()['WalkTest']['interval'] === 0, 'Manual stop freezes a private report and stops the timer.');

$panel->TestSetPropertyInteger('AlarmDurationSeconds', 30);
$panel->TestSetPropertyString('PushoverApplicationToken', str_repeat('T', 30));
$panel->TestSetPropertyString('PushoverUserKey', str_repeat('U', 30));
$panel->TestSetPropertyInteger('PushoverNotificationMode', 1);
$panel->TestSetPropertyString('AlarmEscalationSteps', json_encode([
    ['Name' => 'Outside', 'Action' => $alarmAction, 'DelaySeconds' => 12, 'SignalGenerator' => true, 'ResetMode' => 1],
    ['Name' => 'Inside', 'Action' => $alarmAction, 'DelaySeconds' => 4, 'ResetMode' => 2, 'ResetAction' => $countdownEndAction, 'ApplyNight' => false],
    ['Name' => 'Disabled output', 'Action' => $alarmAction, 'Enabled' => false],
    ['Name' => 'Late', 'Action' => $alarmAction, 'DelaySeconds' => 35],
    ['Name' => 'Quiet', 'Action' => $alarmAction, 'ApplicableTo' => 'silent']
], JSON_THROW_ON_ERROR));
$panel->ApplyChanges();
$simulate = static function (string $area, string $source, string $response) use ($panel): array
{
    $panel->RequestAction('SimulateEscalation', json_encode([$area, $source, $response], JSON_THROW_ON_ERROR));

    return testField($panel, 'SimulationRows');
};
$before = [$panel->GetEventHistory(), $panel->TestTimers(), $panel->TestAttributes(), $panel->TestWrittenValues()];
$rows = $simulate('house', 'away', 'normal');
assertAlarmAction(
    array_slice(array_column($rows, 'Name'), 0, 6) === ['Pushover notification', 'Inside', 'Outside', 'Symcon push notification', 'Outside', 'Inside']
    && array_slice(array_column($rows, 'Time'), 0, 6) === ['00:00', '00:04', '00:12', '00:15', '00:30', '00:30'],
    'An escalation preview must sort notifications and actions by time and reverse the resets.'
);
assertAlarmAction($rows[4]['Result'] === 'Automatic Boolean reset' && $rows[5]['Result'] === 'Custom reset', 'Both reset types must be visible.');
$notes = array_column($rows, 'Result', 'Name');
assertAlarmAction($notes['Disabled output'] === 'Disabled' && $notes['Late'] === 'At or after alarm timeout'
    && $notes['Quiet'] === 'Different alarm response', 'Excluded actions must explain why.');
$notes = array_column($simulate('house', 'night', 'default'), 'Result', 'Name');
assertAlarmAction($notes['Outside'] === 'No signal generators for silent alarms' && $notes['Inside'] === 'Different trigger category'
    && $notes['Quiet'] === 'Scheduled', 'The area default and source matrix must take effect.');
$notes = array_column($simulate('main', 'always_active', 'silent'), 'Result', 'Name');
assertAlarmAction($notes['Outside'] === 'Automatic Boolean reset' && $notes['Quiet'] === 'Different alarm response', '24/7 overrides silent mode.');
rejectCommissioning(fn () => $simulate('missing', 'away', 'normal'));
rejectCommissioning(fn () => $simulate('main', 'invalid', 'normal'));
$commissioningAdmin = false;
rejectCommissioning(fn () => $simulate('house', 'home', 'normal'));
rejectCommissioning(fn () => $panel->ExportWalkTest());
rejectCommissioning(fn () => $panel->RequestAction('StartWalkTest', $walk));
$commissioningAdmin = true;
assertAlarmAction(
    !$testActions && !$testPushNotifications && !$panel->TestPushoverRequests()
    && $before === [$panel->GetEventHistory(), $panel->TestTimers(), $panel->TestAttributes(), $panel->TestWrittenValues()],
    'Simulation must never dispatch actions or change live state.'
);

$panel->TestSetPropertyInteger('AlarmDurationSeconds', 0);
$panel->TestSetPropertyInteger('PushoverPriority', 2);
$panel->TestSetPropertyString('PushNotificationApplicableTo', 'silent');
$rows = $simulate('main', 'home', 'normal');
assertAlarmAction(
    in_array('On reset', array_column($rows, 'Time'), true)
    && in_array('Cancel emergency retries', array_column($rows, 'Result'), true)
    && array_column($rows, 'Result', 'Name')['Symcon push notification'] === 'Different alarm response',
    'No timeout means manual reset. Notification routing remains independent.'
);
$panel->TestSetPropertyString('AlarmEscalationSteps', json_encode([['Name' => 'Broken', 'SignalGenerator' => true, 'Action' => $alarmAction]], JSON_THROW_ON_ERROR));
assertAlarmAction(
    $simulate('main', 'home', 'normal') === [] && str_contains(testField($panel, 'SimulationStatus'), 'Broken'),
    'Invalid settings must replace the old preview with a concrete diagnostic.'
);

$panel = new TestablePushoverOpenHomeAlarm();
$panel->Create();
$panel->TestSetPropertyInteger('PushNotificationMode', 1);
$panel->TestSetPropertyInteger('PushNotificationTileID', 12345);
$panel->TestSetPropertyString('Sensors', json_encode([alarmActionSensor(4001, false)], JSON_THROW_ON_ERROR));
$testValues[4001] = true;
$panel->ApplyChanges();
$rejectTestNotification = true;
$panel->RequestAction('TestSymconPush', true);
assertAlarmAction(str_contains(testField($panel, 'PushTestResult'), 'could not send'), 'Push rejection must be visible.');
$rejectTestNotification = false;
$withPush = json_encode(['main', 1, true], JSON_THROW_ON_ERROR);
foreach (['', '[]', '["main",0,false]', '["main",61,false]', '["main",1,"false"]', '["unknown",1,true]'] as $invalid) {
    rejectCommissioning(fn () => $panel->RequestAction('StartWalkTest', $invalid));
}
$panel->RequestAction('StartWalkTest', $withPush);
$panel->MessageSink(20, 4001, VM_UPDATE, [true, false, true]);
$testValues[4001] = false;
$panel->MessageSink(21, 4001, VM_UPDATE, [false, true, true]);
$panel->ProcessWalkTest();
assertAlarmAction(testField($panel, 'WalkTestRows')[0]['Result'] === 'Pending' && !$testPushNotifications, 'An already active sensor must first return to normal.');
foreach ([true, false, true, false] as $i => $value) {
    $testValues[4001] = $value;
    $panel->MessageSink(22 + $i, 4001, VM_UPDATE, [$value, true, !$value]);
    $panel->ProcessWalkTest();
}
assertAlarmAction(count($testPushNotifications) === 1 && str_contains($testPushNotifications[0]['message'], 'Test 4001')
    && $testPushNotifications[0]['sound'] === 'digital' && !$testActions, 'An opted-in walk test sends one confirmation per sensor.');
$pending = json_decode($panel->TestAttributes()['WalkTest'], true, 512, JSON_THROW_ON_ERROR);
$pending['Deadline'] = time() - 1;
$panel->TestSetAttributeString('WalkTest', json_encode($pending, JSON_THROW_ON_ERROR));
$panel->ProcessWalkTest();
$panel->ProcessWalkTest();
assertAlarmAction(json_decode($panel->ExportWalkTest(), true)['Status'] === 'finished'
    && $panel->TestTimers()['WalkTest']['interval'] === 0, 'Deadline closes the test exactly once.');

$testPushNotifications = [];
$panel->RequestAction('StartWalkTest', $withPush);
$panel->MessageSink(31, 4001, VM_UPDATE, [true, true, false]);
$panel->MessageSink(32, 0, IPS_KERNELSTARTED, []);
$panel->ProcessWalkTest();
assertAlarmAction(
    json_decode($panel->ExportWalkTest(), true)['Status'] === 'interrupted' && !$testPushNotifications,
    'Kernel start must discard queued walk confirmations.'
);
$panel->RequestAction('StartWalkTest', $withPush);
$panel->ApplyChanges();
assertAlarmAction(json_decode($panel->ExportWalkTest(), true)['Status'] === 'interrupted', 'Reconfiguration interrupts the test.');
$panel->RequestAction('StartWalkTest', $withPush);
$panel->RequestAction('SetMaintenancePaused', true);
assertAlarmAction(json_decode($panel->ExportWalkTest(), true)['Status'] === 'interrupted', 'Maintenance must stop the walk test.');
rejectCommissioning(fn () => $panel->RequestAction('StartWalkTest', $withPush));
$panel->RequestAction('SetMaintenancePaused', false);
$panel->RequestAction('StartWalkTest', $withPush);
assertAlarmAction(
    $panel->ArmAway(0) && json_decode($panel->ExportWalkTest(), true)['Status'] === 'interrupted',
    'Arming must take precedence over a walk test.'
);
rejectCommissioning(fn () => $panel->RequestAction('StartWalkTest', $withPush));
$panel->Disarm();

$panel->TestSetPropertyString('Sensors', json_encode([
    alarmActionSensor(4001, false),
    alarmActionSensor(4002, false),
    ['AlwaysActive' => true, 'ArmAway' => false, 'Name' => 'Emergency'] + alarmActionSensor(4002, false)
], JSON_THROW_ON_ERROR));
$panel->ApplyChanges();
$panel->RequestAction('StartWalkTest', $withPush);
assertAlarmAction(count(testField($panel, 'WalkTestRows')) === 1, 'Exclude any input shared with a 24/7 role.');
$panel->MessageSink(41, 4001, VM_UPDATE, [true, true, false]);
$testValues[4002] = true;
$panel->MessageSink(42, 4002, VM_UPDATE, [true, true, false]);
$panel->ProcessWalkTest();
assertAlarmAction(
    json_decode($panel->ExportWalkTest(), true)['Status'] === 'interrupted'
    && count($testPushNotifications) === 1 && $testPushNotifications[0]['sound'] === 'siren',
    'A real 24/7 alarm retains its original action path and supersedes queued confirmations.'
);

$testActions = $testPushNotifications = [];
$testVariables[4010] = ['VariableType' => 1, 'VariableProfile' => '', 'VariableCustomProfile' => ''];
$testValues = [4001 => false, 4002 => false, 4010 => 0];
$shared = new TestablePushoverOpenHomeAlarm();
$shared->Create();
$shared->TestSetPropertyString('Partitions', json_encode([['ID' => 'main'], ['ID' => 'house']], JSON_THROW_ON_ERROR));
$shared->TestSetPropertyString('Sensors', json_encode([
    ['Partition_house' => true, 'Partition_main' => true, 'TriggerCondition' => 'not_equals', 'TriggerValue' => '0'] + alarmActionSensor(4010, false),
    ['PartitionID' => 'house'] + alarmActionSensor(4001, false),
    ['Enabled' => false] + alarmActionSensor(4002, false)
], JSON_THROW_ON_ERROR));
$shared->TestSetPropertyString('FaultInputs', json_encode([
    ['VariableID' => 4001, 'TriggerAlarm' => true, 'TriggerValue' => 'true']
], JSON_THROW_ON_ERROR));
$shared->ApplyChanges();
rejectCommissioning(fn () => $shared->ExportWalkTest());
rejectCommissioning(fn () => $shared->RequestAction('StartWalkTest', $withPush));
$shared->RequestAction('StartWalkTest', '["main",10,false]');
$rows = testField($shared, 'WalkTestRows');
assertAlarmAction(
    count($rows) === 2 && $rows[0]['Area'] !== $rows[1]['Area']
    && array_unique(array_column($rows, 'Name')) === ['Test 4010'],
    'All areas includes both enabled assignments but no disabled or shared alarm fault input.'
);
$shared->MessageSink(51, 4010, VM_UPDATE, [2, true, 0]);
$shared->MessageSink(52, 4010, VM_UPDATE, [0, true, 2]);
assertAlarmAction(json_decode($shared->ExportWalkTest(), true)['Passed'] === 2, 'The same raw value rule applies in both areas.');
$shared->MessageSink(53, 4010, OM_UNREGISTER, []);
assertAlarmAction(
    json_decode($shared->ExportWalkTest(), true)['Passed'] === 0 && !$testPushNotifications && !$testActions,
    'An unavailable variable invalidates the previous result without sending a test notification.'
);
$shared->RequestAction('StopWalkTest', true);

fwrite(STDOUT, "OpenHomeAlarm commissioning checks passed.\n");

