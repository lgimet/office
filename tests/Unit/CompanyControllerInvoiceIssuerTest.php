<?php

namespace App\Tests\Unit;

use App\Controllers\Company;
use App\Services\{CompanyInvoiceIssuerService, CompanyInvoiceNotesGatewayInterface, CompanySettingsService};
use PHPUnit\Framework\TestCase;

final class CompanyControllerInvoiceIssuerTest extends TestCase
{
    public function testApiFormUsesApiIssuerAndKeepsLocalComparisonSeparate(): void
    {
        $settings = $this->createMock(CompanySettingsService::class);
        $settings->method('form')->willReturn(['company' => ['legal_name' => 'Copie locale']]);
        $issuer = $this->issuer(true);
        $issuer->method('read')->willReturn(['issuer' => ['legal_name' => 'Émetteur API', 'siren' => '123456789'], 'revision' => 4, 'can_update' => true]);
        $notes = $this->createMock(CompanyInvoiceNotesGatewayInterface::class);
        $notes->method('read')->willReturn(['invoice_note_pmd' => null, 'invoice_note_pmt' => null, 'invoice_note_aab' => null]);

        $response = (new Company($settings, $notes, $issuer))->form();
        $json = json_decode($response->toJson(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Émetteur API', $json['html']);
        self::assertStringContainsString('Copie locale', $json['html']);
        self::assertStringContainsString('Comparer avec la copie locale historique', $json['html']);
    }

    public function testApiReadFailureDoesNotRenderLocalIdentityAsFallback(): void
    {
        $settings = $this->createMock(CompanySettingsService::class);
        $settings->method('form')->willReturn(['company' => ['legal_name' => 'Ne pas afficher']]);
        $issuer = $this->issuer(true);
        $issuer->method('read')->willThrowException(new \RuntimeException('API unavailable'));
        $notes = $this->createMock(CompanyInvoiceNotesGatewayInterface::class);
        $notes->expects(self::never())->method('read');

        $response = (new Company($settings, $notes, $issuer))->form();
        $json = json_decode($response->toJson(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('les valeurs locales ne sont pas utilisées comme repli', $json['error']['message']);
        self::assertNull($json['html']);
    }

    public function testApiSaveValidatesAllGroupsAndReportsFullSuccess(): void
    {
        $settings = $this->createMock(CompanySettingsService::class);
        $settings->expects(self::once())->method('validateApiMode');
        $settings->expects(self::once())->method('saveApiMode');
        $issuer = $this->issuer(true);
        $issuer->method('read')->willReturn(['issuer' => [], 'revision' => 4, 'can_update' => true]);
        $issuer->expects(self::once())->method('updateFromForm')->willReturn(['fields' => ['legal_form' => 'SASU'], 'revision' => 4]);
        $issuer->expects(self::once())->method('update')->with(['legal_form' => 'SASU'], 4);
        $notes = $this->createMock(CompanyInvoiceNotesGatewayInterface::class);
        $notes->expects(self::once())->method('validate');
        $notes->expects(self::once())->method('replace');

        $response = (new Company($settings, $notes, $issuer))->save(['vars' => $this->formPayload()]);
        $json = json_decode($response->toJson(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('émetteur API', $json['toast']);
    }

    public function testApiFailureBeforeConfirmationStopsOtherWritesAndPromptsReload(): void
    {
        $settings = $this->createMock(CompanySettingsService::class);
        $settings->expects(self::once())->method('validateApiMode');
        $settings->expects(self::never())->method('saveApiMode');
        $issuer = $this->issuer(true);
        $issuer->method('read')->willReturn(['issuer' => [], 'revision' => 4, 'can_update' => true]);
        $issuer->method('updateFromForm')->willReturn(['fields' => ['legal_form' => 'SASU'], 'revision' => 4]);
        $issuer->method('update')->willThrowException(new \RuntimeException('network timeout'));
        $notes = $this->createMock(CompanyInvoiceNotesGatewayInterface::class);
        $notes->expects(self::never())->method('replace');

        $response = (new Company($settings, $notes, $issuer))->save(['vars' => $this->formPayload()]);
        $json = json_decode($response->toJson(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('état avant de réessayer', $json['error']['message']);
    }

    public function testPartialApiAndLocalFailuresAreVisibleAndRetryInstructionsAreSafe(): void
    {
        $settings = $this->createMock(CompanySettingsService::class);
        $settings->method('validateApiMode');
        $settings->method('saveApiMode')->willThrowException(new \RuntimeException('local database unavailable'));
        $issuer = $this->issuer(true);
        $issuer->method('read')->willReturn(['issuer' => [], 'revision' => 4, 'can_update' => true]);
        $issuer->method('updateFromForm')->willReturn(['fields' => ['legal_form' => 'SASU'], 'revision' => 4]);
        $issuer->expects(self::once())->method('update');
        $notes = $this->createMock(CompanyInvoiceNotesGatewayInterface::class);
        $notes->method('validate');
        $notes->expects(self::once())->method('replace');

        $response = (new Company($settings, $notes, $issuer))->save(['vars' => $this->formPayload()]);
        $json = json_decode($response->toJson(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('Sauvegarde partielle', $json['error']['message']);
        self::assertStringContainsString('Rechargez la fiche', $json['error']['message']);
    }

    public function testLegacySaveRemainsLocalAndKeepsTheExistingNotesFlow(): void
    {
        $settings = $this->createMock(CompanySettingsService::class);
        $settings->expects(self::once())->method('validate');
        $settings->expects(self::once())->method('save');
        $issuer = $this->issuer(false);
        $issuer->expects(self::never())->method('read');
        $issuer->expects(self::never())->method('update');
        $notes = $this->createMock(CompanyInvoiceNotesGatewayInterface::class);
        $notes->expects(self::once())->method('validate');
        $notes->expects(self::once())->method('replace');

        $response = (new Company($settings, $notes, $issuer))->save(['vars' => $this->formPayload()]);
        self::assertSame(200, $response->getStatusCode());
    }

    private function issuer(bool $enabled): CompanyInvoiceIssuerService
    {
        $issuer = $this->getMockBuilder(CompanyInvoiceIssuerService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['enabled', 'read', 'updateFromForm', 'update'])
            ->getMock();
        $issuer->method('enabled')->willReturn($enabled);
        return $issuer;
    }

    private function formPayload(): array
    {
        $payload = array_fill_keys(CompanyInvoiceIssuerService::FORM_FIELDS, '');
        $payload['issuer_revision'] = '4';
        $payload['default_currency'] = 'EUR';
        $payload['default_tax_rate'] = '20';
        $payload['invoice_number_prefix'] = 'F';
        $payload['invoice_note_pmd'] = '';
        $payload['invoice_note_pmt'] = '';
        $payload['invoice_note_aab'] = '';
        return $payload;
    }
}
