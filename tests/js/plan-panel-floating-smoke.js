const assert = require('assert');
const {
    FakeButton,
    FakeElement,
    createElementMap,
    installDocument,
} = require('../../../test-harness/js/helpers/fake-dom.js');

global.Element = FakeElement;
global.CSS = { escape: String };
global.window = { FlzPlaner: {} };

const elements = createElementMap([
    'flz-planer-panel',
    'flz-planer-workload-overlay',
]);
const documentFake = installDocument(elements);

require('../../js/components/plan-panel.js');

const panelEl = elements.get('flz-planer-panel');

const picker = new FakeElement();
picker.hidden = false;
const trigger = new FakeButton({ action: 'open-assignment-picker', slotId: '7' });
trigger.setAttribute('aria-expanded', 'true');
const editor = new FakeElement();
editor.hidden = false;
const preferencePanel = new FakeElement();
preferencePanel.hidden = false;
panelEl.queryAllResults.set('[data-assignment-picker]', [picker]);
panelEl.queryAllResults.set('[data-assignment-trigger]', [trigger]);
panelEl.queryAllResults.set('.flz-planer-shift-note-editor', [editor]);
panelEl.queryAllResults.set('.flz-planer-preference-panel', [preferencePanel]);

const chip = new FakeElement();
chip.queryResults.set('.flz-planer-preference-panel', preferencePanel);
chip.closest = selector => (selector === '[data-candidate-chip]' ? chip : null);

const actions = [];
const panel = new window.FlzPlaner.PlanPanel({
    byId: id => elements.get(id) || null,
    renderMonth: () => '',
    renderWorkload: () => '',
    renderSettings: () => '',
    addShiftRow() {},
    removeShiftRow() {},
    collectShifts() { return []; },
    openAssignmentPicker() {},
    onAction: async button => { actions.push(button.dataset.action); },
    onSaveSettings: async () => {},
    onSavePersonalWorkload: async () => {},
    onSavePersonalRegularShifts: async () => {},
});

(async () => {
    // "+ ich" muss auch funktionieren, während noch ein Picker/Editor offen ist; diese werden geschlossen.
    await panel.handleClick({ target: new FakeButton({ action: 'add-self', slotId: '9' }) });
    assert.deepStrictEqual(actions, ['add-self'], '"+ ich" muss trotz offenem Fenster ausgeführt werden.');
    assert.strictEqual(picker.hidden, true, 'Ein offener Assignment-Picker muss vor der Aktion geschlossen werden.');
    assert.strictEqual(trigger.getAttribute('aria-expanded'), 'false', 'Der Picker-Trigger muss aria-expanded zurücksetzen.');
    assert.strictEqual(editor.hidden, true, 'Ein offener Notiz-Editor muss vor der Aktion geschlossen werden.');
    assert.strictEqual(preferencePanel.hidden, true, 'Ein offenes Aktions-Popup (Stern/Rettungsring/Info) muss vor der Aktion geschlossen werden.');

    // Nach dem Schließen eines Fensters (außerhalb geklickt) muss ein erneuter "+ ich"-Klick sofort reagieren.
    picker.hidden = false;
    trigger.setAttribute('aria-expanded', 'true');
    documentFake.listeners.click({ target: new FakeElement('outside') });
    assert.strictEqual(picker.hidden, true, 'Klick außerhalb eines offenen Pickers muss diesen schließen.');
    await panel.handleClick({ target: new FakeButton({ action: 'add-self', slotId: '10' }) });
    assert.deepStrictEqual(actions, ['add-self', 'add-self'], '"+ ich" muss nach dem Schließen eines Fensters erneut funktionieren.');

    // Escape schließt offene Fenster ebenfalls.
    picker.hidden = false;
    preferencePanel.hidden = false;
    documentFake.listeners.keydown({ key: 'Escape' });
    assert.strictEqual(picker.hidden, true, 'Escape muss offene Picker schließen.');
    assert.strictEqual(preferencePanel.hidden, true, 'Escape muss offene Aktions-Popups schließen.');

    // Klick auf den Chip-Körper schaltet das Aktions-Popup wieder auf.
    preferencePanel.hidden = true;
    await panel.handleClick({ target: chip });
    assert.strictEqual(preferencePanel.hidden, false, 'Klick auf den Chip muss das geschlossene Aktions-Popup wieder öffnen.');
    await panel.handleClick({ target: chip });
    assert.strictEqual(preferencePanel.hidden, true, 'Erneuter Chip-Klick muss das Aktions-Popup wieder schließen.');
    // Klick innerhalb des Chips darf das Popup nicht über den Dokument-Listener schließen.
    preferencePanel.hidden = false;
    documentFake.listeners.click({ target: chip });
    assert.strictEqual(preferencePanel.hidden, false, 'Klick innerhalb des Chips darf das Aktions-Popup nicht schließen.');

    console.log('FlzPlaner floating surfaces smoke passed.');
})();
