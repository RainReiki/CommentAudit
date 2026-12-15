// Check form state without starting a browser or contacting an AI service.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
class Element {
    constructor(id = '') { this.id = id; this.events = {}; this.attributes = {}; this.value = ''; this.hidden = false; }
    addEventListener(name, listener) { (this.events[name] ??= []).push(listener); }
    emit(name, event = {}) { (this.events[name] || []).forEach(fn => fn({ target: this, ...event })); }
    setAttribute(name, value) { this.attributes[name] = value; }
    getAttribute(name) { return this.attributes[name]; }
    focus() { this.focused = true; }
}
const panels = ['connection', 'rules', 'policy', 'system'].map(name => new Element('ca-category-' + name));
const tabs = panels.map(panel => { const tab = new Element('ca-tab-' + panel.id.replace('ca-category-', '')); tab.attributes['aria-controls'] = panel.id; return tab; });
const form = new Element();
form.classList = { add() {} };
const tablist = new Element();
tablist.querySelectorAll = () => tabs;
const group = new Element();
const status = new Element();
const language = new Element(); language.value = 'off';
const ratio = new Element(); ratio.value = '80';
const rate = new Element(); rate.value = '0';
const rateWindow = new Element(); rateWindow.value = '600';
const fields = {
    '.commentaudit-config-tabs': tablist,
    '[name="settingsGroup"]': group,
    '[data-commentaudit-save-status]': status,
    'select[name="englishRuleAction"]': language,
    '[name="englishRatioThreshold"]': ratio,
    '[name="ipRateLimit"]': rate,
    '[name="ipRateWindow"]': rateWindow,
};
panels.forEach(panel => { fields['#' + panel.id] = panel; });
form.querySelector = selector => fields[selector] || null;
const window = new Element();
window.location = { hash: '#ca-category-local' };
window.history = { replaceState(_state, _title, hash) { window.location.hash = hash; } };
const document = { querySelectorAll() { return [form]; }, querySelector() { return null; } };
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../assets/settings.js'), 'utf8'), { document, window, setTimeout });
assert.equal(group.value, 'rules');
assert.equal(panels[1].hidden, false);
assert.equal(panels[0].hidden, true);
assert.equal(ratio.disabled, true);
assert.equal(rateWindow.disabled, true);
window.location.hash = '#ca-category-quota';
window.emit('hashchange');
assert.equal(group.value, 'system');
assert.equal(panels[3].hidden, false);
window.location.hash = '#ca-category-model';
window.emit('hashchange');
assert.equal(group.value, 'connection');
const unsaved = new Element(); unsaved.value = 'keep my unsaved text';
form.emit('input', { target: unsaved });
tabs[1].emit('click');
assert.equal(unsaved.value, 'keep my unsaved text');
assert.equal(group.value, 'rules');
assert.equal(tabs[1].getAttribute('aria-selected'), 'true');
assert.match(status.textContent, /未保存/);
let prevented = false;
window.emit('beforeunload', { preventDefault() { prevented = true; } });
assert.equal(prevented, true);
language.value = 'ai'; rate.value = '5';
form.emit('change', { target: language });
assert.equal(ratio.disabled, false);
assert.equal(rateWindow.disabled, false);
tabs[1].emit('keydown', { key: 'ArrowRight', preventDefault() {} });
assert.equal(group.value, 'policy');
assert.equal(tabs[2].focused, true);
const disclosure = { open: false, parentElement: { closest() { return null; } } };
form.emit('invalid', { target: { closest(selector) { return selector === 'details' ? disclosure : panels[0]; } } });
assert.equal(panels[0].hidden, false);
assert.equal(disclosure.open, true);
form.emit('submit');
prevented = false;
window.emit('beforeunload', { preventDefault() { prevented = true; } });
assert.equal(prevented, false);
console.log('PASS: selected category restores; input survives switching; keyboard navigation and hidden-field validation work.');
console.log('PASS: dependent controls follow rule switches; unsaved changes warn only before saving.');
