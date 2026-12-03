<?php

namespace App\Services;

interface CompanyInvoiceIssuerGatewayInterface
{
    /** @return array{issuer: array<string, ?string>, revision: int, can_update: bool} */
    public function read(): array;

    /** @return array{issuer: array<string, ?string>, revision: int, can_update: bool} */
    public function update(array $fields, int $revision): array;
}
