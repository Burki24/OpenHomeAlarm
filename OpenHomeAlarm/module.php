<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/helper/VisuToolkitHelper.php';

use Burki24\OpenHomeAlarm\AlarmActionExecutor;
use Burki24\OpenHomeAlarm\AlarmArmingSchedule;
use Burki24\OpenHomeAlarm\AlarmCodeProtection;
use Burki24\OpenHomeAlarm\AlarmConfigurationBackup;
use Burki24\OpenHomeAlarm\AlarmConfigurationNormalizer;
use Burki24\OpenHomeAlarm\AlarmControlStateAdapter;
use Burki24\OpenHomeAlarm\AlarmDiagnostics;
use Burki24\OpenHomeAlarm\AlarmDiagnosticsExporter;
use Burki24\OpenHomeAlarm\AlarmDisarmUserRegistry;
use Burki24\OpenHomeAlarm\AlarmEscalationConfigurationException;
use Burki24\OpenHomeAlarm\AlarmEscalationPlan;
use Burki24\OpenHomeAlarm\AlarmEscalationSimulation;
use Burki24\OpenHomeAlarm\AlarmEventHistory;
use Burki24\OpenHomeAlarm\AlarmEventHistoryExporter;
use Burki24\OpenHomeAlarm\AlarmExternalEvent;
use Burki24\OpenHomeAlarm\AlarmFaultMonitor;
use Burki24\OpenHomeAlarm\AlarmPartitionAlarmRegistry;
use Burki24\OpenHomeAlarm\AlarmPartitionAssignmentException;
use Burki24\OpenHomeAlarm\AlarmPartitionConfigurationException;
use Burki24\OpenHomeAlarm\AlarmPartitionRegistry;
use Burki24\OpenHomeAlarm\AlarmPartitionRuntime;
use Burki24\OpenHomeAlarm\AlarmSensorMonitor;
use Burki24\OpenHomeAlarm\AlarmStateMachine;
use Burki24\OpenHomeAlarm\AlarmTimerSchedule;
use Burki24\OpenHomeAlarm\AlarmTriggerValue;
use Burki24\OpenHomeAlarm\AlarmVisualizationAdapter;
use Burki24\OpenHomeAlarm\AlarmWalkTest;
use Burki24\SymconModuleHelper\VariableSearchHelper;

require_once __DIR__ . '/../libs/AlarmCodeProtection.php';
require_once __DIR__ . '/../libs/AlarmCommissioningChecks.php';
require_once __DIR__ . '/../libs/AlarmArmingSchedule.php';
require_once __DIR__ . '/../libs/AlarmConfigurationNormalizer.php';
require_once __DIR__ . '/../libs/AlarmConfigurationBackup.php';
require_once __DIR__ . '/../libs/AlarmControlStateAdapter.php';
require_once __DIR__ . '/../libs/AlarmDiagnostics.php';
require_once __DIR__ . '/../libs/AlarmDiagnosticsExporter.php';
require_once __DIR__ . '/../libs/AlarmDisarmUserRegistry.php';
require_once __DIR__ . '/../libs/AlarmEventHistory.php';
require_once __DIR__ . '/../libs/AlarmEventHistoryExporter.php';
require_once __DIR__ . '/../libs/AlarmExternalEvent.php';
require_once __DIR__ . '/../libs/AlarmEscalationPlan.php';
require_once __DIR__ . '/../libs/AlarmEscalationSimulation.php';
require_once __DIR__ . '/../libs/AlarmActionExecutor.php';
require_once __DIR__ . '/../libs/AlarmFaultMonitor.php';
require_once __DIR__ . '/../libs/AlarmPartitionRegistry.php';
require_once __DIR__ . '/../libs/AlarmPartitionAlarmRegistry.php';
require_once __DIR__ . '/../libs/AlarmPartitionRuntime.php';
require_once __DIR__ . '/../libs/AlarmSensorMonitor.php';
require_once __DIR__ . '/../libs/AlarmStateMachine.php';
require_once __DIR__ . '/../libs/AlarmTimerSchedule.php';
require_once __DIR__ . '/../libs/AlarmTriggerValue.php';
require_once __DIR__ . '/../libs/AlarmVisualizationAdapter.php';
require_once __DIR__ . '/../libs/AlarmWalkTest.php';
require_once __DIR__ . '/../libs/helper/ConfigurationFormHelper.php';
require_once __DIR__ . '/../libs/helper/DebugHelper.php';
require_once __DIR__ . '/../libs/helper/IPSViewHTMLPageHelper.php';
require_once __DIR__ . '/../libs/helper/IPSViewStyleConfigurationHelper.php';
require_once __DIR__ . '/../libs/helper/PersistentJsonCacheHelper.php';
require_once __DIR__ . '/../libs/helper/VariableSearchHelper.php';
require_once __DIR__ . '/../libs/helper/VariablePresentationHelper.php';
require_once __DIR__ . '/../libs/helper/VisualizationAssetHelper.php';
require_once __DIR__ . '/../libs/helper/VisualizationThemeConfigurationHelper.php';

/**
 * Provides the Symcon alarm controller, its public automation API and both visualizations.
 *
 * Persistent configuration is kept separate from restart-safe runtime state. Alarm decisions
 * remain in the PHP backend; the HTML-SDK tile and IPSView consume the same control snapshot.
 */
class OpenHomeAlarm extends IPSModuleStrict
{
    use \Burki24\SymconModuleHelper\VisuToolkitHelper;

    use \Burki24\OpenHomeAlarm\AlarmCommissioningChecks;
    use \Burki24\SymconModuleHelper\ConfigurationFormHelper;
    use \Burki24\SymconModuleHelper\DebugHelper;
    use \Burki24\SymconModuleHelper\IPSViewHTMLPageHelper;
    use \Burki24\SymconModuleHelper\IPSViewStyleConfigurationHelper {
        IPSViewCustomStyle as private LocalIPSViewCustomStyle;
    }
    use \Burki24\SymconModuleHelper\PersistentJsonCacheHelper;
    use \Burki24\SymconModuleHelper\VariablePresentationHelper;
    use \Burki24\SymconModuleHelper\VisualizationAssetHelper;
    use \Burki24\SymconModuleHelper\VisualizationThemeConfigurationHelper;

    protected const VISU_TOOLKIT_DESIGN_OUTPUTS = ['tile', 'ipsview'];
    protected const VISU_TOOLKIT_SELECTION_OUTPUTS = ['tile', 'ipsview'];
    protected const VISU_TOOLKIT_ROLES = ['info', 'ok', 'warning', 'error'];
    protected const VISU_TOOLKIT_IPSVIEW_ROLES = ['info', 'ok', 'warning', 'error'];
    protected const VISU_TOOLKIT_BINDINGS = [
        'ok'      => ['VisualizationThemeSuccessColor', 'IPSViewStylePositiveColor'],
        'warning' => ['VisualizationThemeWarningColor', 'IPSViewStyleWarningColor'],
        'error'   => ['VisualizationThemeDangerColor', 'IPSViewStyleCriticalColor'],
        'info'    => ['VisualizationThemeInformationColor', 'IPSViewStyleInformationColor'],
        'violet'  => ['VisualizationThemeAccentColor', 'IPSViewStyleAccentColor'],
        'neutral' => [],
        'event'   => []
    ];

    private const CONTROL_API_VERSION = 3;
    private const VISUALIZATION_ACTION_TRANSPORT = 'openhomealarm-visualization';
    private const VISUALIZATION_ACTION_TRANSPORT_VERSION = 1;
    private const STATUS_ACTIVE = 102;
    private const STATUS_MAINTENANCE_PAUSED = 104;
    private const STATUS_INVALID_PARTITIONS = 201;
    private const STATUS_INVALID_CONFIGURATION = 202;
    private const STATUS_INVALID_AUTOMATIC_ARMING = 203;
    private const STATUS_INVALID_ALARM_ACTIONS = 204;
    private const STATUS_INVALID_RUNTIME = 205;
    private const STATUS_INVALID_EXTERNAL_EVENT_API = 206;
    private const DEFAULT_PARTITIONS_JSON = '[{"Enabled":true,"ID":"main","Name":"Main area"}]';
    private const PUSHOVER_MESSAGES_URL = 'https://api.pushover.net/1/messages.json';
    private const PUSHOVER_RECEIPTS_URL = 'https://api.pushover.net/1/receipts';

    private const MODE_NONE = AlarmStateMachine::MODE_NONE;
    private const MODE_HOME = AlarmStateMachine::MODE_HOME;
    private const MODE_AWAY = AlarmStateMachine::MODE_AWAY;
    private const MODE_NIGHT = AlarmStateMachine::MODE_NIGHT;

    private const STATE_DISARMED = AlarmStateMachine::STATE_DISARMED;
    private const STATE_EXIT_DELAY = AlarmStateMachine::STATE_EXIT_DELAY;
    private const STATE_ARMED = AlarmStateMachine::STATE_ARMED;
    private const STATE_ENTRY_DELAY = AlarmStateMachine::STATE_ENTRY_DELAY;
    private const STATE_ALARM = AlarmStateMachine::STATE_ALARM;

    private const SENSOR_TYPE_OPENING = 0;
    private const SENSOR_TYPE_MOTION = 1;
    private const SENSOR_TYPE_GLASS_BREAK = 2;
    private const SENSOR_TYPE_SMOKE = 3;
    private const SENSOR_TYPE_WATER = 4;
    private const SENSOR_TYPE_PANIC = 5;
    private const SENSOR_TYPE_OTHER = 6;

    private const FAULT_TYPE_TAMPER = 0;
    private const FAULT_TYPE_POWER = 1;
    private const FAULT_TYPE_COMMUNICATION = 2;
    private const FAULT_TYPE_DEVICE = 3;
    private const FAULT_TYPE_OTHER = 4;

    private const EVENT_ARM_REJECTED = 'arm_rejected';
    private const EVENT_ARM_CANCELLED = 'arm_cancelled';
    private const EVENT_EXIT_DELAY_STARTED = 'exit_delay_started';
    private const EVENT_ARMED = 'armed';
    private const EVENT_ENTRY_DELAY_STARTED = 'entry_delay_started';
    private const EVENT_ALARM = 'alarm';
    private const EVENT_ALARM_RETRIGGERED = 'alarm_retriggered';
    private const EVENT_ALARM_OUTPUT_RESET = 'alarm_output_reset';
    private const EVENT_ALARM_REARMED = 'alarm_rearmed';
    private const EVENT_FALSE_ALARM_RESET = 'false_alarm_reset';
    private const EVENT_DISARMED = 'disarmed';
    private const EVENT_DISARM_CODE_REJECTED = 'disarm_code_rejected';
    private const EVENT_DISARM_CODE_LOCKED = 'disarm_code_locked';
    private const EVENT_SENSOR_BYPASSED = 'sensor_bypassed';
    private const EVENT_SENSOR_AUTO_BYPASSED = 'sensor_auto_bypassed';
    private const EVENT_SENSOR_AUTO_BYPASS_RESTORED = 'sensor_auto_bypass_restored';
    private const EVENT_SENSOR_BYPASS_REMOVED = 'sensor_bypass_removed';
    private const EVENT_SENSOR_BYPASSES_CLEARED = 'sensor_bypasses_cleared';
    private const EVENT_PASSAGE_GRANTED = 'passage_granted';
    private const EVENT_PASSAGE_STARTED = 'passage_started';
    private const EVENT_PASSAGE_COMPLETED = 'passage_completed';
    private const EVENT_PASSAGE_EXPIRED = 'passage_expired';
    private const EVENT_ALARM_MEMORY_CLEARED = 'alarm_memory_cleared';
    private const EVENT_FAULT_ACTIVATED = 'fault_activated';
    private const EVENT_FAULT_CLEARED = 'fault_cleared';
    private const EVENT_AUTOMATIC_ARMING_SUCCEEDED = 'automatic_arming_succeeded';
    private const EVENT_AUTOMATIC_ARMING_REJECTED = 'automatic_arming_rejected';
    private const EVENT_ALARM_ACTION_EXECUTED = 'alarm_action_executed';
    private const EVENT_ALARM_NOTIFICATION_SENT = 'alarm_notification_sent';
    private const EVENT_MAINTENANCE_PAUSED = 'maintenance_paused';
    private const EVENT_MAINTENANCE_RESUMED = 'maintenance_resumed';

    private const EVENT_HISTORY_LIMIT = 200;
    private const RECENT_EVENT_DISPLAY_LIMIT = 200;
    private const DEFAULT_DISARM_MAX_ATTEMPTS = 5;
    private const DEFAULT_DISARM_LOCKOUT_SECONDS = 60;
    private const MAX_DISARM_ATTEMPTS = 20;
    private const MAX_DISARM_LOCKOUT_SECONDS = 3600;
    private const MAX_PASSAGE_TIMEOUT_SECONDS = 3600;
    private const SENSOR_SEARCH_MAX_DEPTH = 100;
    private const SENSOR_SEARCH_MAX_OBJECTS = 100000;
    private const SENSOR_SEARCH_MAX_RESULTS = 10000;
    private const PASSAGE_PHASE_WAITING = 'waiting';
    private const PASSAGE_PHASE_TRIGGERED = 'triggered';

    private const VALID_SENSOR_TYPES = [
        self::SENSOR_TYPE_OPENING,
        self::SENSOR_TYPE_MOTION,
        self::SENSOR_TYPE_GLASS_BREAK,
        self::SENSOR_TYPE_SMOKE,
        self::SENSOR_TYPE_WATER,
        self::SENSOR_TYPE_PANIC,
        self::SENSOR_TYPE_OTHER
    ];

    private const VALID_FAULT_TYPES = [
        self::FAULT_TYPE_TAMPER,
        self::FAULT_TYPE_POWER,
        self::FAULT_TYPE_COMMUNICATION,
        self::FAULT_TYPE_DEVICE,
        self::FAULT_TYPE_OTHER
    ];

    private const PROPERTY_SENSORS = 'Sensors';
    private const PROPERTY_PARTITIONS = 'Partitions';
    private const PROPERTY_FAULT_INPUTS = 'FaultInputs';
    private const PROPERTY_EXIT_DELAY_SECONDS = 'ExitDelaySeconds';
    private const PROPERTY_ENTRY_DELAY_SECONDS = 'EntryDelaySeconds';
    private const PROPERTY_COUNTDOWN_START_ACTION = 'CountdownStartAction';
    private const PROPERTY_COUNTDOWN_ACTION = 'CountdownAction';
    private const PROPERTY_COUNTDOWN_END_ACTION = 'CountdownEndAction';
    private const PROPERTY_ALARM_DURATION_SECONDS = 'AlarmDurationSeconds';
    private const PROPERTY_AUTO_REARM_AFTER_ALARM = 'AutoRearmAfterAlarm';
    private const PROPERTY_ALARM_ESCALATION_STEPS = 'AlarmEscalationSteps';
    private const PROPERTY_PUSH_NOTIFICATION_MODE = 'PushNotificationMode';
    private const PROPERTY_PUSH_NOTIFICATION_APPLICABLE_TO = 'PushNotificationApplicableTo';
    private const PROPERTY_PUSH_NOTIFICATION_TILE_ID = 'PushNotificationTileID';
    private const PROPERTY_PUSH_NOTIFICATION_DELAY_SECONDS = 'PushNotificationDelaySeconds';
    private const PROPERTY_PUSHOVER_NOTIFICATION_MODE = 'PushoverNotificationMode';
    private const PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO = 'PushoverNotificationApplicableTo';
    private const PROPERTY_PUSHOVER_APPLICATION_TOKEN = 'PushoverApplicationToken';
    private const PROPERTY_PUSHOVER_USER_KEY = 'PushoverUserKey';
    private const PROPERTY_PUSHOVER_DEVICE = 'PushoverDevice';
    private const PROPERTY_PUSHOVER_PRIORITY = 'PushoverPriority';
    private const PROPERTY_PUSHOVER_SOUND = 'PushoverSound';
    private const PROPERTY_PUSHOVER_DELAY_SECONDS = 'PushoverDelaySeconds';
    private const PROPERTY_PUSHOVER_EMERGENCY_RETRY_SECONDS = 'PushoverEmergencyRetrySeconds';
    private const PROPERTY_PUSHOVER_EMERGENCY_EXPIRE_SECONDS = 'PushoverEmergencyExpireSeconds';
    private const PROPERTY_FAULT_ACTION = 'FaultAction';
    private const PROPERTY_FAULT_CLEARED_ACTION = 'FaultClearedAction';
    private const PROPERTY_FULLY_DISARMED_ACTION = 'FullyDisarmedAction';
    private const PROPERTY_PASSAGE_END_SCRIPT = 'PassageEndScript';
    private const PROPERTY_DISARM_CODE = 'DisarmCode';
    private const PROPERTY_DISARM_USERS = 'DisarmUsers';
    private const PROPERTY_DISARM_MAX_ATTEMPTS = 'DisarmMaxAttempts';
    private const PROPERTY_DISARM_LOCKOUT_SECONDS = 'DisarmLockoutSeconds';
    private const PROPERTY_SENSOR_INTEGRITY_INTERVAL_SECONDS = 'SensorIntegrityIntervalSeconds';
    private const PROPERTY_AUTOMATIC_ARMING_SCHEDULES = 'AutomaticArmingSchedules';
    private const PROPERTY_HOME_MODE_LABEL = 'HomeModeLabel';
    private const PROPERTY_AWAY_MODE_LABEL = 'AwayModeLabel';
    private const PROPERTY_NIGHT_MODE_LABEL = 'NightModeLabel';
    private const PROPERTY_SHOW_HOME_MODE = 'ShowHomeMode';
    private const PROPERTY_SHOW_AWAY_MODE = 'ShowAwayMode';
    private const PROPERTY_SHOW_NIGHT_MODE = 'ShowNightMode';
    private const PROPERTY_SHOW_EVENT_HISTORY = 'ShowEventHistory';
    private const PROPERTY_SHOW_DIAGNOSTICS = 'ShowDiagnostics';
    private const PROPERTY_SHOW_ALARM_RESPONSE_SELECTION = 'ShowAlarmResponseSelection';
    private const PROPERTY_SHOW_AUTOMATIC_BYPASS_SELECTION = 'ShowAutomaticBypassSelection';
    private const PROPERTY_EXTERNAL_EVENT_API_ENABLED = 'ExternalAlarmEventApiEnabled';
    private const PROPERTY_EXTERNAL_EVENT_SOURCES = 'ExternalAlarmEventSources';

    private const OPTIONAL_ACTION_PROPERTIES = [
        self::PROPERTY_COUNTDOWN_START_ACTION,
        self::PROPERTY_COUNTDOWN_ACTION,
        self::PROPERTY_COUNTDOWN_END_ACTION,
        self::PROPERTY_FAULT_ACTION,
        self::PROPERTY_FAULT_CLEARED_ACTION,
        self::PROPERTY_FULLY_DISARMED_ACTION
    ];

    private const LEGACY_IPSVIEW_STRING_COLOR_PROPERTIES = [
        'IPSViewPageColor'          => 'IPSViewPageColorValue',
        'IPSViewSurfaceColor'       => 'IPSViewSurfaceColorValue',
        'IPSViewSurfaceStrongColor' => 'IPSViewSurfaceStrongColorValue',
        'IPSViewTextColor'          => 'IPSViewTextColorValue',
        'IPSViewMutedTextColor'     => 'IPSViewMutedTextColorValue',
        'IPSViewAccentColor'        => 'IPSViewAccentColorValue',
        'IPSViewSuccessColor'       => 'IPSViewSuccessColorValue',
        'IPSViewWarningColor'       => 'IPSViewWarningColorValue',
        'IPSViewDangerColor'        => 'IPSViewDangerColorValue'
    ];

    private const LEGACY_IPSVIEW_STYLE_PROPERTIES = [
        'IPSViewPageColorValue'          => [
            'IPSViewStyleViewBackgroundColor',
            'IPSViewStylePageBackgroundColor'
        ],
        'IPSViewSurfaceColorValue'       => [
            'IPSViewStyleControlBackgroundColor',
            'IPSViewStyleControlInactiveBackgroundColor'
        ],
        'IPSViewSurfaceStrongColorValue' => [
            'IPSViewStyleLabelBackgroundColor',
            'IPSViewStyleControlActiveBackgroundColor',
            'IPSViewStylePopupBackgroundColor'
        ],
        'IPSViewTextColorValue'          => [
            'IPSViewStyleTextColor',
            'IPSViewStyleTextActiveColor',
            'IPSViewStyleLabelTextColor',
            'IPSViewStyleIconColor'
        ],
        'IPSViewMutedTextColorValue'     => [
            'IPSViewStyleTextInactiveColor'
        ],
        'IPSViewAccentColorValue'        => [
            'IPSViewStyleAccentColor',
            'IPSViewStyleInformationColor'
        ],
        'IPSViewSuccessColorValue'       => [
            'IPSViewStylePositiveColor'
        ],
        'IPSViewWarningColorValue'       => [
            'IPSViewStyleWarningColor'
        ],
        'IPSViewDangerColorValue'        => [
            'IPSViewStyleCriticalColor'
        ]
    ];

    private const ATTRIBUTE_EXIT_DELAY_DEADLINE = 'ExitDelayDeadline';
    private const ATTRIBUTE_ENTRY_DELAY_DEADLINE = 'EntryDelayDeadline';
    private const ATTRIBUTE_COUNTDOWN_ACTION_STEP = 'CountdownActionStep';
    private const ATTRIBUTE_PARTITION_COUNTDOWN_ACTION_RUNTIME = 'PartitionCountdownActionRuntime';
    private const ATTRIBUTE_ALARM_DURATION_DEADLINE = 'AlarmDurationDeadline';
    private const ATTRIBUTE_ALARM_OUTPUT_ACTIVE = 'AlarmOutputActive';
    private const ATTRIBUTE_PENDING_ALARM_SOURCE_ID = 'PendingAlarmSourceID';
    private const ATTRIBUTE_BYPASSED_SENSOR_IDS = 'BypassedSensorIDs';
    private const ATTRIBUTE_AUTO_BYPASSED_SENSOR_IDS = 'AutoBypassedSensorIDs';
    private const ATTRIBUTE_ACTIVE_FAULT_VARIABLE_IDS = 'ActiveFaultVariableIDs';
    private const ATTRIBUTE_ACTIVE_FAULT_SOURCES = 'ActiveFaultSources';
    private const ATTRIBUTE_UNAVAILABLE_SENSOR_VARIABLE_IDS = 'UnavailableSensorVariableIDs';
    private const ATTRIBUTE_UNAVAILABLE_SENSOR_SOURCES = 'UnavailableSensorSources';
    private const ATTRIBUTE_INPUT_VARIABLE_NAMES = 'InputVariableNames';
    private const ATTRIBUTE_EVENT_HISTORY = 'EventHistory';
    private const ATTRIBUTE_DISARM_FAILED_ATTEMPTS = 'DisarmFailedAttempts';
    private const ATTRIBUTE_DISARM_LOCKOUT_UNTIL = 'DisarmLockoutUntil';
    private const ATTRIBUTE_AUTOMATIC_ARMING_EXECUTIONS = 'AutomaticArmingExecutions';
    private const ATTRIBUTE_ALARM_ESCALATION_RUNTIME = 'AlarmEscalationRuntime';
    private const ATTRIBUTE_SIGNAL_GENERATOR_TEST = 'SignalGeneratorTest';
    private const ATTRIBUTE_SIGNAL_GENERATOR_TEST_RESULT = 'SignalGeneratorTestResult';
    private const ATTRIBUTE_WALK_TEST = 'WalkTest';
    private const ATTRIBUTE_LAST_WALK_TEST = 'LastWalkTest';
    private const ATTRIBUTE_SIGNAL_GENERATORS_SILENCED = 'SignalGeneratorsSilenced';
    private const ATTRIBUTE_MAIN_SILENT_ARMING = 'MainSilentArming';
    private const ATTRIBUTE_PUSHOVER_EMERGENCY_RECEIPT = 'PushoverEmergencyReceipt';
    private const ATTRIBUTE_PARTITION_RUNTIME = 'PartitionRuntime';
    private const ATTRIBUTE_PENDING_ARMING_CLIENT_NAMES = 'PendingArmingClientNames';
    private const ATTRIBUTE_PENDING_ARMING_SOURCES = 'PendingArmingSources';
    private const ATTRIBUTE_PARTITION_STATUS_VARIABLES = 'PartitionStatusVariables';
    private const ATTRIBUTE_PARTITION_ALARMS = 'PartitionAlarms';
    private const ATTRIBUTE_PASSAGE_RUNTIME = 'PassageRuntime';
    private const ATTRIBUTE_PENDING_PASSAGE_END_SCRIPTS = 'PendingPassageEndScripts';
    private const ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION = 'AppliedSecurityConfiguration';
    private const ATTRIBUTE_EXTERNAL_EVENT_TOKEN = 'ExternalAlarmEventToken';
    private const ATTRIBUTE_EXTERNAL_EVENT_RECEIPTS = 'ExternalAlarmEventReceipts';
    private const ATTRIBUTE_MAINTENANCE_PAUSED = 'MaintenancePaused';
    private const ATTRIBUTE_MAINTENANCE_RESUMED_AT = 'MaintenanceResumedAt';
    private const BUFFER_RUNTIME_ADMISSION = 'RuntimeAdmission';

    private const SECURITY_CONFIGURATION_SNAPSHOT_PREFIX = 'v2:';
    private const ATTRIBUTE_IPSVIEW_TOKEN_1 = 'IPSViewToken1';
    private const ATTRIBUTE_IPSVIEW_TOKEN_2 = 'IPSViewToken2';
    private const ATTRIBUTE_IPSVIEW_TOKEN_3 = 'IPSViewToken3';
    private const ATTRIBUTE_IPSVIEW_TOKEN_4 = 'IPSViewToken4';

    private const TIMER_EXIT_DELAY = 'ExitDelay';
    private const TIMER_ENTRY_DELAY = 'EntryDelay';
    private const TIMER_DELAY_STATUS = 'DelayStatus';
    private const TIMER_ALARM_DURATION = 'AlarmDuration';
    private const TIMER_SENSOR_INTEGRITY = 'SensorIntegrity';
    private const TIMER_AUTOMATIC_ARMING = 'AutomaticArming';
    private const TIMER_ALARM_ESCALATION = 'AlarmEscalation';
    private const TIMER_SIGNAL_GENERATOR_TEST = 'SignalGeneratorTest';
    private const TIMER_WALK_TEST = 'WalkTest';
    private const SIGNAL_GENERATOR_TEST_SECONDS = 5;
    private const TIMER_PARTITION_RUNTIME = 'PartitionRuntime';
    private const TIMER_PASSAGE_RUNTIME = 'PassageRuntime';
    private const IDENT_MODE = 'Mode';
    private const IDENT_STATE = 'State';
    private const IDENT_DELAY_REMAINING = 'DelayRemaining';
    private const IDENT_DELAY_SOURCE = 'DelaySource';
    private const IDENT_ALARM_OUTPUT_ACTIVE = 'AlarmOutputActive';
    private const IDENT_SIGNAL_GENERATOR_ACTIVE = 'SignalGeneratorActive';
    private const IDENT_READY_TO_ARM = 'ReadyToArm';
    private const IDENT_READY_HOME = 'ReadyHome';
    private const IDENT_READY_AWAY = 'ReadyAway';
    private const IDENT_READY_NIGHT = 'ReadyNight';
    private const IDENT_BLOCKING_HOME_SENSORS = 'BlockingHomeSensors';
    private const IDENT_BLOCKING_AWAY_SENSORS = 'BlockingAwaySensors';
    private const IDENT_BLOCKING_NIGHT_SENSORS = 'BlockingNightSensors';
    private const IDENT_BYPASSED_SENSORS = 'BypassedSensors';
    private const IDENT_ALARM_MEMORY = 'AlarmMemory';
    private const IDENT_LAST_ALARM_SOURCE = 'LastAlarmSource';
    private const IDENT_LAST_ALARM_TIME = 'LastAlarmTime';
    private const IDENT_SYSTEM_FAULT = 'SystemFault';
    private const IDENT_ACTIVE_FAULTS = 'ActiveFaults';
    private const IDENT_BLOCKING_FAULTS = 'BlockingFaults';
    private const IDENT_LAST_FAULT_SOURCE = 'LastFaultSource';
    private const IDENT_LAST_FAULT_TIME = 'LastFaultTime';
    private const IDENT_IPSVIEW_ALARM = 'IPSViewAlarm';

    /** @var list<int> */
    private array $alarmDebugCalls = [];
    private string $alarmDebugOperation = '';
    private int $alarmDebugSequence = 0;
    private string $visualizationClientName = '';
    private string $localRuntimeAdmission = '';

    /**
     * Registers the persistent configuration, runtime state, timers and status variables.
     */
    public function Create(): void
    {
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            parent::Create();
            $this->RegisterVisuToolkitProperties();

            $this->SetVisualizationType(1);

            $this->RegisterPropertyString(self::PROPERTY_SENSORS, '[]');
            $this->RegisterPropertyString(self::PROPERTY_PARTITIONS, self::DEFAULT_PARTITIONS_JSON);
            $this->RegisterPropertyString(self::PROPERTY_FAULT_INPUTS, '[]');
            $this->RegisterPropertyInteger(self::PROPERTY_EXIT_DELAY_SECONDS, 30);
            $this->RegisterPropertyInteger(self::PROPERTY_ENTRY_DELAY_SECONDS, 30);
            $this->RegisterPropertyString(self::PROPERTY_COUNTDOWN_START_ACTION, 'false');
            $this->RegisterPropertyString(self::PROPERTY_COUNTDOWN_ACTION, 'false');
            $this->RegisterPropertyString(self::PROPERTY_COUNTDOWN_END_ACTION, 'false');
            $this->RegisterPropertyInteger(self::PROPERTY_ALARM_DURATION_SECONDS, 0);
            $this->RegisterBooleanProperty(self::PROPERTY_AUTO_REARM_AFTER_ALARM, true);
            $this->RegisterPropertyString(self::PROPERTY_ALARM_ESCALATION_STEPS, '[]');
            $this->RegisterPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_MODE, 0);
            $this->RegisterPropertyString(self::PROPERTY_PUSH_NOTIFICATION_APPLICABLE_TO, 'always');
            $this->RegisterPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID, 0);
            $this->RegisterPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_DELAY_SECONDS, 30);
            $this->RegisterPropertyInteger(self::PROPERTY_PUSHOVER_NOTIFICATION_MODE, 0);
            $this->RegisterPropertyString(self::PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO, 'always');
            $this->RegisterPropertyString(self::PROPERTY_PUSHOVER_APPLICATION_TOKEN, '');
            $this->RegisterPropertyString(self::PROPERTY_PUSHOVER_USER_KEY, '');
            $this->RegisterPropertyString(self::PROPERTY_PUSHOVER_DEVICE, '');
            $this->RegisterPropertyInteger(self::PROPERTY_PUSHOVER_PRIORITY, 1);
            $this->RegisterPropertyString(self::PROPERTY_PUSHOVER_SOUND, '');
            $this->RegisterPropertyInteger(self::PROPERTY_PUSHOVER_DELAY_SECONDS, 30);
            $this->RegisterPropertyInteger(self::PROPERTY_PUSHOVER_EMERGENCY_RETRY_SECONDS, 60);
            $this->RegisterPropertyInteger(self::PROPERTY_PUSHOVER_EMERGENCY_EXPIRE_SECONDS, 1800);
            $this->RegisterPropertyString(self::PROPERTY_FAULT_ACTION, 'false');
            $this->RegisterPropertyString(self::PROPERTY_FAULT_CLEARED_ACTION, 'false');
            $this->RegisterPropertyString(self::PROPERTY_FULLY_DISARMED_ACTION, 'false');
            $this->RegisterPropertyInteger(self::PROPERTY_PASSAGE_END_SCRIPT, 0);
            $this->RegisterPropertyString(self::PROPERTY_DISARM_CODE, '');
            $this->RegisterPropertyString(self::PROPERTY_DISARM_USERS, '[]');
            $this->RegisterPropertyInteger(
                self::PROPERTY_DISARM_MAX_ATTEMPTS,
                self::DEFAULT_DISARM_MAX_ATTEMPTS
            );
            $this->RegisterPropertyInteger(
                self::PROPERTY_DISARM_LOCKOUT_SECONDS,
                self::DEFAULT_DISARM_LOCKOUT_SECONDS
            );
            $this->RegisterPropertyInteger(self::PROPERTY_SENSOR_INTEGRITY_INTERVAL_SECONDS, 60);
            $this->RegisterPropertyString(self::PROPERTY_AUTOMATIC_ARMING_SCHEDULES, '[]');
            $this->RegisterPropertyString(self::PROPERTY_HOME_MODE_LABEL, '');
            $this->RegisterPropertyString(self::PROPERTY_AWAY_MODE_LABEL, '');
            $this->RegisterPropertyString(self::PROPERTY_NIGHT_MODE_LABEL, '');
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_HOME_MODE, true);
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_AWAY_MODE, true);
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_NIGHT_MODE, true);
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_EVENT_HISTORY, true);
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_DIAGNOSTICS, true);
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_ALARM_RESPONSE_SELECTION, true);
            $this->RegisterBooleanProperty(self::PROPERTY_SHOW_AUTOMATIC_BYPASS_SELECTION, true);
            $this->RegisterBooleanProperty(self::PROPERTY_EXTERNAL_EVENT_API_ENABLED, false);
            $this->RegisterPropertyString(self::PROPERTY_EXTERNAL_EVENT_SOURCES, '[]');
            $this->RegisterIPSViewHTMLPageProperties();
            $this->RegisterIPSViewStyleProperties();
            $this->RegisterVisualizationThemeProperties();

            $this->RegisterAttributeInteger(self::ATTRIBUTE_EXIT_DELAY_DEADLINE, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_ENTRY_DELAY_DEADLINE, 0);
            $this->RegisterAttributeString(self::ATTRIBUTE_COUNTDOWN_ACTION_STEP, '');
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PARTITION_COUNTDOWN_ACTION_RUNTIME);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_ALARM_DURATION_DEADLINE, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_ALARM_OUTPUT_ACTIVE, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_PENDING_ALARM_SOURCE_ID, 0);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_BYPASSED_SENSOR_IDS);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_AUTO_BYPASSED_SENSOR_IDS);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_ACTIVE_FAULT_VARIABLE_IDS);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_UNAVAILABLE_SENSOR_VARIABLE_IDS);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_ACTIVE_FAULT_SOURCES);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_UNAVAILABLE_SENSOR_SOURCES);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_INPUT_VARIABLE_NAMES);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_EVENT_HISTORY);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_DISARM_FAILED_ATTEMPTS, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_DISARM_LOCKOUT_UNTIL, 0);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_AUTOMATIC_ARMING_EXECUTIONS);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_WALK_TEST);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_LAST_WALK_TEST);
            $this->RegisterAttributeString(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST_RESULT, '');
            $this->RegisterAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_MAIN_SILENT_ARMING, 0);
            $this->RegisterAttributeString(self::ATTRIBUTE_PUSHOVER_EMERGENCY_RECEIPT, '');
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PARTITION_RUNTIME);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_CLIENT_NAMES);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_SOURCES);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PARTITION_STATUS_VARIABLES);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PARTITION_ALARMS);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PASSAGE_RUNTIME);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_PENDING_PASSAGE_END_SCRIPTS);
            $this->RegisterAttributeString(self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION, '');
            $this->RegisterAttributeString(self::ATTRIBUTE_EXTERNAL_EVENT_TOKEN, '');
            $this->RegisterAttributeInteger(self::ATTRIBUTE_MAINTENANCE_PAUSED, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_MAINTENANCE_RESUMED_AT, 0);
            $this->RegisterPersistentJsonCache(self::ATTRIBUTE_EXTERNAL_EVENT_RECEIPTS);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_IPSVIEW_TOKEN_1, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_IPSVIEW_TOKEN_2, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_IPSVIEW_TOKEN_3, 0);
            $this->RegisterAttributeInteger(self::ATTRIBUTE_IPSVIEW_TOKEN_4, 0);
            $this->EnsureIPSViewToken();
            $this->EnsureExternalAlarmEventToken();

            if (method_exists($this, 'RegisterHook')) {
                $this->RegisterHook($this->IPSViewHookAddress());
                $this->RegisterHook($this->ExternalAlarmEventHookAddress());
            }

            $this->RegisterTimer(
                self::TIMER_EXIT_DELAY,
                0,
                'OHA_CompleteExitDelay($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_ENTRY_DELAY,
                0,
                'OHA_CompleteEntryDelay($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_DELAY_STATUS,
                0,
                'OHA_UpdateDelayStatus($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_ALARM_DURATION,
                0,
                'OHA_CompleteAlarmDuration($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_SENSOR_INTEGRITY,
                0,
                'OHA_CheckSensorIntegrity($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_AUTOMATIC_ARMING,
                0,
                'OHA_CheckAutomaticArming($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_ALARM_ESCALATION,
                0,
                'OHA_ProcessAlarmEscalation($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_SIGNAL_GENERATOR_TEST,
                0,
                'OHA_ProcessSignalGeneratorTest($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_WALK_TEST,
                0,
                'OHA_ProcessWalkTest($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_PARTITION_RUNTIME,
                0,
                'OHA_UpdatePartitionRuntime($_IPS[\'TARGET\']);'
            );
            $this->RegisterTimer(
                self::TIMER_PASSAGE_RUNTIME,
                0,
                'OHA_UpdatePassageRuntime($_IPS[\'TARGET\']);'
            );

            $modeCreated = $this->RegisterVariableInteger(
                self::IDENT_MODE,
                $this->Translate('Main system – Mode'),
                $this->CreateModePresentation(),
                10
            );
            $stateCreated = $this->RegisterVariableInteger(
                self::IDENT_STATE,
                $this->Translate('Main system – State'),
                $this->CreateStatePresentation(),
                20
            );
            $delayRemainingCreated = $this->RegisterVariableInteger(
                self::IDENT_DELAY_REMAINING,
                $this->Translate('Main system – Delay remaining'),
                $this->IntegerPresentation('s', 0),
                21
            );
            $delaySourceCreated = $this->RegisterVariableString(
                self::IDENT_DELAY_SOURCE,
                $this->Translate('Main system – Delay source'),
                $this->TextPresentation(),
                22
            );
            $alarmOutputActiveCreated = $this->RegisterVariableBoolean(
                self::IDENT_ALARM_OUTPUT_ACTIVE,
                $this->Translate('Alarm output active'),
                $this->OptionsPresentation([
                    [
                        'Value'       => false,
                        'Caption'     => $this->Translate('Alarm output inactive'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ],
                    [
                        'Value'       => true,
                        'Caption'     => $this->Translate('Alarm output active'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ]
                ]),
                23
            );
            $signalGeneratorActiveCreated = $this->RegisterVariableBoolean(
                self::IDENT_SIGNAL_GENERATOR_ACTIVE,
                $this->Translate('Signal generator active'),
                $this->OptionsPresentation([
                    [
                        'Value'       => false,
                        'Caption'     => $this->Translate('Signal generator inactive'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ],
                    [
                        'Value'       => true,
                        'Caption'     => $this->Translate('Signal generator active'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ]
                ]),
                24
            );
            $readinessPresentation = $this->CreateReadinessPresentation();
            $readyCreated = $this->RegisterVariableBoolean(
                self::IDENT_READY_TO_ARM,
                $this->Translate('Ready to arm'),
                $readinessPresentation,
                30
            );
            $readyHomeCreated = $this->RegisterVariableBoolean(
                self::IDENT_READY_HOME,
                $this->Translate('Ready Home'),
                $readinessPresentation,
                31
            );
            $readyAwayCreated = $this->RegisterVariableBoolean(
                self::IDENT_READY_AWAY,
                $this->Translate('Ready Away'),
                $readinessPresentation,
                32
            );
            $readyNightCreated = $this->RegisterVariableBoolean(
                self::IDENT_READY_NIGHT,
                $this->Translate('Ready Night'),
                $readinessPresentation,
                33
            );
            $blockingHomeSensorsCreated = $this->RegisterVariableString(
                self::IDENT_BLOCKING_HOME_SENSORS,
                $this->Translate('Blocking sensors Home'),
                $this->TextPresentation(),
                34
            );
            $blockingAwaySensorsCreated = $this->RegisterVariableString(
                self::IDENT_BLOCKING_AWAY_SENSORS,
                $this->Translate('Blocking sensors Away'),
                $this->TextPresentation(),
                35
            );
            $blockingNightSensorsCreated = $this->RegisterVariableString(
                self::IDENT_BLOCKING_NIGHT_SENSORS,
                $this->Translate('Blocking sensors Night'),
                $this->TextPresentation(),
                36
            );
            $bypassedSensorsCreated = $this->RegisterVariableString(
                self::IDENT_BYPASSED_SENSORS,
                $this->Translate('Bypassed sensors'),
                $this->TextPresentation(),
                37
            );
            $alarmMemoryCreated = $this->RegisterVariableBoolean(
                self::IDENT_ALARM_MEMORY,
                $this->Translate('Alarm memory'),
                $this->OptionsPresentation([
                    [
                        'Value'       => false,
                        'Caption'     => $this->Translate('No alarm stored'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ],
                    [
                        'Value'       => true,
                        'Caption'     => $this->Translate('Alarm stored'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ]
                ]),
                40
            );
            $lastAlarmSourceCreated = $this->RegisterVariableString(
                self::IDENT_LAST_ALARM_SOURCE,
                $this->Translate('Last alarm source'),
                $this->TextPresentation(),
                50
            );
            $lastAlarmTimeCreated = $this->RegisterVariableString(
                self::IDENT_LAST_ALARM_TIME,
                $this->Translate('Last alarm time'),
                $this->TextPresentation(),
                60
            );
            $systemFaultCreated = $this->RegisterVariableBoolean(
                self::IDENT_SYSTEM_FAULT,
                $this->Translate('System fault'),
                $this->OptionsPresentation([
                    [
                        'Value'       => false,
                        'Caption'     => $this->Translate('No system fault'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ],
                    [
                        'Value'       => true,
                        'Caption'     => $this->Translate('System fault active'),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'ColorActive' => false,
                        'ColorValue'  => -1
                    ]
                ]),
                70
            );
            $activeFaultsCreated = $this->RegisterVariableString(
                self::IDENT_ACTIVE_FAULTS,
                $this->Translate('Active faults'),
                $this->TextPresentation(),
                71
            );
            $blockingFaultsCreated = $this->RegisterVariableString(
                self::IDENT_BLOCKING_FAULTS,
                $this->Translate('Blocking faults'),
                $this->TextPresentation(),
                72
            );
            $lastFaultSourceCreated = $this->RegisterVariableString(
                self::IDENT_LAST_FAULT_SOURCE,
                $this->Translate('Last fault source'),
                $this->TextPresentation(),
                73
            );
            $lastFaultTimeCreated = $this->RegisterVariableString(
                self::IDENT_LAST_FAULT_TIME,
                $this->Translate('Last fault time'),
                $this->TextPresentation(),
                74
            );

            if ($modeCreated) {
                $this->SetAlarmMode(self::MODE_NONE);
            }
            if ($stateCreated) {
                $this->SetAlarmState(self::STATE_DISARMED);
            }
            if ($delayRemainingCreated) {
                $this->SetDelayRemaining(0);
            }
            if ($delaySourceCreated) {
                $this->SetDelaySource('');
            }
            if ($alarmOutputActiveCreated) {
                $this->SetValue(self::IDENT_ALARM_OUTPUT_ACTIVE, false);
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_ALARM_OUTPUT_ACTIVE, 'Wert' => false]);
            }
            if ($signalGeneratorActiveCreated) {
                $this->SetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE, false);
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_SIGNAL_GENERATOR_ACTIVE, 'Wert' => false]);
            }
            if ($readyCreated) {
                $this->SetReadyToArm(true);
            }
            if ($readyHomeCreated) {
                $this->SetReadyHome(true);
            }
            if ($readyAwayCreated) {
                $this->SetReadyAway(true);
            }
            if ($readyNightCreated) {
                $this->SetReadyNight(true);
            }
            if ($blockingHomeSensorsCreated) {
                $this->SetBlockingHomeSensors('');
            }
            if ($blockingAwaySensorsCreated) {
                $this->SetBlockingAwaySensors('');
            }
            if ($blockingNightSensorsCreated) {
                $this->SetBlockingNightSensors('');
            }
            if ($bypassedSensorsCreated) {
                $this->SetBypassedSensors('');
            }
            if ($alarmMemoryCreated) {
                $this->SetAlarmMemory(false);
            }
            if ($lastAlarmSourceCreated) {
                $this->SetLastAlarmSource('');
            }
            if ($lastAlarmTimeCreated) {
                $this->SetLastAlarmTime('');
            }
            if ($systemFaultCreated) {
                $this->SetSystemFault(false);
            }
            if ($activeFaultsCreated) {
                $this->SetActiveFaults('');
            }
            if ($blockingFaultsCreated) {
                $this->SetBlockingFaults('');
            }
            if ($lastFaultSourceCreated) {
                $this->SetLastFaultSource('');
            }
            if ($lastFaultTimeCreated) {
                $this->SetLastFaultTime('');
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Instanz konnte nicht vollständig angelegt werden.', ['Fehlertyp' => $debugException::class]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, null, $debugFailed, true);
        }
    }

    /** Migrates persisted security settings and legacy IPSView palette properties. */
    public function Migrate(string $JSONData): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            parent::Migrate($JSONData);

            try {
                $persistence = json_decode($JSONData, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return $debugResult = '';
            }

            if (
                !is_array($persistence)
                || !isset($persistence['configuration'])
                || !is_array($persistence['configuration'])
            ) {
                return $debugResult = '';
            }

            $configuration = &$persistence['configuration'];
            $changed = $this->RecoverLastAppliedSecurityConfiguration($persistence);
            $changed = $this->MigrateFullyDisarmedActionSnapshot($persistence) || $changed;

            foreach (self::LEGACY_IPSVIEW_STRING_COLOR_PROPERTIES as $legacyProperty => $integerProperty) {
                if (!array_key_exists($legacyProperty, $configuration)) {
                    continue;
                }

                $legacyValue = $configuration[$legacyProperty];
                if (is_string($legacyValue) && preg_match('/^#?([0-9a-fA-F]{6})$/', trim($legacyValue), $matches)) {
                    $configuration[$integerProperty] = hexdec($matches[1]);
                }

                unset($configuration[$legacyProperty]);
                $changed = true;
            }

            $legacyTheme = $configuration['IPSViewTheme'] ?? null;
            if (is_int($legacyTheme) && !array_key_exists('IPSViewStyleSource', $configuration)) {
                $configuration['IPSViewStyleSource'] = match ($legacyTheme) {
                    1       => self::IPSVIEW_STYLE_SOURCE_LIGHT,
                    2       => self::IPSVIEW_STYLE_SOURCE_DARK,
                    default => self::IPSVIEW_STYLE_SOURCE_CUSTOM
                };
            }
            if (array_key_exists('IPSViewTheme', $configuration)) {
                unset($configuration['IPSViewTheme']);
                $changed = true;
            }

            foreach ([
                'IPSViewTransparent' => 'IPSViewStyleTransparentBackground',
                'IPSViewFontScale'   => 'IPSViewStyleFontScale'
            ] as $legacyProperty => $styleProperty) {
                if (!array_key_exists($legacyProperty, $configuration)) {
                    continue;
                }

                if (!array_key_exists($styleProperty, $configuration)) {
                    $configuration[$styleProperty] = $configuration[$legacyProperty];
                }
                unset($configuration[$legacyProperty]);
                $changed = true;
            }

            foreach (self::LEGACY_IPSVIEW_STYLE_PROPERTIES as $legacyProperty => $styleProperties) {
                if (!array_key_exists($legacyProperty, $configuration)) {
                    continue;
                }

                $value = $configuration[$legacyProperty];
                if (is_int($value) && $value >= 0 && $value <= 0xFFFFFF) {
                    foreach ($styleProperties as $styleProperty) {
                        if (!array_key_exists($styleProperty, $configuration)) {
                            $configuration[$styleProperty] = $value;
                        }
                    }
                }

                unset($configuration[$legacyProperty]);
                $changed = true;
            }

            if (!$changed) {
                return $debugResult = '';
            }

            try {
                return $debugResult = json_encode(
                    $persistence,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                );
            } catch (JsonException) {
                return $debugResult = '';
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Applies the configured alarm, monitoring, visualization and timer settings.
     */
    public function ApplyChanges(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowPaused: true);
            if (!$runtimeOperation) {
                throw new RuntimeException($this->Translate('OpenHomeAlarm is processing another operation. Please try again.'));
            }

            if ($this->DiscardPendingConfigurationChangesWhileLocked()) {
                return;
            }

            parent::ApplyChanges();
            $this->InterruptWalkTest();

            $this->GuardSecurityConfigurationChanges();

            try {
                $partitions = $this->ReadConfiguredPartitions();
            } catch (UnexpectedValueException $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Bereichskonfiguration ist ungültig; Übernahme abgebrochen.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);
                $this->SetStatus(self::STATUS_INVALID_PARTITIONS);

                return;
            }

            try {
                $this->ReadConfiguredExternalAlarmSources($partitions);
            } catch (UnexpectedValueException $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Konfiguration der externen Alarmereignisse ist ungültig; Übernahme abgebrochen.', [
                    'Ursache'     => $this->ExplainAlarmDebugError($exception->getMessage()),
                    'Fehlertyp'   => $exception::class,
                    'Fehlerzeile' => $exception->getLine()
                ]);
                $this->SetStatus(self::STATUS_INVALID_EXTERNAL_EVENT_API);

                return;
            }

            $this->SetTimerInterval(self::TIMER_SENSOR_INTEGRITY, 0);
            $this->SetTimerInterval(self::TIMER_AUTOMATIC_ARMING, 0);
            $this->SetTimerInterval(self::TIMER_ALARM_ESCALATION, 0);
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            $this->ApplyVisuToolkit();
            $this->RegisterIPSViewStyleMediaMessages();
            $this->MaintainIPSViewHTMLVariable(
                self::IDENT_IPSVIEW_ALARM,
                $this->Translate('IPSView alarm system'),
                90
            );
            if (IPS_GetKernelRunlevel() !== KR_READY) {
                return;
            }

            $this->MaintainPartitionStatusVariables($partitions);

            if (!$this->InitializeRuntimeSafely()) {
                return;
            }
            $this->WriteAttributeString(
                self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION,
                $this->AppliedSecurityConfiguration()
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Returns the configuration form with runtime-dependent list and action fields.
     */
    public function GetConfigurationForm(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $form = $this->LoadConfigurationForm();
            $this->InsertDetailedPartitionConfigurationStatus($form);
            $this->InsertDetailedSensorFaultConfigurationStatus($form);
            $this->InsertDetailedAlarmActionConfigurationStatus($form);
            $this->InsertDetailedExternalAlarmEventConfigurationStatus($form);

            if (isset($form['elements']) && is_array($form['elements'])) {
                $this->PopulateConfigurationListValues($form['elements']);
                $this->PopulateExternalAlarmEventForm($form['elements']);
                $this->InsertIPSViewHTMLPageFormItems(
                    $form['elements'],
                    description: $this->Translate(
                        'Creates a WebContent variable with a fully operable alarm dashboard for an IPSView HTML-Box.'
                    )
                );
                $this->InsertVisualizationDesigners(
                    $form['elements'],
                    fn (bool $ipsView): array => $ipsView ? $this->OpenHomeAlarmIPSViewColorGuide() : $this->OpenHomeAlarmTileColorGuide()
                );
                $form = $this->VisuToolkitForm($form);
                $configurationLocked = $this->IsSecurityConfigurationLocked();
                if ($configurationLocked) {
                    $this->LockSecurityConfigurationFields($form['elements']);
                    array_unshift($form['elements'], [
                        'type'    => 'Label',
                        'caption' => $this->Translate(
                            'The instance configuration is locked while an alarm partition is active. Disarm all partitions before changing alarm settings.'
                        )
                    ], [
                        'type'    => 'Label',
                        'name'    => 'ArmedUpdateWarning',
                        'caption' => $this->Translate(
                            'WARNING: Before updates via Module Control or the Symcon Module Store, ALL alarm partitions must be disarmed. Do not update while any partition is armed.'
                        )
                    ]);
                }
                $this->InsertMaintenanceForm($form, $configurationLocked ? 2 : 1);
            }

            if (isset($form['actions']) && is_array($form['actions'])) {
                $this->PopulateExternalAlarmEventForm($form['actions']);
                $this->PopulateCommissioningForm($form['actions']);
            }
            $this->InsertRetainedPartitionStatusVariableCleanup($form);

            return $debugResult = $this->EncodeConfigurationForm($form);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Returns the initial HTML-SDK visualization tile.
     *
     * Static HTML, CSS and JavaScript live in the module's visualization
     * directory and are loaded through the shared VisualizationAssetHelper.
     */
    public function GetVisualizationTile(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = $this->VisuToolkitTileHTML($this->RenderVisualizationHTML(false));
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Returns the standalone WebContent page used by an IPSView HTML-Box.
     *
     * Unlike the native HTML-SDK tile, IPSView communicates through the
     * instance-specific WebHook and regularly refreshes the control state.
     */
    public function GetIPSViewHTML(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = $this->RenderIPSViewEmbedHTML();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Handles commands sent by the HTML-SDK visualization.
     *
     * The visualization deliberately uses the same public control methods as
     * external automations so no alarm logic is duplicated in JavaScript.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Aktion' => $Ident]);
        try {
            if ($Ident === 'SetMaintenancePaused') {
                if (!is_bool($Value) || !IPS_IsAdministrator()) {
                    throw new RuntimeException($this->Translate('Only a Symcon administrator can change maintenance mode from the instance form.'));
                }
                $this->SetMaintenancePaused($Value);

                return;
            }
            if (in_array($Ident, ['InspectFaultInputs', 'SimulateSensorInput', 'PreviewAutomaticArming', 'CheckAlarmConfiguration'], true)) {
                $this->RequireCommissioningAdmin();
                $this->RunCommissioningCheck($Ident, $Value);
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Lesende Prüfung im Instanzformular abgeschlossen.', ['Prüfung' => $Ident]);

                return;
            }
            if ($Ident === 'SimulateEscalation') {
                $this->RequireCommissioningAdmin();
                $this->SimulateEscalation($this->CommissioningParameters($Value));

                return;
            }
            if ($Ident === 'StartWalkTest' || $Ident === 'StopWalkTest') {
                $this->RequireCommissioningAdmin();
                if ($Ident === 'StartWalkTest') {
                    $this->StartWalkTest($this->CommissioningParameters($Value));
                } elseif ($Value === true) {
                    $this->UpdateWalkTest('stopped');
                } else {
                    throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
                }

                return;
            }
            if ($Ident === 'TestSymconPush') {
                $this->RequireCommissioningAdmin();
                if ($Value !== true) {
                    throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
                }
                $this->TestSymconPush();

                return;
            }
            if ($Ident === 'StartSignalGeneratorTest' || $Ident === 'StopSignalGeneratorTest') {
                $this->HandleSignalGeneratorTestRequest($Ident, $Value);

                return;
            }
            if ($this->HandleIPSViewHTMLPageAction($Ident, $Value)) {
                return;
            }

            $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Bedienaktion der Visualisierung wird verarbeitet.', ['Aktion' => $Ident]);
            $action = $this->DecodeVisualizationActionEnvelope($Value);
            $interaction = $this->ExecuteVisualizationActionForClient(
                $Ident,
                $action['Value'],
                $action['ClientName']
            );
            $this->PublishVisualizationState($interaction);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Returns the complete user-facing control state for visualizations and other
     * clients. The JSON payload is intentionally independent from variable
     * presentations so a client does not need to reproduce alarm logic.
     */
    public function GetControlState(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $paused = $this->IsMaintenancePaused();
            $partitions = $this->ReadConfiguredPartitions();
            $defaultPartition = AlarmPartitionRegistry::defaultPartition($partitions);
            $configurationErrors = [];
            try {
                $allSensors = $this->ReadConfiguredSensors();
            } catch (UnexpectedValueException $exception) {
                $allSensors = [];
                $configurationErrors[] = $this->ConfigurationErrorMessage('sensor', $exception);
            }
            try {
                $allFaultInputs = $this->ReadConfiguredFaultInputs();
            } catch (UnexpectedValueException $exception) {
                $allFaultInputs = [];
                $configurationErrors[] = $this->ConfigurationErrorMessage('fault', $exception);
            }
            $configurationError = implode(' ', $configurationErrors);
            $sensors = $this->SensorsForPartition($allSensors, $defaultPartition['ID']);
            $faultInputs = $this->FaultInputsForPartition($allFaultInputs, $defaultPartition['ID']);
            $sensorReadiness = $this->EvaluateReadinessStatus($sensors);
            $readiness = $this->ApplyFaultBlockingToReadiness($sensorReadiness['readiness'], $faultInputs);
            if ($configurationError !== '' || $paused) {
                $readiness = $this->UnavailableReadiness();
            }
            $state = $this->ReadAlarmState();
            $mode = $this->ReadAlarmMode();
            $delayDeadline = match ($state) {
                self::STATE_EXIT_DELAY  => $this->ReadAttributeInteger(self::ATTRIBUTE_EXIT_DELAY_DEADLINE),
                self::STATE_ENTRY_DELAY => $this->ReadAttributeInteger(self::ATTRIBUTE_ENTRY_DELAY_DEADLINE),
                default                 => 0
            };
            $isDisarmed = $state === self::STATE_DISARMED;
            $alarmMemory = $this->GetValue(self::IDENT_ALARM_MEMORY) === true;
            $alarmOutputActive = $this->GetValue(self::IDENT_ALARM_OUTPUT_ACTIVE) === true;
            $signalGeneratorActive = $this->GetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE) === true;
            $partitionAlarmStates = $this->ReadPartitionAlarmStates();
            $partitionRuntime = $this->ReadPartitionRuntime();
            $eventHistory = $this->ReadEventHistory();
            $mainSilent = $mode === self::MODE_NONE && $alarmOutputActive
                ? $defaultPartition['SilentByDefault']
                : $this->ReadAttributeInteger(self::ATTRIBUTE_MAIN_SILENT_ARMING) === 1;
            if ($partitionAlarmStates[$defaultPartition['ID']]['ForceNormal']) {
                $mainSilent = false;
            }
            $codeProtection = $this->ReadDisarmCodeProtectionStatus();
            $identity = AlarmControlStateAdapter::identity($mode, $state);
            $mainCapabilities = AlarmControlStateAdapter::capabilities(
                $mode,
                $state,
                $this->IsDisarmCodeProtectionEnabled(),
                $alarmMemory,
                $alarmOutputActive,
                $signalGeneratorActive && !$mainSilent,
                $state === self::STATE_ALARM && $this->CanRearmPartition(
                    $defaultPartition['ID'],
                    ['Mode' => $mode, 'State' => $state]
                )
            );
            $mainCapabilities['CanClearAlarmMemory'] = $alarmMemory
                && $this->CanClearCompleteSystemAlarmMemory($partitionRuntime, $partitionAlarmStates);
            if ($paused) {
                $mainCapabilities = $this->DisableControlCapabilities($mainCapabilities);
            }

            $partitionState = [
                'Mode'            => $identity['Mode'],
                'State'           => $identity['State'],
                'Silent'          => $mainSilent,
                'SilentByDefault' => $defaultPartition['SilentByDefault'],
                'Capabilities'    => $mainCapabilities,
                'Modes'           => [
                    'home'  => $this->BuildControlModeStatus(self::MODE_HOME, $readiness['home'], $isDisarmed, $sensors, $faultInputs, $configurationError),
                    'away'  => $this->BuildControlModeStatus(self::MODE_AWAY, $readiness['away'], $isDisarmed, $sensors, $faultInputs, $configurationError),
                    'night' => $this->BuildControlModeStatus(self::MODE_NIGHT, $readiness['night'], $isDisarmed, $sensors, $faultInputs, $configurationError)
                ],
                'Delay' => [
                    'Remaining' => max(0, (int) $this->GetValue(self::IDENT_DELAY_REMAINING)),
                    'Deadline'  => max(0, $delayDeadline),
                    'Source'    => (string) $this->GetValue(self::IDENT_DELAY_SOURCE)
                ],
                'Alarm' => [
                    'OutputActive'          => $alarmOutputActive,
                    'SignalGeneratorActive' => $signalGeneratorActive,
                    'MemoryActive'          => $alarmMemory,
                    'LastSource'            => (string) $this->GetValue(self::IDENT_LAST_ALARM_SOURCE),
                    'LastTime'              => (string) $this->GetValue(self::IDENT_LAST_ALARM_TIME)
                ],
                'Faults' => [
                    'Active'      => $this->GetValue(self::IDENT_SYSTEM_FAULT) === true,
                    'Items'       => array_merge(
                        $this->BuildControlFaultDetails($faultInputs, false),
                        $this->BuildControlUnavailableSensorDetails($sensors)
                    ),
                    'Blocking'    => $this->BuildControlFaultDetails($faultInputs, true),
                    'LastSource'  => (string) $this->GetValue(self::IDENT_LAST_FAULT_SOURCE),
                    'LastTime'    => (string) $this->GetValue(self::IDENT_LAST_FAULT_TIME)
                ],
                'CodeProtection' => [
                    'Locked'             => $codeProtection['Locked'],
                    'FailedAttempts'     => $codeProtection['FailedAttempts'],
                    'MaxAttempts'        => $codeProtection['MaxAttempts'],
                    'RemainingAttempts'  => $codeProtection['RemainingAttempts'],
                    'LockoutUntil'       => $codeProtection['LockoutUntil'],
                    'LockoutRemaining'   => $codeProtection['LockoutRemaining']
                ],
                'BypassedSensors'     => $this->BuildControlBypassedSensorDetails($sensors),
                'Passage'             => $this->BuildControlPassageState($defaultPartition['ID'], $sensors),
                'RecentEvents'        => array_slice($eventHistory, 0, self::RECENT_EVENT_DISPLAY_LIMIT),
                'RecentEventsSummary' => AlarmEventHistory::summarizeForCompleteSystem(
                    $eventHistory,
                    $defaultPartition['ID'],
                    self::RECENT_EVENT_DISPLAY_LIMIT
                )
            ];
            $partitionPayload = [];
            foreach ($partitions as $partition) {
                if (!$partition['Enabled']) {
                    continue;
                }
                $runtime = $partitionRuntime[$partition['ID']];
                $partitionAlarm = $partitionAlarmStates[$partition['ID']];
                $partitionIdentity = AlarmControlStateAdapter::identity($runtime['Mode'], $runtime['State']);
                $partitionSensors = $this->SensorsForPartition($allSensors, $partition['ID']);
                $partitionFaults = $this->FaultInputsForPartition($allFaultInputs, $partition['ID']);
                $partitionReadiness = $this->ApplyFaultBlockingToReadiness(
                    $this->EvaluateReadinessStatus($partitionSensors)['readiness'],
                    $partitionFaults
                );
                if ($configurationError !== '' || $paused) {
                    $partitionReadiness = $this->UnavailableReadiness();
                }
                $partitionIsDisarmed = $runtime['State'] === self::STATE_DISARMED;
                $partitionSilent = $runtime['Mode'] === self::MODE_NONE && $partitionAlarm['OutputActive']
                    ? $partition['SilentByDefault']
                    : $runtime['Silent'];
                if ($partitionAlarm['ForceNormal']) {
                    $partitionSilent = false;
                }
                $current = $partitionState;
                unset($current['RecentEventsSummary']);
                $current['Mode'] = $partitionIdentity['Mode'];
                $current['State'] = $partitionIdentity['State'];
                $current['Silent'] = $partitionSilent;
                $current['SilentByDefault'] = $partition['SilentByDefault'];
                $current['Capabilities'] = AlarmControlStateAdapter::capabilities(
                    $runtime['Mode'],
                    $runtime['State'],
                    $this->IsDisarmCodeProtectionEnabled(),
                    $partitionAlarm['MemoryActive'],
                    $partitionAlarm['OutputActive'],
                    $signalGeneratorActive && !$partitionSilent,
                    $this->CanRearmPartition($partition['ID'], $runtime)
                );
                if ($paused) {
                    $current['Capabilities'] = $this->DisableControlCapabilities($current['Capabilities']);
                }
                $current['Modes'] = [
                    'home'  => $this->BuildControlModeStatus(self::MODE_HOME, $partitionReadiness['home'], $partitionIsDisarmed, $partitionSensors, $partitionFaults, $configurationError),
                    'away'  => $this->BuildControlModeStatus(self::MODE_AWAY, $partitionReadiness['away'], $partitionIsDisarmed, $partitionSensors, $partitionFaults, $configurationError),
                    'night' => $this->BuildControlModeStatus(self::MODE_NIGHT, $partitionReadiness['night'], $partitionIsDisarmed, $partitionSensors, $partitionFaults, $configurationError)
                ];
                $current['Delay'] = [
                    'Remaining' => max(0, $runtime['Deadline'] - time()),
                    'Deadline'  => in_array($runtime['State'], [self::STATE_EXIT_DELAY, self::STATE_ENTRY_DELAY], true)
                        ? max(0, $runtime['Deadline'])
                        : 0,
                    'Source'    => $runtime['DelaySource']
                ];
                $current['Alarm'] = [
                    'OutputActive'          => $partitionAlarm['OutputActive'],
                    'SignalGeneratorActive' => $partitionAlarm['OutputActive'] && $signalGeneratorActive && !$partitionSilent,
                    'MemoryActive'          => $partitionAlarm['MemoryActive'],
                    'LastSource'            => $partitionAlarm['LastSource'],
                    'LastTime'              => $partitionAlarm['LastTimestamp'] > 0
                        ? date('d.m.Y H:i:s', $this->PartitionAlarmTimestampSeconds($partitionAlarm['LastTimestamp']))
                        : ''
                ];
                $current['Faults']['Items'] = array_merge(
                    $this->BuildControlFaultDetails($partitionFaults, false),
                    $this->BuildControlUnavailableSensorDetails($partitionSensors)
                );
                $current['Faults']['Active'] = $current['Faults']['Items'] !== [];
                $current['Faults']['Blocking'] = $this->BuildControlFaultDetails($partitionFaults, true);
                $current['BypassedSensors'] = $this->BuildControlBypassedSensorDetails($partitionSensors);
                $current['Passage'] = $this->BuildControlPassageState($partition['ID'], $partitionSensors);
                $current['RecentEvents'] = array_slice(array_values(array_filter(
                    $eventHistory,
                    static fn (array $event): bool => $event['PartitionID'] === $partition['ID']
                )), 0, self::RECENT_EVENT_DISPLAY_LIMIT);
                $partitionPayload[$partition['ID']] = array_merge([
                    'ID'      => $partition['ID'],
                    'Name'    => $partition['Name'],
                    'Default' => $partition['Default']
                ], $current);
            }
            $diagnostics = $this->BuildDiagnosticsPayload($allSensors, $allFaultInputs);
            if ($configurationError !== '') {
                $diagnostics = $this->AddConfigurationErrorToDiagnostics(
                    $diagnostics,
                    $defaultPartition['ID'],
                    $configurationError
                );
            }
            $payload = array_merge([
                'ApiVersion'        => self::CONTROL_API_VERSION,
                'MaintenancePaused' => $paused,
                'DefaultPartition'  => $defaultPartition['ID'],
                'Partitions'        => $partitionPayload,
                'Diagnostics'       => $diagnostics,
                'Configuration'     => [
                    'Valid'   => $configurationError === '',
                    'Message' => $configurationError
                ],
                'ModePresentation' => $this->ModePresentation()
            ], $partitionState);

            return $debugResult = AlarmControlStateAdapter::encode($payload);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Returns the versioned, provider-neutral external alarm event contract.
     *
     * The access token is deliberately excluded. It is visible only in the
     * administration form of this instance.
     */
    public function GetExternalAlarmEventApi(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $sources = array_map(
                static fn (array $source): array => [
                    'Enabled'     => $source['Enabled'],
                    'SourceID'    => $source['SourceID'],
                    'Name'        => $source['Name'],
                    'PartitionID' => $source['PartitionID'],
                    'Modes'       => [
                        'home'  => $source['ArmHome'],
                        'away'  => $source['ArmAway'],
                        'night' => $source['ArmNight']
                    ]
                ],
                $this->ReadConfiguredExternalAlarmSources()
            );

            return $debugResult = json_encode([
                'ApiVersion' => AlarmExternalEvent::API_VERSION,
                'Enabled'    => $this->ReadBooleanProperty(self::PROPERTY_EXTERNAL_EVENT_API_ENABLED),
                'Hook'       => '/hook/' . $this->ExternalAlarmEventHookAddress(),
                'Sources'    => $sources
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Processes one confirmed external alarm event from a trusted Symcon module
     * or script through the same validation used by the authenticated WebHook.
     */
    public function TriggerExternalAlarmEvent(string $eventJSON): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            if (!$this->ReadBooleanProperty(self::PROPERTY_EXTERNAL_EVENT_API_ENABLED)) {
                return $debugResult = $this->EncodeExternalAlarmEventResult('api_disabled');
            }

            $event = AlarmExternalEvent::event($eventJSON, time());
            $result = $this->ProcessExternalAlarmEvent($event);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Externes Alarmereignis wurde verarbeitet.', [
                'Quelle'       => $result['SourceID'] ?? $event['SourceID'],
                'Alarmbereich' => $result['PartitionID'] ?? null,
                'Ergebnis'     => $result['Status']
            ]);

            return $debugResult = json_encode(
                $result,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Externes Alarmereignis wurde abgelehnt.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Rotates the confidential WebHook token while every alarm partition is disarmed. */
    public function RotateExternalAlarmEventToken(): string
    {
        if ($this->IsSecurityConfigurationLocked()) {
            throw new RuntimeException($this->Translate(
                'The external alarm event token can only be changed while all alarm partitions are disarmed.'
            ));
        }

        $token = $this->GenerateExternalAlarmEventToken();
        $this->WriteAttributeString(self::ATTRIBUTE_EXTERNAL_EVENT_TOKEN, $token);
        $this->UpdateFormField('ExternalAlarmEventToken', 'value', $token);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Zugangsschlüssel der externen Alarmereignis-Schnittstelle wurde erneuert.');

        return $token;
    }

    /** Returns configured partition metadata without exposing runtime internals. */
    public function GetPartitions(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = json_encode(
                $this->ReadConfiguredPartitions(),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Sends a normal-priority test message through the configured direct Pushover connection. */
    public function TestPushover(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if (!$this->HasValidPushoverCredentials()) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Pushover-Zugangsdaten fehlen oder sind ungültig; es wird nichts gesendet.');

                return $debugResult = false;
            }

            try {
                $this->SendPushoverMessage(
                    $this->Translate('OpenHomeAlarm test'),
                    $this->Translate('The direct Pushover connection works.'),
                    0
                );
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Pushover-Testnachricht konnte nicht versendet werden.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);

                return $debugResult = false;
            }

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Returns a stable read-only snapshot of all configured input diagnostics.
     *
     * The JSON document contains schema version, generation time, summary and ordered items.
     * It deliberately excludes trigger values and credentials.
     */
    public function GetDiagnostics(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = AlarmDiagnostics::encode($this->BuildConfiguredDiagnosticsPayload());
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Exports the current read-only diagnostics snapshot as JSON or CSV.
     *
     * @throws InvalidArgumentException When the requested format is unsupported.
     */
    public function ExportDiagnostics(string $format = 'json'): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = AlarmDiagnosticsExporter::export($this->BuildConfiguredDiagnosticsPayload(), $format);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Exports every registered module property in a versioned, confidential JSON backup.
     *
     * Runtime attributes and event history are excluded. The result may contain disarm codes
     * and is therefore explicitly marked as containing secrets.
     */
    public function ExportConfigurationBackup(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $configuration = json_decode(
                IPS_GetConfiguration($this->InstanceID),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            if (!is_array($configuration)) {
                throw new UnexpectedValueException('Module configuration must be a JSON object.');
            }

            return $debugResult = AlarmConfigurationBackup::encode(AlarmConfigurationBackup::create($configuration, time()));
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Restores a validated configuration backup while every alarm partition is disarmed.
     *
     * Unknown properties and type mismatches are rejected before applying changes. Properties
     * missing from an older backup retain their current values. A failed apply is rolled back.
     *
     * @throws InvalidArgumentException For an invalid or incompatible backup document.
     * @throws RuntimeException         When a partition is active or applying the backup fails.
     */
    public function RestoreConfigurationBackup(string $json): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowPaused: true);
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            foreach ($this->ReadPartitionRuntime() as $runtime) {
                if ($runtime['State'] !== self::STATE_DISARMED || $runtime['Mode'] !== self::MODE_NONE) {
                    throw new RuntimeException('Configuration restore requires every alarm partition to be disarmed.');
                }
            }

            $backup = AlarmConfigurationBackup::decode($json);
            $currentJSON = IPS_GetConfiguration($this->InstanceID);
            $current = json_decode($currentJSON, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($current)) {
                throw new UnexpectedValueException('Module configuration must be a JSON object.');
            }
            $configuration = AlarmConfigurationBackup::configurationForRestore($backup, $current);
            $configurationJSON = json_encode(
                $configuration,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            try {
                IPS_SetConfiguration($this->InstanceID, $configurationJSON);
                IPS_ApplyChanges($this->InstanceID);
            } catch (Throwable $exception) {
                IPS_SetConfiguration($this->InstanceID, $currentJSON);
                IPS_ApplyChanges($this->InstanceID);
                throw new RuntimeException('Configuration restore failed and was rolled back.', 0, $exception);
            }

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Arms one enabled alarm partition. The configured main/default partition
     * represents the complete system and therefore arms every enabled area.
     */
    public function ArmPartition(string $partitionID, string $mode, ?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID, 'Modus' => $mode, 'VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmPartitionWithSource($partitionID, $mode, $delaySeconds, $silent, $bypassActiveSensors, '');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Arms one enabled alarm partition and records an explicit automation source. */
    public function ArmPartitionWithSource(string $partitionID, string $mode, ?int $delaySeconds, ?bool $silent, bool $bypassActiveSensors, string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID, 'Modus' => $mode, 'VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            $source = $this->NormalizeAutomationSource($source);
            if ($source === null) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Scharfschaltung abgelehnt: Die Quellenbezeichnung ist länger als 80 Zeichen oder enthält Steuerzeichen.');
                return $debugResult = false;
            }
            if ($delaySeconds !== null && $delaySeconds < 0) {
                $this->PublishVisualizationState();

                return $debugResult = false;
            }
            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            if ($partitionID === $this->DefaultPartitionID()) {
                return $debugResult = $this->ArmWithSource($mode, $delaySeconds, $silent, $bypassActiveSensors, $source);
            }

            return $debugResult = $this->ArmSinglePartition($partitionID, $mode, $delaySeconds, $silent, $bypassActiveSensors, $source);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Arms a freely selected set of alarm partitions as one transaction.
     * Validation is completed for every partition before any runtime state changes.
     * Including main deliberately addresses the complete system.
     *
     * @param list<string> $partitionIDs
     */
    public function ArmPartitions(array $partitionIDs, string $mode, ?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereiche' => $partitionIDs, 'Modus' => $mode, 'VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmPartitionsWithSource($partitionIDs, $mode, $delaySeconds, $silent, $bypassActiveSensors, '');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Arms a freely selected set of alarm partitions and records an explicit automation source.
     *
     * @param list<string> $partitionIDs
     */
    public function ArmPartitionsWithSource(array $partitionIDs, string $mode, ?int $delaySeconds, ?bool $silent, bool $bypassActiveSensors, string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereiche' => $partitionIDs, 'Modus' => $mode, 'VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            $source = $this->NormalizeAutomationSource($source);
            if ($source === null) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Scharfschaltung abgelehnt: Die Quellenbezeichnung ist länger als 80 Zeichen oder enthält Steuerzeichen.');
                return $debugResult = false;
            }
            if ($delaySeconds !== null && $delaySeconds < 0) {
                return $debugResult = false;
            }
            $modeValue = AlarmStateMachine::armingModeFromName($mode);
            if ($modeValue === null) {
                return $debugResult = false;
            }
            try {
                $partitionIDs = $this->ResolveEnabledPartitionIDs($partitionIDs);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            if (in_array($this->DefaultPartitionID(), $partitionIDs, true)) {
                return $debugResult = $this->ArmWithSource($mode, $delaySeconds, $silent, $bypassActiveSensors, $source);
            }

            $states = $this->ReadPartitionRuntime();
            $allSensors = $this->ReadConfiguredSensors();
            $selectedSensors = array_values(array_filter(
                $allSensors,
                static fn (array $sensor): bool => in_array($sensor['PartitionID'], $partitionIDs, true)
            ));
            $proposedBypasses = $bypassActiveSensors
                ? $this->AutomaticBypassCandidates($selectedSensors, $modeValue)
                : [];
            foreach ($partitionIDs as $partitionID) {
                if (!$this->CanArmPartition($states, $partitionID, $modeValue, $delaySeconds, $proposedBypasses)) {
                    return $debugResult = false;
                }
            }

            $this->AddAutomaticSensorBypasses($proposedBypasses);
            $now = time();
            $exitDelaySeconds = $delaySeconds ?? $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS);
            foreach ($partitionIDs as $partitionID) {
                $states[$partitionID] = AlarmPartitionRuntime::arm(
                    $states[$partitionID],
                    $modeValue,
                    $now,
                    $exitDelaySeconds,
                    $silent ?? $this->SilentByDefaultForPartition($partitionID)
                );
            }
            $this->WritePartitionRuntime($states);
            $this->SetPendingArmingClientNames($partitionIDs, $exitDelaySeconds > 0);
            $this->SetPendingArmingSources($partitionIDs, $exitDelaySeconds > 0, $source);
            $this->SchedulePartitionRuntimeTimer($states, true);
            $this->RecordAutomaticSensorBypasses($proposedBypasses, $allSensors, $modeValue);
            foreach ($partitionIDs as $partitionID) {
                $this->AppendEvent(
                    $states[$partitionID]['State'] === self::STATE_EXIT_DELAY
                        ? self::EVENT_EXIT_DELAY_STARTED
                        : self::EVENT_ARMED,
                    $source,
                    $modeValue,
                    $states[$partitionID]['State'],
                    $partitionID
                );
            }
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Disarms one enabled alarm partition. The configured main/default
     * partition represents the complete system and therefore disarms every area.
     */
    public function DisarmPartition(string $partitionID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            if ($partitionID === $this->DefaultPartitionID()) {
                return $debugResult = $this->Disarm();
            }
            $hadActivePartition = $this->HasActivePartitionState($this->ReadPartitionRuntime());
            $succeeded = $this->DisarmPartitionInternal($partitionID, '');
            $this->RunFullyDisarmedActionAfterTransition($hadActivePartition);

            return $debugResult = $succeeded;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Disarms a freely selected set of alarm partitions after validating the
     * complete selection. Including main deliberately addresses all areas.
     *
     * @param list<string> $partitionIDs
     */
    public function DisarmPartitions(array $partitionIDs): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereiche' => $partitionIDs]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionIDs = $this->ResolveEnabledPartitionIDs($partitionIDs);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            if (in_array($this->DefaultPartitionID(), $partitionIDs, true)) {
                return $debugResult = $this->Disarm();
            }
            $hadActivePartition = $this->HasActivePartitionState($this->ReadPartitionRuntime());
            foreach ($partitionIDs as $partitionID) {
                $this->DisarmPartitionInternal($partitionID, '');
            }
            $this->RunFullyDisarmedActionAfterTransition($hadActivePartition);

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Advances all persisted partition deadlines; called by the shared timer. */
    public function UpdatePartitionRuntime(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            $states = $this->ReadPartitionRuntime();
            $pendingArmingClientNames = $this->ReadPendingArmingClientNames();
            $pendingArmingSources = $this->ReadPendingArmingSources();
            $now = time();
            $newAlarms = [];
            $armedPartitions = [];
            $cancelledArming = [];
            foreach ($states as $partitionID => $state) {
                if ($partitionID !== $this->DefaultPartitionID()) {
                    if ($state['State'] === self::STATE_EXIT_DELAY && $state['Deadline'] > 0 && $state['Deadline'] <= $now) {
                        $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $partitionID);
                        $faults = $this->FaultInputsForPartition($this->ReadConfiguredFaultInputs(), $partitionID);
                        $readiness = $this->ApplyFaultBlockingToReadiness(
                            $this->EvaluateReadinessStatus($sensors, true, true, true)['readiness'],
                            $faults
                        );
                        if (!$this->IsModeReady($state['Mode'], $readiness)) {
                            $states[$partitionID] = AlarmPartitionRuntime::disarm($state);
                            $cancelledArming[$partitionID] = [
                                'Mode'   => $state['Mode'],
                                'Source' => $this->ResolveArmingBlockersForMode($state['Mode'], $sensors, $faults, true, true, true)
                            ];
                            continue;
                        }
                    }
                    $advanced = AlarmPartitionRuntime::advance($state, $now);
                    if ($state['State'] === self::STATE_EXIT_DELAY && $advanced['State'] === self::STATE_ARMED) {
                        $armedPartitions[$partitionID] = $advanced['Mode'];
                    }
                    if ($state['State'] === self::STATE_ENTRY_DELAY && $advanced['State'] === self::STATE_ALARM) {
                        $newAlarms[$partitionID] = $state['DelaySource'] !== ''
                            ? $state['DelaySource']
                            : ($state['PendingSourceID'] > 0 ? $this->ResolveVariableDisplayName($state['PendingSourceID']) : '');
                    }
                    $states[$partitionID] = $advanced;
                }
            }
            $this->WritePartitionRuntime($states);
            $this->SchedulePartitionRuntimeTimer($states);
            foreach ($cancelledArming as $partitionID => $cancellation) {
                $this->ExecuteWithVisualizationClientName(
                    $pendingArmingClientNames[$partitionID] ?? '',
                    function () use ($partitionID, $cancellation, $pendingArmingSources): void
                    {
                        $this->AppendEvent(
                            self::EVENT_ARM_CANCELLED,
                            $cancellation['Source'],
                            $cancellation['Mode'],
                            self::STATE_EXIT_DELAY,
                            $partitionID
                        );
                        $this->AppendEvent(
                            self::EVENT_DISARMED,
                            $pendingArmingSources[$partitionID] ?? '',
                            self::MODE_NONE,
                            self::STATE_DISARMED,
                            $partitionID
                        );
                    }
                );
            }
            foreach ($armedPartitions as $partitionID => $mode) {
                $this->ExecuteWithVisualizationClientName(
                    $pendingArmingClientNames[$partitionID] ?? '',
                    function () use ($partitionID, $mode, $pendingArmingSources): void
                    {
                        $this->AppendEvent(
                            self::EVENT_ARMED,
                            $pendingArmingSources[$partitionID] ?? '',
                            $mode,
                            self::STATE_ARMED,
                            $partitionID
                        );
                    }
                );
            }
            foreach ($newAlarms as $partitionID => $source) {
                $this->RecordPartitionAlarm($partitionID, $source);
                $this->AppendEvent(self::EVENT_ALARM, $source, $states[$partitionID]['Mode'], self::STATE_ALARM, $partitionID);
            }
            $this->PublishVisualizationState();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Arms one user-facing mode through the stable control API.
     *
     * Supported mode names are home, away and night. Invalid names are rejected
     * without changing the current alarm state.
     */
    public function Arm(string $mode, ?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Modus' => $mode, 'VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource($mode, $delaySeconds, $silent, $bypassActiveSensors, '');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Arms one user-facing mode and records an explicit automation source. */
    public function ArmWithSource(string $mode, ?int $delaySeconds, ?bool $silent, bool $bypassActiveSensors, string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Modus' => $mode, 'VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            $source = $this->NormalizeAutomationSource($source);
            $modeValue = AlarmStateMachine::armingModeFromName($mode);

            if ($source === null || $modeValue === null || ($delaySeconds !== null && $delaySeconds < 0)) {
                if ($source === null) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Scharfschaltung abgelehnt: Die Quellenbezeichnung ist länger als 80 Zeichen oder enthält Steuerzeichen.');
                }
                $this->PublishVisualizationState();

                return $debugResult = false;
            }

            $result = $this->ArmAllPartitions($modeValue, $delaySeconds, $silent, $bypassActiveSensors, $source);
            $this->PublishVisualizationState();

            return $debugResult = $result;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Reacts to updates and removals of configured runtime variables.
     *
     * Sensor updates keep the readiness state current and, while armed, start the
     * configured entry delay or move the state to Alarm.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowPaused: true, allowDuringResume: $SenderID !== 0 || $Message !== IPS_KERNELSTARTED);
            if (!$runtimeOperation) {
                return;
            }

            if ($this->HandleVisuToolkitMessage($SenderID, $Message)) {
                return;
            }
            if ($SenderID === 0 && $Message === IPS_KERNELSTARTED) {
                $this->InterruptWalkTest();
                // A physical action whose deadline passed while Symcon was unavailable is not replayed.
                $this->TakeDuePassageEndScripts();
                if (!$this->InitializeRuntimeSafely()) {
                    return;
                }
                $this->WriteAttributeString(
                    self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION,
                    $this->AppliedSecurityConfiguration()
                );

                return;
            }
            if (IPS_GetKernelRunlevel() !== KR_READY) {
                return;
            }
            if ($this->IsIPSViewStyleMediaUpdate($SenderID, $Message)) {
                $this->UpdateIPSViewHTML();

                return;
            }
            if ($this->IsMaintenancePaused() || !in_array($Message, [VM_UPDATE, OM_UNREGISTER], true)) {
                return;
            }

            $sensors = $this->ReadConfiguredSensors();
            $faultInputs = $this->ReadConfiguredFaultInputs();
            $isSensorVariable = $this->IsMonitoredSensorVariable($SenderID, $sensors);
            $isFaultVariable = $this->IsMonitoredFaultVariable($SenderID, $faultInputs);
            if ($isSensorVariable) {
                // MessageSink's timestamp is a sequence number, not a wall clock.
                $receivedAt = time();
            }
            if ($isSensorVariable || $isFaultVariable) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Meldung einer überwachten Quelle empfangen.', ['Variable' => $SenderID, 'Nachricht' => $Message, 'Wert' => $Message === VM_UPDATE ? ($Data[0] ?? null) : null]);
            }
            if (!$isSensorVariable && !$isFaultVariable) {
                return;
            }

            if ($Message === OM_UNREGISTER) {
                if ($isSensorVariable || $isFaultVariable) {
                    $this->EvaluateSensorAvailability($sensors);
                    $this->EvaluateFaultInputs($faultInputs);
                    $this->RefreshAutomaticSensorBypasses($sensors);
                    $this->NormalizePassageRuntime($sensors);
                    $this->UpdateReadinessFromSensors($this->SensorsForPartition($sensors, $this->DefaultPartitionID()));
                    $this->PublishVisualizationState();
                }
                $this->SynchronizeSensorMessages($sensors, $faultInputs);
                $this->SynchronizeConfigurationReferences($sensors, $faultInputs);
                return;
            }

            if ($isFaultVariable) {
                $this->EvaluateFaultInputs($faultInputs);
            }
            if ($isSensorVariable) {
                $this->EvaluateSensorAvailability($sensors);
                $this->RefreshAutomaticSensorBypasses($sensors);
                $this->ProcessExpiredPassageGrants($sensors);
                $this->ProcessPassageSensorUpdate($SenderID, $sensors);
            }
            $this->UpdateReadinessFromSensors(
                $this->SensorsForPartition($sensors, $this->DefaultPartitionID())
            );
            if ($isSensorVariable) {
                $this->HandleNonDefaultPartitionSensorUpdate($SenderID, $sensors);
            }
            if ($this->ReadAlarmState() === self::STATE_ALARM) {
                if ($isSensorVariable) {
                    $this->HandleDefaultPartitionAlarmRetrigger(
                        $SenderID,
                        $this->SensorsForPartition($sensors, $this->DefaultPartitionID())
                    );
                }
                $this->PublishVisualizationState();

                return;
            }
            if (!$isSensorVariable) {
                $this->PublishVisualizationState();

                return;
            }
            $defaultSensors = $this->SensorsForPartition($sensors, $this->DefaultPartitionID());
            if ($this->HandleAlwaysActiveSensorUpdate($SenderID, $defaultSensors)) {
                $this->PublishVisualizationState();

                return;
            }

            $this->HandleSensorUpdateWhileArmed($SenderID, $defaultSensors);
            $this->PublishVisualizationState();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if (!$debugFailed && ($isSensorVariable ?? false)) {
                $this->ObserveWalkTest($sensors, $SenderID, $Message, $Data, $receivedAt);
            }
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Re-evaluates every configured sensor and fault variable.
     *
     * The public method is used by the module timer and can also be called
     * manually for diagnostics. Missing or unreadable sensor variables become
     * persistent system faults but never trigger the main alarm by themselves.
     */
    public function CheckSensorIntegrity(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            if (IPS_GetKernelRunlevel() !== KR_READY) {
                return;
            }

            $sensors = $this->ReadConfiguredSensors();
            $faultInputs = $this->ReadConfiguredFaultInputs();
            $this->SynchronizeSensorMessages($sensors, $faultInputs);
            $this->SynchronizeConfigurationReferences($sensors, $faultInputs);
            $this->EvaluateSensorAvailability($sensors);
            $this->EvaluateFaultInputs($faultInputs);
            $this->RefreshAutomaticSensorBypasses($sensors);
            $this->UpdateReadinessFromSensors($this->SensorsForPartition($sensors, $this->DefaultPartitionID()));
            $this->PublishVisualizationState();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Executes weekly automatic-arming schedules due in the current local minute.
     *
     * A persistent execution key makes the operation at-most-once across repeated
     * timer calls, ApplyChanges() and Symcon restarts within the same minute.
     */
    public function CheckAutomaticArming(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return;
            }

            if (IPS_GetKernelRunlevel() !== KR_READY) {
                return;
            }

            $this->ExecuteAutomaticArmingAt(time());
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Arms the system in Home mode when every sensor assigned to Home is ready.
     */
    public function ArmHome(?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource('home', $delaySeconds, $silent, $bypassActiveSensors, '');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Arms the system in Home mode and records an explicit automation source. */
    public function ArmHomeWithSource(?int $delaySeconds, ?bool $silent, bool $bypassActiveSensors, string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource('home', $delaySeconds, $silent, $bypassActiveSensors, $source);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Arms the system in Away mode when every sensor assigned to Away is ready.
     */
    public function ArmAway(?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource('away', $delaySeconds, $silent, $bypassActiveSensors, '');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Arms the system in Away mode and records an explicit automation source. */
    public function ArmAwayWithSource(?int $delaySeconds, ?bool $silent, bool $bypassActiveSensors, string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource('away', $delaySeconds, $silent, $bypassActiveSensors, $source);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Arms the system in Night mode when every sensor assigned to Night is ready.
     */
    public function ArmNight(?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource('night', $delaySeconds, $silent, $bypassActiveSensors, '');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Arms the system in Night mode and records an explicit automation source. */
    public function ArmNightWithSource(?int $delaySeconds, ?bool $silent, bool $bypassActiveSensors, string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['VerzögerungSekunden' => $delaySeconds, 'Still' => $silent, 'AktiveSensorenÜberbrücken' => $bypassActiveSensors]);
        try {
            return $debugResult = $this->ArmWithSource('night', $delaySeconds, $silent, $bypassActiveSensors, $source);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Disarms the system and clears the selected arming mode.
     */
    public function Disarm(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            return $debugResult = $this->DisarmInternal('');
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Disarms the system through a trusted automation and records its authenticated source.
     *
     * The source is audit attribution, not authentication. Callers must verify the
     * external access credential before invoking this method.
     */
    public function DisarmWithSource(string $source): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            $source = $this->NormalizeAutomationSource($source, true);
            if ($source === null) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Unscharfschaltung abgelehnt: Die Quellenbezeichnung ist leer, länger als 80 Zeichen oder enthält Steuerzeichen.');
                return $debugResult = false;
            }

            return $debugResult = $this->DisarmInternal($source);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Disarms the system after validating the optional numeric disarm code.
     *
     * An empty configured code keeps code validation disabled. This method is
     * intended for user-facing controls; trusted automations can continue to use
     * Disarm() directly.
     */
    public function DisarmWithCode(string $code): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            $userName = $this->AuthorizedDisarmUser($code);
            if ($userName === false) {
                return $debugResult = false;
            }

            return $debugResult = $this->DisarmInternal($userName);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Temporarily releases one explicitly approved sensor in the main area for
     * exactly one trigger-and-restore cycle while the area remains armed.
     */
    public function GrantPassage(int $variableID, int $timeoutSeconds = 60): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Variable' => $variableID, 'FreigabeSekunden' => $timeoutSeconds]);
        try {
            return $debugResult = $this->GrantPassagePartition($this->DefaultPartitionID(), $variableID, $timeoutSeconds);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Temporarily releases one explicitly approved sensor in one alarm partition. */
    public function GrantPassagePartition(
        string $partitionID,
        int $variableID,
        int $timeoutSeconds = 60
    ): bool {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if ($variableID <= 0 || $timeoutSeconds < 1 || $timeoutSeconds > self::MAX_PASSAGE_TIMEOUT_SECONDS) {
                return $debugResult = false;
            }
            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }

            $sensors = $this->ReadConfiguredSensors();
            $this->ProcessExpiredPassageGrants($sensors);
            $runtime = $this->ReadPartitionRuntime();
            $partitionState = $runtime[$partitionID];
            if (!in_array($partitionState['State'], [self::STATE_ARMED, self::STATE_ENTRY_DELAY], true)
                || !AlarmStateMachine::isArmingMode($partitionState['Mode'])) {
                return $debugResult = false;
            }

            $passages = $this->ReadPassageRuntime();
            if (array_key_exists($partitionID, $passages)) {
                return $debugResult = false;
            }

            $sensor = $this->FindPassageSensorInList(
                $sensors,
                $partitionID,
                $variableID,
                $partitionState['Mode']
            );
            if ($sensor === null) {
                return $debugResult = false;
            }
            $triggered = $this->GetSensorTriggerState($sensor);
            if ($triggered === null) {
                return $debugResult = false;
            }
            if ($partitionState['State'] === self::STATE_ENTRY_DELAY
                && $partitionState['PendingSourceID'] !== $variableID) {
                return $debugResult = false;
            }

            $acknowledgesEntryDelay = $partitionState['State'] === self::STATE_ENTRY_DELAY;
            if ($acknowledgesEntryDelay) {
                $this->CancelPartitionEntryDelayForPassage($partitionID, $runtime);
            }
            $phase = $triggered || $acknowledgesEntryDelay
                ? self::PASSAGE_PHASE_TRIGGERED
                : self::PASSAGE_PHASE_WAITING;
            $deadline = time() + $timeoutSeconds;
            $passages[$partitionID] = [
                'VariableID' => $variableID,
                'Phase'      => $phase,
                'Deadline'   => $deadline
            ];
            $this->WritePassageRuntime($passages);
            if ($sensor['SensorType'] === self::SENSOR_TYPE_OPENING) {
                $this->QueuePassageEndScript($variableID, $deadline, [$partitionID => $partitionState['Mode']]);
            }
            $this->SchedulePassageRuntimeTimer($passages);
            $source = $this->ResolveSensorDisplayName($sensor);
            $this->AppendEvent(
                self::EVENT_PASSAGE_GRANTED,
                $source,
                $partitionState['Mode'],
                self::STATE_ARMED,
                $partitionID
            );
            if ($phase === self::PASSAGE_PHASE_TRIGGERED) {
                $this->AppendEvent(
                    self::EVENT_PASSAGE_STARTED,
                    $source,
                    $partitionState['Mode'],
                    self::STATE_ARMED,
                    $partitionID
                );
            }
            if ($phase === self::PASSAGE_PHASE_TRIGGERED && !$triggered) {
                $this->ProcessPassageSensorUpdate($variableID, $sensors);
            }
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Grants the same sensor passage in several areas as one transaction.
     * No passage is created when any selected area fails validation.
     *
     * @param list<string> $partitionIDs
     */
    public function GrantPassagePartitions(array $partitionIDs, int $variableID, int $timeoutSeconds = 60): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereiche' => $partitionIDs, 'Variable' => $variableID, 'FreigabeSekunden' => $timeoutSeconds]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if ($variableID <= 0 || $timeoutSeconds < 1 || $timeoutSeconds > self::MAX_PASSAGE_TIMEOUT_SECONDS) {
                return $debugResult = false;
            }
            try {
                $partitionIDs = $this->ResolveEnabledPartitionIDs($partitionIDs);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }

            $sensors = $this->ReadConfiguredSensors();
            $this->ProcessExpiredPassageGrants($sensors);
            $runtime = $this->ReadPartitionRuntime();
            $passages = $this->ReadPassageRuntime();
            $prepared = [];
            foreach ($partitionIDs as $partitionID) {
                $partitionState = $runtime[$partitionID];
                if (!in_array($partitionState['State'], [self::STATE_ARMED, self::STATE_ENTRY_DELAY], true)
                    || !AlarmStateMachine::isArmingMode($partitionState['Mode'])
                    || array_key_exists($partitionID, $passages)) {
                    return $debugResult = false;
                }
                $sensor = $this->FindPassageSensorInList($sensors, $partitionID, $variableID, $partitionState['Mode']);
                $triggered = $sensor === null ? null : $this->GetSensorTriggerState($sensor);
                if ($sensor === null || $triggered === null
                    || ($partitionState['State'] === self::STATE_ENTRY_DELAY
                        && $partitionState['PendingSourceID'] !== $variableID)) {
                    return $debugResult = false;
                }
                $prepared[$partitionID] = [
                    'Sensor'                => $sensor,
                    'Triggered'             => $triggered,
                    'AcknowledgesEntryDelay'=> $partitionState['State'] === self::STATE_ENTRY_DELAY,
                    'Mode'                  => $partitionState['Mode']
                ];
            }

            $deadline = time() + $timeoutSeconds;
            foreach ($prepared as $partitionID => $entry) {
                if ($entry['AcknowledgesEntryDelay']) {
                    $this->CancelPartitionEntryDelayForPassage($partitionID, $runtime);
                    $runtime = $this->ReadPartitionRuntime();
                }
                $phase = $entry['Triggered'] || $entry['AcknowledgesEntryDelay']
                    ? self::PASSAGE_PHASE_TRIGGERED
                    : self::PASSAGE_PHASE_WAITING;
                $passages[$partitionID] = [
                    'VariableID' => $variableID,
                    'Phase'      => $phase,
                    'Deadline'   => $deadline
                ];
                $source = $this->ResolveSensorDisplayName($entry['Sensor']);
                $this->AppendEvent(self::EVENT_PASSAGE_GRANTED, $source, $entry['Mode'], self::STATE_ARMED, $partitionID);
                if ($phase === self::PASSAGE_PHASE_TRIGGERED) {
                    $this->AppendEvent(self::EVENT_PASSAGE_STARTED, $source, $entry['Mode'], self::STATE_ARMED, $partitionID);
                }
            }
            $this->WritePassageRuntime($passages);
            if (array_filter($prepared, static fn (array $entry): bool => $entry['Sensor']['SensorType'] !== self::SENSOR_TYPE_OPENING) === []) {
                $this->QueuePassageEndScript($variableID, $deadline, array_map(
                    static fn (array $entry): int => $entry['Mode'],
                    $prepared
                ));
            }
            $this->SchedulePassageRuntimeTimer($passages);
            if (array_filter($prepared, static fn (array $entry): bool => $entry['AcknowledgesEntryDelay'] && !$entry['Triggered']) !== []) {
                $this->ProcessPassageSensorUpdate($variableID, $sensors);
            }
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Processes expired passage releases; called by the persistent timer. */
    public function UpdatePassageRuntime(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            if (IPS_GetKernelRunlevel() !== KR_READY) {
                return;
            }
            $sensors = $this->ReadConfiguredSensors();
            $this->ProcessExpiredPassageGrants($sensors);
            $this->RunDuePassageEndScripts($sensors);
            $this->PublishVisualizationState();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Temporarily bypasses one configured arming sensor for the next arming cycle.
     *
     * Bypassing is only allowed while disarmed. 24/7 sensors cannot be bypassed.
     * The bypass survives ApplyChanges and restarts, but is cleared automatically
     * when the system is disarmed after an arming cycle.
     */
    public function BypassSensor(int $variableID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Variable' => $variableID]);
        try {
            return $debugResult = $this->BypassSensorPartition($this->DefaultPartitionID(), $variableID);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Temporarily bypasses one sensor in exactly one alarm partition. */
    public function BypassSensorPartition(string $partitionID, int $variableID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID, 'Variable' => $variableID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            $runtime = $this->ReadPartitionRuntime();
            if ($runtime[$partitionID]['State'] !== self::STATE_DISARMED || $variableID <= 0) {
                return $debugResult = false;
            }

            $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $partitionID);
            $bypassable = false;
            foreach ($sensors as $sensor) {
                if (
                    $sensor['Enabled']
                    && !$sensor['AlwaysActive']
                    && $sensor['VariableID'] === $variableID
                    && $this->IsSensorUsedForArming($sensor)
                ) {
                    $bypassable = true;
                    break;
                }
            }

            if (!$bypassable) {
                return $debugResult = false;
            }

            $assignments = $this->ReadBypassedSensorAssignments();
            $assignments[] = $this->SensorBypassKey($partitionID, $variableID);
            $this->WriteBypassedSensorAssignments($assignments);
            $allSensors = $this->ReadConfiguredSensors();
            $this->UpdateBypassedSensorStatus($allSensors);
            $this->UpdateReadinessFromSensors($this->SensorsForPartition($allSensors, $this->DefaultPartitionID()));
            $this->AppendEvent(
                self::EVENT_SENSOR_BYPASSED,
                $this->ResolveSensorNameByVariableID($variableID, $sensors),
                self::MODE_NONE,
                self::STATE_DISARMED,
                $partitionID
            );
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Removes one temporary sensor bypass while the system is disarmed.
     */
    public function RemoveSensorBypass(int $variableID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Variable' => $variableID]);
        try {
            return $debugResult = $this->RemoveSensorBypassPartition($this->DefaultPartitionID(), $variableID);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Removes one temporary bypass from exactly one alarm partition. */
    public function RemoveSensorBypassPartition(string $partitionID, int $variableID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID, 'Variable' => $variableID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            $runtime = $this->ReadPartitionRuntime();
            if ($runtime[$partitionID]['State'] !== self::STATE_DISARMED || $variableID <= 0) {
                return $debugResult = false;
            }

            $assignments = $this->ReadBypassedSensorAssignments();
            $key = $this->SensorBypassKey($partitionID, $variableID);
            if (!in_array($key, $assignments, true)) {
                return $debugResult = false;
            }

            $this->WriteBypassedSensorAssignments(
                array_values(array_filter(
                    $assignments,
                    static fn (string $assignment): bool => $assignment !== $key
                ))
            );

            $sensors = $this->ReadConfiguredSensors();
            $this->UpdateBypassedSensorStatus($sensors);
            $this->UpdateReadinessFromSensors($this->SensorsForPartition($sensors, $this->DefaultPartitionID()));
            $this->AppendEvent(
                self::EVENT_SENSOR_BYPASS_REMOVED,
                $this->ResolveSensorNameByVariableID($variableID, $sensors),
                self::MODE_NONE,
                self::STATE_DISARMED,
                $partitionID
            );
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Clears every temporary sensor bypass while the system is disarmed.
     */
    public function ClearSensorBypasses(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if ($this->IsSecurityConfigurationLocked()) {
                return $debugResult = false;
            }

            $hadBypasses = $this->AllBypassedSensorAssignments() !== [];
            $this->ClearSensorBypassesInternal();
            if ($hadBypasses) {
                $this->AppendEvent(self::EVENT_SENSOR_BYPASSES_CLEARED);
            }
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Clears temporary sensor bypasses belonging to one disarmed partition. */
    public function ClearSensorBypassesPartition(string $partitionID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            $runtime = $this->ReadPartitionRuntime();
            if ($runtime[$partitionID]['State'] !== self::STATE_DISARMED) {
                return $debugResult = false;
            }

            $sensors = $this->ReadConfiguredSensors();
            if (!$this->ClearSensorBypassesPartitionInternal($partitionID, $sensors)) {
                return $debugResult = true;
            }
            $this->AppendEvent(self::EVENT_SENSOR_BYPASSES_CLEARED, '', self::MODE_NONE, self::STATE_DISARMED, $partitionID);
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Clears the stored alarm memory after the active alarm has ended.
     *
     * The memory deliberately survives disarming so the last alarm source remains
     * visible until it is acknowledged explicitly.
     */
    public function ClearAlarmMemory(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            return $debugResult = $this->ClearCompleteSystemAlarmMemory();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Clears the acknowledged alarm memory of one partition. */
    public function ClearAlarmMemoryPartition(string $partitionID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            if ($partitionID === $this->DefaultPartitionID()) {
                return $debugResult = $this->ClearCompleteSystemAlarmMemory();
            }
            $runtime = $this->ReadPartitionRuntime();
            if ($runtime[$partitionID]['State'] === self::STATE_ALARM) {
                return $debugResult = false;
            }
            $states = $this->ReadPartitionAlarmStates();
            $hadMemory = $states[$partitionID]['MemoryActive'];
            $states[$partitionID] = AlarmPartitionAlarmRegistry::clearMemory($states[$partitionID]);
            $this->WritePartitionAlarmStates($states);
            $this->SynchronizePartitionAlarmSummary($states);
            if ($hadMemory) {
                $this->AppendEvent(
                    self::EVENT_ALARM_MEMORY_CLEARED,
                    '',
                    $runtime[$partitionID]['Mode'],
                    $runtime[$partitionID]['State'],
                    $partitionID
                );
            }
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Returns the persistent security-event history as JSON, newest event first.
     */
    public function GetEventHistory(): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = json_encode(
                $this->ReadEventHistory(),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Exports a filtered, read-only snapshot of the bounded security-event history.
     * Zero timestamps and an empty event type disable the corresponding filter.
     */
    public function ExportEventHistory(
        string $format = 'json',
        int $fromTimestamp = 0,
        int $toTimestamp = 0,
        string $eventType = ''
    ): string {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = AlarmEventHistoryExporter::export(
                $this->ReadEventHistory(),
                $format,
                $fromTimestamp,
                $toTimestamp,
                $eventType
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Clears the persistent security-event history.
     */
    public function ClearEventHistory(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->ClearPersistentJsonCache(self::ATTRIBUTE_EVENT_HISTORY);
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Stops the active alarm output without disarming the system.
     *
     * The Alarm state and alarm memory remain latched until the user disarms or
     * acknowledges them separately. The configured reset action is executed at
     * most once per alarm cycle.
     */
    public function ResetAlarmOutput(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = $this->ResetAlarmOutputPartition($this->DefaultPartitionID());
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Resets one partition output while retaining other active partition outputs. */
    public function ResetAlarmOutputPartition(string $partitionID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            $runtime = $this->ReadPartitionRuntime();
            if ($runtime[$partitionID]['State'] !== self::STATE_ALARM) {
                return $debugResult = false;
            }
            $actionSucceeded = $this->ResetPartitionAlarmOutputInternal($partitionID);
            $this->PublishVisualizationState();

            return $debugResult = $actionSucceeded;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Resets a false alarm, clears its memory and re-arms the ready area. */
    public function ResetFalseAlarm(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            return $debugResult = $this->ResetFalseAlarmPartition($this->DefaultPartitionID());
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Resets a false alarm in one area without changing any other area. */
    public function ResetFalseAlarmPartition(string $partitionID): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            try {
                $partitionID = $this->ResolveEnabledPartitionID($partitionID);
            } catch (UnexpectedValueException) {
                return $debugResult = false;
            }
            $runtime = $this->ReadPartitionRuntime();
            if (!$this->CanRearmPartition($partitionID, $runtime[$partitionID] ?? null)) {
                return $debugResult = false;
            }

            $this->ResetPartitionAlarmOutputInternal($partitionID);
            $states = $this->ReadPartitionAlarmStates();
            $states[$partitionID] = AlarmPartitionAlarmRegistry::clearMemory($states[$partitionID]);
            $this->WritePartitionAlarmStates($states);
            $this->SynchronizePartitionAlarmSummary($states);
            $this->RearmPartitionAfterAlarm($partitionID, $runtime);
            $this->AppendEvent(
                self::EVENT_FALSE_ALARM_RESET,
                '',
                $runtime[$partitionID]['Mode'],
                self::STATE_ARMED,
                $partitionID
            );
            $this->PublishVisualizationState();

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Resets a false alarm in one area after validating the configured disarm code. */
    public function ResetFalseAlarmPartitionWithCode(string $partitionID, string $code): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Bereich' => $partitionID]);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if ($this->AuthorizedDisarmUser($code) === false) {
                return $debugResult = false;
            }

            return $debugResult = $this->ResetFalseAlarmPartition($partitionID);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Stops only the escalation actions marked as signal generators.
     *
     * It deliberately keeps the alarm output, alarm memory and all other
     * escalation actions active so a user can silence a siren while retaining
     * lights or other measures needed to assess the situation.
     */
    public function StopSignalGenerator(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if (!AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']) {
                return $debugResult = false;
            }

            $this->WriteAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED, 1);
            $stopped = $this->ResetExecutedAlarmEscalationActions(true);
            if (!$stopped) {
                $stopped = $this->ResetConfiguredSignalGeneratorActions();
            }
            if (!$stopped) {
                $this->WriteAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED, 0);
            } else {
                $this->SetSignalGeneratorActive(false);
            }
            $this->PublishVisualizationState();

            return $debugResult = $stopped;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Stops signal generators after validating the configured disarm code. */
    public function StopSignalGeneratorWithCode(string $code): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation();
            if (!$runtimeOperation) {
                return $debugResult = false;
            }

            if ($this->AuthorizedDisarmUser($code) === false) {
                return $debugResult = false;
            }

            return $debugResult = $this->StopSignalGenerator();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Completes the configured alarm duration, resets its actions and optionally
     * re-arms ready areas in their previous mode.
     */
    public function CompleteAlarmDuration(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            $states = $this->ReadPartitionAlarmStates();
            $expiredPartitionIDs = AlarmPartitionAlarmRegistry::expiredOutputPartitionIDs($states, time());
            if ($expiredPartitionIDs === []) {
                $earliestDeadline = 0;
                foreach ($states as $state) {
                    if ($state['OutputActive'] && $state['OutputDeadline'] > 0
                        && ($earliestDeadline === 0 || $state['OutputDeadline'] < $earliestDeadline)) {
                        $earliestDeadline = $state['OutputDeadline'];
                    }
                }
                foreach ($states as $partitionID => $state) {
                    if ($earliestDeadline > 0 && $state['OutputActive'] && $state['OutputDeadline'] === $earliestDeadline) {
                        $expiredPartitionIDs[] = $partitionID;
                    }
                }
                if ($expiredPartitionIDs === []) {
                    $this->SchedulePartitionAlarmOutputTimer($states);
                    return;
                }
            }
            $before = AlarmPartitionAlarmRegistry::aggregate($states);
            foreach ($expiredPartitionIDs as $partitionID) {
                $states[$partitionID] = AlarmPartitionAlarmRegistry::resetOutput($states[$partitionID]);
                $runtime = $this->ReadPartitionRuntime();
                $this->AppendEvent(
                    self::EVENT_ALARM_OUTPUT_RESET,
                    '',
                    $runtime[$partitionID]['Mode'],
                    $runtime[$partitionID]['State'],
                    $partitionID
                );
            }
            $this->WritePartitionAlarmStates($states);
            $this->SynchronizePartitionAlarmSummary($states);
            $this->SchedulePartitionAlarmOutputTimer($states);
            $after = AlarmPartitionAlarmRegistry::aggregate($states);
            if ($before['OutputActive'] && !$after['OutputActive']) {
                $this->ResetExecutedAlarmEscalationActions();
                $this->StopAlarmEscalation();
            } elseif ($after['OutputActive']) {
                $activeModes = $this->ActiveAlarmModes($states);
                $this->ResetExecutedAlarmEscalationActions(false, $activeModes, $this->ActiveAlarmContexts($states));
                if (!in_array('normal', $activeModes, true)) {
                    $this->SetSignalGeneratorActive(false);
                }
                $this->ProcessAlarmEscalation();
            }
            if ($this->ReadBooleanProperty(self::PROPERTY_AUTO_REARM_AFTER_ALARM)) {
                $runtime = $this->ReadPartitionRuntime();
                foreach ($expiredPartitionIDs as $partitionID) {
                    $this->RearmPartitionAfterAlarm($partitionID, $runtime);
                }
            }
            $this->PublishVisualizationState();
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Completes the instance-form test when its original deadline is due. */
    public function ProcessSignalGeneratorTest(): void
    {
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        $failed = true;
        try {
            if (!$this->FinishSignalGeneratorTest(whenDue: true)) {
                $this->SetTimerInterval(self::TIMER_SIGNAL_GENERATOR_TEST, 100);
            }
            $failed = false;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, null, $failed, true);
        }
    }

    /** Executes every due notification step of the current global alarm cycle. */
    public function ProcessAlarmEscalation(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            $states = $this->ReadPartitionAlarmStates();
            if (AlarmPartitionAlarmRegistry::aggregate($states)['OutputActive']) {
                // Reset the test first. The reset action may itself call back into the alarm system.
                if (!$this->FinishSignalGeneratorTest(forAlarm: true)) {
                    $this->SetTimerInterval(self::TIMER_ALARM_ESCALATION, 100);

                    return;
                }
                $states = $this->ReadPartitionAlarmStates();
            }
            if (!AlarmPartitionAlarmRegistry::aggregate($states)['OutputActive']) {
                $this->ResetExecutedAlarmEscalationActions();
                $this->StopAlarmEscalation();

                return;
            }

            $runtime = AlarmEscalationPlan::runtime(
                $this->ReadPersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME)
            );
            if ($runtime === null) {
                $this->SetTimerInterval(self::TIMER_ALARM_ESCALATION, 0);

                return;
            }

            $steps = $this->ReadConfiguredAlarmEscalationSteps();
            $activeModes = $this->ActiveAlarmModes($states);
            $activeContexts = $this->ActiveAlarmContexts($states);
            if ($this->IsConfiguredPushNotificationDue($runtime, time(), $activeModes)) {
                // Persist first so a restart or transport error cannot send the same alarm twice.
                $runtime['PushNotificationSent'] = true;
                $this->WritePersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME, $runtime);
                if ($this->PostConfiguredAlarmNotification($this->ConfiguredNotificationApplicability(self::PROPERTY_PUSH_NOTIFICATION_APPLICABLE_TO))) {
                    $this->AppendEvent(
                        self::EVENT_ALARM_NOTIFICATION_SENT,
                        $this->Translate('Symcon push notification'),
                        null,
                        null,
                        ''
                    );
                }
            }
            if ($runtime['PushoverNotificationSent']
                && !$this->ConfiguredNotificationAppliesTo(self::PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO, $activeModes)) {
                $this->CancelConfiguredPushoverEmergencyNotification();
            }
            if ($this->IsConfiguredPushoverNotificationDue($runtime, time(), $activeModes)) {
                // Persist first so a restart or transport error cannot send the same alarm twice.
                $runtime['PushoverNotificationSent'] = true;
                $this->WritePersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME, $runtime);
                if ($this->PostConfiguredPushoverNotification($this->ConfiguredNotificationApplicability(self::PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO))) {
                    $this->AppendEvent(
                        self::EVENT_ALARM_NOTIFICATION_SENT,
                        $this->Translate('Pushover notification'),
                        null,
                        null,
                        ''
                    );
                }
            }
            $signalGeneratorStateChanged = false;
            foreach (AlarmEscalationPlan::dueSteps($steps, $runtime, time(), $activeModes, $activeContexts) as $due) {
                // Persist first so action errors, ApplyChanges or a restart cannot repeat this action.
                $runtime['ExecutedStepKeys'][] = $due['Key'];
                if ($due['Action']['SignalGenerator']
                    && $this->ReadAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED) === 1) {
                    $this->WritePersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME, $runtime);
                    continue;
                }
                $runtime['ExecutedActions'][] = [
                    'Key'               => $due['Key'],
                    'StepName'          => $due['Step']['Name'],
                    'ActionName'        => $due['Action']['Name'],
                    'ResetMode'         => $due['Action']['ResetMode'],
                    'ResetAction'       => $due['Action']['ResetAction'],
                    'SignalGenerator'   => $due['Action']['SignalGenerator'],
                    'ApplicableTo'      => $due['Action']['ApplicableTo'],
                    'ApplicableSources' => $due['Action']['ApplicableSources'],
                    'Action'            => $due['Action']['Action']
                ];
                $this->WritePersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME, $runtime);
                $result = AlarmActionExecutor::execute(
                    true,
                    $due['Action']['Action'],
                    fn (string $actionID, array $parameters): bool => $this->RunAlarmInterfaceAction($actionID, $parameters)
                );
                if ($result['Error'] !== null) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die konfigurierte Aktion ist fehlgeschlagen.', ['Stufe' => $due['Step']['Name'], 'Aktion' => $due['Action']['Name'], 'Ursache' => $this->ExplainAlarmDebugError($result['Error'])]);
                } else {
                    $stepName = trim($due['Step']['Name']);
                    $actionName = trim($due['Action']['Name']);
                    $this->AppendEvent(
                        self::EVENT_ALARM_ACTION_EXECUTED,
                        $stepName === $actionName
                            ? $actionName
                            : sprintf('%s: %s', $stepName, $actionName),
                        null,
                        null,
                        ''
                    );
                    if ($due['Action']['SignalGenerator'] && $due['Action']['ResetMode'] !== 0) {
                        $this->SetSignalGeneratorActive(true);
                        $signalGeneratorStateChanged = true;
                    }
                }
            }

            $deadline = $this->EarlierDeadline(
                $this->EarlierDeadline(
                    AlarmEscalationPlan::nextDeadline($steps, $runtime, $activeModes, $activeContexts),
                    $this->ConfiguredPushNotificationDeadline($runtime, $activeModes)
                ),
                $this->ConfiguredPushoverNotificationDeadline($runtime, $activeModes)
            );
            $this->SetTimerInterval(
                self::TIMER_ALARM_ESCALATION,
                $deadline > 0 ? max(1, $deadline - time()) * 1000 : 0
            );
            if ($signalGeneratorStateChanged) {
                $this->PublishVisualizationState();
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Completes a running exit delay. Reachable motion detectors explicitly
     * assigned to the exit route may still be active because they commonly keep
     * their Boolean trigger value set beyond the actual movement. Every other
     * sensor and blocking fault is checked strictly.
     */
    public function CompleteExitDelay(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            $this->StopDelayTimer(self::TIMER_EXIT_DELAY, self::ATTRIBUTE_EXIT_DELAY_DEADLINE);

            $state = $this->ReadAlarmState();
            $mode = $this->ReadAlarmMode();
            if ($state !== self::STATE_EXIT_DELAY) {
                $this->SetPendingArmingClientNames([$this->DefaultPartitionID()], false);
                $this->SetPendingArmingSources([$this->DefaultPartitionID()], false);
                $this->ClearDelayStatus();
                $this->PublishVisualizationState();

                return;
            }

            $clientName = $this->TakePendingArmingClientName($this->DefaultPartitionID());
            $source = $this->TakePendingArmingSource($this->DefaultPartitionID());
            $this->ExecuteWithVisualizationClientName(
                $clientName,
                function () use ($state, $mode, $source): void
                {
                    if (!AlarmStateMachine::canCompleteExitDelay($state, $mode)) {
                        $this->DisarmInternal($source);

                        return;
                    }

                    $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $this->DefaultPartitionID());
                    $this->UpdateReadinessFromSensors($sensors);
                    $faultInputs = $this->FaultInputsForPartition($this->ReadConfiguredFaultInputs(), $this->DefaultPartitionID());
                    $strictReadiness = $this->ApplyFaultBlockingToReadiness(
                        $this->EvaluateReadinessStatus($sensors, true, true, true)['readiness'],
                        $faultInputs
                    );
                    if (!$this->IsModeReady($mode, $strictReadiness)) {
                        $this->AppendEvent(
                            self::EVENT_ARM_CANCELLED,
                            $this->ResolveArmingBlockersForMode($mode, $sensors, $faultInputs, true, true, true),
                            $mode
                        );
                        $this->DisarmInternal($source);

                        return;
                    }

                    $this->ClearDelayStatus();
                    $this->SetAlarmState(self::STATE_ARMED);
                    $this->AppendEvent(self::EVENT_ARMED, $source);
                    $this->PublishVisualizationState();
                }
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Completes a running entry delay and enters the Alarm state.
     */
    public function CompleteEntryDelay(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            $pendingSourceID = $this->ReadAttributeInteger(self::ATTRIBUTE_PENDING_ALARM_SOURCE_ID);
            $this->StopDelayTimer(self::TIMER_ENTRY_DELAY, self::ATTRIBUTE_ENTRY_DELAY_DEADLINE);

            if ($this->ReadAlarmState() !== self::STATE_ENTRY_DELAY) {
                $this->ClearPendingAlarmSource();
                $this->ClearDelayStatus();
                $this->PublishVisualizationState();

                return;
            }

            $sourceSensor = $this->FindAlarmSourceSensor($pendingSourceID, $this->ReadConfiguredSensors());
            $this->EnterAlarmState($sourceSensor, $pendingSourceID);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Refreshes the user-facing countdown for a running entry or exit delay.
     *
     * The persisted deadline remains the source of truth. This one-second timer is
     * active only while a delay is running and therefore does not affect the actual
     * transition timing handled by the dedicated one-shot timers.
     */
    public function UpdateDelayStatus(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(allowDuringResume: true);
            if (!$runtimeOperation) {
                return;
            }

            $this->RefreshDelayStatus(true);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Prepares the partition choices for the bulk sensor importer. */
    public function PrepareSensorImport(string $PartitionsJson): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $partitions = AlarmPartitionRegistry::partitions($PartitionsJson);
                $rows = [];
                foreach ($partitions as $partition) {
                    if (!$partition['Enabled']) {
                        continue;
                    }
                    $rows[] = [
                        'Selected' => $partition['Default'],
                        'Name'     => $partition['Name'],
                        'ID'       => $partition['ID']
                    ];
                }
                $this->UpdateFormField('ImportPartitions', 'values', json_encode($rows, JSON_THROW_ON_ERROR));
                $this->InvalidateSensorCandidates();
            } catch (Throwable $exception) {
                $this->UpdateFormField('ImportPartitions', 'values', '[]');
                $this->UpdateFormField('ImportCandidates', 'values', '[]');
                $this->UpdateFormField('ImportSearchSummary', 'caption', $this->Translate($exception->getMessage()));
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Clears transient sensor-search results after a search criterion changed. */
    public function InvalidateSensorCandidates(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->UpdateFormField('ImportCandidates', 'values', '[]');
            $this->UpdateFormField('ImportSearchSummary', 'caption', $this->Translate('Enter a name and click Search.'));
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Updates the suggested comparison value after selecting a variable type. */
    public function UpdateSensorImportTypeForm(string $Type): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $default = match ($Type) {
                'bool'   => 'true',
                'int'    => '1',
                'float'  => '1.0',
                'string' => '',
                default  => 'true'
            };
            $this->UpdateFormField('ImportTriggerValue', 'value', $default);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Updates the suggested fault value after selecting a variable type. */
    public function UpdateFaultInputImportTypeForm(string $Type): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $default = match ($Type) {
                'bool'   => 'true',
                'int'    => '1',
                'float'  => '1.0',
                'string' => '',
                default  => 'true'
            };
            $this->UpdateFormField('FaultImportTriggerValue', 'value', $default);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Disables settings that do not apply to 24/7 sensors in the importer. */
    public function UpdateSensorImportAlwaysActiveForm(bool $AlwaysActive): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            foreach ([
                'ImportArmHome',
                'ImportArmAway',
                'ImportArmNight',
                'ImportAllowAutomaticBypass',
                'ImportAllowPassage',
                'ImportExitDelay',
                'ImportEntryDelay'
            ] as $field) {
                $this->UpdateFormField($field, 'enabled', !$AlwaysActive);
                if ($AlwaysActive) {
                    $this->UpdateFormField($field, 'value', false);
                }
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Searches matching variables for the transient bulk-import candidate list. */
    public function SearchSensorCandidates(
        string $Name,
        string $Type,
        int $RootObjectID,
        bool $IncludeHidden,
        string $SensorsJson
    ): void {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $sensors = $this->DecodeSensorImportRows($SensorsJson);
                $result = $this->FindSensorCandidates($Name, $Type, $RootObjectID, $IncludeHidden, $sensors);
                $this->UpdateFormField('ImportCandidates', 'values', json_encode($result['rows'], JSON_THROW_ON_ERROR));
                $summary = sprintf(
                    $this->Translate('%d matching variables; %d already configured.'),
                    count($result['rows']),
                    $result['existing']
                );
                if ($result['truncated']) {
                    $summary .= ' ' . $this->Translate('The search limit was reached; select a narrower root or use a more specific name.');
                }
                $this->UpdateFormField('ImportSearchSummary', 'caption', $summary);
            } catch (Throwable $exception) {
                $this->UpdateFormField('ImportCandidates', 'values', '[]');
                $this->UpdateFormField('ImportSearchSummary', 'caption', $this->Translate($exception->getMessage()));
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Adds freshly validated variable selections as draft sensor rows. */
    public function AddSensorCandidates(
        string $Name,
        string $Type,
        int $RootObjectID,
        bool $IncludeHidden,
        string $SettingsJson,
        string $SelectedPartitionsJson,
        string $ConfiguredPartitionsJson,
        string $SensorsJson,
        string $CandidatesJson
    ): string {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $settings = json_decode($SettingsJson, true, 64, JSON_THROW_ON_ERROR);
                $selectedPartitionRows = json_decode($SelectedPartitionsJson, true, 64, JSON_THROW_ON_ERROR);
                $configuredPartitions = AlarmPartitionRegistry::partitions($ConfiguredPartitionsJson);
                $sensors = $this->DecodeSensorImportRows($SensorsJson);
                $candidates = json_decode($CandidatesJson, true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($settings) || !is_array($selectedPartitionRows) || !array_is_list($selectedPartitionRows)
                    || !is_array($candidates) || !array_is_list($candidates)) {
                    throw new InvalidArgumentException('Correct the sensor import settings and search again.');
                }

                $normalizedSettings = $this->NormalizeSensorImportSettings($settings, $Type);
                $selectedPartitionIDs = $this->ResolveSensorImportPartitionIDs(
                    $selectedPartitionRows,
                    $configuredPartitions
                );
                $fresh = $this->FindSensorCandidates($Name, $Type, $RootObjectID, $IncludeHidden, $sensors);
                $selectedVariableIDs = VariableSearchHelper::ResolveSelectedVariableIDs($candidates, $fresh['rows']);
                if ($selectedVariableIDs === []) {
                    throw new InvalidArgumentException('Select at least one matching variable.');
                }
                if (count($sensors) + count($selectedVariableIDs) > 3000) {
                    throw new InvalidArgumentException('At most 3000 sensors and triggers are allowed.');
                }

                foreach ($sensors as &$sensor) {
                    unset($sensor['rowColor']);
                }
                unset($sensor);
                $candidateByID = [];
                foreach ($fresh['rows'] as $candidate) {
                    $candidateByID[$candidate['VariableID']] = $candidate;
                }
                $partitionNames = [];
                foreach ($configuredPartitions as $partition) {
                    if (in_array($partition['ID'], $selectedPartitionIDs, true)) {
                        $partitionNames[] = $partition['Name'];
                    }
                }
                foreach ($selectedVariableIDs as $variableID) {
                    $row = [
                        ...$normalizedSettings,
                        'PartitionID'    => $selectedPartitionIDs[0],
                        'PartitionNames' => implode(', ', $partitionNames),
                        'Name'           => $this->CreateImportedVariableName(
                            $variableID,
                            $candidateByID[$variableID]['Name']
                        ),
                        'VariableID'     => $variableID
                    ];
                    foreach ($configuredPartitions as $partition) {
                        $row['Partition_' . $partition['ID']] = in_array(
                            $partition['ID'],
                            $selectedPartitionIDs,
                            true
                        );
                    }
                    $sensors[] = $row;
                }

                $this->UpdateFormField('Sensors', 'values', json_encode($sensors, JSON_THROW_ON_ERROR));

                return $debugResult = '';
            } catch (Throwable $exception) {
                return $debugResult = $this->Translate($exception->getMessage());
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Prepares the alarm-partition choice for the bulk fault-input importer. */
    public function PrepareFaultInputImport(string $PartitionsJson): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $partitions = AlarmPartitionRegistry::partitions($PartitionsJson);
                $options = $this->CreatePartitionOptions($partitions);
                $defaultPartition = AlarmPartitionRegistry::defaultPartition($partitions);
                $this->UpdateFormField(
                    'FaultImportPartitionID',
                    'options',
                    json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                );
                $this->UpdateFormField('FaultImportPartitionID', 'value', $defaultPartition['ID']);
                $this->InvalidateFaultInputCandidates();
            } catch (Throwable $exception) {
                $this->UpdateFormField('FaultImportCandidates', 'values', '[]');
                $this->UpdateFormField('FaultImportSearchSummary', 'caption', $this->Translate($exception->getMessage()));
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Clears transient fault-input search results after a search criterion changed. */
    public function InvalidateFaultInputCandidates(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->UpdateFormField('FaultImportCandidates', 'values', '[]');
            $this->UpdateFormField(
                'FaultImportSearchSummary',
                'caption',
                $this->Translate('Enter a name and click Search.')
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Searches matching variables for the transient bulk fault-input list. */
    public function SearchFaultInputCandidates(
        string $Name,
        string $Type,
        int $RootObjectID,
        bool $IncludeHidden,
        string $FaultInputsJson
    ): void {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $faultInputs = $this->DecodeImportRows(
                    $FaultInputsJson,
                    'Correct the fault input list before searching.'
                );
                $result = $this->FindVariableCandidates($Name, $Type, $RootObjectID, $IncludeHidden, $faultInputs);
                $this->UpdateFormField(
                    'FaultImportCandidates',
                    'values',
                    json_encode($result['rows'], JSON_THROW_ON_ERROR)
                );
                $summary = sprintf(
                    $this->Translate('%d matching variables; %d already configured.'),
                    count($result['rows']),
                    $result['existing']
                );
                if ($result['truncated']) {
                    $summary .= ' ' . $this->Translate(
                        'The search limit was reached; select a narrower root or use a more specific name.'
                    );
                }
                $this->UpdateFormField('FaultImportSearchSummary', 'caption', $summary);
            } catch (Throwable $exception) {
                $this->UpdateFormField('FaultImportCandidates', 'values', '[]');
                $this->UpdateFormField('FaultImportSearchSummary', 'caption', $this->Translate($exception->getMessage()));
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Adds freshly validated variable selections as draft fault-input rows. */
    public function AddFaultInputCandidates(
        string $Name,
        string $Type,
        int $RootObjectID,
        bool $IncludeHidden,
        string $SettingsJson,
        string $ConfiguredPartitionsJson,
        string $FaultInputsJson,
        string $CandidatesJson
    ): string {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $settings = json_decode($SettingsJson, true, 64, JSON_THROW_ON_ERROR);
                $configuredPartitions = AlarmPartitionRegistry::partitions($ConfiguredPartitionsJson);
                $faultInputs = $this->DecodeImportRows(
                    $FaultInputsJson,
                    'Correct the fault input list before adding.'
                );
                $candidates = json_decode($CandidatesJson, true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($settings) || !is_array($candidates) || !array_is_list($candidates)) {
                    throw new InvalidArgumentException('Correct the fault input import settings and search again.');
                }

                $normalizedSettings = $this->NormalizeFaultInputImportSettings($settings, $Type, $configuredPartitions);
                $fresh = $this->FindVariableCandidates($Name, $Type, $RootObjectID, $IncludeHidden, $faultInputs);
                $selectedVariableIDs = VariableSearchHelper::ResolveSelectedVariableIDs($candidates, $fresh['rows']);
                if ($selectedVariableIDs === []) {
                    throw new InvalidArgumentException('Select at least one matching variable.');
                }
                if (count($faultInputs) + count($selectedVariableIDs) > 3000) {
                    throw new InvalidArgumentException('At most 3000 fault inputs are allowed.');
                }

                foreach ($faultInputs as &$faultInput) {
                    unset($faultInput['rowColor']);
                }
                unset($faultInput);
                $candidateByID = [];
                foreach ($fresh['rows'] as $candidate) {
                    $candidateByID[$candidate['VariableID']] = $candidate;
                }
                $partitionName = $normalizedSettings['PartitionID'];
                foreach ($configuredPartitions as $partition) {
                    if ($partition['ID'] === $normalizedSettings['PartitionID']) {
                        $partitionName = $partition['Name'];
                        break;
                    }
                }
                foreach ($selectedVariableIDs as $variableID) {
                    $faultInputs[] = [
                        ...$normalizedSettings,
                        'Name'          => $this->CreateImportedVariableName(
                            $variableID,
                            $candidateByID[$variableID]['Name']
                        ),
                        'PartitionName' => $partitionName,
                        'VariableID'    => $variableID
                    ];
                }

                $this->UpdateFormField('FaultInputs', 'values', json_encode($faultInputs, JSON_THROW_ON_ERROR));

                return $debugResult = '';
            } catch (Throwable $exception) {
                return $debugResult = $this->Translate($exception->getMessage());
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Builds the individual editor for one sensor list entry.
     *
     * Symcon supplies the selected List row as an IPSList object. The object supports
     * array-style access, while the array variant keeps the method easy to regression-test.
     *
     * @param mixed $sensor Current list row supplied by the Symcon configuration form.
     *
     * @return list<array<string,mixed>>
     */
    public function GetSensorEditForm(mixed $sensor): array
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $variableID = $this->ReadSensorEditInteger($sensor, 'VariableID', 0);
            $triggerCondition = $this->ReadSensorEditString(
                $sensor,
                'TriggerCondition',
                AlarmTriggerValue::CONDITION_EQUALS
            );
            if (!in_array($triggerCondition, [
                AlarmTriggerValue::CONDITION_EQUALS,
                AlarmTriggerValue::CONDITION_NOT_EQUALS
            ], true)) {
                $triggerCondition = AlarmTriggerValue::CONDITION_EQUALS;
            }
            $triggerValue = $this->ReadSensorEditString($sensor, 'TriggerValue', '1');
            $partitions = $this->ConfigurationFormPartitions();
            $legacyPartitionID = strtolower(trim($this->ReadSensorEditString($sensor, 'PartitionID', '')));
            if ($legacyPartitionID === '') {
                $legacyPartitionID = AlarmPartitionRegistry::defaultPartition($partitions)['ID'];
            }
            $sensorEditRow = $this->ReadSensorEditRow($sensor);
            $hasExplicitAssignments = false;
            $explicitPartitionIDs = [];
            foreach ($sensorEditRow as $key => $value) {
                if (!is_string($key) || !str_starts_with($key, 'Partition_')) {
                    continue;
                }
                $hasExplicitAssignments = true;
                $partitionID = strtolower(substr($key, strlen('Partition_')));
                if ($value === true && preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $partitionID) === 1) {
                    $explicitPartitionIDs[] = $partitionID;
                }
            }
            if (!$hasExplicitAssignments) {
                foreach ($partitions as $partition) {
                    if (!$this->SensorEditHasKey($sensor, 'Partition_' . $partition['ID'])) {
                        continue;
                    }
                    $hasExplicitAssignments = true;
                    break;
                }
            }
            $knownPartitionIDs = array_column($partitions, 'ID');
            if (!in_array($legacyPartitionID, $knownPartitionIDs, true)) {
                $hasExplicitAssignments = $hasExplicitAssignments
                    || $this->SensorEditHasKey($sensor, 'Partition_' . $legacyPartitionID);
                if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $legacyPartitionID) === 1) {
                    $partitions[] = [
                        'Enabled' => true,
                        'ID'      => $legacyPartitionID,
                        'Name'    => sprintf($this->Translate('Missing alarm partition: %s'), $legacyPartitionID),
                        'Default' => false
                    ];
                }
            }
            foreach (array_values(array_unique($explicitPartitionIDs)) as $partitionID) {
                if (in_array($partitionID, $knownPartitionIDs, true) || $partitionID === $legacyPartitionID) {
                    continue;
                }
                $partitions[] = [
                    'Enabled' => true,
                    'ID'      => $partitionID,
                    'Name'    => sprintf($this->Translate('Missing alarm partition: %s'), $partitionID),
                    'Default' => false
                ];
            }
            $partitionNamesOnChange = $this->SensorPartitionNamesOnChangeScript(
                array_column($partitions, 'ID')
            );
            $partitionFields = [];
            $partitionSelectionRow = ['PartitionID' => $legacyPartitionID];
            foreach ($partitions as $partition) {
                $selected = $hasExplicitAssignments
                    ? $this->ReadSensorEditBoolean($sensor, 'Partition_' . $partition['ID'], false)
                    : $partition['ID'] === $legacyPartitionID;
                $partitionSelectionRow['Partition_' . $partition['ID']] = $selected;
                $partitionFields[] = [
                    'type'     => 'CheckBox',
                    'name'     => 'Partition_' . $partition['ID'],
                    'caption'  => $partition['Name'],
                    'value'    => $selected,
                    'enabled'  => $partition['Enabled'] || $selected,
                    'onChange' => $partitionNamesOnChange
                ];
            }
            $alwaysActive = $this->ReadSensorEditBoolean($sensor, 'AlwaysActive', false);
            $usesNormalValue = $triggerCondition === AlarmTriggerValue::CONDITION_NOT_EQUALS;
            $triggerValueCaption = $usesNormalValue ? 'Raw normal value' : 'Raw trigger value';

            return $debugResult = [
                [
                    'type'    => 'CheckBox',
                    'name'    => 'Enabled',
                    'caption' => $this->Translate('Enabled')
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'Name',
                    'caption' => $this->Translate('Name')
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'PartitionID',
                    'value'   => $legacyPartitionID,
                    'visible' => false
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'PartitionNames',
                    'value'   => $this->SensorPartitionNames($partitionSelectionRow),
                    'visible' => false
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Select every alarm partition that should monitor this sensor.')
                ],
                ...$partitionFields,
                [
                    'type'     => 'SelectVariable',
                    'name'     => 'VariableID',
                    'caption'  => $this->Translate('Variable'),
                    'width'    => '100%',
                    'onChange' => 'OHA_UpdateSensorTriggerValueForm($id, $VariableID, $TriggerValue);'
                ],
                [
                    'type'    => 'Select',
                    'name'    => 'SensorType',
                    'caption' => $this->Translate('Sensor type'),
                    'options' => $this->CreateSensorTypeOptions()
                ],
                [
                    'type'     => 'Select',
                    'name'     => 'TriggerCondition',
                    'caption'  => $this->Translate('Evaluation'),
                    'options'  => [
                        [
                            'caption' => $this->Translate('Trigger at selected value'),
                            'value'   => AlarmTriggerValue::CONDITION_EQUALS
                        ],
                        [
                            'caption' => $this->Translate('Trigger when different from normal value'),
                            'value'   => AlarmTriggerValue::CONDITION_NOT_EQUALS
                        ]
                    ],
                    'value'    => $triggerCondition,
                    'onChange' => 'OHA_UpdateSensorTriggerConditionForm($id, $TriggerCondition);'
                ],
                ...$this->CreateTriggerValueFormFields(
                    $variableID,
                    $triggerValue,
                    $triggerValueCaption,
                    'OHA_UpdateSensorTriggerValueForm',
                    'OHA_SetSensorTriggerValue'
                ),
                [
                    'type'    => 'CheckBox',
                    'name'    => 'ArmHome',
                    'caption' => $this->Translate('Home'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'ArmHome', false),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'ArmAway',
                    'caption' => $this->Translate('Away'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'ArmAway', true),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'ArmNight',
                    'caption' => $this->Translate('Night'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'ArmNight', false),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'     => 'CheckBox',
                    'name'     => 'AlwaysActive',
                    'caption'  => $this->Translate('24/7 active'),
                    'onChange' => 'OHA_UpdateSensorAlwaysActiveForm($id, $AlwaysActive);'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'AllowAutomaticBypass',
                    'caption' => $this->Translate('Allow automatic bypass'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'AllowAutomaticBypass', false),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Only an explicit arming override can bypass this sensor while it is triggered. Monitoring resumes when it returns to normal.')
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'AllowPassage',
                    'caption' => $this->Translate('Allow temporary passage'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'AllowPassage', false),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Trusted automations may release this sensor for one passage while its alarm partition remains armed.')
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'ExitDelay',
                    'caption' => $this->Translate('Exit route (Away only)'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'ExitDelay', false),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'EntryDelay',
                    'caption' => $this->Translate('Entry delay'),
                    'value'   => !$alwaysActive && $this->ReadSensorEditBoolean($sensor, 'EntryDelay', false),
                    'enabled' => !$alwaysActive
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'RetriggerAlarm',
                    'caption' => $this->Translate('Retrigger alarm while active')
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Use this for motion detectors or other sensors that should restart the alarm duration and escalation actions when they trigger again during an active alarm.')
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Exit-route motion detectors may remain active through the end of a configured exit delay; all other sensors must be ready.')
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('24/7 sensors trigger immediately as normal alarms in every system state. Arming modes, entry/exit delays and temporary passage do not apply.')
                ]
            ];
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Builds an escalation editor that only contains a native reset action
     * selector when a custom reset was explicitly selected.
     *
     * @param mixed $step Current List row supplied by the Symcon configuration form.
     *
     * @return list<array<string,mixed>>
     */
    public function GetAlarmEscalationEditForm(mixed $step): array
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $resetMode = $this->ReadSensorEditInteger($step, 'ResetMode', 0);
            $action = $this->ReadSensorEditString($step, 'Action', '');
            $resetAction = $this->ReadSensorEditString($step, 'ResetAction', '');
            $signalGenerator = $this->ReadSensorEditBoolean($step, 'SignalGenerator', false);

            $actionSelector = [
                'type'     => 'SelectAction',
                'name'     => 'Action',
                'caption'  => $this->Translate('Action'),
                'targetID' => -2
            ];
            if ($action !== '') {
                $actionSelector['value'] = $action;
            }

            return $debugResult = [
                ['type' => 'CheckBox', 'name' => 'Enabled', 'caption' => $this->Translate('Enabled')],
                ['type' => 'ValidationTextBox', 'name' => 'Name', 'caption' => $this->Translate('Name')],
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'DelaySeconds',
                    'caption' => $this->Translate('Delay (seconds)'),
                    'minimum' => 0,
                    'maximum' => AlarmEscalationPlan::MAX_DELAY_SECONDS
                ],
                $actionSelector,
                [
                    'type'     => 'CheckBox',
                    'name'     => 'SignalGenerator',
                    'caption'  => $this->Translate('Signal generator'),
                    'onChange' => 'OHA_UpdateAlarmEscalationApplicabilityForm($id, $SignalGenerator);'
                ],
                [
                    'type'    => 'Select',
                    'name'    => 'ApplicableTo',
                    'caption' => $this->Translate('Run for alarm response'),
                    'options' => [
                        ['caption' => $this->Translate('Normal only'), 'value' => 'normal'],
                        ['caption' => $this->Translate('Silent only'), 'value' => 'silent'],
                        ['caption' => $this->Translate('Normal and silent'), 'value' => 'always']
                    ],
                    'value'   => $signalGenerator
                        ? 'normal'
                        : $this->ReadSensorEditString($step, 'ApplicableTo', 'always'),
                    'visible' => !$signalGenerator
                ],
                [
                    'type'    => 'Label',
                    'name'    => 'SignalGeneratorApplicabilityHint',
                    'caption' => $this->Translate('Signal generators run only during normal alarms.'),
                    'visible' => $signalGenerator
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Run for alarm source category')
                ],
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ApplyHome',
                            'caption' => $this->Translate('Home'),
                            'value'   => $this->ReadSensorEditBoolean($step, 'ApplyHome', true)
                        ],
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ApplyAway',
                            'caption' => $this->Translate('Away'),
                            'value'   => $this->ReadSensorEditBoolean($step, 'ApplyAway', true)
                        ],
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ApplyNight',
                            'caption' => $this->Translate('Night'),
                            'value'   => $this->ReadSensorEditBoolean($step, 'ApplyNight', true)
                        ],
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ApplyAlwaysActive',
                            'caption' => $this->Translate('24/7'),
                            'value'   => $this->ReadSensorEditBoolean($step, 'ApplyAlwaysActive', true)
                        ]
                    ]
                ],
                [
                    'type'     => 'Select',
                    'name'     => 'ResetMode',
                    'caption'  => $this->Translate('Reset behavior'),
                    'options'  => $this->AlarmEscalationResetModeOptions(),
                    'value'    => $resetMode,
                    'onChange' => 'OHA_UpdateAlarmEscalationResetForm($id, $ResetMode);'
                ],
                [
                    'type'  => 'ColumnLayout',
                    'name'  => 'CustomResetActionContainer',
                    'items' => $this->CustomResetActionFormItems($resetMode, $resetAction)
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Boolean values can be inverted automatically. For shutters, dimmers, scenes and other multi-value targets, select a custom reset action with the exact desired return value.')
                ],
                ...($signalGenerator ? $this->SignalGeneratorTestForm() : [])
            ];
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Builds the editor for one optional countdown or fault action. The action
     * selector exists only in the List dialog, so an empty optional action never
     * participates in validation of the surrounding configuration form.
     *
     * @param mixed $configuredAction Current List row supplied by the Symcon configuration form.
     *
     * @return list<array<string,mixed>>
     */
    public function GetOptionalActionEditForm(mixed $configuredAction): array
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $action = $this->ReadSensorEditString($configuredAction, 'Action', '');
            $actionSelector = [
                'type'     => 'SelectAction',
                'name'     => 'Action',
                'caption'  => $this->Translate('Action'),
                'targetID' => -2
            ];
            if ($action !== '') {
                $actionSelector['value'] = $action;
            }

            return $debugResult = [
                ['type' => 'CheckBox', 'name' => 'Enabled', 'caption' => $this->Translate('Enabled')],
                ['type' => 'ValidationTextBox', 'name' => 'Name', 'caption' => $this->Translate('Name')],
                $actionSelector
            ];
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Updates the custom reset selector without leaving the List edit dialog. */
    public function UpdateAlarmEscalationResetForm(int $resetMode): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->UpdateFormField(
                'CustomResetActionContainer',
                'items',
                json_encode($this->CustomResetActionFormItems($resetMode), JSON_THROW_ON_ERROR)
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Keeps the action applicability consistent with the signal-generator switch. */
    public function UpdateAlarmEscalationApplicabilityForm(bool $signalGenerator): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            if ($signalGenerator) {
                $this->UpdateFormField('ApplicableTo', 'value', 'normal');
            }
            $this->UpdateFormField('ApplicableTo', 'visible', !$signalGenerator);
            $this->UpdateFormField('SignalGeneratorApplicabilityHint', 'visible', $signalGenerator);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Refreshes the Symcon display value after a sensor variable or raw value changes. */
    public function UpdateSensorTriggerValueForm(int $variableID, string $triggerValue): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Variable' => $variableID]);
        try {
            $this->UpdateTriggerValueForm($variableID, $triggerValue);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Updates the comparison-value labels after the sensor evaluation rule changes. */
    public function UpdateSensorTriggerConditionForm(string $triggerCondition): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $usesNormalValue = $triggerCondition === AlarmTriggerValue::CONDITION_NOT_EQUALS;
            $this->UpdateFormField(
                'TriggerValue',
                'caption',
                $this->Translate($usesNormalValue ? 'Raw normal value' : 'Raw trigger value')
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Updates the readable alarm-area summary before the sensor row is applied. */
    public function UpdateSensorPartitionNamesForm(string $partitionSelectionJson): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $selection = json_decode($partitionSelectionJson, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return;
            }
            if (!is_array($selection) || array_is_list($selection)) {
                return;
            }

            $sensor = [];
            foreach ($selection as $partitionID => $selected) {
                if (!is_string($partitionID) || !is_bool($selected)
                    || preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $partitionID) !== 1) {
                    continue;
                }
                $sensor['Partition_' . $partitionID] = $selected;
            }
            if ($sensor === []) {
                return;
            }

            $this->UpdateFormField('PartitionNames', 'value', $this->SensorPartitionNames($sensor));
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Updates the readable alarm-area name before a fault-input row is applied. */
    public function UpdateFaultPartitionNameForm(string $partitionID): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $partitionID = strtolower(trim($partitionID));
            if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $partitionID) !== 1) {
                return;
            }

            $this->UpdateFormField(
                'PartitionName',
                'value',
                $this->SensorPartitionNames(['PartitionID' => $partitionID])
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** Removes arming-mode and delay choices when a sensor monitors around the clock. */
    public function UpdateSensorAlwaysActiveForm(bool $alwaysActive): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            foreach (['ArmHome', 'ArmAway', 'ArmNight', 'ExitDelay', 'EntryDelay', 'AllowAutomaticBypass', 'AllowPassage'] as $fieldName) {
                if ($alwaysActive) {
                    $this->UpdateFormField($fieldName, 'value', false);
                }
                $this->UpdateFormField($fieldName, 'enabled', !$alwaysActive);
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Copies the visible trigger-value editor into the persisted TriggerValue field.
     */
    public function SetSensorTriggerValue(string $triggerValue): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->UpdateFormField('TriggerValue', 'value', $triggerValue);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Builds the individual editor for one 24/7 fault or tamper input.
     *
     * Fault inputs are independent from arming-mode sensor assignments. Their
     * trigger value is selected from the underlying Symcon variable presentation
     * in exactly the same way as normal alarm sensors.
     *
     * @param mixed $faultInput Current list row supplied by the Symcon configuration form.
     *
     * @return list<array<string,mixed>>
     */
    public function GetFaultInputEditForm(mixed $faultInput): array
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $variableID = $this->ReadSensorEditInteger($faultInput, 'VariableID', 0);
            $triggerCondition = $this->ReadSensorEditString(
                $faultInput,
                'TriggerCondition',
                AlarmTriggerValue::CONDITION_EQUALS
            );
            if (!in_array($triggerCondition, [
                AlarmTriggerValue::CONDITION_EQUALS,
                AlarmTriggerValue::CONDITION_NOT_EQUALS
            ], true)) {
                $triggerCondition = AlarmTriggerValue::CONDITION_EQUALS;
            }
            $triggerValue = $this->ReadSensorEditString($faultInput, 'TriggerValue', '1');
            $partitions = $this->ConfigurationFormPartitions();
            $partitionID = strtolower(trim($this->ReadSensorEditString($faultInput, 'PartitionID', '')));
            if ($partitionID === '') {
                $partitionID = AlarmPartitionRegistry::defaultPartition($partitions)['ID'];
            }
            $partitionOptions = $this->CreatePartitionOptions($partitions);
            if (!in_array($partitionID, array_column($partitionOptions, 'value'), true)) {
                array_unshift($partitionOptions, [
                    'caption' => sprintf($this->Translate('Missing or disabled alarm partition: %s'), $partitionID),
                    'value'   => $partitionID
                ]);
            }
            return $debugResult = [
                [
                    'type'    => 'CheckBox',
                    'name'    => 'Enabled',
                    'caption' => $this->Translate('Enabled')
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'Name',
                    'caption' => $this->Translate('Name')
                ],
                [
                    'type'     => 'Select',
                    'name'     => 'PartitionID',
                    'caption'  => $this->Translate('Alarm partition'),
                    'options'  => $partitionOptions,
                    'value'    => $partitionID,
                    'onChange' => 'OHA_UpdateFaultPartitionNameForm($id, $PartitionID);'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'PartitionName',
                    'value'   => $this->SensorPartitionNames(['PartitionID' => $partitionID]),
                    'visible' => false
                ],
                [
                    'type'     => 'SelectVariable',
                    'name'     => 'VariableID',
                    'caption'  => $this->Translate('Variable'),
                    'width'    => '100%',
                    'onChange' => 'OHA_UpdateFaultTriggerValueForm($id, $VariableID, $TriggerValue);'
                ],
                [
                    'type'    => 'Select',
                    'name'    => 'FaultType',
                    'caption' => $this->Translate('Fault type'),
                    'options' => $this->CreateFaultTypeOptions()
                ],
                [
                    'type'    => 'Select',
                    'name'    => 'TriggerCondition',
                    'caption' => $this->Translate('Rule'),
                    'value'   => $triggerCondition,
                    'options' => [
                        [
                            'caption' => $this->Translate('Trigger at selected value'),
                            'value'   => AlarmTriggerValue::CONDITION_EQUALS
                        ],
                        [
                            'caption' => $this->Translate('Trigger when different from normal value'),
                            'value'   => AlarmTriggerValue::CONDITION_NOT_EQUALS
                        ]
                    ]
                ],
                ...$this->CreateTriggerValueFormFields(
                    $variableID,
                    $triggerValue,
                    'Raw comparison value',
                    'OHA_UpdateFaultTriggerValueForm',
                    'OHA_SetFaultTriggerValue'
                ),
                [
                    'type'    => 'CheckBox',
                    'name'    => 'BlockArming',
                    'caption' => $this->Translate('Block arming')
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'TriggerAlarm',
                    'caption' => $this->Translate('Trigger alarm (24/7)')
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('Fault inputs are monitored continuously. Alarm triggering is immediate and independent of the selected arming mode.')
                ]
            ];
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Refreshes the Symcon display value after a fault variable or raw value changes. */
    public function UpdateFaultTriggerValueForm(int $variableID, string $triggerValue): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Variable' => $variableID]);
        try {
            $this->UpdateTriggerValueForm($variableID, $triggerValue);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Copies the visible fault-value editor into the persisted TriggerValue field.
     */
    public function SetFaultTriggerValue(string $triggerValue): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->UpdateFormField('TriggerValue', 'value', $triggerValue);
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * Permanently deletes the retained status variables of a removed alarm area.
     * This method is called only by the explicitly confirmed form action.
     */
    public function DeleteRetainedPartitionStatusVariables(string $partitionID): bool
    {
        $partitionID = trim($partitionID);
        foreach ($this->ReadConfiguredPartitions() as $partition) {
            if ($partition['ID'] === $partitionID) {
                throw new RuntimeException($this->Translate(
                    'The status variables cannot be deleted because this alarm area is configured again.'
                ));
            }
        }

        $registry = $this->ReadPartitionStatusVariableRegistry();
        if (!isset($registry[$partitionID]) || !$registry[$partitionID]['Orphaned']) {
            return false;
        }

        foreach ($this->PartitionStatusVariableIdents($partitionID) as $ident) {
            $this->UnregisterVariable($ident);
        }
        unset($registry[$partitionID]);
        $this->WritePersistentJsonCache(self::ATTRIBUTE_PARTITION_STATUS_VARIABLES, $registry);
        if (method_exists($this, 'ReloadForm')) {
            $this->ReloadForm();
        }

        return true;
    }

    /** Generates a fresh read-only report without credentials, input values or action payloads. */
    public function ExportConfigurationCheck(): string
    {
        $this->RequireCommissioningAdmin();
        $report = $this->BuildConfigurationCheck();
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Konfigurationsprüfung für JSON-Export abgeschlossen.', [
            'Fehler' => $report['Errors'], 'Warnungen' => $report['Warnings']
        ]);

        return json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Returns the current or most recently completed walk test without variable IDs or raw values. */
    public function ExportWalkTest(): string
    {
        $this->RequireCommissioningAdmin();
        $test = $this->CurrentWalkTest();
        if ($test === []) {
            throw new RuntimeException($this->Translate('No walk test to export.'));
        }

        return json_encode(AlarmWalkTest::report($test), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /** Internal deadline timer. An early or stale callback cannot end a newer test. */
    public function ProcessWalkTest(): void
    {
        $this->UpdateWalkTest('deadline');
    }

    /** Adapts legacy helper diagnostics to the alarm envelope without changing vendored sources. */
    protected function SendDebug(string $Message, string $Data, int $Format): bool
    {
        if (str_starts_with($Message, 'OpenHomeAlarm | ')) {
            return parent::SendDebug($Message, $Data, $Format);
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $standalone = $this->alarmDebugCalls === [];
        if ($standalone) {
            $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        }
        try {
            $this->AlarmDebug($trace[1]['function'] ?? 'Modulhilfe', (int) ($trace[0]['line'] ?? __LINE__), 'FEHLER', 'Die gemeinsame Modulhilfe konnte den Vorgang nicht abschließen.', [
                'Quelldatei' => basename((string) ($trace[0]['file'] ?? 'module.php')),
                'Ursache'    => $this->ExplainAlarmDebugError($Data)
            ]);
        } finally {
            if ($standalone) {
                $this->EndAlarmDebug(__FUNCTION__, __LINE__, null, false, true);
            }
        }
        return true;
    }

    /**
     * The HTML dashboard uses semantic colors. Keep all native overrides registered.
     * @return list<string>
     */
    protected function IPSViewStyleNativeFamilyNames(): array
    {
        return [];
    }

    /** @return list<string> All nine mapped tile roles. */
    protected function VisualizationThemeFormColorRoles(): array
    {
        return array_keys(self::VISUALIZATION_THEME_COLORS);
    }

    /** @return list<string> All dashboard colors, including the event history. */
    protected function IPSViewStyleFormColorRoles(): array
    {
        return array_keys(self::IPSVIEW_STYLE_COLOR_PROPERTIES);
    }

    /**
     * Handles the authenticated action bridge used by the IPSView HTML-Box.
     */
    protected function ProcessHookData(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            if ($this->IsExternalAlarmEventHookRequest()) {
                $this->ProcessExternalAlarmEventHook();

                return;
            }

            if (!$this->IsIPSViewHTMLPageEnabled()) {
                $this->OutputIPSViewResponse(['Error' => 'IPSView is disabled.'], 404);

                return;
            }

            $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
            if ($requestMethod === 'GET') {
                if (($_GET['view'] ?? null) !== 'dashboard') {
                    $this->OutputIPSViewResponse(['Error' => 'Method not allowed.'], 405);

                    return;
                }

                $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
                if ($token === '' || !hash_equals($this->IPSViewToken(), $token)) {
                    $this->OutputIPSViewResponse(['Error' => 'Unauthorized.'], 403);

                    return;
                }

                $this->OutputIPSViewHTMLResponse($this->RenderVisualizationHTML(true));

                return;
            }

            if ($requestMethod !== 'POST') {
                $this->OutputIPSViewResponse(['Error' => 'Method not allowed.'], 405);

                return;
            }

            $request = $_POST;
            if ($request === []) {
                parse_str((string) file_get_contents('php://input'), $request);
            }

            $token = is_string($request['token'] ?? null) ? $request['token'] : '';
            if ($token === '' || !hash_equals($this->IPSViewToken(), $token)) {
                $this->OutputIPSViewResponse(['Error' => 'Unauthorized.'], 403);

                return;
            }

            $action = is_string($request['action'] ?? null) ? $request['action'] : '';
            if ($action === 'GetState') {
                $payload = $this->ControlStatePayload();
                if (is_string($request['paletteVersion'] ?? null)) {
                    $version = $this->IPSViewPaletteVersion();
                    if ($version !== $request['paletteVersion']) {
                        $payload['PaletteVersion'] = $version;
                        $payload['PaletteStyle'] = $this->IPSViewDashboardStyle();
                    }
                }
                $this->OutputIPSViewResponse($payload);

                return;
            }

            $rawValue = $request['value'] ?? 'null';
            $value = null;
            if (is_string($rawValue)) {
                try {
                    $value = json_decode($rawValue, true, 32, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $this->OutputIPSViewResponse(['Error' => 'Invalid value.'], 400);

                    return;
                }
            }

            try {
                $interaction = $this->ExecuteVisualizationActionForClient(
                    $action,
                    $value,
                    $request['clientName'] ?? null
                );
                $this->OutputIPSViewResponse($this->ControlStatePayload($interaction));
            } catch (InvalidArgumentException $exception) {
                $this->OutputIPSViewResponse(['Error' => $exception->getMessage()], 400);
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die IPSView-Anfrage konnte nicht verarbeitet werden.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);
                $this->OutputIPSViewResponse(['Error' => 'Action failed.'], 500);
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /** @param array<string,string|int> $parameters */
    protected function PerformPushoverRequest(string $url, array $parameters): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            if (!function_exists('curl_init')) {
                throw new RuntimeException('The PHP cURL extension required for Pushover is unavailable.');
            }

            $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'HTTPS-Anfrage an Pushover wird gesendet.', ['Schnittstelle' => 'Pushover', 'Operation' => str_starts_with($url, self::PUSHOVER_RECEIPTS_URL) ? 'Notfallbenachrichtigung beenden' : 'Nachricht senden', 'Priorität' => $parameters['priority'] ?? null]);
            $handle = curl_init($url);
            if ($handle === false) {
                throw new RuntimeException('The Pushover HTTPS request could not be initialized.');
            }
            $configured = curl_setopt_array($handle, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT      => 'OpenHomeAlarm'
            ]);
            if (!$configured) {
                curl_close($handle);
                throw new RuntimeException('The Pushover HTTPS request could not be configured.');
            }

            $response = curl_exec($handle);
            $error = curl_error($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'HTTPS-Anfrage an Pushover beendet.', ['HTTPStatus' => $status, 'TransportErfolgreich' => $response !== false, 'AntwortBytes' => is_string($response) ? strlen($response) : 0]);
            if ($response === false) {
                throw new RuntimeException($error !== '' ? 'Pushover transport error: ' . $error : 'Pushover transport error.');
            }
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException(sprintf('Pushover returned HTTP status %d.', $status));
            }

            return $debugResult = $response;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** Symcon WebHooks evaluate module classes with a synthetic reflection filename. */
    protected function VisualizationAssetDirectory(): string
    {
        return __DIR__ . '/visualization';
    }

    /** Clears every inactive partition memory as one complete-system transaction. */
    private function ClearCompleteSystemAlarmMemory(): bool
    {
        $runtime = $this->ReadPartitionRuntime();
        $states = $this->ReadPartitionAlarmStates();
        if (!$this->CanClearCompleteSystemAlarmMemory($runtime, $states)) {
            return false;
        }

        $hadMemory = AlarmPartitionAlarmRegistry::aggregate($states)['MemoryActive'];
        foreach ($states as $partitionID => $state) {
            $states[$partitionID] = AlarmPartitionAlarmRegistry::clearMemory($state);
        }
        $this->WritePartitionAlarmStates($states);
        $this->SynchronizePartitionAlarmSummary($states);
        if ($hadMemory) {
            $this->AppendEvent(
                self::EVENT_ALARM_MEMORY_CLEARED,
                '',
                $runtime[$this->DefaultPartitionID()]['Mode'] ?? self::MODE_NONE,
                $runtime[$this->DefaultPartitionID()]['State'] ?? self::STATE_DISARMED,
                $this->DefaultPartitionID()
            );
        }
        $this->PublishVisualizationState();

        return true;
    }

    /**
     * @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int,Silent:bool}> $runtime
     * @param array<string,array{OutputActive:bool,ForceNormal:bool,AlarmSources:list<string>,OutputDeadline:int,MemoryActive:bool,LastSource:string,LastTimestamp:int}> $alarmStates
     */
    private function CanClearCompleteSystemAlarmMemory(array $runtime, array $alarmStates): bool
    {
        foreach ($runtime as $state) {
            if ($state['State'] === self::STATE_ALARM) {
                return false;
            }
        }
        foreach ($alarmStates as $state) {
            if ($state['OutputActive']) {
                return false;
            }
        }

        return true;
    }

    private function IsMaintenancePaused(): bool
    {
        return $this->ReadAttributeInteger(self::ATTRIBUTE_MAINTENANCE_PAUSED) !== 0;
    }

    private function LockRuntimeAdmission(): string
    {
        $semaphore = 'OpenHomeAlarm.Runtime.' . ($this->InstanceID ?? 0);
        if (!IPS_SemaphoreEnter($semaphore, 1000)) {
            throw new RuntimeException($this->Translate('OpenHomeAlarm is processing another operation. Please try again.'));
        }

        return $semaphore;
    }

    /** @return array{Active:int,Switching:bool} */
    private function ReadRuntimeAdmission(): array
    {
        $data = method_exists($this, 'GetBuffer')
            ? $this->GetBuffer(self::BUFFER_RUNTIME_ADMISSION)
            : $this->localRuntimeAdmission;

        return $data === '' ? ['Active' => 0, 'Switching' => false] : json_decode($data, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array{Active:int,Switching:bool} $state */
    private function WriteRuntimeAdmission(array $state): void
    {
        $data = json_encode($state, JSON_THROW_ON_ERROR);
        if (!method_exists($this, 'SetBuffer')) {
            $this->localRuntimeAdmission = $data;
        } elseif (!$this->SetBuffer(self::BUFFER_RUNTIME_ADMISSION, $data)) {
            throw new RuntimeException('Unable to update OpenHomeAlarm runtime admission.');
        }
    }

    // Reserve the operation without holding the semaphore across configured actions.
    // An action may call back into OpenHomeAlarm.
    private function BeginRuntimeOperation(bool $allowPaused = false, bool $allowDuringResume = false, bool $requireIdle = false): bool
    {
        $semaphore = $this->LockRuntimeAdmission();
        try {
            $admission = $this->ReadRuntimeAdmission();
            $paused = $this->IsMaintenancePaused();
            if (($paused && !$allowPaused) || ($admission['Switching'] && ($paused || !$allowDuringResume))
                || ($requireIdle && $admission['Active'] > 0)) {
                return false;
            }
            $admission['Active']++;
            $this->WriteRuntimeAdmission($admission);

            return true;
        } finally {
            IPS_SemaphoreLeave($semaphore);
        }
    }

    private function EndRuntimeOperation(): void
    {
        $semaphore = $this->LockRuntimeAdmission();
        try {
            $admission = $this->ReadRuntimeAdmission();
            $admission['Active']--;
            $this->WriteRuntimeAdmission($admission);
        } finally {
            IPS_SemaphoreLeave($semaphore);
        }
    }

    private function AssertAlarmRuntimeIsIdle(): void
    {
        $names = array_column($this->ReadConfiguredPartitions(), 'Name', 'ID');
        $alarms = $this->ReadPartitionAlarmStates();
        foreach ($this->ReadPartitionRuntime() as $id => $runtime) {
            if ($runtime['State'] !== self::STATE_DISARMED || $runtime['Mode'] !== self::MODE_NONE) {
                $state = $runtime['State'] === self::STATE_DISARMED
                    ? 'Armed'
                    : match ($runtime['State']) {
                        self::STATE_EXIT_DELAY  => 'Exit delay',
                        self::STATE_ENTRY_DELAY => 'Entry delay',
                        self::STATE_ALARM       => 'Alarm',
                        default                 => 'Armed'
                    };
                throw new RuntimeException(sprintf(
                    $this->Translate('Maintenance requires all areas to be disarmed. Area "%s" is currently in state "%s". Disarm it first.'),
                    $names[$id],
                    $this->Translate($state)
                ));
            }
            if ($alarms[$id]['OutputActive']) {
                throw new RuntimeException(sprintf(
                    $this->Translate('The alarm output in area "%s" is still active. Reset it before pausing OpenHomeAlarm.'),
                    $names[$id]
                ));
            }
        }
        if ($this->GetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE) === true
            || $this->GetValue(self::IDENT_ALARM_OUTPUT_ACTIVE) === true
            || $this->ReadAttributeInteger(self::ATTRIBUTE_ALARM_OUTPUT_ACTIVE) !== 0) {
            throw new RuntimeException($this->Translate('An alarm output or signal generator is still active. Reset it before pausing OpenHomeAlarm.'));
        }
    }

    /** @return list<array<string,mixed>> */
    private function SignalGeneratorTestForm(): array
    {
        return [
            [
                'type'    => 'Label',
                'caption' => $this->Translate('To test before assigning a trigger category, leave the row disabled. Save the action and reset, apply the changes and reopen the row.')
            ],
            [
                'type'    => 'Button',
                'caption' => $this->Translate('Test signal generator'),
                'confirm' => $this->Translate('Start this signal generator? It can make noise or flash.'),
                'onClick' => 'IPS_RequestAction($id, "StartSignalGeneratorTest", json_encode([$Action, $ResetMode, $ResetAction ?? ""], JSON_THROW_ON_ERROR));'
            ],
            [
                'type'    => 'Button',
                'caption' => $this->Translate('Stop test'),
                'onClick' => 'IPS_RequestAction($id, "StopSignalGeneratorTest", true);'
            ],
            [
                'type'    => 'Label',
                'name'    => 'SignalGeneratorTestResult',
                'caption' => $this->SignalGeneratorTestResult()
            ]
        ];
    }

    private function SignalGeneratorTestResult(): string
    {
        return match ($this->ReadAttributeString(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST_RESULT)) {
            'started'       => sprintf($this->Translate('Symcon accepted the test action. Automatic reset in %d seconds.'), self::SIGNAL_GENERATOR_TEST_SECONDS),
            'start_failed'  => $this->Translate('Symcon rejected the test action. The reset action was sent as a precaution.'),
            'reset'         => $this->Translate('Symcon accepted the reset action. Check the signal generator at the device.'),
            'reset_failed'  => $this->Translate('The signal generator could not be reset. Check the device.'),
            'alarm'         => $this->Translate('A real alarm ended the signal generator test.'),
            default         => ''
        };
    }

    private function HandleSignalGeneratorTestRequest(string $ident, mixed $value): void
    {
        $notice = null;
        try {
            if (!IPS_IsAdministrator()) {
                $notice = $this->Translate('Only a Symcon administrator can test a signal generator.');
            } elseif ($ident === 'StartSignalGeneratorTest') {
                $notice = $this->StartSignalGeneratorTest($value);
            } elseif (!$this->FinishSignalGeneratorTest()) {
                $notice = $this->Translate('OpenHomeAlarm is processing another operation. Please try again.');
            }
        } catch (AlarmEscalationConfigurationException $exception) {
            $notice = $this->AlarmActionConfigurationStatusCaption($exception);
            if ($exception->reason === AlarmEscalationConfigurationException::MISSING_TRIGGER_CATEGORY) {
                $notice .= ' ' . $this->Translate('To test without a category, disable the row, apply the changes and reopen it.');
            }
        } catch (Throwable $exception) {
            // A Symcon exception can contain action parameters. Keep them out of the editor and log.
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Signalgebertest konnte nicht verarbeitet werden.', [
                'Aktion' => $ident, 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()
            ]);
            $notice = $this->Translate('Could not process the test. Check the signal generator at the device and review the saved action and reset settings.');
        }
        // A rejected request must not overwrite the persisted result of a running test.
        $this->UpdateFormField('SignalGeneratorTestResult', 'caption', $notice ?? $this->SignalGeneratorTestResult());
    }

    /** @return array{Action:string,ResetMode:int,ResetAction:string}|null */
    private function ReadSignalGeneratorTestAction(mixed $value): ?array
    {
        $selection = is_string($value) ? json_decode($value, true) : null;
        if (is_array($selection) && array_is_list($selection) && count($selection) === 3
            && is_string($selection[0]) && is_int($selection[1]) && is_string($selection[2])) {
            $requestedAction = json_decode($selection[0], true);
            $requestedReset = json_decode($selection[2], true);
            if (!is_array($requestedAction)) {
                return null;
            }
            foreach ($this->ReadConfiguredAlarmEscalationSteps() as $step) {
                foreach ($step['Actions'] as $action) {
                    // Activation and categories control automatic escalation only. Always use
                    // the saved action pair, never execute a command supplied by the editor.
                    if ($action['SignalGenerator'] && $action['Action'] !== ''
                        && $action['ResetMode'] === $selection[1]
                        && json_decode($action['Action'], true) === $requestedAction
                        && ($action['ResetMode'] !== 2 || json_decode($action['ResetAction'], true) === $requestedReset)) {
                        return $action;
                    }
                }
            }
        }

        return null;
    }

    private function SignalGeneratorTestSemaphore(): string
    {
        return 'OpenHomeAlarm.SignalGeneratorTest.' . ($this->InstanceID ?? 0);
    }

    /** Returns a form notice on refusal, otherwise the persisted result is displayed. */
    private function StartSignalGeneratorTest(mixed $value): ?string
    {
        $semaphore = $this->SignalGeneratorTestSemaphore();
        if (IPS_GetKernelRunlevel() !== KR_READY || !IPS_SemaphoreEnter($semaphore, 0)) {
            return $this->Translate('OpenHomeAlarm is processing another operation. Please try again.');
        }
        try {
            $runtimeOperation = $this->BeginRuntimeOperation(requireIdle: true);
            if (!$runtimeOperation) {
                return $this->Translate('A signal generator test requires active monitoring with all areas disarmed and no active alarm output.');
            }
            if ($this->ReadPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST) !== []) {
                return $this->Translate('A signal generator test is already pending. Stop it before starting another test.');
            }
            foreach ($this->ReadPartitionRuntime() as $area) {
                if ($area['State'] !== self::STATE_DISARMED || $area['Mode'] !== self::MODE_NONE) {
                    return $this->Translate('A signal generator test requires active monitoring with all areas disarmed and no active alarm output.');
                }
            }
            if (AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']
                || $this->GetValue(self::IDENT_ALARM_OUTPUT_ACTIVE) === true
                || $this->GetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE) === true) {
                return $this->Translate('A signal generator test requires active monitoring with all areas disarmed and no active alarm output.');
            }
            $action = $this->ReadSignalGeneratorTestAction($value);
            if ($action === null) {
                return $this->Translate('No matching saved signal generator. Select an action, mark it as a signal generator, configure the reset, apply the changes and reopen the row.');
            }
            $reset = AlarmEscalationPlan::resetAction($action);
            if ($reset === '') {
                return $this->Translate(match ($action['ResetMode']) {
                    1       => 'Automatic reset requires a Boolean action. Select and save a custom reset action for this output.',
                    2       => 'Select the custom reset action, apply the changes and reopen the row.',
                    default => 'Select a reset behavior before testing. Use automatic inversion for a Boolean value or save a custom reset action.'
                });
            }

            $pending = ['Deadline' => time() + self::SIGNAL_GENERATOR_TEST_SECONDS, 'ResetAction' => $reset];
            $this->WritePersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST, $pending);
            if ($this->ReadPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST) !== $pending
                || $this->SetTimerInterval(self::TIMER_SIGNAL_GENERATOR_TEST, self::SIGNAL_GENERATOR_TEST_SECONDS * 1000) === false) {
                $this->ClearPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST);

                return $this->Translate('Symcon could not schedule the signal generator test reset.');
            }
            $started = $this->RunSignalGeneratorTestAction($action['Action']);
            if (!$started) {
                $this->ResetSignalGeneratorTestOutput($reset, 'start_failed', false);

                return null;
            }

            $this->WriteAttributeString(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST_RESULT, 'started');

            return null;
        } finally {
            try {
                if ($runtimeOperation ?? false) {
                    $this->EndRuntimeOperation();
                }
            } finally {
                IPS_SemaphoreLeave($semaphore);
            }
        }
    }

    private function FinishSignalGeneratorTest(bool $forAlarm = false, bool $whenDue = false): bool
    {
        $semaphore = $this->SignalGeneratorTestSemaphore();
        if (!IPS_SemaphoreEnter($semaphore, 0)) {
            return false;
        }
        try {
            $pending = $this->ReadPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST);
            if ($pending === []) {
                return true;
            }
            if (!$forAlarm && AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']) {
                return false;
            }
            $remaining = ($pending['Deadline'] ?? 0) - time();
            if ($whenDue && $remaining > 0) {
                $this->SetTimerInterval(self::TIMER_SIGNAL_GENERATOR_TEST, $remaining * 1000);

                return true;
            }

            $this->ResetSignalGeneratorTestOutput($pending['ResetAction'] ?? '', $forAlarm ? 'alarm' : 'reset', $forAlarm);

            return true;
        } catch (Throwable $exception) {
            if (!$forAlarm) {
                throw $exception;
            }
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der Test konnte vor der Alarmeskalation nicht vollständig beendet werden.', [
                'Fehlertyp' => $exception::class
            ]);
            try {
                $this->SetTimerInterval(self::TIMER_SIGNAL_GENERATOR_TEST, 0);
                $this->ClearPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST);
            } catch (Throwable $cleanupException) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der ausstehende Testzustand konnte nicht entfernt werden.', [
                    'Fehlertyp' => $cleanupException::class
                ]);
            }

            return true;
        } finally {
            IPS_SemaphoreLeave($semaphore);
        }
    }

    private function ResetSignalGeneratorTestOutput(string $reset, string $success, bool $forAlarm): void
    {
        $this->SetTimerInterval(self::TIMER_SIGNAL_GENERATOR_TEST, 0);
        $resetAccepted = $reset !== '' && $this->RunSignalGeneratorTestAction($reset);
        if ($resetAccepted || $forAlarm) {
            $this->ClearPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST);
        }
        $this->WriteAttributeString(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST_RESULT, $resetAccepted ? $success : 'reset_failed');
    }

    private function RunSignalGeneratorTestAction(string $action): bool
    {
        $result = AlarmActionExecutor::execute(
            true,
            $action,
            fn (string $actionID, array $parameters): bool => $this->RunAlarmInterfaceAction($actionID, $parameters)
        );
        if (!$result['Succeeded']) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Symcon hat die Aktion des Signalgebertests abgelehnt.', [
                'Ursache' => $this->ExplainAlarmDebugError($result['Error'] ?? '')
            ]);
        }

        return $result['Succeeded'];
    }

    private function CurrentWalkTest(): array
    {
        return $this->ReadPersistentJsonCache(self::ATTRIBUTE_WALK_TEST)
            ?: $this->ReadPersistentJsonCache(self::ATTRIBUTE_LAST_WALK_TEST);
    }

    /** @return array{string,mixed,mixed} */
    private function CommissioningParameters(mixed $value): array
    {
        $parameters = is_string($value) ? json_decode($value, true, 4) : null;
        if (!is_array($parameters) || !array_is_list($parameters) || count($parameters) !== 3
            || !is_string($parameters[0]) || trim($parameters[0]) === '') {
            throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
        }
        try {
            $parameters[0] = $this->ResolveEnabledPartitionID($parameters[0]);
        } catch (UnexpectedValueException) {
            throw new InvalidArgumentException($this->Translate('Select an enabled alarm partition and apply any changes first.'));
        }

        return $parameters;
    }

    private function PopulateCommissioningForm(array &$actions): void
    {
        try {
            $options = $this->CreatePartitionOptions($this->ReadConfiguredPartitions());
        } catch (UnexpectedValueException) {
            $options = [['caption' => $this->Translate('Select an enabled alarm partition and apply any changes first.'), 'value' => '']];
        }
        $test = $this->CurrentWalkTest();
        $fields = $test !== [] ? $this->WalkTestFields($test) : [];
        foreach ($actions as &$section) {
            if (($section['name'] ?? '') !== 'Commissioning') {
                continue;
            }
            foreach ($section['items'] as &$panel) {
                if (!isset($panel['items'])) {
                    continue;
                }
                foreach ($panel['items'] as &$item) {
                    $name = $item['name'] ?? '';
                    if ($name === 'WalkTestArea' || $name === 'SimulationArea') {
                        $item['options'] = $options;
                    }
                    if ($name === 'ProbeSensor') {
                        $item['options'] = $this->SensorProbeOptions();
                    }
                    if (isset($fields[$name])) {
                        $item = array_replace($item, $fields[$name]);
                    }
                }
                unset($item);
            }
            unset($panel);
        }
    }

    private function SimulateEscalation(array $parameters): void
    {
        [$areaID, $source, $response] = $parameters;
        if (!in_array($source, AlarmEscalationPlan::ALARM_SOURCES, true)
            || !in_array($response, ['default', 'normal', 'silent'], true)) {
            throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
        }
        if ($source === 'always_active' || $response === 'default') {
            $response = $this->AlarmResponseForPartition($areaID, [], ['ForceNormal' => $source === 'always_active']);
        }
        $area = array_column($this->ReadConfiguredPartitions(), 'Name', 'ID')[$areaID];
        $duration = $this->ReadDelaySeconds(self::PROPERTY_ALARM_DURATION_SECONDS);
        $sourceName = ['home' => 'Home', 'away' => 'Away', 'night' => 'Night', 'always_active' => '24/7'][$source];
        $summary = implode(' · ', [
            $area, $this->Translate($sourceName), $this->Translate($response === 'normal' ? 'Normal' : 'Silent'),
            $duration === 0 ? $this->Translate('No automatic timeout') : sprintf($this->Translate('Alarm duration: %d seconds'), $duration)
        ]);
        try {
            $rows = AlarmEscalationSimulation::rows(
                $this->ReadConfiguredAlarmEscalationSteps(),
                $this->SimulationNotifications($response),
                $source,
                $response,
                $duration,
                $this->Translate(...)
            );
            if ($rows === []) {
                $summary .= ' ' . $this->Translate('No actions configured.');
            }
        } catch (UnexpectedValueException $error) {
            $rows = [];
            $summary = $error instanceof AlarmEscalationConfigurationException
                ? $this->AlarmActionConfigurationStatusCaption($error)
                : $this->Translate('Check the saved escalation settings.');
        }
        $this->UpdateFormField('SimulationRows', 'values', json_encode($rows, JSON_THROW_ON_ERROR));
        $this->UpdateFormField('SimulationStatus', 'caption', $summary);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Eskalationsvorschau ohne Ausführung berechnet.', ['Kategorie' => $source, 'Alarmierung' => $response, 'Zeilen' => count($rows)]);
    }

    /** Reuse the production deadlines on an isolated, unsent alarm cycle. */
    private function SimulationNotifications(string $response): array
    {
        $runtime = AlarmEscalationPlan::start(1);
        $events = [];
        if ($this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_MODE) !== 0) {
            $deadline = $this->ConfiguredPushNotificationDeadline($runtime, [$response]);
            $events[] = [
                'Name'   => $this->Translate('Symcon push notification'),
                'Delay'  => max(0, $deadline - 1),
                'Reason' => !$this->IsConfiguredPushNotificationEnabled() ? 'No tile visualization configured' : ($deadline ? '' : 'Different alarm response'),
                'Reset'  => ''
            ];
        }
        if ($this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_NOTIFICATION_MODE) !== 0) {
            $deadline = $this->ConfiguredPushoverNotificationDeadline($runtime, [$response]);
            $events[] = [
                'Name'   => $this->Translate('Pushover notification'),
                'Delay'  => max(0, $deadline - 1),
                'Reason' => !$this->IsConfiguredPushoverNotificationEnabled() ? 'Check Pushover credentials' : ($deadline ? '' : 'Different alarm response'),
                'Reset'  => $this->ConfiguredPushoverPriority() === 2 ? 'Cancel emergency retries' : ''
            ];
        }

        return $events;
    }

    private function WalkTestAllowed(): bool
    {
        if (IPS_GetKernelRunlevel() !== KR_READY || $this->IsMaintenancePaused()) {
            return false;
        }
        foreach ($this->ReadPartitionRuntime() as $area) {
            if ($area['State'] !== self::STATE_DISARMED || $area['Mode'] !== self::MODE_NONE) {
                return false;
            }
        }

        return $this->ReadAttributeInteger(self::ATTRIBUTE_ALARM_OUTPUT_ACTIVE) === 0
            && !AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']
            && !$this->GetValue(self::IDENT_ALARM_OUTPUT_ACTIVE)
            && !$this->GetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE);
    }

    private function LockWalkTest(): string
    {
        $name = 'OpenHomeAlarm.WalkTest.' . ($this->InstanceID ?? 0);
        if (!IPS_SemaphoreEnter($name, 1000)) {
            throw new RuntimeException($this->Translate('OpenHomeAlarm is processing another operation. Please try again.'));
        }

        return $name;
    }

    private function StartWalkTest(array $parameters): void
    {
        [$areaID, $minutes, $notify] = $parameters;
        if (!is_int($minutes) || $minutes < 1 || $minutes > 60 || !is_bool($notify)) {
            throw new InvalidArgumentException($this->Translate('Invalid test parameters.'));
        }
        if ($notify && !$this->IsConfiguredPushNotificationEnabled()) {
            throw new RuntimeException($this->Translate('Enable Symcon push, select a tile visualization and apply the changes first.'));
        }
        $lock = $this->LockWalkTest();
        try {
            $admitted = $this->BeginRuntimeOperation(requireIdle: true);
            if (!$admitted || !$this->WalkTestAllowed()) {
                throw new RuntimeException($this->Translate('Disarm all areas, end maintenance and reset all alarm outputs before starting a walk test.'));
            }
            $existing = $this->ReadPersistentJsonCache(self::ATTRIBUTE_WALK_TEST);
            if (($existing['Status'] ?? '') === 'running') {
                throw new RuntimeException($this->Translate('A walk test is already running. Stop it first.'));
            }
            $test = AlarmWalkTest::start(
                $this->ReadConfiguredSensors(),
                $this->ReadConfiguredFaultInputs(),
                array_column($this->ReadConfiguredPartitions(), 'Name', 'ID'),
                $areaID,
                $minutes,
                $notify,
                time(),
                $this->ResolveSensorDisplayName(...),
                $this->GetSensorTriggerState(...)
            );
            if ($test['Rows'] === []) {
                throw new RuntimeException($this->Translate('No eligible sensors in this area. Check the assignments and 24/7 inputs.'));
            }
            if ($this->SetTimerInterval(self::TIMER_WALK_TEST, $notify ? 1000 : $minutes * 60000) === false) {
                throw new RuntimeException($this->Translate('Unable to schedule the end of the walk test.'));
            }
            $this->WritePersistentJsonCache(self::ATTRIBUTE_WALK_TEST, $test);
            $this->ClearPersistentJsonCache(self::ATTRIBUTE_LAST_WALK_TEST);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Geh-Test gestartet.', ['Minuten' => $minutes, 'Zuordnungen' => count($test['Rows']), 'Push' => $notify]);
        } finally {
            IPS_SemaphoreLeave($lock);
            if ($admitted ?? false) {
                $this->EndRuntimeOperation();
            }
        }
        $this->RefreshWalkTestForm($test, true);
    }

    private function InterruptWalkTest(): void
    {
        try {
            $this->UpdateWalkTest('interrupted');
        } catch (Throwable $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Geh-Test konnte nicht unterbrochen werden.', ['Fehlertyp' => $exception::class]);
        }
    }

    private function ObserveWalkTest(array $sensors, int $variableID, int $message, array $data, int $timestamp): void
    {
        try {
            $this->UpdateWalkTest('observe', $sensors, $variableID, $message === VM_UPDATE ? ($data[0] ?? null) : null, $timestamp);
        } catch (Throwable $exception) {
            // Diagnostics may never interrupt the real sensor or alarm path.
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Geh-Test konnte die Meldung nicht auswerten.', ['Fehlertyp' => $exception::class]);
        }
    }

    private function UpdateWalkTest(string $reason, array $sensors = [], int $variableID = 0, mixed $value = null, int $timestamp = 0): void
    {
        if ($reason !== 'deadline' && $this->ReadPersistentJsonCache(self::ATTRIBUTE_WALK_TEST) === []) {
            return;
        }
        $lock = $this->LockWalkTest();
        try {
            $test = $this->ReadPersistentJsonCache(self::ATTRIBUTE_WALK_TEST);
            if (($test['Status'] ?? '') !== 'running') {
                if ($reason === 'deadline') {
                    $this->SetTimerInterval(self::TIMER_WALK_TEST, 0);
                }

                return;
            }
            $now = time();
            if ($now >= $test['Deadline']) {
                $reason = 'finished';
            } elseif ($reason === 'deadline' && $test['Notify'] && empty($test['Pending'])) {
                return;
            } elseif (($reason === 'observe' || $reason === 'deadline') && !$this->WalkTestAllowed()) {
                $reason = 'interrupted';
            } elseif ($reason === 'deadline' && !$test['Notify']) {
                $this->SetTimerInterval(self::TIMER_WALK_TEST, ($test['Deadline'] - $now) * 1000);

                return;
            }

            if ($reason === 'observe') {
                $type = $this->GetSymconVariable($variableID)['VariableType'] ?? null;
                if (!AlarmWalkTest::record($test, $sensors, $variableID, $type, $value, $timestamp)) {
                    return;
                }
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Zustandswechsel im Geh-Test erfasst.', ['Variable' => $variableID]);
            } elseif ($reason === 'deadline') {
                // Consume before dispatch. Do not hold the walk test lock during a network call.
                $message = sprintf($this->Translate('Walk test: %s triggered. No alarm.'), array_shift($test['Pending']));
            } elseif ($reason === 'notification_failed') {
                if ($timestamp !== $test['StartedAt']) {
                    return;
                }
                $test['NotificationFailed'] = true;
            } else {
                $test['Status'] = $reason;
                $test['StoppedAt'] = min($now, $test['Deadline']);
                unset($test['Pending'], $test['Confirmed']);
                $this->SetTimerInterval(self::TIMER_WALK_TEST, 0);
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Geh-Test beendet.', ['Grund' => $reason]);
            }
            if ($test['Status'] === 'running') {
                $this->WritePersistentJsonCache(self::ATTRIBUTE_WALK_TEST, $test);
            } else {
                $this->WritePersistentJsonCache(self::ATTRIBUTE_LAST_WALK_TEST, $test);
                $this->ClearPersistentJsonCache(self::ATTRIBUTE_WALK_TEST);
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        if (isset($message)) {
            if (!$this->SendCommissioningNotification($message)) {
                $this->UpdateWalkTest('notification_failed', timestamp: $test['StartedAt']);
            }

            return;
        }
        $this->RefreshWalkTestForm($test, $test['Status'] !== 'running');
    }

    private function WalkTestFields(array $test): array
    {
        $report = AlarmWalkTest::report($test);
        $status = match ($test['Status']) {
            'running'  => sprintf($this->Translate('Walk test running until %s'), date('H:i:s', $test['Deadline'])),
            'stopped'  => $this->Translate('Walk test stopped'),
            'finished' => $this->Translate('Walk test finished'),
            default    => $this->Translate('Walk test interrupted')
        };
        $caption = sprintf($this->Translate('%s · %s · %d of %d passed'), $status, $report['Area'], $report['Passed'], count($report['Sensors']));
        if ($test['NotificationFailed']) {
            $caption .= ' ' . $this->Translate('At least one test notification failed.');
        }
        $rows = $report['Sensors'];
        foreach ($rows as &$row) {
            $row['Result'] = $this->Translate($row['Result']);
            foreach (['TriggeredAt', 'ResetAt'] as $time) {
                $row[$time] = $row[$time] ? date('H:i:s', $row[$time]) : '–';
            }
        }
        unset($row);

        $running = $test['Status'] === 'running';
        $fields = [
            'WalkTestStatus'    => ['caption' => $caption],
            'WalkTestRows'      => ['values' => $rows],
            'WalkTestStart'     => ['enabled' => !$running],
            'WalkTestStartPush' => ['enabled' => !$running],
            'WalkTestStop'      => ['enabled' => $running],
            'WalkTestDownload'  => ['enabled' => true],
            'WalkTestArea'      => ['enabled' => !$running],
            'WalkTestMinutes'   => ['enabled' => !$running]
        ];
        if ($running) {
            $fields['WalkTestArea']['value'] = $test['AreaID'];
            $fields['WalkTestMinutes']['value'] = intdiv($test['Deadline'] - $test['StartedAt'], 60);
        }

        return $fields;
    }

    private function RefreshWalkTestForm(array $test, bool $updateControls): void
    {
        foreach ($this->WalkTestFields($test) as $field => $properties) {
            if (!$updateControls && isset($properties['enabled'])) {
                continue;
            }
            foreach ($properties as $parameter => $value) {
                $this->UpdateFormField($field, $parameter, is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value);
            }
        }
    }

    private function RequireCommissioningAdmin(): void
    {
        if (!IPS_IsAdministrator()) {
            throw new RuntimeException($this->Translate('Only a Symcon administrator can run commissioning tests.'));
        }
    }

    private function TestSymconPush(): void
    {
        if (!$this->IsConfiguredPushNotificationEnabled()) {
            $result = $this->Translate('Enable Symcon push, select a tile visualization and apply the changes first.');
        } elseif ($this->SendCommissioningNotification($this->Translate('Test notification from OpenHomeAlarm. No alarm.'))) {
            $result = $this->Translate('Symcon accepted the test notification. Check receipt on your device.');
        } else {
            $result = $this->Translate('Symcon could not send the test notification. Check the tile visualization and the debug log.');
        }
        $this->UpdateFormField('PushTestResult', 'caption', $result);
    }

    private function SendCommissioningNotification(string $message): bool
    {
        try {
            $accepted = $this->IsConfiguredPushNotificationEnabled() && function_exists('VISU_PostNotificationEx')
                && VISU_PostNotificationEx(
                    $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID),
                    $this->Translate('OpenHomeAlarm test'),
                    $this->ShortenPushNotificationText($message, 256),
                    'Information',
                    'digital',
                    $this->InstanceID
                ) !== false;
        } catch (Throwable $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Testnachricht konnte nicht übergeben werden.', ['Fehlertyp' => $exception::class]);

            return false;
        }
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Symcon-Push für Funktionstest angefordert.', ['Angenommen' => $accepted]);

        return $accepted;
    }

    private function SetMaintenancePaused(bool $paused): void
    {
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            throw new RuntimeException($this->Translate('Wait until Symcon has finished starting before changing maintenance mode.'));
        }
        $semaphore = $this->LockRuntimeAdmission();
        try {
            $admission = $this->ReadRuntimeAdmission();
            if ($admission['Switching'] || $admission['Active'] > 0) {
                throw new RuntimeException($this->Translate('OpenHomeAlarm is processing another operation. Please try again.'));
            }
            if ($paused === $this->IsMaintenancePaused()) {
                return;
            }
            $this->AssertAlarmRuntimeIsIdle();
            $admission['Switching'] = true;
            $this->WriteRuntimeAdmission($admission);
            try {
                if ($paused) {
                    $this->PersistMaintenancePause(true);
                }
            } catch (Throwable $exception) {
                $admission['Switching'] = false;
                $this->WriteRuntimeAdmission($admission);

                throw $exception;
            }
        } finally {
            IPS_SemaphoreLeave($semaphore);
        }

        try {
            if ($paused) {
                $this->StopRuntimeForMaintenance();
                $this->SetStatus(self::STATUS_MAINTENANCE_PAUSED);
                $this->AppendEvent(self::EVENT_MAINTENANCE_PAUSED);
            } else {
                $this->ReadConfiguredExternalAlarmSources();
                try {
                    if (!$this->InitializeRuntimeSafely(true)) {
                        throw new RuntimeException($this->Translate('OpenHomeAlarm could not resume. Check the instance status and correct the reported problem before trying again.'));
                    }
                } catch (Throwable $exception) {
                    if (!$this->IsMaintenancePaused()) {
                        $this->SetStatus(self::STATUS_INVALID_RUNTIME);
                    }
                    $this->RecoverFromFailedMaintenanceResume();
                    throw $exception;
                }
                $this->AppendEvent(self::EVENT_MAINTENANCE_RESUMED);
            }
        } finally {
            $semaphore = $this->LockRuntimeAdmission();
            try {
                $admission = $this->ReadRuntimeAdmission();
                $admission['Switching'] = false;
                $this->WriteRuntimeAdmission($admission);
            } finally {
                IPS_SemaphoreLeave($semaphore);
            }
            $isPaused = $this->IsMaintenancePaused();
            $this->UpdateFormField('PauseAlarmMonitoring', 'visible', !$isPaused);
            $this->UpdateFormField('ResumeAlarmMonitoring', 'visible', $isPaused);
            $this->UpdateFormField('MaintenanceNotice', 'visible', $isPaused);
            $this->PublishVisualizationState();
        }
    }

    private function PersistMaintenancePause(bool $paused): void
    {
        if ($this->WriteAttributeInteger(self::ATTRIBUTE_MAINTENANCE_PAUSED, $paused ? 1 : 0) === false) {
            throw new RuntimeException($this->Translate('Symcon could not save the maintenance state. Try again after checking the instance debug log.'));
        }
    }

    private function RecoverFromFailedMaintenanceResume(): void
    {
        $semaphore = $this->LockRuntimeAdmission();
        try {
            if (!$this->IsMaintenancePaused()) {
                if ($this->ReadRuntimeAdmission()['Active'] > 0) {
                    // An input may already be triggering an alarm.
                    return;
                }
                try {
                    $this->AssertAlarmRuntimeIsIdle();
                } catch (Throwable) {
                    return;
                }
                $this->PersistMaintenancePause(true);
            }
        } finally {
            IPS_SemaphoreLeave($semaphore);
        }
        $this->StopRuntimeForMaintenance();
    }

    private function StopRuntimeForMaintenance(): void
    {
        $this->InterruptWalkTest();
        foreach ([
            self::TIMER_EXIT_DELAY, self::TIMER_ENTRY_DELAY, self::TIMER_DELAY_STATUS,
            self::TIMER_ALARM_DURATION, self::TIMER_SENSOR_INTEGRITY, self::TIMER_AUTOMATIC_ARMING,
            self::TIMER_ALARM_ESCALATION, self::TIMER_PARTITION_RUNTIME, self::TIMER_PASSAGE_RUNTIME
        ] as $timer) {
            $this->SetTimerInterval($timer, 0);
        }
        $this->SynchronizeSensorMessages([]);
        $this->UpdatePendingPassageEndScripts(static fn (array $pending): array => []);
        $this->SetReadyToArm(false);
        $this->SetReadyHome(false);
        $this->SetReadyAway(false);
        $this->SetReadyNight(false);
    }

    /** @param array<string,mixed> $form */
    private function InsertMaintenanceForm(array &$form, int $position): void
    {
        $paused = $this->IsMaintenancePaused();
        $warning = $this->Translate('Monitoring is paused for all areas. This includes 24/7 sensors and fault inputs.');

        array_splice($form['elements'], $position, 0, [[
            'type'     => 'ExpansionPanel',
            'caption'  => $this->Translate('Maintenance mode'),
            'expanded' => $paused,
            'items'    => [[
                'type'    => 'Label',
                'caption' => $this->Translate('Pause this instance for maintenance. Disarm all areas and reset active alarm outputs first.')
            ], [
                'type'    => 'Button',
                'name'    => 'PauseAlarmMonitoring',
                'visible' => !$paused,
                'caption' => $this->Translate('Pause alarm monitoring'),
                'confirm' => $this->Translate('Pause monitoring for the entire instance, including 24/7 sensors and fault inputs?'),
                'onClick' => 'IPS_RequestAction($id, "SetMaintenancePaused", true);'
            ], [
                'type'    => 'Button',
                'name'    => 'ResumeAlarmMonitoring',
                'visible' => $paused,
                'caption' => $this->Translate('Resume alarm monitoring'),
                'confirm' => $this->Translate('Resume monitoring and check all current input values? An active 24/7 sensor or a newly active alarm-enabled fault can trigger an alarm immediately.'),
                'onClick' => 'IPS_RequestAction($id, "SetMaintenancePaused", false);'
            ]]
        ]]);
        array_splice($form['elements'], $position, 0, [[
            'type'    => 'Label',
            'name'    => 'MaintenanceNotice',
            'visible' => $paused,
            'caption' => $warning
        ]]);
        $form['status'][] = ['code' => self::STATUS_MAINTENANCE_PAUSED, 'icon' => 'inactive', 'caption' => $warning];
    }

    private function NormalizeAutomationSource(string $source, bool $required = false): ?string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $source) === 1) {
            return null;
        }
        $source = trim($source);
        $length = function_exists('mb_strlen') ? mb_strlen($source) : strlen($source);
        if (($required && $source === '') || $length > 80) {
            return null;
        }

        return $source;
    }

    private function IsExternalAlarmEventHookRequest(): bool
    {
        $requestURI = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';
        $path = parse_url($requestURI, PHP_URL_PATH);

        return is_string($path)
            && rtrim($path, '/') === '/hook/' . $this->ExternalAlarmEventHookAddress();
    }

    /** Handles the authenticated JSON WebHook used by external surveillance software. */
    private function ProcessExternalAlarmEventHook(): void
    {
        if (!$this->ReadBooleanProperty(self::PROPERTY_EXTERNAL_EVENT_API_ENABLED)) {
            $this->OutputExternalAlarmEventResponse([
                'ApiVersion' => AlarmExternalEvent::API_VERSION,
                'Status'     => 'api_disabled'
            ], 404);

            return;
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            header('Allow: POST');
            $this->OutputExternalAlarmEventResponse(['Error' => 'Method not allowed.'], 405);

            return;
        }

        $token = $this->ExternalAlarmEventRequestToken();
        $expectedToken = $this->ReadAttributeString(self::ATTRIBUTE_EXTERNAL_EVENT_TOKEN);
        if ($token === '' || $expectedToken === '' || !hash_equals($expectedToken, $token)) {
            $this->OutputExternalAlarmEventResponse(['Error' => 'Unauthorized.'], 403);

            return;
        }

        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
        if ($contentType !== 'application/json') {
            $this->OutputExternalAlarmEventResponse(['Error' => 'Content-Type must be application/json.'], 415);

            return;
        }

        $body = file_get_contents('php://input');
        if (!is_string($body)) {
            $this->OutputExternalAlarmEventResponse(['Error' => 'Request body could not be read.'], 400);

            return;
        }

        try {
            $event = AlarmExternalEvent::event($body, time());
            $result = $this->ProcessExternalAlarmEvent($event);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Authentifiziertes externes Alarmereignis wurde verarbeitet.', [
                'Quelle'       => $result['SourceID'],
                'Alarmbereich' => $result['PartitionID'],
                'Ergebnis'     => $result['Status']
            ]);
            $this->OutputExternalAlarmEventResponse($result, $result['Status'] === 'accepted' ? 202 : 200);
        } catch (UnexpectedValueException | InvalidArgumentException $exception) {
            $this->OutputExternalAlarmEventResponse(['Error' => $exception->getMessage()], 400);
        } catch (Throwable $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Externes Alarmereignis konnte nicht verarbeitet werden.', [
                'Ursache'     => $this->ExplainAlarmDebugError($exception->getMessage()),
                'Fehlertyp'   => $exception::class,
                'Fehlerzeile' => $exception->getLine()
            ]);
            $this->OutputExternalAlarmEventResponse(['Error' => 'External alarm event processing failed.'], 500);
        }
    }

    private function ExternalAlarmEventRequestToken(): string
    {
        $headerToken = is_string($_SERVER['HTTP_X_OPENHOMEALARM_TOKEN'] ?? null)
            ? trim($_SERVER['HTTP_X_OPENHOMEALARM_TOKEN'])
            : '';
        if ($headerToken !== '') {
            return $headerToken;
        }

        $authorization = is_string($_SERVER['HTTP_AUTHORIZATION'] ?? null)
            ? trim($_SERVER['HTTP_AUTHORIZATION'])
            : '';
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $authorization, $matches) === 1) {
            return strtolower($matches[1]);
        }

        return '';
    }

    /** @param array<string,mixed> $payload */
    private function OutputExternalAlarmEventResponse(array $payload, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');

        echo json_encode(
            array_merge(['ApiVersion' => AlarmExternalEvent::API_VERSION], $payload),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function RefreshDelayStatus(bool $runCountdownAction): void
    {
        $state = $this->ReadAlarmState();
        $deadline = match ($state) {
            self::STATE_EXIT_DELAY  => $this->ReadAttributeInteger(self::ATTRIBUTE_EXIT_DELAY_DEADLINE),
            self::STATE_ENTRY_DELAY => $this->ReadAttributeInteger(self::ATTRIBUTE_ENTRY_DELAY_DEADLINE),
            default                 => 0
        };

        if ($deadline <= 0) {
            $this->ClearDelayStatus();
            $this->PublishVisualizationState();

            return;
        }

        $restoration = AlarmTimerSchedule::restore($deadline, time());
        $this->SetDelayRemaining($restoration['RemainingSeconds']);
        if ($runCountdownAction) {
            $this->RunCountdownActionStep($deadline, $restoration['RemainingSeconds']);
        }
        $this->SetTimerInterval(self::TIMER_DELAY_STATUS, $restoration['Expired'] ? 0 : 1000);
        $this->PublishVisualizationState();
    }

    /** Returns the module-specific color mapping for the native Symcon tile. */
    private function OpenHomeAlarmTileColorGuide(): array
    {
        return $this->BuildOpenHomeAlarmColorGuide(
            'OpenHomeAlarmTileColorGuide',
            'Color mapping: OpenHomeAlarm tile',
            'The numbered example shows where the tile color fields are used. It is schematic and does not preview unsaved color changes.',
            'color-guide-tile',
            [
                ['color.background', 'Background', 'Background of the complete alarm dashboard.'],
                ['color.text', 'Primary text', 'Normal values and body text.'],
                ['color.heading', 'Headings', 'Security state and section headings.'],
                ['color.subheading', 'Subheadings and secondary text', 'Descriptions, details and secondary information.'],
                ['color.accent', 'Accent', 'Selected areas, focus rings and neutral active controls.'],
                ['color.information', 'Information', 'Border and tint of informational event history markers.'],
                ['color.success', 'Success', 'Ready and armed states.'],
                ['color.warning', 'Warning', 'Countdowns and not-ready states.'],
                ['color.danger', 'Error and danger', 'Alarms, errors and critical states.']
            ],
            'VisualizationThemeConfigurationHelper',
            false
        );
    }

    /** Returns the module-specific color mapping for the IPSView dashboard. */
    private function OpenHomeAlarmIPSViewColorGuide(): array
    {
        return $this->BuildOpenHomeAlarmColorGuide(
            'OpenHomeAlarmIPSViewColorGuide',
            'Color mapping: OpenHomeAlarm IPSView',
            'The numbered example shows where the universal IPSView color fields are used. It is schematic and does not preview unsaved color changes.',
            'color-guide-ipsview',
            [
                ['color.view_background', 'View background', 'Background of the complete HTML-Box.'],
                ['color.page_background', 'Page background', 'Information cards and content areas.'],
                ['color.label_background', 'Label background', 'Background of labels and section markers.'],
                ['color.control_background', 'Control background', 'Normal buttons, area selectors and mode cards.'],
                ['color.control_active_background', 'Active control background', 'Selected or active controls.'],
                ['color.control_inactive_background', 'Inactive control background', 'Disabled controls.'],
                ['color.text_primary', 'Primary text', 'Normal content and values.'],
                ['color.text_active', 'Active text', 'Text on selected or active controls.'],
                ['color.text_inactive', 'Inactive text', 'Text on disabled controls.'],
                ['color.label_text', 'Label text', 'Section markers and field labels.'],
                ['color.icon', 'Icon color', 'Neutral icons.'],
                ['color.border', 'Border color', 'Card, panel and control borders.'],
                ['color.line', 'Line color', 'Separators in event and diagnostic lists.'],
                ['color.popup_background', 'Popup background', 'Codepad and dialog background.'],
                ['color.popup_border', 'Popup border', 'Codepad and dialog border.'],
                ['color.accent', 'Accent color', 'Selected areas, focus rings and neutral active states.'],
                ['color.information', 'Information color', 'Border and tint of informational event history markers.'],
                ['color.positive', 'Positive status', 'Ready and armed states.'],
                ['color.warning', 'Warning status', 'Countdowns and not-ready states.'],
                ['color.critical', 'Critical status', 'Alarms, errors and critical states.'],
                ['color.shadow', 'Shadow color', 'Card and popup shadows.']
            ],
            'IPSViewStyleHelper',
            true
        );
    }

    /**
     * Builds one localized form guide while taking every field caption from the
     * same helper catalog as the actual color control.
     *
     * @param array<int,array{0:string,1:string,2:string}> $roles
     */
    private function BuildOpenHomeAlarmColorGuide(
        string $name,
        string $title,
        string $hint,
        string $asset,
        array $roles,
        string $catalog,
        bool $ipsView
    ): array {
        $german = $this->NormalizeHelperTranslationLanguage($this->ResolveHelperTranslationLanguage()) === 'de';
        $items = [
            ['type' => 'Label', 'caption' => $this->Translate($hint)],
            [
                'type'  => 'Image',
                'name'  => $name,
                'width' => '100%',
                'image' => trim($this->VisualizationAsset($asset . ($german ? '-de' : '') . '.image'))
            ]
        ];

        foreach ($roles as $index => [$key, $fallback, $description]) {
            $items[] = [
                'type'    => 'Label',
                'caption' => ($index + 1) . '. '
                    . $this->TranslateHelperText($catalog, $key, $fallback)
                    . ': ' . $this->Translate($description)
            ];
        }

        // A previously loaded status-only helper has no automatic palette.
        if (method_exists($this, 'VisuToolkitColors')) {
            $uses = [
                'ok'      => 'Ready and armed states.',
                'warning' => 'Delays, maintenance and warnings.',
                'error'   => 'Alarms, errors and critical states.',
                'neutral' => 'Disarmed areas and disarming events.',
                'info'    => 'Informational event history markers.',
                'event'   => 'Other event history markers.',
                'violet'  => 'Selected areas, focus rings and neutral active controls.'
            ];
            foreach ($this->VisuToolkitColors($ipsView) as $key => $color) {
                if ($key === 'violet' && method_exists($this, 'VisuToolkitSelectionColors') && $this->VisuToolkitSelectionColors($ipsView)) {
                    continue;
                }
                $items[] = [
                    'type'    => 'Label',
                    'caption' => $this->VisuToolkitColorLabel($key) . ' · ' . $color . ' — ' . $this->Translate($uses[$key])
                ];
            }
        }

        return [
            'type'     => 'ExpansionPanel',
            'name'     => $name . 'Panel',
            'caption'  => $this->Translate($title),
            'expanded' => false,
            'items'    => $items
        ];
    }

    /**
     * Keeps nested alarm commands on one operation without logging arguments or secrets.
     */
    private function BeginAlarmDebug(string $function, int $line, array $context = []): void
    {
        if ($this->alarmDebugCalls === []) {
            $this->alarmDebugOperation = uniqid('oha-');
            $this->alarmDebugSequence = 0;
        }
        $this->alarmDebugCalls[] = ++$this->alarmDebugSequence;
        $this->AlarmDebug($function, $line, 'START', 'Funktion gestartet.', $context);
    }

    private function EndAlarmDebug(string $function, int $line, mixed $result, bool $failed, bool $withoutReturnValue): void
    {
        $description = match (true) {
            $failed             => 'Durch Ausnahme abgebrochen.',
            $withoutReturnValue => 'Ohne Rückgabewert beendet; Einzelheiten siehe Ablauf.',
            $result === true    => 'Ja / erfolgreich.',
            $result === false   => 'Nein / abgelehnt oder fehlgeschlagen.',
            $result === null    => 'Kein Ergebnis.',
            is_string($result)  => sprintf('Text zurückgegeben (%d Bytes); Inhalt wird nicht protokolliert.', strlen($result)),
            is_array($result)   => sprintf('Liste oder Struktur zurückgegeben (%d Einträge); Inhalt wird nicht protokolliert.', count($result)),
            default             => 'Ergebnis vom Typ ' . get_debug_type($result) . '.'
        };
        $this->AlarmDebug($function, $line, 'ENDE', 'Funktion beendet.', ['Ergebnis' => $description]);
        array_pop($this->alarmDebugCalls);
    }

    /**
     * Alarm-specific envelope. Sanitization and size limits belong to the central DebugHelper.
     * Raw codes, configuration backups, action parameters and transport bodies never enter it.
     */
    private function AlarmDebug(string $function, int $line, string $event, string $message, array $context = []): void
    {
        try {
            $this->SendSafeDebug(
                sprintf('OpenHomeAlarm | %s | %s:%d', $event, $function, $line),
                [
                    'Instanz' => $this->InstanceID ?? 0,
                    'Vorgang' => $this->alarmDebugOperation,
                    'Aufruf'  => end($this->alarmDebugCalls) ?: 0,
                    'Meldung' => $message,
                    'Bezug'   => $context
                ],
                4096,
                ['code', 'pin', 'token', 'user', 'receipt', 'DisarmCode', 'DisarmCodeHash', 'PushoverApplicationToken', 'PushoverUserKey']
            );
        } catch (Throwable) {
            // Diagnostic failures must never prevent arming, disarming or alarm handling.
        }
    }

    /** Maps known alarm and transport failures without copying arbitrary exception text into logs. */
    private function ExplainAlarmDebugError(string $error): string
    {
        $causes = [
            'Visualization asset could not be loaded:'                                  => 'Eine benötigte Visualisierungsdatei konnte nicht geladen werden.',
            'Invalid locale.json:'                                                      => 'Die Übersetzungsdatei enthält ungültiges JSON.',
            'Unknown visualization action.'                                             => 'Die angeforderte Visualisierungsaktion ist unbekannt.',
            'Invalid sensor configuration JSON.'                                        => 'Die Sensorliste enthält ungültiges JSON.',
            'Sensor configuration must be a list.'                                      => 'Die Sensor-Konfiguration muss eine Liste sein.',
            'Every sensor configuration must be an object.'                             => 'Ein Eintrag der Sensorliste hat ein ungültiges Format.',
            'Sensor VariableID must not be negative.'                                   => 'Eine Sensor-Variablen-ID ist negativ.',
            'Unsupported sensor type.'                                                  => 'Ein Sensortyp wird nicht unterstützt.',
            'Unsupported sensor trigger condition.'                                     => 'Eine Sensor-Auslösebedingung wird nicht unterstützt.',
            'An identical sensor configuration can only be configured once.'            => 'Eine identische Sensor-Konfiguration ist mehrfach eingetragen.',
            'Invalid fault input configuration JSON.'                                   => 'Die Störungsliste enthält ungültiges JSON.',
            'Fault input configuration must be a list.'                                 => 'Die Störungseingänge müssen als Liste konfiguriert sein.',
            'Every fault input configuration must be an object.'                        => 'Ein Störungseingang hat ein ungültiges Format.',
            'Fault input VariableID must not be negative.'                              => 'Die Variablen-ID eines Störungseingangs ist negativ.',
            'Unsupported fault input type.'                                             => 'Ein Störungstyp wird nicht unterstützt.',
            'A fault input variable can only be configured once.'                       => 'Eine Störungsvariable ist mehrfach eingetragen.',
            'Invalid partition configuration JSON.'                                     => 'Die Bereichsliste enthält ungültiges JSON.',
            'Partition configuration must be a non-empty list.'                         => 'Die Bereichsliste ist leer oder hat ein ungültiges Format.',
            'Every partition configuration must be an object.'                          => 'Ein Bereichseintrag hat ein ungültiges Format.',
            'Invalid partition field type.'                                             => 'Ein Bereichsfeld hat einen ungültigen Datentyp.',
            'Partition IDs must use'                                                    => 'Eine Bereichs-ID entspricht nicht dem zulässigen Format.',
            'The main partition is required.'                                           => 'Der Hauptbereich main fehlt.',
            'The main partition must be enabled.'                                       => 'Der Hauptbereich main ist deaktiviert.',
            'Default partition is missing.'                                             => 'Der Standardbereich fehlt.',
            'Invalid configured action:'                                                => 'Die Aktion enthält ungültiges JSON.',
            'Configured action must decode to an object.'                               => 'Die Aktion muss als JSON-Objekt konfiguriert sein.',
            'Configured action is missing actionID or parameters.'                      => 'Der Aktion fehlen actionID oder Parameter.',
            'Configured action failed:'                                                 => 'Die Symcon-Aktionsschnittstelle hat eine Ausnahme ausgelöst.',
            'Configured action could not be started.'                                   => 'Symcon hat den Aktionsstart abgelehnt.',
            'The PHP cURL extension'                                                    => 'Die für Pushover benötigte PHP-cURL-Erweiterung fehlt.',
            'The Pushover HTTPS request could not be initialized.'                      => 'Die HTTPS-Verbindung konnte nicht initialisiert werden.',
            'The Pushover HTTPS request could not be configured.'                       => 'Die HTTPS-Verbindung konnte nicht konfiguriert werden.',
            'Pushover transport error'                                                  => 'Die HTTPS-Übertragung ist fehlgeschlagen, beispielsweise durch Verbindung, TLS oder Zeitüberschreitung.',
            'Pushover returned HTTP status'                                             => 'Pushover hat einen HTTP-Fehler geliefert; Status siehe Empfangsmeldung.',
            'Pushover returned an invalid JSON response.'                               => 'Die Pushover-Antwort enthält ungültiges JSON.',
            'Pushover returned an invalid response.'                                    => 'Die Pushover-Antwort hat ein ungültiges Format.',
            'Pushover rejected the request'                                             => 'Pushover hat die Anfrage fachlich abgelehnt.',
            'Pushover accepted the emergency notification without returning a receipt.' => 'Pushover hat für die Notfallnachricht keine Empfangskennung geliefert.'
        ];
        foreach ($causes as $prefix => $description) {
            if (str_starts_with($error, $prefix)) {
                return $description;
            }
        }

        return 'Die Verarbeitung hat ungültige Daten oder einen Laufzeitfehler gemeldet; Bezug und Fehlertyp eingrenzen.';
    }

    /** Sends configured alarm actions without exposing arbitrary script parameters. */
    private function RunAlarmInterfaceAction(string $actionID, array $parameters): bool
    {
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        $result = false;
        $failed = false;
        try {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Konfigurierte Aktion wird an Symcon übergeben.', [
                'Schnittstelle'   => 'IPS_RunAction',
                'Aktion'          => $actionID,
                'Parameteranzahl' => count($parameters),
                'Ziel'            => is_int($parameters['TARGET'] ?? null) ? $parameters['TARGET'] : null,
                'Wert'            => '[Aktionsparameter geschützt]'
            ]);
            $result = IPS_RunAction($actionID, $parameters);
            $this->AlarmDebug(__FUNCTION__, __LINE__, $result ? 'EMPFANG' : 'FEHLER', $result
                ? 'Symcon hat den Aktionsstart angenommen; die Wirkung am Ziel ist damit noch nicht bestätigt.'
                : 'Symcon hat den Aktionsstart abgelehnt.', ['Aktion' => $actionID]);
            return $result;
        } catch (Throwable $exception) {
            $failed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Symcon-Aktionsschnittstelle hat eine Ausnahme ausgelöst.', ['Fehlertyp' => $exception::class]);
            throw $exception;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $result, $failed, false);
        }
    }

    /** @param array<string,mixed> $form */
    private function InsertDetailedPartitionConfigurationStatus(array &$form): void
    {
        try {
            $this->ReadConfiguredPartitions();
        } catch (UnexpectedValueException $exception) {
            if (!isset($form['status']) || !is_array($form['status'])) {
                return;
            }
            $caption = $this->PartitionConfigurationStatusCaption($exception);
            foreach ($form['status'] as &$status) {
                if (is_array($status) && ($status['code'] ?? null) === self::STATUS_INVALID_PARTITIONS) {
                    $status['caption'] = $caption;
                    break;
                }
            }
            unset($status);
        }
    }

    /** @param array<string,mixed> $form */
    private function InsertRetainedPartitionStatusVariableCleanup(array &$form): void
    {
        $registry = $this->ReadPartitionStatusVariableRegistry();
        $orphaned = array_filter(
            $registry,
            static fn (array $entry): bool => $entry['Orphaned']
        );
        if ($orphaned === []) {
            return;
        }

        $items = [[
            'type'    => 'Label',
            'caption' => $this->Translate(
                'Status variables of removed alarm areas remain available with neutral values. Delete them only when they are no longer used by scripts, links or visualizations.'
            )
        ]];
        foreach ($orphaned as $partitionID => $entry) {
            $caption = sprintf(
                $this->Translate('Delete retained status variables for "%s" (%s)'),
                $entry['Name'],
                $partitionID
            );
            $items[] = [
                'type'    => 'Button',
                'caption' => $caption,
                'confirm' => sprintf(
                    $this->Translate(
                        'Permanently delete the four retained status variables for the removed alarm area "%s"? Existing scripts, links or visualizations may then refer to missing objects.'
                    ),
                    $entry['Name']
                ),
                'onClick' => sprintf(
                    'return OHA_DeleteRetainedPartitionStatusVariables($id, %s);',
                    var_export($partitionID, true)
                )
            ];
        }

        if (!isset($form['actions']) || !is_array($form['actions'])) {
            $form['actions'] = [];
        }
        array_unshift($form['actions'], [
            'type'     => 'ExpansionPanel',
            'caption'  => $this->Translate('Retained status variables of removed alarm areas'),
            'expanded' => true,
            'items'    => $items
        ]);
    }

    private function PartitionConfigurationStatusCaption(UnexpectedValueException $exception): string
    {
        if ($exception instanceof AlarmPartitionConfigurationException
            && $exception->reason === AlarmPartitionConfigurationException::DUPLICATE_ID) {
            return sprintf(
                $this->Translate(
                    'The partition ID "%s" already exists. Enter a different, unique ID for the new alarm partition.'
                ),
                $exception->partitionID
            );
        }

        $detail = match ($exception->getMessage()) {
            'The main partition is required.' => $this->Translate(
                'The required partition with the ID "main" is missing. Add it and keep it enabled.'
            ),
            'The main partition must be enabled.' => $this->Translate(
                'The required partition with the ID "main" is disabled. Enable it and apply the configuration again.'
            ),
            'Partition IDs must use 1 to 32 lowercase letters, digits, underscores or hyphens.' => $this->Translate(
                'At least one partition ID is invalid. Use 1 to 32 characters, start with a lowercase letter and then use only lowercase letters, digits, underscores or hyphens.'
            ),
            default => $exception->getMessage()
        };

        return sprintf($this->Translate('Alarm partition configuration is invalid: %s'), $detail);
    }

    /** @param array<string,mixed> $form */
    private function InsertDetailedSensorFaultConfigurationStatus(array &$form): void
    {
        $message = '';
        try {
            $this->ReadConfiguredSensors();
        } catch (UnexpectedValueException $exception) {
            $message = $this->ConfigurationErrorMessage('sensor', $exception);
        }
        if ($message === '') {
            try {
                $this->ReadConfiguredFaultInputs();
            } catch (UnexpectedValueException $exception) {
                $message = $this->ConfigurationErrorMessage('fault', $exception);
            }
        }
        if ($message === '' || !isset($form['status']) || !is_array($form['status'])) {
            return;
        }
        foreach ($form['status'] as &$status) {
            if (is_array($status) && ($status['code'] ?? null) === self::STATUS_INVALID_CONFIGURATION) {
                $status['caption'] = $message;
                break;
            }
        }
        unset($status);
    }

    /** @param array<string,mixed> $form */
    private function InsertDetailedAlarmActionConfigurationStatus(array &$form): void
    {
        try {
            $this->ReadConfiguredAlarmEscalationSteps();
        } catch (AlarmEscalationConfigurationException $exception) {
            if (!isset($form['status']) || !is_array($form['status'])) {
                return;
            }
            $caption = $this->AlarmActionConfigurationStatusCaption($exception);
            foreach ($form['status'] as &$status) {
                if (is_array($status) && ($status['code'] ?? null) === self::STATUS_INVALID_ALARM_ACTIONS) {
                    $status['caption'] = $caption;
                    break;
                }
            }
            unset($status);
        }
    }

    /** @param array<string,mixed> $form */
    private function InsertDetailedExternalAlarmEventConfigurationStatus(array &$form): void
    {
        try {
            $this->ReadConfiguredExternalAlarmSources();
        } catch (UnexpectedValueException $exception) {
            if (!isset($form['status']) || !is_array($form['status'])) {
                return;
            }
            foreach ($form['status'] as &$status) {
                if (is_array($status) && ($status['code'] ?? null) === self::STATUS_INVALID_EXTERNAL_EVENT_API) {
                    $status['caption'] = sprintf(
                        $this->Translate('External alarm event configuration is invalid: %s'),
                        $this->ExternalAlarmEventConfigurationErrorDetail($exception)
                    );
                    break;
                }
            }
            unset($status);
        }
    }

    private function ExternalAlarmEventConfigurationErrorDetail(UnexpectedValueException $exception): string
    {
        $message = $exception->getMessage();
        if (preg_match('/^External alarm source (\d+) must be an object\.$/', $message, $matches) === 1) {
            return sprintf($this->Translate('Entry %d is not a valid source row.'), (int) $matches[1]);
        }
        if (preg_match('/^External alarm source (\d+) contains a non-Boolean switch\.$/', $message, $matches) === 1) {
            return sprintf($this->Translate('Entry %d contains an invalid switch value.'), (int) $matches[1]);
        }
        if (preg_match('/^External alarm source (\d+) has an invalid source ID\.$/', $message, $matches) === 1) {
            return sprintf(
                $this->Translate('Entry %d has an invalid source ID. Use 1 to 128 letters, digits, dots, colons, underscores or hyphens.'),
                (int) $matches[1]
            );
        }
        if (preg_match('/^External alarm source ID "([^"]+)" is configured more than once\.$/', $message, $matches) === 1) {
            return sprintf(
                $this->Translate('The source ID "%s" is configured more than once. Assign every source ID only once.'),
                $matches[1]
            );
        }
        if (preg_match('/^External alarm source "([^"]+)" refers to a missing or disabled alarm partition "([^"]*)"\.$/', $message, $matches) === 1) {
            return sprintf(
                $this->Translate('Source "%s" refers to the missing or disabled alarm partition "%s". Select an enabled alarm partition.'),
                $matches[1],
                $matches[2]
            );
        }
        if (preg_match('/^Enabled external alarm source "([^"]+)" must allow at least one arming mode\.$/', $message, $matches) === 1) {
            return sprintf(
                $this->Translate('Enabled source "%s" has no permitted arming mode. Select Home, Away and/or Night.'),
                $matches[1]
            );
        }

        return match ($message) {
            'External alarm sources contain invalid JSON.' => $this->Translate(
                'The saved source list contains invalid JSON. Remove the defective row and add it again.'
            ),
            'External alarm sources must be a JSON list.' => $this->Translate(
                'The saved source configuration is not a list. Recreate the external sources in the instance form.'
            ),
            default => $message
        };
    }

    private function AlarmActionConfigurationStatusCaption(
        AlarmEscalationConfigurationException $exception
    ): string {
        $template = match ($exception->reason) {
            AlarmEscalationConfigurationException::MISSING_ACTION                 => 'Alarm action "%s": The row is enabled, but no action is selected. Open the row with the gear icon and select the Symcon action to execute.',
            AlarmEscalationConfigurationException::INVALID_AUTOMATIC_RESET        => 'Alarm action "%s": "Invert Boolean automatically" is selected, but the configured action does not set a Boolean value. Select "Use custom reset action" and configure the action that switches the output off or resets it.',
            AlarmEscalationConfigurationException::MISSING_CUSTOM_RESET           => 'Alarm action "%s": "Use custom reset action" is selected, but no reset action is selected. Open the row and select the action that switches the output off or resets it.',
            AlarmEscalationConfigurationException::SIGNAL_GENERATOR_WITHOUT_RESET => 'Alarm action "%s": "Signal generator" is enabled, but "Reset behavior" is set to "No reset". For a Boolean output select "Invert Boolean automatically"; otherwise select "Use custom reset action" and configure the switch-off action.',
            AlarmEscalationConfigurationException::MISSING_TRIGGER_CATEGORY       => 'Alarm action "%s": The row is enabled, but no trigger category is selected. Open the row and enable at least one of Home, Away, Night or 24/7.',
            AlarmEscalationConfigurationException::SIGNAL_GENERATOR_SILENT        => 'Alarm action "%s": A signal generator cannot be assigned to silent alarms. Signal generators operate only during normal alarms. Disable "Signal generator" if the action must also run during silent alarms.',
            AlarmEscalationConfigurationException::EMPTY_STEP                     => 'Alarm escalation step "%s": The step is enabled, but it contains no enabled alarm action. Enable and fully configure at least one action in this step, or disable the step.',
            AlarmEscalationConfigurationException::INVALID_DELAY                  => 'Alarm escalation step "%s": The delay is outside the allowed range. Enter a value from 0 to 86400 seconds.',
            default                                                               => 'Invalid alarm action configuration. Check enabled alarm actions: select an action and at least one trigger category. Signal generators require an automatic Boolean reset or a custom reset action.'
        };

        return sprintf($this->Translate($template), $exception->itemName);
    }

    /**
     * Restores the last successfully applied security settings when an update receives
     * a partially reset configuration whose remaining sensors reference missing areas.
     *
     * @param array<string,mixed> $persistence
     */
    private function RecoverLastAppliedSecurityConfiguration(array &$persistence): bool
    {
        $configuration = $persistence['configuration'] ?? null;
        if (!is_array($configuration)) {
            return false;
        }

        try {
            $this->ValidatePersistedSecurityConfiguration($configuration);

            return false;
        } catch (AlarmPartitionAssignmentException) {
            // Only a concrete missing/disabled area reference justifies an automatic rollback.
        } catch (UnexpectedValueException) {
            return false;
        }

        $attributes = $persistence['attributes'] ?? null;
        $snapshot = is_array($attributes)
            ? ($attributes[self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION] ?? null)
            : null;
        if (!is_string($snapshot) || !str_starts_with($snapshot, self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)) {
            return false;
        }

        try {
            $lastApplied = json_decode(
                substr($snapshot, strlen(self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return false;
        }
        if (!is_array($lastApplied)) {
            return false;
        }

        $recovered = $configuration;
        foreach ($lastApplied as $propertyName => $value) {
            if (!is_string($propertyName) || !array_key_exists($propertyName, $recovered)) {
                continue;
            }
            if (gettype($value) !== gettype($recovered[$propertyName])) {
                return false;
            }
            $recovered[$propertyName] = $value;
        }

        try {
            $this->ValidatePersistedSecurityConfiguration($recovered);
        } catch (UnexpectedValueException) {
            return false;
        }

        $persistence['configuration'] = $recovered;

        return true;
    }

    /** @param array<string,mixed> $configuration */
    private function ValidatePersistedSecurityConfiguration(array $configuration): void
    {
        $partitions = AlarmPartitionRegistry::partitions($this->PersistedStringConfigurationValue(
            $configuration,
            self::PROPERTY_PARTITIONS,
            self::DEFAULT_PARTITIONS_JSON
        ));
        $sensors = AlarmConfigurationNormalizer::sensors(
            $this->PersistedStringConfigurationValue($configuration, self::PROPERTY_SENSORS, '[]'),
            self::VALID_SENSOR_TYPES,
            self::SENSOR_TYPE_OPENING
        );
        foreach ($sensors as $sensor) {
            AlarmPartitionRegistry::assignedPartitionIDs(
                $sensor['PartitionIDs'],
                $partitions,
                'Sensor partition'
            );
        }

        $faultInputs = AlarmConfigurationNormalizer::faultInputs(
            $this->PersistedStringConfigurationValue($configuration, self::PROPERTY_FAULT_INPUTS, '[]'),
            self::VALID_FAULT_TYPES,
            self::FAULT_TYPE_TAMPER
        );
        foreach ($faultInputs as $faultInput) {
            AlarmPartitionRegistry::assignedPartitionID(
                $faultInput['PartitionID'],
                $partitions,
                'Fault input partition'
            );
        }

        AlarmEscalationPlan::steps($this->PersistedStringConfigurationValue(
            $configuration,
            self::PROPERTY_ALARM_ESCALATION_STEPS,
            '[]'
        ));
        AlarmArmingSchedule::schedules($this->PersistedStringConfigurationValue(
            $configuration,
            self::PROPERTY_AUTOMATIC_ARMING_SCHEDULES,
            '[]'
        ));
    }

    /** @param array<string,mixed> $configuration */
    private function PersistedStringConfigurationValue(
        array $configuration,
        string $propertyName,
        string $default
    ): string {
        $value = $configuration[$propertyName] ?? $default;
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('Configuration property %s must be a string.', $propertyName));
        }

        return $value;
    }

    /** Disarms a resolved non-default partition and records an optional user name. */
    private function DisarmPartitionInternal(string $partitionID, string $userName): bool
    {
        $states = $this->ReadPartitionRuntime();
        $wasAlarm = $states[$partitionID]['State'] === self::STATE_ALARM;
        $hadActiveState = $states[$partitionID]['State'] !== self::STATE_DISARMED
            || $states[$partitionID]['Mode'] !== self::MODE_NONE;
        if ($wasAlarm) {
            $this->ResetPartitionAlarmOutputInternal($partitionID);
        }
        $states[$partitionID] = AlarmPartitionRuntime::disarm($states[$partitionID]);
        $this->WritePartitionRuntime($states);
        $this->SchedulePartitionRuntimeTimer($states);
        $this->ClearSensorBypassesPartitionInternal($partitionID);
        $this->ClearPassageGrant($partitionID);
        if ($hadActiveState) {
            $this->AppendEvent(self::EVENT_DISARMED, $userName, self::MODE_NONE, self::STATE_DISARMED, $partitionID);
        }
        $this->PublishVisualizationState();
        return true;
    }

    /** Validates the user-facing disarm code and returns the non-sensitive event source. */
    private function AuthorizedDisarmUser(string $code): string|false
    {
        $configuredCode = trim($this->ReadPropertyString(self::PROPERTY_DISARM_CODE));
        $users = $this->ReadConfiguredDisarmUsers();
        if ($configuredCode === '' && !AlarmDisarmUserRegistry::hasEnabledCode($users)) {
            return '';
        }

        if ($configuredCode !== '' && preg_match('/^[0-9]{4,8}$/', $configuredCode) !== 1) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der konfigurierte Unscharfschaltcode hat ein ungültiges Format; Bedienung verweigert.');

            return false;
        }

        $codeProtection = $this->ReadDisarmCodeProtectionStatus();
        if ($codeProtection['Locked']) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Code-Eingabe ist vorübergehend gesperrt; Bedienung verweigert.');

            return false;
        }

        $userName = AlarmDisarmUserRegistry::matchingUser($code, $users);
        $legacyCodeMatches = $configuredCode !== '' && hash_equals($configuredCode, trim($code));
        if ($userName === null && !$legacyCodeMatches) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der eingegebene Code wurde abgelehnt; der Fehlversuch wird gezählt.');
            $this->AppendEvent(self::EVENT_DISARM_CODE_REJECTED);
            $codeProtection = $this->RegisterRejectedDisarmCode($codeProtection);
            if ($codeProtection['Locked']) {
                $this->AppendEvent(self::EVENT_DISARM_CODE_LOCKED);
            }

            return false;
        }

        return $userName ?? '';
    }

    /** Applies the normal code protection before disarming one visualization partition. */
    private function DisarmPartitionWithCode(string $partitionID, string $code): bool
    {
        try {
            $partitionID = $this->ResolveEnabledPartitionID($partitionID);
        } catch (UnexpectedValueException) {
            return false;
        }
        $userName = $this->AuthorizedDisarmUser($code);
        if ($userName === false) {
            return false;
        }
        if ($partitionID === $this->DefaultPartitionID()) {
            return $this->DisarmInternal($userName);
        }

        $hadActivePartition = $this->HasActivePartitionState($this->ReadPartitionRuntime());
        $this->ResetDisarmCodeProtection();
        $succeeded = $this->DisarmPartitionInternal($partitionID, $userName);
        $this->RunFullyDisarmedActionAfterTransition($hadActivePartition);

        return $succeeded;
    }

    private function DisarmInternal(string $userName): bool
    {
        $hadActivePartition = $this->HasActivePartitionState($this->ReadPartitionRuntime());
        $previousState = $this->ReadAlarmState();
        $previousMode = $this->ReadAlarmMode();
        $wasAlarm = $previousState === self::STATE_ALARM;
        $hadActiveState = $previousState !== self::STATE_DISARMED || $previousMode !== self::MODE_NONE;

        $this->CancelDelayTimers();
        if ($wasAlarm) {
            $this->ResetAlarmOutput();
        } else {
            $alarmStates = $this->ReadPartitionAlarmStates();
            $this->SynchronizePartitionAlarmSummary($alarmStates);
            $this->SchedulePartitionAlarmOutputTimer($alarmStates);
        }
        $this->SetAlarmState(self::STATE_DISARMED);
        $this->SetAlarmMode(self::MODE_NONE);
        $this->WriteAttributeInteger(self::ATTRIBUTE_MAIN_SILENT_ARMING, 0);
        $this->ClearSensorBypassesPartitionInternal($this->DefaultPartitionID());
        $this->ClearPassageGrant($this->DefaultPartitionID());
        $this->ResetDisarmCodeProtection();

        if ($hadActiveState) {
            $this->AppendEvent(self::EVENT_DISARMED, $userName);
        }

        foreach ($this->EnabledNonDefaultPartitionIDs() as $partitionID) {
            $this->DisarmPartitionInternal($partitionID, $userName);
        }

        $this->PublishVisualizationState();
        $this->RunFullyDisarmedActionAfterTransition($hadActivePartition);

        return true;
    }

    /**
     * @param array<string,array{Mode:int,State:int}> $states
     */
    private function HasActivePartitionState(array $states): bool
    {
        foreach ($states as $state) {
            if ($state['State'] !== self::STATE_DISARMED || $state['Mode'] !== self::MODE_NONE) {
                return true;
            }
        }

        return false;
    }

    private function RunFullyDisarmedActionAfterTransition(bool $hadActivePartition): void
    {
        if (!$hadActivePartition || $this->HasActivePartitionState($this->ReadPartitionRuntime())) {
            return;
        }

        $this->RunConfiguredAction(self::PROPERTY_FULLY_DISARMED_ACTION);
    }

    /**
     * @return array{
     *     Enabled: bool,
     *     Locked: bool,
     *     FailedAttempts: int,
     *     MaxAttempts: int,
     *     RemainingAttempts: int,
     *     LockoutUntil: int,
     *     LockoutRemaining: int
     * }
     */
    private function ReadDisarmCodeProtectionStatus(): array
    {
        $now = time();
        $status = AlarmCodeProtection::status(
            $this->IsDisarmCodeProtectionEnabled(),
            $this->ReadAttributeInteger(self::ATTRIBUTE_DISARM_FAILED_ATTEMPTS),
            $this->ReadAttributeInteger(self::ATTRIBUTE_DISARM_LOCKOUT_UNTIL),
            $this->ReadDisarmMaximumAttempts(),
            $now
        );
        $this->PersistDisarmCodeProtectionStatus($status);

        return $status;
    }

    /** @return list<array{Enabled:bool,Name:string,Code:string}> */
    private function ReadConfiguredDisarmUsers(): array
    {
        return AlarmDisarmUserRegistry::users($this->ReadPropertyString(self::PROPERTY_DISARM_USERS));
    }

    /** @return list<array<string, bool|string>> */
    private function ReadConfiguredAutomaticArmingSchedules(): array
    {
        return AlarmArmingSchedule::schedules(
            $this->ReadPropertyString(self::PROPERTY_AUTOMATIC_ARMING_SCHEDULES)
        );
    }

    /** @return list<array{Enabled:bool,Name:string,DelaySeconds:int,Actions:list<array<string,mixed>>}> */
    private function ReadConfiguredAlarmEscalationSteps(): array
    {
        return AlarmEscalationPlan::steps(
            $this->ReadPropertyString(self::PROPERTY_ALARM_ESCALATION_STEPS)
        );
    }

    /** @return list<array{Enabled:bool,ID:string,Name:string,Default:bool}> */
    private function ReadConfiguredPartitions(): array
    {
        return AlarmPartitionRegistry::partitions($this->ReadPropertyString(self::PROPERTY_PARTITIONS));
    }

    /**
     * @param list<array{Enabled:bool,ID:string,Name:string,Default:bool,SilentByDefault:bool}>|null $partitions
     *
     * @return list<array{Enabled:bool,SourceID:string,Name:string,PartitionID:string,ArmHome:bool,ArmAway:bool,ArmNight:bool}>
     */
    private function ReadConfiguredExternalAlarmSources(?array $partitions = null): array
    {
        $partitions ??= $this->ReadConfiguredPartitions();
        $enabledPartitionIDs = array_values(array_map(
            static fn (array $partition): string => $partition['ID'],
            array_filter($partitions, static fn (array $partition): bool => $partition['Enabled'])
        ));

        return AlarmExternalEvent::sources(
            $this->ReadPropertyString(self::PROPERTY_EXTERNAL_EVENT_SOURCES),
            $enabledPartitionIDs
        );
    }

    /**
     * @param array{ApiVersion:int,EventID:string,SourceID:string,EventType:string,OccurredAt:int} $event
     *
     * @return array{ApiVersion:int,Status:string,SourceID:string,PartitionID?:string,State?:string}
     */
    private function ProcessExternalAlarmEvent(array $event): array
    {
        $runtimeOperation = $this->BeginRuntimeOperation();
        if (!$runtimeOperation) {
            return [
                'ApiVersion'  => AlarmExternalEvent::API_VERSION,
                'Status'      => 'maintenance_paused',
                'SourceID'    => $event['SourceID'],
                'PartitionID' => '',
                'State'       => 'unchanged'
            ];
        }
        try {
            return $this->ProcessAdmittedExternalAlarmEvent($event);
        } finally {
            $this->EndRuntimeOperation();
        }
    }

    private function ProcessAdmittedExternalAlarmEvent(array $event): array
    {
        $source = AlarmExternalEvent::source(
            $this->ReadConfiguredExternalAlarmSources(),
            $event['SourceID']
        );
        if ($source === null) {
            throw new UnexpectedValueException(sprintf(
                'External alarm source "%s" is not configured.',
                $event['SourceID']
            ));
        }

        if ($event['OccurredAt'] <= $this->ReadAttributeInteger(self::ATTRIBUTE_MAINTENANCE_RESUMED_AT)) {
            return $this->ExternalAlarmEventResult('event_before_resume', $source, 'unchanged');
        }

        $receiptKey = AlarmExternalEvent::receiptKey($event['SourceID'], $event['EventID']);
        $receipts = AlarmExternalEvent::receipts(
            $this->ReadPersistentJsonCache(self::ATTRIBUTE_EXTERNAL_EVENT_RECEIPTS),
            time()
        );
        if (isset($receipts[$receiptKey])) {
            return $this->ExternalAlarmEventResult('duplicate', $source, 'unchanged');
        }

        if (!$source['Enabled']) {
            $this->StoreExternalAlarmEventReceipt($receipts, $receiptKey);

            return $this->ExternalAlarmEventResult('source_disabled', $source, 'unchanged');
        }

        $runtime = $this->ReadPartitionRuntime();
        $partitionState = $runtime[$source['PartitionID']] ?? null;
        if (!is_array($partitionState)) {
            throw new UnexpectedValueException(sprintf(
                'External alarm source "%s" refers to unavailable runtime data.',
                $source['SourceID']
            ));
        }
        if ($partitionState['State'] === self::STATE_ALARM) {
            $this->StoreExternalAlarmEventReceipt($receipts, $receiptKey);

            return $this->ExternalAlarmEventResult('already_in_alarm', $source, 'alarm');
        }
        if (!AlarmStateMachine::isArmingMode($partitionState['Mode'])
            || !AlarmStateMachine::monitorsArmedSensors($partitionState['State'])
        ) {
            $this->StoreExternalAlarmEventReceipt($receipts, $receiptKey);

            return $this->ExternalAlarmEventResult('partition_not_armed', $source, 'unchanged');
        }
        if (!AlarmExternalEvent::allowsMode($source, $partitionState['Mode'])) {
            $this->StoreExternalAlarmEventReceipt($receipts, $receiptKey);

            return $this->ExternalAlarmEventResult('mode_not_allowed', $source, 'unchanged');
        }
        $displaySource = sprintf($this->Translate('External alarm: %s'), $source['Name']);
        if ($source['PartitionID'] === $this->DefaultPartitionID()) {
            $this->EnterAlarmState(null, 0, $displaySource);
        } else {
            $runtime[$source['PartitionID']] = AlarmPartitionRuntime::alarm($partitionState);
            $this->WritePartitionRuntime($runtime);
            $this->RecordPartitionAlarm($source['PartitionID'], $displaySource);
            $this->AppendEvent(
                self::EVENT_ALARM,
                $displaySource,
                $partitionState['Mode'],
                self::STATE_ALARM,
                $source['PartitionID']
            );
            $this->PublishVisualizationState();
        }

        $this->StoreExternalAlarmEventReceipt($receipts, $receiptKey);

        return $this->ExternalAlarmEventResult('accepted', $source, 'alarm');
    }

    /**
     * @param array<string,int> $receipts
     */
    private function StoreExternalAlarmEventReceipt(array $receipts, string $receiptKey): void
    {
        $receipts[$receiptKey] = time();
        $this->WritePersistentJsonCache(
            self::ATTRIBUTE_EXTERNAL_EVENT_RECEIPTS,
            AlarmExternalEvent::receipts($receipts, time())
        );
    }

    /**
     * @param array{SourceID:string,PartitionID:string} $source
     *
     * @return array{ApiVersion:int,Status:string,SourceID:string,PartitionID:string,State:string}
     */
    private function ExternalAlarmEventResult(string $status, array $source, string $state): array
    {
        return [
            'ApiVersion'  => AlarmExternalEvent::API_VERSION,
            'Status'      => $status,
            'SourceID'    => $source['SourceID'],
            'PartitionID' => $source['PartitionID'],
            'State'       => $state
        ];
    }

    private function EncodeExternalAlarmEventResult(string $status): string
    {
        return json_encode([
            'ApiVersion' => AlarmExternalEvent::API_VERSION,
            'Status'     => $status
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Creates and updates the flat status-variable set for every configured
     * non-main alarm partition. Removed partitions deliberately remain
     * registered until the user confirms their deletion in the instance form.
     *
     * @param list<array{Enabled:bool,ID:string,Name:string,Default:bool,SilentByDefault:bool}> $partitions
     */
    private function MaintainPartitionStatusVariables(array $partitions): void
    {
        $registry = $this->ReadPartitionStatusVariableRegistry();
        $configured = [];
        $position = 1000;

        foreach ($partitions as $partition) {
            if ($partition['Default']) {
                continue;
            }

            $partitionID = $partition['ID'];
            $configured[$partitionID] = true;
            $previousName = $registry[$partitionID]['Name'] ?? null;
            $registry[$partitionID] = [
                'Name'     => $partition['Name'],
                'Orphaned' => false
            ];
            $created = $this->RegisterPartitionStatusVariables(
                $partitionID,
                $partition['Name'],
                $position,
                $previousName
            );
            if ($created || !$partition['Enabled']) {
                $this->SetPartitionStatusVariableValues(
                    $partitionID,
                    self::MODE_NONE,
                    self::STATE_DISARMED,
                    0,
                    ''
                );
            }
            $position += 10;
        }

        foreach ($registry as $partitionID => &$entry) {
            if (isset($configured[$partitionID])) {
                continue;
            }
            $entry['Orphaned'] = true;
            $this->SetPartitionStatusVariableValues(
                $partitionID,
                self::MODE_NONE,
                self::STATE_DISARMED,
                0,
                ''
            );
        }
        unset($entry);

        $this->WritePersistentJsonCache(self::ATTRIBUTE_PARTITION_STATUS_VARIABLES, $registry);
    }

    /** @return array<string,array{Name:string,Orphaned:bool}> */
    private function ReadPartitionStatusVariableRegistry(): array
    {
        $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PARTITION_STATUS_VARIABLES);
        $registry = [];
        foreach ($stored as $partitionID => $entry) {
            if (!is_string($partitionID) || !is_array($entry)) {
                continue;
            }
            $name = $entry['Name'] ?? $partitionID;
            $registry[$partitionID] = [
                'Name'     => is_string($name) && trim($name) !== '' ? trim($name) : $partitionID,
                'Orphaned' => (bool) ($entry['Orphaned'] ?? false)
            ];
        }

        return $registry;
    }

    private function RegisterPartitionStatusVariables(string $partitionID, string $name, int $position, ?string $previousName): bool
    {
        $idents = $this->PartitionStatusVariableIdents($partitionID);
        $formats = [
            'Mode'           => $this->Translate('%s – Mode'),
            'State'          => $this->Translate('%s – State'),
            'DelayRemaining' => $this->Translate('%s – Delay remaining'),
            'DelaySource'    => $this->Translate('%s – Delay source')
        ];
        $names = array_map(static fn (string $format): string => sprintf($format, $name), $formats);
        $created = $this->RegisterVariableInteger(
            $idents['Mode'],
            $names['Mode'],
            $this->CreateModePresentation(),
            $position
        );
        $created = $this->RegisterVariableInteger(
            $idents['State'],
            $names['State'],
            $this->CreateStatePresentation(),
            $position + 1
        ) || $created;
        $created = $this->RegisterVariableInteger(
            $idents['DelayRemaining'],
            $names['DelayRemaining'],
            $this->IntegerPresentation('s', 0),
            $position + 2
        ) || $created;
        $created = $this->RegisterVariableString(
            $idents['DelaySource'],
            $names['DelaySource'],
            $this->TextPresentation(),
            $position + 3
        ) || $created;

        // Symcon owns existing labels. Only propagate an explicit area rename to unchanged defaults.
        if ($previousName !== null && $previousName !== $name && method_exists($this, 'GetIDForIdent')) {
            foreach ($idents as $key => $ident) {
                $id = $this->GetIDForIdent($ident);
                if ($id && IPS_GetName($id) === sprintf($formats[$key], $previousName)) {
                    IPS_SetName($id, $names[$key]);
                }
            }
        }

        return $created;
    }

    /** @return array{Mode:string,State:string,DelayRemaining:string,DelaySource:string} */
    private function PartitionStatusVariableIdents(string $partitionID): array
    {
        $prefix = 'Partition_' . bin2hex($partitionID) . '_';

        return [
            'Mode'           => $prefix . 'Mode',
            'State'          => $prefix . 'State',
            'DelayRemaining' => $prefix . 'DelayRemaining',
            'DelaySource'    => $prefix . 'DelaySource'
        ];
    }

    private function SetPartitionStatusVariableValues(
        string $partitionID,
        int $mode,
        int $state,
        int $remaining,
        string $source
    ): void {
        $idents = $this->PartitionStatusVariableIdents($partitionID);
        $values = [
            $idents['Mode']           => $mode,
            $idents['State']          => $state,
            $idents['DelayRemaining'] => max(0, $remaining),
            $idents['DelaySource']    => $source
        ];
        foreach ($values as $ident => $value) {
            if ($this->GetValue($ident) !== $value) {
                $this->SetValue($ident, $value);
            }
        }
    }

    /** @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> $states */
    private function PublishPartitionStatusVariableValues(array $states): void
    {
        $registry = $this->ReadPartitionStatusVariableRegistry();
        $now = time();
        foreach ($registry as $partitionID => $entry) {
            if ($entry['Orphaned'] || !isset($states[$partitionID])) {
                continue;
            }
            $state = $states[$partitionID];
            $remaining = in_array($state['State'], [self::STATE_EXIT_DELAY, self::STATE_ENTRY_DELAY], true)
                ? max(0, $state['Deadline'] - $now)
                : 0;
            $this->SetPartitionStatusVariableValues(
                $partitionID,
                $state['Mode'],
                $state['State'],
                $remaining,
                $state['DelaySource']
            );
        }
    }

    private function DefaultPartitionID(): string
    {
        return AlarmPartitionRegistry::defaultPartition($this->ReadConfiguredPartitions())['ID'];
    }

    /** @return list<array{Enabled:bool,ID:string,Name:string,Default:bool,SilentByDefault:bool}> */
    private function ConfigurationFormPartitions(): array
    {
        try {
            return $this->ReadConfiguredPartitions();
        } catch (UnexpectedValueException) {
            // Keep an invalid partition configuration editable. ApplyChanges()
            // still reports status 201 until the required main area is restored.
            return AlarmPartitionRegistry::partitions(self::DEFAULT_PARTITIONS_JSON);
        }
    }

    /** @return array{Enabled:bool,ID:string,Name:string,Default:bool,SilentByDefault:bool} */
    private function ConfigurationFormDefaultPartition(): array
    {
        return AlarmPartitionRegistry::defaultPartition($this->ConfigurationFormPartitions());
    }

    private function SilentByDefaultForPartition(string $partitionID): bool
    {
        foreach ($this->ReadConfiguredPartitions() as $partition) {
            if ($partition['ID'] === $partitionID) {
                return $partition['SilentByDefault'];
            }
        }

        return false;
    }

    /** @param array<string,array<string,mixed>> $alarmStates @return list<string> */
    private function ActiveAlarmModes(array $alarmStates): array
    {
        $runtime = $this->ReadPartitionRuntime();
        $modes = [];
        foreach ($alarmStates as $partitionID => $alarmState) {
            if (!$alarmState['OutputActive']) {
                continue;
            }
            $modes[$this->AlarmResponseForPartition($partitionID, $runtime, $alarmState)] = true;
        }

        return array_keys($modes);
    }

    /**
     * @param array<string,array<string,mixed>> $alarmStates
     *
     * @return list<array{Response:string,Source:string}>
     */
    private function ActiveAlarmContexts(array $alarmStates): array
    {
        $runtime = $this->ReadPartitionRuntime();
        $contexts = [];
        foreach ($alarmStates as $partitionID => $alarmState) {
            if (!($alarmState['OutputActive'] ?? false)) {
                continue;
            }
            $sources = $alarmState['AlarmSources'] ?? [];
            if (!is_array($sources) || $sources === []) {
                $sources = [($alarmState['ForceNormal'] ?? false)
                    ? 'always_active'
                    : $this->AlarmSourceForMode($runtime[$partitionID]['Mode'] ?? self::MODE_NONE)];
            }
            $response = $this->AlarmResponseForPartition($partitionID, $runtime, $alarmState);
            foreach ($sources as $source) {
                $key = $response . ':' . $source;
                $contexts[$key] = ['Response' => $response, 'Source' => $source];
            }
        }

        return array_values($contexts);
    }

    private function AlarmSourceForMode(int $mode): string
    {
        return match ($mode) {
            self::MODE_HOME  => 'home',
            self::MODE_AWAY  => 'away',
            self::MODE_NIGHT => 'night',
            default          => 'always_active'
        };
    }

    /** @param array<string,array<string,mixed>> $runtime */
    private function AlarmResponseForPartition(string $partitionID, array $runtime, array $alarmState = []): string
    {
        if ($alarmState['ForceNormal'] ?? false) {
            return 'normal';
        }
        $silent = ($runtime[$partitionID]['Mode'] ?? self::MODE_NONE) === self::MODE_NONE
            ? $this->SilentByDefaultForPartition($partitionID)
            : ($runtime[$partitionID]['Silent'] ?? false);

        return $silent ? 'silent' : 'normal';
    }

    private function ResolveEnabledPartitionID(string $partitionID): string
    {
        return AlarmPartitionRegistry::assignedPartitionID(
            $partitionID,
            $this->ReadConfiguredPartitions(),
            'Alarm partition'
        );
    }

    /** @param list<mixed> $partitionIDs @return list<string> */
    private function ResolveEnabledPartitionIDs(array $partitionIDs): array
    {
        if ($partitionIDs === [] || !array_is_list($partitionIDs)) {
            throw new UnexpectedValueException('At least one alarm partition must be selected.');
        }
        $resolved = [];
        foreach ($partitionIDs as $partitionID) {
            if (!is_string($partitionID)) {
                throw new UnexpectedValueException('Alarm partition IDs must be strings.');
            }
            $resolved[] = $this->ResolveEnabledPartitionID($partitionID);
        }

        return array_values(array_unique($resolved));
    }

    /** @return list<string> */
    private function EnabledNonDefaultPartitionIDs(): array
    {
        $defaultPartitionID = $this->DefaultPartitionID();

        return array_values(array_map(
            static fn (array $partition): string => $partition['ID'],
            array_filter(
                $this->ReadConfiguredPartitions(),
                static fn (array $partition): bool => $partition['Enabled'] && $partition['ID'] !== $defaultPartitionID
            )
        ));
    }

    /** @return array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> */
    private function ReadPartitionRuntime(): array
    {
        $states = AlarmPartitionRuntime::synchronize(
            $this->ReadConfiguredPartitions(),
            $this->ReadPersistentJsonCache(self::ATTRIBUTE_PARTITION_RUNTIME)
        );
        $defaultID = $this->DefaultPartitionID();
        $states[$defaultID] = [
            'Mode'     => $this->ReadAlarmMode(),
            'State'    => $this->ReadAlarmState(),
            'Deadline' => match ($this->ReadAlarmState()) {
                self::STATE_EXIT_DELAY  => $this->ReadAttributeInteger(self::ATTRIBUTE_EXIT_DELAY_DEADLINE),
                self::STATE_ENTRY_DELAY => $this->ReadAttributeInteger(self::ATTRIBUTE_ENTRY_DELAY_DEADLINE),
                default                 => 0
            },
            'DelaySource'     => (string) $this->GetValue(self::IDENT_DELAY_SOURCE),
            'PendingSourceID' => $this->ReadAttributeInteger(self::ATTRIBUTE_PENDING_ALARM_SOURCE_ID),
            'Silent'          => $this->ReadAttributeInteger(self::ATTRIBUTE_MAIN_SILENT_ARMING) === 1
        ];
        return $states;
    }

    /** @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> $states */
    private function WritePartitionRuntime(array $states): void
    {
        $wasConfigurationLocked = $this->IsSecurityConfigurationLocked();
        $this->PublishPartitionStatusVariableValues($states);
        $this->SynchronizePendingArmingClientNames($states);
        $this->SynchronizePendingArmingSources($states);
        unset($states[$this->DefaultPartitionID()]);
        $this->WritePersistentJsonCache(self::ATTRIBUTE_PARTITION_RUNTIME, $states);
        $this->ReloadConfigurationFormIfLockChanged($wasConfigurationLocked);
    }

    /** @return array<string,string> */
    private function ReadPendingArmingClientNames(): array
    {
        $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_CLIENT_NAMES);
        $result = [];
        foreach ($stored as $partitionID => $clientName) {
            if (!is_string($partitionID)) {
                continue;
            }
            $clientName = $this->NormalizeVisualizationClientName($clientName);
            if ($clientName !== '') {
                $result[$partitionID] = $clientName;
            }
        }

        return $result;
    }

    /** @param list<string> $partitionIDs */
    private function SetPendingArmingClientNames(array $partitionIDs, bool $delayed): void
    {
        $stored = $this->ReadPendingArmingClientNames();
        $updated = $stored;
        $clientName = $delayed ? $this->visualizationClientName : '';
        foreach (array_unique($partitionIDs) as $partitionID) {
            if ($clientName === '') {
                unset($updated[$partitionID]);
            } else {
                $updated[$partitionID] = $clientName;
            }
        }
        if ($updated !== $stored) {
            $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_CLIENT_NAMES, $updated);
        }
    }

    private function TakePendingArmingClientName(string $partitionID): string
    {
        $stored = $this->ReadPendingArmingClientNames();
        $clientName = $stored[$partitionID] ?? '';
        if (array_key_exists($partitionID, $stored)) {
            unset($stored[$partitionID]);
            $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_CLIENT_NAMES, $stored);
        }

        return $clientName;
    }

    /** @param array<string,array{State:int}> $states */
    private function SynchronizePendingArmingClientNames(array $states): void
    {
        $stored = $this->ReadPendingArmingClientNames();
        $updated = array_filter(
            $stored,
            static fn (string $clientName, string $partitionID): bool => isset($states[$partitionID])
                && $states[$partitionID]['State'] === self::STATE_EXIT_DELAY,
            ARRAY_FILTER_USE_BOTH
        );
        if ($updated !== $stored) {
            $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_CLIENT_NAMES, $updated);
        }
    }

    /** @return array<string,string> */
    private function ReadPendingArmingSources(): array
    {
        $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_SOURCES);
        $result = [];
        foreach ($stored as $partitionID => $source) {
            if (!is_string($partitionID) || !is_string($source)) {
                continue;
            }
            $source = $this->NormalizeAutomationSource($source);
            if ($source !== null && $source !== '') {
                $result[$partitionID] = $source;
            }
        }

        return $result;
    }

    /** @param list<string> $partitionIDs */
    private function SetPendingArmingSources(array $partitionIDs, bool $delayed, string $source = ''): void
    {
        $stored = $this->ReadPendingArmingSources();
        $updated = $stored;
        $source = $delayed ? ($this->NormalizeAutomationSource($source) ?? '') : '';
        foreach (array_unique($partitionIDs) as $partitionID) {
            if ($source === '') {
                unset($updated[$partitionID]);
            } else {
                $updated[$partitionID] = $source;
            }
        }
        if ($updated !== $stored) {
            $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_SOURCES, $updated);
        }
    }

    private function TakePendingArmingSource(string $partitionID): string
    {
        $stored = $this->ReadPendingArmingSources();
        $source = $stored[$partitionID] ?? '';
        if (array_key_exists($partitionID, $stored)) {
            unset($stored[$partitionID]);
            $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_SOURCES, $stored);
        }

        return $source;
    }

    /** @param array<string,array{State:int}> $states */
    private function SynchronizePendingArmingSources(array $states): void
    {
        $stored = $this->ReadPendingArmingSources();
        $updated = array_filter(
            $stored,
            static fn (string $source, string $partitionID): bool => isset($states[$partitionID])
                && $states[$partitionID]['State'] === self::STATE_EXIT_DELAY,
            ARRAY_FILTER_USE_BOTH
        );
        if ($updated !== $stored) {
            $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_ARMING_SOURCES, $updated);
        }
    }

    /** @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> $states */
    private function SchedulePartitionRuntimeTimer(
        array $states,
        bool $startNewCountdownActions = false,
        bool $restoreMissingCountdownActions = false
    ): void {
        $this->SynchronizePartitionCountdownActions(
            $states,
            $startNewCountdownActions,
            $restoreMissingCountdownActions
        );
        $active = false;
        foreach ($states as $partitionID => $state) {
            if ($partitionID !== $this->DefaultPartitionID() && $state['Deadline'] > 0) {
                $active = true;
                break;
            }
        }
        $this->SetTimerInterval(self::TIMER_PARTITION_RUNTIME, $active ? 1000 : 0);
    }

    /**
     * Runs optional countdown actions for independently controlled areas.
     * Areas sharing the same state and deadline belong to one jointly started
     * countdown, so their actions are deliberately executed only once.
     *
     * @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> $states
     */
    private function SynchronizePartitionCountdownActions(
        array $states,
        bool $startNewCountdownActions,
        bool $restoreMissingCountdownActions
    ): void {
        $activeCountdowns = $this->ActivePartitionCountdowns($states);
        $runtime = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PARTITION_COUNTDOWN_ACTION_RUNTIME);
        $startActions = 0;
        $stepActions = 0;
        $endActions = 0;

        foreach ($activeCountdowns as $key => $countdown) {
            $remainingSeconds = max(0, $countdown['Deadline'] - time());
            $stored = $runtime[$key] ?? null;
            if (!is_array($stored) || !isset($stored['LastRemaining'])) {
                if (!$startNewCountdownActions && !$restoreMissingCountdownActions) {
                    continue;
                }
                $runtime[$key] = ['LastRemaining' => $remainingSeconds];
                if ($startNewCountdownActions) {
                    ++$startActions;
                    if ($remainingSeconds > 0) {
                        ++$stepActions;
                    }
                }
                continue;
            }

            if ($remainingSeconds > 0 && (int) $stored['LastRemaining'] !== $remainingSeconds) {
                $runtime[$key]['LastRemaining'] = $remainingSeconds;
                ++$stepActions;
            }
        }

        foreach (array_keys($runtime) as $key) {
            if (!array_key_exists((string) $key, $activeCountdowns)) {
                unset($runtime[$key]);
                ++$endActions;
            }
        }

        // Persist before invoking external actions so ApplyChanges or a restart
        // cannot repeat the same start, second or completion transition.
        $this->WritePersistentJsonCache(self::ATTRIBUTE_PARTITION_COUNTDOWN_ACTION_RUNTIME, $runtime);
        for ($index = 0; $index < $startActions; ++$index) {
            $this->RunConfiguredAction(self::PROPERTY_COUNTDOWN_START_ACTION);
        }
        for ($index = 0; $index < $stepActions; ++$index) {
            $this->RunConfiguredAction(self::PROPERTY_COUNTDOWN_ACTION);
        }
        for ($index = 0; $index < $endActions; ++$index) {
            $this->RunConfiguredAction(self::PROPERTY_COUNTDOWN_END_ACTION);
        }
    }

    /**
     * @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> $states
     * @return array<string,array{Deadline:int}>
     */
    private function ActivePartitionCountdowns(array $states): array
    {
        $defaultPartitionID = $this->DefaultPartitionID();
        $defaultState = $states[$defaultPartitionID] ?? null;
        if (is_array($defaultState)
            && in_array($defaultState['State'], [self::STATE_EXIT_DELAY, self::STATE_ENTRY_DELAY], true)
            && $defaultState['Deadline'] > 0) {
            // The non-default states mirror a main countdown and must not execute
            // the globally configured actions a second time.
            return [];
        }

        $countdowns = [];
        foreach ($states as $partitionID => $state) {
            if ($partitionID === $defaultPartitionID
                || !in_array($state['State'], [self::STATE_EXIT_DELAY, self::STATE_ENTRY_DELAY], true)
                || $state['Deadline'] <= 0) {
                continue;
            }
            $key = sprintf('%d:%d', $state['State'], $state['Deadline']);
            $countdowns[$key] = ['Deadline' => $state['Deadline']];
        }

        return $countdowns;
    }

    /** @return array<string,array{VariableID:int,Phase:string,Deadline:int}> */
    private function ReadPassageRuntime(): array
    {
        $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PASSAGE_RUNTIME);
        $result = [];
        foreach ($stored as $partitionID => $passage) {
            if (!is_string($partitionID) || !is_array($passage)) {
                continue;
            }
            $variableID = $passage['VariableID'] ?? null;
            $phase = $passage['Phase'] ?? null;
            $deadline = $passage['Deadline'] ?? null;
            if (!is_int($variableID) || $variableID <= 0
                || !in_array($phase, [self::PASSAGE_PHASE_WAITING, self::PASSAGE_PHASE_TRIGGERED], true)
                || !is_int($deadline) || $deadline <= 0) {
                continue;
            }
            $result[$partitionID] = [
                'VariableID' => $variableID,
                'Phase'      => $phase,
                'Deadline'   => $deadline
            ];
        }

        return $result;
    }

    /** @param array<string,array{VariableID:int,Phase:string,Deadline:int}> $passages */
    private function WritePassageRuntime(array $passages): void
    {
        ksort($passages);
        $this->WritePersistentJsonCache(self::ATTRIBUTE_PASSAGE_RUNTIME, $passages);
    }

    /** @param array<string,array{VariableID:int,Phase:string,Deadline:int}> $passages */
    private function SchedulePassageRuntimeTimer(array $passages): void
    {
        $interval = 1000;
        if ($passages === []) {
            $pending = $this->ReadPendingPassageEndScripts();
            $interval = $pending === []
                ? 0
                : max(1, min(array_column($pending, 'Deadline')) - time()) * 1000;
        }
        $this->SetTimerInterval(self::TIMER_PASSAGE_RUNTIME, $interval);
    }

    /** @return array<int,array{Deadline:int,ScriptID:int,PartitionModes:array<string,int>}> */
    private function ReadPendingPassageEndScripts(): array
    {
        try {
            $pending = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PENDING_PASSAGE_END_SCRIPTS);
        } catch (UnexpectedValueException $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Termine für Durchgangsfrist-Skripte konnten nicht gelesen werden.', ['Ursache' => $exception->getMessage()]);

            return [];
        }

        return array_filter(
            $pending,
            static fn (mixed $entry, mixed $variableID): bool => is_int($variableID) && $variableID > 0
            && is_array($entry)
            && is_int($entry['Deadline'] ?? null) && $entry['Deadline'] > 0
            && is_int($entry['ScriptID'] ?? null) && $entry['ScriptID'] > 0
            && is_array($entry['PartitionModes'] ?? null) && $entry['PartitionModes'] !== []
            && array_filter($entry['PartitionModes'], 'is_int') === $entry['PartitionModes'],
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Updates the durable queue atomically and returns entries removed by this call.
     * Configured scripts are started only after releasing the semaphore.
     *
     * @return array<int,array{Deadline:int,ScriptID:int,PartitionModes:array<string,int>}>
     */
    private function UpdatePendingPassageEndScripts(callable $update): array
    {
        try {
            $semaphore = $this->LockRuntimeAdmission();
            try {
                $pending = $this->ReadPendingPassageEndScripts();
                $updated = $update($pending);
                if ($updated === $pending) {
                    return [];
                }
                $this->WritePersistentJsonCache(self::ATTRIBUTE_PENDING_PASSAGE_END_SCRIPTS, $updated);
                if ($this->ReadPendingPassageEndScripts() !== $updated) {
                    throw new RuntimeException('The pending passage scripts could not be saved.');
                }

                return array_diff_key($pending, $updated);
            } finally {
                IPS_SemaphoreLeave($semaphore);
            }
        } catch (Throwable $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Durchgangsfrist-Skripte konnten nicht eingeplant oder verarbeitet werden.', ['Ursache' => $exception->getMessage()]);

            return [];
        }
    }

    /** @param array<string,int> $partitionModes */
    private function QueuePassageEndScript(int $variableID, int $deadline, array $partitionModes): void
    {
        $scriptID = $this->ReadPropertyInteger(self::PROPERTY_PASSAGE_END_SCRIPT);
        if ($scriptID <= 0) {
            return;
        }
        $this->UpdatePendingPassageEndScripts(static function (array $pending) use ($variableID, $deadline, $partitionModes, $scriptID): array
        {
            $pending[$variableID] = [
                'Deadline'       => $deadline,
                'ScriptID'       => $scriptID,
                'PartitionModes' => $partitionModes
            ];

            return $pending;
        });
    }

    private function TakeDuePassageEndScripts(): array
    {
        $now = time();

        return $this->UpdatePendingPassageEndScripts(
            static fn (array $pending): array => array_filter($pending, static fn (array $entry): bool => $entry['Deadline'] > $now)
        );
    }

    /** @param list<array<string,mixed>> $sensors */
    private function RunDuePassageEndScripts(array $sensors): void
    {
        $due = $this->TakeDuePassageEndScripts();
        if ($due === []) {
            return;
        }
        $this->SchedulePassageRuntimeTimer($this->ReadPassageRuntime());
        foreach ($due as $variableID => $entry) {
            try {
                $contact = $this->ClosedContactForPassageEndScript($variableID, $entry['PartitionModes'], $sensors);
                if ($contact === null || isset($this->ReadPendingPassageEndScripts()[$variableID])
                    || in_array($variableID, array_column($this->ReadPassageRuntime(), 'VariableID'), true)) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', 'Durchgangsfrist-Skript entfällt: Türkontakt oder beteiligter Bereich ist nicht bereit.', ['Variable' => $variableID]);
                    continue;
                }
                $scriptID = $entry['ScriptID'];
                if ($this->ReadPropertyInteger(self::PROPERTY_PASSAGE_END_SCRIPT) !== $scriptID || !IPS_ScriptExists($scriptID)) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Das hinterlegte Durchgangsfrist-Skript ist nicht mehr verfügbar.', ['Skript' => $scriptID, 'Variable' => $variableID]);
                    continue;
                }
                $accepted = IPS_RunScriptEx($scriptID, [
                    'OHA_PASSAGE_SENSOR_ID'   => $variableID,
                    'OHA_PASSAGE_SENSOR_NAME' => $this->ResolveSensorDisplayName($contact)
                ]);
                $this->AlarmDebug(__FUNCTION__, __LINE__, $accepted ? 'AKTION' : 'FEHLER', $accepted
                    ? 'Symcon hat das Durchgangsfrist-Skript angenommen.'
                    : 'Symcon hat das Durchgangsfrist-Skript abgelehnt.', ['Skript' => $scriptID, 'Variable' => $variableID]);
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Das Durchgangsfrist-Skript konnte nicht gestartet werden.', ['Variable' => $variableID, 'Ursache' => $exception->getMessage()]);
            }
        }
    }

    /** @param array<string,int> $partitionModes
     * @param list<array<string,mixed>> $sensors
     * @return array<string,mixed>|null
     */
    private function ClosedContactForPassageEndScript(int $variableID, array $partitionModes, array $sensors): ?array
    {
        $runtime = $this->ReadPartitionRuntime();
        $variableType = $this->GetSymconVariable($variableID)['VariableType'] ?? null;
        $contact = null;
        foreach ($partitionModes as $partitionID => $mode) {
            if (($runtime[$partitionID]['State'] ?? null) !== self::STATE_ARMED
                || $runtime[$partitionID]['Mode'] !== $mode) {
                return null;
            }
            $contact = $this->FindPassageSensorInList($sensors, (string) $partitionID, $variableID, $mode);
            if ($contact === null || $contact['SensorType'] !== self::SENSOR_TYPE_OPENING
                || ($variableType !== 0 && $contact['TriggerCondition'] !== AlarmTriggerValue::CONDITION_NOT_EQUALS)
                || $this->GetSensorTriggerState($contact) !== false) {
                return null;
            }
        }

        return $contact;
    }

    /**
     * Keeps persisted releases only while their partition, sensor and armed mode
     * still match the explicit configuration.
     *
     * @param list<array<string,mixed>> $sensors
     */
    private function NormalizePassageRuntime(array $sensors): void
    {
        $passages = $this->ReadPassageRuntime();
        $runtime = $this->ReadPartitionRuntime();
        foreach ($passages as $partitionID => $passage) {
            $state = $runtime[$partitionID] ?? null;
            if (!is_array($state)
                || !in_array($state['State'], [self::STATE_ARMED, self::STATE_ENTRY_DELAY], true)
                || !AlarmStateMachine::isArmingMode($state['Mode'])
                || $this->FindPassageSensorInList(
                    $sensors,
                    $partitionID,
                    $passage['VariableID'],
                    $state['Mode']
                ) === null) {
                unset($passages[$partitionID]);
            }
        }
        $this->WritePassageRuntime($passages);
        $this->SchedulePassageRuntimeTimer($passages);
    }

    /** Reconciles sensor values that may have changed while the module was not running. */
    private function RestorePassageRuntime(array $sensors): void
    {
        $variableIDs = [];
        foreach ($this->ReadPassageRuntime() as $passage) {
            $variableIDs[$passage['VariableID']] = true;
        }
        foreach (array_keys($variableIDs) as $variableID) {
            $this->ProcessPassageSensorUpdate((int) $variableID, $sensors);
        }
    }

    /** @param list<array<string,mixed>> $sensors
     * @return array<string,mixed>|null */
    private function FindPassageSensorInList(
        array $sensors,
        string $partitionID,
        int $variableID,
        int $mode
    ): ?array {
        foreach ($sensors as $sensor) {
            if ($sensor['PartitionID'] === $partitionID
                && $sensor['Enabled']
                && !$sensor['AlwaysActive']
                && $sensor['AllowPassage']
                && $sensor['VariableID'] === $variableID
                && $this->IsSensorRelevantForMode($sensor, $mode)
                && $this->IsExistingVariable($variableID)) {
                return $sensor;
            }
        }

        return null;
    }

    /** @param array<string,array<string,mixed>> $runtime */
    private function CancelPartitionEntryDelayForPassage(string $partitionID, array $runtime): void
    {
        if ($partitionID === $this->DefaultPartitionID()) {
            $this->CancelDelayTimers();
            $this->SetAlarmState(self::STATE_ARMED);

            return;
        }
        $runtime[$partitionID] = AlarmPartitionRuntime::cancelEntryDelay($runtime[$partitionID]);
        $this->WritePartitionRuntime($runtime);
        $this->SchedulePartitionRuntimeTimer($runtime);
    }

    /** Returns whether this exact sensor update remains suppressed by a passage release. */
    private function ProcessPassageSensorUpdate(int $variableID, array $sensors): void
    {
        $passages = $this->ReadPassageRuntime();
        if ($passages === []) {
            return;
        }
        $runtime = $this->ReadPartitionRuntime();
        $changed = false;
        foreach ($passages as $partitionID => &$passage) {
            if ($passage['VariableID'] !== $variableID) {
                continue;
            }
            $mode = $runtime[$partitionID]['Mode'] ?? self::MODE_NONE;
            $sensor = $this->FindPassageSensorInList($sensors, $partitionID, $variableID, $mode);
            if ($sensor === null) {
                unset($passages[$partitionID]);
                $changed = true;
                continue;
            }
            $triggered = $this->GetSensorTriggerState($sensor);
            if ($triggered === true && $passage['Phase'] === self::PASSAGE_PHASE_WAITING) {
                $passage['Phase'] = self::PASSAGE_PHASE_TRIGGERED;
                $this->AppendEvent(
                    self::EVENT_PASSAGE_STARTED,
                    $this->ResolveSensorDisplayName($sensor),
                    $mode,
                    self::STATE_ARMED,
                    $partitionID
                );
                $changed = true;
            } elseif ($triggered === false && $passage['Phase'] === self::PASSAGE_PHASE_TRIGGERED) {
                unset($passages[$partitionID]);
                $this->AppendEvent(
                    self::EVENT_PASSAGE_COMPLETED,
                    $this->ResolveSensorDisplayName($sensor),
                    $mode,
                    self::STATE_ARMED,
                    $partitionID
                );
                $changed = true;
            }
        }
        unset($passage);
        if ($changed) {
            $this->WritePassageRuntime($passages);
            $this->SchedulePassageRuntimeTimer($passages);
        }
    }

    private function IsPassageReleased(string $partitionID, int $variableID): bool
    {
        $passage = $this->ReadPassageRuntime()[$partitionID] ?? null;

        return is_array($passage) && $passage['VariableID'] === $variableID;
    }

    /** @param list<array<string,mixed>> $sensors */
    private function ProcessExpiredPassageGrants(array $sensors): void
    {
        $passages = $this->ReadPassageRuntime();
        $runtime = $this->ReadPartitionRuntime();
        $now = time();
        $alarms = [];
        foreach ($passages as $partitionID => $passage) {
            if ($passage['Deadline'] > $now) {
                continue;
            }
            $mode = $runtime[$partitionID]['Mode'] ?? self::MODE_NONE;
            $sensor = $this->FindPassageSensorInList(
                $sensors,
                $partitionID,
                $passage['VariableID'],
                $mode
            );
            $source = $sensor !== null ? $this->ResolveSensorDisplayName($sensor) : '';
            $triggered = $sensor !== null ? $this->GetSensorTriggerState($sensor) : null;
            unset($passages[$partitionID]);
            $this->AppendEvent(
                self::EVENT_PASSAGE_EXPIRED,
                $source,
                $mode,
                $runtime[$partitionID]['State'] ?? self::STATE_DISARMED,
                $partitionID
            );
            if ($passage['Phase'] === self::PASSAGE_PHASE_TRIGGERED && $triggered === true) {
                $alarms[$partitionID] = ['Sensor' => $sensor, 'Source' => $source];
            }
        }
        $this->WritePassageRuntime($passages);
        $this->SchedulePassageRuntimeTimer($passages);
        foreach ($alarms as $partitionID => $alarm) {
            if ($partitionID === $this->DefaultPartitionID()) {
                $this->EnterAlarmState($alarm['Sensor'], $alarm['Sensor']['VariableID'] ?? 0, $alarm['Source']);
                continue;
            }
            $states = $this->ReadPartitionRuntime();
            if (!isset($states[$partitionID]) || !AlarmStateMachine::monitorsArmedSensors($states[$partitionID]['State'])) {
                continue;
            }
            $states[$partitionID] = AlarmPartitionRuntime::alarm($states[$partitionID]);
            $this->WritePartitionRuntime($states);
            $this->SchedulePartitionRuntimeTimer($states);
            $this->RecordPartitionAlarm($partitionID, $alarm['Source']);
            $this->AppendEvent(
                self::EVENT_ALARM,
                $alarm['Source'],
                $states[$partitionID]['Mode'],
                self::STATE_ALARM,
                $partitionID
            );
        }
    }

    private function ClearPassageGrant(string $partitionID): void
    {
        $cancelledScripts = $this->UpdatePendingPassageEndScripts(
            static fn (array $pending): array => array_filter(
                $pending,
                static fn (array $entry): bool => !isset($entry['PartitionModes'][$partitionID])
            )
        );
        $passages = $this->ReadPassageRuntime();
        if (!array_key_exists($partitionID, $passages)) {
            if ($cancelledScripts !== []) {
                $this->SchedulePassageRuntimeTimer($passages);
            }
            return;
        }
        unset($passages[$partitionID]);
        $this->WritePassageRuntime($passages);
        $this->SchedulePassageRuntimeTimer($passages);
    }

    private function SensorsForPartition(array $sensors, string $partitionID): array
    {
        return array_values(array_filter($sensors, static fn (array $sensor): bool => $sensor['PartitionID'] === $partitionID));
    }

    private function FaultInputsForPartition(array $faultInputs, string $partitionID): array
    {
        return array_values(array_filter($faultInputs, static fn (array $fault): bool => $fault['PartitionID'] === $partitionID));
    }

    /** @return array<string,array{OutputActive:bool,ForceNormal:bool,AlarmSources:list<string>,OutputDeadline:int,MemoryActive:bool,LastSource:string,LastTimestamp:int}> */
    private function ReadPartitionAlarmStates(): array
    {
        $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_PARTITION_ALARMS);
        $defaultID = $this->DefaultPartitionID();
        if (!array_key_exists($defaultID, $stored)) {
            $lastTime = (string) $this->GetValue(self::IDENT_LAST_ALARM_TIME);
            $lastTimestamp = $lastTime !== '' ? strtotime($lastTime) : false;
            $stored[$defaultID] = [
                'OutputActive'   => $this->ReadAttributeInteger(self::ATTRIBUTE_ALARM_OUTPUT_ACTIVE) === 1,
                'OutputDeadline' => $this->ReadAttributeInteger(self::ATTRIBUTE_ALARM_DURATION_DEADLINE),
                'MemoryActive'   => $this->GetValue(self::IDENT_ALARM_MEMORY) === true,
                'LastSource'     => (string) $this->GetValue(self::IDENT_LAST_ALARM_SOURCE),
                'LastTimestamp'  => is_int($lastTimestamp) ? $lastTimestamp : 0
            ];
        }

        return AlarmPartitionAlarmRegistry::synchronize($this->ReadConfiguredPartitions(), $stored);
    }

    /** @param array<string,array{OutputActive:bool,ForceNormal:bool,AlarmSources:list<string>,OutputDeadline:int,MemoryActive:bool,LastSource:string,LastTimestamp:int}> $states */
    private function WritePartitionAlarmStates(array $states): void
    {
        $this->WritePersistentJsonCache(
            self::ATTRIBUTE_PARTITION_ALARMS,
            AlarmPartitionAlarmRegistry::synchronize($this->ReadConfiguredPartitions(), $states)
        );
    }

    /** @param array<string,array{OutputActive:bool,ForceNormal:bool,AlarmSources:list<string>,OutputDeadline:int,MemoryActive:bool,LastSource:string,LastTimestamp:int}> $states */
    private function SynchronizePartitionAlarmSummary(array $states): void
    {
        $aggregate = AlarmPartitionAlarmRegistry::aggregate($states);
        if ($this->ReadAttributeInteger(self::ATTRIBUTE_ALARM_OUTPUT_ACTIVE) !== ($aggregate['OutputActive'] ? 1 : 0)
            || $this->GetValue(self::IDENT_ALARM_OUTPUT_ACTIVE) !== $aggregate['OutputActive']) {
            $this->SetAlarmOutputActive($aggregate['OutputActive']);
        }
        if ($this->GetValue(self::IDENT_ALARM_MEMORY) !== $aggregate['MemoryActive']) {
            $this->SetAlarmMemory($aggregate['MemoryActive']);
        }
        if ($this->GetValue(self::IDENT_LAST_ALARM_SOURCE) !== $aggregate['LastSource']) {
            $this->SetLastAlarmSource($aggregate['LastSource']);
        }
        $lastTime = $aggregate['LastTimestamp'] > 0
            ? date('d.m.Y H:i:s', $this->PartitionAlarmTimestampSeconds($aggregate['LastTimestamp']))
            : '';
        if ($this->GetValue(self::IDENT_LAST_ALARM_TIME) !== $lastTime) {
            $this->SetLastAlarmTime($lastTime);
        }
    }

    private function RecordPartitionAlarm(
        string $partitionID,
        string $source,
        bool $forceNormal = false,
        string $alarmSource = ''
    ): void {
        $this->ClearPassageGrant($partitionID);
        $states = $this->ReadPartitionAlarmStates();
        $before = AlarmPartitionAlarmRegistry::aggregate($states);
        $partitionAlreadyActive = $states[$partitionID]['OutputActive'];
        $wasForcedNormal = $states[$partitionID]['ForceNormal'];
        $previousAlarmSources = $states[$partitionID]['AlarmSources'];
        if ($alarmSource === '') {
            $partitionRuntime = $this->ReadPartitionRuntime();
            $alarmSource = $forceNormal
                ? 'always_active'
                : $this->AlarmSourceForMode($partitionRuntime[$partitionID]['Mode'] ?? self::MODE_NONE);
        }
        $now = time();
        $eventTimestamp = max($now, $before['LastTimestamp'] + 1);
        $states[$partitionID] = AlarmPartitionAlarmRegistry::alarm(
            $states[$partitionID],
            $source,
            $eventTimestamp,
            $this->ReadDelaySeconds(self::PROPERTY_ALARM_DURATION_SECONDS),
            $now,
            $forceNormal,
            $alarmSource
        );
        $this->WritePartitionAlarmStates($states);
        $this->SynchronizePartitionAlarmSummary($states);
        $this->SetAlarmMemory(true);
        $this->SetLastAlarmSource($source);
        $this->SetLastAlarmTime(date('d.m.Y H:i:s', $eventTimestamp));
        $this->SchedulePartitionAlarmOutputTimer($states);
        if (!$before['OutputActive']) {
            $this->StartAlarmEscalation();
        } elseif (!$partitionAlreadyActive
            || ($forceNormal && !$wasForcedNormal)
            || $states[$partitionID]['AlarmSources'] !== $previousAlarmSources) {
            if ($forceNormal && !$wasForcedNormal && $partitionAlreadyActive) {
                $this->ResetExecutedAlarmEscalationActions(
                    false,
                    $this->ActiveAlarmModes($states),
                    $this->ActiveAlarmContexts($states)
                );
            }
            $this->ProcessAlarmEscalation();
        }
    }

    /** Restarts the shared escalation plan and renews the affected output deadline. */
    private function RetriggerPartitionAlarm(
        string $partitionID,
        string $source,
        bool $forceNormal = false,
        string $alarmSource = ''
    ): void {
        $this->RecordPartitionAlarm($partitionID, $source, $forceNormal, $alarmSource);
        $this->ResetExecutedAlarmEscalationActions();
        $this->StopAlarmEscalation();
        $this->StartAlarmEscalation();
        $runtime = $this->ReadPartitionRuntime();
        $this->AppendEvent(
            self::EVENT_ALARM_RETRIGGERED,
            $source,
            $runtime[$partitionID]['Mode'],
            $runtime[$partitionID]['State'],
            $partitionID
        );
    }

    private function ResetPartitionAlarmOutputInternal(string $partitionID): bool
    {
        $states = $this->ReadPartitionAlarmStates();
        if (!($states[$partitionID]['OutputActive'] ?? false)) {
            return false;
        }
        $states[$partitionID] = AlarmPartitionAlarmRegistry::resetOutput($states[$partitionID]);
        $this->WritePartitionAlarmStates($states);
        $this->SynchronizePartitionAlarmSummary($states);
        $this->SchedulePartitionAlarmOutputTimer($states);
        $after = AlarmPartitionAlarmRegistry::aggregate($states);
        if (!$after['OutputActive']) {
            $this->ResetExecutedAlarmEscalationActions();
            $this->StopAlarmEscalation();
        } else {
            $activeModes = $this->ActiveAlarmModes($states);
            $this->ResetExecutedAlarmEscalationActions(false, $activeModes, $this->ActiveAlarmContexts($states));
            if (!in_array('normal', $activeModes, true)) {
                $this->SetSignalGeneratorActive(false);
            }
            $this->ProcessAlarmEscalation();
        }
        $runtime = $this->ReadPartitionRuntime();
        $this->AppendEvent(
            self::EVENT_ALARM_OUTPUT_RESET,
            '',
            $runtime[$partitionID]['Mode'],
            $runtime[$partitionID]['State'],
            $partitionID
        );

        return $after['OutputActive']
            ? true
            : true;
    }

    /** @param array<string,array{OutputActive:bool,OutputDeadline:int,MemoryActive:bool,LastSource:string,LastTimestamp:int}> $states */
    private function SchedulePartitionAlarmOutputTimer(array $states): void
    {
        $deadline = 0;
        foreach ($states as $state) {
            if ($state['OutputActive'] && $state['OutputDeadline'] > 0 && ($deadline === 0 || $state['OutputDeadline'] < $deadline)) {
                $deadline = $state['OutputDeadline'];
            }
        }
        $this->WriteAttributeInteger(self::ATTRIBUTE_ALARM_DURATION_DEADLINE, $deadline);
        $this->SetTimerInterval(
            self::TIMER_ALARM_DURATION,
            $deadline > 0 ? max(0, $deadline - time()) * 1000 : 0
        );
    }

    private function PartitionAlarmTimestampSeconds(int $timestamp): int
    {
        return $timestamp > 9_999_999_999 ? intdiv($timestamp, 1000) : $timestamp;
    }

    private function IsDisarmCodeProtectionEnabled(): bool
    {
        return trim($this->ReadPropertyString(self::PROPERTY_DISARM_CODE)) !== ''
            || AlarmDisarmUserRegistry::hasEnabledCode($this->ReadConfiguredDisarmUsers());
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Locked: bool,
     *     FailedAttempts: int,
     *     MaxAttempts: int,
     *     RemainingAttempts: int,
     *     LockoutUntil: int,
     *     LockoutRemaining: int
     * } $status
     *
     * @return array{
     *     Enabled: bool,
     *     Locked: bool,
     *     FailedAttempts: int,
     *     MaxAttempts: int,
     *     RemainingAttempts: int,
     *     LockoutUntil: int,
     *     LockoutRemaining: int
     * }
     */
    private function RegisterRejectedDisarmCode(array $status): array
    {
        $status = AlarmCodeProtection::registerFailure(
            $status,
            $this->ReadDisarmLockoutSeconds(),
            time()
        );
        $this->PersistDisarmCodeProtectionStatus($status);

        return $status;
    }

    /**
     * @param array{
     *     FailedAttempts: int,
     *     LockoutUntil: int
     * } $status
     */
    private function PersistDisarmCodeProtectionStatus(array $status): void
    {
        if ($this->ReadAttributeInteger(self::ATTRIBUTE_DISARM_FAILED_ATTEMPTS) !== $status['FailedAttempts']) {
            $this->WriteAttributeInteger(
                self::ATTRIBUTE_DISARM_FAILED_ATTEMPTS,
                $status['FailedAttempts']
            );
        }
        if ($this->ReadAttributeInteger(self::ATTRIBUTE_DISARM_LOCKOUT_UNTIL) !== $status['LockoutUntil']) {
            $this->WriteAttributeInteger(
                self::ATTRIBUTE_DISARM_LOCKOUT_UNTIL,
                $status['LockoutUntil']
            );
        }
    }

    private function ResetDisarmCodeProtection(): void
    {
        $this->WriteAttributeInteger(self::ATTRIBUTE_DISARM_FAILED_ATTEMPTS, 0);
        $this->WriteAttributeInteger(self::ATTRIBUTE_DISARM_LOCKOUT_UNTIL, 0);
    }

    private function ReadDisarmMaximumAttempts(): int
    {
        $maximumAttempts = $this->ReadPropertyInteger(self::PROPERTY_DISARM_MAX_ATTEMPTS);
        if ($maximumAttempts < 1) {
            return self::DEFAULT_DISARM_MAX_ATTEMPTS;
        }

        return min(self::MAX_DISARM_ATTEMPTS, $maximumAttempts);
    }

    private function ReadDisarmLockoutSeconds(): int
    {
        $lockoutSeconds = $this->ReadPropertyInteger(self::PROPERTY_DISARM_LOCKOUT_SECONDS);
        if ($lockoutSeconds < 1) {
            return self::DEFAULT_DISARM_LOCKOUT_SECONDS;
        }

        return min(self::MAX_DISARM_LOCKOUT_SECONDS, $lockoutSeconds);
    }

    private function ReadSensorIntegrityIntervalSeconds(): int
    {
        return max(
            10,
            min(3600, $this->ReadPropertyInteger(self::PROPERTY_SENSOR_INTEGRITY_INTERVAL_SECONDS))
        );
    }

    /**
     * Initializes sensor subscriptions and restores the persisted alarm runtime state.
     */
    private function InitializeRuntime(): void
    {
        // Fail ApplyChanges immediately for ambiguous or otherwise invalid partition configuration.
        $this->ReadConfiguredPartitions();
        $sensors = $this->ReadConfiguredSensors();
        $faultInputs = $this->ReadConfiguredFaultInputs();
        $this->SetTimerInterval(
            self::TIMER_SENSOR_INTEGRITY,
            $this->ReadSensorIntegrityIntervalSeconds() * 1000
        );
        $automaticArmingSchedules = $this->ReadConfiguredAutomaticArmingSchedules();
        $this->ReadConfiguredAlarmEscalationSteps();
        $this->SetTimerInterval(
            self::TIMER_AUTOMATIC_ARMING,
            $automaticArmingSchedules === [] ? 0 : 15000
        );
        $this->NormalizeSensorBypasses($sensors);
        $this->SynchronizeSensorMessages($sensors, $faultInputs);
        $this->SynchronizeConfigurationReferences($sensors, $faultInputs);
        $this->EvaluateSensorAvailability($sensors);
        $this->EvaluateFaultInputs($faultInputs);
        $this->RefreshAutomaticSensorBypasses($sensors);
        $defaultSensors = $this->SensorsForPartition($sensors, $this->DefaultPartitionID());
        $this->UpdateReadinessFromSensors($defaultSensors);
        $this->EvaluateAlwaysActiveSensors($defaultSensors);
        $this->RestoreDelayTimers();
        $partitionRuntime = $this->ReadPartitionRuntime();
        $this->WritePartitionRuntime($partitionRuntime);
        $this->SchedulePartitionRuntimeTimer($partitionRuntime, false, true);
        $partitionAlarmStates = $this->ReadPartitionAlarmStates();
        $this->WritePartitionAlarmStates($partitionAlarmStates);
        $this->SynchronizePartitionAlarmSummary($partitionAlarmStates);
        $this->NormalizePassageRuntime($sensors);
        $this->RestorePassageRuntime($sensors);
        $this->ProcessExpiredPassageGrants($sensors);
        $this->EvaluateArmedSensorsAfterApplyChanges($defaultSensors);
        foreach ($sensors as $sensor) {
            if ($sensor['VariableID'] > 0 && $sensor['PartitionID'] !== $this->DefaultPartitionID()) {
                $this->HandleNonDefaultPartitionSensorUpdate($sensor['VariableID'], $sensors);
            }
        }
        $this->RestoreAlarmDurationTimer();
        $this->RestoreAlarmEscalation();
        $this->RestoreSignalGeneratorState();
        $this->PublishVisualizationState();
        $this->UpdateIPSViewHTML();
    }

    private function InitializeRuntimeSafely(bool $resume = false): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                if ($this->ReadPersistentJsonCache(self::ATTRIBUTE_SIGNAL_GENERATOR_TEST) !== []) {
                    $this->FinishSignalGeneratorTest(
                        forAlarm: AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']
                    );
                }
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der Signalgebertest konnte beim Wiederanlauf nicht beendet werden.', [
                    'Fehlertyp' => $exception::class
                ]);
            }
            $configurationChecks = [
                [
                    'Debug'     => 'Die Bereichskonfiguration ist ungültig.',
                    'Status'    => self::STATUS_INVALID_PARTITIONS,
                    'Validator' => fn (): array => $this->ReadConfiguredPartitions()
                ],
                [
                    'Debug'     => 'Die Sensor- oder Störungskonfiguration ist ungültig.',
                    'Status'    => self::STATUS_INVALID_CONFIGURATION,
                    'Validator' => function (): void
                    {
                        $this->ReadConfiguredSensors();
                        $this->ReadConfiguredFaultInputs();
                    }
                ],
                [
                    'Debug'     => 'Die automatische Scharfschaltung ist ungültig konfiguriert.',
                    'Status'    => self::STATUS_INVALID_AUTOMATIC_ARMING,
                    'Validator' => fn (): array => $this->ReadConfiguredAutomaticArmingSchedules()
                ],
                [
                    'Debug'     => 'Die Alarmaktionen sind ungültig konfiguriert.',
                    'Status'    => self::STATUS_INVALID_ALARM_ACTIONS,
                    'Validator' => fn (): array => $this->ReadConfiguredAlarmEscalationSteps()
                ]
            ];
            foreach ($configurationChecks as $check) {
                try {
                    $check['Validator']();
                } catch (UnexpectedValueException $exception) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der Alarmbetrieb konnte nicht initialisiert werden.', ['Prüfung' => $check['Debug'], 'Ursache' => $this->ExplainAlarmDebugError($exception->getMessage())]);
                    $this->SetStatus($check['Status']);

                    return $debugResult = false;
                }
            }

            try {
                if ($this->IsMaintenancePaused()) {
                    if (!$resume) {
                        $this->StopRuntimeForMaintenance();
                        $this->SynchronizeConfigurationReferences($this->ReadConfiguredSensors(), $this->ReadConfiguredFaultInputs());
                        $this->SetStatus(self::STATUS_MAINTENANCE_PAUSED);
                        $this->PublishVisualizationState();
                        $this->UpdateIPSViewHTML();

                        return $debugResult = true;
                    }
                    if ($this->WriteAttributeInteger(self::ATTRIBUTE_MAINTENANCE_RESUMED_AT, time()) === false) {
                        throw new RuntimeException($this->Translate('Symcon could not save the maintenance state. Try again after checking the instance debug log.'));
                    }
                    $this->PersistMaintenancePause(false);
                }
                $this->InitializeRuntime();
            } catch (UnexpectedValueException $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der Alarmbetrieb konnte nicht initialisiert werden.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);
                $this->SetStatus(self::STATUS_INVALID_RUNTIME);

                return $debugResult = false;
            }

            if (method_exists($this, 'SetStatus')) {
                $this->SetStatus(self::STATUS_ACTIVE);
            }

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    private function ExecuteAutomaticArmingAt(int $timestamp): void
    {
        $resumedAt = $this->ReadAttributeInteger(self::ATTRIBUTE_MAINTENANCE_RESUMED_AT);
        if ($this->IsMaintenancePaused() || ($resumedAt > 0 && intdiv($timestamp, 60) <= intdiv($resumedAt, 60))) {
            return;
        }
        $schedules = $this->ReadConfiguredAutomaticArmingSchedules();
        $localMinute = date('Y-m-d H:i', $timestamp);
        $dueSchedules = AlarmArmingSchedule::due(
            $schedules,
            (int) date('N', $timestamp),
            date('H:i', $timestamp)
        );

        try {
            $processedKeys = $this->ReadPersistentJsonCache(self::ATTRIBUTE_AUTOMATIC_ARMING_EXECUTIONS);
        } catch (UnexpectedValueException) {
            $processedKeys = [];
        }
        $processedKeys = array_values(array_filter($processedKeys, 'is_string'));
        $currentKeys = [];

        foreach ($dueSchedules as $schedule) {
            $executionKey = AlarmArmingSchedule::executionKey($schedule, $localMinute);
            $currentKeys[] = $executionKey;
            if (in_array($executionKey, $processedKeys, true)) {
                continue;
            }

            // Persist before arming so a restart cannot repeat an already-started attempt.
            $this->WritePersistentJsonCache(
                self::ATTRIBUTE_AUTOMATIC_ARMING_EXECUTIONS,
                array_values(array_unique(array_merge($processedKeys, $currentKeys)))
            );
            $succeeded = $this->Arm((string) $schedule['Mode'], null, null, $schedule['BypassActiveSensors']);
            $this->AppendEvent(
                $succeeded
                    ? self::EVENT_AUTOMATIC_ARMING_SUCCEEDED
                    : self::EVENT_AUTOMATIC_ARMING_REJECTED,
                (string) $schedule['Name']
            );
        }

        $this->WritePersistentJsonCache(
            self::ATTRIBUTE_AUTOMATIC_ARMING_EXECUTIONS,
            array_values(array_unique($currentKeys))
        );
    }

    /**
     * Injects non-persistent edit-helper values into Lists at any nesting level.
     *
     * @param list<array<string,mixed>> $elements
     */
    private function PopulateConfigurationListValues(array &$elements): void
    {
        $formDefaultPartition = $this->ConfigurationFormDefaultPartition();
        foreach ($elements as &$element) {
            if (!is_array($element)) {
                continue;
            }

            if (($element['type'] ?? null) === 'List') {
                if (($element['name'] ?? null) === self::PROPERTY_PARTITIONS
                    && isset($element['form']) && is_array($element['form'])) {
                    $element['form'] = $this->CreatePartitionEditFormCode($element['form']);
                } elseif (($element['name'] ?? null) === self::PROPERTY_SENSORS) {
                    $element['values'] = $this->CreateInputListFormValues(self::PROPERTY_SENSORS);
                    $this->SetConfigurationListAddValue(
                        $element,
                        'PartitionNames',
                        $formDefaultPartition['Name']
                    );
                } elseif (($element['name'] ?? null) === self::PROPERTY_FAULT_INPUTS) {
                    $element['values'] = $this->CreateInputListFormValues(self::PROPERTY_FAULT_INPUTS);
                    $this->SetConfigurationListAddValue(
                        $element,
                        'PartitionID',
                        $formDefaultPartition['ID']
                    );
                    $this->SetConfigurationListAddValue(
                        $element,
                        'PartitionName',
                        $formDefaultPartition['Name']
                    );
                } elseif (($element['name'] ?? null) === self::PROPERTY_EXTERNAL_EVENT_SOURCES) {
                    $this->ConfigureExternalAlarmSourceList($element);
                } elseif (($element['name'] ?? null) === self::PROPERTY_ALARM_ESCALATION_STEPS) {
                    $element['values'] = $this->CreateAlarmEscalationListFormValues();
                } elseif (in_array($element['name'] ?? null, self::OPTIONAL_ACTION_PROPERTIES, true)) {
                    $element['values'] = $this->CreateOptionalActionListFormValues((string) $element['name']);
                }
            }

            if (isset($element['items']) && is_array($element['items'])) {
                $this->PopulateConfigurationListValues($element['items']);
            }
        }
        unset($element);
    }

    /** @param list<array<string,mixed>> $elements */
    private function PopulateExternalAlarmEventForm(array &$elements): void
    {
        foreach ($elements as &$element) {
            if (!is_array($element)) {
                continue;
            }

            if (($element['name'] ?? null) === 'ExternalAlarmEventHook') {
                $element['value'] = '/hook/' . $this->ExternalAlarmEventHookAddress();
            } elseif (($element['name'] ?? null) === 'ExternalAlarmEventToken') {
                $element['value'] = $this->ReadAttributeString(self::ATTRIBUTE_EXTERNAL_EVENT_TOKEN);
            }

            if (isset($element['items']) && is_array($element['items'])) {
                $this->PopulateExternalAlarmEventForm($element['items']);
            }
        }
        unset($element);
    }

    /** @param array<string,mixed> $list */
    private function ConfigureExternalAlarmSourceList(array &$list): void
    {
        $partitions = [];
        try {
            $partitions = array_values(array_filter(
                $this->ReadConfiguredPartitions(),
                static fn (array $partition): bool => $partition['Enabled']
            ));
        } catch (UnexpectedValueException) {
        }
        $options = array_map(
            static fn (array $partition): array => [
                'caption' => sprintf('%s (%s)', $partition['Name'], $partition['ID']),
                'value'   => $partition['ID']
            ],
            $partitions
        );

        if (isset($list['form']) && is_array($list['form'])) {
            foreach ($list['form'] as &$field) {
                if (is_array($field) && ($field['name'] ?? null) === 'PartitionID') {
                    $field['options'] = $options;
                }
            }
            unset($field);
        }
        if (isset($list['columns']) && is_array($list['columns'])) {
            foreach ($list['columns'] as &$column) {
                if (!is_array($column) || ($column['name'] ?? null) !== 'PartitionID') {
                    continue;
                }
                if (isset($column['edit']) && is_array($column['edit'])) {
                    $column['edit']['options'] = $options;
                }
            }
            unset($column);
        }

        $defaultPartition = $partitions[0] ?? $this->ConfigurationFormDefaultPartition();
        $this->SetConfigurationListAddValue($list, 'PartitionID', $defaultPartition['ID']);
    }

    /**
     * Builds a row-specific editor which prevents confirming an ID already used
     * by another partition. The dialog reads the current pending configuration
     * when Symcon provides it and falls back to the module property snapshot.
     * Registry validation remains the authoritative concurrent-change safeguard.
     *
     * @param list<array<string,mixed>> $template
     */
    private function CreatePartitionEditFormCode(array $template): string
    {
        $knownIDCounts = [];
        try {
            $configured = json_decode(
                $this->ReadPropertyString(self::PROPERTY_PARTITIONS),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            if (is_array($configured) && array_is_list($configured)) {
                foreach ($configured as $partition) {
                    if (!is_array($partition) || !is_string($partition['ID'] ?? null)) {
                        continue;
                    }
                    $partitionID = strtolower(trim($partition['ID']));
                    if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $partitionID) !== 1) {
                        continue;
                    }
                    $knownIDCounts[$partitionID] = ($knownIDCounts[$partitionID] ?? 0) + 1;
                }
            }
        } catch (JsonException) {
        }

        return sprintf(
            <<<'PHP'
$form = %s;
$knownIDCounts = %s;
if (function_exists('IPS_GetConfiguration')) {
    try {
        $pendingConfiguration = json_decode(IPS_GetConfiguration($id), true, 512, JSON_THROW_ON_ERROR);
        $pendingPartitions = json_decode(
            is_string($pendingConfiguration['Partitions'] ?? null)
                ? $pendingConfiguration['Partitions']
                : '[]',
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        if (is_array($pendingPartitions) && array_is_list($pendingPartitions)) {
            $knownIDCounts = [];
            foreach ($pendingPartitions as $pendingPartition) {
                if (!is_array($pendingPartition) || !is_string($pendingPartition['ID'] ?? null)) {
                    continue;
                }
                $pendingID = strtolower(trim($pendingPartition['ID']));
                if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $pendingID) === 1) {
                    $knownIDCounts[$pendingID] = ($knownIDCounts[$pendingID] ?? 0) + 1;
                }
            }
        }
    } catch (Throwable) {
    }
}
$currentID = strtolower(trim((string) ($Partitions['ID'] ?? '')));
$forbiddenIDs = [];
foreach ($knownIDCounts as $partitionID => $count) {
    if ($partitionID !== $currentID || $count > 1) {
        $forbiddenIDs[] = preg_quote($partitionID, '/');
    }
}
$validation = $forbiddenIDs === []
    ? '^[a-z][a-z0-9_-]{0,31}$'
    : '^(?!(?:' . implode('|', $forbiddenIDs) . ')$)[a-z][a-z0-9_-]{0,31}$';
foreach ($form as &$field) {
    if (is_array($field) && ($field['name'] ?? null) === 'ID') {
        $field['validate'] = $validation;
        break;
    }
}
unset($field);
return $form;
PHP,
            var_export($template, true),
            var_export($knownIDCounts, true)
        );
    }

    /** @param array<string,mixed> $list */
    private function SetConfigurationListAddValue(array &$list, string $columnName, mixed $value): void
    {
        if (!isset($list['columns']) || !is_array($list['columns'])) {
            return;
        }
        foreach ($list['columns'] as &$column) {
            if (is_array($column) && ($column['name'] ?? null) === $columnName) {
                $column['add'] = $value;
                break;
            }
        }
        unset($column);
    }

    /** @return list<array<string,mixed>> */
    private function CreateAlarmEscalationListFormValues(): array
    {
        try {
            $steps = $this->ReadConfiguredAlarmEscalationSteps();
        } catch (UnexpectedValueException) {
            // A native List persists its current edit row before its action or
            // reset selector is complete. Keep that incomplete row editable
            // instead of making the whole configuration form unavailable.
            return $this->CreateIncompleteAlarmEscalationListFormValues();
        }
        $values = [];
        foreach ($steps as $step) {
            if ($step['Actions'] === []) {
                $values[] = [
                    'Enabled'           => false,
                    'Name'              => $step['Name'],
                    'DelaySeconds'      => $step['DelaySeconds'],
                    'Action'            => '',
                    'ResetMode'         => 0,
                    'ResetAction'       => '',
                    'SignalGenerator'   => false,
                    'ApplicableTo'      => 'always',
                    'ApplyHome'         => true,
                    'ApplyAway'         => true,
                    'ApplyNight'        => true,
                    'ApplyAlwaysActive' => true
                ];
                continue;
            }
            foreach ($step['Actions'] as $action) {
                $values[] = [
                    'Enabled'           => $step['Enabled'] && $action['Enabled'],
                    'Name'              => $action['Name'],
                    'DelaySeconds'      => $step['DelaySeconds'],
                    'Action'            => $action['Action'],
                    'ResetMode'         => $action['ResetMode'],
                    'ResetAction'       => $action['ResetAction'],
                    'SignalGenerator'   => $action['SignalGenerator'],
                    'ApplicableTo'      => $action['SignalGenerator'] ? 'normal' : $action['ApplicableTo'],
                    'ApplyHome'         => in_array('home', $action['ApplicableSources'], true),
                    'ApplyAway'         => in_array('away', $action['ApplicableSources'], true),
                    'ApplyNight'        => in_array('night', $action['ApplicableSources'], true),
                    'ApplyAlwaysActive' => in_array('always_active', $action['ApplicableSources'], true)
                ];
            }
        }

        return $values;
    }

    /** @return list<array<string,mixed>> */
    private function CreateIncompleteAlarmEscalationListFormValues(): array
    {
        try {
            $configuredSteps = json_decode(
                $this->ReadPropertyString(self::PROPERTY_ALARM_ESCALATION_STEPS),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return [];
        }
        if (!is_array($configuredSteps) || !array_is_list($configuredSteps)) {
            return [];
        }

        $values = [];
        foreach ($configuredSteps as $index => $step) {
            if (!is_array($step)) {
                continue;
            }
            $actions = $step['Actions'] ?? null;
            if (is_array($actions) && array_is_list($actions)) {
                foreach ($actions as $action) {
                    if (is_array($action)) {
                        $values[] = $this->CreateIncompleteAlarmEscalationListRow($step, $action, $index);
                    }
                }
                continue;
            }
            $values[] = $this->CreateIncompleteAlarmEscalationListRow($step, $step, $index);
        }

        return $values;
    }

    /** @param array<string,mixed> $step @param array<string,mixed> $action @return array<string,mixed> */
    private function CreateIncompleteAlarmEscalationListRow(array $step, array $action, int $index): array
    {
        $actionValue = $action['Action'] ?? '';
        $resetActionValue = $action['ResetAction'] ?? '';
        $signalGenerator = is_bool($action['SignalGenerator'] ?? null) ? $action['SignalGenerator'] : false;
        $applicableTo = is_string($action['ApplicableTo'] ?? null) ? $action['ApplicableTo'] : 'always';

        return [
            'Enabled'         => is_bool($action['Enabled'] ?? null)
                ? $action['Enabled']
                : (is_bool($step['Enabled'] ?? null) ? $step['Enabled'] : false),
            'Name'            => is_string($action['Name'] ?? null)
                ? $action['Name']
                : (is_string($step['Name'] ?? null) ? $step['Name'] : sprintf('Action %d', $index + 1)),
            'DelaySeconds'      => is_int($step['DelaySeconds'] ?? null) ? $step['DelaySeconds'] : 0,
            'Action'            => $this->EncodeIncompleteAlarmEscalationAction($actionValue),
            'ResetMode'         => is_int($action['ResetMode'] ?? null) ? $action['ResetMode'] : 0,
            'ResetAction'       => $this->EncodeIncompleteAlarmEscalationAction($resetActionValue),
            'SignalGenerator'   => $signalGenerator,
            'ApplicableTo'      => $signalGenerator ? 'normal' : $applicableTo,
            'ApplyHome'         => is_bool($action['ApplyHome'] ?? null) ? $action['ApplyHome'] : true,
            'ApplyAway'         => is_bool($action['ApplyAway'] ?? null) ? $action['ApplyAway'] : true,
            'ApplyNight'        => is_bool($action['ApplyNight'] ?? null) ? $action['ApplyNight'] : true,
            'ApplyAlwaysActive' => is_bool($action['ApplyAlwaysActive'] ?? null)
                ? $action['ApplyAlwaysActive']
                : true
        ];
    }

    private function EncodeIncompleteAlarmEscalationAction(mixed $action): string
    {
        if (is_string($action)) {
            return $action;
        }
        if (is_array($action)) {
            return json_encode($action, JSON_THROW_ON_ERROR);
        }

        return '';
    }

    /** @return list<array{Enabled:bool,Name:string,Action:string}> */
    private function CreateOptionalActionListFormValues(string $propertyName): array
    {
        $encodedActions = trim($this->ReadPropertyString($propertyName));
        if (in_array($encodedActions, ['', '{}', 'false', 'null'], true)) {
            return [];
        }

        try {
            $configuredActions = json_decode($encodedActions, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        if (!is_array($configuredActions)) {
            return [];
        }

        if (!array_is_list($configuredActions)) {
            return [[
                'Enabled' => true,
                'Name'    => $this->Translate('Configured action'),
                'Action'  => $encodedActions
            ]];
        }

        $values = [];
        foreach ($configuredActions as $index => $configuredAction) {
            if (!is_array($configuredAction)) {
                continue;
            }

            $action = $configuredAction['Action'] ?? '';
            if (!is_string($action)) {
                continue;
            }
            $enabled = $configuredAction['Enabled'] ?? true;
            $name = $configuredAction['Name'] ?? '';
            $values[] = [
                'Enabled' => is_bool($enabled) ? $enabled : true,
                'Name'    => is_string($name) && trim($name) !== ''
                    ? trim($name)
                    : sprintf('%s %d', $this->Translate('Action'), $index + 1),
                'Action'  => $action
            ];
        }

        return $values;
    }

    /**
     * Prevents edits to the instance configuration while any partition is
     * armed, delayed or in alarm state.
     *
     * @param list<array<string,mixed>> $elements
     */
    private function LockSecurityConfigurationFields(array &$elements): void
    {
        foreach ($elements as &$element) {
            if (!is_array($element)) {
                continue;
            }

            $type = $element['type'] ?? null;
            if (is_string($type) && !in_array($type, ['Label', 'ExpansionPanel', 'RowLayout'], true)) {
                $element['enabled'] = false;
            }

            if ($type === 'List') {
                $element['add'] = false;
                $element['delete'] = false;
            }

            if (isset($element['items']) && is_array($element['items'])) {
                $this->LockSecurityConfigurationFields($element['items']);
            }
        }
        unset($element);
    }

    /**
     * Adds the historic no-action default to the older v2 security snapshot.
     * Current configuration is deliberately not adopted into the applied baseline.
     *
     * @param array<string,mixed> $persistence
     */
    private function MigrateFullyDisarmedActionSnapshot(array &$persistence): bool
    {
        $attributes = $persistence['attributes'] ?? null;
        $snapshot = is_array($attributes)
            ? ($attributes[self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION] ?? null)
            : null;
        if (!is_string($snapshot) || !str_starts_with($snapshot, self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)) {
            return false;
        }
        try {
            $applied = json_decode(substr($snapshot, strlen(self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }
        if (!is_array($applied)
            || array_key_exists(self::PROPERTY_FULLY_DISARMED_ACTION, $applied)
            || !array_key_exists(self::PROPERTY_DISARM_CODE, $applied)
        ) {
            return false;
        }

        $migrated = [];
        foreach ($applied as $property => $value) {
            if ($property === self::PROPERTY_DISARM_CODE) {
                // Preserve the ordering used by CurrentSecurityConfiguration():
                // the guard intentionally retains its exact comparison.
                $migrated[self::PROPERTY_FULLY_DISARMED_ACTION] = 'false';
            }
            $migrated[$property] = $value;
        }
        $persistence['attributes'][self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION] = self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX
            . json_encode($migrated, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return true;
    }

    private function GuardSecurityConfigurationChanges(): void
    {
        if (!$this->IsSecurityConfigurationLocked()) {
            return;
        }

        $appliedConfiguration = $this->ReadAttributeString(self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION);
        if (!str_starts_with($appliedConfiguration, self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)) {
            // Establish a complete baseline when an existing active instance
            // receives the broader form lock during a module update.
            $this->WriteAttributeString(
                self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION,
                $this->AppliedSecurityConfiguration()
            );

            return;
        }

        if (!hash_equals($appliedConfiguration, $this->AppliedSecurityConfiguration())) {
            throw new RuntimeException($this->Translate(
                'Alarm settings can only be changed while all alarm partitions are disarmed.'
            ));
        }
    }

    /**
     * Rejects a stale, still editable configuration form before Symcon promotes
     * its pending values to the active configuration.
     */
    private function DiscardPendingConfigurationChangesWhileLocked(): bool
    {
        if (
            !$this->IsSecurityConfigurationLocked()
            || !function_exists('IPS_HasChanges')
            || !function_exists('IPS_ResetChanges')
            || !IPS_HasChanges($this->InstanceID)
        ) {
            return false;
        }

        IPS_ResetChanges($this->InstanceID);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Änderung der Alarmkonfiguration verweigert: Zuerst alle Bereiche unscharf schalten.');
        if (method_exists($this, 'ReloadForm')) {
            $this->ReloadForm();
        }

        return true;
    }

    private function CurrentSecurityConfiguration(): string
    {
        $configuration = [
            self::PROPERTY_PARTITIONS                          => $this->ReadPropertyString(self::PROPERTY_PARTITIONS),
            self::PROPERTY_SENSORS                             => $this->ReadPropertyString(self::PROPERTY_SENSORS),
            self::PROPERTY_FAULT_INPUTS                        => $this->ReadPropertyString(self::PROPERTY_FAULT_INPUTS),
            self::PROPERTY_EXIT_DELAY_SECONDS                  => $this->ReadPropertyInteger(self::PROPERTY_EXIT_DELAY_SECONDS),
            self::PROPERTY_ENTRY_DELAY_SECONDS                 => $this->ReadPropertyInteger(self::PROPERTY_ENTRY_DELAY_SECONDS),
            self::PROPERTY_COUNTDOWN_START_ACTION              => $this->ReadPropertyString(self::PROPERTY_COUNTDOWN_START_ACTION),
            self::PROPERTY_COUNTDOWN_ACTION                    => $this->ReadPropertyString(self::PROPERTY_COUNTDOWN_ACTION),
            self::PROPERTY_COUNTDOWN_END_ACTION                => $this->ReadPropertyString(self::PROPERTY_COUNTDOWN_END_ACTION),
            self::PROPERTY_ALARM_DURATION_SECONDS              => $this->ReadPropertyInteger(self::PROPERTY_ALARM_DURATION_SECONDS),
            self::PROPERTY_AUTO_REARM_AFTER_ALARM              => $this->ReadBooleanProperty(self::PROPERTY_AUTO_REARM_AFTER_ALARM),
            self::PROPERTY_ALARM_ESCALATION_STEPS              => $this->ReadPropertyString(self::PROPERTY_ALARM_ESCALATION_STEPS),
            self::PROPERTY_PUSH_NOTIFICATION_MODE              => $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_MODE),
            self::PROPERTY_PUSH_NOTIFICATION_APPLICABLE_TO     => $this->ReadPropertyString(self::PROPERTY_PUSH_NOTIFICATION_APPLICABLE_TO),
            self::PROPERTY_PUSH_NOTIFICATION_TILE_ID           => $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID),
            self::PROPERTY_PUSH_NOTIFICATION_DELAY_SECONDS     => $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_DELAY_SECONDS),
            self::PROPERTY_PUSHOVER_NOTIFICATION_MODE          => $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_NOTIFICATION_MODE),
            self::PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO => $this->ReadPropertyString(self::PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO),
            self::PROPERTY_PUSHOVER_APPLICATION_TOKEN          => $this->ReadPropertyString(self::PROPERTY_PUSHOVER_APPLICATION_TOKEN),
            self::PROPERTY_PUSHOVER_USER_KEY                   => $this->ReadPropertyString(self::PROPERTY_PUSHOVER_USER_KEY),
            self::PROPERTY_PUSHOVER_DEVICE                     => $this->ReadPropertyString(self::PROPERTY_PUSHOVER_DEVICE),
            self::PROPERTY_PUSHOVER_PRIORITY                   => $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_PRIORITY),
            self::PROPERTY_PUSHOVER_SOUND                      => $this->ReadPropertyString(self::PROPERTY_PUSHOVER_SOUND),
            self::PROPERTY_PUSHOVER_DELAY_SECONDS              => $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_DELAY_SECONDS),
            self::PROPERTY_PUSHOVER_EMERGENCY_RETRY_SECONDS    => $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_EMERGENCY_RETRY_SECONDS),
            self::PROPERTY_PUSHOVER_EMERGENCY_EXPIRE_SECONDS   => $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_EMERGENCY_EXPIRE_SECONDS),
            self::PROPERTY_FAULT_ACTION                        => $this->ReadPropertyString(self::PROPERTY_FAULT_ACTION),
            self::PROPERTY_FAULT_CLEARED_ACTION                => $this->ReadPropertyString(self::PROPERTY_FAULT_CLEARED_ACTION),
            self::PROPERTY_FULLY_DISARMED_ACTION               => $this->ReadPropertyString(self::PROPERTY_FULLY_DISARMED_ACTION),
            self::PROPERTY_DISARM_CODE                         => $this->ReadPropertyString(self::PROPERTY_DISARM_CODE),
            self::PROPERTY_DISARM_USERS                        => $this->ReadPropertyString(self::PROPERTY_DISARM_USERS),
            self::PROPERTY_DISARM_MAX_ATTEMPTS                 => $this->ReadPropertyInteger(self::PROPERTY_DISARM_MAX_ATTEMPTS),
            self::PROPERTY_DISARM_LOCKOUT_SECONDS              => $this->ReadPropertyInteger(self::PROPERTY_DISARM_LOCKOUT_SECONDS),
            self::PROPERTY_SENSOR_INTEGRITY_INTERVAL_SECONDS   => $this->ReadPropertyInteger(self::PROPERTY_SENSOR_INTEGRITY_INTERVAL_SECONDS),
            self::PROPERTY_AUTOMATIC_ARMING_SCHEDULES          => $this->ReadPropertyString(self::PROPERTY_AUTOMATIC_ARMING_SCHEDULES),
            self::PROPERTY_EXTERNAL_EVENT_API_ENABLED          => $this->ReadBooleanProperty(self::PROPERTY_EXTERNAL_EVENT_API_ENABLED),
            self::PROPERTY_EXTERNAL_EVENT_SOURCES              => $this->ReadPropertyString(self::PROPERTY_EXTERNAL_EVENT_SOURCES)
        ];
        $scriptID = $this->ReadPropertyInteger(self::PROPERTY_PASSAGE_END_SCRIPT);
        if ($scriptID > 0) {
            $configuration[self::PROPERTY_PASSAGE_END_SCRIPT] = $scriptID;
        }

        return json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function AppliedSecurityConfiguration(): string
    {
        return self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX . $this->CurrentSecurityConfiguration();
    }

    private function IsSecurityConfigurationLocked(): bool
    {
        try {
            foreach ($this->ReadPartitionRuntime() as $runtime) {
                if ($runtime['State'] !== self::STATE_DISARMED || $runtime['Mode'] !== self::MODE_NONE) {
                    return true;
                }
            }
        } catch (Throwable) {
            // During early instance creation the state variables may not yet
            // be available. The normal property validation remains in force.
        }

        return false;
    }

    /**
     * Registers boolean properties while keeping the lightweight test doubles
     * compatible with older Symcon method stubs.
     */
    private function RegisterBooleanProperty(string $name, bool $default): void
    {
        if (method_exists($this, 'RegisterPropertyBoolean')) {
            $this->RegisterPropertyBoolean($name, $default);

            return;
        }

        $this->RegisterPropertyInteger($name, $default ? 1 : 0);
    }

    private function ReadBooleanProperty(string $name): bool
    {
        if (method_exists($this, 'ReadPropertyBoolean')) {
            return $this->ReadPropertyBoolean($name);
        }

        return $this->ReadPropertyInteger($name) === 1;
    }

    private function IPSViewHookAddress(): string
    {
        return 'openhomealarm/' . $this->InstanceID;
    }

    private function ExternalAlarmEventHookAddress(): string
    {
        return 'openhomealarm-events/' . (int) ($this->InstanceID ?? 0) . '/v1/events';
    }

    private function EnsureExternalAlarmEventToken(): void
    {
        if (preg_match('/^[a-f0-9]{64}$/', $this->ReadAttributeString(self::ATTRIBUTE_EXTERNAL_EVENT_TOKEN)) === 1) {
            return;
        }

        $this->WriteAttributeString(
            self::ATTRIBUTE_EXTERNAL_EVENT_TOKEN,
            $this->GenerateExternalAlarmEventToken()
        );
    }

    private function GenerateExternalAlarmEventToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function EnsureIPSViewToken(): void
    {
        if (
            !method_exists($this, 'ReadAttributeInteger')
            || !method_exists($this, 'WriteAttributeInteger')
        ) {
            return;
        }

        if ($this->IPSViewToken() !== str_repeat('0', 32)) {
            return;
        }

        foreach ([
            self::ATTRIBUTE_IPSVIEW_TOKEN_1,
            self::ATTRIBUTE_IPSVIEW_TOKEN_2,
            self::ATTRIBUTE_IPSVIEW_TOKEN_3,
            self::ATTRIBUTE_IPSVIEW_TOKEN_4
        ] as $attribute) {
            $this->WriteAttributeInteger($attribute, random_int(1, 0x7FFFFFFF));
        }
    }

    private function IPSViewToken(): string
    {
        if (!method_exists($this, 'ReadAttributeInteger')) {
            return str_repeat('0', 32);
        }

        return implode('', array_map(
            fn (string $attribute): string => sprintf('%08x', $this->ReadAttributeInteger($attribute)),
            [
                self::ATTRIBUTE_IPSVIEW_TOKEN_1,
                self::ATTRIBUTE_IPSVIEW_TOKEN_2,
                self::ATTRIBUTE_IPSVIEW_TOKEN_3,
                self::ATTRIBUTE_IPSVIEW_TOKEN_4
            ]
        ));
    }

    private function UpdateIPSViewHTML(): void
    {
        if (!$this->IsIPSViewHTMLPageEnabled()) {
            $this->ClearDisabledIPSViewLoader();

            return;
        }

        $this->UpdateIPSViewHTMLVariable(
            self::IDENT_IPSVIEW_ALARM,
            $this->GetIPSViewHTML()
        );
    }

    /** Removes generated loader HTML while retaining the output variable and its references. */
    private function ClearDisabledIPSViewLoader(): void
    {
        try {
            $variableID = $this->IPSViewHTMLVariableID(self::IDENT_IPSVIEW_ALARM);
            if ($variableID <= 0) {
                return;
            }

            $html = GetValue($variableID);
            if (!is_string($html) || (!str_contains($html, '<script id="oha-ipsview-config"')
                && !str_contains($html, '<script data-oha-ipsview-config'))) {
                return;
            }

            $ident = $this->IPSViewHTMLModuleVariableIdent(self::IDENT_IPSVIEW_ALARM, $variableID);
            if ($ident !== null) {
                $cleared = $this->SetValue($ident, '') !== false;
            } else {
                $cleared = !(IPS_GetObject($variableID)['ObjectIsReadOnly'] ?? false)
                    && SetValueString($variableID, '');
            }
            if (!$cleared) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der IPSView-Loader konnte nicht aus der WebContent-Variable entfernt werden.');
            }
        } catch (Throwable $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der IPSView-Loader konnte nicht aus der WebContent-Variable entfernt werden.', ['Fehlertyp' => $exception::class]);
        }
    }

    /**
     * Returns the lightweight HTML-Box wrapper for the stable IPSView dashboard origin.
     *
     * IPSView recreates the browser used for inline HTML whenever the page is left or
     * the client restarts. Loading the application itself from the authenticated hook
     * gives its local storage a stable HTTP origin while the wrapper remains compatible
     * with the existing WebContent variable.
     */
    private function RenderIPSViewEmbedHTML(): string
    {
        $configuration = $this->EncodeVisualizationHTMLJSON([
            'path'  => '/hook/' . $this->IPSViewHookAddress(),
            'token' => $this->IPSViewToken(),
            'title' => 'OpenHomeAlarm',
            'error' => $this->Translate('The OpenHomeAlarm view could not be loaded. Please regenerate the IPSView HTML in the instance configuration.')
        ]);
        $loader = $this->VisualizationHTTPOriginScript() . "\n"
            . (string) file_get_contents(__DIR__ . '/visualization/ipsview-loader.js');

        return <<<HTML
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <title>OpenHomeAlarm</title>
</head>
<body>
    <div data-oha-ipsview-loader>
        <style>
            [data-oha-ipsview-loader][data-oha-ipsview-layout="viewport"] {
                position: fixed;
                inset: 0;
            }
            [data-oha-ipsview-loader][data-oha-ipsview-layout="container"] {
                position: relative;
                height: 100%;
            }
            /* Reserve usable space only when the host leaves the wrapper's height automatic. */
            [data-oha-ipsview-loader][data-oha-ipsview-layout="container"]::before {
                content: "";
                display: block;
                height: clamp(18rem, 70vh, 48rem);
                max-height: 100%;
            }
            [data-oha-ipsview-loader] > [data-oha-ipsview-frame]:not([hidden]) {
                display: block;
                position: absolute;
                inset: 0;
                width: 100%;
                height: 100%;
                border: 0;
            }
            [data-oha-ipsview-loader] > [data-oha-ipsview-error] {
                box-sizing: border-box;
                margin: 0;
                padding: 1rem;
                color: #8b1e1e;
                font: 600 14px/1.45 sans-serif;
            }
        </style>
        <p data-oha-ipsview-error role="status" hidden></p>
        <iframe data-oha-ipsview-frame title="OpenHomeAlarm" referrerpolicy="no-referrer" hidden></iframe>
        <script data-oha-ipsview-config type="application/json">{$configuration}</script>
        <script>{$loader}</script>
    </div>
</body>
</html>
HTML;
    }

    private function RenderVisualizationHTML(bool $ipsView): string
    {
        $runtime = $ipsView
            ? [
                'endpoint'           => '/hook/' . $this->IPSViewHookAddress(),
                'token'              => $this->IPSViewToken(),
                'paletteVersion'     => $this->IPSViewPaletteVersion(),
                'pollInterval'       => 3000,
                'activePollInterval' => 1000,
                'hiddenPollInterval' => 15000
            ]
            : null;

        return $this->RenderVisualizationHTMLPage($ipsView, [
            'language'          => $this->NormalizeHelperTranslationLanguage(
                $this->ResolveHelperTranslationLanguage()
            ),
            'classes'           => $ipsView ? ['oha-ipsview', 'oha-style-shared'] : [],
            'rootFontSize'      => $ipsView ? $this->IPSViewStyleRootFontSize() : '100%',
            'title'             => 'OpenHomeAlarm',
            'visualizationTheme'=> $this->VisualizationThemeCSS(),
            'ipsViewStyle'      => $ipsView ? $this->IPSViewDashboardStyle() : '',
            'state'             => $this->ControlStatePayload(),
            'runtime'           => $runtime,
            'translations'      => $ipsView ? $this->IPSViewTranslationsFromLocale() : [],
            'options'           => [
                'instanceId'                   => $this->InstanceID,
                'showEventHistory'             => $this->ReadBooleanProperty(self::PROPERTY_SHOW_EVENT_HISTORY),
                'showDiagnostics'              => $this->ReadBooleanProperty(self::PROPERTY_SHOW_DIAGNOSTICS),
                'showAlarmResponseSelection'   => $this->ReadBooleanProperty(self::PROPERTY_SHOW_ALARM_RESPONSE_SELECTION),
                'showAutomaticBypassSelection' => $this->ReadBooleanProperty(self::PROPERTY_SHOW_AUTOMATIC_BYPASS_SELECTION)
            ]
        ]);
    }

    /** @return array<string,mixed> */
    private function ControlStatePayload(?array $interaction = null): array
    {
        $state = json_decode($this->GetControlState(), true, 512, JSON_THROW_ON_ERROR);

        return AlarmControlStateAdapter::withInteraction($state, $interaction);
    }

    /** @return array<string,mixed>|null */
    private function ExecuteVisualizationAction(string $Ident, mixed $Value): ?array
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Aktion' => $Ident]);
        try {
            $readOnly = in_array($Ident, ['RefreshVisualization', 'ExportEventHistory', 'ExportDiagnostics'], true);
            if (!$readOnly && !($runtimeOperation = $this->BeginRuntimeOperation())) {
                return $debugResult = null;
            }

            $command = AlarmVisualizationAdapter::command($Ident, $Value);
            $Value = $command['Value'];

            switch ($command['Action']) {
                case 'ArmPartition':
                    $this->ArmPartition(
                        $Value['PartitionID'],
                        $Value['Value'],
                        null,
                        $Value['Silent'],
                        $Value['BypassActiveSensors']
                    );

                    return $debugResult = null;

                case 'ArmPartitions':
                    $this->ArmPartitions(
                        $Value['PartitionIDs'],
                        $Value['Value'],
                        null,
                        $Value['Silent'],
                        $Value['BypassActiveSensors']
                    );

                    return $debugResult = null;

                case 'DisarmPartition':
                    $this->DisarmPartitionWithCode($Value['PartitionID'], '');

                    return $debugResult = null;

                case 'DisarmPartitionWithCode':
                    if ($this->DisarmPartitionWithCode($Value['PartitionID'], $Value['Value'])) {
                        return $debugResult = ['Type' => 'disarm_code', 'Success' => true];
                    }

                    $codeProtection = $this->ReadDisarmCodeProtectionStatus();

                    return $debugResult = [
                        'Type'             => 'disarm_code',
                        'Success'          => false,
                        'Reason'           => $codeProtection['Locked'] ? 'locked' : 'rejected',
                        'LockoutRemaining' => $codeProtection['LockoutRemaining']
                    ];

                case 'ClearAlarmMemoryPartition':
                    $this->ClearAlarmMemoryPartition($Value['PartitionID']);

                    return $debugResult = null;

                case 'ClearSensorBypassesPartition':
                    $this->ClearSensorBypassesPartition($Value['PartitionID']);

                    return $debugResult = null;

                case 'BypassSensorPartition':
                    $this->BypassSensorPartition($Value['PartitionID'], $Value['Value']);

                    return $debugResult = null;

                case 'RemoveSensorBypassPartition':
                    $this->RemoveSensorBypassPartition($Value['PartitionID'], $Value['Value']);

                    return $debugResult = null;

                case 'ResetAlarmOutputPartition':
                    $this->ResetAlarmOutputPartition($Value['PartitionID']);

                    return $debugResult = null;

                case 'ResetFalseAlarmPartition':
                    $this->ResetFalseAlarmPartition($Value['PartitionID']);

                    return $debugResult = null;

                case 'ResetFalseAlarmPartitionWithCode':
                    if ($this->ResetFalseAlarmPartitionWithCode($Value['PartitionID'], $Value['Value'])) {
                        return $debugResult = ['Type' => 'disarm_code', 'Success' => true];
                    }

                    $codeProtection = $this->ReadDisarmCodeProtectionStatus();

                    return $debugResult = [
                        'Type'             => 'disarm_code',
                        'Success'          => false,
                        'Reason'           => $codeProtection['Locked'] ? 'locked' : 'rejected',
                        'LockoutRemaining' => $codeProtection['LockoutRemaining']
                    ];

                case 'StopSignalGenerator':
                    $this->StopSignalGenerator();

                    return $debugResult = null;

                case 'StopSignalGeneratorWithCode':
                    if ($this->StopSignalGeneratorWithCode($Value)) {
                        return $debugResult = ['Type' => 'disarm_code', 'Success' => true];
                    }

                    $codeProtection = $this->ReadDisarmCodeProtectionStatus();

                    return $debugResult = [
                        'Type'             => 'disarm_code',
                        'Success'          => false,
                        'Reason'           => $codeProtection['Locked'] ? 'locked' : 'rejected',
                        'LockoutRemaining' => $codeProtection['LockoutRemaining']
                    ];

                case 'Arm':
                    $this->Arm($Value);

                    return $debugResult = null;

                case 'Disarm':
                    $this->DisarmWithCode('');

                    return $debugResult = null;

                case 'DisarmWithCode':
                    if ($this->DisarmWithCode($Value)) {
                        return $debugResult = ['Type' => 'disarm_code', 'Success' => true];
                    }

                    $codeProtection = $this->ReadDisarmCodeProtectionStatus();

                    return $debugResult = [
                        'Type'             => 'disarm_code',
                        'Success'          => false,
                        'Reason'           => $codeProtection['Locked'] ? 'locked' : 'rejected',
                        'LockoutRemaining' => $codeProtection['LockoutRemaining']
                    ];

                case 'RefreshVisualization':
                    return $debugResult = null;

                case 'ExportEventHistory':
                    return $debugResult = [
                        'Type'     => 'event_history_export',
                        'Format'   => $Value,
                        'Filename' => sprintf('openhomealarm-events-%s.%s', date('Ymd-His'), $Value),
                        'Content'  => $this->ExportEventHistory($Value)
                    ];

                case 'ExportDiagnostics':
                    return $debugResult = [
                        'Type'     => 'diagnostics_export',
                        'Format'   => $Value,
                        'Filename' => sprintf('openhomealarm-diagnostics-%s.%s', date('Ymd-His'), $Value),
                        'Content'  => $this->ExportDiagnostics($Value)
                    ];

                case 'BypassSensor':
                    $this->BypassSensor($Value);

                    return $debugResult = null;

                case 'RemoveSensorBypass':
                    $this->RemoveSensorBypass($Value);

                    return $debugResult = null;

                case 'ClearSensorBypasses':
                    $this->ClearSensorBypasses();

                    return $debugResult = null;

                case 'ClearAlarmMemory':
                    $this->ClearAlarmMemory();

                    return $debugResult = null;

                case 'ResetAlarmOutput':
                    $this->ResetAlarmOutput();

                    return $debugResult = null;

                case 'ResetFalseAlarm':
                    $this->ResetFalseAlarm();

                    return $debugResult = null;

                default:
                    throw new InvalidArgumentException('Unknown visualization action.');
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            if ($runtimeOperation ?? false) {
                $this->EndRuntimeOperation();
            }
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** @return array<string,mixed>|null */
    private function ExecuteVisualizationActionForClient(
        string $ident,
        mixed $value,
        mixed $clientName
    ): ?array {
        return $this->ExecuteWithVisualizationClientName(
            $clientName,
            fn (): ?array => $this->ExecuteVisualizationAction($ident, $value)
        );
    }

    private function ExecuteWithVisualizationClientName(mixed $clientName, Closure $callback): mixed
    {
        $previousClientName = $this->visualizationClientName;
        $this->visualizationClientName = $this->NormalizeVisualizationClientName($clientName);
        try {
            return $callback();
        } finally {
            $this->visualizationClientName = $previousClientName;
        }
    }

    /**
     * @return array{Value:mixed,ClientName:mixed}
     */
    private function DecodeVisualizationActionEnvelope(mixed $value): array
    {
        $unchanged = ['Value' => $value, 'ClientName' => null];
        if (!is_string($value) || $value === '') {
            return $unchanged;
        }

        try {
            $decoded = json_decode($value, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $unchanged;
        }

        if (
            !is_array($decoded)
            || ($decoded['Transport'] ?? null) !== self::VISUALIZATION_ACTION_TRANSPORT
            || ($decoded['Version'] ?? null) !== self::VISUALIZATION_ACTION_TRANSPORT_VERSION
            || !array_key_exists('Value', $decoded)
        ) {
            return $unchanged;
        }

        return [
            'Value'      => $decoded['Value'],
            'ClientName' => $decoded['ClientName'] ?? null
        ];
    }

    private function NormalizeVisualizationClientName(mixed $clientName): string
    {
        if (!is_string($clientName)) {
            return '';
        }

        $clientName = function_exists('mb_substr')
            ? mb_substr($clientName, 0, 256, 'UTF-8')
            : substr($clientName, 0, 1024);
        $normalized = preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', $clientName);
        if (!is_string($normalized)) {
            return '';
        }

        $normalized = trim($normalized);
        if ($normalized === '') {
            return '';
        }

        return function_exists('mb_substr')
            ? mb_substr($normalized, 0, 64, 'UTF-8')
            : substr($normalized, 0, 64);
    }

    /** @param array<string,mixed> $payload */
    private function OutputIPSViewResponse(array $payload, int $statusCode = 200): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Antwort an IPSView wird übergeben.', ['HTTPStatus' => $statusCode, 'EnthältFehler' => isset($payload['Error'])]);
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            header('Access-Control-Allow-Origin: *');

            echo json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    private function OutputIPSViewHTMLResponse(string $html): void
    {
        $this->AlarmDebug(
            __FUNCTION__,
            __LINE__,
            'SENDEN',
            'IPSView-Dashboard wird über den authentifizierten WebHook ausgeliefert.',
            ['AntwortBytes' => strlen($html)]
        );
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');

        echo $html;
    }

    /**
     * Pushes the complete control state to every active HTML-SDK visualization.
     *
     * Visualization delivery must never influence the alarm state machine. Any
     * unexpected visualization error is therefore limited to a debug message.
     */
    private function PublishVisualizationState(?array $interaction = null): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            try {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Bedienzustand wird an die HTML-SDK-Visualisierung übergeben.');
                if ($interaction === null) {
                    $accepted = $this->UpdateVisualizationValue($this->GetControlState());
                    $this->AlarmDebug(__FUNCTION__, __LINE__, $accepted ? 'EMPFANG' : 'FEHLER', $accepted
                        ? 'Symcon hat den Bedienzustand angenommen; die Anzeige beim Client ist damit noch nicht bestätigt.'
                        : 'Symcon hat die Aktualisierung der Visualisierung abgelehnt.');

                    return;
                }

                $accepted = $this->UpdateVisualizationValue(AlarmControlStateAdapter::encode(
                    $this->ControlStatePayload($interaction)
                ));
                $this->AlarmDebug(__FUNCTION__, __LINE__, $accepted ? 'EMPFANG' : 'FEHLER', $accepted
                    ? 'Symcon hat den Bedienzustand angenommen; die Anzeige beim Client ist damit noch nicht bestätigt.'
                    : 'Symcon hat die Aktualisierung der Visualisierung abgelehnt.');
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Der Zustand konnte nicht an die Visualisierung übergeben werden; die Alarmverarbeitung läuft weiter.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    /**
     * @param list<array<string,mixed>> $sensors
     * @param list<array<string,mixed>> $faultInputs
     *
     * @return array{Value:int,Ready:bool,CanArm:bool,Blockers:list<array<string,mixed>>}
     */
    private function BuildControlModeStatus(
        int $mode,
        bool $ready,
        bool $isDisarmed,
        array $sensors,
        array $faultInputs,
        string $configurationError = ''
    ): array {
        $blockers = array_merge(
            $this->BuildControlSensorBlockerDetails($mode, $sensors),
            $this->BuildControlFaultDetails($faultInputs, true)
        );
        if ($configurationError !== '') {
            $blockers[] = [
                'Kind'       => 'configuration',
                'VariableID' => 0,
                'Name'       => $configurationError,
                'Reason'     => 'configuration_error',
                'Bypassable' => false
            ];
        }

        return [
            'Value'    => $mode,
            'Ready'    => $configurationError === '' && $ready,
            'CanArm'   => $configurationError === '' && $isDisarmed && $ready,
            'Blockers' => $blockers
        ];
    }

    /** @return array{global:bool,home:bool,away:bool,night:bool} */
    private function UnavailableReadiness(): array
    {
        return [
            'global' => false,
            'home'   => false,
            'away'   => false,
            'night'  => false
        ];
    }

    /** @param array<string,bool> $capabilities
     * @return array<string,bool>
     */
    private function DisableControlCapabilities(array $capabilities): array
    {
        return array_replace(array_fill_keys(array_keys($capabilities), false), [
            'CodeRequired' => $capabilities['CodeRequired']
        ]);
    }

    /** @return array<string,array{Label:string,Visible:bool}> */
    private function ModePresentation(): array
    {
        return [
            'home' => [
                'Label'   => $this->ConfiguredModeLabel(self::PROPERTY_HOME_MODE_LABEL, 'Home'),
                'Visible' => $this->ReadBooleanProperty(self::PROPERTY_SHOW_HOME_MODE)
            ],
            'away' => [
                'Label'   => $this->ConfiguredModeLabel(self::PROPERTY_AWAY_MODE_LABEL, 'Away'),
                'Visible' => $this->ReadBooleanProperty(self::PROPERTY_SHOW_AWAY_MODE)
            ],
            'night' => [
                'Label'   => $this->ConfiguredModeLabel(self::PROPERTY_NIGHT_MODE_LABEL, 'Night'),
                'Visible' => $this->ReadBooleanProperty(self::PROPERTY_SHOW_NIGHT_MODE)
            ]
        ];
    }

    private function ConfiguredModeLabel(string $property, string $fallback): string
    {
        $label = trim($this->ReadPropertyString($property));

        return $label !== '' ? substr($label, 0, 80) : $this->Translate($fallback);
    }

    private function ConfigurationErrorMessage(string $kind, UnexpectedValueException $exception): string
    {
        $detail = match ($exception->getMessage()) {
            'Fault input partition references an unknown partition.',
            'Sensor partition references an unknown partition.' => $this->Translate('An assigned area no longer exists. Select an existing area.'),
            'Fault input partition must reference an enabled partition.',
            'Sensor partition must reference an enabled partition.' => $this->Translate('An assigned area is disabled. Enable it or select another area.'),
            'A fault input variable can only be configured once.'   => $this->Translate(
                'The same variable is assigned to more than one fault input. Remove the duplicate row in Fault inputs and apply the configuration again.'
            ),
            'An identical sensor configuration can only be configured once.' => $this->Translate(
                'An identical sensor row exists more than once. Remove the duplicate row in Sensors and triggers and apply the configuration again.'
            ),
            default => $exception->getMessage()
        };
        $caption = $kind === 'fault'
            ? $this->Translate('Fault input configuration is invalid: %s')
            : $this->Translate('Sensor configuration is invalid: %s');

        return sprintf($caption, $detail);
    }

    /**
     * @param list<array<string,mixed>> $sensors
     *
     * @return list<array{Kind:string,VariableID:int,Name:string,Reason:string,Bypassable:bool}>
     */
    private function BuildControlSensorBlockerDetails(int $mode, array $sensors): array
    {
        $allowActiveExitRoute = $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS) > 0;
        $details = [];

        foreach ($sensors as $sensor) {
            if (!$sensor['Enabled'] || !$this->IsSensorMonitored($sensor) || $this->IsSensorBypassed($sensor)) {
                continue;
            }
            if ($sensor['VariableID'] <= 0) {
                continue;
            }
            if (!$sensor['AlwaysActive'] && !$this->IsSensorRelevantForMode($sensor, $mode)) {
                continue;
            }

            $triggerState = $this->IsExistingVariable($sensor['VariableID'])
                ? $this->GetSensorTriggerState($sensor)
                : null;
            if ($triggerState === false) {
                continue;
            }
            if ($triggerState === true && $this->CanIgnoreExitRouteSensor(
                $mode,
                $sensor,
                $allowActiveExitRoute
            )) {
                continue;
            }

            $details[] = [
                'Kind'       => 'sensor',
                'VariableID' => $sensor['VariableID'],
                'Name'       => $this->ResolveSensorDisplayName($sensor),
                'Reason'     => $triggerState === true ? 'triggered' : 'unavailable',
                'Bypassable' => !$sensor['AlwaysActive'] && $this->IsSensorUsedForArming($sensor)
            ];
        }

        return $details;
    }

    /**
     * @param list<array<string,mixed>> $faultInputs
     *
     * @return list<array{Kind:string,VariableID:int,Name:string,FaultType:int,Reason:string,BlockArming:bool,TriggerAlarm:bool,Bypassable:bool}>
     */
    private function BuildControlFaultDetails(array $faultInputs, bool $blockingOnly): array
    {
        $details = [];
        foreach ($faultInputs as $faultInput) {
            if (!$faultInput['Enabled'] || $faultInput['VariableID'] <= 0) {
                continue;
            }
            if ($blockingOnly && !$faultInput['BlockArming']) {
                continue;
            }

            $triggerState = $this->GetFaultTriggerState($faultInput);
            if ($triggerState === false) {
                continue;
            }

            $details[] = [
                'Kind'         => 'fault',
                'VariableID'   => $faultInput['VariableID'],
                'Name'         => $this->ResolveFaultDisplayName($faultInput),
                'FaultType'    => $faultInput['FaultType'],
                'Reason'       => $triggerState === true ? 'active' : 'unavailable',
                'BlockArming'  => $faultInput['BlockArming'],
                'TriggerAlarm' => $faultInput['TriggerAlarm'],
                'Bypassable'   => false
            ];
        }

        return $details;
    }

    /**
     * @param list<array<string,mixed>> $sensors
     *
     * @return list<array{Kind:string,VariableID:int,Name:string,Reason:string,BlockArming:bool,TriggerAlarm:bool,Bypassable:bool}>
     */
    private function BuildControlUnavailableSensorDetails(array $sensors): array
    {
        $details = [];
        foreach ($sensors as $sensor) {
            if (
                !$sensor['Enabled']
                || !$this->IsSensorMonitored($sensor)
                || $sensor['VariableID'] <= 0
                || $this->GetSensorTriggerState($sensor) !== null
            ) {
                continue;
            }

            $details[] = [
                'Kind'         => 'sensor',
                'VariableID'   => $sensor['VariableID'],
                'Name'         => $this->ResolveSensorDisplayName($sensor),
                'Reason'       => 'unavailable',
                'BlockArming'  => true,
                'TriggerAlarm' => false,
                'Bypassable'   => false
            ];
        }

        return $details;
    }

    /**
     * @param list<array<string,mixed>> $sensors
     *
     * @return list<array{VariableID:int,Name:string,Automatic?:bool}>
     */
    private function BuildControlBypassedSensorDetails(array $sensors): array
    {
        $details = [];
        $automatic = $this->ReadAutomaticBypassedSensorAssignments();
        foreach ($sensors as $sensor) {
            if (!$this->IsSensorBypassed($sensor)) {
                continue;
            }
            $detail = [
                'VariableID' => $sensor['VariableID'],
                'Name'       => $this->ResolveSensorDisplayName($sensor)
            ];
            if (in_array($this->SensorBypassKey($sensor['PartitionID'], $sensor['VariableID']), $automatic, true)) {
                $detail['Automatic'] = true;
            }
            $details[$sensor['VariableID']] = $detail;
        }

        return array_values($details);
    }

    /**
     * @param list<array<string,mixed>> $sensors
     * @return array{Active:bool,Phase:string,Sensor:string,RemainingSeconds:int}
     */
    private function BuildControlPassageState(string $partitionID, array $sensors): array
    {
        $passage = $this->ReadPassageRuntime()[$partitionID] ?? null;
        if (!is_array($passage)) {
            return ['Active' => false, 'Phase' => '', 'Sensor' => '', 'RemainingSeconds' => 0];
        }
        $sensorName = '';
        foreach ($sensors as $sensor) {
            if ($sensor['VariableID'] === $passage['VariableID']) {
                $sensorName = $this->ResolveSensorDisplayName($sensor);
                break;
            }
        }

        return [
            'Active'           => true,
            'Phase'            => $passage['Phase'],
            'Sensor'           => $sensorName,
            'RemainingSeconds' => max(0, $passage['Deadline'] - time())
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function CreateModePresentation(): array
    {
        return $this->ValuePresentation(
            min: self::MODE_NONE,
            max: self::MODE_NIGHT,
            intervals: [
                $this->CreateConstantInterval(self::MODE_NONE, $this->Translate('No arming mode')),
                $this->CreateConstantInterval(self::MODE_HOME, $this->Translate('Home')),
                $this->CreateConstantInterval(self::MODE_AWAY, $this->Translate('Away')),
                $this->CreateConstantInterval(self::MODE_NIGHT, $this->Translate('Night'))
            ]
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function CreateStatePresentation(): array
    {
        return $this->ValuePresentation(
            min: self::STATE_DISARMED,
            max: self::STATE_ALARM,
            intervals: [
                $this->CreateConstantInterval(self::STATE_DISARMED, $this->Translate('Disarmed')),
                $this->CreateConstantInterval(self::STATE_EXIT_DELAY, $this->Translate('Exit delay')),
                $this->CreateConstantInterval(self::STATE_ARMED, $this->Translate('Armed')),
                $this->CreateConstantInterval(self::STATE_ENTRY_DELAY, $this->Translate('Entry delay')),
                $this->CreateConstantInterval(self::STATE_ALARM, $this->Translate('Alarm'))
            ]
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function CreateReadinessPresentation(): array
    {
        return $this->OptionsPresentation([
            [
                'Value'       => false,
                'Caption'     => $this->Translate('Not ready'),
                'IconActive'  => false,
                'IconValue'   => '',
                'ColorActive' => false,
                'ColorValue'  => -1
            ],
            [
                'Value'       => true,
                'Caption'     => $this->Translate('Ready'),
                'IconActive'  => false,
                'IconValue'   => '',
                'ColorActive' => false,
                'ColorValue'  => -1
            ]
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function CreateConstantInterval(int $value, string $caption): array
    {
        return [
            'IntervalMinValue' => $value,
            'IntervalMaxValue' => $value,
            'ConstantActive'   => true,
            'ConstantValue'    => $caption,
            'ConversionFactor' => 1,
            'PrefixActive'     => false,
            'PrefixValue'      => '',
            'SuffixActive'     => false,
            'SuffixValue'      => '',
            'DigitsActive'     => false,
            'DigitsValue'      => 0,
            'IconActive'       => false,
            'IconValue'        => '',
            'ColorActive'      => false,
            'ColorValue'       => -1
        ];
    }

    /** @return list<array<string,mixed>> */
    private function DecodeSensorImportRows(string $encodedRows): array
    {
        return $this->DecodeImportRows($encodedRows, 'Correct the sensor list before searching.');
    }

    /** @return list<array<string,mixed>> */
    private function DecodeImportRows(string $encodedRows, string $errorMessage): array
    {
        $rows = json_decode($encodedRows, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new InvalidArgumentException($errorMessage);
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException($errorMessage);
            }
        }

        return $rows;
    }

    /**
     * @param list<array<string,mixed>> $sensors
     *
     * @return array{rows:list<array<string,mixed>>,existing:int,truncated:bool}
     */
    private function FindSensorCandidates(
        string $name,
        string $type,
        int $rootObjectID,
        bool $includeHidden,
        array $sensors
    ): array {
        return $this->FindVariableCandidates($name, $type, $rootObjectID, $includeHidden, $sensors);
    }

    private function CreateImportedVariableName(int $variableID, string $variableName): string
    {
        $variableName = trim($variableName);
        $variable = IPS_GetObject($variableID);
        $parentID = $variable['ParentID'] ?? 0;
        if (!is_int($parentID) || $parentID <= 0 || !IPS_ObjectExists($parentID)) {
            return $variableName;
        }

        $parentName = trim((string) (IPS_GetObject($parentID)['ObjectName'] ?? ''));
        if ($parentName === '') {
            return $variableName;
        }

        return sprintf('%s (%s)', $variableName, $parentName);
    }

    /**
     * @param list<array<string,mixed>> $configuredRows
     *
     * @return array{rows:list<array<string,mixed>>,existing:int,truncated:bool}
     */
    private function FindVariableCandidates(
        string $name,
        string $type,
        int $rootObjectID,
        bool $includeHidden,
        array $configuredRows
    ): array {
        $name = trim($name);
        $variableTypes = match ($type) {
            'bool'   => [0],
            'int'    => [1],
            'float'  => [2],
            'string' => [3],
            default  => throw new InvalidArgumentException('Select a valid variable type.')
        };
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Enter a variable name of at most 120 characters.');
        }
        if ($rootObjectID > 0) {
            if (!IPS_ObjectExists($rootObjectID)) {
                throw new InvalidArgumentException('Select a valid search root.');
            }
            $root = IPS_GetObject($rootObjectID);
            if (!in_array($root['ObjectType'] ?? null, [0, 1], true)) {
                throw new InvalidArgumentException('Select a category or instance as the search root.');
            }
        }

        $excludedIDs = [];
        foreach ($configuredRows as $configuredRow) {
            $variableID = $configuredRow['VariableID'] ?? null;
            if (is_int($variableID) && $variableID > 0) {
                $excludedIDs[] = $variableID;
            }
        }
        $result = VariableSearchHelper::Search(
            $rootObjectID,
            $name,
            $variableTypes,
            $includeHidden,
            self::SENSOR_SEARCH_MAX_DEPTH,
            self::SENSOR_SEARCH_MAX_OBJECTS,
            self::SENSOR_SEARCH_MAX_RESULTS,
            array_values(array_unique($excludedIDs))
        );
        $typeLabels = [
            0 => $this->Translate('Boolean'),
            1 => $this->Translate('Integer'),
            2 => $this->Translate('Float'),
            3 => $this->Translate('String')
        ];
        $rows = array_map(
            static fn (array $row): array => [
                'Selected'     => true,
                'Name'         => $row['Name'],
                'Path'         => $row['Path'],
                'VariableType' => $typeLabels[$row['VariableType']],
                'VariableID'   => $row['VariableID']
            ],
            $result['rows']
        );

        return [
            'rows'      => $rows,
            'existing'  => $result['excluded'],
            'truncated' => $result['truncated']
        ];
    }

    /**
     * @param array<string,mixed> $settings
     *
     * @return array<string,mixed>
     */
    private function NormalizeSensorImportSettings(array $settings, string $type): array
    {
        $booleanKeys = [
            'Enabled',
            'ArmHome',
            'ArmAway',
            'ArmNight',
            'AlwaysActive',
            'AllowAutomaticBypass',
            'AllowPassage',
            'ExitDelay',
            'EntryDelay',
            'RetriggerAlarm'
        ];
        foreach ($booleanKeys as $key) {
            if (!is_bool($settings[$key] ?? null)) {
                throw new InvalidArgumentException('Correct the shared sensor settings before adding.');
            }
        }
        $sensorType = $settings['SensorType'] ?? null;
        $condition = $settings['TriggerCondition'] ?? null;
        $triggerValue = $settings['TriggerValue'] ?? null;
        if (!is_int($sensorType) || !in_array($sensorType, self::VALID_SENSOR_TYPES, true)
            || !is_string($condition) || !in_array($condition, [
                AlarmTriggerValue::CONDITION_EQUALS,
                AlarmTriggerValue::CONDITION_NOT_EQUALS
            ], true)
            || !is_string($triggerValue)) {
            throw new InvalidArgumentException('Correct the shared sensor settings before adding.');
        }
        $triggerValue = $this->NormalizeSensorImportTriggerValue($type, $triggerValue);
        $alwaysActive = $settings['AlwaysActive'];

        return [
            'Enabled'              => $settings['Enabled'],
            'SensorType'           => $sensorType,
            'TriggerCondition'     => $condition,
            'TriggerValue'         => $triggerValue,
            'ArmHome'              => !$alwaysActive && $settings['ArmHome'],
            'ArmAway'              => !$alwaysActive && $settings['ArmAway'],
            'ArmNight'             => !$alwaysActive && $settings['ArmNight'],
            'AlwaysActive'         => $alwaysActive,
            'AllowAutomaticBypass' => !$alwaysActive && $settings['AllowAutomaticBypass'],
            'AllowPassage'         => !$alwaysActive && $settings['AllowPassage'],
            'ExitDelay'            => !$alwaysActive && $settings['ExitDelay'],
            'EntryDelay'           => !$alwaysActive && $settings['EntryDelay'],
            'RetriggerAlarm'       => $settings['RetriggerAlarm']
        ];
    }

    /**
     * @param array<string,mixed> $settings
     * @param list<array{Enabled:bool,ID:string,Name:string,Default:bool,SilentByDefault:bool}> $partitions
     *
     * @return array<string,mixed>
     */
    private function NormalizeFaultInputImportSettings(array $settings, string $type, array $partitions): array
    {
        foreach (['Enabled', 'BlockArming', 'TriggerAlarm'] as $key) {
            if (!is_bool($settings[$key] ?? null)) {
                throw new InvalidArgumentException('Correct the shared fault input settings before adding.');
            }
        }
        $partitionID = $settings['PartitionID'] ?? null;
        $faultType = $settings['FaultType'] ?? null;
        $triggerCondition = $settings['TriggerCondition'] ?? AlarmTriggerValue::CONDITION_EQUALS;
        $triggerValue = $settings['TriggerValue'] ?? null;
        if (!is_string($partitionID)
            || !is_int($faultType)
            || !in_array($faultType, self::VALID_FAULT_TYPES, true)
            || !is_string($triggerCondition)
            || !in_array($triggerCondition, [
                AlarmTriggerValue::CONDITION_EQUALS,
                AlarmTriggerValue::CONDITION_NOT_EQUALS
            ], true)
            || !is_string($triggerValue)) {
            throw new InvalidArgumentException('Correct the shared fault input settings before adding.');
        }
        $allowedPartitions = [];
        foreach ($partitions as $partition) {
            if ($partition['Enabled']) {
                $allowedPartitions[$partition['ID']] = true;
            }
        }
        if (!isset($allowedPartitions[$partitionID])) {
            throw new InvalidArgumentException('The selected alarm partition changed; reopen the importer.');
        }

        return [
            'Enabled'          => $settings['Enabled'],
            'PartitionID'      => $partitionID,
            'FaultType'        => $faultType,
            'TriggerCondition' => $triggerCondition,
            'TriggerValue'     => $this->NormalizeSensorImportTriggerValue($type, $triggerValue),
            'BlockArming'      => $settings['BlockArming'],
            'TriggerAlarm'     => $settings['TriggerAlarm']
        ];
    }

    private function NormalizeSensorImportTriggerValue(string $type, string $triggerValue): string
    {
        $trimmed = trim($triggerValue);

        return match ($type) {
            'bool' => match (strtolower($trimmed)) {
                'true', '1'  => 'true',
                'false', '0' => 'false',
                default      => throw new InvalidArgumentException('Enter true or false as the Boolean comparison value.')
            },
            'int' => preg_match('/^-?\d+$/', $trimmed) === 1
                ? (string) (int) $trimmed
                : throw new InvalidArgumentException('Enter a whole number as the comparison value.'),
            'float' => is_numeric($trimmed)
                ? json_encode((float) $trimmed, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)
                : throw new InvalidArgumentException('Enter a number as the comparison value.'),
            'string' => $triggerValue,
            default  => throw new InvalidArgumentException('Select a valid variable type.')
        };
    }

    /**
     * @param list<array<string,mixed>> $selectedRows
     * @param list<array{Enabled:bool,ID:string,Name:string,Default:bool,SilentByDefault:bool}> $partitions
     *
     * @return list<string>
     */
    private function ResolveSensorImportPartitionIDs(array $selectedRows, array $partitions): array
    {
        $allowed = [];
        foreach ($partitions as $partition) {
            if ($partition['Enabled']) {
                $allowed[$partition['ID']] = true;
            }
        }
        $selected = [];
        foreach ($selectedRows as $row) {
            if (!is_array($row) || ($row['Selected'] ?? false) !== true) {
                continue;
            }
            $partitionID = $row['ID'] ?? null;
            if (!is_string($partitionID) || !isset($allowed[$partitionID])) {
                throw new InvalidArgumentException('The selected alarm partitions changed; reopen the importer.');
            }
            $selected[$partitionID] = true;
        }
        if ($selected === []) {
            throw new InvalidArgumentException('Select at least one alarm partition.');
        }

        return array_keys($selected);
    }

    /**
     * @return list<array{caption:string,value:int}>
     */
    private function CreateSensorTypeOptions(): array
    {
        return [
            ['caption' => $this->Translate('Opening contact'), 'value' => self::SENSOR_TYPE_OPENING],
            ['caption' => $this->Translate('Motion detector'), 'value' => self::SENSOR_TYPE_MOTION],
            ['caption' => $this->Translate('Glass break detector'), 'value' => self::SENSOR_TYPE_GLASS_BREAK],
            ['caption' => $this->Translate('Smoke detector'), 'value' => self::SENSOR_TYPE_SMOKE],
            ['caption' => $this->Translate('Water detector'), 'value' => self::SENSOR_TYPE_WATER],
            ['caption' => $this->Translate('Panic trigger'), 'value' => self::SENSOR_TYPE_PANIC],
            ['caption' => $this->Translate('Other trigger'), 'value' => self::SENSOR_TYPE_OTHER]
        ];
    }

    /**
     * @return list<array{caption:string,value:int}>
     */
    private function CreateFaultTypeOptions(): array
    {
        return [
            ['caption' => $this->Translate('Tamper'), 'value' => self::FAULT_TYPE_TAMPER],
            ['caption' => $this->Translate('Battery / power'), 'value' => self::FAULT_TYPE_POWER],
            ['caption' => $this->Translate('Communication'), 'value' => self::FAULT_TYPE_COMMUNICATION],
            ['caption' => $this->Translate('Device fault'), 'value' => self::FAULT_TYPE_DEVICE],
            ['caption' => $this->Translate('Other fault'), 'value' => self::FAULT_TYPE_OTHER]
        ];
    }

    /**
     * @param list<array{Enabled:bool,ID:string,Name:string,Default:bool}> $partitions
     *
     * @return list<array{caption:string,value:string}>
     */
    private function CreatePartitionOptions(array $partitions): array
    {
        $options = [];
        foreach ($partitions as $partition) {
            if (!$partition['Enabled']) {
                continue;
            }
            $options[] = [
                'caption' => $partition['Name'],
                'value'   => $partition['ID']
            ];
        }

        return $options;
    }

    /** @return list<array{caption:string,value:int}> */
    private function AlarmEscalationResetModeOptions(): array
    {
        return [
            ['caption' => $this->Translate('No reset'), 'value' => 0],
            ['caption' => $this->Translate('Invert Boolean automatically'), 'value' => 1],
            ['caption' => $this->Translate('Use custom reset action'), 'value' => 2]
        ];
    }

    /** @return list<array<string,mixed>> */
    private function CustomResetActionFormItems(int $resetMode, string $resetAction = ''): array
    {
        if ($resetMode !== 2) {
            return [];
        }

        $item = [
            'type'     => 'SelectAction',
            'name'     => 'ResetAction',
            'caption'  => $this->Translate('Custom reset action'),
            'targetID' => -2
        ];
        if ($resetAction !== '') {
            $item['value'] = $resetAction;
        }

        return [$item];
    }

    /**
     * Reads an integer from a List edit row. Symcon exposes the row as an IPSList
     * object with array-style access instead of a native PHP array.
     */
    private function ReadSensorEditInteger(mixed $sensor, string $key, int $default): int
    {
        if (!is_array($sensor) && !is_object($sensor)) {
            throw new UnexpectedValueException('Sensor edit row must support array-style access.');
        }

        $value = $sensor[$key] ?? $default;
        if (!is_int($value)) {
            throw new UnexpectedValueException(sprintf('Sensor edit field %s must be integer.', $key));
        }

        return $value;
    }

    private function IsExistingVariable(int $variableID): bool
    {
        return $variableID > 0 && IPS_VariableExists($variableID);
    }

    /**
     * @param list<array<string,mixed>>|null $sensors
     * @param list<array<string,mixed>>|null $faultInputs
     *
     * @return array<string,mixed>
     */
    private function BuildDiagnosticsPayload(?array $sensors = null, ?array $faultInputs = null): array
    {
        $items = [];
        foreach ($sensors ?? $this->ReadConfiguredSensors() as $sensor) {
            $items[] = $this->BuildDiagnosticItem(
                'sensor',
                $this->ResolveSensorDisplayName($sensor),
                $sensor['VariableID'],
                $sensor['PartitionID'],
                $sensor['Enabled'],
                $sensor['Enabled'] && $this->IsSensorMonitored($sensor),
                fn (): ?bool => $this->GetSensorTriggerState($sensor)
            );
        }
        foreach ($faultInputs ?? $this->ReadConfiguredFaultInputs() as $faultInput) {
            $items[] = $this->BuildDiagnosticItem(
                'fault',
                $this->ResolveFaultDisplayName($faultInput),
                $faultInput['VariableID'],
                $faultInput['PartitionID'],
                $faultInput['Enabled'],
                $faultInput['Enabled'],
                fn (): ?bool => $this->GetFaultTriggerState($faultInput)
            );
        }

        return AlarmDiagnostics::build($items, time());
    }

    /** @return array<string,mixed> */
    private function BuildConfiguredDiagnosticsPayload(): array
    {
        $errors = [];
        try {
            $sensors = $this->ReadConfiguredSensors();
        } catch (UnexpectedValueException $exception) {
            $sensors = [];
            $errors[] = $this->ConfigurationErrorMessage('sensor', $exception);
        }
        try {
            $faultInputs = $this->ReadConfiguredFaultInputs();
        } catch (UnexpectedValueException $exception) {
            $faultInputs = [];
            $errors[] = $this->ConfigurationErrorMessage('fault', $exception);
        }

        $diagnostics = $this->BuildDiagnosticsPayload($sensors, $faultInputs);
        if ($errors === []) {
            return $diagnostics;
        }

        return $this->AddConfigurationErrorToDiagnostics(
            $diagnostics,
            $this->DefaultPartitionID(),
            implode(' ', $errors)
        );
    }

    /**
     * @param array<string,mixed> $diagnostics
     *
     * @return array<string,mixed>
     */
    private function AddConfigurationErrorToDiagnostics(
        array $diagnostics,
        string $partitionID,
        string $message
    ): array {
        $items = is_array($diagnostics['Items'] ?? null) ? $diagnostics['Items'] : [];
        $items[] = [
            'Kind'        => 'configuration',
            'Name'        => $message,
            'VariableID'  => 0,
            'PartitionID' => $partitionID,
            'Enabled'     => true,
            'Monitored'   => true,
            'Status'      => 'unreadable',
            'Active'      => null,
            'LastChanged' => 0,
            'LastUpdated' => 0
        ];

        return AlarmDiagnostics::build($items, time());
    }

    /**
     * @param Closure(): ?bool $readActive
     *
     * @return array<string,mixed>
     */
    private function BuildDiagnosticItem(
        string $kind,
        string $name,
        int $variableID,
        string $partitionID,
        bool $enabled,
        bool $monitored,
        Closure $readActive
    ): array {
        $variable = null;
        $active = null;
        $status = 'disabled';
        if ($monitored) {
            if (!$this->IsExistingVariable($variableID)) {
                $status = 'missing';
            } else {
                $variable = $this->GetSymconVariable($variableID);
                $active = $variable === null ? null : $readActive();
                $status = $active === null ? 'unreadable' : ($active ? 'triggered' : 'ready');
            }
        }

        return [
            'Kind'         => $kind,
            'Name'         => $name,
            'VariableID'   => $variableID,
            'PartitionID'  => $partitionID,
            'Enabled'      => $enabled,
            'Monitored'    => $monitored,
            'Status'       => $status,
            'Active'       => $active,
            'LastChanged'  => max(0, (int) ($variable['VariableChanged'] ?? 0)),
            'LastUpdated'  => max(0, (int) ($variable['VariableUpdated'] ?? 0))
        ];
    }

    /**
     * Reads a string from a List edit row. Symcon exposes the row as an IPSList
     * object with array-style access instead of a native PHP array.
     */
    private function ReadSensorEditString(mixed $sensor, string $key, string $default): string
    {
        if (!is_array($sensor) && !is_object($sensor)) {
            throw new UnexpectedValueException('Sensor edit row must support array-style access.');
        }

        $value = $sensor[$key] ?? $default;
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('Sensor edit field %s must be string.', $key));
        }

        return $value;
    }

    private function ReadSensorEditBoolean(mixed $sensor, string $key, bool $default): bool
    {
        if (!is_array($sensor) && !is_object($sensor)) {
            throw new UnexpectedValueException('Sensor edit row must support array-style access.');
        }
        $value = $sensor[$key] ?? $default;
        if (!is_bool($value)) {
            throw new UnexpectedValueException(sprintf('Sensor edit field %s must be boolean.', $key));
        }

        return $value;
    }

    private function SensorEditHasKey(mixed $sensor, string $key): bool
    {
        return (is_array($sensor) || is_object($sensor)) && isset($sensor[$key]);
    }

    /** @return array<string,mixed> */
    private function ReadSensorEditRow(mixed $sensor): array
    {
        if (is_array($sensor)) {
            return $sensor;
        }
        if (!$sensor instanceof \JsonSerializable) {
            return [];
        }

        try {
            $row = $sensor->jsonSerialize();
        } catch (\Throwable) {
            return [];
        }

        return is_array($row) ? $row : [];
    }

    /** @return list<array<string,mixed>> */
    private function CreateTriggerValueFormFields(
        int $variableID,
        string $triggerValue,
        string $caption,
        string $updateForm,
        string $setRawValue
    ): array {
        $hasVariable = $this->IsExistingVariable($variableID);
        $displayValue = $this->FormatTriggerValueCaption($variableID, $triggerValue);
        $options = $this->CreateRawTriggerValueOptions($variableID);

        return [
            [
                'type'     => 'ValidationTextBox',
                'name'     => 'TriggerValue',
                'caption'  => $this->Translate($caption),
                'value'    => $triggerValue,
                'visible'  => $hasVariable,
                'onChange' => $updateForm . '($id, $VariableID, $TriggerValue);'
            ],
            [
                'type'    => 'Label',
                'name'    => 'TriggerValueDisplay',
                'caption' => $displayValue,
                'visible' => $displayValue !== ''
            ],
            [
                'type'     => 'Select',
                'name'     => 'TriggerValueSuggestion',
                'caption'  => $this->Translate('Known raw values'),
                'options'  => $options,
                'value'    => '',
                'visible'  => count($options) > 1,
                'onChange' => 'if (str_starts_with($TriggerValueSuggestion, "raw:")) {'
                    . ' $raw = substr($TriggerValueSuggestion, 4); '
                    . $setRawValue . '($id, $raw); '
                    . $updateForm . '($id, $VariableID, $raw); }'
            ],
            [
                'type'    => 'Label',
                'name'    => 'TriggerValueHint',
                'caption' => $this->Translate('Select a variable to enter its raw value.'),
                'visible' => !$hasVariable
            ]
        ];
    }

    private function UpdateTriggerValueForm(int $variableID, string $triggerValue): void
    {
        $hasVariable = $this->IsExistingVariable($variableID);
        $displayValue = $this->FormatTriggerValueCaption($variableID, $triggerValue);
        $this->UpdateFormField('TriggerValue', 'visible', $hasVariable);
        $this->UpdateFormField('TriggerValueHint', 'visible', !$hasVariable);
        $this->UpdateFormField('TriggerValueDisplay', 'caption', $displayValue);
        $this->UpdateFormField('TriggerValueDisplay', 'visible', $displayValue !== '');
        $options = $this->CreateRawTriggerValueOptions($variableID);
        $this->UpdateFormField('TriggerValueSuggestion', 'options', json_encode($options, JSON_THROW_ON_ERROR));
        $this->UpdateFormField('TriggerValueSuggestion', 'value', '');
        $this->UpdateFormField('TriggerValueSuggestion', 'visible', count($options) > 1);
    }

    private function FormatTriggerValueCaption(int $variableID, string $triggerValue): string
    {
        $variableType = $this->GetSymconVariable($variableID)['VariableType'] ?? null;
        if (!is_int($variableType)) {
            return '';
        }

        $formatted = $this->GetRawTriggerValueLabel($variableID, $variableType, $triggerValue);

        return $formatted === '' ? '' : sprintf($this->Translate('Symcon display value: %s'), $formatted);
    }

    private function GetRawTriggerValueLabel(int $variableID, int $variableType, string $triggerValue): string
    {
        $rawValue = AlarmTriggerValue::parse($variableType, $triggerValue);
        if ($rawValue === null || (is_float($rawValue) && !is_finite($rawValue))) {
            return '';
        }

        try {
            $formatted = @GetValueFormattedEx($variableID, $rawValue);
        } catch (Throwable) {
            return '';
        }

        if (!is_string($formatted) || trim($formatted) === '' || $formatted === trim($triggerValue)
            || $formatted === AlarmTriggerValue::toStorageString($rawValue, $variableType)) {
            return '';
        }

        return $formatted;
    }

    /** @return list<array{caption:string,value:string}> */
    private function CreateRawTriggerValueOptions(int $variableID): array
    {
        $options = [['caption' => $this->Translate('Select a value to copy'), 'value' => '']];
        $variable = $this->GetSymconVariable($variableID);
        $variableType = $variable['VariableType'] ?? null;
        if (!is_int($variableType)) {
            return $options;
        }

        $knownValues = $variableType === 0 ? [false, true] : $this->ReadKnownTriggerValues($variableID, $variable);
        $seen = [];
        foreach ($knownValues as $value) {
            if (is_float($value) && !is_finite($value)) {
                continue;
            }
            $raw = AlarmTriggerValue::toStorageString($value, $variableType);
            if ($raw === null || isset($seen[$raw]) || AlarmTriggerValue::parse($variableType, $raw) === null) {
                continue;
            }

            $seen[$raw] = true;
            $label = $this->GetRawTriggerValueLabel($variableID, $variableType, $raw);
            $caption = $raw === '' ? $this->Translate('Empty string') : $raw;
            $options[] = [
                'caption' => $label === '' ? $caption : $caption . ' – ' . $label,
                'value'   => 'raw:' . $raw
            ];
        }

        return $options;
    }

    /**
     * @param array<string,mixed> $variable
     *
     * @return list<mixed>
     */
    private function ReadKnownTriggerValues(int $variableID, array $variable): array
    {
        try {
            $presentation = @IPS_GetVariablePresentation($variableID);
            $options = $this->DecodeTriggerPresentationList($presentation['OPTIONS'] ?? null);
            if ($options !== []) {
                return array_column($options, 'Value');
            }
            if ($presentation['INTERVALS_ACTIVE'] ?? true) {
                $intervals = $this->DecodeTriggerPresentationList($presentation['INTERVALS'] ?? null);
                if ($intervals !== []) {
                    return $this->ReadTriggerIntervalValues($intervals, $variable['VariableType']);
                }
            }
            $profile = $presentation['PROFILE'] ?? '';
            if ($presentation === []) {
                $profile = ($variable['VariableCustomProfile'] ?? '') ?: ($variable['VariableProfile'] ?? '');
            }
            if (is_string($profile) && $profile !== '') {
                $associations = @IPS_GetVariableProfile($profile)['Associations'] ?? [];

                return array_column($associations, 'Value');
            }
        } catch (Throwable) {
        }

        return [];
    }

    /** @return list<mixed> */
    private function DecodeTriggerPresentationList(mixed $value): array
    {
        $list = is_string($value) ? json_decode($value, true) : $value;

        return is_array($list) && array_is_list($list) ? $list : [];
    }

    /**
     * @param list<mixed> $intervals
     *
     * @return list<int|float>
     */
    private function ReadTriggerIntervalValues(array $intervals, int $variableType): array
    {
        $values = [];
        foreach ($intervals as $interval) {
            $start = $interval['IntervalMinValue'] ?? null;
            $end = $interval['IntervalMaxValue'] ?? null;
            if (!($interval['ConstantActive'] ?? false)
                || !(is_int($start) || is_float($start)) || !(is_int($end) || is_float($end))) {
                continue;
            }
            if ($start == $end) {
                if ($variableType === 2 || ($variableType === 1 && floor($start) == $start)) {
                    $values[] = $start;
                }
                continue;
            }

            // Only expand short integer ranges. Symcon formats shared endpoints itself.
            if ($variableType === 1 && is_finite($start) && is_finite($end)) {
                $first = ceil($start);
                $last = floor($end);
                if ($first >= PHP_INT_MIN && $last < (float) PHP_INT_MAX && $last >= $first && $last - $first < 64) {
                    array_push($values, ...range((int) $first, (int) $last));
                }
            }
        }

        return $values;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function GetSymconVariable(int $variableID): ?array
    {
        if (!$this->IsExistingVariable($variableID)) {
            return null;
        }

        try {
            $variable = IPS_GetVariable($variableID);
        } catch (\Throwable) {
            return null;
        }

        return is_array($variable) ? $variable : null;
    }

    /**
     * Supplies the default evaluation rule and the names of assigned alarm areas.
     *
     * @return list<array<string,string>>
     */
    private function CreateInputListFormValues(string $propertyName): array
    {
        try {
            $rows = json_decode($this->ReadPropertyString($propertyName), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        if (!is_array($rows) || !array_is_list($rows)) {
            return [];
        }

        $values = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $value = [];
            $value['TriggerCondition'] = is_string($row['TriggerCondition'] ?? null)
                ? $row['TriggerCondition']
                : AlarmTriggerValue::CONDITION_EQUALS;
            if ($propertyName === self::PROPERTY_SENSORS) {
                $value['PartitionNames'] = $this->SensorPartitionNames($row);
            } elseif ($propertyName === self::PROPERTY_FAULT_INPUTS) {
                $value['PartitionName'] = $this->SensorPartitionNames($row);
            }
            $values[] = $value;
        }

        return $values;
    }

    /** @param array<string,mixed> $sensor */
    private function SensorPartitionNames(array $sensor): string
    {
        $selectedIDs = [];
        $hasPartitionFields = false;
        foreach ($sensor as $key => $selected) {
            if (is_string($key) && str_starts_with($key, 'Partition_')) {
                $hasPartitionFields = true;
                if ($selected === true) {
                    $selectedIDs[] = strtolower(substr($key, strlen('Partition_')));
                }
            }
        }
        if ($selectedIDs === []) {
            $legacyID = is_string($sensor['PartitionID'] ?? null) ? $sensor['PartitionID'] : '';
            $selectedIDs = [!$hasPartitionFields && $legacyID !== ''
                ? strtolower(trim($legacyID))
                : $this->ConfigurationFormDefaultPartition()['ID']];
        }

        $partitionNames = [];
        foreach ($this->ConfigurationFormPartitions() as $partition) {
            $partitionNames[$partition['ID']] = $partition['Name'];
        }

        $names = [];
        foreach ($selectedIDs as $selectedID) {
            $names[] = $partitionNames[$selectedID]
                ?? sprintf($this->Translate('Missing alarm partition: %s'), $selectedID);
        }

        return implode(', ', $names);
    }

    /** @param list<string> $partitionIDs */
    private function SensorPartitionNamesOnChangeScript(array $partitionIDs): string
    {
        $selectionExpressions = [];
        foreach ($partitionIDs as $partitionID) {
            $selectionExpressions[] = sprintf(
                '%s => ($GLOBALS[%s] ?? false)',
                var_export($partitionID, true),
                var_export('Partition_' . $partitionID, true)
            );
        }

        return sprintf(
            'OHA_UpdateSensorPartitionNamesForm($id, json_encode([%s]));',
            implode(', ', $selectionExpressions)
        );
    }

    /**
     * @return list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }>
     */
    private function ReadConfiguredFaultInputs(?array $snapshot = null): array
    {
        $faultInputs = AlarmConfigurationNormalizer::faultInputs(
            $snapshot[self::PROPERTY_FAULT_INPUTS] ?? $this->ReadPropertyString(self::PROPERTY_FAULT_INPUTS),
            self::VALID_FAULT_TYPES,
            self::FAULT_TYPE_TAMPER
        );
        $partitions = $snapshot === null
            ? $this->ReadConfiguredPartitions()
            : AlarmPartitionRegistry::partitions($snapshot[self::PROPERTY_PARTITIONS]);
        foreach ($faultInputs as &$faultInput) {
            $faultInput['PartitionID'] = AlarmPartitionRegistry::assignedPartitionID(
                $faultInput['PartitionID'],
                $partitions,
                'Fault input partition'
            );
        }
        unset($faultInput);

        return $faultInputs;
    }

    /**
     * @return list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }>
     */
    private function ReadConfiguredSensors(?array $snapshot = null): array
    {
        $sensors = AlarmConfigurationNormalizer::sensors(
            $snapshot[self::PROPERTY_SENSORS] ?? $this->ReadPropertyString(self::PROPERTY_SENSORS),
            self::VALID_SENSOR_TYPES,
            self::SENSOR_TYPE_OPENING
        );
        $partitions = $snapshot === null
            ? $this->ReadConfiguredPartitions()
            : AlarmPartitionRegistry::partitions($snapshot[self::PROPERTY_PARTITIONS]);
        $expanded = [];
        foreach ($sensors as $sensor) {
            $partitionIDs = AlarmPartitionRegistry::assignedPartitionIDs(
                $sensor['PartitionIDs'],
                $partitions,
                'Sensor partition'
            );
            foreach ($partitionIDs as $partitionID) {
                $assignment = $sensor;
                $assignment['PartitionID'] = $partitionID;
                unset($assignment['PartitionIDs']);
                $expanded[] = $assignment;
            }
        }

        return $expanded;
    }

    /**
     * Saved assignments remain references even when monitoring is disabled.
     * Only explicit action targets are object IDs, never values or parent context.
     *
     * @param list<array<string,mixed>> $sensors
     * @param list<array<string,mixed>> $faultInputs
     */
    private function SynchronizeConfigurationReferences(array $sensors, array $faultInputs): void
    {
        if (!method_exists($this, 'GetReferenceList')) {
            return;
        }

        try {
            $ids = [
                $this->ReadPropertyInteger(self::PROPERTY_PASSAGE_END_SCRIPT),
                $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID)
            ];
            foreach ([$sensors, $faultInputs] as $inputs) {
                foreach ($inputs as $input) {
                    $ids[] = $input['VariableID'];
                }
            }
            foreach ([
                self::PROPERTY_COUNTDOWN_START_ACTION, self::PROPERTY_COUNTDOWN_ACTION,
                self::PROPERTY_COUNTDOWN_END_ACTION, self::PROPERTY_FULLY_DISARMED_ACTION,
                self::PROPERTY_FAULT_ACTION, self::PROPERTY_FAULT_CLEARED_ACTION
            ] as $property) {
                foreach ($this->CreateOptionalActionListFormValues($property) as $row) {
                    $ids[] = $this->ActionTargetID($row['Action']);
                }
            }
            foreach ($this->ReadConfiguredAlarmEscalationSteps() as $step) {
                foreach ($step['Actions'] as $row) {
                    $ids[] = $this->ActionTargetID($row['Action']);
                    $ids[] = $this->ActionTargetID($row['ResetAction']);
                }
            }

            $wanted = $this->VisuToolkitReferences();
            foreach (array_unique($ids) as $id) {
                if ($id > 0 && $id !== ($this->InstanceID ?? 0) && IPS_ObjectExists($id)) {
                    $wanted[] = $id;
                }
            }
            $registered = $this->GetReferenceList();
            foreach (array_diff($wanted, $registered) as $id) {
                if (!$this->RegisterReference($id)) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Objektreferenz konnte nicht hinzugefügt werden.', ['Objekt' => $id]);
                }
            }
            foreach (array_diff($registered, $wanted) as $id) {
                if (!$this->UnregisterReference($id)) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Objektreferenz konnte nicht entfernt werden.', ['Objekt' => $id]);
                }
            }
        } catch (Throwable $exception) {
            // A reference search failure must never interrupt monitoring or alarm recovery.
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Referenzabgleich fehlgeschlagen.', ['Fehlertyp' => $exception::class]);
        }
    }

    private function ActionTargetID(string $encodedAction): int
    {
        $action = json_decode($encodedAction, true);
        $target = $action['parameters']['TARGET'] ?? null;
        if (!is_string($action['actionID'] ?? null) || trim($action['actionID']) === '') {
            return 0;
        }
        if (is_int($target)) {
            return $target;
        }
        return is_string($target) && preg_match('/^[0-9]+$/D', $target) === 1 ? (int) $target : 0;
    }

    /**
     * Keeps value-update and object-removal subscriptions in sync with the
     * enabled sensor and fault configuration.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function SynchronizeSensorMessages(array $sensors, array $faultInputs = []): void
    {
        $wantedVariableIDs = [];
        $unnamed = [];
        foreach ($sensors as $sensor) {
            if (!$sensor['Enabled'] || !$this->IsSensorMonitored($sensor)) {
                continue;
            }

            $variableID = $sensor['VariableID'];
            if ($variableID > 0 && $sensor['Name'] === '') {
                $unnamed[$variableID] = true;
            }
            if ($variableID > 0 && $this->IsExistingVariable($variableID)) {
                $wantedVariableIDs[$variableID] = true;
            }
        }
        foreach ($faultInputs as $faultInput) {
            if (!$faultInput['Enabled']) {
                continue;
            }

            $variableID = $faultInput['VariableID'];
            if ($variableID > 0 && $faultInput['Name'] === '') {
                $unnamed[$variableID] = true;
            }
            if ($variableID > 0 && $this->IsExistingVariable($variableID)) {
                $wantedVariableIDs[$variableID] = true;
            }
        }

        // A deleted object can no longer supply its name when OM_UNREGISTER arrives.
        $names = [];
        foreach (array_keys($unnamed) as $id) {
            $names[$id] = $this->ResolveVariableDisplayName($id);
        }
        $this->WritePersistentJsonCache(self::ATTRIBUTE_INPUT_VARIABLE_NAMES, $names);

        $messageList = $this->GetMessageList();
        foreach ([VM_UPDATE, OM_UNREGISTER] as $messageID) {
            $registeredVariableIDs = [];
            foreach ($messageList as $senderID => $messages) {
                if (!is_array($messages) || !in_array($messageID, $messages, true)) {
                    continue;
                }

                $registeredVariableIDs[(int) $senderID] = true;
            }

            foreach (array_diff_key($registeredVariableIDs, $wantedVariableIDs) as $variableID => $_) {
                if ($messageID === OM_UNREGISTER && in_array($variableID, $this->VisuToolkitReferences(), true)) {
                    continue;
                }
                $this->UnregisterMessage((int) $variableID, $messageID);
            }

            foreach (array_diff_key($wantedVariableIDs, $registeredVariableIDs) as $variableID => $_) {
                $this->RegisterMessage((int) $variableID, $messageID);
            }
        }
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function IsMonitoredSensorVariable(int $variableID, array $sensors): bool
    {
        return AlarmSensorMonitor::containsVariable($variableID, $sensors);
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }> $faultInputs
     */
    private function IsMonitoredFaultVariable(int $variableID, array $faultInputs): bool
    {
        return AlarmFaultMonitor::containsVariable($variableID, $faultInputs);
    }

    /**
     * Reads the current state of one fault input.
     *
     * True means the configured fault value is active, false means healthy and
     * null means that the configured variable is missing or cannot be evaluated.
     *
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * } $faultInput
     */
    private function GetFaultTriggerState(array $faultInput): ?bool
    {
        $variableID = $faultInput['VariableID'];
        if ($variableID <= 0 || !$this->IsExistingVariable($variableID)) {
            return null;
        }

        $variable = $this->GetSymconVariable($variableID);
        if ($variable === null || !isset($variable['VariableType']) || !is_int($variable['VariableType'])) {
            return null;
        }

        try {
            $currentValue = GetValue($variableID);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Quellwert aus Symcon gelesen.', ['Variable' => $variableID, 'Wert' => $currentValue]);
        } catch (\Throwable) {
            return null;
        }

        return AlarmTriggerValue::isTriggered(
            $variable['VariableType'],
            $faultInput['TriggerValue'],
            $currentValue,
            $faultInput['TriggerCondition'] ?? AlarmTriggerValue::CONDITION_EQUALS
        );
    }

    /**
     * Returns a user-facing name for a fault input.
     *
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * } $faultInput
     */
    private function ResolveFaultDisplayName(array $faultInput): string
    {
        if ($faultInput['Name'] !== '') {
            return $faultInput['Name'];
        }

        return $this->ResolveVariableDisplayName($faultInput['VariableID']);
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }> $faultInputs
     */
    private function ResolveFaultNameByVariableID(int $variableID, array $faultInputs): string
    {
        foreach ($faultInputs as $faultInput) {
            if ($faultInput['VariableID'] === $variableID) {
                return $this->ResolveFaultDisplayName($faultInput);
            }
        }

        return $this->ResolveVariableDisplayName($variableID);
    }

    /**
     * @return list<int>
     */
    private function ReadActiveFaultVariableIDs(): array
    {
        return $this->ReadPersistentVariableIDs(self::ATTRIBUTE_ACTIVE_FAULT_VARIABLE_IDS);
    }

    /**
     * @param list<int> $variableIDs
     */
    private function WriteActiveFaultVariableIDs(array $variableIDs): void
    {
        $this->WritePersistentVariableIDs(self::ATTRIBUTE_ACTIVE_FAULT_VARIABLE_IDS, $variableIDs);
    }

    /**
     * @return list<int>
     */
    private function ReadUnavailableSensorVariableIDs(): array
    {
        return $this->ReadPersistentVariableIDs(self::ATTRIBUTE_UNAVAILABLE_SENSOR_VARIABLE_IDS);
    }

    /**
     * @param list<int> $variableIDs
     */
    private function WriteUnavailableSensorVariableIDs(array $variableIDs): void
    {
        $this->WritePersistentVariableIDs(self::ATTRIBUTE_UNAVAILABLE_SENSOR_VARIABLE_IDS, $variableIDs);
    }

    /**
     * @return list<int>
     */
    private function ReadPersistentVariableIDs(string $attributeName): array
    {
        try {
            $decodedIDs = $this->ReadPersistentJsonCache($attributeName);
        } catch (UnexpectedValueException) {
            return [];
        }

        if (!array_is_list($decodedIDs)) {
            return [];
        }

        $normalized = [];
        foreach ($decodedIDs as $variableID) {
            if (is_int($variableID) && $variableID > 0) {
                $normalized[$variableID] = true;
            }
        }

        $result = array_map('intval', array_keys($normalized));
        sort($result, SORT_NUMERIC);

        return $result;
    }

    /**
     * @param list<int> $variableIDs
     */
    private function WritePersistentVariableIDs(string $attributeName, array $variableIDs): void
    {
        $normalized = [];
        foreach ($variableIDs as $variableID) {
            if ($variableID > 0) {
                $normalized[$variableID] = true;
            }
        }

        $result = array_map('intval', array_keys($normalized));
        sort($result, SORT_NUMERIC);

        $this->WritePersistentJsonCache($attributeName, $result);
    }

    /**
     * Tracks missing or unreadable configured sensor variables as persistent
     * system faults without treating their absence as a confirmed alarm signal.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function EvaluateSensorAvailability(array $sensors): void
    {
        $previousUnavailableIDs = $this->ReadUnavailableSensorVariableIDs();
        $transitions = AlarmSensorMonitor::availabilityTransitions(
            $sensors,
            $previousUnavailableIDs,
            fn (array $sensor): ?bool => $this->GetSensorTriggerState($sensor)
        );
        $currentUnavailableIDs = $transitions['UnavailableIDs'];
        if ($currentUnavailableIDs === [] && $previousUnavailableIDs === []) {
            return;
        }

        $sources = $this->SynchronizeFaultSources($sensors, $previousUnavailableIDs, $currentUnavailableIDs, true);
        $this->WriteUnavailableSensorVariableIDs($currentUnavailableIDs);
        $allFaultsCleared = $this->UpdateSystemFaultStatus($this->ReadConfiguredFaultInputs(), $sensors);

        foreach ($transitions['NewUnavailableIDs'] as $variableID) {
            $sourceName = $sources[$variableID][array_key_first($sources[$variableID])];
            $this->SetLastFaultSource($sourceName);
            $this->SetLastFaultTime(date('d.m.Y H:i:s'));
            $this->AppendInputFaultEvents(self::EVENT_FAULT_ACTIVATED, $sources[$variableID]);
            $this->RunConfiguredAction(self::PROPERTY_FAULT_ACTION);
        }

        foreach ($transitions['RestoredIDs'] as $variableID) {
            $this->AppendInputFaultEvents(self::EVENT_FAULT_CLEARED, $sources[$variableID]);
        }

        if ($allFaultsCleared) {
            $this->RunConfiguredAction(self::PROPERTY_FAULT_CLEARED_ACTION);
        }
    }

    /**
     * @param list<array<string,mixed>> $faultInputs
     * @param list<array<string,mixed>> $sensors
     */
    private function UpdateSystemFaultStatus(array $faultInputs, array $sensors): bool
    {
        $wasActive = $this->GetValue(self::IDENT_SYSTEM_FAULT) === true;
        $activeFaultIDs = $this->ReadActiveFaultVariableIDs();
        $unavailableSensorIDs = $this->ReadUnavailableSensorVariableIDs();
        $activeNames = [];

        foreach ($activeFaultIDs as $variableID) {
            $activeNames[] = [
                'VariableID' => $variableID,
                'Name'       => $this->ResolveFaultNameByVariableID($variableID, $faultInputs)
            ];
        }
        foreach ($unavailableSensorIDs as $variableID) {
            $activeNames[] = [
                'VariableID' => $variableID,
                'Name'       => $this->FormatUnavailableSensorName($variableID, $sensors)
            ];
        }

        $isActive = $activeFaultIDs !== [] || $unavailableSensorIDs !== [];
        $this->SetSystemFault($isActive);
        $this->SetActiveFaults(implode(', ', $this->DistinctVariableLabels($activeNames)));
        $this->SetBlockingFaults(implode(', ', $this->ResolveBlockingFaultNames($faultInputs)));

        return $wasActive && !$isActive;
    }

    /**
     * @param list<array<string,mixed>> $sensors
     */
    private function FormatUnavailableSensorName(int $variableID, array $sensors): string
    {
        return sprintf(
            $this->Translate('Sensor unavailable: %s'),
            $this->ResolveSensorNameByVariableID($variableID, $sensors)
        );
    }

    /**
     * Keep each open incident's original labels and areas until its last log entry.
     * The existing ID lists alone determine transitions, actions and arming readiness.
     *
     * @param list<array<string,mixed>> $inputs
     * @param list<int> $previousIDs
     * @param list<int> $activeIDs
     * @return array<int,array<string,string>> Variable ID => partition ID => event source.
     */
    private function SynchronizeFaultSources(array $inputs, array $previousIDs, array $activeIDs, bool $sensor): array
    {
        if ($previousIDs === [] && $activeIDs === []) {
            return [];
        }

        $attribute = $sensor ? self::ATTRIBUTE_UNAVAILABLE_SENSOR_SOURCES : self::ATTRIBUTE_ACTIVE_FAULT_SOURCES;
        try {
            $stored = $this->ReadPersistentJsonCache($attribute);
        } catch (UnexpectedValueException) {
            $stored = [];
        }

        $sources = [];
        foreach ($previousIDs as $id) {
            if (!is_array($stored[$id] ?? null)) {
                continue;
            }
            foreach ($stored[$id] as $area => $source) {
                if (is_string($area) && preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $area) && is_string($source) && $source !== '') {
                    $sources[$id][$area] = $source;
                }
            }
        }

        // Instances upgraded with active faults have IDs but no saved event labels yet.
        $missing = array_diff($previousIDs, array_keys($sources));
        if ($missing !== []) {
            $sources += $this->CollectFaultSources($this->PreviousFaultAssignments($sensor), $missing, $sensor);
        }
        $ids = array_unique(array_merge($previousIDs, $activeIDs));
        $sources += $this->CollectFaultSources($inputs, array_diff($ids, array_keys($sources)), $sensor);
        foreach (array_diff($ids, array_keys($sources)) as $id) {
            // No reliable area remains. Never assign an unrelated event to main.
            $sources[$id] = ['' => $this->ResolveVariableDisplayName($id)];
        }
        $this->WritePersistentJsonCache($attribute, array_intersect_key($sources, array_flip($activeIDs)));
        return $sources;
    }

    /** @return list<array<string,mixed>> */
    private function PreviousFaultAssignments(bool $sensor): array
    {
        $raw = $this->ReadAttributeString(self::ATTRIBUTE_APPLIED_SECURITY_CONFIGURATION);
        if (!str_starts_with($raw, self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)) {
            return [];
        }
        $snapshot = json_decode(substr($raw, strlen(self::SECURITY_CONFIGURATION_SNAPSHOT_PREFIX)), true);
        $property = $sensor ? self::PROPERTY_SENSORS : self::PROPERTY_FAULT_INPUTS;
        if (!is_string($snapshot[$property] ?? null) || !is_string($snapshot[self::PROPERTY_PARTITIONS] ?? null)) {
            return [];
        }

        try {
            return $sensor ? $this->ReadConfiguredSensors($snapshot) : $this->ReadConfiguredFaultInputs($snapshot);
        } catch (UnexpectedValueException) {
            return [];
        }
    }

    /**
     * @param list<array<string,mixed>> $inputs
     * @param array<int,int> $ids
     * @return array<int,array<string,string>>
     */
    private function CollectFaultSources(array $inputs, array $ids, bool $sensor): array
    {
        if ($ids === []) {
            return [];
        }
        $wanted = array_flip($ids);
        $sources = [];
        foreach ($inputs as $input) {
            $id = $input['VariableID'];
            if (!isset($wanted[$id]) || !$input['Enabled'] || ($sensor && !$this->IsSensorMonitored($input))) {
                continue;
            }
            $sources[$id][$input['PartitionID']] ??= $sensor
                ? sprintf($this->Translate('Sensor unavailable: %s'), $this->ResolveSensorDisplayName($input))
                : $this->ResolveFaultDisplayName($input);
        }
        return $sources;
    }

    /** @param array<string,string> $sources */
    private function AppendInputFaultEvents(string $event, array $sources): void
    {
        $runtime = $this->ReadPartitionRuntime();
        foreach ($sources as $partitionID => $source) {
            // The original area may have been retired along with the input.
            $area = $runtime[$partitionID] ?? AlarmPartitionRuntime::initial();
            $this->AppendEvent($event, $source, $area['Mode'], $area['State'], $partitionID);
        }
    }

    /**
     * Re-evaluates all configured 24/7 fault and tamper inputs.
     *
     * A missing or unreadable configured variable is treated as an active system
     * fault for status and optional arming blocking. It does not trigger the main
     * Alarm state unless the configured fault value can positively be evaluated.
     * Transition tracking is persisted so ApplyChanges or a restart does not emit
     * duplicate fault events for an already active condition.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }> $faultInputs
     */
    private function EvaluateFaultInputs(array $faultInputs): void
    {
        $previousActiveIDs = $this->ReadActiveFaultVariableIDs();
        if ($faultInputs === [] && $previousActiveIDs === []) {
            return;
        }

        $transitions = AlarmFaultMonitor::transitions(
            $faultInputs,
            $previousActiveIDs,
            fn (array $faultInput): ?bool => $this->GetFaultTriggerState($faultInput)
        );

        $sources = $this->SynchronizeFaultSources($faultInputs, $previousActiveIDs, $transitions['ActiveIDs'], false);
        $this->WriteActiveFaultVariableIDs($transitions['ActiveIDs']);
        $allFaultsCleared = $this->UpdateSystemFaultStatus($faultInputs, $this->ReadConfiguredSensors());

        foreach ($transitions['NewlyActiveInputs'] as [$faultInput, $triggerState]) {
            $sourceName = $this->ResolveFaultDisplayName($faultInput);
            $this->SetLastFaultSource($sourceName);
            $this->SetLastFaultTime(date('d.m.Y H:i:s'));
            $this->AppendInputFaultEvents(self::EVENT_FAULT_ACTIVATED, $sources[$faultInput['VariableID']]);
            $this->RunConfiguredAction(self::PROPERTY_FAULT_ACTION);

            if ($triggerState === true && $faultInput['TriggerAlarm']) {
                if ($faultInput['PartitionID'] === $this->DefaultPartitionID()) {
                    if ($this->ReadAlarmState() === self::STATE_ALARM) {
                        $this->RecordPartitionAlarm(
                            $faultInput['PartitionID'],
                            $sourceName,
                            false,
                            'always_active'
                        );
                    } else {
                        $this->EnterAlarmState(null, $faultInput['VariableID'], $sourceName, true);
                    }
                } else {
                    $runtime = $this->ReadPartitionRuntime();
                    if ($runtime[$faultInput['PartitionID']]['State'] !== self::STATE_ALARM) {
                        $runtime[$faultInput['PartitionID']] = AlarmPartitionRuntime::alarm(
                            $runtime[$faultInput['PartitionID']]
                        );
                        $this->WritePartitionRuntime($runtime);
                        $this->SchedulePartitionRuntimeTimer($runtime);
                        $this->RecordPartitionAlarm($faultInput['PartitionID'], $sourceName, false, 'always_active');
                        $this->AppendEvent(
                            self::EVENT_ALARM,
                            $sourceName,
                            $runtime[$faultInput['PartitionID']]['Mode'],
                            self::STATE_ALARM,
                            $faultInput['PartitionID']
                        );
                    } else {
                        $this->RecordPartitionAlarm(
                            $faultInput['PartitionID'],
                            $sourceName,
                            false,
                            'always_active'
                        );
                    }
                }
            }
        }

        foreach ($transitions['ClearedIDs'] as $variableID) {
            $this->AppendInputFaultEvents(self::EVENT_FAULT_CLEARED, $sources[$variableID]);
        }

        if ($allFaultsCleared) {
            $this->RunConfiguredAction(self::PROPERTY_FAULT_CLEARED_ACTION);
        }
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }> $faultInputs
     *
     * @return list<string>
     */
    private function ResolveBlockingFaultNames(array $faultInputs): array
    {
        $blockingFaults = [];
        foreach ($faultInputs as $faultInput) {
            if (
                !$faultInput['Enabled']
                || !$faultInput['BlockArming']
                || $faultInput['VariableID'] <= 0
            ) {
                continue;
            }

            if ($this->GetFaultTriggerState($faultInput) === false) {
                continue;
            }

            $blockingFaults[] = [
                'VariableID' => $faultInput['VariableID'],
                'Name'       => $this->ResolveFaultDisplayName($faultInput)
            ];
        }

        return $this->DistinctVariableLabels($blockingFaults);
    }

    /**
     * Keeps equal display names separate when they refer to different Symcon variables.
     *
     * @param list<array{VariableID:int,Name:string}> $sources
     * @return list<string>
     */
    private function DistinctVariableLabels(array $sources): array
    {
        $labels = [];
        $seen = [];
        foreach ($sources as $source) {
            $key = $source['VariableID'] . "\0" . $source['Name'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $labels[] = $source['Name'];
        }

        return $labels;
    }

    /**
     * @param array{global:bool,home:bool,away:bool,night:bool} $readiness
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }> $faultInputs
     *
     * @return array{global:bool,home:bool,away:bool,night:bool}
     */
    private function ApplyFaultBlockingToReadiness(array $readiness, array $faultInputs): array
    {
        if ($this->ResolveBlockingFaultNames($faultInputs) === []) {
            return $readiness;
        }

        return [
            'global' => false,
            'home'   => false,
            'away'   => false,
            'night'  => false
        ];
    }

    /**
     * Evaluates and publishes the global and mode-specific arming readiness.
     *
     * ReadyToArm remains the global summary for starting an arming cycle.
     * ReadyHome, ReadyAway and ReadyNight only consider sensors assigned to the
     * respective mode plus every 24/7 sensor. When a positive exit delay is
     * configured, sensors marked as exit route may still be active while Away
     * arming is initiated; Home and Night check them strictly before arming. The
     * exit-route sensors must normally be ready when the Away countdown ends. The
     * matching blocking-sensor variables expose the concrete sensor names for
     * diagnostics and the later visualization.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     *
     * @return array{global:bool,home:bool,away:bool,night:bool}
     */
    private function UpdateReadinessFromSensors(
        array $sensors,
        bool $strict = false,
        ?bool $allowActiveExitRoute = null
    ): array {
        $status = $this->EvaluateReadinessStatus($sensors, $strict, $allowActiveExitRoute);
        $faultInputs = $this->FaultInputsForPartition(
            $this->ReadConfiguredFaultInputs(),
            $this->DefaultPartitionID()
        );
        $readiness = $this->ApplyFaultBlockingToReadiness($status['readiness'], $faultInputs);

        $this->SetReadyToArm($readiness['global']);
        $this->SetReadyHome($readiness['home']);
        $this->SetReadyAway($readiness['away']);
        $this->SetReadyNight($readiness['night']);
        $this->SetBlockingHomeSensors(implode(', ', $status['blockingHome']));
        $this->SetBlockingAwaySensors(implode(', ', $status['blockingAway']));
        $this->SetBlockingNightSensors(implode(', ', $status['blockingNight']));

        return $readiness;
    }

    /**
     * Evaluates readiness and keeps the concrete blocking sensors grouped by mode.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     *
     * @return array{
     *     readiness: array{global:bool,home:bool,away:bool,night:bool},
     *     blockingHome: list<string>,
     *     blockingAway: list<string>,
     *     blockingNight: list<string>
     * }
     */
    private function EvaluateReadinessStatus(
        array $sensors,
        bool $strict = false,
        ?bool $allowActiveExitRoute = null,
        bool $motionExitRouteOnly = false,
        array $proposedBypasses = []
    ): array {
        $allowActiveExitRoute ??= !$strict
            && $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS) > 0;
        $readiness = [
            'global' => true,
            'home'   => true,
            'away'   => true,
            'night'  => true
        ];
        $blockingHome = [];
        $blockingAway = [];
        $blockingNight = [];

        foreach ($sensors as $sensor) {
            if (!$sensor['Enabled'] || !$this->IsSensorMonitored($sensor)) {
                continue;
            }
            if ($this->IsSensorBypassed($sensor, $proposedBypasses)) {
                continue;
            }

            $variableID = $sensor['VariableID'];
            if ($variableID === 0) {
                continue;
            }

            $triggerState = $this->IsExistingVariable($variableID)
                ? $this->GetSensorTriggerState($sensor)
                : null;

            if ($triggerState === false) {
                continue;
            }

            $sensorLabel = [
                'VariableID' => $variableID,
                'Name'       => $this->ResolveSensorDisplayName($sensor)
            ];
            if ($sensor['AlwaysActive']) {
                $readiness['global'] = false;
                $readiness['home'] = false;
                $readiness['away'] = false;
                $readiness['night'] = false;
                $blockingHome[] = $sensorLabel;
                $blockingAway[] = $sensorLabel;
                $blockingNight[] = $sensorLabel;

                continue;
            }

            $blocksHome = $sensor['ArmHome'] && !($triggerState === true && $this->CanIgnoreExitRouteSensor(
                self::MODE_HOME,
                $sensor,
                $allowActiveExitRoute,
                $motionExitRouteOnly
            ));
            $blocksAway = $sensor['ArmAway'] && !($triggerState === true && $this->CanIgnoreExitRouteSensor(
                self::MODE_AWAY,
                $sensor,
                $allowActiveExitRoute,
                $motionExitRouteOnly
            ));
            $blocksNight = $sensor['ArmNight'] && !($triggerState === true && $this->CanIgnoreExitRouteSensor(
                self::MODE_NIGHT,
                $sensor,
                $allowActiveExitRoute,
                $motionExitRouteOnly
            ));
            if (!$blocksHome && !$blocksAway && !$blocksNight) {
                continue;
            }

            $readiness['global'] = false;
            if ($blocksHome) {
                $readiness['home'] = false;
                $blockingHome[] = $sensorLabel;
            }
            if ($blocksAway) {
                $readiness['away'] = false;
                $blockingAway[] = $sensorLabel;
            }
            if ($blocksNight) {
                $readiness['night'] = false;
                $blockingNight[] = $sensorLabel;
            }
        }

        return [
            'readiness'     => $readiness,
            'blockingHome'  => $this->DistinctVariableLabels($blockingHome),
            'blockingAway'  => $this->DistinctVariableLabels($blockingAway),
            'blockingNight' => $this->DistinctVariableLabels($blockingNight)
        ];
    }

    /** @param array<string,mixed> $sensor */
    private function CanIgnoreExitRouteSensor(
        int $mode,
        array $sensor,
        bool $allowActiveExitRoute,
        bool $motionExitRouteOnly = false
    ): bool {
        return $mode === self::MODE_AWAY
            && $allowActiveExitRoute
            && !$sensor['AlwaysActive']
            && $sensor['ExitDelay']
            && (!$motionExitRouteOnly || $sensor['SensorType'] === self::SENSOR_TYPE_MOTION);
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * } $sensor
     */
    private function ResolveSensorDisplayName(array $sensor): string
    {
        if ($sensor['Name'] !== '') {
            return $sensor['Name'];
        }

        return $this->ResolveVariableDisplayName($sensor['VariableID']);
    }

    private function ResolveVariableDisplayName(int $variableID): string
    {
        if ($variableID > 0 && IPS_VariableExists($variableID)
            && function_exists('IPS_ObjectExists') && IPS_ObjectExists($variableID)
        ) {
            try {
                $name = trim(IPS_GetName($variableID));
                if ($name !== '') {
                    return $name;
                }
            } catch (Throwable) {
                // A deleted or temporarily unavailable object has no reliable display name.
            }
        }

        try {
            $lastName = $this->ReadPersistentJsonCache(self::ATTRIBUTE_INPUT_VARIABLE_NAMES)[$variableID] ?? null;
            if (is_string($lastName) && $lastName !== '') {
                return $lastName;
            }
        } catch (UnexpectedValueException) {
            // The name is optional and never affects monitoring.
        }
        return $this->Translate('Unknown source');
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function ResolveSensorNameByVariableID(int $variableID, array $sensors): string
    {
        foreach ($sensors as $sensor) {
            if ($sensor['VariableID'] === $variableID) {
                return $this->ResolveSensorDisplayName($sensor);
            }
        }

        return $this->ResolveVariableDisplayName($variableID);
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function ResolveBlockingSensorsForMode(
        int $mode,
        array $sensors,
        bool $strict = false,
        ?bool $allowActiveExitRoute = null,
        bool $motionExitRouteOnly = false,
        array $proposedBypasses = []
    ): string {
        $status = $this->EvaluateReadinessStatus(
            $sensors,
            $strict,
            $allowActiveExitRoute,
            $motionExitRouteOnly,
            $proposedBypasses
        );
        $blockingSensors = match ($mode) {
            self::MODE_HOME  => $status['blockingHome'],
            self::MODE_AWAY  => $status['blockingAway'],
            self::MODE_NIGHT => $status['blockingNight'],
            default          => throw new InvalidArgumentException('Unsupported arming target mode.')
        };

        return implode(', ', $blockingSensors);
    }

    /**
     * Combines mode-specific sensor blockers with active system faults that are
     * configured to block arming.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     FaultType: int,
     *     TriggerValue: string,
     *     BlockArming: bool,
     *     TriggerAlarm: bool
     * }> $faultInputs
     */
    private function ResolveArmingBlockersForMode(
        int $mode,
        array $sensors,
        array $faultInputs,
        bool $strict = false,
        ?bool $allowActiveExitRoute = null,
        bool $motionExitRouteOnly = false,
        array $proposedBypasses = []
    ): string {
        $blockers = [];
        $sensorBlockers = $this->ResolveBlockingSensorsForMode(
            $mode,
            $sensors,
            $strict,
            $allowActiveExitRoute,
            $motionExitRouteOnly,
            $proposedBypasses
        );
        if ($sensorBlockers !== '') {
            $blockers[] = $sensorBlockers;
        }

        $faultBlockers = $this->ResolveBlockingFaultNames($faultInputs);
        if ($faultBlockers !== []) {
            $blockers[] = implode(', ', $faultBlockers);
        }

        return implode(', ', $blockers);
    }

    /**
     * Tries to arm one concrete mode. Only sensors assigned to the requested mode
     * plus all 24/7 sensors participate in this decision.
     *
     * @param int $mode One of MODE_HOME, MODE_AWAY or MODE_NIGHT.
     */
    private function ArmMode(int $mode, ?int $delaySeconds = null, string $source = ''): bool
    {
        if (!AlarmStateMachine::isArmingMode($mode)) {
            throw new InvalidArgumentException('Unsupported arming target mode.');
        }
        if (!AlarmStateMachine::canArm($this->ReadAlarmState(), $mode)) {
            return false;
        }

        $defaultPartitionID = $this->DefaultPartitionID();
        $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $defaultPartitionID);
        $faultInputs = $this->FaultInputsForPartition($this->ReadConfiguredFaultInputs(), $defaultPartitionID);
        $exitDelaySeconds = $delaySeconds ?? $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS);
        $strictReadiness = $exitDelaySeconds === 0;
        $readiness = $this->UpdateReadinessFromSensors($sensors, $strictReadiness, !$strictReadiness);

        if (!$this->IsModeReady($mode, $readiness)) {
            $this->AppendEvent(
                self::EVENT_ARM_REJECTED,
                $this->ResolveArmingBlockersForMode(
                    $mode,
                    $sensors,
                    $faultInputs,
                    $strictReadiness,
                    !$strictReadiness
                ),
                $mode
            );

            return false;
        }

        $this->CancelDelayTimers();
        $this->SetAlarmMode($mode);

        if ($exitDelaySeconds === 0) {
            $this->SetPendingArmingClientNames([$defaultPartitionID], false);
            $this->SetPendingArmingSources([$defaultPartitionID], false);
            $this->SetAlarmState(self::STATE_ARMED);
            $this->AppendEvent(self::EVENT_ARMED, $source);

            return true;
        }

        $this->SetAlarmState(self::STATE_EXIT_DELAY);
        $this->SetPendingArmingClientNames([$defaultPartitionID], true);
        $this->SetPendingArmingSources([$defaultPartitionID], true, $source);
        $this->StartDelayTimer(
            self::TIMER_EXIT_DELAY,
            self::ATTRIBUTE_EXIT_DELAY_DEADLINE,
            $exitDelaySeconds
        );
        $this->AppendEvent(self::EVENT_EXIT_DELAY_STARTED, $source);

        return true;
    }

    /** Arms one non-default area after validating only that area's readiness. */
    private function ArmSinglePartition(string $partitionID, string $mode, ?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false, string $source = ''): bool
    {
        $modeValue = AlarmStateMachine::armingModeFromName($mode);
        if ($modeValue === null) {
            return false;
        }
        $states = $this->ReadPartitionRuntime();
        $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $partitionID);
        $proposedBypasses = $bypassActiveSensors ? $this->AutomaticBypassCandidates($sensors, $modeValue) : [];
        if (!$this->CanArmPartition($states, $partitionID, $modeValue, $delaySeconds, $proposedBypasses)) {
            if (AlarmStateMachine::canArm($states[$partitionID]['State'], $modeValue)) {
                $faults = $this->FaultInputsForPartition($this->ReadConfiguredFaultInputs(), $partitionID);
                $exitDelaySeconds = $delaySeconds ?? $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS);
                $strictReadiness = $exitDelaySeconds === 0;
                $this->AppendEvent(
                    self::EVENT_ARM_REJECTED,
                    $this->ResolveArmingBlockersForMode(
                        $modeValue,
                        $sensors,
                        $faults,
                        $strictReadiness,
                        !$strictReadiness,
                        false,
                        $proposedBypasses
                    ),
                    $modeValue,
                    $states[$partitionID]['State'],
                    $partitionID
                );
            }

            return false;
        }
        $this->AddAutomaticSensorBypasses($proposedBypasses);
        $states[$partitionID] = AlarmPartitionRuntime::arm(
            $states[$partitionID],
            $modeValue,
            time(),
            $delaySeconds ?? $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS),
            $silent ?? $this->SilentByDefaultForPartition($partitionID)
        );
        $this->WritePartitionRuntime($states);
        $this->SetPendingArmingClientNames(
            [$partitionID],
            $states[$partitionID]['State'] === self::STATE_EXIT_DELAY
        );
        $this->SetPendingArmingSources(
            [$partitionID],
            $states[$partitionID]['State'] === self::STATE_EXIT_DELAY,
            $source
        );
        $this->SchedulePartitionRuntimeTimer($states, true);
        $this->RecordAutomaticSensorBypasses($proposedBypasses, $sensors, $modeValue);
        $this->AppendEvent(
            $states[$partitionID]['State'] === self::STATE_EXIT_DELAY
                ? self::EVENT_EXIT_DELAY_STARTED
                : self::EVENT_ARMED,
            $source,
            $modeValue,
            $states[$partitionID]['State'],
            $partitionID
        );
        $this->PublishVisualizationState();

        return true;
    }

    /**
     * Arms the configured main/default area as the complete alarm system.
     *
     * Every non-default area is validated before the main area changes state,
     * so a blocker in any area leaves all areas unchanged.
     */
    private function ArmAllPartitions(int $mode, ?int $delaySeconds = null, ?bool $silent = null, bool $bypassActiveSensors = false, string $source = ''): bool
    {
        $states = $this->ReadPartitionRuntime();
        $sensors = $this->ReadConfiguredSensors();
        $proposedBypasses = $bypassActiveSensors ? $this->AutomaticBypassCandidates($sensors, $mode) : [];
        foreach ($this->EnabledNonDefaultPartitionIDs() as $partitionID) {
            if (!$this->CanArmPartition($states, $partitionID, $mode, $delaySeconds, $proposedBypasses)) {
                return false;
            }
        }

        $previousBypasses = $this->ReadAutomaticBypassedSensorAssignments();
        $this->AddAutomaticSensorBypasses($proposedBypasses);
        if (!$this->ArmMode($mode, $delaySeconds, $source)) {
            $this->WriteAutomaticBypassedSensorAssignments($previousBypasses);
            if ($proposedBypasses !== []) {
                $this->UpdateReadinessFromSensors($this->SensorsForPartition($sensors, $this->DefaultPartitionID()));
            }
            return false;
        }
        $this->WriteAttributeInteger(
            self::ATTRIBUTE_MAIN_SILENT_ARMING,
            ($silent ?? $this->SilentByDefaultForPartition($this->DefaultPartitionID())) ? 1 : 0
        );

        $states = $this->ReadPartitionRuntime();
        $exitDelaySeconds = $delaySeconds ?? $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS);
        $now = time();
        foreach ($this->EnabledNonDefaultPartitionIDs() as $partitionID) {
            $states[$partitionID] = AlarmPartitionRuntime::arm(
                $states[$partitionID],
                $mode,
                $now,
                $exitDelaySeconds,
                $silent ?? $this->SilentByDefaultForPartition($partitionID)
            );
        }
        $this->WritePartitionRuntime($states);
        $this->SetPendingArmingClientNames(
            $this->EnabledNonDefaultPartitionIDs(),
            $exitDelaySeconds > 0
        );
        $this->SetPendingArmingSources(
            $this->EnabledNonDefaultPartitionIDs(),
            $exitDelaySeconds > 0,
            $source
        );
        $this->SchedulePartitionRuntimeTimer($states);
        $this->RecordAutomaticSensorBypasses($proposedBypasses, $sensors, $mode);
        foreach ($this->EnabledNonDefaultPartitionIDs() as $partitionID) {
            $this->AppendEvent(
                $states[$partitionID]['State'] === self::STATE_EXIT_DELAY
                    ? self::EVENT_EXIT_DELAY_STARTED
                    : self::EVENT_ARMED,
                $source,
                $mode,
                $states[$partitionID]['State'],
                $partitionID
            );
        }

        return true;
    }

    /**
     * @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}> $states
     */
    private function CanArmPartition(array $states, string $partitionID, int $mode, ?int $delaySeconds = null, array $proposedBypasses = []): bool
    {
        if (!AlarmStateMachine::canArm($states[$partitionID]['State'], $mode)) {
            return false;
        }
        $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $partitionID);
        $faults = $this->FaultInputsForPartition($this->ReadConfiguredFaultInputs(), $partitionID);
        $exitDelaySeconds = $delaySeconds ?? $this->ReadDelaySeconds(self::PROPERTY_EXIT_DELAY_SECONDS);
        $strictReadiness = $exitDelaySeconds === 0;
        $readiness = $this->ApplyFaultBlockingToReadiness(
            $this->EvaluateReadinessStatus($sensors, $strictReadiness, !$strictReadiness, false, $proposedBypasses)['readiness'],
            $faults
        );

        return $this->IsModeReady($mode, $readiness);
    }

    /** @param list<array<string,mixed>> $sensors @return list<string> */
    private function AutomaticBypassCandidates(array $sensors, int $mode): array
    {
        $candidates = [];
        foreach ($sensors as $sensor) {
            if (!$sensor['Enabled'] || !$sensor['AllowAutomaticBypass'] || $sensor['AlwaysActive']
                || $sensor['VariableID'] <= 0 || !$this->IsSensorRelevantForMode($sensor, $mode)
                || $this->IsSensorBypassed($sensor)
                || !$this->IsExistingVariable($sensor['VariableID'])
                || $this->GetSensorTriggerState($sensor) !== true) {
                continue;
            }
            $candidates[] = $this->SensorBypassKey($sensor['PartitionID'], $sensor['VariableID']);
        }

        return array_values(array_unique($candidates));
    }

    /** @param list<string> $candidates */
    private function AddAutomaticSensorBypasses(array $candidates): void
    {
        if ($candidates !== []) {
            $this->WriteAutomaticBypassedSensorAssignments(array_merge(
                $this->ReadAutomaticBypassedSensorAssignments(),
                $candidates
            ));
        }
    }

    /** @param list<string> $candidates @param list<array<string,mixed>> $sensors */
    private function RecordAutomaticSensorBypasses(array $candidates, array $sensors, int $mode): void
    {
        if ($candidates === []) {
            return;
        }
        $this->UpdateBypassedSensorStatus($sensors);
        $states = $this->ReadPartitionRuntime();
        foreach ($candidates as $candidate) {
            [$partitionID, $variableIDText] = explode(':', $candidate, 2);
            $partitionSensors = $this->SensorsForPartition($sensors, $partitionID);
            $this->AppendEvent(
                self::EVENT_SENSOR_AUTO_BYPASSED,
                $this->ResolveSensorNameByVariableID((int) $variableIDText, $partitionSensors),
                $mode,
                $states[$partitionID]['State'] ?? self::STATE_ARMED,
                $partitionID
            );
        }
    }

    /** @param list<array<string,mixed>> $sensors */
    private function RefreshAutomaticSensorBypasses(array $sensors): void
    {
        $automatic = $this->ReadAutomaticBypassedSensorAssignments();
        if ($automatic === []) {
            return;
        }
        $states = $this->ReadPartitionRuntime();
        $remaining = [];
        $restored = [];
        foreach ($automatic as $assignment) {
            [$partitionID, $variableIDText] = explode(':', $assignment, 2);
            $variableID = (int) $variableIDText;
            $sensor = null;
            foreach ($sensors as $candidate) {
                if ($candidate['PartitionID'] === $partitionID && $candidate['VariableID'] === $variableID
                    && $candidate['Enabled'] && $candidate['AllowAutomaticBypass'] && !$candidate['AlwaysActive']) {
                    $sensor = $candidate;
                    break;
                }
            }
            if ($sensor !== null
                && ($states[$partitionID]['State'] ?? self::STATE_DISARMED) !== self::STATE_DISARMED
                && $this->GetSensorTriggerState($sensor) === true) {
                $remaining[] = $assignment;
            } else {
                $restored[] = [$partitionID, $sensor !== null
                    ? $this->ResolveSensorDisplayName($sensor)
                    : $this->ResolveSensorNameByVariableID(
                        $variableID,
                        $this->SensorsForPartition($sensors, $partitionID)
                    )];
            }
        }
        if ($restored === []) {
            return;
        }
        $this->WriteAutomaticBypassedSensorAssignments($remaining);
        $this->UpdateBypassedSensorStatus($sensors);
        foreach ($restored as [$partitionID, $name]) {
            $this->AppendEvent(
                self::EVENT_SENSOR_AUTO_BYPASS_RESTORED,
                $name,
                $states[$partitionID]['Mode'] ?? self::MODE_NONE,
                $states[$partitionID]['State'] ?? self::STATE_DISARMED,
                $partitionID
            );
        }
    }

    /**
     * A re-arm must be strict: no active exit-route sensor or blocking fault is
     * accepted after an alarm, even when normal arming uses an exit delay.
     *
     * @param array{Mode:int,State:int}|null $runtime
     */
    private function CanRearmPartition(string $partitionID, ?array $runtime): bool
    {
        if ($runtime === null
            || $runtime['State'] !== self::STATE_ALARM
            || !AlarmStateMachine::isArmingMode($runtime['Mode'])) {
            return false;
        }
        $sensors = $this->SensorsForPartition($this->ReadConfiguredSensors(), $partitionID);
        $faults = $this->FaultInputsForPartition($this->ReadConfiguredFaultInputs(), $partitionID);
        $readiness = $this->ApplyFaultBlockingToReadiness(
            $this->EvaluateReadinessStatus($sensors, true, false)['readiness'],
            $faults
        );

        return $this->IsModeReady($runtime['Mode'], $readiness);
    }

    /** @param array<string,array{Mode:int,State:int,Deadline:int,DelaySource:string,PendingSourceID:int}>|null $runtime */
    private function RearmPartitionAfterAlarm(string $partitionID, ?array $runtime = null): bool
    {
        $runtime ??= $this->ReadPartitionRuntime();
        if (!$this->CanRearmPartition($partitionID, $runtime[$partitionID] ?? null)) {
            return false;
        }
        $mode = $runtime[$partitionID]['Mode'];
        if ($partitionID === $this->DefaultPartitionID()) {
            $this->CancelDelayTimers();
            $this->SetAlarmState(self::STATE_ARMED);
        } else {
            $runtime[$partitionID] = AlarmPartitionRuntime::arm(
                AlarmPartitionRuntime::disarm($runtime[$partitionID]),
                $mode,
                time(),
                0,
                $runtime[$partitionID]['Silent']
            );
            $this->WritePartitionRuntime($runtime);
            $this->SchedulePartitionRuntimeTimer($runtime);
        }
        $this->AppendEvent(self::EVENT_ALARM_REARMED, '', $mode, self::STATE_ARMED, $partitionID);

        return true;
    }

    /**
     * @param array{global:bool,home:bool,away:bool,night:bool} $readiness
     */
    private function IsModeReady(int $mode, array $readiness): bool
    {
        return match ($mode) {
            self::MODE_HOME  => $readiness['home'],
            self::MODE_AWAY  => $readiness['away'],
            self::MODE_NIGHT => $readiness['night'],
            default          => throw new InvalidArgumentException('Unsupported arming target mode.')
        };
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * } $sensor
     */
    private function IsSensorRelevantForMode(array $sensor, int $mode): bool
    {
        return match ($mode) {
            self::MODE_HOME  => $sensor['ArmHome'],
            self::MODE_AWAY  => $sensor['ArmAway'],
            self::MODE_NIGHT => $sensor['ArmNight'],
            default          => throw new InvalidArgumentException('Unsupported arming target mode.')
        };
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * } $sensor
     */
    private function IsSensorUsedForArming(array $sensor): bool
    {
        return $sensor['ArmHome'] || $sensor['ArmAway'] || $sensor['ArmNight'];
    }

    /**
     * Returns whether an enabled sensor needs VM_UPDATE monitoring at all.
     *
     * 24/7 sensors are monitored even when they are not assigned to an arming mode.
     *
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * } $sensor
     */
    private function IsSensorMonitored(array $sensor): bool
    {
        return AlarmSensorMonitor::isMonitored($sensor);
    }

    /**
     * Returns true when the current variable value satisfies the configured alarm
     * rule, false when it represents the configured normal state, and null when
     * the state cannot be evaluated.
     *
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerCondition: string,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * } $sensor
     */
    private function GetSensorTriggerState(array $sensor): ?bool
    {
        $variable = $this->GetSymconVariable($sensor['VariableID']);
        if ($variable === null || !isset($variable['VariableType']) || !is_int($variable['VariableType'])) {
            return null;
        }

        try {
            $currentValue = GetValue($sensor['VariableID']);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Sensorwert aus Symcon gelesen.', ['Variable' => $sensor['VariableID'], 'Wert' => $currentValue]);
        } catch (\Throwable) {
            return null;
        }

        return AlarmTriggerValue::isTriggered(
            $variable['VariableType'],
            $sensor['TriggerValue'],
            $currentValue,
            $sensor['TriggerCondition'] ?? AlarmTriggerValue::CONDITION_EQUALS
        );
    }

    /** @return list<string> */
    private function ReadBypassedSensorAssignments(): array
    {
        try {
            $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_BYPASSED_SENSOR_IDS);
        } catch (UnexpectedValueException) {
            return [];
        }

        $assignments = [];
        foreach ($stored as $value) {
            if (is_int($value) && $value > 0) {
                $assignments[] = $this->SensorBypassKey($this->DefaultPartitionID(), $value);
            } elseif (is_string($value) && preg_match('/^[a-z][a-z0-9_-]{0,31}:[1-9][0-9]*$/', $value) === 1) {
                $assignments[] = $value;
            }
        }

        return array_values(array_unique($assignments));
    }

    /** @return list<string> */
    private function ReadAutomaticBypassedSensorAssignments(): array
    {
        try {
            $stored = $this->ReadPersistentJsonCache(self::ATTRIBUTE_AUTO_BYPASSED_SENSOR_IDS);
        } catch (UnexpectedValueException) {
            return [];
        }

        return array_values(array_unique(array_filter(
            $stored,
            static fn (mixed $value): bool => is_string($value)
                && preg_match('/^[a-z][a-z0-9_-]{0,31}:[1-9][0-9]*$/', $value) === 1
        )));
    }

    /** @param list<string> $assignments */
    private function WriteAutomaticBypassedSensorAssignments(array $assignments): void
    {
        $assignments = array_values(array_unique($assignments));
        sort($assignments, SORT_STRING);
        $this->WritePersistentJsonCache(self::ATTRIBUTE_AUTO_BYPASSED_SENSOR_IDS, $assignments);
    }

    /** @return list<string> */
    private function AllBypassedSensorAssignments(): array
    {
        return array_values(array_unique(array_merge(
            $this->ReadBypassedSensorAssignments(),
            $this->ReadAutomaticBypassedSensorAssignments()
        )));
    }

    /** @param list<string> $assignments */
    private function WriteBypassedSensorAssignments(array $assignments): void
    {
        $assignments = array_values(array_unique($assignments));
        sort($assignments, SORT_STRING);
        $this->WritePersistentJsonCache(self::ATTRIBUTE_BYPASSED_SENSOR_IDS, $assignments);
    }

    private function SensorBypassKey(string $partitionID, int $variableID): string
    {
        return $partitionID . ':' . $variableID;
    }

    /**
     * Removes stale or no-longer-bypassable entries after configuration changes.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function NormalizeSensorBypasses(array $sensors): void
    {
        $validAssignments = [];
        foreach ($sensors as $sensor) {
            if (
                $sensor['Enabled']
                && !$sensor['AlwaysActive']
                && $sensor['VariableID'] > 0
                && $this->IsSensorUsedForArming($sensor)
            ) {
                $validAssignments[] = $this->SensorBypassKey(
                    is_string($sensor['PartitionID'] ?? null) ? $sensor['PartitionID'] : $this->DefaultPartitionID(),
                    $sensor['VariableID']
                );
            }
        }

        $currentAssignments = $this->ReadBypassedSensorAssignments();
        $normalizedAssignments = array_values(array_intersect(
            $currentAssignments,
            array_values(array_unique($validAssignments))
        ));
        sort($normalizedAssignments, SORT_STRING);

        if ($normalizedAssignments !== $currentAssignments) {
            $this->WriteBypassedSensorAssignments($normalizedAssignments);
        }

        $automaticValidAssignments = [];
        foreach ($sensors as $sensor) {
            if ($sensor['Enabled'] && $sensor['AllowAutomaticBypass'] && !$sensor['AlwaysActive']
                && $sensor['VariableID'] > 0 && $this->IsSensorUsedForArming($sensor)) {
                $automaticValidAssignments[] = $this->SensorBypassKey($sensor['PartitionID'], $sensor['VariableID']);
            }
        }
        $automaticAssignments = $this->ReadAutomaticBypassedSensorAssignments();
        $normalizedAutomatic = array_values(array_intersect($automaticAssignments, $automaticValidAssignments));
        sort($normalizedAutomatic, SORT_STRING);
        if ($normalizedAutomatic !== $automaticAssignments) {
            $this->WriteAutomaticBypassedSensorAssignments($normalizedAutomatic);
        }

        if ($currentAssignments !== [] || $normalizedAssignments !== [] || $automaticAssignments !== []) {
            $this->UpdateBypassedSensorStatus($sensors);
        }
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * } $sensor
     */
    private function IsSensorBypassed(array $sensor, array $proposedBypasses = []): bool
    {
        if ($sensor['AlwaysActive'] || $sensor['VariableID'] <= 0) {
            return false;
        }

        return in_array(
            $this->SensorBypassKey(
                is_string($sensor['PartitionID'] ?? null) ? $sensor['PartitionID'] : $this->DefaultPartitionID(),
                $sensor['VariableID']
            ),
            array_merge($this->AllBypassedSensorAssignments(), $proposedBypasses),
            true
        );
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function UpdateBypassedSensorStatus(array $sensors): void
    {
        $assignments = $this->AllBypassedSensorAssignments();
        $names = [];

        foreach ($assignments as $assignment) {
            [$partitionID, $variableIDText] = explode(':', $assignment, 2);
            $variableID = (int) $variableIDText;
            $matched = false;
            foreach ($sensors as $sensor) {
                if (
                    !$sensor['Enabled']
                    || $sensor['AlwaysActive']
                    || $sensor['VariableID'] !== $variableID
                    || $sensor['PartitionID'] !== $partitionID
                    || !$this->IsSensorUsedForArming($sensor)
                ) {
                    continue;
                }

                $names[] = [
                    'VariableID' => $variableID,
                    'Name'       => $this->ResolveSensorDisplayName($sensor) . ' (' . $partitionID . ')'
                ];
                $matched = true;
            }

            if (!$matched) {
                $names[] = [
                    'VariableID' => $variableID,
                    'Name'       => $this->ResolveVariableDisplayName($variableID) . ' (' . $partitionID . ')'
                ];
            }
        }

        $this->SetBypassedSensors(implode(', ', $this->DistinctVariableLabels($names)));
    }

    private function ClearSensorBypassesInternal(): void
    {
        if ($this->AllBypassedSensorAssignments() === []) {
            return;
        }

        $this->WriteBypassedSensorAssignments([]);
        $this->WriteAutomaticBypassedSensorAssignments([]);
        $this->SetBypassedSensors('');

        try {
            $this->UpdateReadinessFromSensors($this->ReadConfiguredSensors());
        } catch (\Throwable $exception) {
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Verarbeitung ist fehlgeschlagen; der Fehler wurde behandelt.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);
        }
    }

    /** @param list<array<string,mixed>>|null $sensors */
    private function ClearSensorBypassesPartitionInternal(string $partitionID, ?array $sensors = null): bool
    {
        $prefix = $partitionID . ':';
        $current = $this->ReadBypassedSensorAssignments();
        $automatic = $this->ReadAutomaticBypassedSensorAssignments();
        $remaining = array_values(array_filter(
            $current,
            static fn (string $assignment): bool => !str_starts_with($assignment, $prefix)
        ));
        $automaticRemaining = array_values(array_filter(
            $automatic,
            static fn (string $assignment): bool => !str_starts_with($assignment, $prefix)
        ));
        if ($remaining === $current && $automaticRemaining === $automatic) {
            return false;
        }

        $this->WriteBypassedSensorAssignments($remaining);
        $this->WriteAutomaticBypassedSensorAssignments($automaticRemaining);
        if ($sensors === null) {
            try {
                $sensors = $this->ReadConfiguredSensors();
            } catch (Throwable) {
                $sensors = null;
            }
        }
        if ($sensors !== null) {
            $this->UpdateBypassedSensorStatus($sensors);
            $this->UpdateReadinessFromSensors($this->SensorsForPartition($sensors, $this->DefaultPartitionID()));
        } elseif ($remaining === [] && $automaticRemaining === []) {
            $this->SetBypassedSensors('');
        }

        return true;
    }

    /**
     * Evaluates already active 24/7 sensors after ApplyChanges or a restart.
     *
     * This closes the restart gap where no VM_UPDATE would arrive for a sensor that
     * was already triggered before the module became active again.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function EvaluateAlwaysActiveSensors(array $sensors): void
    {
        $alreadyAlarming = $this->ReadAlarmState() === self::STATE_ALARM;
        if ($alreadyAlarming && ($this->ReadPartitionAlarmStates()[$this->DefaultPartitionID()]['ForceNormal'] ?? false)) {
            return;
        }

        foreach ($sensors as $sensor) {
            if (!$sensor['Enabled'] || !$sensor['AlwaysActive'] || $sensor['VariableID'] <= 0) {
                continue;
            }
            if (!$this->IsExistingVariable($sensor['VariableID'])) {
                continue;
            }
            if ($this->GetSensorTriggerState($sensor) !== true) {
                continue;
            }
            if ($alreadyAlarming) {
                $source = $this->ResolveSensorDisplayName($sensor);
                $this->RecordPartitionAlarm($this->DefaultPartitionID(), $source, true);
                $this->AppendEvent(self::EVENT_ALARM, $source);
            } else {
                $this->EnterAlarmState($sensor, $sensor['VariableID']);
            }

            return;
        }
    }

    /**
     * Re-evaluates armed sensors after ApplyChanges or a Symcon restart.
     *
     * A sensor may have changed while the module was not running. In that case no
     * VM_UPDATE is delivered after startup because the variable already contains
     * its new value. Replaying the current state through the regular armed-sensor
     * handler closes this gap without introducing a second alarm path.
     *
     * Existing entry-delay state is preserved. A currently active immediate sensor
     * still escalates such a restored countdown to Alarm, while a newly detected
     * delayed sensor starts the configured entry delay from the current time.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function EvaluateArmedSensorsAfterApplyChanges(array $sensors): void
    {
        if (!in_array($this->ReadAlarmState(), [self::STATE_ARMED, self::STATE_ENTRY_DELAY], true)) {
            return;
        }

        $variableIDs = [];
        foreach ($sensors as $sensor) {
            if (
                !$sensor['Enabled']
                || $sensor['AlwaysActive']
                || $sensor['VariableID'] <= 0
                || !$this->IsSensorUsedForArming($sensor)
            ) {
                continue;
            }

            $variableIDs[$sensor['VariableID']] = true;
        }

        foreach (array_keys($variableIDs) as $variableID) {
            $this->HandleSensorUpdateWhileArmed((int) $variableID, $sensors);
            if ($this->ReadAlarmState() === self::STATE_ALARM) {
                return;
            }
        }
    }

    /**
     * Handles one update of a 24/7 sensor independently of the arming mode.
     *
     * 24/7 sensors always trigger immediately. Entry-delay settings and mode
     * assignments are intentionally ignored for these sensors.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function HandleAlwaysActiveSensorUpdate(int $variableID, array $sensors): bool
    {
        foreach ($sensors as $sensor) {
            if (
                !$sensor['Enabled']
                || !$sensor['AlwaysActive']
                || $sensor['VariableID'] !== $variableID
            ) {
                continue;
            }

            if ($this->GetSensorTriggerState($sensor) !== true) {
                continue;
            }

            $this->EnterAlarmState($sensor, $sensor['VariableID']);

            return true;
        }

        return false;
    }

    /** Routes a sensor update to the independently persisted non-default partition state. */
    private function HandleNonDefaultPartitionSensorUpdate(int $variableID, array $sensors): void
    {
        $defaultID = $this->DefaultPartitionID();
        $states = $this->ReadPartitionRuntime();
        $changed = false;
        $newAlarms = [];
        $entryDelays = [];
        $retriggered = [];
        $normalOverrides = [];
        foreach ($sensors as $sensor) {
            $partitionID = $sensor['PartitionID'];
            if ($partitionID === $defaultID || $sensor['VariableID'] !== $variableID || !$sensor['Enabled']) {
                continue;
            }
            $state = $states[$partitionID];
            if ($this->GetSensorTriggerState($sensor) !== true) {
                continue;
            }
            if ($state['State'] === self::STATE_ALARM) {
                if ($sensor['RetriggerAlarm']
                    && !$this->IsSensorBypassed($sensor)
                    && ($sensor['AlwaysActive'] || (AlarmStateMachine::isArmingMode($state['Mode'])
                        && $this->IsSensorRelevantForMode($sensor, $state['Mode'])))) {
                    $retriggered[$partitionID] = [
                        'Source'      => $this->ResolveSensorDisplayName($sensor),
                        'ForceNormal' => $sensor['AlwaysActive']
                    ];
                } elseif ($sensor['AlwaysActive']
                    && !($this->ReadPartitionAlarmStates()[$partitionID]['ForceNormal'] ?? false)) {
                    $normalOverrides[$partitionID] = $this->ResolveSensorDisplayName($sensor);
                }
                continue;
            }
            if ($sensor['AlwaysActive']) {
                $states[$partitionID] = AlarmPartitionRuntime::alarm($state);
                $newAlarms[$partitionID] = [
                    'Source'      => $this->ResolveSensorDisplayName($sensor),
                    'ForceNormal' => true
                ];
                $changed = true;
                continue;
            }
            if ($this->IsPassageReleased($partitionID, $variableID)) {
                continue;
            }
            if (!AlarmStateMachine::monitorsArmedSensors($state['State'])
                || !AlarmStateMachine::isArmingMode($state['Mode'])
                || $this->IsSensorBypassed($sensor)
                || !$this->IsSensorRelevantForMode($sensor, $state['Mode'])) {
                continue;
            }
            if (!$sensor['EntryDelay']) {
                $states[$partitionID] = AlarmPartitionRuntime::alarm($state);
                $newAlarms[$partitionID] = [
                    'Source'      => $this->ResolveSensorDisplayName($sensor),
                    'ForceNormal' => false
                ];
            } else {
                $states[$partitionID] = AlarmPartitionRuntime::startEntryDelay(
                    $state,
                    time(),
                    $this->ReadDelaySeconds(self::PROPERTY_ENTRY_DELAY_SECONDS),
                    $this->ResolveSensorDisplayName($sensor),
                    $sensor['VariableID']
                );
                if ($states[$partitionID]['State'] === self::STATE_ALARM) {
                    $newAlarms[$partitionID] = [
                        'Source'      => $this->ResolveSensorDisplayName($sensor),
                        'ForceNormal' => false
                    ];
                } elseif ($state['State'] !== self::STATE_ENTRY_DELAY
                    && $states[$partitionID]['State'] === self::STATE_ENTRY_DELAY) {
                    $entryDelays[$partitionID] = [
                        'Mode'   => $states[$partitionID]['Mode'],
                        'Source' => $this->ResolveSensorDisplayName($sensor)
                    ];
                }
            }
            $changed = true;
        }
        if ($changed) {
            $this->WritePartitionRuntime($states);
            $this->SchedulePartitionRuntimeTimer($states, $entryDelays !== []);
            foreach ($entryDelays as $partitionID => $entryDelay) {
                $this->AppendEvent(
                    self::EVENT_ENTRY_DELAY_STARTED,
                    $entryDelay['Source'],
                    $entryDelay['Mode'],
                    self::STATE_ENTRY_DELAY,
                    $partitionID
                );
            }
            foreach ($newAlarms as $partitionID => $alarm) {
                $this->RecordPartitionAlarm($partitionID, $alarm['Source'], $alarm['ForceNormal']);
                $this->AppendEvent(
                    self::EVENT_ALARM,
                    $alarm['Source'],
                    $states[$partitionID]['Mode'],
                    self::STATE_ALARM,
                    $partitionID
                );
            }
        }
        foreach ($retriggered as $partitionID => $alarm) {
            $this->RetriggerPartitionAlarm($partitionID, $alarm['Source'], $alarm['ForceNormal']);
        }
        foreach ($normalOverrides as $partitionID => $source) {
            $this->RecordPartitionAlarm($partitionID, $source, true);
            $this->AppendEvent(
                self::EVENT_ALARM,
                $source,
                $states[$partitionID]['Mode'],
                self::STATE_ALARM,
                $partitionID
            );
        }
    }

    /**
     * Re-triggers selected sensors in the main area while it is already in Alarm.
     * This deliberately ignores entry delay: a repeated alarm is immediate.
     * An alarm raised while disarmed has no arming mode and only 24/7 sensors are eligible.
     *
     * @param list<array<string,mixed>> $sensors
     */
    private function HandleDefaultPartitionAlarmRetrigger(int $variableID, array $sensors): void
    {
        $mode = $this->ReadAlarmMode();
        foreach ($sensors as $sensor) {
            if (!$sensor['Enabled']
                || $sensor['VariableID'] !== $variableID
                || (!$sensor['AlwaysActive'] && (!AlarmStateMachine::isArmingMode($mode)
                    || !$this->IsSensorRelevantForMode($sensor, $mode)))
                || $this->IsSensorBypassed($sensor)
                || $this->GetSensorTriggerState($sensor) !== true) {
                continue;
            }
            $partitionID = $this->DefaultPartitionID();
            if ($sensor['RetriggerAlarm']) {
                $this->RetriggerPartitionAlarm($partitionID, $this->ResolveSensorDisplayName($sensor), $sensor['AlwaysActive']);

                return;
            }
            if ($sensor['AlwaysActive'] && !($this->ReadPartitionAlarmStates()[$partitionID]['ForceNormal'] ?? false)) {
                $source = $this->ResolveSensorDisplayName($sensor);
                $this->RecordPartitionAlarm($partitionID, $source, true);
                $this->AppendEvent(self::EVENT_ALARM, $source);

                return;
            }
        }
    }

    /**
     * Reacts to one monitored sensor update while the system is armed or already
     * counting down an entry delay.
     *
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     */
    private function HandleSensorUpdateWhileArmed(int $variableID, array $sensors): void
    {
        $state = $this->ReadAlarmState();
        if (!AlarmStateMachine::monitorsArmedSensors($state)) {
            return;
        }

        $mode = $this->ReadAlarmMode();
        if (!AlarmStateMachine::isArmingMode($mode)) {
            return;
        }

        $entryDelaySensor = null;
        foreach ($sensors as $sensor) {
            if (
                !$sensor['Enabled']
                || $sensor['AlwaysActive']
                || $this->IsSensorBypassed($sensor)
                || $sensor['VariableID'] !== $variableID
                || !$this->IsSensorRelevantForMode($sensor, $mode)
                || $this->IsPassageReleased($this->DefaultPartitionID(), $variableID)
            ) {
                continue;
            }

            $triggered = $this->GetSensorTriggerState($sensor);
            if ($triggered !== true) {
                continue;
            }

            if (!$sensor['EntryDelay']) {
                $this->EnterAlarmState($sensor, $sensor['VariableID']);

                return;
            }

            $entryDelaySensor ??= $sensor;
        }

        if ($entryDelaySensor === null || !AlarmStateMachine::canStartEntryDelay($state)) {
            return;
        }

        $entryDelaySeconds = $this->ReadDelaySeconds(self::PROPERTY_ENTRY_DELAY_SECONDS);
        if ($entryDelaySeconds === 0) {
            $this->EnterAlarmState($entryDelaySensor, $entryDelaySensor['VariableID']);

            return;
        }

        $this->WriteAttributeInteger(self::ATTRIBUTE_PENDING_ALARM_SOURCE_ID, $entryDelaySensor['VariableID']);
        $this->SetDelaySource($this->ResolveSensorDisplayName($entryDelaySensor));
        $this->SetAlarmState(self::STATE_ENTRY_DELAY);
        $this->StartDelayTimer(
            self::TIMER_ENTRY_DELAY,
            self::ATTRIBUTE_ENTRY_DELAY_DEADLINE,
            $entryDelaySeconds
        );
        $this->AppendEvent(
            self::EVENT_ENTRY_DELAY_STARTED,
            $this->ResolveSensorDisplayName($entryDelaySensor)
        );
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }|null $sourceSensor
     */
    private function EnterAlarmState(
        ?array $sourceSensor = null,
        int $fallbackVariableID = 0,
        string $explicitSourceName = '',
        bool $alwaysActiveOrigin = false
    ): void {
        if (!AlarmStateMachine::canEnterAlarm($this->ReadAlarmState())) {
            return;
        }

        $this->RememberAlarm($sourceSensor, $fallbackVariableID, $explicitSourceName, $alwaysActiveOrigin);
        $this->CancelDelayTimers();
        $this->SetAlarmState(self::STATE_ALARM);
        $this->AppendEvent(
            self::EVENT_ALARM,
            $this->ResolveAlarmEventSource($sourceSensor, $fallbackVariableID, $explicitSourceName)
        );
        $this->PublishVisualizationState();
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }|null $sourceSensor
     */
    private function RememberAlarm(
        ?array $sourceSensor,
        int $fallbackVariableID,
        string $explicitSourceName = '',
        bool $alwaysActiveOrigin = false
    ): void {
        $sourceName = $this->ResolveAlarmEventSource($sourceSensor, $fallbackVariableID, $explicitSourceName);

        $forceNormal = $sourceSensor['AlwaysActive'] ?? false;
        $this->RecordPartitionAlarm(
            $this->DefaultPartitionID(),
            $sourceName,
            $forceNormal,
            ($forceNormal || $alwaysActiveOrigin) ? 'always_active' : ''
        );
    }

    /**
     * @param array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }|null $sourceSensor
     */
    private function ResolveAlarmEventSource(
        ?array $sourceSensor,
        int $fallbackVariableID,
        string $explicitSourceName = ''
    ): string {
        $sourceName = trim($explicitSourceName);
        if ($sourceName === '' && $sourceSensor !== null) {
            $sourceName = trim($sourceSensor['Name']);
            $fallbackVariableID = $sourceSensor['VariableID'];
        }
        if ($sourceName === '' && $fallbackVariableID > 0) {
            $sourceName = $this->ResolveVariableDisplayName($fallbackVariableID);
        }
        if ($sourceName === '') {
            $sourceName = $this->Translate('Unknown trigger');
        }

        return $sourceName;
    }

    /**
     * @return list<array{Time:int,Event:string,Mode:int,State:int,Source:string,PartitionID:string,ClientName:string}>
     */
    private function ReadEventHistory(): array
    {
        try {
            $decodedHistory = $this->ReadPersistentJsonCache(self::ATTRIBUTE_EVENT_HISTORY);
        } catch (UnexpectedValueException) {
            return [];
        }

        return AlarmEventHistory::normalize(
            $decodedHistory,
            AlarmStateMachine::modes(),
            AlarmStateMachine::states(),
            self::EVENT_HISTORY_LIMIT
        );
    }

    private function AppendEvent(
        string $event,
        string $source = '',
        ?int $mode = null,
        ?int $state = null,
        ?string $partitionID = null
    ): void {
        $debugMessage = match ($event) {
            self::EVENT_ARM_REJECTED                => 'Scharfschaltung durch Sensoren oder Störungen blockiert.',
            self::EVENT_ARM_CANCELLED               => 'Scharfschaltung während der Ausgangsverzögerung abgebrochen.',
            self::EVENT_EXIT_DELAY_STARTED          => 'Ausgangsverzögerung gestartet.',
            self::EVENT_ARMED                       => 'Bereich scharfgeschaltet.',
            self::EVENT_ENTRY_DELAY_STARTED         => 'Sensor ausgelöst; Eingangsverzögerung gestartet.',
            self::EVENT_ALARM                       => 'Alarm ausgelöst.',
            self::EVENT_ALARM_RETRIGGERED           => 'Alarm erneut ausgelöst.',
            self::EVENT_ALARM_OUTPUT_RESET          => 'Alarmausgabe zurückgesetzt.',
            self::EVENT_ALARM_REARMED               => 'Alarmüberwachung erneut aktiviert.',
            self::EVENT_FALSE_ALARM_RESET           => 'Fehlalarm zurückgesetzt.',
            self::EVENT_DISARMED                    => 'Bereich unscharfgeschaltet.',
            self::EVENT_DISARM_CODE_REJECTED        => 'Unscharfschaltcode abgelehnt.',
            self::EVENT_DISARM_CODE_LOCKED          => 'Code-Eingabe nach Fehlversuchen gesperrt.',
            self::EVENT_SENSOR_BYPASSED             => 'Sensor manuell überbrückt.',
            self::EVENT_SENSOR_AUTO_BYPASSED        => 'Sensor für diesen Scharfschaltzyklus automatisch überbrückt.',
            self::EVENT_SENSOR_AUTO_BYPASS_RESTORED => 'Sensor wieder im Normalzustand; Überwachung wiederhergestellt.',
            self::EVENT_SENSOR_BYPASS_REMOVED       => 'Sensorüberbrückung entfernt.',
            self::EVENT_SENSOR_BYPASSES_CLEARED     => 'Sensorüberbrückungen gelöscht.',
            self::EVENT_PASSAGE_GRANTED             => 'Zeitbegrenzte Durchgangsfreigabe erteilt.',
            self::EVENT_PASSAGE_STARTED             => 'Freigegebener Durchgang gestartet.',
            self::EVENT_PASSAGE_COMPLETED           => 'Durchgang abgeschlossen; Überwachung wieder aktiv.',
            self::EVENT_PASSAGE_EXPIRED             => 'Durchgangsfreigabe abgelaufen.',
            self::EVENT_ALARM_MEMORY_CLEARED        => 'Alarmgedächtnis gelöscht.',
            self::EVENT_FAULT_ACTIVATED             => 'Technische Störung erkannt.',
            self::EVENT_FAULT_CLEARED               => 'Technische Störung behoben.',
            self::EVENT_AUTOMATIC_ARMING_SUCCEEDED  => 'Automatische Scharfschaltung erfolgreich.',
            self::EVENT_AUTOMATIC_ARMING_REJECTED   => 'Automatische Scharfschaltung abgelehnt.',
            self::EVENT_ALARM_ACTION_EXECUTED       => 'Symcon hat die Alarmaktion angenommen.',
            self::EVENT_ALARM_NOTIFICATION_SENT     => 'Die Benachrichtigungsschnittstelle hat den Versand angenommen.',
            self::EVENT_MAINTENANCE_PAUSED          => 'Alarmüberwachung für die gesamte Instanz pausiert.',
            self::EVENT_MAINTENANCE_RESUMED         => 'Alarmüberwachung für die gesamte Instanz fortgesetzt.',
            default                                 => 'Alarmereignis gespeichert.'
        };
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'AKTION', $debugMessage, [
            'Ereignis'          => $event,
            'Bereich'           => $partitionID ?? 'Standardbereich',
            'QuelleOderBlocker' => $source,
            'Bediengerät'       => $this->visualizationClientName,
            'Modus'             => $mode,
            'Zustand'           => $state
        ]);
        $this->WritePersistentJsonCache(
            self::ATTRIBUTE_EVENT_HISTORY,
            AlarmEventHistory::prepend(
                $this->ReadEventHistory(),
                [
                    'Time'        => time(),
                    'Event'       => $event,
                    'Mode'        => $mode ?? $this->ReadAlarmMode(),
                    'State'       => $state ?? $this->ReadAlarmState(),
                    'Source'      => $source,
                    'PartitionID' => $partitionID ?? $this->DefaultPartitionID(),
                    'ClientName'  => $this->visualizationClientName
                ],
                self::EVENT_HISTORY_LIMIT
            )
        );
    }

    /**
     * @param list<array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }> $sensors
     *
     * @return array{
     *     Enabled: bool,
     *     Name: string,
     *     VariableID: int,
     *     SensorType: int,
     *     TriggerValue: string,
     *     ArmHome: bool,
     *     ArmAway: bool,
     *     ArmNight: bool,
     *     AlwaysActive: bool,
     *     ExitDelay: bool,
     *     EntryDelay: bool
     * }|null
     */
    private function FindAlarmSourceSensor(int $variableID, array $sensors): ?array
    {
        if ($variableID <= 0) {
            return null;
        }

        $mode = $this->ReadAlarmMode();
        foreach ($sensors as $sensor) {
            if (
                $sensor['Enabled']
                && $sensor['VariableID'] === $variableID
                && $this->IsSensorRelevantForMode($sensor, $mode)
            ) {
                return $sensor;
            }
        }

        return null;
    }

    private function RunConfiguredAction(string $propertyName): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__, ['Konfiguration' => $propertyName]);
        try {
            $encodedActions = trim($this->ReadPropertyString($propertyName));
            if (in_array($encodedActions, ['', '{}', 'false', 'null'], true)) {
                return $debugResult = true;
            }

            try {
                $configuredActions = json_decode($encodedActions, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $configuredActions = null;
            }
            if (is_array($configuredActions) && array_is_list($configuredActions)) {
                $succeeded = true;
                foreach ($configuredActions as $configuredAction) {
                    if (!is_array($configuredAction) || ($configuredAction['Enabled'] ?? true) !== true) {
                        continue;
                    }
                    $action = $configuredAction['Action'] ?? '';
                    if (!is_string($action)) {
                        $succeeded = false;
                        $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die optionale Aktion ist ungültig; sie wird nicht ausgeführt.');

                        continue;
                    }
                    $result = AlarmActionExecutor::execute(
                        true,
                        $action,
                        fn (string $actionID, array $parameters): bool => $this->RunAlarmInterfaceAction($actionID, $parameters)
                    );
                    if ($result['Error'] !== null) {
                        $succeeded = false;
                        $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die konfigurierte Aktion ist fehlgeschlagen.', ['Ursache' => $this->ExplainAlarmDebugError($result['Error'])]);
                    }
                }

                return $debugResult = $succeeded;
            }

            $result = AlarmActionExecutor::execute(
                true,
                $encodedActions,
                fn (string $actionID, array $parameters): bool => $this->RunAlarmInterfaceAction($actionID, $parameters)
            );
            if ($result['Error'] !== null) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die konfigurierte Aktion ist fehlgeschlagen.', ['Ursache' => $this->ExplainAlarmDebugError($result['Error'])]);
            }

            return $debugResult = $result['Succeeded'];
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    private function StartAlarmEscalation(): void
    {
        if (
            $this->ReadConfiguredAlarmEscalationSteps() === []
            && !$this->IsConfiguredPushNotificationEnabled()
            && !$this->IsConfiguredPushoverNotificationEnabled()
        ) {
            $this->StopAlarmEscalation();

            return;
        }

        $this->WriteAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED, 0);
        $this->SetSignalGeneratorActive(false);
        $this->WritePersistentJsonCache(
            self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME,
            AlarmEscalationPlan::start(time())
        );
        $this->ProcessAlarmEscalation();
    }

    private function IsConfiguredPushNotificationEnabled(): bool
    {
        return in_array($this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_MODE), [1, 2], true)
            && $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID) > 0;
    }

    private function IsConfiguredPushoverNotificationEnabled(): bool
    {
        return in_array($this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_NOTIFICATION_MODE), [1, 2], true)
            && $this->HasValidPushoverCredentials();
    }

    private function HasValidPushoverCredentials(): bool
    {
        return preg_match('/^[A-Za-z0-9]{30}$/', trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_APPLICATION_TOKEN))) === 1
            && preg_match('/^[A-Za-z0-9]{30}$/', trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_USER_KEY))) === 1;
    }

    /** @param array{StartedAt:int,PushNotificationSent:bool} $runtime @param list<string> $activeModes */
    private function ConfiguredPushNotificationDeadline(array $runtime, array $activeModes): int
    {
        if (!$this->IsConfiguredPushNotificationEnabled() || $runtime['PushNotificationSent']
            || !$this->ConfiguredNotificationAppliesTo(self::PROPERTY_PUSH_NOTIFICATION_APPLICABLE_TO, $activeModes)) {
            return 0;
        }

        $delaySeconds = $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_MODE) === 2
            ? min(AlarmEscalationPlan::MAX_DELAY_SECONDS, max(0, $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_DELAY_SECONDS)))
            : 0;

        return $runtime['StartedAt'] + $delaySeconds;
    }

    /** @param array{StartedAt:int,PushNotificationSent:bool} $runtime @param list<string> $activeModes */
    private function IsConfiguredPushNotificationDue(array $runtime, int $timestamp, array $activeModes): bool
    {
        $deadline = $this->ConfiguredPushNotificationDeadline($runtime, $activeModes);

        return $deadline > 0 && $deadline <= $timestamp;
    }

    /** @param array{StartedAt:int,PushoverNotificationSent:bool} $runtime @param list<string> $activeModes */
    private function ConfiguredPushoverNotificationDeadline(array $runtime, array $activeModes): int
    {
        if (!$this->IsConfiguredPushoverNotificationEnabled() || $runtime['PushoverNotificationSent']
            || !$this->ConfiguredNotificationAppliesTo(self::PROPERTY_PUSHOVER_NOTIFICATION_APPLICABLE_TO, $activeModes)) {
            return 0;
        }

        $delaySeconds = $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_NOTIFICATION_MODE) === 2
            ? min(AlarmEscalationPlan::MAX_DELAY_SECONDS, max(0, $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_DELAY_SECONDS)))
            : 0;

        return $runtime['StartedAt'] + $delaySeconds;
    }

    /** @param array{StartedAt:int,PushoverNotificationSent:bool} $runtime @param list<string> $activeModes */
    private function IsConfiguredPushoverNotificationDue(array $runtime, int $timestamp, array $activeModes): bool
    {
        $deadline = $this->ConfiguredPushoverNotificationDeadline($runtime, $activeModes);

        return $deadline > 0 && $deadline <= $timestamp;
    }

    private function ConfiguredNotificationApplicability(string $property): string
    {
        $applicability = $this->ReadPropertyString($property);

        return in_array($applicability, ['normal', 'silent', 'always'], true) ? $applicability : 'always';
    }

    /** @param list<string> $activeModes */
    private function ConfiguredNotificationAppliesTo(string $property, array $activeModes): bool
    {
        return $activeModes !== [] && AlarmEscalationPlan::appliesTo(
            ['ApplicableTo' => $this->ConfiguredNotificationApplicability($property)],
            $activeModes
        );
    }

    private function EarlierDeadline(int $first, int $second): int
    {
        if ($first === 0) {
            return $second;
        }
        if ($second === 0) {
            return $first;
        }

        return min($first, $second);
    }

    private function PostConfiguredAlarmNotification(string $applicability): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            if (!function_exists('VISU_PostNotificationEx')) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Symcon-Schnittstelle für Kachel-Benachrichtigungen ist nicht verfügbar.');

                return $debugResult = false;
            }

            [$title, $message] = $this->BuildAlarmNotificationText($applicability);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Alarmbenachrichtigung wird an Symcon übergeben.', ['Kachel' => $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID)]);
            $notificationID = VISU_PostNotificationEx(
                $this->ReadPropertyInteger(self::PROPERTY_PUSH_NOTIFICATION_TILE_ID),
                $title,
                $message,
                'Alert',
                'siren',
                $this->InstanceID
            );
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Symcon hat den Benachrichtigungsauftrag beantwortet.', ['Angenommen' => $notificationID !== false]);
            if ($notificationID === false) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Symcon hat den Versand der konfigurierten Benachrichtigung abgelehnt.');

                return $debugResult = false;
            }

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** @return array{0:string,1:string} */
    private function BuildAlarmNotificationText(string $applicability): array
    {
        $states = $this->ReadPartitionAlarmStates();
        $runtime = $this->ReadPartitionRuntime();
        $latestPartitionID = $this->DefaultPartitionID();
        $latestTimestamp = -1;
        foreach ($states as $partitionID => $state) {
            if (!($state['OutputActive'] ?? false)
                || ($applicability !== 'always' && $this->AlarmResponseForPartition($partitionID, $runtime, $state) !== $applicability)
                || ($state['LastTimestamp'] ?? 0) < $latestTimestamp) {
                continue;
            }
            $latestPartitionID = $partitionID;
            $latestTimestamp = $state['LastTimestamp'];
        }

        $partitions = $this->ReadConfiguredPartitions();
        $areaName = '';
        foreach ($partitions as $partition) {
            if ($partition['ID'] === $latestPartitionID) {
                $areaName = $partition['Name'];
                break;
            }
        }
        $areaName = trim($areaName);
        $sourceName = trim($states[$latestPartitionID]['LastSource'] ?? '');
        $areaName = $areaName !== '' ? $areaName : $this->Translate('Alarm partition');
        $sourceName = $sourceName !== '' ? $sourceName : $this->Translate('Unknown trigger');
        $title = $this->ShortenPushNotificationText(sprintf($this->Translate('Intrusion alarm %s!'), $areaName), 32);
        $message = $this->ShortenPushNotificationText(sprintf($this->Translate('Sensor %s triggered.'), $sourceName), 256);

        return [$title, $message];
    }

    private function PostConfiguredPushoverNotification(string $applicability): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            [$title, $message] = $this->BuildAlarmNotificationText($applicability);
            try {
                $receipt = $this->SendPushoverMessage($title, $message, $this->ConfiguredPushoverPriority());
                if ($receipt !== '') {
                    $this->WriteAttributeString(self::ATTRIBUTE_PUSHOVER_EMERGENCY_RECEIPT, $receipt);
                }
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Pushover-Alarmnachricht konnte nicht versendet werden.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);

                return $debugResult = false;
            }

            return $debugResult = true;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    private function ConfiguredPushoverPriority(): int
    {
        $priority = $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_PRIORITY);

        return in_array($priority, [0, 1, 2], true) ? $priority : 1;
    }

    private function SendPushoverMessage(string $title, string $message, int $priority): string
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $parameters = [
                'token'    => trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_APPLICATION_TOKEN)),
                'user'     => trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_USER_KEY)),
                'title'    => $title,
                'message'  => $message,
                'priority' => $priority
            ];
            $device = trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_DEVICE));
            if ($device !== '') {
                $parameters['device'] = $device;
            }
            $sound = trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_SOUND));
            if ($sound !== '') {
                $parameters['sound'] = $sound;
            }
            if ($priority === 2) {
                $retry = min(10800, max(30, $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_EMERGENCY_RETRY_SECONDS)));
                $expire = min(10800, max($retry, $this->ReadPropertyInteger(self::PROPERTY_PUSHOVER_EMERGENCY_EXPIRE_SECONDS)));
                $parameters['retry'] = $retry;
                $parameters['expire'] = $expire;
            }

            $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Pushover-Nachrichtenauftrag wird an die HTTPS-Schnittstelle übergeben.', ['Priorität' => $priority]);
            $response = $this->ParsePushoverResponse(
                $this->PerformPushoverRequest(self::PUSHOVER_MESSAGES_URL, $parameters)
            );
            $receipt = $response['receipt'] ?? '';
            if ($priority === 2 && (!is_string($receipt) || trim($receipt) === '')) {
                throw new RuntimeException('Pushover accepted the emergency notification without returning a receipt.');
            }

            return $debugResult = is_string($receipt) ? trim($receipt) : '';
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /** @return array<string,mixed> */
    private function ParsePushoverResponse(string $response): array
    {
        try {
            $payload = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Pushover returned an invalid JSON response.', 0, $exception);
        }
        if (!is_array($payload)) {
            throw new RuntimeException('Pushover returned an invalid response.');
        }
        if (($payload['status'] ?? null) !== 1) {
            $errors = $payload['errors'] ?? [];
            $details = is_array($errors)
                ? implode(' ', array_values(array_filter($errors, 'is_string')))
                : '';
            throw new RuntimeException($details !== '' ? 'Pushover rejected the request: ' . $details : 'Pushover rejected the request.');
        }

        $this->AlarmDebug(__FUNCTION__, __LINE__, 'EMPFANG', 'Pushover hat die Anfrage bestätigt.', ['Status' => 1]);
        return $payload;
    }

    private function CancelConfiguredPushoverEmergencyNotification(): void
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $receipt = trim($this->ReadAttributeString(self::ATTRIBUTE_PUSHOVER_EMERGENCY_RECEIPT));
            if ($receipt === '') {
                return;
            }
            if (!$this->HasValidPushoverCredentials()) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Pushover-Notfallbenachrichtigung kann ohne gültige Zugangsdaten nicht beendet werden.');

                return;
            }

            try {
                $this->ParsePushoverResponse($this->PerformPushoverRequest(
                    self::PUSHOVER_RECEIPTS_URL . '/' . rawurlencode($receipt) . '/cancel.json',
                    ['token' => trim($this->ReadPropertyString(self::PROPERTY_PUSHOVER_APPLICATION_TOKEN))]
                ));
                $this->WriteAttributeString(self::ATTRIBUTE_PUSHOVER_EMERGENCY_RECEIPT, '');
            } catch (Throwable $exception) {
                $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Pushover-Notfallbenachrichtigung konnte nicht beendet werden.', ['Ursache' => $this->ExplainAlarmDebugError($exception->getMessage()), 'Fehlertyp' => $exception::class, 'Fehlerzeile' => $exception->getLine()]);
            }
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, true);
        }
    }

    private function ShortenPushNotificationText(string $text, int $maximumLength): string
    {
        if ($maximumLength <= 0) {
            return '';
        }

        if (strlen($text) <= $maximumLength) {
            return $text;
        }

        $trimMarker = '…';
        $trimMarkerLength = strlen($trimMarker);
        if ($maximumLength < $trimMarkerLength) {
            return str_repeat('.', $maximumLength);
        }

        $prefixLength = $maximumLength - $trimMarkerLength;
        if (function_exists('mb_strcut')) {
            return mb_strcut($text, 0, $prefixLength, 'UTF-8') . $trimMarker;
        }

        $prefix = substr($text, 0, $prefixLength);
        while ($prefix !== '' && preg_match('//u', $prefix) !== 1) {
            $prefix = substr($prefix, 0, -1);
        }

        return $prefix . $trimMarker;
    }

    private function RestoreAlarmEscalation(): void
    {
        if (!AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']) {
            $this->StopAlarmEscalation();

            return;
        }

        $this->ProcessAlarmEscalation();
    }

    private function StopAlarmEscalation(): void
    {
        $this->CancelConfiguredPushoverEmergencyNotification();
        $this->SetTimerInterval(self::TIMER_ALARM_ESCALATION, 0);
        $this->ClearPersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME);
        $this->WriteAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED, 0);
        $this->SetSignalGeneratorActive(false);
    }

    private function ResetExecutedAlarmEscalationActions(
        bool $signalGeneratorsOnly = false,
        ?array $activeModes = null,
        ?array $activeContexts = null
    ): bool {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $runtime = AlarmEscalationPlan::runtime(
                $this->ReadPersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME)
            );
            if ($runtime === null) {
                return $debugResult = false;
            }

            $resetAnyAction = false;
            foreach (array_reverse($runtime['ExecutedActions']) as $executedAction) {
                if ($signalGeneratorsOnly && !$executedAction['SignalGenerator']) {
                    continue;
                }
                if ($activeModes !== null && AlarmEscalationPlan::appliesTo($executedAction, $activeModes, $activeContexts)) {
                    continue;
                }
                if ($executedAction['ResetMode'] === 0 || in_array($executedAction['Key'], $runtime['ResetActionKeys'], true)) {
                    continue;
                }

                // Mark the reset before executing it so a failing action cannot loop after a restart.
                $runtime['ResetActionKeys'][] = $executedAction['Key'];
                $this->WritePersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME, $runtime);
                $resetAction = AlarmEscalationPlan::resetAction($executedAction);
                if ($resetAction === '') {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Für die Eskalationsaktion fehlt eine ausführbare Rücksetz-Aktion.', ['Stufe' => $executedAction['StepName'], 'Aktion' => $executedAction['ActionName']]);
                    continue;
                }

                $resetAnyAction = true;

                $result = AlarmActionExecutor::execute(
                    true,
                    $resetAction,
                    fn (string $actionID, array $parameters): bool => $this->RunAlarmInterfaceAction($actionID, $parameters)
                );
                if ($result['Error'] !== null) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die Rücksetz-Aktion der Eskalationsstufe ist fehlgeschlagen.', ['Stufe' => $executedAction['StepName'], 'Aktion' => $executedAction['ActionName'], 'Ursache' => $this->ExplainAlarmDebugError($result['Error'])]);
                }
            }

            return $debugResult = $resetAnyAction;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    private function RestoreSignalGeneratorState(): void
    {
        if ($this->ReadAttributeInteger(self::ATTRIBUTE_SIGNAL_GENERATORS_SILENCED) === 1
            || !AlarmPartitionAlarmRegistry::aggregate($this->ReadPartitionAlarmStates())['OutputActive']) {
            $this->SetSignalGeneratorActive(false);

            return;
        }

        $runtime = AlarmEscalationPlan::runtime(
            $this->ReadPersistentJsonCache(self::ATTRIBUTE_ALARM_ESCALATION_RUNTIME)
        );
        if ($runtime === null) {
            return;
        }

        foreach ($runtime['ExecutedActions'] as $executedAction) {
            if ($executedAction['SignalGenerator']
                && $executedAction['ResetMode'] !== 0
                && !in_array($executedAction['Key'], $runtime['ResetActionKeys'], true)) {
                $this->SetSignalGeneratorActive(true);

                return;
            }
        }

        $this->SetSignalGeneratorActive(false);
    }

    /** @return list<array{Key:string,StepName:string,ActionName:string,Action:string,ResetMode:int,ResetAction:string}> */
    private function ConfiguredSignalGeneratorActions(): array
    {
        $configuredActions = [];
        foreach ($this->ReadConfiguredAlarmEscalationSteps() as $stepIndex => $step) {
            foreach ($step['Actions'] as $actionIndex => $action) {
                if ($action['Enabled'] && $action['SignalGenerator']) {
                    $configuredActions[] = [
                        'Key'        => AlarmEscalationPlan::actionKey($step, $stepIndex, $action, $actionIndex),
                        'StepName'   => $step['Name'],
                        'ActionName' => $action['Name'],
                        'Action'     => $action['Action'],
                        'ResetMode'  => $action['ResetMode'],
                        'ResetAction'=> $action['ResetAction']
                    ];
                }
            }
        }

        return $configuredActions;
    }

    private function ResetConfiguredSignalGeneratorActions(): bool
    {
        $debugResult = null;
        $debugFailed = false;
        $this->BeginAlarmDebug(__FUNCTION__, __LINE__);
        try {
            $resetAnyAction = false;
            foreach (array_reverse($this->ConfiguredSignalGeneratorActions()) as $configuredAction) {
                $resetAction = AlarmEscalationPlan::resetAction($configuredAction);
                if ($resetAction === '') {
                    continue;
                }

                $resetAnyAction = true;
                $result = AlarmActionExecutor::execute(
                    true,
                    $resetAction,
                    fn (string $actionID, array $parameters): bool => $this->RunAlarmInterfaceAction($actionID, $parameters)
                );
                if ($result['Error'] !== null) {
                    $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Die konfigurierte Aktion ist fehlgeschlagen.', ['Ursache' => $this->ExplainAlarmDebugError($result['Error'])]);
                }
            }

            return $debugResult = $resetAnyAction;
        } catch (Throwable $debugException) {
            $debugFailed = true;
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'FEHLER', 'Funktion durch Ausnahme abgebrochen.', [
                'Ursache'     => $this->ExplainAlarmDebugError($debugException->getMessage()),
                'Fehlertyp'   => $debugException::class,
                'Fehlerzeile' => $debugException->getLine()
            ]);
            throw $debugException;
        } finally {
            $this->EndAlarmDebug(__FUNCTION__, __LINE__, $debugResult, $debugFailed, false);
        }
    }

    /**
     * Restores the alarm-output timeout after ApplyChanges or a Symcon restart.
     */
    private function RestoreAlarmDurationTimer(): void
    {
        $states = $this->ReadPartitionAlarmStates();
        $runtime = $this->ReadPartitionRuntime();
        foreach ($states as $partitionID => $state) {
            if ($state['OutputActive'] && $runtime[$partitionID]['State'] !== self::STATE_ALARM) {
                $states[$partitionID] = AlarmPartitionAlarmRegistry::resetOutput($state);
            }
        }
        $this->WritePartitionAlarmStates($states);
        $this->SynchronizePartitionAlarmSummary($states);
        if (AlarmPartitionAlarmRegistry::aggregate($states)['OutputActive']) {
            $this->SetAlarmOutputActive(true);
        }
        if (AlarmPartitionAlarmRegistry::expiredOutputPartitionIDs($states, time()) !== []) {
            $this->CompleteAlarmDuration();

            return;
        }
        $this->SchedulePartitionAlarmOutputTimer($states);
    }

    private function ReadAlarmMode(): int
    {
        $mode = $this->GetValue(self::IDENT_MODE);
        if (!is_int($mode) || !AlarmStateMachine::isValidMode($mode)) {
            throw new UnexpectedValueException('Invalid alarm mode value.');
        }

        return $mode;
    }

    private function ReadAlarmState(): int
    {
        $state = $this->GetValue(self::IDENT_STATE);
        if (!is_int($state) || !AlarmStateMachine::isValidState($state)) {
            throw new UnexpectedValueException('Invalid alarm state value.');
        }

        return $state;
    }

    private function ReadDelaySeconds(string $propertyName): int
    {
        return max(0, $this->ReadPropertyInteger($propertyName));
    }

    private function StartDelayTimer(string $timerName, string $deadlineAttribute, int $seconds): void
    {
        $schedule = AlarmTimerSchedule::start(time(), $seconds);
        $this->WriteAttributeInteger($deadlineAttribute, $schedule['Deadline']);
        $this->SetTimerInterval($timerName, $schedule['IntervalMilliseconds']);
        $this->SetDelayRemaining($seconds);
        $this->RunConfiguredAction(self::PROPERTY_COUNTDOWN_START_ACTION);
        $this->RunCountdownActionStep($schedule['Deadline'], $seconds);
        $this->SetTimerInterval(self::TIMER_DELAY_STATUS, 1000);
    }

    private function StopDelayTimer(string $timerName, string $deadlineAttribute): void
    {
        $this->SetTimerInterval($timerName, 0);
        $this->WriteAttributeInteger($deadlineAttribute, 0);
    }

    private function CancelDelayTimers(): void
    {
        $this->StopDelayTimer(self::TIMER_EXIT_DELAY, self::ATTRIBUTE_EXIT_DELAY_DEADLINE);
        $this->StopDelayTimer(self::TIMER_ENTRY_DELAY, self::ATTRIBUTE_ENTRY_DELAY_DEADLINE);
        $this->SetPendingArmingClientNames([$this->DefaultPartitionID()], false);
        $this->SetPendingArmingSources([$this->DefaultPartitionID()], false);
        $this->ClearPendingAlarmSource();
        $this->ClearDelayStatus();
    }

    private function ClearPendingAlarmSource(): void
    {
        $this->WriteAttributeInteger(self::ATTRIBUTE_PENDING_ALARM_SOURCE_ID, 0);
    }

    private function ClearDelayStatus(): void
    {
        $countdownStarted = $this->ReadAttributeString(self::ATTRIBUTE_COUNTDOWN_ACTION_STEP) !== '';
        $this->SetTimerInterval(self::TIMER_DELAY_STATUS, 0);
        $this->WriteAttributeString(self::ATTRIBUTE_COUNTDOWN_ACTION_STEP, '');
        if ($this->GetValue(self::IDENT_DELAY_REMAINING) !== 0) {
            $this->SetDelayRemaining(0);
        }
        if ($this->GetValue(self::IDENT_DELAY_SOURCE) !== '') {
            $this->SetDelaySource('');
        }
        if ($countdownStarted) {
            $this->RunConfiguredAction(self::PROPERTY_COUNTDOWN_END_ACTION);
        }
    }

    private function RunCountdownActionStep(int $deadline, int $remainingSeconds): void
    {
        if ($remainingSeconds <= 0) {
            return;
        }

        $step = sprintf('%d:%d:%d', $this->ReadAlarmState(), $deadline, $remainingSeconds);
        if ($this->ReadAttributeString(self::ATTRIBUTE_COUNTDOWN_ACTION_STEP) === $step) {
            return;
        }

        // Persist first so ApplyChanges or a restart cannot repeat the same announcement.
        $this->WriteAttributeString(self::ATTRIBUTE_COUNTDOWN_ACTION_STEP, $step);
        $this->RunConfiguredAction(self::PROPERTY_COUNTDOWN_ACTION);
    }

    /**
     * Restores a running delay after ApplyChanges or a Symcon restart. Registered
     * timers are stateless, therefore the persisted deadline is the source of truth.
     */
    private function RestoreDelayTimers(): void
    {
        $state = $this->ReadAlarmState();

        if ($state === self::STATE_EXIT_DELAY) {
            $this->StopDelayTimer(self::TIMER_ENTRY_DELAY, self::ATTRIBUTE_ENTRY_DELAY_DEADLINE);
            $this->SetDelaySource('');
            $this->RestoreDelayTimer(
                self::TIMER_EXIT_DELAY,
                self::ATTRIBUTE_EXIT_DELAY_DEADLINE,
                function (): void
                {
                    $this->CompleteExitDelay();
                }
            );
            if ($this->ReadAlarmState() === self::STATE_EXIT_DELAY) {
                $this->RefreshDelayStatus(false);
            }

            return;
        }

        if ($state === self::STATE_ENTRY_DELAY) {
            $this->StopDelayTimer(self::TIMER_EXIT_DELAY, self::ATTRIBUTE_EXIT_DELAY_DEADLINE);
            $pendingSourceID = $this->ReadAttributeInteger(self::ATTRIBUTE_PENDING_ALARM_SOURCE_ID);
            $sourceSensor = $this->FindAlarmSourceSensor($pendingSourceID, $this->ReadConfiguredSensors());
            $this->SetDelaySource(
                $sourceSensor !== null
                    ? $this->ResolveSensorDisplayName($sourceSensor)
                    : ($pendingSourceID > 0 ? $this->ResolveVariableDisplayName($pendingSourceID) : '')
            );
            $this->RestoreDelayTimer(
                self::TIMER_ENTRY_DELAY,
                self::ATTRIBUTE_ENTRY_DELAY_DEADLINE,
                function (): void
                {
                    $this->CompleteEntryDelay();
                }
            );
            if ($this->ReadAlarmState() === self::STATE_ENTRY_DELAY) {
                $this->RefreshDelayStatus(false);
            }

            return;
        }

        $this->CancelDelayTimers();
    }

    private function RestoreDelayTimer(string $timerName, string $deadlineAttribute, Closure $expiredCallback): void
    {
        $deadline = $this->ReadAttributeInteger($deadlineAttribute);
        if ($deadline <= 0) {
            $expiredCallback();

            return;
        }

        $restoration = AlarmTimerSchedule::restore($deadline, time());
        if ($restoration['Expired']) {
            $expiredCallback();

            return;
        }

        $this->SetTimerInterval($timerName, $restoration['IntervalMilliseconds']);
    }

    private function SetAlarmMode(int $mode): void
    {
        if (!AlarmStateMachine::isValidMode($mode)) {
            throw new InvalidArgumentException('Unsupported alarm mode.');
        }

        $wasConfigurationLocked = $this->IsSecurityConfigurationLocked();
        $this->SetValue(self::IDENT_MODE, $mode);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_MODE, 'Wert' => $mode]);
        $this->ReloadConfigurationFormIfLockChanged($wasConfigurationLocked);
    }

    private function SetAlarmState(int $state): void
    {
        if (!AlarmStateMachine::isValidState($state)) {
            throw new InvalidArgumentException('Unsupported alarm state.');
        }

        $wasConfigurationLocked = $this->IsSecurityConfigurationLocked();
        $this->SetValue(self::IDENT_STATE, $state);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_STATE, 'Wert' => $state]);
        $this->ReloadConfigurationFormIfLockChanged($wasConfigurationLocked);
    }

    private function ReloadConfigurationFormIfLockChanged(bool $wasConfigurationLocked): void
    {
        $locked = $this->IsSecurityConfigurationLocked();
        if (!$wasConfigurationLocked && $locked) {
            $this->InterruptWalkTest();
        }
        if ($wasConfigurationLocked !== $locked && method_exists($this, 'ReloadForm')) {
            $this->ReloadForm();
        }
    }

    private function SetDelayRemaining(int $seconds): void
    {
        $this->SetValue(self::IDENT_DELAY_REMAINING, max(0, $seconds));
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_DELAY_REMAINING, 'Wert' => max(0, $seconds)]);
    }

    private function SetDelaySource(string $source): void
    {
        $this->SetValue(self::IDENT_DELAY_SOURCE, $source);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_DELAY_SOURCE, 'Wert' => $source]);
    }

    private function SetAlarmOutputActive(bool $active): void
    {
        $this->WriteAttributeInteger(self::ATTRIBUTE_ALARM_OUTPUT_ACTIVE, $active ? 1 : 0);
        $this->SetValue(self::IDENT_ALARM_OUTPUT_ACTIVE, $active);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_ALARM_OUTPUT_ACTIVE, 'Wert' => $active]);
    }

    private function SetSignalGeneratorActive(bool $active): void
    {
        if ($this->GetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE) !== $active) {
            $this->SetValue(self::IDENT_SIGNAL_GENERATOR_ACTIVE, $active);
            $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_SIGNAL_GENERATOR_ACTIVE, 'Wert' => $active]);
        }
    }

    private function SetReadyToArm(bool $ready): void
    {
        $this->SetValue(self::IDENT_READY_TO_ARM, $ready);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_READY_TO_ARM, 'Wert' => $ready]);
    }

    private function SetReadyHome(bool $ready): void
    {
        $this->SetValue(self::IDENT_READY_HOME, $ready);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_READY_HOME, 'Wert' => $ready]);
    }

    private function SetReadyAway(bool $ready): void
    {
        $this->SetValue(self::IDENT_READY_AWAY, $ready);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_READY_AWAY, 'Wert' => $ready]);
    }

    private function SetReadyNight(bool $ready): void
    {
        $this->SetValue(self::IDENT_READY_NIGHT, $ready);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_READY_NIGHT, 'Wert' => $ready]);
    }

    private function SetBlockingHomeSensors(string $sensors): void
    {
        $this->SetValue(self::IDENT_BLOCKING_HOME_SENSORS, $sensors);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_BLOCKING_HOME_SENSORS, 'Wert' => $sensors]);
    }

    private function SetBlockingAwaySensors(string $sensors): void
    {
        $this->SetValue(self::IDENT_BLOCKING_AWAY_SENSORS, $sensors);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_BLOCKING_AWAY_SENSORS, 'Wert' => $sensors]);
    }

    private function SetBlockingNightSensors(string $sensors): void
    {
        $this->SetValue(self::IDENT_BLOCKING_NIGHT_SENSORS, $sensors);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_BLOCKING_NIGHT_SENSORS, 'Wert' => $sensors]);
    }

    private function SetBypassedSensors(string $sensors): void
    {
        $this->SetValue(self::IDENT_BYPASSED_SENSORS, $sensors);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_BYPASSED_SENSORS, 'Wert' => $sensors]);
    }

    private function SetAlarmMemory(bool $active): void
    {
        $this->SetValue(self::IDENT_ALARM_MEMORY, $active);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_ALARM_MEMORY, 'Wert' => $active]);
    }

    private function SetLastAlarmSource(string $source): void
    {
        $this->SetValue(self::IDENT_LAST_ALARM_SOURCE, $source);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_LAST_ALARM_SOURCE, 'Wert' => $source]);
    }

    private function SetLastAlarmTime(string $time): void
    {
        $this->SetValue(self::IDENT_LAST_ALARM_TIME, $time);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_LAST_ALARM_TIME, 'Wert' => $time]);
    }

    private function SetSystemFault(bool $active): void
    {
        $this->SetValue(self::IDENT_SYSTEM_FAULT, $active);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_SYSTEM_FAULT, 'Wert' => $active]);
    }

    private function SetActiveFaults(string $faults): void
    {
        $this->SetValue(self::IDENT_ACTIVE_FAULTS, $faults);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_ACTIVE_FAULTS, 'Wert' => $faults]);
    }

    private function SetBlockingFaults(string $faults): void
    {
        $this->SetValue(self::IDENT_BLOCKING_FAULTS, $faults);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_BLOCKING_FAULTS, 'Wert' => $faults]);
    }

    private function SetLastFaultSource(string $source): void
    {
        $this->SetValue(self::IDENT_LAST_FAULT_SOURCE, $source);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_LAST_FAULT_SOURCE, 'Wert' => $source]);
    }

    private function SetLastFaultTime(string $time): void
    {
        $this->SetValue(self::IDENT_LAST_FAULT_TIME, $time);
        $this->AlarmDebug(__FUNCTION__, __LINE__, 'SENDEN', 'Statuswert an Symcon übergeben.', ['Ziel' => self::IDENT_LAST_FAULT_TIME, 'Wert' => $time]);
    }

    /** Keep an open IPSView dashboard in sync without reloading the codepad or polling the core. */
    private function IPSViewPaletteVersion(): string
    {
        return hash('sha256', $this->VisuToolkitStatusCSS(true));
    }

    /** Render the same style on initial load and after an authenticated palette change. */
    private function IPSViewDashboardStyle(): string
    {
        return $this->IPSViewStyleCSSVariables(':root') . $this->VisuToolkitStatusCSS(true);
    }

    /** Apply inherited roles before native colors and contrast are derived. */
    private function IPSViewCustomStyle(): array
    {
        return $this->VisuToolkitIPSViewStyle($this->LocalIPSViewCustomStyle());
    }

    /** Refresh stored output independently of the open tile and its interaction state. */
    private function RefreshVisuToolkitPages(bool $tile, bool $ipsView): void
    {
        if ($ipsView && $this->IsIPSViewHTMLPageEnabled()) {
            $this->UpdateIPSViewHTML();
        }
    }
}
