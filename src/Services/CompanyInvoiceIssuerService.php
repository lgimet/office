<?php

namespace App\Services;

/** API-owned legal issuer configuration used by API invoice issuance. */
class CompanyInvoiceIssuerService
{
    public const FORM_FIELDS = [
        'legal_name', 'trading_name', 'legal_form', 'share_capital', 'address_line1', 'address_line2',
        'postal_code', 'city', 'country', 'email', 'phone', 'website', 'siret', 'vat_number',
        'ape_code', 'rcs_city', 'bank_name', 'iban', 'bic', 'invoice_footer',
    ];

    public function __construct(private readonly CompanyInvoiceIssuerGatewayInterface $gateway) {}

    public function enabled(): bool
    {
        return ($_ENV['OFFICE_INVOICE_DRAFT_WRITE_API_ENABLED'] ?? 'false') === 'true';
    }

    public function read(): array
    {
        return $this->gateway->read();
    }

    /** @return array{fields: array<string, string>, revision: int} */
    public function updateFromForm(array $input): array
    {
        $revision = filter_var($input['issuer_revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($revision)) throw new \InvalidArgumentException('Rechargez les paramètres de société avant de réessayer la sauvegarde.');
        $fields = [];
        foreach (self::FORM_FIELDS as $field) {
            if (!array_key_exists($field, $input) || !is_string($input[$field])) {
                throw new \InvalidArgumentException('Le formulaire ne contient pas tous les champs de l’émetteur API. Rechargez la page.');
            }
            $fields[$field] = $input[$field];
        }
        return ['fields' => $fields, 'revision' => $revision];
    }

    public function update(array $fields, int $revision): array
    {
        return $this->gateway->update($fields, $revision);
    }
}
