<?php

declare(strict_types=1);

use App\Core\BaseController;
use Twig\Environment;

$repo = realpath(dirname(__DIR__, 2));
$public = realpath($repo . '/public');
$statePath = getenv('OFFICE_TWIG_STATE_FILE') ?: '';
$evidenceDir = getenv('OFFICE_TWIG_EVIDENCE_DIR') ?: '';

$allowedHost = getenv('OFFICE_TWIG_ALLOWED_HOST') ?: '';
if (!$allowedHost || ($_SERVER['HTTP_HOST'] ?? '') !== $allowedHost) {
    http_response_code(400);
    exit;
}
if (!$repo || !$public || getenv('OFFICE_TWIG_BROWSER_TEST') !== '1'
    || !$statePath || !$evidenceDir
    || !str_starts_with($statePath, rtrim($evidenceDir, '/') . '/')) {
    http_response_code(403);
    exit;
}

require $repo . '/vendor/autoload.php';

$controller = new BaseController();
$twigProperty = new ReflectionProperty(BaseController::class, 'twig');
/** @var Environment $twig */
$twig = $twigProperty->getValue($controller);

function renderFixture(string $name, array $context = []): string
{
    global $twig;
    return $twig->render($name, $context + [
        'csrf' => 'browser-test-";</script><img src=x onerror="window.__xssMarker++">',
        'random' => 123456,
    ]);
}

function readFixtureState(): array
{
    global $statePath;
    $handle = fopen($statePath, 'c+');
    if (!$handle) throw new RuntimeException('fixture state unavailable');
    flock($handle, LOCK_EX);
    $state = json_decode(stream_get_contents($handle) ?: '{}', true) ?: [];
    flock($handle, LOCK_UN);
    fclose($handle);
    return $state;
}

function writeFixtureState(array $state): void
{
    global $statePath;
    $handle = fopen($statePath, 'c+');
    if (!$handle) throw new RuntimeException('fixture state unavailable');
    flock($handle, LOCK_EX);
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($state, JSON_THROW_ON_ERROR));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
}

function jsonResponse(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    exit;
}

function appResponse(string $object, string $action, string $title, string $template, array $context = [], array $data = [], ?string $id = null): never
{
    jsonResponse([
        'success' => true,
        'object' => $object,
        'action' => $action,
        'title' => $title,
        'id' => $id,
        'csrf' => 'browser-test-csrf-next',
        'data' => $data,
        'html' => renderFixture($template, $context),
    ]);
}

function recordRequest(string $path, array $body = [], array $query = []): void
{
    $state = readFixtureState();
    $state['requests'][] = ['path' => $path, 'body' => $body, 'query' => $query];
    writeFixtureState($state);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$staticPath = realpath($public . $path);
if (in_array($method, ['GET', 'HEAD'], true) && $staticPath && str_starts_with($staticPath, $public . DIRECTORY_SEPARATOR) && is_file($staticPath)) return false;

if ($path === '/__test/state' && $method === 'GET') {
    jsonResponse(readFixtureState());
}

if ($path === '/' && $method === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    echo renderFixture('DashboardController/dashboard.twig', [
        'user' => [
            'tenant_name' => 'Tenant test <svg onload="window.__xssMarker++"> & Démo',
            'initials' => 'TT', 'firstname' => 'Test', 'lastname' => 'Navigateur', 'role' => 'Administrateur',
        ],
        'menuItems' => [[
            'icon' => 'bi-grid', 'label' => 'Gestion', 'open' => true,
            'items' => [
                ['action' => 'Clients.list', 'icon' => 'bi-people', 'label' => 'Clients'],
                ['action' => 'ClientTypes.list', 'icon' => 'bi-tags', 'label' => 'Types de clients'],
                ['action' => 'Invoices.list', 'icon' => 'bi-receipt', 'label' => 'Factures'],
                ['action' => 'Client.form', 'icon' => 'bi-person-vcard', 'label' => 'Fiche client legacy'],
            ],
        ]],
    ]);
    exit;
}

$body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$query = $_GET;
recordRequest($path, $method === 'POST' ? $body : [], $method === 'GET' ? $query : []);

$hostile = '<img src=x onerror="window.__xssMarker++"> " & Équipe';
$rows = match ($path) {
    '/Clients/data' => [
        ['id' => 'client-101', 'client_name' => $hostile, 'client_category_name' => 'Catégorie & Société', 'legal_type_name' => 'Société', 'contact_name' => 'Zoë', 'email' => 'demo@example.invalid', 'phone' => '0102030405', 'city' => 'Lyon', 'status' => '<svg onload="window.__xssMarker++">'],
        ['id' => 'client-102', 'client_name' => 'Client secondaire', 'client_category_name' => 'Autre', 'legal_type_name' => 'Association', 'contact_name' => '', 'email' => '', 'phone' => '', 'city' => 'Paris', 'status' => 'active'],
    ],
    '/ClientTypes/data' => [
        ['id' => 'type-1', 'name' => 'Société', 'slug' => 'societe', 'description' => $hostile, 'position' => 1, 'is_active' => 1],
        ['id' => 'type-2', 'name' => 'Association', 'slug' => 'association', 'description' => 'Texte normal', 'position' => 2, 'is_active' => 0],
    ],
    '/Invoices/data' => [
        ['id' => 101, 'reference' => 'FAC-TEST', 'client_name' => $hostile, 'issue_date' => '2026-12-01', 'due_date' => '2026-12-16', 'subtotal_excl_tax' => '50.00', 'tax_total' => '10.00', 'total_incl_tax' => '60.00', 'status' => 'issued', 'api_mode' => true, 'can_edit' => false, 'can_delete' => false],
        ['id' => 102, 'reference' => 'JOURNAL-INACCESSIBLE', 'client_name' => 'Journal indisponible', 'issue_date' => '2026-12-01', 'due_date' => '', 'subtotal_excl_tax' => '50.00', 'tax_total' => '10.00', 'total_incl_tax' => '60.00', 'status' => 'issued', 'api_mode' => true, 'can_edit' => false, 'can_delete' => false],
        ['id' => 103, 'reference' => 'COLLECTION-CONFLICT', 'client_name' => 'Collecte SpotCard synthétique', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-16', 'subtotal_excl_tax' => '50.00', 'tax_total' => '10.00', 'total_incl_tax' => '60.00', 'status' => 'issued', 'api_mode' => true, 'can_edit' => false, 'can_delete' => false],
        ['id' => 202, 'reference' => 'BROUILLON-TEST', 'client_name' => 'Brouillon externe synthétique', 'issue_date' => '2026-12-01', 'due_date' => '', 'subtotal_excl_tax' => '0.00', 'tax_total' => '0.00', 'total_incl_tax' => '0.00', 'status' => 'draft', 'api_mode' => true, 'can_edit' => false, 'can_delete' => false],
    ],
    default => null,
};
if ($path === '/Clients/data' && is_array($rows)) {
    for ($id = 103; $id <= 140; $id++) {
        $rows[] = [
            'id' => 'client-' . $id, 'client_name' => 'Client synthétique ' . $id,
            'client_category_name' => 'Catégorie test', 'legal_type_name' => 'Société',
            'contact_name' => 'Contact test', 'email' => 'test' . $id . '@example.invalid',
            'phone' => '', 'city' => 'Lyon', 'status' => 'active',
        ];
    }
}

if ($path === '/Clients/categories') jsonResponse(['success' => true, 'data' => [['id' => 'cat-1', 'label' => 'Catégorie & Société', 'slug' => 'autre']]]);
if ($path === '/Clients/legalTypes') jsonResponse(['success' => true, 'data' => [['id' => 'company', 'label' => 'Société']]]);
if ($path === '/Clients/statuses') jsonResponse(['success' => true, 'data' => [['id' => 'active', 'label' => 'Actif']]]);
if ($path === '/Client/options') {
    $items = ($_GET['type'] ?? '') === 'activities'
        ? [['id' => 'crm', 'label' => 'CRM & relation client'], ['id' => 'billing', 'label' => 'Facturation <svg>']]
        : [['id' => 'fr', 'label' => 'France'], ['id' => 'be', 'label' => 'Belgique']];
    jsonResponse(['success' => true, 'data' => $items]);
}
if ($path === '/Invoices/clientOptions') {
    jsonResponse(['success' => true, 'data' => [['id' => 'client-synthetic', 'label' => $hostile], ['id' => 'client-other', 'label' => 'Client Démo']]]);
}
if ($path === '/Invoices/clientDetails') {
    jsonResponse(['success' => true, 'data' => [[
        'address_line1' => '1 rue du Test <img src=x onerror="window.__xssMarker++">',
        'postal_code' => '69000', 'city' => 'Lyon & Ville', 'phone' => '0102030405',
        'email' => 'demo@example.invalid',
    ]]]);
}

if ($method === 'GET' && in_array($path, ['/Clients/data', '/ClientTypes/data', '/Invoices/data'], true)) {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    if ($path === '/Clients/data') {
        $rows = array_slice($rows, ($page - 1) * 20, 20);
    }
    $pages = $path === '/Clients/data' ? 2 : 1;
    jsonResponse(['success' => true, 'data' => ['rows' => $rows, 'pages' => $pages, 'page' => $page, 'per_page' => 25, 'total' => count($rows)]]);
}

if ($path === '/Clients/list' && $method === 'POST') appResponse('Clients', 'list', 'Clients', 'Clients/list.twig');
if ($path === '/ClientTypes/list' && $method === 'POST') appResponse('ClientTypes', 'list', 'Types de clients', 'ClientTypes/list.twig');
if ($path === '/Invoices/list' && $method === 'POST') appResponse('Invoices', 'list', 'Factures', 'Invoices/list.twig');

if ($path === '/Clients/form' && $method === 'POST') {
    appResponse('Clients', 'form', 'Modifier le client', 'Clients/form.twig', [
        'client' => [
            'id' => 'client-101', 'company_name' => $hostile, 'legal_name' => 'Démo & Fils',
            'client_category_id' => 'cat-1', 'legal_type' => 'company', 'status' => 'active',
            'email' => 'demo@example.invalid', 'phone' => '', 'city' => 'Lyon', 'country_code' => 'FR',
            'notes' => $hostile,
        ],
        'etag' => 'synthetic-etag',
        'source_access' => ['etag' => 'synthetic-source-etag', 'sources' => [], 'can_manage' => true],
    ], [], 'client-101');
}
if ($path === '/Clients/save' && $method === 'POST') {
    $state = readFixtureState();
    $state['clientSaves'][] = $body;
    writeFixtureState($state);
    jsonResponse(['success' => true, 'object' => 'Clients', 'action' => 'save', 'id' => 'client-101', 'toast' => 'Client synthétique enregistré.', 'data' => ['etag' => 'synthetic-etag-next']]);
}
if ($path === '/ClientTypes/save' && $method === 'POST') {
    $state = readFixtureState();
    $state['clientTypeSaves'][] = $body;
    writeFixtureState($state);
    jsonResponse(['success' => true, 'object' => 'ClientTypes', 'action' => 'save', 'toast' => 'Type synthétique enregistré.']);
}

if ($path === '/Client/form' && $method === 'POST') {
    appResponse('Client', 'form', 'Fiche client', 'Client/form.twig', [
        'client' => ['company' => $hostile, 'email' => 'demo@example.invalid', 'country' => 'fr', 'notifications' => true],
        'modules_json' => json_encode(['crm'], JSON_THROW_ON_ERROR),
    ]);
}
if ($path === '/Client/update' && $method === 'POST') {
    $state = readFixtureState();
    $state['legacyClientSaves'][] = $body;
    writeFixtureState($state);
    jsonResponse(['success' => true, 'object' => 'Client', 'action' => 'update', 'toast' => 'Fiche synthétique enregistrée.']);
}

if ($path === '/Invoices/form' && $method === 'POST') {
    $tax = $body['id'] ? '20.00' : '20.00';
    appResponse('Invoices', 'form', 'Nouvelle facture', 'Invoices/form.twig', [
        'invoice' => null,
        'lines' => [],
        'defaults' => ['tax_rate' => $tax, 'payment_terms' => 'Sous 15 jours', 'payment_terms_code' => 'days_15', 'payment_method' => 'Virement', 'currency' => 'EUR'],
        'today' => '2026-12-01',
        'api_mode' => true, 'api_writable' => true, 'api_can_issue' => false,
        'api_amounts' => [], 'api_editor_context' => 'synthetic-editor-context', 'api_issue_context' => '', 'api_creation_context' => 'synthetic-create-context',
        'business_reference_pattern' => '', 'business_reference_locked' => false,
        'business_reference_source_label' => 'Test', 'business_reference_prefix' => '',
    ], ['api_mode' => true, 'api_writable' => true, 'api_can_issue' => false]);
}
if ($path === '/Invoices/save' && $method === 'POST') {
    $state = readFixtureState();
    $state['invoiceSaves'][] = $body;
    writeFixtureState($state);
    jsonResponse(['success' => true, 'object' => 'Invoices', 'action' => 'save', 'id' => 303, 'toast' => 'Brouillon synthétique enregistré.', 'data' => ['api_mode' => true, 'api_totals' => ['subtotal_excl_tax' => '20.00', 'discount_total_excl_tax' => '0.00', 'tax_total' => '4.00', 'total_incl_tax' => '24.00']]]);
}

if ($path === '/Invoices/view' && $method === 'POST') {
    $state = readFixtureState();
    $id = (int) ($body['id'] ?? 101);
    if ($id === 102) {
        appResponse('Invoices', 'view', 'Facture avec journal indisponible', 'Invoices/view.twig', [
            'invoice' => ['id' => $id, 'status' => 'issued', 'invoice_number' => 'TEST-2026-002', 'source_app' => 'devsys', 'client_name' => 'Client synthétique', 'issue_date' => '2026-12-01', 'issued_at' => '2026-12-01', 'due_date' => '', 'payment_terms' => '', 'payment_method' => 'Virement', 'currency' => 'EUR', 'subtotal_excl_tax' => 50.0, 'discount_total_excl_tax' => 0.0, 'tax_total' => 10.0, 'total_incl_tax' => 60.0, 'paid_at_issue' => null, 'amount_due_at_issue' => null],
            'lines' => [], 'api_mode' => true, 'pdf_enabled' => true, 'pdf_available' => true, 'facturx_enabled' => false,
            'payment_journal' => null, 'payment_journal_unavailable' => true,
        ], [], (string) $id);
    }
    if ($id === 202) {
        appResponse('Invoices', 'view', 'Brouillon externe', 'Invoices/view.twig', [
            'invoice' => ['id' => $id, 'status' => 'draft', 'invoice_number' => null, 'source_app' => 'spotcard', 'client_name' => 'Brouillon externe synthétique', 'issue_date' => '2026-12-01', 'issued_at' => null, 'due_date' => '', 'payment_terms' => '', 'payment_method' => 'Virement', 'currency' => 'EUR', 'subtotal_excl_tax' => 0.0, 'discount_total_excl_tax' => 0.0, 'tax_total' => 0.0, 'total_incl_tax' => 0.0, 'paid_at_issue' => null, 'amount_due_at_issue' => null],
            'lines' => [], 'api_mode' => true, 'pdf_enabled' => false, 'pdf_available' => false, 'facturx_enabled' => false,
            'payment_journal' => null,
        ], [], (string) $id);
    }
    if ($id === 103 && ($state['collectionConflict'] ?? false)) {
        appResponse('Invoices', 'view', 'Facture réservée à SpotCard', 'Invoices/view.twig', [
            'invoice' => ['id' => $id, 'status' => 'issued', 'invoice_number' => 'TEST-2026-003', 'source_app' => 'spotcard', 'client_name' => 'Collecte SpotCard synthétique', 'issue_date' => '2026-12-01', 'issued_at' => '2026-12-01', 'due_date' => '2026-12-16', 'payment_terms' => '', 'payment_method' => 'CB', 'currency' => 'EUR', 'subtotal_excl_tax' => 50.0, 'discount_total_excl_tax' => 0.0, 'tax_total' => 10.0, 'total_incl_tax' => 60.0, 'paid_at_issue' => 0.0, 'amount_due_at_issue' => 60.0],
            'lines' => [], 'api_mode' => true, 'pdf_enabled' => true, 'pdf_available' => true, 'facturx_enabled' => false,
            'payment_journal' => [
                'totalInclTax' => 60.0, 'paidAmount' => 0.0, 'remainingAmount' => 60.0,
                'paymentStatus' => 'unpaid', 'zeroTotal' => false, 'canRecord' => false,
                'collection' => ['channel' => 'spotcard', 'state' => 'reserved', 'collection_id' => 'sub-inv-browser-103', 'external_invoice_id' => 'billing-invoice:browser-103', 'expected_amount' => '60.00', 'currency' => 'EUR', 'created_at' => '2026-12-05 09:00:00'],
                'payments' => [],
            ],
        ], [], (string) $id);
    }
    if ($id === 103) {
        appResponse('Invoices', 'view', 'Facture collecte synthétique', 'Invoices/view.twig', [
            'invoice' => ['id' => $id, 'status' => 'issued', 'invoice_number' => 'TEST-2026-003', 'source_app' => 'spotcard', 'client_name' => 'Collecte SpotCard synthétique', 'issue_date' => '2026-12-01', 'issued_at' => '2026-12-01', 'due_date' => '2026-12-16', 'payment_terms' => '', 'payment_method' => 'CB', 'currency' => 'EUR', 'subtotal_excl_tax' => 50.0, 'discount_total_excl_tax' => 0.0, 'tax_total' => 10.0, 'total_incl_tax' => 60.0, 'paid_at_issue' => 0.0, 'amount_due_at_issue' => 60.0],
            'lines' => [], 'api_mode' => true, 'pdf_enabled' => true, 'pdf_available' => true, 'facturx_enabled' => false,
            'payment_journal' => ['totalInclTax' => 60.0, 'paidAmount' => 0.0, 'remainingAmount' => 60.0, 'paymentStatus' => 'unpaid', 'zeroTotal' => false, 'canRecord' => true, 'payments' => []],
            'payment_idempotency_key' => 'synthetic-collection-key-103',
        ], [], (string) $id);
    }
    $payments = $state['paymentSuccesses'] ?? 0;
    $paid = $payments > 0 ? 30.0 : 10.0;
    $remaining = 60.0 - $paid;
    $key = 'synthetic-payment-key-' . (($state['invoiceViewCounts'][$id] ?? 0) + 1);
    $state['invoiceViewCounts'][$id] = ($state['invoiceViewCounts'][$id] ?? 0) + 1;
    writeFixtureState($state);
    appResponse('Invoices', 'view', 'Facture synthétique', 'Invoices/view.twig', [
        'invoice' => [
            'id' => $id, 'status' => 'issued', 'invoice_number' => 'TEST-2026-001', 'source_app' => 'spotcard',
            'client_name' => $hostile, 'issue_date' => '2026-12-01', 'issued_at' => '2026-12-01', 'due_date' => '2026-12-16',
            'payment_terms' => 'Sous 15 jours', 'payment_method' => 'Virement', 'currency' => 'EUR',
            'client_email' => 'demo@example.invalid', 'subtotal_excl_tax' => 50.0, 'discount_total_excl_tax' => 0.0,
            'tax_total' => 10.0, 'total_incl_tax' => 60.0, 'paid_at_issue' => 10.0, 'amount_due_at_issue' => 50.0,
            'public_note' => $hostile, 'internal_note' => '',
        ],
        'lines' => [['label' => $hostile, 'description' => "Description <script>window.__xssMarker++</script> & Démo", 'quantity' => '1.00', 'unit' => 'unité', 'unit_price_excl_tax' => 50, 'discount_type' => null, 'discount_value' => 0, 'tax_rate' => 20, 'line_subtotal_excl_tax' => 50, 'line_discount_excl_tax' => 0]],
        'api_mode' => true, 'pdf_enabled' => true, 'pdf_available' => true,
        'facturx_enabled' => true, 'facturx_available' => true,
        'payment_journal' => [
            'totalInclTax' => 60.0, 'paidAmount' => $paid, 'remainingAmount' => $remaining,
            'paymentStatus' => $remaining > 0 ? 'partially_paid' : 'paid', 'zeroTotal' => false,
            'canRecord' => true,
            'payments' => $payments > 0 ? [[
                'effective_date' => '2026-12-01', 'amount' => '20.00', 'currency' => 'EUR', 'origin' => 'office', 'external_reference' => $hostile,
            ]] : [],
        ],
        'payment_idempotency_key' => $key,
    ], [], (string) $id);
}

if ($path === '/Invoices/recordPayment' && $method === 'POST') {
    $state = readFixtureState();
    $state['paymentAttempts'][] = $body;
    if ((int) ($body['id'] ?? 0) === 103) {
        $state['collectionConflict'] = true;
        writeFixtureState($state);
        jsonResponse(['success' => false, 'error' => ['code' => 409, 'message' => 'Cette facture est réservée à la collecte SpotCard. Aucun règlement manuel n’a été enregistré; la fiche doit être actualisée.']], 409);
    }
    $attempt = count($state['paymentAttempts']);
    writeFixtureState($state);
    if ($attempt === 1) {
        usleep(300000);
        jsonResponse(['success' => false, 'error' => ['code' => 503, 'message' => 'Erreur de test <img src=x onerror="window.__xssMarker++">']], 503);
    }
    $state = readFixtureState();
    $state['paymentSuccesses'] = ($state['paymentSuccesses'] ?? 0) + 1;
    writeFixtureState($state);
    jsonResponse(['success' => true, 'object' => 'Invoices', 'action' => 'recordPayment', 'toast' => 'Règlement synthétique enregistré.', 'data' => []]);
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Local fixture route not found';
