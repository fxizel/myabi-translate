const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = readFileSync(join(__dirname, '../../public/js/catalogue-search.js'), 'utf8');

function fixture() {
    const control = properties => ({ listeners: {}, addEventListener(type, fn) { this.listeners[type] = fn; }, ...properties });
    const mode = control({ value: 'prefix' });
    const query = control({ value: '' });
    const sort = control({ disabled: false, value: 'key' });
    const help = { dataset: { short: 'short', quoted: 'quoted' }, getAttribute: name => name };
    const recent = { dataset: { usualLabel: 'usual', relevanceLabel: 'relevance' } };
    const form = { elements: { search_mode: mode, q: query, sort }, querySelector: selector => selector === '[data-search-help]' ? help : recent };
    vm.runInNewContext(source, { document: { querySelectorAll: () => [form] } });

    return { mode, query, sort, help, recent };
}

test('only the approximate mode selects relevance and disables the usual sort', () => {
    const { mode, sort, recent } = fixture();
    assert.equal(sort.disabled, false);
    mode.value = 'approximate';
    mode.listeners.change();
    assert.equal(sort.disabled, true);
    assert.equal(sort.value, 'updated');
    assert.equal(recent.textContent, 'relevance');
    mode.value = 'text_prefix';
    mode.listeners.change();
    assert.equal(sort.disabled, false);
    assert.equal(sort.value, 'key');
    assert.equal(recent.textContent, 'usual');
});

test('approximate help supports Unicode and the starts-with mode treats quotes literally', () => {
    const { mode, query, help } = fixture();
    mode.value = 'approximate';
    query.value = 'é 日';
    query.listeners.input();
    assert.equal(help.textContent, 'short');
    query.value = 'é 日本';
    query.listeners.input();
    assert.equal(help.textContent, 'data-mode-approximate');
    query.value = '"dosier"';
    query.listeners.input();
    assert.equal(help.textContent, 'quoted');
    mode.value = 'text_prefix';
    mode.listeners.change();
    assert.equal(help.textContent, 'data-mode-text-prefix');
});
