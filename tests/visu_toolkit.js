'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const window = {};
const sheet = {};
const document = { createElement: () => sheet, head: { appendChild() {} } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../libs/echarts-toolkit.js'), 'utf8'), {window, document});
const auto = {seriesColors: ['#FFFFFF', '#112233'], accent: '#334455', background: '#AAAAAA'};
const options = {echartsThemes: {auto}, visuToolkit: {info: '#123456', blue: '#ABCDEF', warning: '#CCAA33'}};
const toolkit = window.SYMC_ECHARTS_TOOLKIT({options});
assert.equal(options.echartsThemes.auto.accent, '#123456');
assert.equal(options.echartsThemes.auto.background, auto.background);
assert.deepEqual(Array.from(options.echartsThemes.auto.seriesColors.slice(0, 2)), ['#ABCDEF', '#112233']);
assert.match(sheet.textContent, /#CCAA33/);
assert.equal(toolkit.receive({status:'ready', chart:{}}), false);
assert.equal(toolkit.receive('{broken'), false);
assert.equal(toolkit.receive(JSON.stringify({type:'visu-toolkit-status', colors:{
    '--visu-toolkit-green': '#009944', '--visu-toolkit-error': '#123456;}body{display:none', '--visu-toolkit-blue': '#000000'
}})), true);
assert.equal(toolkit.series[1], '#009944');
assert.equal(toolkit.series[0], '#000000');
assert.equal(options.echartsThemes.auto.accent, auto.accent);
assert.doesNotMatch(sheet.textContent, /display|#CCAA33/);
assert.equal(toolkit.receive({status:'ready', visuToolkit:{blue:'#123ABC'}}), false);
assert.equal(toolkit.series[0], '#123ABC');
assert.equal(toolkit.receive({type:'visu-toolkit-status',colors:{
    '--visu-toolkit-info': '#FF1111', '--visu-toolkit-design-accent': '#00CDAB',
    '--visu-toolkit-selection': '#00CDAB', '--visu-toolkit-selection-text': '#000000'
},theme:{'--symc-background':'#FFFFFF','--symc-text':'#112233'}}), true);
assert.equal(options.echartsThemes.auto.accent, '#00CDAB');
assert.equal(options.echartsThemes.auto.background, '#FFFFFF');
assert.match(sheet.textContent, /focus-visible.*outline-color:#00CDAB/);
assert.match(sheet.textContent, /aria-pressed=true.*color:#000000/);
assert.equal(toolkit.receive({type:'visu-toolkit-status',colors:{}}), true);
assert.equal(sheet.textContent, '');
assert.equal(toolkit.series, null);
assert.deepEqual({...options.echartsThemes.auto}, auto);
assert.deepEqual(auto.seriesColors, ['#FFFFFF', '#112233']);
console.log('Chart toolkit palette changes, missing colors and theme restoration verified.');
