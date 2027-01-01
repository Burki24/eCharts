<?php

declare(strict_types=1);

require_once (getenv('SYMCON_MODULE_CI_ROOT') ?: dirname(__DIR__, 2) . '/Symcon_ModuleCI') . '/php-tests/scripts/VisuToolkitCheck.php';
VisuToolkitCheck::colors(dirname(__DIR__));

require __DIR__ . '/visu_toolkit_fixture.php';

function IPS_GetProperty(int $id, string $key): int
{
    return in_array($id, [9001, 9002], true) && $key === 'Visualization' ? 9003 : 0;
}

$GLOBALS['symconTestInstances'][9003] = [
    'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}']
];

$chart = new EChartsGaugeSingle();
$chart->Create();
$chart->SetTestProperty('SourceVariableID', 4711);
$chart->SetTestProperty('EnableIPSView', true);
$chart->SetTestProperty('IPSViewUseTileDesign', true);
$chart->SetTestProperty('PointerColor', 0x332211);
$chart->ApplyChanges();
$tile = static fn (): string => $chart->GetVisualizationTile();
$page = static fn (): string => $chart->GetTestVariableValue('IPSViewGauge');
$form = static fn (): array => json_decode($chart->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR)['elements'];
$read = static function (string $html): ?array
{
    preg_match('/window\.SYMC_VISUALIZATION = (.*?);<\/script>/s', $html, $matches);
    return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['options']['visuToolkit'] ?? null;
};
assertGatewayGauge($read($tile()) === null && $read($page()) === null, 'Installing a core must not opt in existing charts.');
assertGatewayGauge(findGaugeFormElement($form(), 'VisuToolkitDesignSelection') !== null, 'The tile designer offers a color source.');
assertGatewayGauge(findGaugeFormElement($form(), 'IPSViewVisuToolkitDesignSelection')['enabled'] === false, 'The inherited color source is read-only.');
$chart->SetTestProperty('VisuToolkitColorSource', 9001);
$chart->SetTestProperty('IPSViewVisuToolkitColorSource', 9002);
$chart->ApplyChanges();
assertGatewayGauge($read($tile())['info'] === '#123456' && $read($page()) === $read($tile()), 'IPSView follows the tile including the palette.');
assertGatewayGauge(!isset($read($tile())['red']) && $read($tile())['blue'] === '#4488DD', 'Malformed entries do not discard valid colors.');
$testDesign = ['accentColor' => '#00CDAB', 'onAccentColor' => '#FFFFFF', 'defaultCardColor' => '#FFFFFF', 'onDefaultCardColor' => '#000000'];
$GLOBALS['testChartPalettes'][9001]['design'] = $testDesign;
$GLOBALS['testChartPalettes'][9002]['design'] = $testDesign;
$chart->SetTestProperty('VisuToolkitUseDesign', true);
$chart->ApplyChanges();
assertGatewayGauge($read($tile())['--visu-toolkit-design-accent'] === '#00CDAB' && $read($page()) === $read($tile()), 'Copy the effective tile design when linked.');
assertGatewayGauge(findGaugeFormElement($form(), 'IPSViewAutoSelectionContrast')['enabled'] === false, 'Disable the inherited correction setting.');
$chart->SetTestProperty('IPSViewUseTileDesign', false);
$chart->SetTestProperty('IPSViewVisuToolkitUseDesign', true);
$chart->ApplyChanges();
assertGatewayGauge($read($page())['--visu-toolkit-selection-text'] === '#FFFFFF', 'Keep the accent text by default.');
$chart->SetTestProperty('IPSViewAutoSelectionContrast', true);
$chart->ApplyChanges();
assertGatewayGauge($read($page())['--visu-toolkit-selection-text'] === '#000000' && $read($tile())['--visu-toolkit-on-accent'] === '#FFFFFF', 'Correct low contrast in IPSView only.');
$chart->SetTestProperty('VisuToolkitUseDesign', false);
$chart->SetTestProperty('IPSViewVisuToolkitUseDesign', false);
unset($GLOBALS['testChartPalettes'][9001]['design'], $GLOBALS['testChartPalettes'][9002]['design']);
$chart->ApplyChanges();
assertGatewayGauge(findGaugeFormElement($form(), 'IPSViewVisuToolkitDesignSelection')['enabled'] ?? true, 'The independent selector is active.');
assertGatewayGauge($read($page())['info'] === '#987654', 'IPSView can use another core.');
$oldPage = $page();
$GLOBALS['testChartPalettes'][9001]['roles']['info'] = '#FF1111';
$chart->MessageSink(time(), 9001, IM_CHANGESETTINGS, []);
$updates = $chart->GetTestVisualizationUpdates();
$last = json_decode(end($updates), true, 512, JSON_THROW_ON_ERROR);
assertGatewayGauge($last['type'] === 'visu-toolkit-status' && $last['colors']['--visu-toolkit-info'] === '#FF1111' && $oldPage === $page(), 'A tile push stays separate from IPSView.');
$GLOBALS['testChartPalettes'][9002]['roles']['info'] = '#010203';
$chart->MessageSink(time(), 9002, IM_CHANGESETTINGS, []);
assertGatewayGauge($read($page())['info'] === '#010203', 'IPSView regenerates on a palette update.');
$socket = end($GLOBALS['symconTestWebSocketMessages']);
$push = json_decode($socket['Message'], true, 512, JSON_THROW_ON_ERROR);
assertGatewayGauge($push['type'] === 'visu-toolkit-status' && $push['colors']['info'] === '#010203', 'An open IPSView page receives only a palette notification.');
preg_match('#/hook/eCharts/state/5000/([a-f0-9]{32})#', $page(), $channel);
$request = ['DataID' => '{E4749B72-912B-E3E3-1C57-D19019FFDD84}']
    + \eCharts\EChartsDataProtocol::CreateRequest(\eCharts\EChartsDataProtocol::OPERATION_IPSVIEW_STATE, [
        'InstanceID' => 5000, 'Channel' => $channel[1], 'WindowOffset' => 0, 'Output' => 'ipsview'
    ]);
$response = \eCharts\EChartsDataProtocol::DecodeResponse(
    $chart->ReceiveData(json_encode($request, JSON_THROW_ON_ERROR)),
    \eCharts\EChartsDataProtocol::OPERATION_IPSVIEW_STATE
);
assertGatewayGauge($response['Payload']['State']['visuToolkit'] === $read($page()), 'A reconnect restores the current IPSView colors.');
$GLOBALS['symconTestInstances'][9002]['InstanceStatus'] = IS_INACTIVE;
$chart->MessageSink(time(), 9002, IM_CHANGESTATUS, []);
assertGatewayGauge($read($page()) === [] && $read($tile())['info'] === '#FF1111', 'A lost source restores only the affected output.');
$chart->SetTestProperty('VisuToolkitColorSource', 0);
$chart->SetTestProperty('IPSViewVisuToolkitColorSource', 0);
$chart->ApplyChanges();
assertGatewayGauge($read($tile()) === null && $read($page()) === null, 'Disabling the sources removes the optional layer.');
assertGatewayGauge($chart->GetTestProperties()['PointerColor'] === 0x332211 && $chart->GetTestReferences() === [4711], 'Preserve local settings and source references.');
$original = \eCharts\EChartsAsset::ThemePreviewPalette('auto');
$linked = \eCharts\EChartsAsset::ThemePreviewPalette('auto', ['blue' => '#112233', 'info' => '#887766']);
assertGatewayGauge($linked['accent'] === '#887766' && $linked['seriesColors'][0] === '#112233' && $linked['seriesColors'][1] === $original['seriesColors'][1], 'A partial palette preserves other preview colors.');
echo "Visu Toolkit chart sources, inheritance, live updates and fallback verified.\n";

$GLOBALS['testChartPalettes'][9001]['palette'] += ['yellow' => '#AAB011'];
$GLOBALS['testChartPalettes'][9001]['palette']['red'] = '#A10102';
$GLOBALS['testChartPalettes'][9001]['roles']['neutral'] = '#A2A3A4';
$expectedColors = $GLOBALS['testChartPalettes'][9001]['palette'] + $GLOBALS['testChartPalettes'][9001]['roles'];
$gradient = ['LowColor' => 'red', 'MiddleColor' => 'yellow', 'HighColor' => 'green'];
$expectedDefaults = [
    'EChartsBarCategory'   => $gradient,
    'EChartsPictorialBar'  => $gradient,
    'EChartsCalendar'      => ['LowColor' => 'blue', 'HighColor' => 'red'],
    'EChartsCandlestick'   => ['RiseColor' => 'ok', 'FallColor' => 'error'],
    'EChartsCalendarPie'   => ['UnknownColor' => 'neutral'],
    'EChartsStateTimeline' => ['UnknownColor' => 'neutral'],
    'EChartsGraphZ2M'      => ['LqiLowColor' => 'error', 'LqiMidColor' => 'warning', 'LqiHighColor' => 'ok']
];
$families = 0;
foreach (glob(dirname(__DIR__) . '/ECharts*/visualization/index.html') as $template) {
    $directory = dirname($template, 2);
    require_once $directory . '/module.php';
    $family = basename($directory);
    $instance = new $family();
    $instance->Create();
    $settings = $instance->GetTestProperties();
    assertGatewayGauge($settings['VisuToolkitColorSource'] === -1 && $settings['IPSViewVisuToolkitColorSource'] === -1, "$family preserves existing installations.");
    assertGatewayGauge(!$settings['TileAutoSelectionContrast'] && !$settings['IPSViewAutoSelectionContrast'], "$family defaults to unchanged text.");
    $instance->SetTestProperty('VisuToolkitColorSource', 9001);
    $instance->SetTestProperty('EnableIPSView', true);
    $instance->SetTestProperty('IPSViewUseTileDesign', true);
    $instance->ApplyChanges();
    $fields = json_decode($instance->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR)['elements'];
    VisuToolkitCheck::form($fields, 9001, true, true);
    foreach (['VisuToolkitDesignSelection', 'IPSViewVisuToolkitDesignSelection'] as $name) {
        $selector = findGaugeFormElement($fields, $name);
        assertGatewayGauge(in_array([9001, true], array_map(static fn (array $option): array => array_column($option['value'], 'value'), $selector['options']), true), "$family offers $name.");
    }
    $expected = [];
    foreach ($expectedDefaults[$family] ?? [] as $field => $role) {
        $default = $settings[$field];
        assertGatewayGauge($settings['IPSView' . $field] === $default, "$family $field uses the same legacy default.");
        $expected[lcfirst($field)] = [sprintf('#%06X', $default), $role];
        $preview = new ReflectionMethod($instance, 'BarPreviewValue');
        foreach ([false, true] as $ipsView) {
            $value = $preview->invoke($instance, [], $field, 'integer', $ipsView);
            assertGatewayGauge(sprintf('#%06X', $value) === $expectedColors[$role], "$family $field preview follows $role.");
            assertGatewayGauge($preview->invoke($instance, [$field => 0], $field, 'integer', $ipsView) === 0, 'Explicit black must survive inheritance.');
        }
        $draft = ['IPSViewUseTileDesign' => false, 'IPSView' . $field => 0x112233];
        assertGatewayGauge($preview->invoke($instance, $draft, $field, 'integer', true) === 0x112233, 'Keep independent draft colors.');
        assertGatewayGauge($preview->invoke($instance, ['IPSViewUseTileDesign' => false], $field, 'integer', true) === $default, 'Unlinked IPSView retains its default.');
        assertGatewayGauge($instance->GetTestProperties()[$field] === $default, 'Palette changes must never rewrite the saved field.');
    }
    foreach ([$instance->GetVisualizationTile(), $instance->GetIPSViewHTML()] as $html) {
        preg_match('/window\.SYMC_VISUALIZATION = (.*?);<\/script>/s', $html, $matches);
        $options = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['options'];
        assertGatewayGauge(($options['visuToolkitDefaults'] ?? []) == $expected, "$family maps only the expected fixed defaults.");
        assertGatewayGauge($read($html)['blue'] === '#4488DD' && str_contains($html, 'window.SYMC_ECHARTS_TOOLKIT = function'), "$family includes the selected source and renderer.");
    }
    $GLOBALS['testChartPalettes'][9001]['design'] = $testDesign;
    $instance->SetTestProperty('VisuToolkitUseDesign', true);
    $instance->SetTestProperty('TileAutoSelectionContrast', true);
    $instance->ApplyChanges();
    foreach ([$instance->GetVisualizationTile(), $instance->GetIPSViewHTML()] as $html) {
        $colors = $read($html);
        assertGatewayGauge($colors['--visu-toolkit-design-accent'] === '#00CDAB' && $colors['--visu-toolkit-on-accent'] === '#000000', "$family inherits the design accent and corrected contrast.");
    }
    unset($GLOBALS['testChartPalettes'][9001]['design']);
    $families++;
}
assertGatewayGauge($families === 30, 'Verify every regular chart family.');
echo "All $families chart families offer both selectors and inherit the selected palette.\n";

require __DIR__ . '/bar_category_normalization.php';
