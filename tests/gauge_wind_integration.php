<?php

declare(strict_types=1);

use eCharts\EChartsAsset;
use eCharts\EChartsSvgImage;

$wind = new EChartsGaugeWind();
$wind->InstanceID = 64872;
$wind->Create();
$wind->ApplyChanges();
assertGatewayGauge($wind->GetTestStatus() === 201, 'A wind compass needs a numeric bearing.');
$directionID = 8410;
$speedID = 8411;
$GLOBALS['symconTestVariables'][$directionID] = [
    'VariableType' => 2, 'VariableUpdated' => 1780000040, 'Value' => -45.5, 'Name' => 'Direction'
];
$GLOBALS['symconTestVariables'][$speedID] = [
    'VariableType' => 2, 'VariableUpdated' => 1780000060, 'Value' => 12.75, 'Name' => 'Speed'
];
$wind->SetTestProperty('DirectionVariableID', $directionID);
$wind->SetTestProperty('SpeedVariableID', $speedID);
$wind->SetTestProperty('SpeedUnit', 'm/s');
$wind->SetTestProperty('SpeedDecimals', 3);
$wind->SetTestProperty('EnableIPSView', true);
$wind->SetTestProperty('IPSViewUseTileDesign', false);
$wind->SetTestProperty('IPSViewShowRotor', true);
$wind->SetTestProperty('IPSViewRotateCompass', true);
$wind->SetTestProperty('IPSViewPointerColor', 0xABCDEF);
$wind->ApplyChanges();

$readState = static function () use ($wind): array
{
    $updates = $wind->GetTestVisualizationUpdates();
    return json_decode(end($updates), true, 512, JSON_THROW_ON_ERROR);
};
$chart = json_decode($wind->GetWindData(), true, 512, JSON_THROW_ON_ERROR);
assertGatewayGauge(
    $wind->GetTestVisualizationType() === 1 && $wind->GetTestStatus() === IS_ACTIVE
    && $wind->GetTestReferences() === [$directionID, $speedID]
    && $chart['direction'] === 314.5 && $chart['speed'] === 12.75 && $chart['speedUnit'] === 'm/s'
    && $chart['speedDecimals'] === 3 && $chart['directionTimestamp'] === 1780000040
    && $chart['speedTimestamp'] === 1780000060 && $chart['labels'] === ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'],
    'Both current.read results must retain original precision, unit and timestamps while direction wraps to [0,360).'
);

$tile = $wind->GetVisualizationTile();
$ipsView = $wind->GetTestVariableValue('IPSViewWind');
foreach ([[$tile, false], [$ipsView, true]] as [$html, $independent]) {
    assertGatewayGauge(
        is_string($html) && strlen($html) <= SYMCON_OUTPUT_BUFFER_LIMIT
        && preg_match('/window\.SYMC_VISUALIZATION = (.+?);<\/script>/s', $html, $matches) === 1,
        'Both gauge wind pages must supply a bounded native ECharts bootstrap.'
    );
    $bootstrap = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    $shown = $bootstrap['state']['chart'];
    assertGatewayGauge(
        $shown['direction'] === 314.5 && $shown['style']['showRotor'] === $independent
        && $shown['style']['rotateCompass'] === $independent
        && $shown['style']['rotorPosition'] === 'inside' && $shown['style']['rotorImage'] === ''
        && $shown['style']['twoTonePointer'] === false
        && $shown['style']['pointerColorTransition'] === 'hard'
        && !isset($shown['style']['pointerImage'])
        && strtoupper($shown['style']['pointerColor']) === ($independent ? '#ABCDEF' : '')
        && ($independent ? str_contains($html, EChartsAsset::RendererScript('gauge', true)) : str_contains($html, EChartsAsset::JavaScript())),
        'Tile and IPSView must use the dedicated wind chart and their effective design with the shipped Gauge runtime.'
    );
}
$form = json_decode($wind->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
foreach (['', 'IPSView'] as $prefix) {
    $rotor = findGaugeFormElement($form['elements'], $prefix . 'RotorShape');
    $rotorFile = findGaugeFormElement($form['elements'], $prefix . 'RotorSvg');
    assertGatewayGauge(
        ($rotor['type'] ?? '') === 'Select'
        && array_column($rotor['options'], 'value') === ['leaf', 'three-blade', 'custom']
        && str_contains($rotor['onChange'], 'ECWI_UpdateBarPreviewFromForm')
        && ($rotorFile['type'] ?? '') === 'SelectFile' && $rotorFile['extensions'] === '.svg'
        && str_contains($rotorFile['onChange'], 'ECWI_UpdateBarPreviewFromForm'),
        'Each designer must offer the three-blade motif and a custom rotor SVG with live preview.'
    );
    $shape = findGaugeFormElement($form['elements'], $prefix . 'PointerShape');
    assertGatewayGauge(
        ($shape['type'] ?? '') === 'Select'
        && array_column($shape['options'], 'value') === ['flat', 'faceted']
        && str_contains($shape['onChange'], 'ECWI_UpdateBarPreviewFromForm'),
        'Each designer must offer the faceted needle and update its live draft.'
    );
    foreach (['RotorPosition' => 'Select', 'RotorColor' => 'SelectColor', 'TwoTonePointer' => 'CheckBox',
        'PointerTailColor'    => 'SelectColor', 'PointerColorTransition' => 'Select'] as $field => $type) {
        $element = findGaugeFormElement($form['elements'], $prefix . $field);
        assertGatewayGauge(
            ($element['type'] ?? '') === $type && str_contains($element['onChange'], 'ECWI_UpdateBarPreviewFromForm'),
            'Both designers must expose the new rotor and pointer options in the live draft.'
        );
    }
}
foreach (['RotateCompass', 'IPSViewRotateCompass'] as $name) {
    assertGatewayGauge(
        findGaugeFormElement($form['elements'], $name)['type'] === 'CheckBox',
        'Both compass designers must offer the rotating wind rose.'
    );
}
foreach (['BarPreview', 'IPSViewBarPreview'] as $name) {
    assertGatewayGauge(
        str_starts_with(findGaugeFormElement($form['elements'], $name)['image'] ?? '', 'data:image/svg+xml'),
        'Wind designers must offer two SVG previews.'
    );
}
$wind->UpdateBarPreviewFromForm(json_encode(['Title' => 'Draft only', 'SpeedDecimals' => 25, 'IPSViewUseTileDesign' => true], JSON_THROW_ON_ERROR));
$previewURI = $wind->GetTestFormUpdates()[0]['Value'];
$previewSVG = base64_decode(substr($previewURI, strpos($previewURI, ',') + 1), true);
assertGatewayGauge(array_column($wind->GetTestFormUpdates(), 'Field') === ['BarPreview', 'IPSViewBarPreview']
    && is_string($previewSVG) && preg_match('/12[,.]750000 m\/s/', $previewSVG) === 1
    && $wind->GetTestProperties()['Title'] === '', 'Wind preview edits affect both draft images only and respect precision bounds.');
$GLOBALS['symconTestVariables'][$directionID]['Value'] = 135;
$wind->UpdateBarPreviewFromForm(json_encode(['RotateCompass' => true, 'IPSViewUseTileDesign' => false,
    'IPSViewRotateCompass'                                   => false], JSON_THROW_ON_ERROR));
foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
    $rotate = $update['Field'] === 'BarPreview';
    $image = $update['Value'];
    $svg = new DOMDocument();
    $svg->loadXML(base64_decode(substr($image, strpos($image, ',') + 1), true));
    $xpath = new DOMXPath($svg);
    $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
    $pointer = $xpath->query('//s:path[starts-with(@d, "M0 -66")]')->item(0);
    $southEast = $xpath->query('//s:text[text()="SE"]')->item(0);
    assertGatewayGauge(
        $pointer->getAttribute('transform') === ($rotate ? 'rotate(0)' : 'rotate(135)')
        && ($rotate ? ((float) $southEast->getAttribute('x') === 0.0 && (float) $southEast->getAttribute('y') < 0)
            : ((float) $southEast->getAttribute('x') > 0 && (float) $southEast->getAttribute('y') > 0)),
        'At 135 degrees the rotating preview must place SE under the fixed pointer while the standard preview shows SE at bottom right.'
    );
}
$windDraft = [
    'ShowRotor'           => true, 'RotorPosition' => 'right', 'TwoTonePointer' => true,
    'PointerColor'        => 0xC83038, 'PointerTailColor' => 0x236BC7, 'RotateCompass' => false,
    'IPSViewShowRotor'    => true, 'IPSViewRotorPosition' => 'left', 'IPSViewTwoTonePointer' => true,
    'IPSViewPointerColor' => 0x6E193F, 'IPSViewPointerTailColor' => 0x18A1C9, 'IPSViewRotateCompass' => true
];
$wind->UpdateBarPreviewFromForm(json_encode($windDraft, JSON_THROW_ON_ERROR));
foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
    $independent = $update['Field'] === 'IPSViewBarPreview';
    $svg = new DOMDocument();
    $svg->loadXML(base64_decode(explode(',', $update['Value'], 2)[1], true));
    $xpath = new DOMXPath($svg);
    $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
    $tip = $xpath->query('//s:path[@id="wind-pointer-tip"]')->item(0);
    $tail = $xpath->query('//s:path[@id="wind-pointer-tail"]')->item(0);
    $rotor = $xpath->query('//s:path[@id="wind-rotor"]')->item(0);
    $reading = $xpath->query('//s:text[@id="wind-rotor-speed"]')->item(0);
    assertGatewayGauge(
        $tip !== null && $tail !== null && $rotor !== null && $reading !== null
        && strtoupper($tip->getAttribute('fill')) === ($independent ? '#6E193F' : '#C83038')
        && strtoupper($tail->getAttribute('fill')) === ($independent ? '#18A1C9' : '#236BC7')
        && $tip->getAttribute('transform') === ($independent ? 'rotate(0)' : 'rotate(135)')
        && $tail->getAttribute('transform') === $tip->getAttribute('transform')
        && preg_match('/translate\(([\d.]+) ([\d.]+)\)/', $rotor->getAttribute('transform'), $rotorPosition) === 1
        && (float) $reading->getAttribute('x') === (float) $rotorPosition[1]
        && ((float) $rotorPosition[1] < 160) === $independent
        && (float) $reading->getAttribute('y') > (float) $rotorPosition[2]
        && preg_match('/^12[,.]750 m\/s$/', $reading->textContent) === 1,
        'Each draft must independently position the rotor and speed and rotate both colored ends of the needle together.'
    );
}
$windDraft['PointerColorTransition'] = 'smooth';
$windDraft['IPSViewPointerColorTransition'] = 'hard';
$wind->UpdateBarPreviewFromForm(json_encode($windDraft, JSON_THROW_ON_ERROR));
foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
    $smooth = $update['Field'] === 'BarPreview';
    $svg = new DOMDocument();
    $svg->loadXML(base64_decode(explode(',', $update['Value'], 2)[1], true));
    $xpath = new DOMXPath($svg);
    $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
    $tip = $xpath->query('//s:path[@id="wind-pointer-tip"]')->item(0);
    $stops = $xpath->query('//s:linearGradient[@id="wind-needle-gradient"]/s:stop');
    assertGatewayGauge(
        $smooth
        ? $stops->length === 2 && $tip->getAttribute('fill') === 'url(#wind-needle-gradient)'
            && $stops->item(0)->getAttribute('offset') === '0' && strtoupper($stops->item(0)->getAttribute('stop-color')) === '#C83038'
            && $stops->item(1)->getAttribute('offset') === '1' && strtoupper($stops->item(1)->getAttribute('stop-color')) === '#236BC7'
        : $stops->length === 0 && strtoupper($tip->getAttribute('fill')) === '#6E193F',
        'Each preview must render its own hard split or smooth gradient with the selected endpoint colors.'
    );
}
$windDraft['PointerShape'] = 'faceted';
$windDraft['IPSViewPointerShape'] = 'faceted';
$windDraft['TwoTonePointer'] = false;
$windDraft['IPSViewTwoTonePointer'] = false;
$wind->UpdateBarPreviewFromForm(json_encode($windDraft, JSON_THROW_ON_ERROR));
$needlePreviews = [];
foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
    $independent = $update['Field'] === 'IPSViewBarPreview';
    $svg = new DOMDocument();
    $svg->loadXML(base64_decode(explode(',', $update['Value'], 2)[1], true));
    $xpath = new DOMXPath($svg);
    $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
    $needle = $xpath->query('//s:image[@id="wind-pointer-image"]')->item(0);
    assertGatewayGauge(
        $needle !== null && $needle->getAttribute('transform') === ($independent ? 'rotate(0)' : 'rotate(135)')
        && (float) $needle->getAttribute('x') * -2 === (float) $needle->getAttribute('width')
        && (float) $needle->getAttribute('y') * -2 === (float) $needle->getAttribute('height'),
        'The preview must center the faceted needle around the same pivot as the flat design.'
    );
    $uri = $needle->getAttribute('href');
    $needlePreviews[$update['Field']] = $uri;
    $artwork = new DOMDocument();
    $artwork->loadXML(base64_decode(explode(',', $uri, 2)[1], true));
    $art = new DOMXPath($artwork);
    $art->registerNamespace('s', 'http://www.w3.org/2000/svg');
    $stops = $art->query('//s:linearGradient/s:stop');
    assertGatewayGauge(
        $stops->length === ($independent ? 4 : 2)
        && $stops->item(0)->getAttribute('stop-color') === ($independent ? '#6E193F' : '#C83038')
        && $stops->item($stops->length - 1)->getAttribute('stop-color') === ($independent ? '#18A1C9' : '#236BC7')
        && $art->query('//s:g[@filter]/s:path[@fill="#FFFFFF"]')->length === 1
        && $art->query('//s:g[@filter]/s:path[@fill="#101315"]')->length === 1
        && $art->query('//s:filter/s:feDropShadow')->length === 1,
        'Both configured endpoint colors, facets and the shadow must reach the preview artwork.'
    );
}
$originalWindProperties = $wind->GetTestProperties();
assertGatewayGauge(
    $originalWindProperties['RotorPosition'] === 'inside' && !$originalWindProperties['TwoTonePointer']
    && $originalWindProperties['PointerShape'] === 'flat' && $originalWindProperties['IPSViewPointerShape'] === 'flat',
    'Draft updates must leave the saved design values unchanged.'
);
$rotorFile = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 40">'
    . '<path fill="#CC7722" d="M5 10H40V30H5Z"/><circle fill="#245ACA" fill-opacity=".5" cx="55" cy="20" r="13"/></svg>';
$windDraft += [
    'RotorShape'        => 'three-blade', 'RotorColor' => 0xAD510D,
    'IPSViewRotorShape' => 'custom', 'IPSViewRotorSvg' => base64_encode($rotorFile)
];
$rotorPreviews = [];
foreach ([-1, 0xC34912] as $tint) {
    $windDraft['IPSViewRotorColor'] = $tint;
    $wind->UpdateBarPreviewFromForm(json_encode($windDraft, JSON_THROW_ON_ERROR));
    foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
        $independent = $update['Field'] === 'IPSViewBarPreview';
        $svg = new DOMDocument();
        $svg->loadXML(base64_decode(explode(',', $update['Value'], 2)[1], true));
        $xpath = new DOMXPath($svg);
        $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
        $image = $xpath->query('//s:image[@id="wind-rotor"]')->item(0);
        assertGatewayGauge($image !== null, 'Each rotor artwork must reach its own draft preview.');
        $rotorPreviews[$update['Field']] = $image->getAttribute('href');
        $artwork = base64_decode(explode(',', $image->getAttribute('href'), 2)[1], true);
        if ($independent) {
            assertGatewayGauge(
                str_contains($artwork, 'fill="#CC7722"') && str_contains($artwork, 'fill-opacity=".5"')
                && str_contains($artwork, 'viewBox="0 0 80 40"') && str_contains($artwork, 'preserveAspectRatio="xMidYMid meet"')
                && ($tint === -1 ? !str_contains($artwork, '<filter')
                    : stripos($artwork, 'flood-color="#C34912"') !== false && str_contains($artwork, 'in2="SourceAlpha"')),
                'Custom rotors must retain their shape and transparency, with optional tint.'
            );
        } else {
            assertGatewayGauge(
                substr_count($artwork, '<path ') === 3 && str_contains($artwork, 'rotate(120)')
                && str_contains($artwork, 'rotate(240)') && stripos($artwork, 'fill="#AD510D"') !== false,
                'The three-blade artwork must use three balanced blades and the configured color.'
            );
        }
    }
}
foreach ($windDraft as $name => $value) {
    $wind->SetTestProperty($name, $value);
}
assertGatewayGauge(
    str_contains($wind->GetVisualizationTile(), $needlePreviews['BarPreview'])
    && json_decode($wind->GetWindData(), true, 512, JSON_THROW_ON_ERROR)['style']['rotorImage'] === $rotorPreviews['BarPreview'],
    'The tile must use the same needle and rotor artwork as its preview.'
);
foreach ([false, true] as $inherit) {
    $wind->SetTestProperty('IPSViewUseTileDesign', $inherit);
    assertGatewayGauge(
        preg_match('/window\.SYMC_VISUALIZATION = (.+?);<\/script>/s', $wind->GetIPSViewHTML(), $matches) === 1,
        'The IPSView runtime must receive the effective wind design.'
    );
    $style = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['state']['chart']['style'];
    assertGatewayGauge(
        $style['rotorPosition'] === ($inherit ? 'right' : 'left') && !$style['twoTonePointer']
        && $style['pointerColorTransition'] === ($inherit ? 'smooth' : 'hard')
        && strtoupper($style['pointerTailColor']) === ($inherit ? '#236BC7' : '#18A1C9')
        && $style['pointerImage']['dataUri'] === $needlePreviews[$inherit ? 'BarPreview' : 'IPSViewBarPreview']
        && $style['rotorImage'] === $rotorPreviews[$inherit ? 'BarPreview' : 'IPSViewBarPreview'],
        'IPSView must use the artwork from the independent or inherited designer.'
    );
}
foreach ([...array_keys($windDraft), 'IPSViewUseTileDesign'] as $name) {
    $wind->SetTestProperty($name, $originalWindProperties[$name]);
}
assertTransientRetry($wind, 'Wind Gauge');

foreach ([[360, 0], [725, 5], [-360, 0], [-1e-16, 0]] as [$input, $expected]) {
    $GLOBALS['symconTestVariables'][$directionID]['Value'] = $input;
    $wind->MessageSink(time(), $directionID, VM_UPDATE, []);
    assertGatewayGauge(
        $readState()['chart']['direction'] === $expected && $wind->GetTestVariableValue('IPSViewWind') === $ipsView,
        'VM_UPDATE must wrap the current bearing and push data without rewriting IPSView WebContent.'
    );
}
$GLOBALS['symconTestVariables'][$speedID]['Value'] = -0.25;
$wind->MessageSink(time(), $speedID, VM_UPDATE, []);
assertGatewayGauge($wind->GetTestStatus() === 205 && $readState()['error'] === 'Wind speed must be non-negative.'
    && $wind->GetTestTimerInterval('TransientRetry') === 0, 'A negative measurement must not appear as calm or request retries.');
$GLOBALS['symconTestVariables'][$speedID]['Value'] = 0;
$wind->MessageSink(time(), $speedID, VM_UPDATE, []);
assertGatewayGauge(
    $wind->GetTestStatus() === IS_ACTIVE && $readState()['chart']['speed'] === 0,
    'A measured zero is calm with its correct displayed value.'
);

$wind->SetTestProperty('SpeedVariableID', 0);
$wind->ApplyChanges();
assertGatewayGauge(
    $wind->GetTestReferences() === [$directionID]
    && !in_array(['SenderID' => $speedID, 'Message' => VM_UPDATE], $wind->GetTestMessages(), true)
    && $readState()['chart']['speed'] === null && $readState()['chart']['speedTimestamp'] === null,
    'Clearing speed must remove its subscription and report unavailable instead of inventing calm.'
);
$wind->ReloadTestModule();
$wind->MessageSink(time(), 0, IPS_KERNELSTARTED, []);
assertGatewayGauge(
    $wind->GetTestStatus() === IS_ACTIVE
    && in_array(['SenderID' => $directionID, 'Message' => VM_UPDATE], $wind->GetTestMessages(), true),
    'The wind gauge must reinitialize on kernel startup with the selected sources.'
);
foreach ([$directionID, 4712, -1, 789123] as $invalidSpeed) {
    $wind->SetTestProperty('SpeedVariableID', $invalidSpeed);
    $wind->ApplyChanges();
    assertGatewayGauge(
        $wind->GetTestStatus() === 201 && $readState()['chart'] === null,
        'Duplicate, nonnumeric, negative and missing speed IDs are invalid.'
    );
}
$wind->SetTestProperty('SpeedVariableID', 0);
$wind->SetTestProperty('SpeedDecimals', 7);
$wind->ApplyChanges();
assertGatewayGauge($wind->GetTestStatus() === 202, 'Wind formatting bounds are enforced.');
$wind->SetTestProperty('SpeedDecimals', 2);
foreach (['CompassSvg', 'IPSViewCompassSvg'] as $name) {
    $upload = findGaugeFormElement($form['elements'], $name);
    assertGatewayGauge(
        ($upload['type'] ?? '') === 'SelectFile' && $upload['extensions'] === '.svg'
        && str_contains($upload['onChange'], 'ECWI_UpdateBarPreviewFromForm'),
        'Both wind designers must wire SVG file selection into the live form preview.'
    );
}
$tileFile = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><circle cx="10" cy="10" r="9" fill="#175395"/></svg>');
$ipsFile = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><circle cx="10" cy="10" r="9" fill="#D15624"/></svg>');
$readPageImage = static function (string $html): string
{
    assertGatewayGauge(
        strlen($html) <= SYMCON_OUTPUT_BUFFER_LIMIT
        && preg_match('/window\.SYMC_VISUALIZATION = (.+?);<\/script>/s', $html, $matches) === 1,
        'A custom wind rose must fit the visualization bootstrap.'
    );
    $model = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['state'];
    assertGatewayGauge($model['status'] === 'ready', 'Both pages must load a valid custom wind rose.');
    return $model['chart']['style']['compassImage'];
};
$wind->UpdateBarPreviewFromForm(json_encode([
    'CompassSvg' => $tileFile, 'IPSViewCompassSvg' => $ipsFile, 'IPSViewUseTileDesign' => false
], JSON_THROW_ON_ERROR));
$draftImages = array_column(array_slice($wind->GetTestFormUpdates(), -2), 'Value', 'Field');
assertGatewayGauge(
    $wind->GetTestProperties()['CompassSvg'] === '' && $wind->GetTestProperties()['IPSViewCompassSvg'] === '',
    'Selecting wind roses must only stage draft previews before Apply.'
);
$wind->SetTestProperty('CompassSvg', $tileFile);
$wind->SetTestProperty('IPSViewCompassSvg', $ipsFile);
$wind->ApplyChanges();
$uris = [
    'BarPreview'        => $readPageImage($wind->GetVisualizationTile()),
    'IPSViewBarPreview' => $readPageImage($wind->GetTestVariableValue('IPSViewWind'))
];
$savedForm = json_decode($wind->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
foreach ($uris as $field => $uri) {
    $preview = base64_decode(explode(',', $draftImages[$field], 2)[1], true);
    assertGatewayGauge(
        str_starts_with($uri, 'data:image/svg+xml;base64,')
        && str_contains(base64_decode(explode(',', $uri, 2)[1], true), $field === 'BarPreview' ? '#175395' : '#D15624')
        && str_contains($preview, $uri) && findGaugeFormElement($savedForm['elements'], $field)['image'] === $draftImages[$field],
        'Independent drafts, saved previews and both output pages must show the same selected image for each channel.'
    );
}
$wind->SetTestProperty('IPSViewUseTileDesign', true);
$badFile = base64_encode('<svg viewBox="0 0 10 10"><script>untrusted()</script></svg>');
$wind->SetTestProperty('IPSViewCompassSvg', $badFile);
$wind->ApplyChanges();
assertGatewayGauge(
    $readPageImage($wind->GetIPSViewHTML()) === $uris['BarPreview'],
    'An inherited IPSView design must show the tile image even if an unused independent file is invalid.'
);
$wind->UpdateBarPreviewFromForm(json_encode(['CompassSvg' => $badFile], JSON_THROW_ON_ERROR));
foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
    $preview = base64_decode(explode(',', $update['Value'], 2)[1], true);
    assertGatewayGauge(
        !str_contains($preview, '<script') && str_contains($preview, 'Select a supported SVG compass rose or clear the file.'),
        'An invalid draft must report the file error in both inherited previews.'
    );
}
$wind->SetTestProperty('IPSViewUseTileDesign', false);
$wind->ApplyChanges();
assertGatewayGauge(
    $wind->GetTestStatus() === 202 && $readState()['status'] === 'error',
    'An invalid active compass file must report a design configuration error.'
);
$wind->SetTestProperty('CompassSvg', '');
$wind->SetTestProperty('IPSViewCompassSvg', '');
$wind->ApplyChanges();
assertGatewayGauge(
    $readPageImage($wind->GetVisualizationTile()) === '' && $readPageImage($wind->GetIPSViewHTML()) === '',
    'Clearing both uploads must recover the built-in compass without changing the sources.'
);

$presetDirectory = dirname(__DIR__) . '/EChartsGaugeWind/roses/';
$presets = [];
foreach (glob($presetDirectory . '*.svg') as $file) {
    $presets[pathinfo($file, PATHINFO_FILENAME)] = EChartsSvgImage::ImportCompass(file_get_contents($file))['dataUri'];
}
assertGatewayGauge(count(array_unique($presets)) === 37, 'The module must ship 37 distinct, valid compass rose images.');
foreach (['01_lilienrose', '02_windstern', '03_nautischer_ring', '04_kompasssiegel', '05_graduierte_rose'] as $id) {
    $svg = new DOMDocument();
    $svg->loadXML(base64_decode(explode(',', $presets[$id], 2)[1], true));
    $xpath = new DOMXPath($svg);
    $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
    $bearings = [];
    foreach ($xpath->query('//s:g[starts-with(@transform, "translate(")]') as $label) {
        assertGatewayGauge(
            preg_match('/^translate\(([-\d.]+) ([-\d.]+)\) rotate\((\d+)\) scale\(/', $label->getAttribute('transform'), $parts) === 1,
            "A direction label in $id must rotate around its own center."
        );
        $bearing = ((int) round(rad2deg(atan2((float) $parts[1], -(float) $parts[2]))) + 360) % 360;
        assertGatewayGauge((int) $parts[3] === $bearing, "The label at {$bearing}° in $id must read upright under the fixed pointer.");
        $bearings[] = $bearing;
    }
    sort($bearings);
    assertGatewayGauge($bearings === range(0, 315, 45), "The wind rose $id must label all eight directions.");
}
$presetIDs = array_keys($presets);
$expectedOptions = ['auto', 'standard', ...$presetIDs];
sort($expectedOptions);
foreach (['CompassPreset', 'IPSViewCompassPreset'] as $name) {
    $selector = findGaugeFormElement($form['elements'], $name);
    $options = array_column($selector['options'], 'value');
    sort($options);
    assertGatewayGauge(
        $selector['type'] === 'Select' && $options === $expectedOptions && $wind->GetTestProperties()[$name] === 'auto'
        && str_contains($selector['onChange'], 'ECWI_UpdateBarPreviewFromForm'),
        'Both wind designers must offer every shipped rose and update previews when the selection changes.'
    );
}

// The shifted second selection exercises each preset in each channel and detects accidental inheritance.
$wind->SetTestProperty('CompassSvg', $badFile);
$wind->SetTestProperty('IPSViewCompassSvg', $badFile);
foreach ($presetIDs as $i => $tileID) {
    $ipsID = $presetIDs[($i + 1) % count($presetIDs)];
    $wind->SetTestProperty('CompassPreset', $tileID);
    $wind->SetTestProperty('IPSViewCompassPreset', $ipsID);
    assertGatewayGauge(
        $readPageImage($wind->GetVisualizationTile()) === $presets[$tileID]
        && $readPageImage($wind->GetIPSViewHTML()) === $presets[$ipsID],
        "Selected wind roses must reach the independent tile ($tileID) and IPSView ($ipsID) pages."
    );
    $presetForm = $wind->GetConfigurationForm();
    assertGatewayGauge(strlen($presetForm) < SYMCON_OUTPUT_BUFFER_LIMIT, 'Both preset previews must fit the configuration form.');
    $elements = json_decode($presetForm, true, 512, JSON_THROW_ON_ERROR)['elements'];
    foreach (['BarPreview' => $tileID, 'IPSViewBarPreview' => $ipsID] as $field => $presetID) {
        $image = findGaugeFormElement($elements, $field)['image'];
        assertGatewayGauge(
            str_contains(base64_decode(explode(',', $image, 2)[1], true), $presets[$presetID]),
            "$field must embed the selected wind rose $presetID."
        );
    }
}

$wind->SetTestProperty('IPSViewUseTileDesign', true);
$wind->SetTestProperty('IPSViewCompassPreset', 'retired-rose');
assertGatewayGauge($readPageImage($wind->GetIPSViewHTML()) === $presets[$tileID], 'Inheritance must ignore the unused preset ID.');
$wind->UpdateBarPreviewFromForm(json_encode(['CompassPreset' => 'retired-rose'], JSON_THROW_ON_ERROR));
foreach (array_slice($wind->GetTestFormUpdates(), -2) as $update) {
    $preview = base64_decode(explode(',', $update['Value'], 2)[1], true);
    assertGatewayGauge(
        str_contains($preview, 'Select an available compass rose preset.') && !str_contains($preview, $presets[$tileID]),
        'An invalid draft selection must show a preset error in both inherited previews.'
    );
}
$wind->SetTestProperty('CompassPreset', 'standard');
assertGatewayGauge(
    $readPageImage($wind->GetVisualizationTile()) === '' && $readPageImage($wind->GetIPSViewHTML()) === ''
    && $wind->GetTestProperties()['CompassSvg'] === $badFile,
    'Explicitly using the standard dial must ignore a stored upload and retain the file.'
);
$wind->SetTestProperty('IPSViewUseTileDesign', false);
$wind->ApplyChanges();
assertGatewayGauge(
    $wind->GetTestStatus() === 202 && $readState()['error'] === 'Select an available compass rose preset.',
    'An unknown active preset ID must report a design error.'
);
$wind->SetTestProperty('IPSViewCompassPreset', 'auto');
$wind->SetTestProperty('IPSViewCompassSvg', $ipsFile);
$wind->SetTestProperty('CompassPreset', 'auto');
$wind->SetTestProperty('CompassSvg', $tileFile);
assertGatewayGauge(
    $readPageImage($wind->GetVisualizationTile()) === $uris['BarPreview']
    && $readPageImage($wind->GetIPSViewHTML()) === $uris['IPSViewBarPreview'],
    'Returning to automatic mode must restore each previously selected upload.'
);

$compassAtLimit = '<svg viewBox="0 0 10 10"><defs><linearGradient id="rim"><stop stop-color="#122456"/>'
    . '</linearGradient></defs><circle r="3" cx="5" cy="5" fill="url(#rim)"/><text></text></svg>';
$compassAtLimit = str_replace('<text>', '<text>' . str_repeat('N', 262144 - strlen($compassAtLimit)), $compassAtLimit);
$rotorAtLimit = str_replace('</svg>', str_repeat(' ', 12288 - strlen($rotorFile)) . '</svg>', $rotorFile);
foreach (['', 'IPSView'] as $prefix) {
    $wind->SetTestProperty($prefix . 'CompassSvg', base64_encode($compassAtLimit));
    $wind->SetTestProperty($prefix . 'ShowRotor', true);
    $wind->SetTestProperty($prefix . 'RotorShape', 'custom');
    $wind->SetTestProperty($prefix . 'RotorSvg', base64_encode($rotorAtLimit));
    $wind->SetTestProperty($prefix . 'RotorColor', $windDraft['IPSViewRotorColor']);
    $wind->SetTestProperty($prefix . 'PointerShape', 'faceted');
}
$wind->ApplyChanges();
$largeForm = $wind->GetConfigurationForm();
$maxWindOutputs = array_map(strlen(...), [$largeForm, $wind->GetVisualizationTile(), $wind->GetIPSViewHTML()]);
assertGatewayGauge(
    $wind->GetTestStatus() === IS_ACTIVE && max($maxWindOutputs) < SYMCON_OUTPUT_BUFFER_LIMIT,
    'Largest supported wind rose and rotor uploads must fit combined in both output pages and designer previews. Status '
    . $wind->GetTestStatus() . ', byte counts ' . implode(', ', $maxWindOutputs)
);
$largeForm = json_decode($largeForm, true, 512, JSON_THROW_ON_ERROR);
foreach (['BarPreview', 'IPSViewBarPreview'] as $name) {
    $largePreview = findGaugeFormElement($largeForm['elements'], $name)['image'];
    $markup = base64_decode(explode(',', $largePreview, 2)[1], true);
    assertGatewayGauge(
        str_contains($markup, 'id="wind-compass-rim"') && str_contains($markup, 'fill="url(#wind-compass-rim)"')
        && str_contains($markup, 'id="wind-rotor"') && str_contains($markup, 'id="wind-pointer-image"'),
        'The compact preview must keep the wind rose paint isolated and include the selected rotor and needle.'
    );
}
$wind->SetTestProperty('CompassSvg', $tileFile);
$wind->SetTestProperty('IPSViewCompassSvg', $ipsFile);
$badRotor = '<svg viewBox="0 0 10 10"><script>untrusted()</script></svg>';
$wind->SetTestProperty('IPSViewRotorSvg', base64_encode($badRotor));
$wind->SetTestProperty('IPSViewUseTileDesign', true);
$wind->ApplyChanges();
assertGatewayGauge($wind->GetTestStatus() === IS_ACTIVE, 'Inheritance must ignore an unused independent rotor upload.');
$wind->SetTestProperty('IPSViewUseTileDesign', false);
$rotorError = 'Select a supported rotor SVG up to 12 KiB with a valid viewBox.';
foreach ([$badRotor, '', str_replace('</svg>', ' </svg>', $rotorAtLimit)] as $invalid) {
    $wind->SetTestProperty('IPSViewRotorSvg', base64_encode($invalid));
    $wind->ApplyChanges();
    assertGatewayGauge($wind->GetTestStatus() === 202 && $readState()['error'] === $rotorError, 'Any invalid active rotor upload must be rejected.');
}
$wind->SetTestProperty('IPSViewShowRotor', false);
$wind->ApplyChanges();
assertGatewayGauge($wind->GetTestStatus() === IS_ACTIVE, 'Hiding the rotor must recover an invalid active upload.');

$wind->SetTestParentActive(false);
$wind->ApplyChanges();
assertGatewayGauge($wind->GetTestStatus() === 203, 'Missing wind gateway is reported explicitly.');

echo "Wind gauge values, references, designs, previews, IPSView delivery and lifecycle verified.\n";
