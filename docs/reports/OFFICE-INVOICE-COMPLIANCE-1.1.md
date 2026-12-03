# OFFICE-INVOICE-COMPLIANCE-1.1 — Adaptation Office

Date : 3 décembre 2026 (Europe/Paris)
Verdict : **`READY_FOR_REVIEW`**. Ce rapport accompagne le changement Office-Api décrit dans [le rapport principal](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.1.md). Aucun déploiement, accès à la base réelle, émission, commit ou push n’a été effectué.

## Base et périmètre

- Checkout existant : `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security`, branche `main`, HEAD initial `3d374cbb2e2bdad8656468165d249ef7fa6db84d`.
- Release active observée en lecture seule : `/home/devsys/office-deploy/current` → `office-spotcard-api-1-deploy-20261201-00785c9-r1`. Les fichiers applicatifs de cette release sont restés inchangés.
- SDK partagé : Office épingle dans `composer.lock` la révision `e7c6f5eb8616f953037084bd95ec028c1eccec1f`. Le checkout de source partagé utilisé pour l’adaptation est sur une branche de travail préexistante ; la nouvelle allowlist `siren`/`legal_type` n’est pas encore publiée ni intégrée au lock ou à `vendor` d’Office.

## Modifications Office

- `src/Services/DevsysInvoiceReadService.php` lit `client.siren` depuis le snapshot API et l’expose à la vue.
- `src/Views/Invoices/view.twig` affiche le SIREN dans la fiche facture quand le snapshot en contient un. Les factures historiques sans ce champ restent affichées sans valeur reconstruite depuis le client courant.
- `src/Controllers/Invoices.php` reconnaît l’erreur métier `INVOICE_LEGAL_IDENTITY_INCOMPLETE` (422).
- `src/Services/InvoiceFacturXErrorFormatter.php` traduit les noms de champs autorisés en libellés compréhensibles, sans rendre les identifiants internes arbitraires. Le message précise qu’aucun numéro n’a été attribué.

Le comportement de paiement, la fiche client maître, l’accès tenant/source et les factures archivées ne sont pas modifiés. Le formulaire Société n’a pas été changé : les champs de forme juridique et de capital y existent déjà, mais leur propagation vers `invoice_issuers` est à résoudre séparément avant le pilote. Aucun changement de `composer.lock`, `vendor`, configuration ou release active.

## Contrat et tests

Le SDK partagé utilise une allowlist stricte pour les propriétés du client. L’adaptation source nécessaire autorise `siren` et `legal_type` ; le commit SDK est préparé sur `feature/office-invoice-legal-identity-1`, basé sur la version `origin/main` épinglée par Office. Sans mise à jour coordonnée du paquet, le snapshot étendu ne doit pas être servi à une version Office encore épinglée sur l’ancienne allowlist. Voir l’ordre de livraison et le rollback dans le rapport principal.

- `php -l src/Controllers/Invoices.php` : PASS.
- `php -l src/Services/InvoiceFacturXErrorFormatter.php` : PASS.
- `php -l src/Services/DevsysInvoiceReadService.php` : PASS.
- `git diff --check` : PASS au contrôle ciblé.
- Aucun test de navigateur n’a été réalisé. Les vérifications PDF/XML utilisent uniquement un document synthétique et sont consignées dans le rapport Office-Api. La recette opérateur doit vérifier l’affichage du SIREN sur un pilote après intégration du SDK et déploiement contrôlé.

## Empreintes et rollback

SHA-256 après modification :

| Fichier | SHA-256 |
|---|---|
| `src/Controllers/Invoices.php` | `c27a2b88f6d7d9429099adf3cedf55063915d5f805c1d74ab9954049e913bb11` |
| `src/Services/DevsysInvoiceReadService.php` | `8c5cdc884f0cf1dd8c350afd88f7293ab1f6c2230df46b068709cbfb61f49a9b` |
| `src/Services/InvoiceFacturXErrorFormatter.php` | `6fdeb937e352e2d34c9c0f734fefcb68e3373e3b9160c39bcf7219aeeb77637c` |
| `src/Views/Invoices/view.twig` | `efd5b354ca3fff40374d692cb6409df076773b4fa8381981a2591dd8f1fcd404` |

Les fichiers d’origine de la release active n’ont pas changé.

Rollback source : `git restore -- src/Controllers/Invoices.php src/Services/DevsysInvoiceReadService.php src/Services/InvoiceFacturXErrorFormatter.php src/Views/Invoices/view.twig`, puis supprimer ce rapport. Dans le checkout Shared, restaurer uniquement son DTO ; préserver `.phpunit.result.cache`, changement étranger au lot.
