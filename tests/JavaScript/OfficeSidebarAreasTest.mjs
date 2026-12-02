import assert from 'node:assert/strict';
import test from 'node:test';

import { toggleOfficeArea } from '../../resources/js/shared/office-sidebar-areas.js';

function area(key, expanded = false) {
    const attrs = { 'aria-expanded': String(expanded), 'data-domain-key': key };
    return {
        key,
        panel: { inert: !expanded },
        getAttribute: (name) => attrs[name] ?? null,
        setAttribute: (name, value) => { attrs[name] = String(value); },
    };
}

function sidebar(openKey) {
    const buttons = ['materia-prima', 'frigorifico', 'materiales', 'consultas', 'gerencia', 'administracion']
        .map((key) => area(key, key === openKey));
    return { buttons, panelOf: (button) => button.panel, get: (key) => buttons.find((button) => button.key === key) };
}

const expanded = (buttons) => buttons.filter((button) => button.getAttribute('aria-expanded') === 'true').map((button) => button.key);

test('abrir otra área pliega la actual: un área abierta a la vez', () => {
    const { buttons, panelOf, get } = sidebar('materiales');

    assert.equal(toggleOfficeArea(buttons, get('frigorifico'), panelOf), true);

    assert.deepEqual(expanded(buttons), ['frigorifico']);
    assert.equal(get('frigorifico').panel.inert, false);
    assert.equal(get('materiales').panel.inert, true);
});

test('tocar el área abierta la pliega y todas quedan inertes', () => {
    const { buttons, panelOf, get } = sidebar('materiales');

    assert.equal(toggleOfficeArea(buttons, get('materiales'), panelOf), false);

    assert.deepEqual(expanded(buttons), []);
    assert.ok(buttons.every((button) => button.panel.inert));
});

test('se puede volver a abrir un área plegada', () => {
    const { buttons, panelOf, get } = sidebar(null);

    toggleOfficeArea(buttons, get('administracion'), panelOf);

    assert.deepEqual(expanded(buttons), ['administracion']);
    assert.equal(get('administracion').panel.inert, false);
});
