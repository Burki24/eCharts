<?php

declare(strict_types=1);

namespace eCharts;

use Burki24\SymconModuleHelper\SVGPreviewHelper;

require_once __DIR__ . '/../libs/helper/SVGPreviewHelper.php';

/** Builds the same centered needle image for the gauge and the designer preview. */
final class WindNeedle
{
    private const WIDTH = 42;
    private const HEIGHT = 152;
    private const TIP = '#D64516';
    private const TAIL = '#E5E5E5';

    /** @return array{dataUri: string, width: int, height: int} */
    public static function Faceted(string $tip, string $tail, bool $smooth): array
    {
        $tip = SVGPreviewHelper::escape($tip ?: self::TIP);
        $tail = SVGPreviewHelper::escape($tail ?: self::TAIL);
        $stops = '<stop offset="0" stop-color="' . $tip . '"/>';
        if (!$smooth) {
            $stops .= '<stop offset=".5" stop-color="' . $tip . '"/>'
                . '<stop offset=".5" stop-color="' . $tail . '"/>';
        }
        $stops .= '<stop offset="1" stop-color="' . $tail . '"/>';
        // The extra viewport around the diamond accommodates the shadow and keeps the hub at its center.
        $viewBox = sprintf('%d %d %d %d', -self::WIDTH / 2, -self::HEIGHT / 2, self::WIDTH, self::HEIGHT);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . self::WIDTH . '" height="' . self::HEIGHT . '" viewBox="' . $viewBox . '">'
            . '<defs><linearGradient id="needle-color" gradientUnits="userSpaceOnUse" x1="0" y1="-66" x2="0" y2="66">'
            . $stops . '</linearGradient>'
            . '<filter id="needle-shadow" x="-50%" y="-10%" width="200%" height="120%">'
            . '<feDropShadow dx="2" dy="1.5" stdDeviation="1.45" flood-color="#14191F" flood-opacity=".34"/>'
            . '</filter></defs>'
            . '<g filter="url(#needle-shadow)">'
            . '<path d="M0 -66 L12 0 L0 66 L-12 0Z" fill="url(#needle-color)" stroke="#14191F" stroke-opacity=".14" stroke-width=".65" stroke-linejoin="round"/>'
            . '<path d="M0 -66 L-12 0 L0 66Z" fill="#FFFFFF" fill-opacity=".15"/>'
            . '<path d="M0 -66 L12 0 L0 66Z" fill="#101315" fill-opacity=".29"/>'
            . '<path d="M0 -57V57" fill="none" stroke="#FFFFFF" stroke-opacity=".16" stroke-width=".6" stroke-linecap="round"/>'
            . '</g></svg>';

        return ['dataUri' => SVGPreviewHelper::dataUri($svg), 'width' => self::WIDTH, 'height' => self::HEIGHT];
    }
}
