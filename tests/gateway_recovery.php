<?php

declare(strict_types=1);

$device = new EChartsGaugeSingle();
$device->InstanceID = 5101;
$GLOBALS['symconTestInstances'][5101] = ['ConnectionID' => 5000, 'ModuleInfo' => ['ModuleID' => '{0CAA2780-342F-E5B9-2865-CB8DCED0BE7C}']];
$device->Create();
$device->SetTestProperty('SourceVariableID', 4711);
$device->SetTestProperty('EnableIPSView', true);
$device->SetTestParentActive(false);
$device->ApplyChanges();
$pageID = $device->GetTestVariableID('IPSViewGauge');
$page = static fn (): string => $device->GetTestVariableValue('IPSViewGauge');
$state = static function (string $html): array
{
    assertGatewayGauge(preg_match('/window\.SYMC_VISUALIZATION = (.*?);<\/script>/s', $html, $match) === 1, 'Expected a chart bootstrap.');
    return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR)['state'];
};
$notify = static function (int $sender, int $message) use ($device): void
{
    if (in_array(['SenderID' => $sender, 'Message' => $message], $device->GetTestMessages(), true)) {
        $device->MessageSink(time(), $sender, $message, []);
    }
};
$checkReady = static function () use ($device, $pageID, $page, $state, $gateway): void
{
    $saved = $state($page());
    assertGatewayGauge($device->GetTestVariableID('IPSViewGauge') === $pageID && $saved['status'] === 'ready', 'The stored IPSView page must recover in place without a source or configuration change.');
    assertGatewayGauge($device->GetTestStatus() === IS_ACTIVE, 'Recovery must restore the instance status.');
    assertGatewayGauge(preg_match('#/hook/eCharts/state/5101/([a-f0-9]{32})#', $page(), $token) === 1, 'Missing transport channel.');
    $live = json_decode($gateway->GetTransportState(5101, $token[1], 0, 'ipsview'), true, 512, JSON_THROW_ON_ERROR);
    // The transport normalizes whole-valued floats to JSON integers.
    assertGatewayGauge(
        json_encode($saved, JSON_THROW_ON_ERROR) === json_encode($live, JSON_THROW_ON_ERROR)
            && $saved === $state($device->GetVisualizationTile()),
        'Stored, live and tile states must agree with inherited design.'
    );
};
assertGatewayGauge($state($page())['error'] === 'Connect an active EChartsGateway.', 'A chart started first must show the unavailable gateway.');
IPSModuleStrict::$ChildResponders = [static fn (string $json): string => $device->ReceiveData($json)];
$gateway->ApplyChanges();
$device->SetTestParentActive(true);
$notify(5000, IM_CHANGESTATUS);
$checkReady();

// Gateway first, repeated apply and delayed duplicate notifications.
$device->ApplyChanges();
$device->ApplyChanges();
$checkReady();
$writes = $device->TestVariableWrites;
$notify(5000, IM_CHANGESTATUS);
$notify(5101, FM_CONNECT);
$notify(4711, VM_UPDATE);
assertGatewayGauge($device->TestVariableWrites === $writes, 'Stable parent messages and value pushes must not rewrite HTML.');

// A transport failure can also occur while the gateway status stays active.
$responder = IPSModuleStrict::$ParentResponder;
IPSModuleStrict::$ParentResponder = static fn (string $json): string => '';
$device->ApplyChanges();
IPSModuleStrict::$ParentResponder = $responder;
assertGatewayGauge($state($page())['status'] === 'error' && $state($device->GetIPSViewHTML())['status'] === 'ready', 'A fresh read must not silently clear the saved error.');
$writes = $device->TestVariableWrites;
$device->RetryTransient();
$checkReady();
$notify(4711, VM_UPDATE);
assertGatewayGauge($device->TestVariableWrites === $writes + 1, 'Only the first successful retry should repair the stored page.');

// Library reload with a temporarily inactive gateway, then kernel startup in the opposite order.
$device->ReloadTestModule();
$device->SetTestParentActive(false);
$device->ApplyChanges();
assertGatewayGauge($state($page())['status'] === 'error', 'A reload must expose a real outage.');
$device->SetTestParentActive(true);
$notify(5000, IM_CHANGESTATUS);
$checkReady();
$GLOBALS['symconTestKernelRunlevel'] = KR_READY - 1;
$writes = $device->TestVariableWrites;
$device->ApplyChanges();
$device->SetTestParentActive(false);
$notify(5000, IM_CHANGESTATUS);
assertGatewayGauge($device->TestVariableWrites === $writes, 'No writes before kernel readiness.');
$GLOBALS['symconTestKernelRunlevel'] = KR_READY;
$notify(0, IPS_KERNELSTARTED);
assertGatewayGauge($state($page())['status'] === 'error', 'Kernel startup must reflect current gateway availability.');
$gateway->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
$device->SetTestParentActive(true);
$notify(5000, IM_CHANGESTATUS);
$checkReady();

// A source push may arrive before the queued parent notification.
$device->SetTestParentActive(false);
$notify(5000, IM_CHANGESTATUS);
$writes = $device->TestVariableWrites;
$device->SetTestParentActive(true);
$notify(4711, VM_UPDATE);
$checkReady();
$notify(5000, IM_CHANGESTATUS);
assertGatewayGauge($device->TestVariableWrites === $writes + 1, 'A late status event must not duplicate an earlier repair.');

// A queued notification may arrive after an in-flight read has seen a short outage.
$device->SetTestParentActive(false);
$notify(4711, VM_UPDATE);
$device->SetTestParentActive(true);
$notify(5000, IM_CHANGESTATUS);
$updates = $device->GetTestVisualizationUpdates();
assertGatewayGauge(json_decode(end($updates), true, 512, JSON_THROW_ON_ERROR)['status'] === 'ready', 'A delayed status message must also repair the open tile.');
$checkReady();

// A lasting outage must not start a timer. Reconnect to a different gateway.
$device->SetTestParentActive(false);
$notify(5000, IM_CHANGESTATUS);
$writes = $device->TestVariableWrites;
$notify(5000, IM_CHANGESTATUS);
assertGatewayGauge($state($page())['status'] === 'error' && $device->TestVariableWrites === $writes && $device->GetTestTimerInterval('TransientRetry') === 0, 'Persistent outages must remain visible without polling.');
$GLOBALS['symconTestInstances'][5101]['ConnectionID'] = 0;
$notify(5101, FM_DISCONNECT);
assertGatewayGauge(!in_array(['SenderID' => 5000, 'Message' => IM_CHANGESTATUS], $device->GetTestMessages(), true), 'Detach the old parent listener.');
$GLOBALS['symconTestInstances'][5101]['ConnectionID'] = 5102;
$GLOBALS['symconTestInstances'][5102] = ['InstanceStatus' => IS_ACTIVE];
$gateway->InstanceID = 5102;
$device->SetTestParentActive(true);
$notify(5101, FM_CONNECT);
$checkReady();
$writes = $device->TestVariableWrites;
$device->MessageSink(time(), 5000, IM_CHANGESTATUS, []);
assertGatewayGauge($device->TestVariableWrites === $writes, 'Ignore a late notification from the former parent.');
$device->SetTestProperty('SourceVariableID', 0);
$device->ApplyChanges();
$device->SetTestParentActive(false);
$notify(5102, IM_CHANGESTATUS);
$device->SetTestParentActive(true);
$notify(5102, IM_CHANGESTATUS);
assertGatewayGauge($state($page())['error'] === 'Configure a numeric source variable.', 'Recovery must preserve configuration errors.');
$device->SetTestProperty('EnableIPSView', false);
$device->SetTestProperty('SourceVariableID', 4711);
$device->ApplyChanges();
$writes = $device->TestVariableWrites;
$device->SetTestParentActive(false);
$notify(5102, IM_CHANGESTATUS);
$device->SetTestParentActive(true);
$notify(5102, IM_CHANGESTATUS);
assertGatewayGauge($device->GetTestStatus() === IS_ACTIVE && $device->TestVariableWrites === $writes, 'Disabled output must remain untouched.');
echo "Gateway recovery passed.\n";
