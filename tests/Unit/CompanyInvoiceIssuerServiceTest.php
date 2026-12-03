<?php

namespace App\Tests\Unit;

use App\Services\{CompanyInvoiceIssuerGatewayInterface, CompanyInvoiceIssuerService};
use PHPUnit\Framework\TestCase;

final class CompanyInvoiceIssuerServiceTest extends TestCase
{
    public function testReadUsesTheApiIssuerAndUpdatePayloadExcludesImmutableSiren(): void
    {
        $issuer = ['legal_name' => 'Émetteur API', 'siren' => '123456789'];
        $gateway = new class($issuer) implements CompanyInvoiceIssuerGatewayInterface {
            public array $received = [];
            public function __construct(private array $issuer) {}
            public function read(): array { return ['issuer' => $this->issuer, 'revision' => 8, 'can_update' => true]; }
            public function update(array $fields, int $revision): array
            {
                $this->received = [$fields, $revision];
                return ['issuer' => [...$this->issuer, ...$fields], 'revision' => $revision + 1, 'can_update' => true];
            }
        };
        $service = new CompanyInvoiceIssuerService($gateway);
        self::assertSame($issuer, $service->read()['issuer']);
        $input = array_fill_keys(CompanyInvoiceIssuerService::FORM_FIELDS, '');
        $input['legal_name'] = 'Nouvelle raison sociale';
        $input['issuer_revision'] = '8';
        $input['siren'] = '999999999';
        $update = $service->updateFromForm($input);
        self::assertSame(8, $update['revision']);
        self::assertArrayNotHasKey('siren', $update['fields']);
        self::assertSame('Nouvelle raison sociale', $update['fields']['legal_name']);
        $result = $service->update($update['fields'], $update['revision']);
        self::assertSame(9, $result['revision']);
        self::assertSame(8, $gateway->received[1]);
    }

    public function testIncompleteFormCannotStartAnIssuerWrite(): void
    {
        $gateway = new class implements CompanyInvoiceIssuerGatewayInterface {
            public function read(): array { return ['issuer' => [], 'revision' => 1, 'can_update' => true]; }
            public function update(array $fields, int $revision): array { throw new \RuntimeException('must not be called'); }
        };
        $service = new CompanyInvoiceIssuerService($gateway);
        try { $service->updateFromForm(['issuer_revision' => '1', 'legal_name' => 'Only one field']); self::fail('Incomplete issuer form must fail.'); }
        catch (\InvalidArgumentException $exception) { self::assertStringContainsString('Rechargez', $exception->getMessage()); }
    }
}
