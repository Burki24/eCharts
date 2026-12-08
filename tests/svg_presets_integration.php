<?php

declare(strict_types=1);

use eCharts\EChartsGaugeDesign;
use eCharts\PictorialBarSvg;

require_once dirname(__DIR__) . '/EChartsPictorialBar/module.php';

$svgPresetSources = [];
foreach ([85701 => 24.5, 85702 => 61.0, 85703 => 82.0] as $id => $value) {
    $GLOBALS['symconTestVariables'][$id] = ['VariableType' => 2, 'VariableUpdated' => 1780000000, 'Value' => $value, 'Name' => 'Sensor ' . $id];
    $svgPresetSources[] = ['VariableID' => $id, 'Label' => 'Sensor ' . $id, 'Minimum' => 0.0, 'Maximum' => 100.0,
        'UseVariablePresentation'       => false, 'Unit' => '', 'Decimals' => 1];
}
$customDial = '<svg viewBox="0 0 4 4"><rect width="4" height="4" fill="#019581"/></svg>';
$dialImages = [];
foreach (['temperature', 'humidity', 'pressure'] as $name) {
    $dialImages[$name] = EChartsGaugeDesign::ImportPlateBackground($customDial, preset: $name)['plateBackgroundImage'];
}
assertGatewayGauge(count(array_unique($dialImages)) === 3, 'Each supplied weather dial must resolve to distinct SVG artwork.');
$previewMarkup = static fn (string $uri): string => base64_decode(explode(',', $uri, 2)[1], true);
$svgPresetPages = [];
foreach ([EChartsGaugeSingle::class, EChartsGaugeChronograph::class] as $type) {
    $gauge = new $type();
    $gauge->Create();
    $gauge->SetTestProperty('EnableIPSView', true);
    $gauge->SetTestProperty('IPSViewUseTileDesign', false);
    $gauge->SetTestProperty('Title', 'Weather');
    $draft = [];
    foreach (['' => 'temperature', 'IPSView' => 'pressure'] as $prefix => $motif) {
        $draft[$prefix . 'PlateBackgroundEnabled'] = true;
        $draft[$prefix . 'PlateBackgroundPreset'] = $motif;
        $draft[$prefix . 'PlateBackgroundSVG'] = $customDial;
        if ($gauge instanceof EChartsGaugeSingle) {
            $draft[$prefix . 'PlateShape'] = 'circle';
        } else {
            $draft[$prefix . 'PlateDesignMode'] = 'custom';
        }
    }
    $draft['IPSViewUseTileDesign'] = false;
    if ($gauge instanceof EChartsGaugeSingle) {
        $gauge->SetTestProperty('SourceVariableID', 85701);
    } else {
        $sources = $svgPresetSources;
        $sources[1] += ['UseIndividualDesign' => true, 'PlateDesignMode' => 'custom', 'PlateBackgroundEnabled' => true,
            'PlateBackgroundPreset'           => 'humidity', 'IPSViewUseTileDesign' => false, 'IPSViewPlateDesignMode' => 'custom',
            'IPSViewPlateBackgroundEnabled'   => true, 'IPSViewPlateBackgroundPreset' => 'temperature'];
        $gauge->SetTestProperty('Sources', json_encode($sources, JSON_THROW_ON_ERROR));
    }
    $before = $gauge->GetTestProperties();
    $form = json_decode($gauge->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    foreach (['', 'IPSView'] as $prefix) {
        $control = findGaugeFormElement($form['elements'], $prefix . 'PlateBackgroundPreset');
        assertGatewayGauge(
            array_column($control['options'] ?? [], 'value') === ['custom', 'temperature', 'humidity', 'pressure']
            && preg_match('/Update(?:IPSView)?GaugePreviewFromForm/', $control['onChange'] ?? '') === 1,
            'Both gauge designers must offer the three motifs with live preview.'
        );
        if ($gauge instanceof EChartsGaugeChronograph) {
            $sourceForm = findGaugeFormElement($form['elements'], 'Sources');
            assertGatewayGauge(
                findGaugeFormElement($sourceForm['form'], $prefix . 'PlateBackgroundPreset') !== null
                && in_array($prefix . 'PlateBackgroundPreset', array_column($sourceForm['columns'], 'name'), true),
                'Chronograph must preserve the motif of each individual source design.'
            );
        }
    }
    $encoded = json_encode($draft, JSON_THROW_ON_ERROR);
    $gauge->UpdateGaugePreviewFromForm($encoded);
    if ($gauge instanceof EChartsGaugeSingle) {
        $gauge->UpdateIPSViewGaugePreviewFromForm($encoded);
    }
    foreach (array_slice($gauge->GetTestFormUpdates(), -2) as $update) {
        $ips = $update['Field'] === 'IPSViewGaugePreview';
        $svg = $previewMarkup($update['Value']);
        assertGatewayGauge(str_contains($svg, $dialImages[$ips ? 'pressure' : 'temperature']), 'The draft must use the chosen SVG for its channel.');
        if ($gauge instanceof EChartsGaugeChronograph) {
            assertGatewayGauge(str_contains($svg, $dialImages[$ips ? 'temperature' : 'humidity']), 'The Chronograph preview must include the individual instrument motif.');
        }
    }
    assertGatewayGauge($gauge->GetTestProperties() === $before, 'Previewing must leave the saved configuration untouched.');
    foreach ($draft as $name => $value) {
        $gauge->SetTestProperty($name, $value);
    }
    $gauge->ApplyChanges();
    assertGatewayGauge($gauge->GetTestStatus() === IS_ACTIVE, 'Saved motifs must validate on the normal entry point.');
    $svgPresetPages[$type] = [$gauge->GetVisualizationTile(), $gauge->GetIPSViewHTML()];
    foreach ($svgPresetPages[$type] as $index => $page) {
        assertGatewayGauge(
            str_contains($page, $dialImages[$index === 0 ? 'temperature' : 'pressure']),
            'The selected dial motif must reach the native runtime.'
        );
        if ($gauge instanceof EChartsGaugeChronograph) {
            assertGatewayGauge(str_contains($page, $dialImages[$index === 0 ? 'humidity' : 'temperature']), 'The runtime must include the individual instrument motif.');
        }
    }
    $gauge->SetTestProperty('IPSViewUseTileDesign', true);
    assertGatewayGauge(str_contains($gauge->GetIPSViewHTML(), $dialImages['temperature']), 'An inherited design must follow the tile motif.');
    $gauge->SetTestProperty('PlateBackgroundPreset', 'custom');
    $customImage = EChartsGaugeDesign::ImportPlateBackground($customDial)['plateBackgroundImage'];
    assertGatewayGauge(str_contains($gauge->GetVisualizationTile(), $customImage), 'Returning to the custom option must restore the stored upload.');
}

$pictorial = new EChartsPictorialBar();
$pictorial->Create();
$pictorial->SetTestProperty('Title', 'Pictorial bars');
$pictorial->SetTestProperty('Sources', json_encode($svgPresetSources, JSON_THROW_ON_ERROR));
$pictorial->SetTestProperty('EnableIPSView', true);
$pictorial->SetTestProperty('IPSViewUseTileDesign', false);
$pictorial->SetTestProperty('CustomSymbolSVG', 'Stored but unused');
$pictorial->SetTestProperty('IPSViewCustomSymbolSVG', 'Stored but unused');
$form = json_decode($pictorial->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$presets = ['battery', 'water-tank', 'solar-panel'];
foreach (['Symbol', 'IPSViewSymbol'] as $field) {
    $control = findGaugeFormElement($form['elements'], $field);
    assertGatewayGauge(
        array_diff([...$presets, 'icon', 'svg'], array_column($control['options'], 'value')) === []
        && str_contains($control['onChange'], 'UpdateBarPreviewFromForm'),
        'Both PictorialBar designers must expose the shipped SVGs and the existing icon and upload choices.'
    );
}
foreach ($presets as $index => $name) {
    $other = $presets[($index + 1) % count($presets)];
    $pictorial->UpdateBarPreviewFromForm(json_encode(['Symbol' => $name, 'IPSViewSymbol' => $other], JSON_THROW_ON_ERROR));
    $pictorial->SetTestProperty('Symbol', $name);
    $pictorial->SetTestProperty('IPSViewSymbol', $other);
    $pictorial->ApplyChanges();
    assertGatewayGauge($pictorial->GetTestStatus() === IS_ACTIVE, 'The preset must work independently of the stored upload.');
    $svgPresetPages[EChartsPictorialBar::class] = [$pictorial->GetVisualizationTile(), $pictorial->GetIPSViewHTML()];
    foreach (array_slice($pictorial->GetTestFormUpdates(), -2) as $channel => $update) {
        $shape = PictorialBarSvg::ImportSelection($channel === 0 ? $name : $other, '');
        $page = $svgPresetPages[EChartsPictorialBar::class][$channel];
        assertGatewayGauge(
            str_contains($previewMarkup($update['Value']), $shape['path']) && str_contains($page, $shape['path'])
            && str_contains($page, '"symbol":"svg"'),
            'PictorialBar presets must share the exact validated geometry between preview and runtime.'
        );
    }
}

echo "Gauge dial and PictorialBar SVG presets verified in both designers, previews and output models.\n";
