<?php

namespace App\Services;

use Devsys\Shared\Api\Devsys\Invoices\InvoicesApi;

/** Thin Office adapter around the shared authenticated invoice SDK. */
final class SharedCompanyInvoiceIssuerGateway implements CompanyInvoiceIssuerGatewayInterface
{
    public function __construct(private readonly InvoicesApi $invoices) {}

    public function read(): array
    {
        return $this->map($this->invoices->invoiceIssuerSettings());
    }

    public function update(array $fields, int $revision): array
    {
        return $this->map($this->invoices->updateInvoiceIssuerSettings($fields, $revision));
    }

    private function map(\Devsys\Shared\Api\Devsys\Invoices\Dto\InvoiceIssuerSettings $settings): array
    {
        return [
            'issuer' => $settings->formValues(),
            'revision' => $settings->revision,
            'can_update' => $settings->canUpdate,
        ];
    }
}
