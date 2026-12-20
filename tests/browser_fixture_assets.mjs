import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { Server } from 'node:http';
import { mock } from 'node:test';

const fixtures = [
    'bar_category', 'bar_history', 'bar_polar', 'bar_waterfall', 'boxplot', 'calendar',
    'calendar_pie', 'candlestick', 'funnel', 'gauge_multi', 'graph', 'heatmap', 'hierarchy',
    'ipsview_transport', 'parallel', 'pictorial_bar', 'pie', 'radar', 'scatter',
    'state_timeline', 'theme_river', 'tree'
];
const alternates = { graph: 'z2m', hierarchy: 'sunburst', tree: 'health' };
const rendererNames = { bar_history: 'cartesian', bar_polar: 'polar', bar_waterfall: 'cartesian', gauge_multi: 'gauge',
    ipsview_transport: 'cartesian' };
const script = path => '<script>' + readFileSync(new URL('../libs/' + path, import.meta.url), 'utf8') + '</script>';
const interaction = script('helper/visualization/interaction.min.js');

// Exercise the actual page builders without binding their overlapping demo ports.
async function loadFixture(name) {
    const listen = mock.method(Server.prototype, 'listen', function () { return this; });
    try {
        await import('./' + name + '_browser.mjs');
        assert.equal(listen.mock.callCount(), 1, name);
        return listen.mock.calls[0].this;
    } finally {
        listen.mock.restore();
    }
}

let checked = 0;
for (const name of fixtures) {
    const server = await loadFixture(name);
    const transport = name === 'ipsview_transport';
    for (const family of ['', alternates[name]].filter(value => value !== undefined)) {
        const renderer = name === 'hierarchy' ? family || 'treemap' : rendererNames[name] || name.replaceAll('_', '-');
        const runtime = script('echarts/6.1.0/echarts.' + renderer + '.min.js');
        for (const mode of transport ? ['ipsview'] : ['symcon', 'ipsview']) {
            const url = transport ? '/' : '/chart?mode=' + mode + '&family=' + family;
            const label = name + ' ' + url;
            let html;
            server.emit('request', { url, headers: {} }, {
                setHeader() {}, writeHead() {}, end(body) { html = body; }
            });
            if (transport) {
                const encoded = html.match(/src="data:text\/html;base64,([^"]+)"/);
                assert.ok(encoded, label);
                html = Buffer.from(encoded[1], 'base64').toString('utf8');
            }
            const bootstrap = html.indexOf('window.SYMC_VISUALIZATION =');
            for (const [asset, tag] of [['interaction', interaction], [renderer, runtime]]) {
                const start = html.indexOf(tag);
                assert.ok(start >= 0 && start < bootstrap, label + ': missing or late ' + asset + ' script');
                assert.equal(html.lastIndexOf(tag), start, label + ': duplicate ' + asset + ' script');
            }
            checked++;
        }
    }
}
console.log('Verified local renderer and interaction scripts in ' + checked + ' browser fixture pages.');
