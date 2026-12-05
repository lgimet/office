<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Controllers\Invoices;
use App\Repositories\InvoiceRepository;
use App\Services\{DevsysClientService, DevsysInvoiceDraftService, DevsysInvoiceReadService, InvoicePdfService, InvoiceService};
use Devsys\Shared\Api\Devsys\Configuration\DevsysApiConfig;
use Devsys\Shared\Api\Devsys\Http\DevsysApiClient;
use Devsys\Shared\Api\Devsys\Invoices\InvoicesApi;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as HttpResponse;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class InvoicesRecordPaymentTest extends TestCase
{
    private const PAYMENT_KEY = '9a8b7c6d5e4f32109a8b7c6d5e4f32109a8b7c6d5e4f3210';
    private array $history = [];

    public function testFormIdempotencyKeyReachesSdkUnchangedForNewAndReplayedPayment(): void
    {
        $effectiveDate = (new \DateTimeImmutable('yesterday', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $controller = $this->controller([
            $this->invoiceResponse(),
            $this->paymentResponse($effectiveDate, false),
            $this->invoiceResponse(),
            $this->paymentResponse($effectiveDate, true),
        ]);
        $input = ['vars' => [
            'id' => '42', 'amount' => '250.00', 'effective_date' => $effectiveDate,
            'payment_method' => 'bank_transfer', 'external_reference' => 'synthetic reference',
            'idempotency_key' => self::PAYMENT_KEY,
        ]];

        $first = $controller->recordPayment($input);
        $second = $controller->recordPayment($input);

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $second->getStatusCode());
        self::assertSame(4, count($this->history));
        foreach ([1, 3] as $index) {
            self::assertSame('POST', $this->history[$index]['request']->getMethod());
            self::assertSame('invoices/42/payments', $this->history[$index]['request']->getUri()->getPath());
            self::assertSame(self::PAYMENT_KEY, $this->history[$index]['request']->getHeaderLine('Idempotency-Key'));
            $payload = json_decode((string) $this->history[$index]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([
                'amount' => '250.00', 'effective_date' => $effectiveDate,
                'payment_method' => 'bank_transfer', 'external_reference' => 'synthetic reference',
            ], $payload);
        }
        self::assertSame('Ce règlement était déjà enregistré.', json_decode($second->toJson(), true, 512, JSON_THROW_ON_ERROR)['toast']);
    }

    public function testExclusiveCollectionConflictIsClearAndDoesNotRetryOrUseLocalStorage(): void
    {
        $effectiveDate = (new \DateTimeImmutable('yesterday', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $conflict = new HttpResponse(409, ['Content-Type' => 'application/json'], json_encode([
            'success' => false,
            'error' => ['code' => 'INVOICE_COLLECTION_EXCLUSIVE', 'message' => 'Invoice reserved.'],
        ], JSON_THROW_ON_ERROR));
        $controller = $this->controller([$this->invoiceResponse(), $conflict]);

        $response = $controller->recordPayment(['vars' => $this->paymentInput($effectiveDate)]);
        $body = json_decode($response->toJson(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('réservée à la collecte SpotCard', $body['error']['message']);
        self::assertStringContainsString('Aucun règlement manuel n’a été enregistré', $body['error']['message']);
        self::assertCount(2, $this->history, 'The conflict is returned after one API read and one API POST, with no SQL fallback.');
        self::assertSame('GET', $this->history[0]['request']->getMethod());
        self::assertSame('POST', $this->history[1]['request']->getMethod());
        self::assertSame(self::PAYMENT_KEY, $this->history[1]['request']->getHeaderLine('Idempotency-Key'));
    }

    public function testEachTenantSelectorIsRejectedBeforeInvoiceReadOrPayment(): void
    {
        foreach (['tenant_id', 'tenant_uuid', 'issuer_id', 'invoice_number', 'source_app', 'source_event_id'] as $selector) {
            $controller = $this->controller([]);
            $input = ['vars' => $this->paymentInput() + [$selector => 'forged']];

            $response = $controller->recordPayment($input);

            self::assertSame(422, $response->getStatusCode(), $selector);
            self::assertStringContainsString('champ de sécurité interdit', json_decode($response->toJson(), true, 512, JSON_THROW_ON_ERROR)['error']['message'], $selector);
            self::assertCount(0, $this->history, $selector);
        }
    }

    public function testUnknownFieldIsRejectedBeforeInvoiceReadOrPayment(): void
    {
        $controller = $this->controller([]);

        $response = $controller->recordPayment(['vars' => $this->paymentInput() + ['unexpected' => 'forged']]);

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('champs non pris en charge', json_decode($response->toJson(), true, 512, JSON_THROW_ON_ERROR)['error']['message']);
        self::assertCount(0, $this->history);
    }

    public function testMissingOrMalformedIdempotencyKeyIsRejectedBeforePaymentPost(): void
    {
        $effectiveDate = (new \DateTimeImmutable('yesterday', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        foreach ([null, 'not a valid key'] as $key) {
            $controller = $this->controller([$this->invoiceResponse()]);
            $input = $this->paymentInput($effectiveDate);
            if ($key !== null) $input['idempotency_key'] = $key;
            else unset($input['idempotency_key']);

            $response = $controller->recordPayment(['vars' => $input]);

            self::assertSame(422, $response->getStatusCode());
            self::assertCount(1, $this->history);
            self::assertSame('GET', $this->history[0]['request']->getMethod());
        }
    }

    public function testHistoricalOrInactiveInvoiceIsRejectedWithoutPaymentPost(): void
    {
        foreach ([['kind' => 'historical', 'status' => 'issued'], ['kind' => 'api', 'status' => 'cancelled']] as $case) {
            $controller = $this->controller([$this->invoiceResponse($case['kind'], $case['status'])]);

            $response = $controller->recordPayment(['vars' => $this->paymentInput()]);

            self::assertSame(409, $response->getStatusCode());
            self::assertCount(1, $this->history);
            self::assertSame('GET', $this->history[0]['request']->getMethod());
        }
    }

    public function testDraftSecurityGuardStillRejectsAFormSuppliedIdempotencyKey(): void
    {
        $draftWrites = (new ReflectionClass(DevsysInvoiceDraftService::class))->newInstanceWithoutConstructor();

        $this->expectException(\InvalidArgumentException::class);
        $draftWrites->assertNoTenantSelectors(['id' => 42, 'idempotency_key' => self::PAYMENT_KEY]);
    }

    private function controller(array $responses): Invoices
    {
        $_ENV['OFFICE_INVOICE_READ_API_ENABLED'] = 'true';
        $mock = new MockHandler($responses);
        $this->history = [];
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));
        $apiClient = new DevsysApiClient(
            new DevsysApiConfig('https://api.example.test'),
            new Client(['handler' => $stack, 'http_errors' => false]),
        );
        $read = new DevsysInvoiceReadService(new InvoicesApi($apiClient));

        $controller = new Invoices(
            $this->unused(InvoiceService::class),
            $this->unused(InvoiceRepository::class),
            $this->unused(DevsysClientService::class),
            $this->unused(InvoicePdfService::class),
            $read,
            $this->unused(DevsysInvoiceDraftService::class),
        );

        return $controller;
    }

    private function unused(string $class): object
    {
        return (new ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function paymentInput(?string $effectiveDate = null): array
    {
        return [
            'id' => '42', 'amount' => '250.00',
            'effective_date' => $effectiveDate ?? (new \DateTimeImmutable('yesterday', new \DateTimeZone('Europe/Paris')))->format('Y-m-d'),
            'payment_method' => 'bank_transfer', 'external_reference' => 'synthetic reference',
            'idempotency_key' => self::PAYMENT_KEY,
        ];
    }

    private function invoiceResponse(string $kind = 'api', string $status = 'issued'): HttpResponse
    {
        $origin = [
            'kind' => $kind,
            'source_app' => $kind === 'api' ? 'spotcard' : null,
            'api_update_eligible_for_source' => false,
        ];
        $invoice = [
            'id' => 42, 'invoice_number' => '2026-0017', 'status' => $status, 'revision' => 1,
            'business_reference' => 'TEST-42', 'issue_date' => '2026-12-04', 'due_date' => '2026-12-31',
            'currency' => 'EUR', 'client' => ['name' => 'Synthetic client'], 'issuer' => [],
            'amounts' => ['subtotal_excl_tax' => '541.67', 'discount_total_excl_tax' => '0.00', 'tax_total' => '108.33', 'total_incl_tax' => '650.00'],
            'lines' => [], 'payment_terms_code' => null, 'payment_terms' => 'Synthetic terms',
            'payment_method' => 'bank_transfer', 'public_note' => null, 'created_at' => '2026-12-04T00:00:00Z',
            'issued_at' => '2026-12-04T00:00:00Z', 'cancelled_at' => null, 'origin' => $origin,
        ];
        return new HttpResponse(200, ['Content-Type' => 'application/json', 'ETag' => '"1"'], json_encode(
            ['success' => true, 'data' => ['invoice' => $invoice]], JSON_THROW_ON_ERROR,
        ));
    }

    private function paymentResponse(string $effectiveDate, bool $replayed): HttpResponse
    {
        return new HttpResponse($replayed ? 200 : 201, ['Content-Type' => 'application/json'], json_encode([
            'success' => true,
            'data' => [
                'payment' => [
                    'id' => 9, 'invoice_id' => 42, 'amount' => '250.00', 'currency' => 'EUR',
                    'payment_method' => 'bank_transfer', 'effective_date' => $effectiveDate,
                    'external_reference' => 'synthetic reference',
                ],
                'replayed' => $replayed,
            ],
        ], JSON_THROW_ON_ERROR));
    }
}
