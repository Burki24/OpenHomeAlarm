<?php

declare(strict_types=1);

require_once (getenv('SYMCON_MODULE_CI_ROOT') ?: dirname(__DIR__, 2) . '/Symcon_ModuleCI') . '/php-tests/scripts/VisuToolkitCheck.php';
VisuToolkitCheck::colors(dirname(__DIR__));

const IM_CHANGESTATUS = 10505;
const IM_CHANGESETTINGS = 10506;

function IPS_InstanceExists(int $id): bool
{
    return in_array($id, [51001, 51003], true);
}

function IPS_GetProperty(int $id, string $key): int
{
    return $id === 51001 && $key === 'Visualization' ? 51003 : 0;
}

function IPS_GetInstance(int $id): array
{
    if ($id === 51003) {
        return ['ModuleInfo' => ['ModuleID' => '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}'], 'InstanceStatus' => 102];
    }
    return ['ModuleInfo' => ['ModuleID' => '{C0B877FD-7401-CC8A-068A-14DD88B619F5}'], 'InstanceStatus' => 102];
}

function WWXVT_GetColors(int $id): string
{
    return json_encode($GLOBALS['alarmPalette'] ?? ['version' => 1, 'roles' => ['error' => $GLOBALS['coreError'], 'warning' => '#FFFF00']], JSON_THROW_ON_ERROR);
}

function IPS_GetInstanceListByModuleID(string $moduleID): array
{
    return $moduleID === '{C0B877FD-7401-CC8A-068A-14DD88B619F5}' ? [51001] : [];
}

final class AlarmColorProbe extends OpenHomeAlarm
{
    public int $InstanceID = 51002;
    public array $refs = [];

    protected function LoadConfigurationForm(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../OpenHomeAlarm/form.json'), true, 128, JSON_THROW_ON_ERROR);
    }

    protected function MaintainVariable(string $ident, string $name, int $type, array $presentation, int $position, bool $keep): bool
    {
        throw new RuntimeException('Keep the existing IPSView variable.');
    }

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

$alarmPalette = [
    'version' => 1,
    'roles'   => ['ok' => '#148238', 'info' => '#148238', 'warning' => '#FFCC00', 'error' => '#E23010', 'neutral' => '#747577', 'event' => '#E58721', 'task' => '#012345'],
    'palette' => ['violet' => '#8432BB']
];
$dashboard = new AlarmColorProbe();
$dashboard->Create();
$dashboard->TestSetAttributeString('IPSViewHTMLVariableIDs', '{"IPSViewAlarm":"2003"}');
$dashboard->TestSetPropertyInteger('EnableIPSView', 1);
$dashboard->TestSetPropertyInteger('IPSViewStyleSource', OpenHomeAlarm::IPSVIEW_STYLE_SOURCE_CUSTOM);
$dashboard->TestSetPropertyInteger('VisualizationThemeUseCustomColors', 1);
$dashboard->TestSetPropertyInteger('VisualizationThemeDangerColor', 0x712345);
$dashboard->TestSetPropertyInteger('IPSViewStyleCriticalColor', 0xAB1234);
$dashboard->ApplyChanges();
$field = static function (string $name) use ($dashboard, $findExternalFormElement): array
{
    $form = json_decode($dashboard->GetConfigurationForm(), true, 128, JSON_THROW_ON_ERROR);
    return $findExternalFormElement($form['elements'], $name) ?? throw new RuntimeException('Missing designer field ' . $name);
};
$renderIPS = static fn (): string => (new ReflectionMethod($dashboard, 'RenderVisualizationHTML'))->invoke($dashboard, true);
$postState = static function (array $request) use ($dashboard): array
{
    $server = $_SERVER;
    $post = $_POST;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $request + ['action' => 'GetState', 'token' => (new ReflectionMethod($dashboard, 'IPSViewToken'))->invoke($dashboard)];
    ob_start();
    try {
        (new ReflectionMethod($dashboard, 'ProcessHookData'))->invoke($dashboard);
        return json_decode(ob_get_contents(), true, 64, JSON_THROW_ON_ERROR);
    } finally {
        ob_end_clean();
        $_SERVER = $server;
        $_POST = $post;
    }
};
VisuToolkitCheck::form(json_decode($dashboard->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR)['elements'], 51001);
foreach (['VisuToolkitDesignSelection', 'IPSViewVisuToolkitDesignSelection'] as $name) {
    assertControlApi(array_column($field($name)['options'][2]['value'], 'value') === [51001, true], 'Each designer must offer the available core.');
}
$localTile = $dashboard->GetVisualizationTile();
$localIPS = $renderIPS();
$dashboard->TestSetPropertyInteger('VisuToolkitColorSource', 51001);
$dashboard->ApplyChanges();
assertControlApi(!str_contains($renderIPS(), '--visu-toolkit-ok:') && str_contains($dashboard->GetVisualizationTile(), '--visu-toolkit-ok:#148238'), 'Tile selection must not affect IPSView.');
$dashboard->TestSetPropertyInteger('IPSViewVisuToolkitColorSource', 51001);
$dashboard->ApplyChanges();
$bound = $alarmPalette['roles'] + $alarmPalette['palette'];
unset($bound['task']);
foreach ([$dashboard->GetVisualizationTile(), $renderIPS()] as $html) {
    foreach ($bound as $key => $color) {
        assertControlApi(str_contains($html, '--visu-toolkit-' . $key . ':' . $color), 'Missing automatic color ' . $key);
    }
    assertControlApi(!str_contains($html, '--visu-toolkit-task:'), 'Do not bind unrelated roles.');
}
foreach (['TileDesignerGuide', 'IPSViewDesignerGuide'] as $guide) {
    $legend = implode(' ', array_column($field($guide)['items'], 'caption'));
    assertControlApi(substr_count($legend, ' · #') === 7 && str_contains($legend, '#747577') && str_contains($legend, '#148238'), 'Both legends must describe every effective color.');
}
assertControlApi(!$field('VisualizationThemeDangerColor')['enabled'] && !$field('IPSViewStyleCriticalColor')['enabled'], 'Lock both inherited alarm colors.');
assertControlApi(($field('VisualizationThemeTextColor')['enabled'] ?? true), 'Leave local text editable.');
$alarmPalette['design'] = ['accentColor' => '#00CDAB', 'onAccentColor' => '#FFFFFF', 'defaultCardColor' => '#FFFFFF', 'onDefaultCardColor' => '#000000'];
$dashboard->TestSetPropertyInteger('VisuToolkitUseDesign', 1);
$dashboard->TestSetPropertyInteger('IPSViewVisuToolkitUseDesign', 1);
$dashboard->ApplyChanges();
assertControlApi(str_contains($dashboard->GetVisualizationTile(), '--visu-toolkit-design-accent:#00CDAB;'), 'Use the design accent for active controls.');
assertControlApi(str_contains($renderIPS(), '--visu-toolkit-selection-text:#FFFFFF;'), 'Keep the original foreground by default.');
$dashboard->TestSetPropertyInteger('IPSViewAutoSelectionContrast', 1);
$dashboard->ApplyChanges();
assertControlApi(str_contains($renderIPS(), '--visu-toolkit-selection-text:#000000;'), 'Correct IPSView text on turquoise.');
assertControlApi(str_contains($dashboard->GetVisualizationTile(), '--visu-toolkit-on-accent:#FFFFFF;'), 'Leave tile contrast independent.');
$dashboard->TestSetPropertyInteger('VisuToolkitUseDesign', 0);
$dashboard->TestSetPropertyInteger('IPSViewVisuToolkitUseDesign', 0);
$dashboard->ApplyChanges();
assertControlApi(!isset($postState([])['PaletteStyle']), 'Keep the state response unchanged for old clients.');
$denied = $postState(['paletteVersion' => '', 'token' => 'invalid']);
assertControlApi(http_response_code() === 403 && array_keys($denied) === ['Error'], 'Reject unauthorized palette requests.');
$initial = $postState(['paletteVersion' => '']);
assertControlApi(str_contains($initial['PaletteStyle'], '--visu-toolkit-error:#E23010'), 'Return the authenticated style.');
assertControlApi(!isset($postState(['paletteVersion' => $initial['PaletteVersion']])['PaletteStyle']), 'Do not resend unchanged styles.');
assertControlApi($dashboard->Arm('away', 0), 'Arm the test dashboard before changing the palette.');
assertControlApi(!$field('VisuToolkitDesignSelection')['enabled'] && !$field('IPSViewVisuToolkitDesignSelection')['enabled'], 'Lock both source selectors while armed.');
assertControlApi(!$field('TileAutoSelectionContrast')['enabled'] && !$field('IPSViewAutoSelectionContrast')['enabled'], 'Lock both contrast switches while armed.');
$dashboard->TestClearWrittenValues();
$activeTimers = $dashboard->TestTimers();
$alarmPalette['roles']['error'] = 'invalid';
$dashboard->MessageSink(time(), 51001, IM_CHANGESETTINGS, []);
$partial = $postState(['paletteVersion' => $initial['PaletteVersion']]);
assertControlApi(!str_contains($partial['PaletteStyle'], '--visu-toolkit-error:') && str_contains($partial['PaletteStyle'], '--visu-toolkit-ok:'), 'Clear only the missing color.');
assertControlApi($partial['State']['Name'] === 'armed' && $dashboard->TestTimers() === $activeTimers && $dashboard->TestWrittenValues() === [], 'Live palette updates preserve active alarm state, outputs and timers.');
$dashboard->Disarm();
assertControlApi(($field('VisuToolkitDesignSelection')['enabled'] ?? true) && ($field('IPSViewVisuToolkitDesignSelection')['enabled'] ?? true), 'Restore selectors when disarmed.');
assertControlApi(($field('VisualizationThemeDangerColor')['enabled'] ?? true) && ($field('IPSViewStyleCriticalColor')['enabled'] ?? true), 'Unlock missing colors.');
$dashboard->TestSetPropertyInteger('IPSViewStyleSource', OpenHomeAlarm::IPSVIEW_STYLE_SOURCE_PRESET_DARK);
$dashboard->ApplyChanges();
assertControlApi(!str_contains($renderIPS(), '--visu-toolkit-ok:'), 'Protect IPSView presets.');
$dashboard->TestSetPropertyInteger('IPSViewStyleSource', OpenHomeAlarm::IPSVIEW_STYLE_SOURCE_CUSTOM);
$dashboard->TestSetPropertyInteger('VisuToolkitColorSource', 0);
$dashboard->TestSetPropertyInteger('IPSViewVisuToolkitColorSource', 0);
$dashboard->ApplyChanges();
assertControlApi($dashboard->refs === [] && !str_contains($dashboard->GetVisualizationTile(), '--visu-toolkit-ok:'), 'Release the shared source.');
foreach ([[$localTile, $dashboard->GetVisualizationTile(), '#712345'], [$localIPS, $renderIPS(), '#AB1234']] as [$original, $restored, $hex]) {
    assertControlApi(str_contains(strtoupper($original), $hex) && str_contains(strtoupper($restored), $hex), 'Recover saved local color ' . $hex);
}
