<?php

namespace App\Controllers;

use App\Core\Attributes\AuthRequired;
use App\Core\Attributes\Route;
use App\Core\BaseController;
use App\Helpers\Response;
use App\Services\{CompanyInvoiceIssuerService, CompanyInvoiceNotesGatewayInterface, CompanySettingsService};

class Company extends BaseController
{
    public function __construct(
        private CompanySettingsService $service,
        private CompanyInvoiceNotesGatewayInterface $invoiceNotes,
        private CompanyInvoiceIssuerService $invoiceIssuer,
    )
    {
        parent::__construct();
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function form(): Response
    {
        $data = $this->service->form();
        $data['api_mode'] = $this->invoiceIssuer->enabled();
        if ($data['api_mode']) {
            $data['company_local_legacy'] = $data['company'];
            try {
                $issuer = $this->invoiceIssuer->read();
                $data['company'] = array_replace($data['company'], $issuer['issuer']);
                $data['issuer_revision'] = $issuer['revision'];
                $data['issuer_can_update'] = $issuer['can_update'];
            } catch (\Throwable) {
                return (new Response())->setError(503, 'Impossible de charger l’émetteur API. Vérifiez l’accès de votre compte et la disponibilité de l’API ; les valeurs locales ne sont pas utilisées comme repli.');
            }
        }
        try {
            $data['company'] = array_merge($data['company'], $this->invoiceNotes->read());
        } catch (\Throwable) {
            return (new Response())->setError(503, 'Les mentions de facture enregistrées par l’API n’ont pas pu être chargées. Rechargez la page avant toute sauvegarde.');
        }
        return (new Response())
            ->setTitle('Société')
            ->setHtml($this->render('form.twig', $data));
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function save(array $input): Response
    {
        $issuerAttempted = false;
        $issuerSaved = false;
        $notesAttempted = false;
        $notesSaved = false;
        $localSaved = false;
        try {
            $payload = $this->payload($input);
            if ($this->invoiceIssuer->enabled()) {
                $this->service->validateApiMode($payload);
                $this->invoiceNotes->validate($payload);
                $issuerAccess = $this->invoiceIssuer->read();
                if ($issuerAccess['can_update']) {
                    $update = $this->invoiceIssuer->updateFromForm($payload);
                    $issuerAttempted = true;
                    $this->invoiceIssuer->update($update['fields'], $update['revision']);
                    $issuerSaved = true;
                }
                $notesAttempted = true;
                $this->invoiceNotes->replace($payload);
                $notesSaved = true;
                $this->service->saveApiMode($payload);
                $localSaved = true;
                $message = $issuerSaved
                    ? 'Les paramètres de l’émetteur API, les paramètres locaux et les mentions de facture ont été enregistrés.'
                    : 'Les paramètres locaux et les mentions de facture ont été enregistrés. L’émetteur API reste en lecture seule pour ce compte ou est partagé ; aucune identité légale API n’a été modifiée.';
            } else {
                $this->service->validate($payload);
                $this->invoiceNotes->validate($payload);
                $notesAttempted = true;
                $this->invoiceNotes->replace($payload);
                $notesSaved = true;
                $this->service->save($payload);
                $localSaved = true;
                $message = 'Les informations de la société ont été enregistrées.';
            }

            return (new Response())->setToast($message);
        } catch (\InvalidArgumentException $exception) {
            if ($issuerSaved || $notesSaved || $localSaved) {
                return (new Response())->setError(503, $this->partialSaveMessage($issuerSaved, $notesSaved, $localSaved));
            }
            return (new Response())->setError(422, $exception->getMessage());
        } catch (\Throwable) {
            if ($issuerAttempted && !$issuerSaved) {
                return (new Response())->setError(503, 'La réponse de l’API pendant la sauvegarde de l’émetteur est incertaine. Rechargez les paramètres pour vérifier l’état avant de réessayer ; les mentions et paramètres locaux n’ont pas été envoyés.');
            }
            if ($notesAttempted && !$notesSaved && $issuerSaved) {
                return (new Response())->setError(503, 'L’identité de l’émetteur API a été enregistrée, mais les mentions de facture n’ont pas été confirmées. Rechargez la page avant de réessayer ; la sauvegarde des mentions est un remplacement, sans ajout en double.');
            }
            if ($notesAttempted && !$notesSaved) {
                return (new Response())->setError(503, 'La réponse de l’API pendant la sauvegarde des mentions est incertaine. Rechargez la page pour vérifier leur état avant de réessayer ; les paramètres locaux n’ont pas été enregistrés.');
            }
            if ($issuerSaved || $notesSaved || $localSaved) {
                return (new Response())->setError(503, $this->partialSaveMessage($issuerSaved, $notesSaved, $localSaved));
            }
            return (new Response())->setError(503, 'La configuration n’a pas pu être enregistrée complètement. Vérifiez les valeurs et réessayez.');
        }
    }

    private function partialSaveMessage(bool $issuerSaved, bool $notesSaved, bool $localSaved): string
    {
        $saved = [];
        $pending = [];
        foreach ([['émetteur API', $issuerSaved], ['mentions de facture', $notesSaved], ['paramètres locaux', $localSaved]] as [$label, $complete]) {
            if ($complete) $saved[] = $label;
            else $pending[] = $label;
        }
        return 'Sauvegarde partielle : '.implode(', ', $saved).' enregistré(s), '.implode(', ', $pending).' non confirmé(s). Rechargez la fiche pour comparer l’état avant de reprendre ; les remplacements API sont idempotents.';
    }

    private function payload(array $input): array
    {
        $data = $input['vars'] ?? [];

        return is_array($data['vars'] ?? null) ? $data['vars'] : $data;
    }
}
