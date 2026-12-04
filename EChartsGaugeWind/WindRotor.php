<?php

declare(strict_types=1);

namespace eCharts;

use Burki24\SymconModuleHelper\SVGPreviewHelper;
use InvalidArgumentException;

require_once __DIR__ . '/../libs/EChartsSvgImage.php';
require_once __DIR__ . '/../libs/helper/SVGPreviewHelper.php';

/** Builds centered rotor images shared by the designer previews and both live outputs. */
final class WindRotor
{
    public const DEFAULT_COLOR = '#70CBAF';
    private const MAX_FILE_BYTES = 12288;
    private const MAX_IMAGE_BYTES = self::MAX_FILE_BYTES + 1024;
    private const ROOT = '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200" viewBox="-100 -100 200 200">';
    private const BLADE = 'M-8 -5 C-38 -24 -34 -64 -13 -93 C11 -74 31 -38 11 -7 Q4 5 -8 -5Z';

    public static function ThreeBlade(string $color): string
    {
        $paint = SVGPreviewHelper::escape($color ?: self::DEFAULT_COLOR);
        $svg = self::ROOT . '<g fill="' . $paint . '"><circle r="13"/>';
        foreach ([0, 120, 240] as $angle) {
            $svg .= '<path d="' . self::BLADE . '" transform="rotate(' . $angle . ')"/>';
        }
        return SVGPreviewHelper::dataUri($svg . '</g></svg>');
    }

    public static function Custom(string $file, string $color): string
    {
        $asset = EChartsSvgImage::Import($file, self::MAX_FILE_BYTES);
        if (min($asset['width'], $asset['height']) <= 0) {
            throw new InvalidArgumentException('The rotor SVG requires a positive viewBox.');
        }
        $root = EChartsSvgInput::Load(
            $asset['dataUri'],
            intdiv(self::MAX_IMAGE_BYTES * 3, 2),
            self::MAX_IMAGE_BYTES,
            'The normalized rotor SVG is too large.',
            'The normalized rotor SVG is too large.'
        );
        // Fit the whole viewBox inside the turn circle, keeping its midpoint at the pivot.
        $longestSide = max($asset['width'], $asset['height']);
        $aspectWidth = $asset['width'] / $longestSide;
        $aspectHeight = $asset['height'] / $longestSide;
        $scale = 200 / hypot($aspectWidth, $aspectHeight);
        $width = $aspectWidth * $scale;
        $height = $aspectHeight * $scale;
        $root->setAttribute('width', sprintf('%.8F', $width));
        $root->setAttribute('height', sprintf('%.8F', $height));
        $root->setAttribute('x', sprintf('%.8F', -$width / 2));
        $root->setAttribute('y', sprintf('%.8F', -$height / 2));
        $root->setAttribute('preserveAspectRatio', 'xMidYMid meet');
        $root->setAttribute('overflow', 'hidden');
        $drawing = $root->ownerDocument->saveXML($root);
        if (!is_string($drawing)) {
            throw new InvalidArgumentException('The normalized rotor SVG is unreadable.');
        }
        if ($color !== '') {
            $filter = 'wind-rotor-tint-' . substr(hash('sha256', $drawing), 0, 16);
            $drawing = '<defs><filter id="' . $filter . '" filterUnits="userSpaceOnUse"'
                . ' x="-100" y="-100" width="200" height="200" color-interpolation-filters="sRGB">'
                . '<feFlood flood-color="' . SVGPreviewHelper::escape($color) . '"/>'
                . '<feComposite in2="SourceAlpha" operator="in"/></filter></defs>'
                . '<g filter="url(#' . $filter . ')">' . $drawing . '</g>';
        }
        $svg = self::ROOT . $drawing . '</svg>';
        if (strlen($svg) > self::MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('The normalized rotor SVG is too large.');
        }
        return SVGPreviewHelper::dataUri($svg);
    }
}
