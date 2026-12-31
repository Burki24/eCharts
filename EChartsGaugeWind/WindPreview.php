<?php

declare(strict_types=1);

namespace eCharts;

use Burki24\SymconModuleHelper\SVGPreviewHelper;

final class EChartsGaugeWindPreview
{
    private const ROTOR_PATH = 'M0 -13.5 Q11 0 -2 8 L-4 13 L-3 6 Q-10 0 0 -13.5Z';
    private const MAX_EMBEDDED_COMPASS_DATA_URI_BYTES = 262144;

    /** @param array<string, mixed> $chart */
    public static function CreateSvg(array $chart, ?array $toolkit = null): string
    {
        $palette = EChartsAsset::ThemePreviewPalette($chart['theme']);
        $style = $chart['style'];
        foreach (['pointerColor' => 'info', 'rotorColor' => 'ok'] as $name => $role) {
            if (empty($style[$name]) && isset($toolkit[$role])) {
                $style[$name] = $toolkit[$role];
            }
        }
        $background = EChartsIPSViewBackground::PreviewBackground($palette, $style);
        $textColor = static fn (string $name, string $fallback): string => SVGPreviewHelper::escape(($style[$name] ?? '') ?: $fallback);
        $labels = $chart['labels'];
        $direction = $chart['direction'];
        $dialOffset = $style['rotateCompass'] ? -$direction : 0;
        $german = str_starts_with($chart['language'], 'de');
        $position = $style['rotorPosition'] ?? 'inside';
        $separated = $style['showRotor'] && in_array($position, ['left', 'right'], true);
        $readings = [];
        $speedReading = '';
        if ($chart['speed'] !== null) {
            $speed = number_format($chart['speed'], $chart['speedDecimals'], $german ? ',' : '.', $german ? '.' : ',');
            $speedReading = trim($speed . ' ' . $chart['speedUnit']);
            if (!$separated) {
                $readings[] = $chart['windLabel'] . ': ' . $speedReading;
            }
        }
        if ($style['showDegreeValue']) {
            $degrees = rtrim(rtrim(number_format($direction, 1, '.', ''), '0'), '.');
            $readings[] = $labels[(int) round($direction / 45) % 8] . ' ' . ($german ? str_replace('.', ',', $degrees) : $degrees) . '°';
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 320" role="img">'
            . '<defs><linearGradient id="rim" x2="1" y2="1" gradientUnits="objectBoundingBox">'
            . '<stop stop-color="#EEF3F7"/><stop offset=".32" stop-color="#A6ACB3"/>'
            . '<stop offset=".62" stop-color="#555D64"/><stop offset="1" stop-color="#B6BDC4"/></linearGradient></defs>'
            . '<rect width="320" height="320" fill="' . SVGPreviewHelper::escape($background['color'])
            . '" fill-opacity="' . $background['opacity'] . '"/>';
        $top = 4;
        foreach ([[$chart['title'], 'titleColor'], [implode(' · ', $readings), 'valueColor']] as [$line, $color]) {
            if ($line !== '') {
                $svg .= '<text x="160" y="' . ($top + 18) . '" text-anchor="middle" font-family="sans-serif"'
                    . ' font-size="21" font-weight="600" fill="' . $textColor($color, $palette['text']) . '">'
                    . SVGPreviewHelper::escape($line) . '</text>';
                $top += 25;
            }
        }
        $center = (320 + $top) / 2;
        $available = 320 - $top;
        $centerX = 160;
        $dialWidth = $available;
        if ($separated) {
            $panelWidth = 134;
            $gap = 8;
            $dialWidth = min($available, 320 - $panelWidth - $gap);
            $left = (320 - $dialWidth - $gap - $panelWidth) / 2;
            $rotorLeft = $position === 'left';
            $centerX = $left + ($rotorLeft ? $panelWidth + $gap : 0) + $dialWidth / 2;
            $rotorX = $left + ($rotorLeft ? 0 : $dialWidth + $gap) + $panelWidth / 2;
            $font = min(20, max(8, ($panelWidth - 8) / (0.62 * max(1, mb_strlen($speedReading)))));
            $rotorY = $center - ($speedReading === '' ? 0 : ($gap + $font) / 2);
            $svg .= self::Rotor($style, $rotorX, $rotorY, 2.2);
            if ($speedReading !== '') {
                $maxCharacters = (int) floor(($panelWidth - 8) / (0.62 * $font));
                $svg .= '<text id="wind-rotor-speed" x="' . $rotorX . '" y="' . ($rotorY + 31 + $gap + $font / 2)
                    . '" text-anchor="middle" dominant-baseline="central" font-family="sans-serif" font-weight="600" font-size="'
                    . $font . '" fill="' . $textColor('valueColor', $palette['text']) . '">'
                    . SVGPreviewHelper::escape(mb_strimwidth($speedReading, 0, $maxCharacters, '…')) . '</text>';
            }
        }
        $svg .= '<g transform="translate(' . $centerX . ' ' . $center . ') scale(' . ($dialWidth * 0.0048) . ')">';
        if (!empty($style['compassImage'])) {
            $svg .= self::Compass($style['compassImage'], $dialOffset);
        } else {
            $svg .= '<circle r="100" fill="url(#rim)"/><circle r="91" fill="' . $textColor('dialColor', '#616871') . '"/>'
                . '<circle r="85.25" fill="none" stroke="' . $textColor('ringColor', '#1678BD') . '" stroke-width="9.5"/>';
            for ($i = 0; $i < 48; $i++) {
                $major = $i % 6 === 0;
                $svg .= '<path transform="rotate(' . ($i * 7.5 + $dialOffset) . ')" d="M0 -90v' . ($major ? '10' : '5.4') . '"'
                    . ' stroke="' . $textColor('tickColor', $major ? '#F47B60' : '#EEF4FA') . '" stroke-width="' . ($major ? '1.6' : '1') . '"/>';
            }
            foreach ($labels as $i => $label) {
                $angle = deg2rad(45 * $i + $dialOffset);
                $svg .= '<text x="' . round(69 * sin($angle), 2) . '" y="' . round(-69 * cos($angle), 2) . '"'
                    . ' text-anchor="middle" dominant-baseline="central" font-family="sans-serif" font-weight="bold"'
                    . ' font-size="12.6" fill="' . $textColor('cardinalColor', '#FFFFFF') . '">' . SVGPreviewHelper::escape($label) . '</text>';
            }
        }
        if ($style['showRotor'] && !$separated) {
            $svg .= self::Rotor($style, 0, 34, 1);
        }
        $rotation = ' transform="rotate(' . ($style['rotateCompass'] ? 0 : $direction) . ')"';
        $svg .= self::Needle($style, $rotation, $textColor);
        return $svg
            . '<circle r="7" fill="' . $textColor('hubColor', '#F1F5F8') . '" stroke="#858E97" stroke-width="1"/>'
            . '</g></svg>';
    }

    private static function Compass(string $image, float $angle): string
    {
        $viewport = ['x' => '-100', 'y' => '-100', 'width' => '200', 'height' => '200'];
        if (strlen($image) <= self::MAX_EMBEDDED_COMPASS_DATA_URI_BYTES) {
            return '<image x="-100" y="-100" width="200" height="200" transform="rotate(' . $angle . ')"'
                . ' href="' . SVGPreviewHelper::escape($image) . '"/>';
        }

        // Avoid a second Base64 expansion for large, already validated compass artwork.
        $size = strlen($image);
        $svg = EChartsSvgInput::Load($image, $size, $size, 'Invalid compass image.', 'Invalid compass image.');
        foreach ($svg->ownerDocument->getElementsByTagName('*') as $element) {
            foreach ($element->attributes as $attribute) {
                if ($attribute->localName === 'id') {
                    $attribute->value = 'wind-compass-' . $attribute->value;
                } elseif ($attribute->localName === 'aria-labelledby') {
                    $attribute->value = preg_replace('/\S+/', 'wind-compass-$0', $attribute->value);
                } elseif (str_contains($attribute->value, 'url(#')) {
                    $attribute->value = str_replace('url(#', 'url(#wind-compass-', $attribute->value);
                }
            }
        }
        foreach ($viewport as $name => $value) {
            $svg->setAttribute($name, $value);
        }
        $svg->setAttribute('overflow', 'hidden');
        return '<g transform="rotate(' . $angle . ')">' . $svg->ownerDocument->saveXML($svg) . '</g>';
    }

    private static function Rotor(array $style, float $x, float $y, float $scale): string
    {
        $transform = ' transform="translate(' . $x . ' ' . $y . ') scale(' . $scale . ')"';
        if (!empty($style['rotorImage'])) {
            return '<image id="wind-rotor"' . $transform . ' x="-13.5" y="-13.5" width="27" height="27"'
                . ' href="' . SVGPreviewHelper::escape($style['rotorImage']) . '"/>';
        }
        return '<path id="wind-rotor"' . $transform . ' d="' . self::ROTOR_PATH . '"'
            . ' fill="' . SVGPreviewHelper::escape(($style['rotorColor'] ?? '') ?: WindRotor::DEFAULT_COLOR) . '"/>';
    }

    private static function Needle(array $style, string $rotation, callable $textColor): string
    {
        if (!empty($style['pointerImage'])) {
            $image = $style['pointerImage'];
            return '<image id="wind-pointer-image"' . $rotation . ' x="' . (-$image['width'] / 2) . '" y="' . (-$image['height'] / 2)
                . '" width="' . $image['width'] . '" height="' . $image['height']
                . '" href="' . SVGPreviewHelper::escape($image['dataUri']) . '"/>';
        }
        $svg = '';
        $tip = 'M0 -66 L6.5 -3.3 L0 0 L-6.5 -3.3Z';
        $tipColor = $textColor('pointerColor', '#42B7FF');
        if (!empty($style['twoTonePointer'])) {
            $tailColor = $textColor('pointerTailColor', '#D35B46');
            if (($style['pointerColorTransition'] ?? 'hard') === 'smooth') {
                $svg .= '<defs><linearGradient id="wind-needle-gradient" x1="0%" y1="0%" x2="0%" y2="100%">'
                    . '<stop offset="0" stop-color="' . $tipColor . '"/><stop offset="1" stop-color="' . $tailColor
                    . '"/></linearGradient></defs>';
                $tip = 'M0 -66 L6.5 0 L0 66 L-6.5 0Z';
                $tipColor = 'url(#wind-needle-gradient)';
            } else {
                $tip = 'M0 -66 L6.5 0 H-6.5Z';
                $svg .= '<path id="wind-pointer-tail"' . $rotation . ' d="M0 66 L-6.5 0 H6.5Z" fill="' . $tailColor . '"/>';
            }
        }
        return $svg . '<path id="wind-pointer-tip"' . $rotation . ' d="' . $tip . '" fill="' . $tipColor . '"/>';
    }
}
