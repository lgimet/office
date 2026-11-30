# OFFICE-COMPOSER-SECURITY-1 — Office

Date : 30 novembre 2026

Branche : `feature/office-composer-security-1`

Déploiement : `NOT_DEPLOYED`.

## Changement

`twig/twig` passe de 3.30.0 à 3.31.1 dans `composer.lock`, sans modifier `composer.json`, le SDK partagé ni ses versions. Twig 3.31.1 corrige les neuf avis présents dans l’audit initial du lock Office (CVE-2026-133763 à -133768, -133770, -133771 et -133772). Les avis officiels sont référencés dans le rapport API [OFFICE-COMPOSER-SECURITY-1.md](https://github.com/lgimet/Office-Api/blob/feature/office-composer-security-1/docs/reports/OFFICE-COMPOSER-SECURITY-1.md).

Le lock conserve `devsys/shared` à `e7c6f5eb8616f953037084bd95ec028c1eccec1f`, identique dans `vendor/devsys/shared`. La contrainte Twig `^3.0`, le PHP déclaré `^8.2` et les autres dépendances restent inchangés. L’installation finale par `composer install --prefer-dist --no-interaction` et `composer check-platform-reqs` passe sous PHP 8.4.24 / Composer 2.10.2.

## Test de rendu

Le test `InvoicePdfServiceTest::testInvoiceTemplateEscapesUntrustedValuesAndKeepsSafeLineBreaks` utilise l’environnement Twig réel configuré par `InvoicePdfService` et le template PDF de facture. Il vérifie l’échappement de contenu synthétique de client, ligne et note, et le maintien de retours à la ligne sûrs.

`composer test` : **184 tests, 615 assertions, 0 échec**. `npm run build`, `node --check public/assets/js/Object/Invoices.js`, `php -l tests/Unit/InvoicePdfServiceTest.php` et `git diff --check` : réussis. Le build n’a laissé aucun asset suivi modifié.

Audits finaux `composer audit --locked` et `composer audit --locked --no-dev` : **0 avis**. `composer validate` retourne 2 pour les métadonnées de publication déjà absentes (`description`, licence) ; `composer.json` n’est pas modifié et `composer audit` passe. Cette erreur de métadonnées ne masque aucun avis de sécurité.

## Limite et portée

`InvoicePdfService` active explicitement l’autoéchappement HTML ; le test couvre ce rendu. `BaseController` construit son propre environnement Twig sans option `autoescape`. Ce comportement préexistant de l’interface n’a pas été modifié dans ce lot de dépendances ; une activation globale doit être évaluée séparément pour ses effets sur les fragments HTML et les contextes d’attribut/JavaScript. Aucun test navigateur authentifié n’a été exécuté (`NOT_RUN`).

Aucun changement d’asset métier, appel production, données, facture, archive, OIDC, release ou configuration serveur. La [PR Office #32](https://github.com/lgimet/office/pull/32) est ouverte depuis le commit `2ba9d5448dd597a0888fb7d6b54539f9f71f7b4c` vers le `main` vérifié `f7113063e2bf9ba73dab3a389a41f17121e23691`. Elle est rapportée fusionnable, sans review ni statut de CI hébergée publié à la vérification ; elle n’a pas été fusionnée.
