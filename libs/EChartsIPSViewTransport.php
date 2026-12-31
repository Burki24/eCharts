<?php

declare(strict_types=1);

namespace eCharts;

use Closure;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/EChartsAsset.php';
require_once __DIR__ . '/EChartsPeriodControl.php';
require_once __DIR__ . '/EChartsViewDiagnostics.php';
require_once __DIR__ . '/EChartsVisuToolkit.php';

/**
 * Adds the shared persistent IPSView transport to ECharts device modules.
 */
trait EChartsIPSViewTransport
{
    use EChartsViewDiagnostics;
    use EChartsVisuToolkit;

    private const ECHARTS_IPSVIEW_CHANNEL_ATTRIBUTE = 'IPSViewTransportChannel';

    private bool $ipsViewRenderFailed = false;

    protected function RegisterEChartsIPSViewTransport(): void
    {
        $this->RegisterVisuToolkitProperties();
        $this->RegisterAttributeString(self::ECHARTS_IPSVIEW_CHANNEL_ATTRIBUTE, '');
    }

    /** Follow the physical parent independently of source and toolkit subscriptions. */
    private function ObserveEChartsGateway(bool $initializing = true): bool
    {
        $old = (int) $this->GetBuffer('EChartsGatewayID');
        $parent = (int) (IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        $messages = $this->GetMessageList();
        if ($old > 0 && $old !== $parent && in_array(IM_CHANGESTATUS, $messages[$old] ?? [], true)) {
            $this->UnregisterMessage($old, IM_CHANGESTATUS);
        }
        foreach ([FM_CONNECT, FM_DISCONNECT] as $message) {
            if (!in_array($message, $messages[$this->InstanceID] ?? [], true)) {
                $this->RegisterMessage($this->InstanceID, $message);
            }
        }
        if ($parent > 0 && IPS_InstanceExists($parent) && !in_array(IM_CHANGESTATUS, $messages[$parent] ?? [], true)) {
            $this->RegisterMessage($parent, IM_CHANGESTATUS);
        }

        // Subscribe before sampling. Queued notifications must use the current connection.
        $active = IPS_GetKernelRunlevel() === KR_READY && $parent > 0 && $this->HasActiveParent() ? '1' : '0';
        $changed = $old !== $parent || $this->GetBuffer('EChartsGatewayActive') !== $active;
        $this->SetBuffer('EChartsGatewayID', (string) $parent);
        $this->SetBuffer('EChartsGatewayActive', $active);
        if ($changed || $initializing) {
            // The startup path publishes a live state before it stores its own fresh page.
            $this->SetBuffer('EChartsIPSViewRecovery', '');
        }
        return $changed;
    }

    /** A brief outage during page generation may already be over when MessageSink runs. */
    private function EChartsGatewayAvailable(): bool
    {
        if ($this->HasActiveParent()) {
            return true;
        }
        if ($this->GetBuffer('EChartsGatewayActive') === '1') {
            $this->SetBuffer('EChartsGatewayActive', 'pending');
        }
        return false;
    }

    /** Reuse each chart's startup path only on kernel start or a real gateway transition. */
    private function ShouldInitializeECharts(int $sender, int $message): bool
    {
        $started = $sender === 0 && $message === IPS_KERNELSTARTED;
        $connection = $sender === $this->InstanceID && in_array($message, [FM_CONNECT, FM_DISCONNECT], true);
        $status = $message === IM_CHANGESTATUS && $sender > 0 && $sender === (int) $this->GetBuffer('EChartsGatewayID');
        if (!$started && !$connection && !$status) {
            return false;
        }
        $changed = $this->ObserveEChartsGateway($started);
        return IPS_GetKernelRunlevel() === KR_READY && ($started || $changed);
    }

    /** Only a successful write can change the recovery marker. Preview and transport reads cannot. */
    private function StoreEChartsIPSViewPage(bool $recovery = false): void
    {
        $this->ipsViewRenderFailed = false;
        if ($this->RegenerateIPSViewHTMLPages()) {
            $this->SetBuffer('EChartsIPSViewRecovery', $this->ipsViewRenderFailed && !$recovery ? 'pending' : '');
            if ($recovery && !$this->ipsViewRenderFailed && $this->HasActiveParent()) {
                // A timer or source message can beat the queued parent status notification.
                $this->SetBuffer('EChartsGatewayActive', '1');
            }
        }
    }

    /** Keeps the common interaction code outside large chart HTML payloads. */
    protected function VisualizationInteractionScriptURL(): string
    {
        return EChartsAsset::HOOK_PATH . '/assets/interaction.js';
    }

    protected function EChartsPeriodSelectionEnabled(bool $ipsView): bool
    {
        $prefix = $ipsView && !$this->ReadPropertyBoolean('IPSViewUseTileDesign') ? 'IPSView' : '';
        return $this->ReadPropertyBoolean($prefix . 'EnablePeriodSelection');
    }

    /** @param array<string,string> $choices */
    protected function WithEChartsPeriodSelection(string $html, bool $ipsView, array $choices): string
    {
        if ($choices === [] || !$this->EChartsPeriodSelectionEnabled($ipsView)) {
            return $html;
        }
        return EChartsPeriodControl::Page(
            $html,
            $this->EChartsIPSViewTransportOptions()['statePath'],
            $ipsView,
            $choices,
            $this->NormalizeHelperTranslationLanguage($this->ResolveHelperTranslationLanguage()) === 'de'
        );
    }

    /** @return array{statePath:string,socketPath:string} */
    protected function EChartsIPSViewTransportOptions(bool $readOnly = false): array
    {
        // Pure candidate/output-budget checks must not create a persistent transport channel.
        $channel = $readOnly ? str_repeat('0', 32) : $this->EChartsIPSViewChannel();
        $suffix = '/' . $this->InstanceID . '/' . $channel;

        return [
            'statePath'  => EChartsAsset::HOOK_PATH . '/state' . $suffix,
            'socketPath' => EChartsAsset::HOOK_PATH . '/WS' . $suffix
        ];
    }

    protected function EChartsIPSViewTransportJavaScript(): string
    {
        $script = file_get_contents(__DIR__ . '/echarts/ipsview-transport.js');
        if (!is_string($script) || $script === '') {
            throw new RuntimeException('The IPSView transport asset could not be loaded.');
        }

        return $script;
    }

    /** @param array<string, mixed> $message */
    protected function PushEChartsIPSViewMessage(array $message): void
    {
        $debugFlowResult = null;
        $debugFlowFailed = false;
        $this->DebugFlowStart(__FUNCTION__, __LINE__);
        try {
            if (!$this->IsIPSViewHTMLPageEnabled() || !$this->HasActiveParent()) {
                return;
            }

            try {
                $response = $this->DebugEChartsSendToParent($this->EncodeDataFlowMessage(
                    self::DATA_ID_TO_PARENT,
                    EChartsDataProtocol::CreateRequest(EChartsDataProtocol::OPERATION_IPSVIEW_PUSH, [
                        'InstanceID' => $this->InstanceID,
                        'Channel'    => $this->EChartsIPSViewChannel(),
                        'Message'    => $message
                    ])
                ));
                EChartsDataProtocol::DecodeResponse($response, EChartsDataProtocol::OPERATION_IPSVIEW_PUSH);
            } catch (Throwable $exception) {
                $this->DebugFlowException(__FUNCTION__, __LINE__, $exception);
            }
        } catch (\Throwable $debugFlowException) {
            $debugFlowFailed = true;
            $this->DebugFlowException(__FUNCTION__, __LINE__, $debugFlowException);
            throw $debugFlowException;
        } finally {
            $this->DebugFlowEnd(__FUNCTION__, __LINE__, $debugFlowResult, $debugFlowFailed, true);
        }
    }

    /** @param Closure(): array<string, mixed> $stateBuilder */
    protected function PushEChartsIPSViewState(Closure $stateBuilder): void
    {
        $debugFlowResult = null;
        $debugFlowFailed = false;
        $this->DebugFlowStart(__FUNCTION__, __LINE__);
        try {
            if (!$this->IsIPSViewHTMLPageEnabled()) {
                return;
            }

            $state = $stateBuilder();
            $this->PushEChartsIPSViewMessage($state);
            // An active parent can still fail its first read. Use the existing retry or value push.
            if (($state['status'] ?? null) === 'ready' && $this->GetBuffer('EChartsIPSViewRecovery') === 'pending') {
                // Do not loop on a persistent page-only error (e.g. a document size limit).
                $this->StoreEChartsIPSViewPage(true);
            }
        } catch (\Throwable $debugFlowException) {
            $debugFlowFailed = true;
            $this->DebugFlowException(__FUNCTION__, __LINE__, $debugFlowException);
            throw $debugFlowException;
        } finally {
            $this->DebugFlowEnd(__FUNCTION__, __LINE__, $debugFlowResult, $debugFlowFailed, true);
        }
    }

    /**
     * @param Closure(array<string,mixed>): array<string, mixed> $stateBuilder
     */
    protected function HandleEChartsIPSViewRequest(
        string $json,
        string $dataID,
        Closure $stateBuilder,
        bool $allowTile = false,
        bool $allowPeriod = false
    ): string {
        $debugFlowResult = null;
        $debugFlowFailed = false;
        $this->DebugFlowStart(__FUNCTION__, __LINE__);
        try {
            try {
                $message = $this->DecodeDataFlowMessage($json, $dataID);
                $request = EChartsDataProtocol::DecodeRequest($message);
                if ($request['Operation'] !== EChartsDataProtocol::OPERATION_IPSVIEW_STATE) {
                    return $debugFlowResult = '';
                }

                $payload = $request['Payload'];
                $output = $payload['Output'] ?? 'ipsview';
                $offset = $payload['WindowOffset'] ?? 0;
                $period = $payload['Period'] ?? '';
                if (($payload['InstanceID'] ?? null) !== $this->InstanceID
                    || !is_string($payload['Channel'] ?? null)
                    || !hash_equals($this->EChartsIPSViewChannel(), $payload['Channel'])
                    || !in_array($output, ['tile', 'ipsview'], true)
                    || !is_int($offset) || $offset < 0 || $offset > EChartsDataProtocol::MAX_STATE_WINDOW_OFFSET
                    || !EChartsDataProtocol::IsValidPeriodKey($period)
                    || ($period !== '' && (!$allowPeriod || !$this->AllowsPeriodKey($period, $output === 'ipsview')))
                    || ($output === 'tile'
                        ? !$allowTile : !$this->IsIPSViewHTMLPageEnabled())
                ) {
                    return $debugFlowResult = '';
                }

                $state = $period === '' ? $stateBuilder($payload)
                    : $this->WithViewDiagnostics(true, fn (): array => $stateBuilder($payload));
                if ($period !== '') {
                    $state['viewPeriod'] = $period;
                } elseif ($output === 'ipsview' && $offset === 0) {
                    // A reconnect may have missed a standalone color notification.
                    $colors = $this->ChartToolkitColors(true);
                    if ($colors !== null) {
                        $state['visuToolkit'] = $colors;
                    }
                }
                return $debugFlowResult = EChartsDataProtocol::EncodeSuccessResponse(
                    EChartsDataProtocol::OPERATION_IPSVIEW_STATE,
                    ['State' => $state]
                );
            } catch (Throwable $exception) {
                $this->DebugFlowException(__FUNCTION__, __LINE__, $exception);

                return $debugFlowResult = '';
            }
        } catch (\Throwable $debugFlowException) {
            $debugFlowFailed = true;
            $this->DebugFlowException(__FUNCTION__, __LINE__, $debugFlowException);
            throw $debugFlowException;
        } finally {
            $this->DebugFlowEnd(__FUNCTION__, __LINE__, $debugFlowResult, $debugFlowFailed, false);
        }
    }

    private function AllowsPeriodKey(string $period, bool $ipsView): bool
    {
        if ($this->EChartsPeriodSelectionEnabled($ipsView)) {
            return true;
        }

        // A resolution-only picker may query the configured window, never a different one.
        return str_starts_with($period, 'configured--') && method_exists($this, 'AggregationSelectionEnabled')
            && $this->AggregationSelectionEnabled($ipsView);
    }

    private function EChartsIPSViewChannel(): string
    {
        $channel = $this->ReadAttributeString(self::ECHARTS_IPSVIEW_CHANNEL_ATTRIBUTE);
        if (preg_match('/^[a-f0-9]{32}$/D', $channel) === 1) {
            return $channel;
        }

        try {
            $channel = bin2hex(random_bytes(16));
        } catch (Throwable $exception) {
            throw new RuntimeException('The IPSView transport channel could not be created.', 0, $exception);
        }
        $this->WriteAttributeString(self::ECHARTS_IPSVIEW_CHANNEL_ATTRIBUTE, $channel);

        return $channel;
    }
}
