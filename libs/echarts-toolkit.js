// Optional, page-local color layer. Never change the chart model or the user's source colors.
window.SYMC_ECHARTS_TOOLKIT = function (bootstrap) {
    'use strict';
    var options = bootstrap.options;
    var themes = options.echartsThemes || {};
    var original = Object.assign({}, themes);
    var palette = ['blue', 'green', 'yellow', 'red', 'violet', 'orange', 'gray', 'brown'];
    var keys = palette.concat(['info', 'ok', 'warning', 'error', 'event', 'task', 'neutral', 'all']);
    var layer = document.createElement('style');
    document.head.appendChild(layer);
    var toolkit = {colors: {}, receive: receive, style: resolveStyle};

    // Keep the original style for later palette changes, including loss of the provider.
    function resolveStyle(style) {
        var defaults = options.visuToolkitDefaults || {};
        var resolved = style;
        Object.keys(defaults).forEach(function (name) {
            var entry = defaults[name];
            var color = toolkit.colors[entry[1]];
            if (color && typeof style[name] === 'string' && style[name].toUpperCase() === entry[0]) {
                if (resolved === style) { resolved = Object.assign({}, style); }
                resolved[name] = color;
            }
        });
        return resolved;
    }

    function apply(input) {
        var colors = {};
        keys.forEach(function (key) {
            var value = input[key] || input['--visu-toolkit-' + key];
            if (typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value)) { colors[key] = value; }
        });
        toolkit.colors = colors;
        toolkit.series = null;
        Object.keys(original).forEach(function (name) {
            var theme = original[name];
            var next = Object.assign({}, theme);
            if (colors.info) { next.accent = colors.info; }
            if (palette.some(function (key) { return colors[key]; })) {
                next.seriesColors = palette.map(function (key, i) {
                    return colors[key] || theme.seriesColors[i % theme.seriesColors.length];
                });
                if (!toolkit.series || name === 'auto') { toolkit.series = next.seriesColors; }
            }
            themes[name] = next;
        });
        var css = '';
        if (colors.info) { css += ':root{--symc-accent:' + colors.info + '}'; }
        function rule(color, selector, property) {
            if (color) { css += selector + '{' + property + ':' + color + '}'; }
        }
        if (colors.error) { css += 'main [role="alert"]{border-inline-start:4px solid ' + colors.error + '}'; }
        if (colors.warning) { css += 'main [role="status"]{border-inline-start:4px solid ' + colors.warning + '}'; }
        rule(colors.task, 'main button:focus-visible,main summary:focus-visible', 'outline-color');
        rule(colors.event, 'main button:hover,main summary:hover', 'border-color');
        rule(colors.all, 'main input[type=checkbox]', 'accent-color');
        rule(colors.neutral, 'main button:disabled', 'border-color');
        rule(colors.ok, 'main [aria-pressed=true]', 'border-color');
        layer.textContent = css;
    }

    function receive(message) {
        if (typeof message === 'string' && message.indexOf('"visu-toolkit-status"') >= 0) {
            try { message = JSON.parse(message); } catch (error) { return false; }
        }
        if (message && message.visuToolkit) {
            apply(message.visuToolkit);
            return false; // Continue with the normal state update after reconnecting.
        }
        if (!message || message.type !== 'visu-toolkit-status') { return false; }
        apply(message.colors || {});
        return true;
    }

    apply(options.visuToolkit || {});
    return toolkit;
};
