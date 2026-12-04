# SPOTCARD-OFFICE-SUBSCRIPTION-2 — Affichage du journal

## État

**`READY_FOR_CONSOLIDATED_GO` — composant Office préparé et publié, sans déploiement.**

Le journal Office en mode API affiche les méthodes réellement renvoyées : virement bancaire, carte bancaire et prélèvement SEPA. Le formulaire de règlement Office reste limité à `bank_transfer`; il ne permet pas de saisir manuellement un règlement Stripe. Le hotfix `OFFICE-INVOICE-PAYMENTS-1.1` demeure dans `main` (`c8f9d97` comme base de cette modification); `Invoices.php` n'a pas été modifié ici.

## Dépendance Shared

Shared est publié sur `main` à `4433feec5b412d5d908eba02524a8f20408197db` (PR #22). Le `composer.lock` de ce dépôt épingle précisément ce SHA pour `devsys/shared`. Le seul paquet modifié dans le lock est `devsys/shared`; les dépendances transitives restent inchangées (`guzzlehttp/guzzle` 7.17.0). Le `vendor/devsys/shared` de ce checkout non actif a été installé depuis le lock et vérifié au SHA publié; aucun vendor de release active n'a été modifié.

## Fichiers

- `src/Views/Invoices/view.twig` : libellés de rendu pour `bank_transfer`, `card` et `sepa_debit`.
- `tests/Unit/DevsysInvoiceReadServiceTest.php` : journal synthétique carte/SEPA rendu avec les bons libellés, sans action de paiement manuelle ajoutée.
- `composer.lock` : pin Shared ciblé.
- ce rapport.

## Vérifications

- `DevsysInvoiceReadServiceTest.php --filter='PaymentJournalUsesSharedSdkAndRendersOnlyWhenApiProvidesPermission'` : **PASS, 1 test / 16 assertions**.
- `composer install --no-interaction --no-scripts --no-plugins` dans ce checkout source : **PASS**, installation de Shared à `4433feec5b412d5d908eba02524a8f20408197db` depuis le lock.
- `composer validate --no-check-publish` : valide; avertissement préexistant d'absence de licence déclarée dans `composer.json`.
- `composer check-platform-reqs --no-dev` : **PASS** sur PHP 8.4.24 et extensions installées.
- Lint du test et `git diff --check` : **PASS**.

Le test de rendu utilise des objets synthétiques; il ne prouve ni lecture d'une API en production ni règlement réel. Aucun paiement, abonnement ou changement de donnée n'a été effectué.

## Publication et suite

Le correctif est publié sur `main`; le SHA du commit Office et le statut du push sont consignés dans `SPOTCARD-OFFICE-SUBSCRIPTION-2-DEPLOY.md` côté Office-Api. Le déploiement Office reste à préparer dans la candidate consolidée puis soumis au GO opérateur unique. Aucun dépôt SpotCard, cron, flag ou modèle documentaire SEPA n'a été modifié. SEPA documentaire reste fermé; le pilote envisagé demeure carte uniquement.
