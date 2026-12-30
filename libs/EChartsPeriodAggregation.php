<?php

declare(strict_types=1);

namespace eCharts;

/** Shared by the two Cartesian charts with independently selectable archive resolution. */
trait EChartsPeriodAggregation
{
    private const PERIOD_FIELDS = [
        '1h'            => 'Aggregation1h',
        '6h'            => 'Aggregation6h',
        '24h'           => 'Aggregation24h',
        '7d'            => 'Aggregation7d',
        '30d'           => 'Aggregation30d',
        'today'         => 'AggregationToday',
        'yesterday'     => 'AggregationYesterday',
        'current-week'  => 'AggregationThisWeek',
        'current-month' => 'AggregationThisMonth',
        'current-year'  => 'AggregationThisYear',
        'custom'        => 'AggregationCustom'
    ];
    private const PERIOD_MODES = [
        'auto'            => 'Automatic aggregation',
        'minute'          => '1 minute',
        'five-minutes'    => '5 minutes',
        'fifteen-minutes' => '15 minutes',
        'hour'            => '1 hour',
        'day'             => '1 day'
    ];

    private function RegisterPeriodAggregation(): void
    {
        $this->RegisterPropertyBoolean('EnablePeriodAggregation', false);
        foreach (self::PERIOD_FIELDS as $field) {
            $this->RegisterPropertyString($field, '');
        }
    }

    private function PeriodAggregationPanel(): array
    {
        $items = [
            ['type' => 'CheckBox', 'name' => 'EnablePeriodAggregation', 'caption' => 'Use aggregation by period'],
            ['type' => 'Label', 'caption' => 'Default uses the configured data mode. For example, choose daily values for this month and hourly values for yesterday.']
        ];
        $options = [['caption' => 'Default (data mode)', 'value' => '']];
        foreach (self::PERIOD_MODES as $mode => $caption) {
            $options[] = ['caption' => $caption, 'value' => $mode];
        }
        foreach (self::PERIOD_FIELDS as $key => $field) {
            $items[] = [
                'type'    => 'Select',
                'name'    => $field,
                'caption' => EChartsArchiveQuery::PERIOD_PRESETS[$key] ?? 'Custom',
                'options' => $options
            ];
        }
        return ['type' => 'ExpansionPanel', 'caption' => 'Aggregation by period', 'expanded' => false, 'items' => $items];
    }

    private function ValidPeriodAggregation(): bool
    {
        if ($this->ReadPropertyBoolean('EnablePeriodAggregation') && $this->ReadPropertyString('DataMode') !== 'realtime') {
            foreach (self::PERIOD_FIELDS as $field) {
                $mode = $this->ReadPropertyString($field);
                if ($mode !== '' && !isset(self::PERIOD_MODES[$mode])) {
                    return false;
                }
            }
        }
        return true;
    }

    private function PeriodDataMode(string $range): string
    {
        $base = $this->ReadPropertyString('DataMode');
        if ($base === 'realtime' || !isset(self::PERIOD_FIELDS[$range]) || !$this->ReadPropertyBoolean('EnablePeriodAggregation')) {
            return $base;
        }
        $mode = $this->ReadPropertyString(self::PERIOD_FIELDS[$range]);
        return $mode === '' ? $base : $mode;
    }

    private function AggregationSelectionEnabled(bool $ipsView): bool
    {
        $prefix = $ipsView && !$this->ReadPropertyBoolean('IPSViewUseTileDesign') ? 'IPSView' : '';
        return $this->ReadPropertyBoolean($prefix . 'EnableAggregationPicker')
            && $this->ReadPropertyString('DataMode') !== 'realtime' && !$this->HasJSLiveImport();
    }

    private function WithArchiveControls(string $html, bool $ipsView): string
    {
        $choices = $this->CartesianPeriodChoices($ipsView);
        if (!$this->AggregationSelectionEnabled($ipsView)) {
            return $this->WithEChartsPeriodSelection($html, $ipsView, $choices);
        }
        $labels = self::PERIOD_MODES + ['raw' => 'Raw values'];
        $defaults = [];
        foreach (array_keys($choices ?: ['' => '']) as $key) {
            $mode = $this->PeriodDataMode($key === '' ? $this->EffectiveRange($ipsView) : $key);
            $defaults[$key] = $this->Translate($labels[$mode] ?? 'Data mode');
        }
        return EChartsPeriodControl::Page(
            $html,
            $this->EChartsIPSViewTransportOptions()['statePath'],
            $ipsView,
            $choices,
            $this->NormalizeHelperTranslationLanguage($this->ResolveHelperTranslationLanguage()) === 'de',
            array_map(fn (string $caption): string => $this->Translate($caption), self::PERIOD_MODES),
            $defaults
        );
    }

    private function ArchivePreviewLabel(array $values, bool $ipsView): string
    {
        $period = $this->CartesianPeriodPreviewLabel($values, $ipsView);
        $own = $ipsView && !($values['IPSViewUseTileDesign'] ?? $this->ReadPropertyBoolean('IPSViewUseTileDesign'));
        $field = $own ? 'IPSViewEnableAggregationPicker' : 'EnableAggregationPicker';
        if (!($values[$field] ?? $this->ReadPropertyBoolean($field))
            || ($values['DataMode'] ?? $this->ReadPropertyString('DataMode')) === 'realtime') {
            return $period;
        }
        return ($period === '' ? '' : $period . ' · ') . $this->Translate('Aggregation');
    }

    private function AggregationTransportState(array $payload): array
    {
        $key = $payload['Period'] ?? '';
        if (!str_contains($key, '--')) {
            return $this->CartesianTransportState($payload);
        }
        // The gateway already carries an opaque, bounded period key and echoes it for stale-response checks.
        [$period, $mode] = explode('--', $key, 2);
        $ipsView = ($payload['Output'] ?? 'ipsview') !== 'tile';
        if (!$this->AggregationSelectionEnabled($ipsView) || !isset(self::PERIOD_MODES[$mode])
            || ($period !== 'configured' && ($period === '' || !isset($this->CartesianPeriodChoices($ipsView)[$period])))) {
            throw new \InvalidArgumentException('The selected archive aggregation is unavailable.');
        }
        return $this->BuildVisualizationState($ipsView, $period === 'configured' ? '' : $period, $mode);
    }
}
