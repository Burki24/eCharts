<?php

declare(strict_types=1);

use eCharts\EChartsSvgPatterns;

$patternTimestamp = 1792404000;
$patternSources = [];
foreach ([85771 => 'PV generation', 85772 => 'Consumption', 85773 => 'Grid'] as $id => $label) {
    $value = ($id - 85770) * 2.5;
    $GLOBALS['symconTestVariables'][$id] = ['VariableType' => 2, 'VariableUpdated' => $patternTimestamp,
        'Value'                                            => $value, 'Name' => $label];
    $points = [];
    for ($hour = 1; $hour <= 12; ++$hour) {
        $points[] = ['TimeStamp' => $patternTimestamp - $hour * 3600, 'Value' => $value + sin($hour) * 1.8, 'Duration' => 3600];
    }
    $GLOBALS['symconTestArchiveVariables'][$id] = ['AggregationType' => 0, 'LoggedValues' => $points, 'AggregatedValues' => []];
    $patternSources[] = ['VariableID' => $id, 'Label' => $label, 'UseVariablePresentation' => false,
        'Unit'                        => 'kW', 'Decimals' => 1, 'Color' => 0x5979A0];
}
$patternIDs = ['hatch', 'dots', 'stripes'];
$patternAssets = [];
foreach ($patternIDs as $preset) {
    $patternAssets[$preset] = EChartsSvgPatterns::Import($preset, '')['dataUri'];
}
assertGatewayGauge(count(array_unique($patternAssets)) === 3, 'The preset shapes must provide three distinct SVG tiles.');
$readPatternBootstrap = static function (string $html): array
{
    assertGatewayGauge(
        strlen($html) < SYMCON_OUTPUT_BUFFER_LIMIT
        && preg_match('/window\.SYMC_VISUALIZATION = ([^\r\n]+);<\/script>/', $html, $matches) === 1,
        'Each patterned chart must fit the native document output limit.'
    );
    return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
};
$decodePatternPreview = static fn (string $image): string => base64_decode(explode(',', $image, 2)[1], true);
$fillPatternPages = [];
foreach ([new EChartsBarCategory(), new TestableEChartsBarHistory()] as $chart) {
    $history = $chart instanceof EChartsBarHistory;
    $chart->Create();
    $chart->SetTestProperty('Title', 'Power');
    $chart->SetTestProperty('EnableIPSView', true);
    if ($history) {
        $chart->SetTestCurrentTimestamp($patternTimestamp);
        $chart->SetTestProperty('DataMode', 'raw');
        $chart->SetTestProperty('Range', '24h');
    }
    $rows = $patternSources;
    $rows[1]['BarSVGPattern'] = 'dots';
    $values = ['Sources'     => $rows, 'IPSViewUseTileDesign' => false,
        'BarFillMode'        => 'svg', 'BarSVGPreset' => 'hatch', 'BarSVG' => 'Retained upload',
        'IPSViewBarFillMode' => 'svg', 'IPSViewBarSVGPreset' => 'stripes', 'IPSViewBarSVG' => 'Retained upload'];
    $chart->UpdateBarPreviewFromForm(json_encode($values, JSON_THROW_ON_ERROR));
    foreach (array_slice($chart->GetTestFormUpdates(), -2) as $update) {
        $svg = $decodePatternPreview($update['Value']);
        $preset = $update['Field'] === 'BarPreview' ? 'hatch' : 'stripes';
        assertGatewayGauge(str_contains($svg, $patternAssets[$preset]) && str_contains($svg, $patternAssets['dots'])
            && stripos($svg, '#5979A0') !== false, 'Bar previews must include the channel motif, source override and source color.');
    }
    foreach ($values as $name => $value) {
        $chart->SetTestProperty($name, $name === 'Sources' ? json_encode($value, JSON_THROW_ON_ERROR) : $value);
    }
    $chart->ApplyChanges();
    assertGatewayGauge($chart->GetTestStatus() === IS_ACTIVE, 'Built-in patterns must validate without reading the uploaded file.');
    $form = json_decode($chart->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    foreach (['BarSVGPreset', 'IPSViewBarSVGPreset'] as $field) {
        $select = findGaugeFormElement($form['elements'], $field);
        assertGatewayGauge(
            array_column($select['options'] ?? [], 'value') === ['custom', ...$patternIDs]
            && str_contains($select['onChange'] ?? '', 'UpdateBarPreviewFromForm'),
            'Both designers must expose the same choices and refresh their draft preview.'
        );
    }
    $list = findGaugeFormElement($form['elements'], 'Sources');
    assertGatewayGauge(
        findGaugeFormElement($list['form'], 'BarSVGPattern') !== null
        && in_array('BarSVGPattern', array_column($list['columns'], 'name'), true),
        'Each bar source must store its own optional motif.'
    );
    $name = $history ? 'BarHistory' : 'BarCategory';
    $fillPatternPages[$name] = [$chart->GetVisualizationTile(), $chart->GetIPSViewHTML()];
    foreach ($fillPatternPages[$name] as $index => $html) {
        $state = $readPatternBootstrap($html)['state'];
        assertGatewayGauge(($state['status'] ?? '') === 'ready', $name . ' output ' . $index . ' must be ready: ' . json_encode($state));
        $model = $state['chart'];
        $source = $model[$history ? 'series' : 'items'][1];
        $style = $model['bar']['style'];
        $preset = $index === 0 ? 'hatch' : 'stripes';
        assertGatewayGauge($source['barPattern'] === 'dots' && $style['barPatternImage'] === $patternAssets[$preset]
            && $style['barPatternPresets']['dots'] === $patternAssets['dots'], 'Live output must match the effective designer and its source override.');
    }
    $chart->SetTestProperty('IPSViewUseTileDesign', true);
    assertGatewayGauge(
        $readPatternBootstrap($chart->GetIPSViewHTML())['state']['chart']['bar']['style']['barPatternPreset'] === 'hatch',
        'The inherited IPSView design must use the tile motif.'
    );
    $chart->SetTestProperty('BarFillMode', 'solid');
    assertGatewayGauge(
        !isset($readPatternBootstrap($chart->GetVisualizationTile())['state']['chart']['bar']['style']['barPatternImage']),
        'A dormant source motif must not activate SVG filling.'
    );
}

$series = new TestableEChartsTimeSeries();
$series->Create();
$series->SetTestCurrentTimestamp($patternTimestamp);
$series->SetTestProperty('DataMode', 'raw');
$series->SetTestProperty('Range', '24h');
$series->SetTestProperty('Title', 'Power areas');
$series->SetTestProperty('EnableIPSView', true);
$rows = [];
foreach ($patternSources as $index => $source) {
    $rows[] = $source + ['Style' => 'area', 'UseIndividualDesign' => true, 'SeriesAreaFillMode' => 'svg',
        'SeriesAreaSVGPreset'    => $patternIDs[$index], 'SeriesAreaSVG' => 'Retained upload'];
}
$draft = json_encode(['Sources' => $rows, 'IPSViewUseTileDesign' => false], JSON_THROW_ON_ERROR);
$series->UpdateTimeSeriesPreviewFromForm($draft);
foreach (array_slice($series->GetTestFormUpdates(), -2) as $update) {
    $svg = $decodePatternPreview($update['Value']);
    foreach ($patternAssets as $image) {
        assertGatewayGauge(str_contains($svg, $image), 'Every individually chosen area motif must reach the draft preview.');
    }
}
$series->SetTestProperty('Sources', json_encode($rows, JSON_THROW_ON_ERROR));
$series->ApplyChanges();
assertGatewayGauge($series->GetTestStatus() === IS_ACTIVE, 'All three area motifs must validate on the normal entry point.');
$form = json_decode($series->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$list = findGaugeFormElement($form['elements'], 'Sources');
$select = findGaugeFormElement($list['form'], 'SeriesAreaSVGPreset');
assertGatewayGauge(array_column($select['options'] ?? [], 'value') === ['custom', ...$patternIDs]
    && in_array('SeriesAreaSVGPreset', array_column($list['columns'], 'name'), true), 'Time Series must persist the motif per source.');
$fillPatternPages['TimeSeries'] = [$series->GetVisualizationTile(), $series->GetIPSViewHTML()];
foreach ($fillPatternPages['TimeSeries'] as $html) {
    $model = $readPatternBootstrap($html)['state']['chart'];
    foreach ($model['series'] as $index => $item) {
        assertGatewayGauge($item['design']['areaPatternImage'] === $patternAssets[$patternIDs[$index]], 'The area renderer must receive the same artwork as its preview.');
    }
}

$large = new EChartsBarCategory();
$large->Create();
$rows = [];
for ($i = 0; $i < 100; ++$i) {
    $id = 85800 + $i;
    $label = 'Category ' . $i . ' ' . str_repeat('Metadaten ', 19);
    $GLOBALS['symconTestVariables'][$id] = ['VariableType' => 2, 'VariableUpdated' => $patternTimestamp, 'Value' => (float) $i, 'Name' => $label];
    $rows[] = ['VariableID' => $id, 'Category' => $label, 'Series' => $label, 'BarSVGPattern' => $patternIDs[$i % 3]];
}
$large->SetTestProperty('Sources', json_encode($rows, JSON_THROW_ON_ERROR));
$large->SetTestProperty('BarFillMode', 'svg');
$large->SetTestProperty('BarSVG', '<svg viewBox="0 0 10 10">' . str_repeat('<path d="' . str_repeat('M0 0L10 10 ', 5940) . '"/>', 4) . '</svg>');
$large->ApplyChanges();
$largePage = $large->GetVisualizationTile();
$packed = $readPatternBootstrap($largePage);
$compressed = $packed['options']['compressedStateGzipBase64'] ?? '';
assertGatewayGauge($packed['state'] === null && $compressed !== '', 'A large Category Bar must use the existing compressed startup format.');
$largeState = json_decode(gzdecode(base64_decode($compressed, true)), true, 512, JSON_THROW_ON_ERROR);
assertGatewayGauge(
    count($largeState['chart']['items']) === 100
    && $largeState['chart']['items'][99]['category'] === trim($rows[99]['Category'])
    && $largeState['chart']['items'][99]['barPattern'] === 'hatch',
    'Compressed startup must preserve the complete source list and SVG settings.'
);
$fillPatternPages['BarCategoryLarge'] = [$largePage];

echo "SVG fill presets, per-source overrides, previews, both outputs and bounded startup verified.\n";
