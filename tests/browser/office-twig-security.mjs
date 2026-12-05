import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createServer } from 'node:net';
import { mkdirSync, writeFileSync, chmodSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repo = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const modulesPath = process.env.PLAYWRIGHT_NODE_MODULES;
const evidenceDir = process.env.OFFICE_TWIG_EVIDENCE_DIR;
if (!modulesPath || !evidenceDir || process.env.OFFICE_TWIG_BROWSER_TEST !== '1') {
    throw new Error('Fail closed: set PLAYWRIGHT_NODE_MODULES, OFFICE_TWIG_EVIDENCE_DIR and OFFICE_TWIG_BROWSER_TEST=1');
}
if (!path.resolve(evidenceDir).startsWith('/tmp/')) throw new Error('Evidence must remain under /tmp');
mkdirSync(evidenceDir, { recursive: true, mode: 0o700 });
chmodSync(evidenceDir, 0o700);

const require = createRequire(path.join(modulesPath, 'playwright', 'index.js'));
const { chromium } = require('playwright');
const playwrightVersion = require('playwright/package.json').version;
const browserVersion = '145.0.7632.6';
const stateFile = path.join(evidenceDir, 'state.json');
const results = [];
const externalBlocked = new Set();
const jsErrors = [];
const localHttpErrors = [];
const expectedLocalResponses = [];
const requestLog = [];

writeFileSync(stateFile, JSON.stringify({
    requests: [], clientSaves: [], legacyClientSaves: [], clientTypeSaves: [], invoiceSaves: [],
    paymentAttempts: [], paymentSuccesses: 0, invoiceViewCounts: {},
}), { mode: 0o600 });

const findPort = async () => {
    const server = createServer();
    server.listen(0, '127.0.0.1');
    await once(server, 'listening');
    const port = server.address().port;
    await new Promise((resolve, reject) => server.close((error) => error ? reject(error) : resolve()));
    return port;
};

const port = await findPort();
const baseURL = `http://127.0.0.1:${port}`;
const phpServer = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', path.join(repo, 'public'), path.join(repo, 'tests/browser/router.php')], {
    cwd: repo,
    env: {
        ...process.env,
        OFFICE_TWIG_BROWSER_TEST: '1',
        OFFICE_TWIG_ALLOWED_HOST: `127.0.0.1:${port}`,
        OFFICE_TWIG_EVIDENCE_DIR: evidenceDir,
        OFFICE_TWIG_STATE_FILE: stateFile,
    },
    stdio: ['ignore', 'pipe', 'pipe'],
});
let serverOutput = '';
phpServer.stdout.on('data', (data) => { serverOutput += data.toString(); });
phpServer.stderr.on('data', (data) => { serverOutput += data.toString(); });

let browser;
try {
    const deadline = Date.now() + 10_000;
    while (Date.now() < deadline) {
        try {
            const response = await fetch(baseURL);
            if (response.ok) break;
        } catch { /* wait for PHP's local listener */ }
        await new Promise((resolve) => setTimeout(resolve, 100));
    }
    assert.equal(phpServer.exitCode, null, `local PHP fixture server stopped: ${serverOutput}`);

    browser = await chromium.launch({
        headless: true,
        args: [
            '--disable-background-networking',
            '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1',
        ],
    });
    assert.equal(browser.version(), browserVersion, `unexpected Chromium version ${browser.version()}`);
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    await page.addInitScript(() => { window.__xssMarker = 0; });
    await page.route('**/*', async (route) => {
        const requestURL = new URL(route.request().url());
        if (requestURL.origin !== baseURL) {
            externalBlocked.add(requestURL.origin);
            await route.abort('blockedbyclient');
            return;
        }
        await route.continue();
    });
    page.on('pageerror', (error) => jsErrors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error' && !message.text().startsWith('Failed to load resource:')) jsErrors.push(message.text());
    });
    page.on('request', (request) => {
        if (new URL(request.url()).origin === baseURL) requestLog.push(new URL(request.url()).origin);
    });
    page.on('response', (response) => {
        const responsePath = new URL(response.url()).pathname;
        if (response.status() === 503 && responsePath === '/Invoices/recordPayment') {
            results.push({ id: 'B08_expected_simulated_503', status: 'EXPECTED_FIXTURE_RESPONSE' });
        } else if (response.status() === 409 && responsePath === '/Invoices/recordPayment') {
            expectedLocalResponses.push({ status: response.status(), path: responsePath, reason: 'expected SpotCard collection conflict' });
        } else if (response.status() === 404 && responsePath === '/assets/css/objects/Client/form.css') {
            expectedLocalResponses.push({ status: response.status(), path: responsePath, reason: 'optional stylesheet absent; Core handles failed HEAD probe' });
        } else if (response.status() >= 400 && new URL(response.url()).origin === baseURL) {
            localHttpErrors.push({ status: response.status(), path: responsePath });
        }
    });

    const check = async (id, action) => {
        try {
            await action();
            results.push({ id, status: 'PASS' });
            console.log(`${id} PASS`);
        } catch (error) {
            results.push({ id, status: 'FAIL', message: error.message });
            console.error(`${id} FAIL: ${error.message}`);
            throw error;
        }
    };
    const getState = async () => (await (await page.request.get(`${baseURL}/__test/state`)).json());
    const waitForRequests = async (predicate, minimum, timeout = 5000) => {
        const end = Date.now() + timeout;
        while (Date.now() < end) {
            const state = await getState();
            if (state.requests.filter(predicate).length >= minimum) return state;
            await new Promise((resolve) => setTimeout(resolve, 50));
        }
        const state = await getState();
        assert.ok(state.requests.filter(predicate).length >= minimum, `fixture request not observed; requests=${JSON.stringify(state.requests)}`);
        return state;
    };
    const closeActiveTab = async () => {
        const activeTab = page.locator('.tab.active');
        await activeTab.hover();
        await activeTab.locator('.tab-close').click();
    };
    const hostile = '<img src=x onerror="window.__xssMarker++"> " & Équipe';

    await page.goto(baseURL, { waitUntil: 'domcontentloaded' });
    await page.locator('.nav-item').first().waitFor();

    await check('B01', async () => {
        await page.getByRole('button', { name: 'Clients', exact: true }).click();
        await page.locator('#clients-table').waitFor();
        assert.equal(await page.locator('.window').count(), 1);
        assert.equal(await page.locator('.tab').count(), 1);
        await page.locator('.tab-close').click();
        await page.waitForFunction(() => document.querySelectorAll('.window').length === 0);
        await page.getByRole('button', { name: 'Clients', exact: true }).click();
        await page.locator('#clients-table').waitFor();
        await page.getByRole('button', { name: 'Clients', exact: true }).click();
        await page.waitForTimeout(100);
        assert.equal(await page.locator('.window').count(), 1, 'reopen must not duplicate a window');
        const state = await waitForRequests((r) => r.path === '/Clients/list', 2);
        assert.equal(state.requests.filter((r) => r.path === '/Clients/list').length, 2, 'one list request per actual open');
        assert.equal(await page.locator('.tab').count(), 1);
    });

    await check('B02', async () => {
        const clientRows = page.locator('#clients-table .flex-row:not(.model)');
        await clientRows.first().waitFor();
        assert.equal(await clientRows.first().locator('svg,img').count(), 0);
        assert.equal(await clientRows.first().locator('.cell').first().textContent(), hostile);
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);

        const sortedResponse = page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.pathname === '/Clients/data' && url.searchParams.get('sort') === 'client_name';
        });
        await page.locator('#clients-table [data-sort="client_name"]').click();
        await sortedResponse;
        await waitForRequests((r) => r.path === '/Clients/data' && r.query.sort === 'client_name', 1);
        const searchedResponse = page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.pathname === '/Clients/data' && url.searchParams.get('search') === 'Démo & test';
        });
        await page.locator('#clients-search').fill('Démo & test');
        await searchedResponse;
        await waitForRequests((r) => r.path === '/Clients/data' && r.query.search === 'Démo & test', 1);
        const nextPageResponse = page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.pathname === '/Clients/data' && url.searchParams.get('page') === '2';
        });
        await page.locator('#clients-table .flex-table-body').evaluate((body) => {
            body.scrollTop = body.scrollHeight;
            body.dispatchEvent(new Event('scroll', { bubbles: true }));
        });
        await waitForRequests((r) => r.path === '/Clients/data' && r.query.page === '2', 1);
        await nextPageResponse;

        await page.getByRole('button', { name: 'Types de clients' }).click();
        const typeRows = page.locator('#client-types-table .flex-row:not(.model)');
        await typeRows.first().waitFor();
        assert.equal(await typeRows.first().locator('svg,img').count(), 0);
        assert.equal((await typeRows.first().innerText()).includes(hostile), true);
        await typeRows.first().locator('[data-action="edit"]').click();
        await page.locator('#client-type-dialog[open]').waitFor();
        assert.equal(await page.locator('#client-type-description').inputValue(), hostile);
        await page.locator('#client-type-name').fill('Société testée');
        await page.locator('#client-type-dialog button[value="default"]').click();
        await page.locator('.toast-alert').filter({ hasText: 'Type synthétique enregistré.' }).waitFor();

        await page.getByRole('button', { name: 'Factures' }).click();
        const invoiceRows = page.locator('#invoices-table .flex-row:not(.model)');
        await invoiceRows.first().waitFor();
        assert.equal(await invoiceRows.first().locator('svg,img').count(), 0);
        assert.equal(await page.locator('#invoices-table [data-id="101"] [data-action="edit"]').count(), 0);
        assert.equal(await page.locator('#invoices-table [data-id="202"] [data-action="edit"]').count(), 0, 'external draft is read-only');
        assert.equal(await page.locator('#invoices-table [data-id="202"] [data-action="delete"]').count(), 0);
        await page.locator('#invoices-table [data-id="202"] [data-action="view"]').click();
        await page.locator('.invoice-view__readonly-notice').waitFor();
        assert.equal(await page.locator('.invoice-form').count(), 0);
        await closeActiveTab();
    });

    await check('B03', async () => {
        await page.getByRole('button', { name: 'Clients', exact: true }).click();
        const row = page.locator('#clients-table [data-id="client-101"]');
        await row.locator('[data-action="edit"]').click();
        const category = page.locator('#client-category-select');
        const input = category.locator('.custom-select-input-wrapper input');
        await input.click();
        await category.locator('.custom-select-option').filter({ hasText: 'Catégorie & Société' }).waitFor();
        await input.press('ArrowDown');
        await input.press('Enter');
        assert.equal(await category.locator('input[type="hidden"]').inputValue(), 'cat-1');
        assert.equal(await category.locator('.custom-select-dropdown.active').count(), 0, 'dropdown closes after selection');
    });

    await check('B04', async () => {
        await page.getByRole('button', { name: 'Fiche client legacy' }).click();
        const multi = page.locator('.custom-multi-select');
        await multi.locator('.cms-badge').first().waitFor();
        assert.equal(await multi.locator('.cms-badge').first().textContent(), 'CRM & relation client×');
        const multiLabel = multi.locator('.cms-label');
        const labelBox = await multiLabel.boundingBox();
        await multiLabel.click({ position: { x: labelBox.width - 8, y: labelBox.height / 2 } });
        await multi.locator('.cms-dropdown.open').waitFor();
        const option = multi.locator('.cms-option').filter({ hasText: 'Facturation <svg>' });
        await option.waitFor();
        assert.equal(await multi.locator('svg,img').count(), 0);
        await option.click();
        const values = JSON.parse(await multi.locator('input[type="hidden"]').inputValue());
        assert.deepEqual(values, ['crm', 'billing']);
        await multi.locator('.cms-badge').filter({ hasText: 'CRM & relation client' }).locator('.cms-remove').click();
        assert.deepEqual(JSON.parse(await multi.locator('input[type="hidden"]').inputValue()), ['billing']);
        await page.locator('#client-company').click();
        assert.equal(await multi.locator('.cms-dropdown.open').count(), 0, 'outside click closes the options list');
        await multi.locator('.cms-badge').filter({ hasText: 'Facturation <svg>' }).locator('.cms-remove').click();
        assert.deepEqual(JSON.parse(await multi.locator('input[type="hidden"]').inputValue()), []);
        if (await multi.locator('.cms-dropdown.open').count() === 0) {
            const emptyLabelBox = await multiLabel.boundingBox();
            await multiLabel.click({ position: { x: emptyLabelBox.width - 8, y: emptyLabelBox.height / 2 } });
        }
        await multi.locator('.cms-dropdown.open').waitFor();
        const readdOption = multi.locator('.cms-option[data-value="billing"]');
        await readdOption.waitFor();
        assert.equal(await readdOption.textContent(), 'Facturation <svg>');
        assert.equal(await multi.locator('svg,img').count(), 0);
        await readdOption.click();
        assert.deepEqual(JSON.parse(await multi.locator('input[type="hidden"]').inputValue()), ['billing']);
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);
    });

    await check('B05', async () => {
        await page.evaluate(async (message) => {
            const { UI } = await import('/assets/js/ui/UI.js');
            UI.toast(message, 'error');
            window.__confirmYes = UI.confirm({ type: 'warning', message: `${message}<br>Suite`, yesText: '<svg onload="window.__xssMarker++">Oui', noText: 'Annuler' });
        }, hostile);
        const toast = page.locator('.toast-alert').last();
        assert.equal(await toast.locator('span').textContent(), hostile);
        assert.equal(await toast.locator('img,svg').count(), 0);
        const confirmation = page.locator('.confirm-overlay');
        await confirmation.waitFor();
        assert.equal(await confirmation.locator('.message').textContent(), `${hostile}Suite`);
        assert.equal(await confirmation.locator('.message br').count(), 1);
        assert.equal(await confirmation.locator('.message img,.message svg').count(), 0);
        await confirmation.locator('.btn-yes').click();
        assert.equal(await page.evaluate(async () => await window.__confirmYes), true);

        await page.evaluate(async (message) => {
            const { UI } = await import('/assets/js/ui/UI.js');
            window.__confirmNo = UI.confirm({ type: 'error', message, yesText: 'Oui', noText: '<img src=x>' });
        }, hostile);
        const secondConfirm = page.locator('.confirm-overlay');
        await secondConfirm.waitFor();
        assert.equal(await secondConfirm.locator('.btn-no').textContent(), '<img src=x>');
        await secondConfirm.locator('.btn-no').click();
        assert.equal(await page.evaluate(async () => await window.__confirmNo), false);
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);
    });

    await check('B06', async () => {
        await page.locator('.tab').filter({ hasText: 'Modifier le client' }).click();
        const form = page.locator('#client-form');
        await form.waitFor();
        assert.equal(await form.locator('#client-company-name').inputValue(), hostile);
        assert.equal(await form.locator('img,svg').count(), 0);
        await form.locator('#client-company-name').fill('Client "Démo" & test');
        await form.locator('#client-notes').fill(hostile);
        await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
        await page.locator('.toast-alert').filter({ hasText: 'Client synthétique enregistré.' }).waitFor();
        const state = await getState();
        const saved = state.clientSaves.at(-1);
        assert.equal(saved.company_name, 'Client "Démo" & test');
        assert.equal(saved.notes, hostile);
        assert.equal(saved.csrf, 'browser-test-csrf-next');
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);
    });

    await check('B07', async () => {
        await page.getByRole('button', { name: 'Factures' }).click();
        await page.locator('#invoices-table').waitFor();
        await page.getByRole('button', { name: 'Ajouter une facture' }).click();
        const form = page.locator('#invoice-form');
        await form.waitFor();
        const lineButton = page.locator('#add-invoice-line');
        const rates = ['0', '20', '100', '20"><img src=x onerror="window.__xssMarker++">'];
        for (const rate of rates) {
            await form.evaluate((element, value) => { element.dataset.defaultTaxRate = value; }, rate);
            await lineButton.click();
        }
        const rows = page.locator('#invoice-lines .invoice-line-row');
        assert.equal(await rows.count(), 5);
        assert.deepEqual(await rows.locator('[name="tax_rate"]').evaluateAll((fields) => fields.map((field) => field.value)), ['20.00', '0', '20', '100', '20']);
        assert.equal(await form.locator('img,svg[onload],input[onerror]').count(), 0);

        const clientInput = page.locator('#invoice-client .custom-select-input-wrapper input:not(.custom-select-validator)');
        await clientInput.fill('test');
        const clientOption = page.locator('#invoice-client .custom-select-option').first();
        await clientOption.waitFor();
        assert.equal(await clientOption.textContent(), hostile);
        await clientOption.click();
        await page.locator('#invoice-client-address').waitFor();
        assert.equal(await page.locator('#invoice-client-address').textContent(), '1 rue du Test <img src=x onerror="window.__xssMarker++">');
        assert.equal(await page.locator('.invoice-client-details img').count(), 0);

        const firstLine = rows.first();
        await firstLine.locator('[name="label"]').fill('Ligne synthétique & sûre');
        await firstLine.locator('[name="quantity"]').fill('2');
        await firstLine.locator('[name="unit_price_excl_tax"]').fill('10');
        await firstLine.locator('[name="tax_rate"]').fill('20');
        assert.equal(await page.locator('#invoice-total-ttc').textContent(), '24,00 €');
        await firstLine.locator('.invoice-discount-toggle').click();
        await firstLine.locator('[name="discount_type"]').selectOption('percentage');
        await firstLine.locator('[name="discount_value"]').fill('10');
        assert.equal(await page.locator('#invoice-total-ttc').textContent(), '21,60 €');

        await page.getByRole('button', { name: 'Enregistrer le brouillon' }).click();
        await page.locator('.toast-alert').filter({ hasText: 'Brouillon synthétique enregistré.' }).waitFor();
        const saved = (await getState()).invoiceSaves.at(-1);
        assert.equal(saved.lines[0].label, 'Ligne synthétique & sûre');
        assert.equal(saved.lines[0].discount_type, 'percentage');
        assert.equal(saved.lines.length, 5);
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);
    });

    await check('B08', async () => {
        await page.getByRole('button', { name: 'Factures' }).click();
        await page.locator('#invoices-table').waitFor();
        await page.locator('#invoices-table [data-id="101"] [data-action="view"]').click();
        const paymentForm = page.locator('[data-invoice-payment-form="101"]');
        await paymentForm.waitFor();
        assert.equal(await page.locator('.invoice-payment-card__snapshot').innerText().then((text) => text.includes('10,00 EUR') && text.includes('50,00 EUR')), true);
        assert.equal(await page.locator('.invoice-payment-card__summary').innerText().then((text) => text.includes('10,00 EUR') && text.includes('50,00 EUR')), true);
        const initialKey = await paymentForm.locator('[name="idempotency_key"]').inputValue();
        await paymentForm.locator('[name="amount"]').fill('20.00');
        await paymentForm.locator('[name="external_reference"]').fill(hostile);
        await paymentForm.locator('button[type="submit"]').waitFor();
        await page.evaluate(() => {
            const button = document.querySelector('[data-invoice-payment-form="101"] button[type="submit"]');
            button.click();
            button.click();
        });
        await page.locator('.toast-alert').filter({ hasText: 'Erreur de test <img src=x onerror="window.__xssMarker++">' }).waitFor();
        assert.equal(await page.locator('.toast-alert img').count(), 0);
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);
        const afterFirst = await getState();
        assert.equal(afterFirst.paymentAttempts.length, 1, 'double click while pending produces one request');
        assert.equal(afterFirst.paymentAttempts[0].idempotency_key, initialKey);
        await paymentForm.locator('button[type="submit"]').click();
        await page.locator('.toast-alert').filter({ hasText: 'Règlement synthétique enregistré.' }).waitFor();
        await page.waitForFunction(() => document.querySelector('[data-invoice-payment-form="101"] [name="idempotency_key"]')?.value === 'synthetic-payment-key-2');
        const afterRetry = await getState();
        assert.equal(afterRetry.paymentAttempts.length, 2);
        assert.equal(afterRetry.paymentAttempts[1].idempotency_key, initialKey, 'retry keeps the same idempotency key');
        assert.equal(afterRetry.paymentSuccesses, 1);
        assert.equal(afterRetry.paymentAttempts[1].external_reference, hostile);
        const paymentView = await page.locator('.invoice-payment-card').innerText();
        assert.match(paymentView, /À l’émission — montant déjà payé[\s\S]*10,00 EUR/);
        assert.match(paymentView, /À l’émission — net à payer[\s\S]*50,00 EUR/);
        assert.match(paymentView, /Encaissé[\s\S]*30,00 EUR/);
        assert.match(paymentView, /Reste à payer[\s\S]*30,00 EUR/);

        await closeActiveTab();
        await page.locator('.tab').filter({ hasText: 'Factures' }).click();
        await page.locator('#invoices-table').waitFor();
        await page.locator('#invoices-table [data-id="102"] [data-action="view"]').click();
        await page.locator('.invoice-payment-card__unavailable').waitFor();
        assert.equal(await page.locator('.invoice-payment-card__summary').count(), 0);
        assert.equal(await page.locator('[data-invoice-payment-form]').count(), 0);

        const state = await getState();
        assert.equal(state.invoiceViewCounts['101'], 2, 'successful payment refreshes the real view fragment');
    });

    await check('B09', async () => {
        if (await page.locator('[data-invoice-payment-form="101"]').count() === 0) {
            await closeActiveTab();
            await page.locator('.tab').filter({ hasText: 'Factures' }).click();
            await page.locator('#invoices-table').waitFor();
            await page.locator('#invoices-table [data-id="101"] [data-action="view"]').click();
            await page.locator('.invoice-payment-card').waitFor();
        }
        assert.equal(await page.locator('[onerror],svg[onload],script[onload]').count(), 0, 'no hostile HTML nodes/handlers');
        assert.equal(await page.evaluate(() => window.__xssMarker), 0, 'test marker was never executed');
        assert.equal(await page.locator('.invoice-payment-list svg,.invoice-payment-list img').count(), 0);
        assert.equal((await page.locator('.invoice-payment-list').innerText()).includes(hostile), true, 'hostile reference remains readable literal text');
        assert.equal([...externalBlocked].every((origin) => origin.startsWith('https://')), true);
        assert.equal([...externalBlocked].some((origin) => ['https://api.devsys.fr', 'https://office.devsys.fr', 'https://login.devsys.fr'].includes(origin)), false);
        assert.equal(requestLog.every((origin) => origin === baseURL), true, 'only localhost requests reached the browser network stack');
    });

    await check('B10', async () => {
        await page.getByRole('button', { name: 'Factures' }).click();
        await page.locator('#invoices-table').waitFor();
        await page.locator('#invoices-table [data-id="101"] [data-action="view"]').click();
        await page.locator('.invoice-payment-card').waitFor();
        await page.locator('.toast-alert.show').last().waitFor({ state: 'hidden', timeout: 7000 }).catch(() => {});
        await page.screenshot({ path: path.join(evidenceDir, 'desktop.png'), fullPage: true });
        const desktop = await page.locator('.invoice-view').boundingBox();
        assert.ok(desktop && desktop.width > 700);
        await page.setViewportSize({ width: 768, height: 1024 });
        await page.waitForTimeout(200);
        const mobile = await page.locator('.invoice-view').boundingBox();
        assert.ok(mobile && mobile.width <= 768 && mobile.x + mobile.width <= 768, 'invoice view remains within the narrow viewport');
        assert.ok(await page.locator('.window.active .window-body').evaluate((body) => body.scrollWidth <= body.clientWidth), 'outer window has no horizontal overflow');
        await page.screenshot({ path: path.join(evidenceDir, 'mobile.png'), fullPage: true });
        assert.equal(await page.locator('.invoice-payment-card').isVisible(), true);
        assert.equal(await page.evaluate(() => window.__xssMarker), 0);
    });

    await check('B11', async () => {
        await page.getByRole('button', { name: 'Factures' }).click();
        await page.locator('#invoices-table').waitFor();
        await page.locator('#invoices-table [data-id="103"] [data-action="view"]').click();
        const form = page.locator('[data-invoice-payment-form="103"]');
        await form.waitFor();
        await form.locator('[name="amount"]').fill('60.00');
        await form.locator('button[type="submit"]').click();
        await page.locator('.toast-alert').filter({ hasText: 'réservée à la collecte SpotCard' }).waitFor();
        const activeInvoice = page.locator('.window.active');
        await activeInvoice.locator('.invoice-payment-card').filter({ hasText: 'Collecte gérée par SpotCard' }).waitFor();
        assert.equal(await activeInvoice.locator('[data-invoice-payment-form="103"]').count(), 0, '409 refreshes the journal and removes the stale manual form');
        assert.equal(await activeInvoice.locator('.invoice-payment-card__summary').innerText().then((text) => text.includes('60,00 EUR')), true, 'the refreshed journal displays the server balance');
        const state = await getState();
        assert.equal(state.paymentAttempts.at(-1).id, '103');
        assert.equal(state.collectionConflict, true);
    });

    assert.deepEqual(jsErrors, [], `browser errors: ${JSON.stringify(jsErrors)}`);
    assert.deepEqual(localHttpErrors, [], `unexpected local HTTP errors: ${JSON.stringify(localHttpErrors)}`);
    const finalState = await getState();
    writeFileSync(path.join(evidenceDir, 'results.json'), JSON.stringify({
        date: new Date().toISOString(), playwrightVersion, chromiumVersion: browser.version(),
        baseURL, tests: results, externalOriginsBlocked: [...externalBlocked],
        javascriptErrors: jsErrors, localHttpErrors, expectedLocalResponses, outgoingOriginsReached: [...new Set(requestLog)],
        requestCounts: finalState.requests.reduce((acc, item) => { acc[item.path] = (acc[item.path] || 0) + 1; return acc; }, {}),
        paymentAttemptCount: finalState.paymentAttempts.length,
        successfulPaymentCount: finalState.paymentSuccesses,
    }, null, 2), { mode: 0o600 });
    console.log(`BROWSER_RESULT ${path.join(evidenceDir, 'results.json')}`);
    console.log(`SCREENSHOTS ${path.join(evidenceDir, 'desktop.png')} ${path.join(evidenceDir, 'mobile.png')}`);
    console.log(`EXTERNAL_BLOCKED ${[...externalBlocked].join(',') || 'none'}`);
    console.log(`PAGE_ERRORS ${jsErrors.length}; LOCAL_HTTP_ERRORS ${localHttpErrors.length}`);
} catch (error) {
    writeFileSync(path.join(evidenceDir, 'failure.json'), JSON.stringify({
        error: error.stack || error.message,
        tests: results,
        externalOriginsBlocked: [...externalBlocked],
        javascriptErrors: jsErrors,
        localHttpErrors,
        expectedLocalResponses,
        serverOutput: serverOutput.slice(-5000),
    }, null, 2), { mode: 0o600 });
    console.error(`FAILURE_EVIDENCE ${path.join(evidenceDir, 'failure.json')}`);
    throw error;
} finally {
    if (browser) await browser.close();
    phpServer.kill('SIGTERM');
    await once(phpServer, 'exit').catch(() => {});
}
