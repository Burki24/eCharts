<?php

declare(strict_types=1);

namespace eCharts;

use Burki24\SymconModuleHelper\SVGPreviewHelper;
use InvalidArgumentException;

require_once __DIR__ . '/EChartsSvgImage.php';
require_once __DIR__ . '/helper/SVGPreviewHelper.php';

/** Repeating artwork shared by bar fills and time-series areas. */
final class EChartsSvgPatterns
{
    private const ERROR = 'Select an available SVG pattern.';
    private const PRESETS = ['hatch' => 'Diagonal hatching', 'dots' => 'Dots', 'stripes' => 'Vertical stripes'];

    public static function IsPreset(mixed $name): bool
    {
        return is_string($name) && isset(self::PRESETS[$name]);
    }

    public static function SourcePreset(mixed $name): string
    {
        if ($name !== 'inherit' && !self::IsPreset($name)) {
            throw new InvalidArgumentException(self::ERROR);
        }
        return $name;
    }

    /** @return array{dataUri:string,width:float,height:float} */
    public static function Import(string $preset, string $file): array
    {
        if ($preset === 'custom') {
            return EChartsSvgImage::Import($file);
        }
        if (!self::IsPreset($preset)) {
            throw new InvalidArgumentException(self::ERROR);
        }

        static $images = [];
        return $images[$preset] ??= EChartsSvgImage::Import(self::Artwork($preset));
    }

    /** @return array<string,mixed> */
    public static function Select(string $field, bool $source = false): array
    {
        $options = [$source ? ['caption' => 'Use design pattern', 'value' => 'inherit']
            : ['caption' => 'Custom SVG file', 'value' => 'custom']];
        foreach (self::PRESETS as $name => $caption) {
            $options[] = ['caption' => $caption, 'value' => $name];
        }
        return ['type' => 'Select', 'name' => $field, 'caption' => $source ? 'Source SVG pattern' : 'SVG pattern motif',
            'options'  => $options];
    }

    /** @param list<array<string,mixed>> $items @return list<array<string,mixed>> */
    public static function WithBarControls(array $items): array
    {
        $result = [];
        foreach ($items as $item) {
            $name = $item['name'] ?? '';
            if ($name === 'Sources' && ($item['type'] ?? '') === 'List') {
                $item['columns'][] = ['name' => 'BarSVGPattern', 'caption' => 'Source SVG pattern',
                    'width'                  => '1px', 'visible' => false, 'save' => true, 'add' => 'inherit'];
                $item['form'][] = self::Select('BarSVGPattern', true);
            }
            if ($name === 'BarSVG' || $name === 'IPSViewBarSVG') {
                $result[] = self::Select(substr($name, 0, -3) . 'SVGPreset');
            }
            if (isset($item['items'])) {
                $item['items'] = self::WithBarControls($item['items']);
            }
            $result[] = $item;
        }
        return $result;
    }

    /** @param list<string> $sourcePresets @return array<string,mixed> */
    public static function BarStyle(string $preset, string $file, int $size, array $sourcePresets): array
    {
        $image = self::Import($preset, $file);
        $style = ['barPatternImage' => $image['dataUri'], 'barPatternAspectRatio' => $image['width'] / $image['height'],
            'barSVGSizePercent'     => $size];
        $presets = [];
        foreach (array_unique($sourcePresets) as $name) {
            if ($name !== $preset && self::IsPreset($name)) {
                $presets[$name] = self::Import($name, '')['dataUri'];
            }
        }
        if ($presets !== []) {
            $style['barPatternPresets'] = $presets;
        }
        if (self::IsPreset($preset)) {
            $style['barPatternPreset'] = $preset;
        }
        return $style;
    }

    public static function PreviewTile(string $id, string $image, float $width, float $height, string $background = ''): string
    {
        $w = sprintf('%.2F', $width);
        $h = sprintf('%.2F', $height);
        return '<pattern id="' . SVGPreviewHelper::escape($id) . '" width="' . $w . '" height="' . $h . '" patternUnits="userSpaceOnUse">'
            . ($background === '' ? '' : '<rect width="' . $w . '" height="' . $h . '" fill="' . SVGPreviewHelper::escape($background) . '"/>')
            . '<image href="' . SVGPreviewHelper::escape($image) . '" width="' . $w . '" height="' . $h
            . '" preserveAspectRatio="xMidYMid meet"/></pattern>';
    }

    private static function Artwork(string $preset): string
    {
        $path = match ($preset) {
            'hatch'   => 'M-2 2L2 -2 M-2 18L18 -2 M-2 34L34 -2 M-2 50L50 -2 M-2 66L66 -2 M14 66L66 14 M30 66L66 30 M46 66L66 46 M62 66L66 62',
            'stripes' => 'M8 -2V66 M24 -2V66 M40 -2V66 M56 -2V66',
            'dots'    => self::Dots()
        };
        $cap = $preset === 'dots' ? 'round' : 'butt';
        $darkWidth = $preset === 'dots' ? 5 : 4;
        $lightWidth = $preset === 'dots' ? 3 : 2;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            . '<g id="fill-' . $preset . '" fill="none" stroke-linecap="' . $cap . '">'
            . '<path d="' . $path . '" stroke="#101821" stroke-opacity=".50" stroke-width="' . $darkWidth . '"/>'
            . '<path d="' . $path . '" stroke="#FFFFFF" stroke-opacity=".72" stroke-width="' . $lightWidth . '"/>'
            . '</g></svg>';
    }

    private static function Dots(): string
    {
        $dots = [];
        foreach ([8, 24, 40, 56] as $y) {
            foreach ([8, 24, 40, 56] as $x) {
                $dots[] = 'M' . $x . ' ' . $y . 'h.01';
            }
        }
        return implode(' ', $dots);
    }
}
