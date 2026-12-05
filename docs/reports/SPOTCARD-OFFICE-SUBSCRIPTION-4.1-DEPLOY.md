# SPOTCARD-OFFICE-SUBSCRIPTION-4.1-DEPLOY — Office Web

Date : 2026-12-05

Verdict : **`DEPLOYED_READY_FOR_INTERFACES`**. Office Web, Shared et Office-Api sont livrés sur les candidates approuvées. Le journal Office peut lire la preuve durable et masque la saisie manuelle dès qu'une collecte est réservée. Aucune acquisition, charge Stripe, émission ou recette pilote n'a été exécutée. Le flux authentifié avec une session opérateur Office reste `NOT_RUN`.

## Révisions et changements

- Shared `main` : code `1530b4848500895f80d5b4c040f813943f904f43`. Nouveau DTO `InvoicePaymentCollection` typé nullable; validation stricte de la forme renvoyée par Office; conflit entre preuve et `can_record=true` refusé fermé. Réponses historiques sans champ et `collection: null` compatibles; constructeur historique préservé.
- Office Web `main` : code `f0b97eb7eed4114f3df16b9b1c3675e32388a311`. Le lock épingle seulement ce SHA Shared; Guzzle et les autres dépendances restent inchangés. Le commit de déploiement précédent `250ee11` est conservé dans l'ascendance et n'a pas été recréé.
- `src/Views/Invoices/view.twig` montre « Collecte gérée par SpotCard », maintient solde, journal et snapshot légal et masque le formulaire dès que la preuve existe, même si `can_record` est contradictoire.
- `src/Controllers/Invoices.php` traduit le refus de concurrence sans fallback local; `public/assets/js/Object/Invoices.js` rafraîchit le journal sur 409. Le hotfix `idempotency_key` reste présent. Les factures historiques et campagnes sans preuve conservent leurs permissions serveur.
- Shared : `src/Api/Devsys/Invoices/Dto/InvoicePaymentCollection.php`, `InvoicePaymentJournal.php`, `tests/Api/Devsys/Invoices/InvoicesApiTest.php`.
- Office : `composer.lock`, `src/Controllers/Invoices.php`, `src/Views/Invoices/view.twig`, `public/assets/js/Object/Invoices.js`, tests unitaires ciblés, `tests/browser/router.php` et `tests/browser/office-twig-security.mjs`.

## Tests et candidate active

- Shared `InvoicesApiTest.php` : **42 tests / 247 assertions — PASS**.
- Office tests `DevsysInvoiceReadServiceTest.php` et `InvoicesRecordPaymentTest.php` : **16 / 117 — PASS**; le 409 ne fait ni retry ni fallback SQL.
- Harness navigateur local, fixtures synthétiques : **B01–B11 PASS**, 0 erreur JS, 0 erreur HTTP locale inattendue. B11 vérifie 409, rafraîchissement et formulaire supprimé. Aucun endpoint réel ni OIDC n'est appelé.
- Lint PHP/JS et `git diff --check` : PASS. Office candidate Composer validation, plateforme PHP 8.4.24 et audit sans advisory : PASS.
- L'archive GitHub dist de Shared retourne 404. Le source local a été vérifié au SHA `1530b4848500895f80d5b4c040f813943f904f43`; `.git` est absent de `vendor` dans la candidate et l'autoload du DTO passe.
- Candidate active `/home/devsys/office-deploy/releases/office-spotcard-subscription-4.1-20261205-f0b97eb-r1`; archive `/home/devsys/office-deploy/artifacts/office-spotcard-subscription-4.1-20261205-f0b97eb-r1.tar.gz`, SHA-256 `f342482a385c4cf92ae09e5b34233b7d10c76c48bd3f079c9f9b1cc4df019474`.
- `SHA256SUMS` a été vérifié; aucun hardlink vers la release précédente. `current` pointe sur cette candidate. `.env` conserve `/home/devsys/office/.env`; l'absence de `storage` dans la release active initiale a été préservée. Le vhost Office reste sur `current/public`, sans réécriture.

## Déploiement et limites

Le reload gracieux global `php8.4-fpm.service` a réussi après bascule Office; tous les pools configurés ont été conservés. Le reload gracieux global Apache a ensuite accompagné la bascule API/login. Les deux services sont actifs, les configtests passent et aucun log error/alert n'a été relevé depuis la fenêtre.

GET local sans session : Office `/` retourne 302 vers l'authentification. Aucun formulaire n'a été contrôlé avec une session authentifiée légitime; `NOT_RUN` ne constitue pas une preuve du rendu depuis un worker pour un utilisateur connecté.

Le rapport principal, qui consigne le SQL, la sauvegarde, les vhosts, les gates, le scope OAuth et le rollback, est [SPOTCARD-OFFICE-SUBSCRIPTION-4.1-DEPLOY — Office-Api](https://github.com/lgimet/Office-Api/blob/main/docs/reports/SPOTCARD-OFFICE-SUBSCRIPTION-4.1-DEPLOY.md).

Aucun pilote SpotCard n'est autorisé par ce rapport. Les interfaces QR et la qualification authentifiée/Stripe test restent la suite distincte.
