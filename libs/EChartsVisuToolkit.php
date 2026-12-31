<?php

declare(strict_types=1);

namespace eCharts;

use Burki24\SymconModuleHelper\VisuToolkitHelper;

require_once __DIR__ . '/helper/VisuToolkitHelper.php';

/** Optional color source for chart pages. The original theme and all saved colors stay intact. */
trait EChartsVisuToolkit
{
    use VisuToolkitHelper {
        VisuToolkitColors as private AllToolkitColors;
    }

    protected const VISU_TOOLKIT_ROLES = [];
    protected const VISU_TOOLKIT_IPSVIEW_ROLES = [];
    protected const VISU_TOOLKIT_BINDINGS = [
        'info'   => [], 'ok' => [], 'warning' => [], 'error' => [],
        'event'  => [], 'task' => [], 'neutral' => [], 'all' => [],
        'blue'   => [], 'green' => [], 'yellow' => [], 'red' => [],
        'violet' => [], 'orange' => [], 'gray' => [], 'brown' => []
    ];

    // eCharts has its own designer. It never uses the IPSView preset or media sources.
    private const IPSVIEW_STYLE_SOURCE_CUSTOM = 0;

    /** Imported charts keep the palette of their model. Show only the two notice colors. */
    protected function VisuToolkitColors(bool $ipsView): array
    {
        $colors = $this->AllToolkitColors($ipsView);
        return method_exists($this, 'HasJSLiveImport') && $this->HasJSLiveImport()
            ? array_intersect_key($colors, ['warning' => true, 'error' => true]) : $colors;
    }

    private function IPSViewStyleSource(): int
    {
        return self::IPSVIEW_STYLE_SOURCE_CUSTOM;
    }

    /** Only chart-level design fields participate. Keep source colors and custom gauge modes intact. */
    private function ChartToolkitRole(string $name): ?string
    {
        $ramp = $this instanceof \EChartsBarCategory || $this instanceof \EChartsPictorialBar;
        return match ($name) {
            'HealthyColor', 'IncreaseColor', 'RiseColor', 'LqiHighColor' => 'ok',
            'CriticalColor', 'DecreaseColor', 'FallColor', 'LqiLowColor' => 'error',
            'LqiMidColor', 'WarningColor'                                => 'warning',
            'UnknownColor', 'EmptyCellColor', 'DojiColor'                => 'neutral',
            'StartColor'                                                 => 'info',
            'TotalColor'                                                 => 'all',
            'LowColor'                                                   => $ramp ? 'red' : 'blue',
            'MiddleColor'                                                => 'yellow',
            'HighColor'                                                  => $ramp ? 'green' : 'red',
            default                                                      => null
        };
    }

    private function ChartDesignDefaults(): array
    {
        return defined(self::class . '::DESIGN_DEFAULTS') ? self::DESIGN_DEFAULTS : [];
    }

    /** @return array<string, array{string, string}> Registered hex default and toolkit role by renderer field. */
    private function ChartToolkitDefaults(): array
    {
        $defaults = [];
        foreach ($this->ChartDesignDefaults() as $name => $color) {
            if (!is_int($color) || $color < 0 || !str_ends_with($name, 'Color')) {
                continue;
            }
            $role = $this->ChartToolkitRole($name);
            if ($role !== null) {
                $defaults[lcfirst($name)] = [EChartsAsset::ColorToHex($color), $role];
            }
        }
        return $defaults;
    }

    private function ChartToolkitForm(array $form, array $tileColors, array $ipsColors): array
    {
        if (!$tileColors && !$ipsColors) {
            return $form;
        }
        $imported = method_exists($this, 'HasJSLiveImport') && $this->HasJSLiveImport();
        foreach ($form['elements'] as &$panel) {
            if (!isset($panel['items'])) {
                continue;
            }
            foreach ($panel['items'] as &$section) {
                $name = $section['name'] ?? '';
                if (!in_array($name, ['TileDesignerColors', 'IPSViewDesignerStyle'], true)) {
                    continue;
                }
                $ipsView = $name === 'IPSViewDesignerStyle';
                $items = $ipsView ? $ipsColors : $tileColors;
                if (!$items) {
                    continue;
                }
                if ($ipsView && $this->ReadPropertyBoolean('IPSViewUseTileDesign')) {
                    $items[0]['enabled'] = false;
                    $items = [$items[0], ...array_slice($tileColors, 1)];
                }
                $hint = $imported
                    ? $this->TranslateHelperTextFromDirectory(__DIR__, 'DesignerColorGuide', 'toolkitImport', 'Imported colors stay unchanged. The toolkit highlights warnings and errors.')
                    : $this->TranslateHelperTextFromDirectory(__DIR__, 'DesignerColorGuide', 'toolkit', 'The toolkit replaces automatic colors and matching chart defaults. Other colors stay in place. IPSView follows the tile when using its design.');
                $section['items'] = [$items[0], ['type' => 'Label', 'caption' => $hint], ...array_slice($items, 1), ...$section['items']];
            }
            unset($section);
        }
        unset($panel);
        return $form;
    }

    private function ChartToolkitAvailability(bool $inherit): void
    {
        if ($this->VisuToolkitFormItems(true)) {
            $this->UpdateFormField('IPSViewVisuToolkitColorSource', 'enabled', !$inherit);
        }
    }

    /** Null leaves ordinary pages unchanged. An empty map keeps a selected, offline source recoverable. */
    private function ChartToolkitColors(bool $ipsView, bool|int|string|null $inherit = null): ?array
    {
        $own = $ipsView && !($inherit ?? $this->ReadPropertyBoolean('IPSViewUseTileDesign'));
        if ($this->ReadPropertyInteger(($own ? 'IPSView' : '') . 'VisuToolkitColorSource') <= 0) {
            return null;
        }
        return $this->VisuToolkitColors($own);
    }

    /** Send only a palette change. Existing chart selection and archive windows stay local to the client. */
    private function RefreshVisuToolkitPages(bool $tile, bool $ipsView): void
    {
        $inherit = $this->ReadPropertyBoolean('IPSViewUseTileDesign');
        if (!($inherit ? $tile : $ipsView) || !$this->IsIPSViewHTMLPageEnabled()) {
            return;
        }
        $this->PushEChartsIPSViewMessage(['type' => 'visu-toolkit-status', 'colors' => $this->ChartToolkitColors(true) ?? []]);
        $this->RegenerateIPSViewHTMLPages();
    }
}
