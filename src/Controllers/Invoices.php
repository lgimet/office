<?php

namespace App\Controllers;

use App\Core\Attributes\AuthRequired;
use App\Core\Attributes\Route;
use App\Core\BaseController;
use App\Helpers\Response;
use App\Repositories\InvoiceRepository;
use App\Services\InvoiceService;
use App\Services\DevsysClientService;
use App\Services\DevsysInvoiceReadService;
use App\Services\DevsysInvoiceDraftService;
use App\Services\InvoiceFacturXErrorFormatter;
use App\Services\InvoicePdfService;
use Devsys\Shared\Api\Devsys\Exception\DevsysApiException;
use Devsys\Shared\Api\Devsys\Exception\DevsysApiValidationException;
use Devsys\Shared\Api\Devsys\Invoices\Dto\CreateInvoicePaymentRequest;

class Invoices extends BaseController
{
    public function __construct(
        private InvoiceService $service,
        private InvoiceRepository $repository,
        private DevsysClientService $clients,
        private InvoicePdfService $pdf,
        private DevsysInvoiceReadService $invoiceRead,
        private DevsysInvoiceDraftService $draftWrites
    ) {
        parent::__construct();
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function list(): Response
    {
        return (new Response())
            ->setTitle('Factures')
            ->setHtml($this->render('list.twig'));
    }

    #[Route(method: 'GET')]
    #[AuthRequired]
    public function data(): Response
    {
        if (($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') === 'true') {
            try {
                $result = $this->invoiceRead->list($_GET);
                foreach ($result['rows'] as $index => $row) {
                    if (($row['status'] ?? null) !== 'draft' || !is_int($row['id'] ?? null)) continue;
                    try {
                        $result['rows'][$index] = [...$row, ...$this->draftWrites->actionAvailability($row['id'])];
                    } catch (\Throwable) {
                        // Unknown provenance must not expose edit, issue, or delete actions in the table.
                        $result['rows'][$index] = [...$row, 'api_mode' => true, 'can_edit' => false, 'can_issue' => false, 'can_delete' => false];
                    }
                }
                return (new Response())->setPayload($result);
            } catch (DevsysApiException $exception) {
                error_log(sprintf('[Devsys API] invoice list status=%s request_id=%s', $exception->getStatusCode() ?? 'none', $exception->getRequestId() ?? 'none'));
                $status = $exception->getStatusCode();
                if (in_array($status, [401, 403, 404], true)) {
                    $message = match ($status) {
                        401 => 'Votre session ne permet pas de consulter les factures. Reconnectez-vous.',
                        403 => 'L’accès aux factures a été refusé.',
                        default => 'La liste des factures est introuvable.',
                    };
                    return (new Response())->setError($status, $message);
                }
                return (new Response())->setError(503, 'Le service de factures est temporairement indisponible.');
            } catch (\InvalidArgumentException) {
                error_log('[Devsys API] invoice list status=invalid_response request_id=none');
                return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide.');
            }
        }

        return (new Response())->setPayload($this->service->list($_GET));
    }

    #[Route(method: 'GET')]
    #[AuthRequired]
    public function clientOptions(): Response
    {
        try {
            return (new Response())->setPayload(
                $this->clients->searchInvoiceClientOptions(trim((string) ($_GET['q'] ?? '')))
            );
        } catch (DevsysApiException $exception) {
            return $this->clientApiError($exception, 'La recherche des clients est temporairement indisponible.');
        }
    }

    #[Route(method: 'GET')]
    #[AuthRequired]
    public function clientDetails(): Response
    {
        $uuid = trim((string) ($_GET['uuid'] ?? ''));
        try {
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid)) {
                return (new Response())->setError(422, 'Le client sélectionné est invalide.');
            }
            return (new Response())->setPayload([$this->clients->invoiceClient($uuid)]);
        } catch (DevsysApiException $exception) {
            return $this->clientApiError($exception, 'Le service clients est temporairement indisponible.');
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function actionAvailability(array $input): Response
    {
        try {
            $data = $this->payload($input);
            $this->draftWrites->assertNoTenantSelectors($data);
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) return (new Response())->setError(422, 'La facture demandée est invalide.');
            return (new Response())->setPayload($this->draftWrites->actionAvailability((int) $id));
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide. Aucune écriture SQL de secours n’a été tentée.');
        } catch (\LogicException $exception) {
            return (new Response())->setError(409, $exception->getMessage());
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function form(array $input): Response
    {
        try {
            $data = $this->payload($input);
            $id = isset($data['id']) ? (int) $data['id'] : null;
            $form = $this->draftWrites->form($id);

            $response = (new Response())
                ->setId($id)
                ->setTitle($id === null ? 'Nouvelle facture' : 'Modifier le brouillon')
                ->setHtml($this->render('form.twig', [
                    ...$form,
                    'today' => date('Y-m-d'),
                ]));
            return $response->setPayload([
                'api_mode' => $form['api_mode'] ?? false,
                'api_writable' => $form['api_writable'] ?? false,
                'api_can_issue' => is_string($form['api_issue_context'] ?? null) && $form['api_issue_context'] !== '',
            ]);
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide. Aucune écriture SQL de secours n’a été tentée.');
        } catch (\InvalidArgumentException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        } catch (\LogicException $exception) {
            return (new Response())->setError(409, $exception->getMessage());
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function view(array $input): Response
    {
        try {
            $data = $this->payload($input);
            $id = (int) ($data['id'] ?? 0);
            $view = null;
            if (($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') === 'true') {
                $apiView = $this->invoiceRead->view($id);
                if (($apiView['source'] ?? null) === 'api') {
                    $view = $apiView;
                    if (($_ENV['OFFICE_INVOICE_FACTURX_ENABLED'] ?? 'false') === 'true'
                        && ($apiView['invoice']['status'] ?? null) === 'issued') {
                        try {
                            $archive = $this->invoiceRead->facturXStatus($id);
                            $view['facturx_available'] = ($archive['available'] ?? false) === true;
                        } catch (\Throwable) {
                            $view['facturx_available'] = false;
                        }
                        $view['facturx_enabled'] = true;
                    }
                    if (($apiView['invoice']['status'] ?? null) === 'issued') {
                        try {
                            $pdfArchive = $this->invoiceRead->invoicePdfStatus($id);
                            $view['pdf_enabled'] = true;
                            $view['pdf_available'] = ($pdfArchive['available'] ?? false) === true;
                        } catch (\Throwable) {
                            $view['pdf_enabled'] = false;
                            $view['pdf_available'] = false;
                        }
                    }
                    try {
                        $journal = $this->invoiceRead->invoicePayments($id);
                        $view['payment_journal'] = $journal;
                    } catch (\Throwable) {
                        // Payment unavailability must not invent a zero balance or hide the invoice.
                        $view['payment_journal'] = null;
                        $view['payment_journal_unavailable'] = true;
                    }
                    $view['payment_idempotency_key'] = bin2hex(random_bytes(24));
                }
            }
            $view ??= $this->service->view($id);
            $number = $view['invoice']['invoice_number'] ?? ('#' . $id);

            return (new Response())
                ->setId($id)
                ->setTitle('Facture ' . $number)
                ->setHtml($this->render('view.twig', $view));
        } catch (\InvalidArgumentException | \LogicException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide.');
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function facturxGenerate(array $input): Response
    {
        if (($_ENV['OFFICE_INVOICE_FACTURX_ENABLED'] ?? 'false') !== 'true' || ($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') !== 'true') {
            return (new Response())->setError(404, 'La génération Factur-X est indisponible.');
        }
        try {
            $data = $this->payload($input);
            $this->draftWrites->assertNoTenantSelectors($data);
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) return (new Response())->setError(422, 'La facture demandée est invalide.');
            $view = $this->invoiceRead->view((int) $id);
            if (($view['source'] ?? null) !== 'api' || ($view['invoice']['status'] ?? null) !== 'issued') return (new Response())->setError(409, 'Seule une facture API émise peut produire un Factur-X.');
            $result = $this->invoiceRead->generateFacturX((int) $id);
            return (new Response())->setId((int) $id)->setPayload(['invoice_number' => $result['invoice_number'] ?? null, 'available' => true])->setToast('Le Factur-X validé est archivé.');
        } catch (DevsysApiValidationException $exception) {
            if ($exception->getErrorCode() === 'FACTURX_SNAPSHOT_INCOMPLETE') {
                error_log(sprintf('[Devsys API] Factur-X generation rejected code=%s request_id=%s', $exception->getErrorCode(), $exception->getRequestId() ?? 'none'));
                return (new Response())->setError(422, (new InvoiceFacturXErrorFormatter())->snapshotIncomplete($exception));
            }
            return $this->invoiceDraftApiError($exception);
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\Throwable) {
            return (new Response())->setError(422, 'Les données figées ne permettent pas de produire un Factur-X conforme.');
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function pdfGenerate(array $input): Response
    {
        if (($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') !== 'true') return (new Response())->setError(404, 'Le PDF des factures API est indisponible.');
        try {
            $data = $this->payload($input);
            $this->draftWrites->assertNoTenantSelectors($data);
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) return (new Response())->setError(422, 'La facture demandée est invalide.');
            $view = $this->invoiceRead->view((int) $id);
            if (($view['source'] ?? null) !== 'api' || ($view['invoice']['status'] ?? null) !== 'issued') return (new Response())->setError(409, 'Seule une facture API émise peut produire ce PDF.');
            $result = $this->invoiceRead->generateInvoicePdf((int) $id);
            return (new Response())->setId((int) $id)->setPayload(['invoice_number' => $result['invoice_number'] ?? null, 'available' => true])->setToast('Le PDF de la facture est archivé.');
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\Throwable) {
            return (new Response())->setError(422, 'Les données figées ne permettent pas de produire le PDF de cette facture.');
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function recordPayment(array $input): Response
    {
        if (($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') !== 'true') return (new Response())->setError(404, 'Le suivi des règlements API est indisponible.');
        try {
            $data = $this->payload($input);
            $securityData = $data;
            unset($securityData['idempotency_key']);
            $this->draftWrites->assertNoTenantSelectors($securityData);
            if (array_diff(array_keys($data), ['id', 'amount', 'effective_date', 'payment_method', 'external_reference', 'idempotency_key']) !== []) {
                return (new Response())->setError(422, 'Le formulaire de règlement contient des champs non pris en charge.');
            }
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) return (new Response())->setError(422, 'La facture demandée est invalide.');
            $view = $this->invoiceRead->view((int) $id);
            if (($view['source'] ?? null) !== 'api' || !in_array($view['invoice']['status'] ?? null, ['draft', 'issued'], true)) {
                return (new Response())->setError(409, 'Un règlement ne peut être ajouté qu’à une facture API active.');
            }
            $request = new CreateInvoicePaymentRequest(
                is_string($data['amount'] ?? null) ? $data['amount'] : '',
                is_string($data['effective_date'] ?? null) ? $data['effective_date'] : '',
                is_string($data['payment_method'] ?? null) ? $data['payment_method'] : '',
                !array_key_exists('external_reference', $data) || $data['external_reference'] === null ? null : (is_string($data['external_reference']) ? $data['external_reference'] : throw new \InvalidArgumentException('La référence de règlement est invalide.')),
            );
            $key = is_string($data['idempotency_key'] ?? null) ? $data['idempotency_key'] : '';
            $result = $this->invoiceRead->recordInvoicePayment((int) $id, $request, $key);
            return (new Response())->setId((int) $id)
                ->setPayload(['payment_id' => $result->payment['id'], 'replayed' => $result->replayed])
                ->setToast($result->replayed ? 'Ce règlement était déjà enregistré.' : 'Le règlement a été enregistré.');
        } catch (DevsysApiValidationException $exception) {
            error_log(sprintf('[Devsys API] invoice payment status=%s code=%s request_id=%s', $exception->getStatusCode(), $exception->getErrorCode() ?? 'none', $exception->getRequestId() ?? 'none'));
            return (new Response())->setError($exception->getStatusCode(), match ($exception->getErrorCode()) {
                'INVOICE_PAYMENT_EXCEEDS_BALANCE' => 'Le montant dépasse le reste à payer.',
                'INVOICE_PREPAID_DOCUMENT_NOT_SUPPORTED' => 'Cette facture déjà réglée ne peut pas encore être émise avec les documents actuels.',
                'INVOICE_COLLECTION_EXCLUSIVE' => 'Cette facture est réservée à la collecte SpotCard. Aucun règlement manuel n’a été enregistré; la fiche doit être actualisée.',
                default => 'L’API a refusé le règlement. Vérifiez le montant, la date et le mode de paiement.',
            });
        } catch (DevsysApiException $exception) {
            error_log(sprintf('[Devsys API] invoice payment status=%s code=%s request_id=%s', $exception->getStatusCode() ?? 'network', $exception->getErrorCode() ?? 'none', $exception->getRequestId() ?? 'none'));
            $status = $exception->getStatusCode();
            return (new Response())->setError(in_array($status, [401, 403, 404, 409], true) ? $status : 503, match ($exception->getErrorCode()) {
                'INVOICE_PAYMENT_EXCEEDS_BALANCE' => 'Le montant dépasse le reste à payer.',
                'INVOICE_CLIENT_ASSOCIATION_REQUIRED' => 'La source n’est plus autorisée à utiliser ce client.',
                'IDEMPOTENCY_CONFLICT' => 'Cette clé de tentative est déjà liée à un autre règlement. Rechargez la fiche avant de recommencer.',
                'INVOICE_COLLECTION_EXCLUSIVE' => 'Cette facture est réservée à la collecte SpotCard. Aucun règlement manuel n’a été enregistré; la fiche doit être actualisée.',
                default => $status === 409 ? 'La facture a changé. La fiche doit être actualisée avant toute nouvelle tentative.' : ($status === 403 ? 'Vous n’êtes pas autorisé à enregistrer ce règlement.' : 'Le service de factures est temporairement indisponible.'),
            });
        } catch (\InvalidArgumentException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        } catch (\Throwable) {
            return (new Response())->setError(503, 'Le règlement n’a pas pu être enregistré. Vérifiez le journal avant de réessayer.');
        }
    }

    #[Route(method: 'GET', path: 'Invoices/{id:\\d+}/facturx')]
    #[AuthRequired]
    public function facturxDownload(array $input): Response
    {
        if (($_ENV['OFFICE_INVOICE_FACTURX_ENABLED'] ?? 'false') !== 'true' || ($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') !== 'true') {
            return (new Response())->setError(404, 'Le téléchargement Factur-X est indisponible.');
        }
        try {
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) return (new Response())->setError(404, 'Facture introuvable.');
            $view = $this->invoiceRead->view((int) $id);
            if (($view['source'] ?? null) !== 'api' || ($view['invoice']['status'] ?? null) !== 'issued') return (new Response())->setError(404, 'Factur-X introuvable.');
            $document = $this->invoiceRead->downloadFacturX((int) $id);
            $number = (string) ($view['invoice']['invoice_number'] ?? '');
            if (preg_match('/^[0-9]{4}-[0-9]{4,}$/D', $number) !== 1) return (new Response())->setError(404, 'Factur-X introuvable.');
            return (new Response())->setBinary($document->body, 'application/pdf', 'Facture-'.$number.'.pdf', 'attachment')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Content-Length', (string) strlen($document->body));
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\Throwable) {
            return (new Response())->setError(503, 'Le Factur-X archivé est temporairement indisponible.');
        }
    }

    #[Route(method: 'GET', path: 'Invoices/{id:\\d+}/pdf')]
    #[AuthRequired]
    public function pdf(array $input): Response
    {
        try {
            $id = (int) ($input['id'] ?? 0);
            if (($_ENV['OFFICE_INVOICE_READ_API_ENABLED'] ?? 'false') === 'true') {
                $apiView = $this->invoiceRead->view($id);
                if (($apiView['source'] ?? null) === 'api') {
                    if (($apiView['invoice']['status'] ?? null) !== 'issued') return (new Response())->setError(409, 'Seule une facture API émise dispose d’un PDF.');
                    $archive = $this->invoiceRead->invoicePdfStatus($id);
                    if (($archive['available'] ?? false) !== true) return (new Response())->setError(404, 'Le PDF n’a pas encore été généré. Utilisez « Générer le PDF » depuis la facture.');
                    $document = $this->invoiceRead->downloadInvoicePdf($id);
                    $number = (string) ($apiView['invoice']['invoice_number'] ?? '');
                    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $number) !== 1) return (new Response())->setError(404, 'Facture introuvable.');
                    return (new Response())->setBinary($document->body, 'application/pdf', 'Facture-'.$number.'.pdf', 'attachment')
                        ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff')
                        ->setHeader('Content-Length', (string) strlen($document->body));
                }
            }
            $view = $this->service->view($id);
            $invoice = $view['invoice'];
            $content = $this->pdf->render($invoice, $view['lines']);
            $number = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $invoice['invoice_number']) ?: 'facture';

            return (new Response())->setBinary($content, 'application/pdf', 'Facture-' . $number . '.pdf');
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide.');
        } catch (\InvalidArgumentException | \LogicException | \RuntimeException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function save(array $input): Response
    {
        try {
            $data = $this->payload($input);
            $id = isset($data['id']) ? (int) $data['id'] : null;
            $result = $this->draftWrites->saveDraft($data, $id);

            return (new Response())
                ->setId($result['id'])
                ->setPayload($result)
                ->setToast(
                    $id === null
                        ? 'La facture a été enregistrée en brouillon.'
                        : 'Le brouillon a été mis à jour.'
                );
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide. Aucune écriture SQL de secours n’a été tentée.');
        } catch (\InvalidArgumentException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        } catch (\LogicException $exception) {
            return (new Response())->setError(409, $exception->getMessage());
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function issue(array $input): Response
    {
        try {
            $data = $this->payload($input);
            $id = isset($data['id']) ? (int) $data['id'] : null;
            $this->draftWrites->assertNoTenantSelectors($data);
            $number = $this->draftWrites->issueDraft($data, $id);

            return (new Response())
                ->setId($id)
                ->setPayload(['invoice_number' => $number, 'status' => 'issued'])
                ->setToast("La facture {$number} a été émise.");
        } catch (DevsysApiException $exception) {
            return $this->invoiceIssueApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide. Aucune émission SQL de secours n’a été tentée.');
        } catch (\InvalidArgumentException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        } catch (\LogicException $exception) {
            return (new Response())->setError(409, $exception->getMessage());
        }
    }

    #[Route(method: 'POST')]
    #[AuthRequired]
    public function delete(array $input): Response
    {
        try {
            $data = $this->payload($input);
            $this->draftWrites->assertNoTenantSelectors($data);
            $this->draftWrites->deleteDraft((int) ($data['id'] ?? 0), $data);

            return (new Response())->setToast('Le brouillon a été supprimé.');
        } catch (DevsysApiException $exception) {
            return $this->invoiceDraftApiError($exception);
        } catch (\UnexpectedValueException) {
            return (new Response())->setError(503, 'Le service de factures a retourné une réponse invalide. Aucune suppression SQL de secours n’a été tentée.');
        } catch (\InvalidArgumentException $exception) {
            return (new Response())->setError(422, $exception->getMessage());
        } catch (\LogicException $exception) {
            return (new Response())->setError(409, $exception->getMessage());
        }
    }

    private function payload(array $input): array
    {
        $data = $input['vars'] ?? [];

        return is_array($data['vars'] ?? null) ? $data['vars'] : $data;
    }

    private function clientApiError(DevsysApiException $exception, string $message): Response
    {
        error_log(sprintf('[Devsys API] invoice client path=%s status=%s request_id=%s', $exception->getRequestPath() ?? 'unknown', $exception->getStatusCode() ?? 'none', $exception->getRequestId() ?? 'none'));
        return (new Response())->setError($exception->getStatusCode() === 404 ? 404 : 503, $message);
    }

    private function invoiceDraftApiError(DevsysApiException $exception): Response
    {
        $status = $exception->getStatusCode();
        error_log(sprintf('[Devsys API] invoice draft status=%s code=%s request_id=%s', $status ?? 'network', $exception->getErrorCode() ?? 'none', $exception->getRequestId() ?? 'none'));
        $errorCode = $exception->getErrorCode();
        [$httpStatus, $message] = match (true) {
            $status === 401 => [401, 'Votre session ne permet pas d’accéder à cette facture. Reconnectez-vous.'],
            $status === 403 => [403, 'L’accès à cette facture a été refusé.'],
            $status === 404 => [404, 'La facture est introuvable ou inaccessible. Aucune écriture locale n’a été tentée.'],
            $status === 409 && $errorCode === 'IDEMPOTENCY_CONFLICT' => [409, 'Cette tentative a déjà été utilisée avec d’autres valeurs. Ouvrez un nouveau formulaire.'],
            $status === 409 && $errorCode === 'INVOICE_NOT_MODIFIABLE' => [409, 'Cette facture ne peut plus être modifiée. Rechargez-la.'],
            $status === 409 => [409, 'La facture a changé ou ne peut plus être modifiée. Rechargez-la.'],
            $status === 412 => [412, 'La facture a changé depuis son ouverture. Fermez et rouvrez le brouillon pour recharger sa version; vos valeurs saisies sont conservées dans ce formulaire.'],
            $status === 428 => [428, 'La version de la facture manque. Fermez et rouvrez le brouillon avant de réessayer.'],
            $status === 422 => [422, 'L’API a refusé les valeurs saisies. Vérifiez les champs et réessayez.'],
            default => [503, 'Le service de factures est indisponible. Vos valeurs restent dans le formulaire; aucun parcours SQL de secours n’a été utilisé.'],
        };
        if ($errorCode === 'ISSUE_DATE_MUST_BE_TODAY') {
            [$httpStatus, $message] = [409, 'La date de facture doit être celle du jour (Europe/Paris). Modifiez-la explicitement dans le brouillon, vérifiez l’échéance, puis relancez l’émission.'];
        } elseif ($errorCode === 'ISSUER_CONFIGURATION_INVALID') {
            [$httpStatus, $message] = [409, 'L’émetteur légal n’est pas configuré ou ses informations sont incomplètes. Contactez l’administrateur de facturation.'];
        } elseif ($errorCode === 'LEGACY_NUMBERING_RECONCILIATION_REQUIRED') {
            [$httpStatus, $message] = [409, 'La numérotation requiert une réconciliation préalable. Contactez l’administrateur de facturation.'];
        }
        return (new Response())->setError($httpStatus, $message);
    }

    private function invoiceIssueApiError(DevsysApiException $exception): Response
    {
        error_log(sprintf('[Devsys API] invoice issue status=%s code=%s request_id=%s', $exception->getStatusCode() ?? 'network', $exception->getErrorCode() ?? 'none', $exception->getRequestId() ?? 'none'));
        $status = $exception->getStatusCode();
        if ($exception instanceof DevsysApiValidationException && $exception->getErrorCode() === 'INVOICE_FACTURX_PREISSUE_INCOMPLETE') {
            return (new Response())->setError(422, (new InvoiceFacturXErrorFormatter())->preIssueIncomplete($exception));
        }
        if ($exception instanceof DevsysApiValidationException && $exception->getErrorCode() === 'INVOICE_LEGAL_IDENTITY_INCOMPLETE') {
            return (new Response())->setError(422, (new InvoiceFacturXErrorFormatter())->legalIdentityIncomplete($exception));
        }
        $message = match (true) {
            $status === 401 => 'Votre session ne permet pas d’émettre cette facture. Reconnectez-vous avant toute nouvelle tentative.',
            $status === 403 => 'L’autorisation d’émission a été refusée.',
            $status === 404 => 'La facture est introuvable ou inaccessible.',
            $exception->getErrorCode() === 'ISSUE_DATE_MUST_BE_TODAY' => 'La date de facture doit être celle du jour (Europe/Paris). Modifiez-la explicitement dans le brouillon, vérifiez l’échéance, puis relancez l’émission.',
            $exception->getErrorCode() === 'ISSUER_CONFIGURATION_INVALID' => 'L’émetteur légal n’est pas configuré ou ses informations sont incomplètes. Contactez l’administrateur de facturation.',
            $exception->getErrorCode() === 'INVOICE_LEGAL_IDENTITY_INCOMPLETE' => 'L’identité légale est incomplète ou incohérente. Vérifiez la forme juridique et le capital de la société, ainsi que le SIREN/SIRET du client si la facture concerne une entreprise française.',
            $exception->getErrorCode() === 'INVOICE_CLIENT_BILLING_DETAILS_INCOMPLETE' => 'La fiche du client est incomplète pour une facture conforme. Dans Clients, complétez le nom, l’adresse, le code postal, la ville et le code pays ISO à deux lettres, puis réessayez.',
            $exception->getErrorCode() === 'INVOICE_FACTURX_LINE_DATA_UNSUPPORTED' => 'Chaque ligne doit avoir une unité normalisée et une catégorie de TVA explicite compatible avec son taux. Complétez les champs de ligne puis réessayez.',
            $exception->getErrorCode() === 'LEGACY_NUMBERING_RECONCILIATION_REQUIRED' => 'La numérotation requiert une réconciliation préalable. Contactez l’administrateur de facturation.',
            $exception->getErrorCode() === 'IDEMPOTENCY_CONFLICT' => 'La tentative d’émission est en conflit. Rechargez la facture en lecture et contactez l’administrateur avant toute nouvelle tentative.',
            $status === 409 => 'Cette facture ne peut pas être émise dans son état actuel. Rechargez-la et contactez l’administrateur si le problème persiste.',
            $status === 422 => 'L’API a refusé les données de cette facture. Vérifiez la date et les informations du brouillon.',
            $status === null => 'Le résultat de l’émission est incertain. Rechargez la facture en lecture; si elle est toujours en brouillon, relancez depuis le même formulaire pour réutiliser la même tentative.',
            default => 'Le service de factures est temporairement indisponible. Rechargez la facture avant toute nouvelle tentative.',
        };

        return (new Response())->setError($status === null ? 503 : $status, $message);
    }
}
