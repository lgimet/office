import assert from 'node:assert/strict';
import test from 'node:test';

import { DynamicTable } from '../../public/assets/js/ui/DynamicTable.js';
import { UI } from '../../public/assets/js/ui/UI.js';
import { CustomMultiSelect } from '../../public/assets/js/ui/CustomMultiSelect.js';
import Invoices from '../../public/assets/js/Object/Invoices.js';

class FakeElement {
    constructor(tagName = 'div') {
        this.tagName = tagName.toUpperCase();
        this.nodeType = 1;
        this.children = [];
        this.dataset = {};
        this.style = {};
        this.className = '';
        this.listeners = {};
        this.attributes = {};
        this.classList = {
            add: (...names) => {
                const classes = new Set(this.className.split(/\s+/).filter(Boolean));
                names.forEach((name) => classes.add(name));
                this.className = [...classes].join(' ');
            },
            remove: (...names) => {
                const removed = new Set(names);
                this.className = this.className.split(/\s+/).filter((name) => name && !removed.has(name)).join(' ');
            },
            contains: (name) => this.className.split(/\s+/).includes(name),
        };
    }

    appendChild(child) { this.children.push(child); return child; }
    append(...children) { children.forEach((child) => this.appendChild(child)); }
    replaceChildren(...children) { this.children = []; this._textContent = ''; this.append(...children); }
    addEventListener(name, callback) { (this.listeners[name] ??= []).push(callback); }
    dispatch(name, event = {}) { (this.listeners[name] ?? []).forEach((callback) => callback(event)); }
    focus() {}
    remove() {}
    querySelector(selector) {
        const className = selector.startsWith('.') ? selector.slice(1) : null;
        if (!className) return null;
        return this.children.find((child) => child.classList?.contains(className))
            ?? this.children.map((child) => child.querySelector?.(selector)).find(Boolean)
            ?? null;
    }
    set textContent(value) { this.children = []; this._textContent = String(value); }
    get textContent() { return `${this._textContent ?? ''}${this.children.map((child) => child.textContent ?? '').join('')}`; }
}

class FakeTextNode {
    constructor(value) { this.nodeType = 3; this.textContent = value; }
}

function withFakeDom(run) {
    const oldDocument = globalThis.document;
    const oldSetTimeout = globalThis.setTimeout;
    const body = new FakeElement('body');
    globalThis.document = {
        body,
        createElement: (tagName) => new FakeElement(tagName),
        createTextNode: (value) => new FakeTextNode(String(value)),
        addEventListener() {},
    };
    globalThis.setTimeout = () => 0;
    try { return run(body); }
    finally {
        globalThis.document = oldDocument;
        globalThis.setTimeout = oldSetTimeout;
    }
}

test('UI toast and confirmation keep untrusted messages as text nodes', async () => {
    let confirmation;
    withFakeDom((body) => {
        const hostile = '<img src=x onerror=alert(1)> & "é';
        UI.toast(hostile, 'error');
        const toast = body.children[0];
        assert.equal(toast.children[1].textContent, hostile);
        assert.equal(toast.children.some((child) => child.tagName === 'IMG'), false);

        confirmation = UI.confirm({
            type: 'warning', message: `${hostile}<br>Suite`, yesText: '<svg onload=alert(2)>', noText: 'Annuler',
        });
        const overlay = body.children[1];
        const message = overlay.querySelector('.message');
        assert.equal(message.children[0].textContent, hostile);
        assert.equal(message.children[1].tagName, 'BR');
        assert.equal(message.children[2].textContent, 'Suite');
        assert.equal(overlay.querySelector('.btn-yes').textContent, '<svg onload=alert(2)>');
        assert.equal(message.children.some((child) => child.tagName === 'IMG'), false);
        overlay.querySelector('.btn-yes').dispatch('click');
    });
    assert.equal(await confirmation, true);
});

test('DynamicTable displays API values and formatter strings as text', () => {
    withFakeDom(() => {
        const table = Object.create(DynamicTable.prototype);
        table.options = { formatters: {} };
        const hostile = '<svg onload=alert(1)>';
        const cell = new FakeElement('div');
        table.setCellContent(cell, 'client_name', { client_name: hostile });
        assert.equal(cell.textContent, hostile);
        assert.equal(cell.children.length, 0);

        table.options.formatters.status = () => {
            const badge = document.createElement('span');
            badge.textContent = hostile;
            return badge;
        };
        table.setCellContent(cell, 'status', { status: 'issued' });
        assert.equal(cell.textContent, hostile);
        assert.equal(cell.children[0].tagName, 'SPAN');
    });
});

test('CustomMultiSelect builds badges with text and DOM data attributes', () => {
    withFakeDom(() => {
        const select = Object.create(CustomMultiSelect.prototype);
        select.values = ['" data-x="<svg>'];
        select.options = [{ value: select.values[0], label: '<img src=x onerror=alert(1)> & module' }];
        select.label = new FakeElement('div');
        select.hidden = { value: '' };
        select.renderLabel();

        const badge = select.label.children[0];
        assert.equal(badge.dataset.value, select.values[0]);
        assert.equal(badge.children[0].textContent, '<img src=x onerror=alert(1)> & module');
        assert.equal(badge.children[0].tagName, 'SPAN');
        assert.equal(badge.children.some((child) => child.tagName === 'IMG'), false);
    });
});

test('new invoice line never interpolates the configured tax rate into HTML', () => {
    withFakeDom(() => {
        const row = new FakeElement('div');
        const taxRateInput = { value: '' };
        row.querySelector = (selector) => selector === '[name="tax_rate"]' ? taxRateInput : null;
        const lines = { appendChild() {} };
        const invoice = Object.create(Invoices.prototype);
        Object.defineProperty(invoice, 'bodyRef', { value: {
            invoice_form: { dataset: { defaultTaxRate: '20"><img src=x onerror=alert(1)>' } },
            invoice_lines: lines,
        } });
        invoice.bindLine = () => {};
        invoice.updateLinePositions = () => {};
        invoice.recalculate = () => {};
        globalThis.document.createElement = () => row;

        invoice.addLine();
        assert.equal(taxRateInput.value, '20');
        assert.equal(String(row.innerHTML).includes('<img src=x'), false);
    });
});
