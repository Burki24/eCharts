<?php

declare(strict_types=1);

namespace eCharts;

use Burki24\SymconModuleHelper\VisualizationThemeConfigurationHelper;
use RuntimeException;

if (!trait_exists(VisualizationThemeConfigurationHelper::class, false)) {
    require_once __DIR__ . '/helper/VisualizationThemeConfigurationHelper.php';
}

/** Wraps existing designer controls without changing their names or callbacks. */
final class EChartsDesignerSections
{
    use VisualizationThemeConfigurationHelper;

    /** Keep output controls outside inheritance and the chart preview below the guide. */
    public function Chart(array $panel, string $directory, callable $translate, string $help): array
    {
        $ipsView = $panel['caption'] === 'IPSView design';
        $items = $panel['items'];
        $preview = array_pop($items);
        if (($preview['type'] ?? '') !== 'Image') {
            throw new RuntimeException('Missing chart preview.');
        }
        $output = $style = [];
        if ($ipsView) {
            $switch = self::FindDirectItem($items, 'IPSViewUseTileDesign');
            $copy = self::FindDirectItem($items, 'CopyTileDesignToIPSViewButton');
            if ($switch === null || $copy === null || $switch >= $copy) {
                throw new RuntimeException('Missing IPSView inheritance controls.');
            }
            $output = array_slice($items, 0, $switch);
            $style = array_slice($items, $switch, $copy - $switch + 1);
            $items = array_slice($items, $copy + 1);
        }

        $groups = ['style' => $style, 'typography' => [], 'layout' => []];
        $sections = $animation = $previewActions = [];
        foreach ($items as $item) {
            if (($item['caption'] ?? '') === 'Animation' && $item['type'] === 'ExpansionPanel') {
                $animation[] = $item;
                continue;
            }
            if ($item['type'] !== 'ExpansionPanel') {
                if ($item['type'] === 'Button') {
                    $previewActions[] = $item;
                } else {
                    // The Gauge introduction and its optional preset explain the theme.
                    self::Distribute($item, $groups, $sections, 'style');
                }
                continue;
            }
            $family = [];
            foreach ($item['items'] as $row) {
                self::Distribute($row, $groups, $family, 'family');
            }
            if ($family === []) {
                continue;
            }
            if ($item['caption'] === 'Typography and colors') {
                $item['caption'] = $this->Caption('chartColors', 'Chart colors');
            } elseif ($item['caption'] === 'Labels and typography') {
                $item['caption'] = $this->Caption('chartLabels', 'Chart labels and colors');
            }
            $item['items'] = $family;
            $sections[] = $item;
        }
        $chart = $this->Panel(
            $ipsView,
            $output,
            $groups['style'],
            $groups['typography'],
            $groups['layout'],
            [...$sections, ...$animation],
            []
        );
        $last = array_key_last($chart['items']);
        $chart['items'][$last]['items'] = EChartsDesignerColorGuide::Items($chart['items'], $directory, $translate, $help);
        $chart['items'] = [...$chart['items'], ...$previewActions, $preview];

        return $chart + $panel;
    }

    /** Use the same headings for frozen JSLive models and regular charts. */
    public function Panel(bool $ipsView, array $output, array $style, array $typography, array $layout, array $sections, array $guide): array
    {
        $panel = $this->VisualizationDesignerPanel(
            $ipsView,
            $ipsView ? $this->Caption('ipsView', 'IPSView designer') : $this->Caption('tile', 'Tile designer'),
            $style,
            ['type' => 'ExpansionPanel', 'items' => $guide],
            $output,
            $typography,
            $layout,
            sections: $sections
        );
        $panel['expanded'] = false;
        foreach ($panel['items'] as &$item) {
            $item['expanded'] = false;
        }

        return $panel;
    }

    /**
     * @param array<string, mixed> $form
     * @param list<array{caption: string, start: string}> $sections Chart-specific section titles and first fields.
     * @return array<string, mixed>
     */
    public static function Group(array $form, array $sections): array
    {
        $found = ['Tile designer' => false, 'IPSView design' => false];
        foreach ($form['elements'] as &$element) {
            $caption = $element['caption'] ?? null;
            if (($element['type'] ?? null) !== 'ExpansionPanel' || !isset($found[$caption])) {
                continue;
            }
            $found[$caption] = true;
            $prefix = $caption === 'IPSView design' ? 'IPSView' : '';
            $items = $element['items'] ?? [];
            $positions = [];
            foreach ($sections as $section) {
                $start = $section['start'];
                if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $start) === 1) {
                    $start = $prefix . $start;
                }
                $position = self::FindDirectItem($items, $start);
                if ($position === null || ($positions !== [] && $position <= $positions[array_key_last($positions)])) {
                    throw new RuntimeException('The ' . $caption . ' section is missing or out of order: ' . $start);
                }
                $positions[] = $position;
            }
            $end = count($items);
            for ($index = $positions[0]; $index < count($items); $index++) {
                if (in_array($items[$index]['type'] ?? null, ['ExpansionPanel', 'Image'], true)) {
                    $end = $index;
                    break;
                }
            }
            if ($positions[array_key_last($positions)] >= $end) {
                throw new RuntimeException('The ' . $caption . ' section boundaries are invalid.');
            }
            $grouped = array_slice($items, 0, $positions[0]);
            foreach ($sections as $index => $section) {
                $next = $positions[$index + 1] ?? $end;
                $grouped[] = [
                    'type'     => 'ExpansionPanel',
                    'caption'  => $section['caption'],
                    'expanded' => false,
                    'items'    => array_slice($items, $positions[$index], $next - $positions[$index])
                ];
            }
            array_push($grouped, ...array_slice($items, $end));
            $element['items'] = $grouped;
        }
        unset($element);

        if (in_array(false, $found, true)) {
            throw new RuntimeException('The Tile or IPSView designer section is missing.');
        }

        return $form;
    }

    private function Caption(string $key, string $fallback): string
    {
        return $this->TranslateHelperTextFromDirectory(__DIR__, 'DesignerColorGuide', $key, $fallback);
    }

    /** Split mixed rows only at field boundaries. Never descend into editable list columns. */
    private static function Distribute(array $item, array &$groups, array &$family, string $default): void
    {
        $row = $item['type'] === 'RowLayout';
        $parts = [];
        foreach ($row ? $item['items'] : [$item] as $field) {
            $name = preg_replace('/^IPSView/', '', $field['name'] ?? '');
            $target = match (true) {
                in_array($name, ['EChartsTheme', 'ChartBackgroundColor', 'ChartTitleColor', 'TitleColor'], true) => 'style',
                preg_match('/(?:FontFamily|FontSize(?:Percent)?|Bold|Italic)$/D', $name) === 1                   => 'typography',
                in_array($name, ['ShowValues', 'ShowLabels', 'ShowTooltip', 'ShowGrid', 'EnablePeriodSelection', 'EnableAggregationPicker',
                    'EnableZoom', 'ZoomSliderSize', 'LegendPosition', 'TitlePosition'], true) => 'layout',
                default                                                                       => $default
            };
            $parts[$target][] = $field;
        }
        foreach ($parts as $target => $fields) {
            $part = $row ? ['items' => $fields] + $item : $fields[0];
            if ($target === 'family') {
                $family[] = $part;
            } else {
                $groups[$target][] = $part;
            }
        }
    }

    /** @param list<array<string, mixed>> $items */
    private static function FindDirectItem(array $items, string $start): ?int
    {
        foreach ($items as $index => $item) {
            if (($item['caption'] ?? null) === $start || ($item['name'] ?? null) === $start) {
                return $index;
            }
            if (($item['type'] ?? null) === 'RowLayout'
                && in_array($start, array_column($item['items'] ?? [], 'name'), true)) {
                return $index;
            }
        }

        return null;
    }
}
