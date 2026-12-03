# OFFICE-INVOICE-COMPLIANCE-1.1a — Paramètres Société en mode API

Date : 3 décembre 2026
Verdict : **`READY_FOR_REVIEW`**. Le formulaire est adapté pour lire et éditer l’émetteur API existant quand les dépendances sont disponibles. Le pin Shared courant ne contient pas encore le nouveau contrat ; aucune activation, configuration réelle, migration ou release n’a eu lieu.

## État de dépar

Checkout `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security`, branche `main`, HEAD de base `9ff482a7b4f20d19e22834141de71bf27de2525d`, propre avant ce lot. Changements locaux non commités/non poussés. Aucune release active modifiée.

Le formulaire Société existant persistait les champs locaux dans `company_settings`, tandis que les nouvelles émissions API utilisent l’émetteur choisi par `tenant_invoice_issuers` / `invoice_issuers` côté Office-Api. Le partage de la source légale est donc corrigé par lecture/écriture API explicite, sans double écriture automatique ni suppression des valeurs locales.

## Comportement livré dans le checkou

Avec `OFFICE_INVOICE_DRAFT_WRITE_API_ENABLED=true`, le contrôleur lit la fiche API et remplace les champs d’identité affichés par ces valeurs, même si certaines sont vides. Une erreur de lecture API affiche une erreur actionnable ; les valeurs locales ne servent pas de fallback. Une section repliable compare la copie locale historique et la source API sans enregistrer automatiquement la copie. Le SIREN reste en lecture seule.

Les champs d’identité, bancaires et pied de facture sont envoyés à l’API ; les paramètres locaux encore nécessaires restent locaux. Les notes PMD/PMT/AAB continuent d’utiliser leur service et route API existants. Avant l’écriture, les deux groupes sont validés ; l’émetteur est envoyé avec son numéro de révision, puis les notes et paramètres locaux sont sauvegardés par leurs mécanismes séparés. Les erreurs API, réponses incertaines et sauvegardes partielles sont visibles et demandent un rechargement avant reprise. Un échec ne produit pas de succès global. Si le compte ne peut pas modifier l’émetteur, l’interface l’indique et ne prétend pas l’avoir mis à jour.

Le mode historique continue d’utiliser les paramètres locaux et son chemin de sauvegarde existant. `.env.example` documente les scopes `read:invoice-issuer` et `write:invoice-issuer`; aucune variable `.env`, session, grant OAuth ou configuration réelle n’a été modifiée.

## Dépendance et limites de livraison

Le checkout Office est épinglé par `composer.lock` à `devsys/shared` révision `e7c6f5eb8616f953037084bd95ec028c1eccec1f` (`origin/main`). Le wrapper ajouté dépend des méthodes `InvoicesApi::invoiceIssuerSettings()` et `updateInvoiceIssuerSettings()` préparées dans le checkout Shared sur `feature/office-invoice-legal-identity-1`; elles ne sont pas dans la révision épinglée. Aucun lock/vendor n’a été modifié. Ne pas activer le formulaire API avant publication Shared, mise à jour ciblée du lock et disponibilité des endpoints API/scopes.

Après livraison, l’opérateur ouvrira Paramètres > Société, comparera la source API à la copie locale, confirmera les valeurs réelles puis sauvegardera avec un rôle autorisé. Si l’émetteur API est absent, ambigu, partagé ou mal configuré, arrêter et utiliser la procédure d’administration ; aucun paramètre réel n’a été lu ou modifié dans ce lot.

## Fichiers modifiés

- `.env.example`, `config/services.php`
- `src/Controllers/Company.php`, `src/Services/CompanySettingsService.php`, `src/Services/CompanyInvoiceNotesService.php`
- nouveaux contrats/adaptateurs : `src/Services/CompanyInvoiceIssuerGatewayInterface.php`, `CompanyInvoiceIssuerService.php`, `CompanyInvoiceNotesGatewayInterface.php`, `SharedCompanyInvoiceIssuerGateway.php`
- `src/Views/Company/form.twig`
- `tests/Unit/CompanySettingsServiceTest.php` et tests ajoutés `CompanyInvoiceIssuerServiceTest.php`, `CompanyControllerInvoiceIssuerTest.php`

Le formulaire conserve le design existant. Les copies locales restent disponibles pour le mode historique et la comparaison, mais elles ne sont pas une source de repli quand le mode API est actif.

## Vérification

- `./vendor/bin/phpunit tests/Unit/CompanySettingsServiceTest.php tests/Unit/CompanyInvoiceIssuerServiceTest.php tests/Unit/CompanyInvoiceNotesServiceTest.php tests/Unit/CompanyControllerInvoiceIssuerTest.php` : **14 tests, 44 assertions, PASS**.
- `php -l` sur tous les PHP modifiés/nouveaux et `git diff --check` : **PASS**.
- Pas de recette navigateur, pas de test sur une identité réelle, pas d’émission, de déploiement, de modification de `.env`, de client OAuth ou de données.

## Ordre et rollback

Publier Shared d’abord, puis mettre à jour uniquement `devsys/shared` dans `composer.lock` Office vers la révision publiée. Vérifier/autoriser les deux nouveaux scopes du client OAuth Office par la procédure normale. Déployer l’API avant Office ; garder le flag existant inchangé jusqu’à disponibilité conjointe de l’API, SDK, scopes et interface. Après livraison, l’opérateur confirme et enregistre les valeurs API depuis le formulaire avant toute émission concernée par le lot 1.1.

Rollback applicatif local (si les changements ne sont pas mêlés à d’autres modifications des mêmes chemins) :

```sh
cd /home/devsys/office-deploy/worktrees/office-spotcard-api-1-security
git restore -- .env.example config/services.php src/Controllers/Company.php src/Services/CompanyInvoiceNotesService.php src/Services/CompanySettingsService.php src/Views/Company/form.twig tests/Unit/CompanySettingsServiceTest.php
rm -f docs/reports/OFFICE-INVOICE-COMPLIANCE-1.1a.md src/Services/CompanyInvoiceIssuerGatewayInterface.php src/Services/CompanyInvoiceIssuerService.php src/Services/CompanyInvoiceNotesGatewayInterface.php src/Services/SharedCompanyInvoiceIssuerGateway.php tests/Unit/CompanyControllerInvoiceIssuerTest.php tests/Unit/CompanyInvoiceIssuerServiceTest.php
```

Ne pas réinitialiser les paramètres locaux ni les valeurs API saisies ; ne pas retirer la migration additive côté API. Le checkout Shared conserve également son `.phpunit.result.cache` préexistant, hors périmètre.
