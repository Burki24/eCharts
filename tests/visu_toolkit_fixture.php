<?php

declare(strict_types=1);

const IM_CHANGESETTINGS = 10506;
const IM_CHANGESTATUS = 10505;
const OM_UNREGISTER = 10402;

function WWXVT_GetColors(int $instanceID): string
{
    return json_encode($GLOBALS['testChartPalettes'][$instanceID], JSON_THROW_ON_ERROR);
}

$coreModuleID = '{C0B877FD-7401-CC8A-068A-14DD88B619F5}';
$GLOBALS['symconTestModuleInstances'][$coreModuleID] = [9001, 9002];
foreach ([9001, 9002] as $id) {
    $GLOBALS['symconTestVariables'][$id]['Name'] = 'Core ' . $id;
    $GLOBALS['symconTestInstances'][$id] = [
        'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => $coreModuleID]
    ];
    $GLOBALS['testChartPalettes'][$id] = [
        'version' => 1,
        'roles'   => ['info' => $id === 9001 ? '#123456' : '#987654', 'warning' => '#FDBA10', 'error' => '#CA1427', 'ok' => '#118A30'],
        'palette' => ['blue' => '#4488DD', 'green' => '#228877', 'red' => 'invalid']
    ];
}
