<?php

namespace App\Services;

interface CompanyInvoiceNotesGatewayInterface
{
    public function read(): array;
    public function validate(array $input): array;
    public function replace(array $input): array;
}
