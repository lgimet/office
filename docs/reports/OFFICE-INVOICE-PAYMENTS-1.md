# OFFICE-INVOICE-PAYMENTS-1 — Office Web

**État initial de la fonctionnalité complète :** `feature/office-invoice-payments-1`, non fusionnée. Base : `05cf28a5e24f599f3b953e17ae9596bd40a5fb6e`. L’addendum 1.1 ci-dessous décrit le hotfix direct ciblé et son état courant.

La fiche facture API affiche un bloc « Règlements » avec le total TTC, encaissé, reste dû, statut calculé et historique. L'action d'enregistrement n'est affichée que lorsque le service SDK confirme l'autorisation. Le formulaire est authentifié, CSRF-protégé et ne permet pas de saisir un statut ; l'idempotency key est conservée lors d'un retry. Les erreurs ou indisponibilités API sont présentées comme telles, sans solde fictif ni fallback SQL. Les factures historiques sans journal sont décrites comme « aucun règlement enregistré », non comme une preuve qu'elles n'ont pas été payées. Un brouillon déjà réglé indique que l'émission est temporairement bloquée jusqu'à qualification du rendu payé.

Le trajet reste contrôleur/service Office → `shared/InvoicesApi` → API. Aucun SQL métier Office ni appel HTTP direct ajouté. La lecture commerciale et les protections des factures externes restent inchangées.

| Contrôle | Résultat |
|---|---|
| `composer test` | PASS — 184 tests, 608 assertions |
| `npm run build` | PASS |
| `node --check public/assets/js/Object/Invoices.js` | PASS |
| PHP lint ciblé | PASS |
| `git diff --check` | PASS |
| SDK dans lock et vendor | PASS — `90609ffed069ecd80fb55b7e247184cb677826ed` |

La mise à jour Composer est limitée à `devsys/shared`; aucune mise à jour globale. `vendor/devsys/shared` occupe 1,3 Mio, dont 784 Kio de métadonnées Git. Les 17 Gio libres signalés au contrôle de fin sont sur `/dev/sdb`; aucun cache/worktree/release n'a été supprimé.

Lors de la résolution Composer ciblée, Composer a signalé des avis de sécurité sur un package. Leur analyse n'était pas dans le périmètre et aucune dépendance n'a été changée pour y répondre.

La revue automatique de la PR a signalé deux défauts de l'action de règlement : l'écouteur était retiré après un premier échec et la vue existante n'était pas forcée à se rafraîchir après succès. Les deux points sont corrigés dans la tête de branche : l'écouteur reste lié pour un retry et le succès recharge la fiche existante. Ces changements sont contrôlés par l'inspection du chemin et la vérification syntaxique JS ; le dépôt n'a pas de suite de tests JavaScript configurée.

Branche : `feature/office-invoice-payments-1`. Code initial `b2e7df1d92ec06a22b7014d9c57b83271708fa72`; corrections de retry/rafraîchissement `011ee12a29dc435cd46ddca9c9aeb53a24c3578b`. PR Office [#30](https://github.com/lgimet/office/pull/30), dépendante de l'API [#37](https://github.com/lgimet/Office-Api/pull/37) et du SDK [#16](https://github.com/lgimet/shared/pull/16). Aucune modification des assets compilés suivis n'a été détectée. Aucun déploiement ni accès métier de production.

**Verdict : `PAYMENTS_IMPLEMENTED_READY_FOR_REVIEW`** — UI et tests sont prêts à revue dans la PR #30 ; l'API et le SDK correspondants sont proposés par les PR #37 et #16. Aucun merge ou déploiement.

## Addendum OFFICE-INVOICE-PAYMENTS-1.1 — hotfix direct du contrôleur

**Verdict : `HOTFIX_APPLIED_READY_FOR_MANUAL_PAYMENT_RECIPE`.** Cet addendum supersède uniquement l’état de déploiement du contrôle de clé d’idempotence ci-dessous ; il ne signifie pas que les anciennes PR API/SDK de la fonctionnalité complète ont été fusionnées ou déployées.

### Cause et correctif

La release active résolue par `/home/devsys/office-deploy/current` est `/home/devsys/office-deploy/releases/office-invoice-compliance-1.2-20261203-5f2bf38-r1`. Le vhost `office.devsys.fr.conf` utilise `/home/devsys/office-deploy/current/public`. Avant correction, le SHA-256 de `src/Controllers/Invoices.php` était `c27a2b88f6d7d9429099adf3cedf55063915d5f805c1d74ab9954049e913bb11`, identique au checkout source `main` (`6cab07d`). La cause est confirmée dans les deux copies : `recordPayment()` envoyait `idempotency_key` à `assertNoTenantSelectors()`, dont la liste globale la rejette, alors que le formulaire Twig la transmet et que l’allowlist de règlement et le SDK l’acceptent.

Le seul changement runtime retire `idempotency_key` d’une copie passée au contrôle des sélecteurs. Le tableau original est conservé pour l’allowlist, le DTO et `recordInvoicePayment()` ; la clé ne change pas. Les autres sélecteurs, champs inconnus, routes brouillon, contrôles d’accès, CSRF, validation SDK, erreurs, retries et payload de règlement ne changent pas. Aucun asset, dépendance, contrat, API, fallback SQL ou donnée de facture n’a été modifié.

### Tests

- Nouveau `InvoicesRecordPaymentTest.php`, testé avec le vrai contrôleur, le vrai `DevsysInvoiceReadService` et le vrai SDK, derrière `MockHandler` Guzzle : clé identique dans l’en-tête du POST, payload et identifiant facture, succès puis replay ; six sélecteurs interdits ; champ inconnu ; clé absente/malformée sans POST ; facture historique et facture API annulée sans POST ; garde brouillon inchangée.
- `vendor/bin/phpunit --do-not-cache-result tests/Unit/InvoicesRecordPaymentTest.php tests/Unit/DevsysInvoiceDraftServiceTest.php tests/Unit/RouterCsrfTest.php` : **29 tests, 181 assertions, PASS**.
- Lint PHP du contrôleur et du nouveau test : PASS. `git diff --check` : PASS.
- Les tests utilisent des réponses HTTP synthétiques et des objets hors chemin non exercés construits sans constructeur ; aucun appel métier réel ni mutation SQL. Les contrôles AuthRequired/CSRF sont conservés et la suite RouterCsrf reste exécutée ; la session opérateur de recette n’a pas été utilisée.

### Application active, manifeste et OPcache

Le contrôleur corrigé a été copié atomiquement dans la release active après relecture de `current`. Le chemin est resté inchangé. Propriétaire et mode avant/après : `devsys:www-data`, `0644`. SHA-256 actif avant : `c27a2b88f6d7d9429099adf3cedf55063915d5f805c1d74ab9954049e913bb11`. SHA-256 après, identique au checkout corrigé : `4f7c1d55627cd07f24b228ed40c6bc7022c819ec93b6562e45e5d8c611333606`.

Sauvegardes privées avant toute modification : `/home/devsys/office-deploy/backups/office-invoice-payments-1.1-20261204T110833+0100/`. Le répertoire est `root:root 0700` et les deux fichiers sont `root:root 0600` : `active.Invoices.php.before` et `checkout.Invoices.php.before`. Leur SHA-256 avant modification est identique (`c27a2b88f6d7d9429099adf3cedf55063915d5f805c1d74ab9954049e913bb11`). Les originaux étaient tous deux `devsys:www-data 0644`.

Le manifeste immuable `SHA256SUMS` (`5921adf232553d6c5da844ffc88bcc4f49c62b1f98b85ef35611bff352c446f6`) et `RELEASE-MANIFEST.md` (`ef98aaae2118d4f46a286f830ffb8065394e93f3cee96dcff06e8db284413beb`) n’ont pas été modifiés. Le contrôle de 3 553 entrées de sommes confirme une seule divergence volontaire : `src/Controllers/Invoices.php`. La somme publiée dans `SHA256SUMS` pour cette entrée reste donc celle du fichier original ; elle n’a pas été falsifiée.

Le vhost PHP Office utilise le socket `/run/php/php8.4-fpm.sock`. Le SAPI FPM actif annonce `opcache.enable=On`, `opcache.validate_timestamps=On`, `opcache.revalidate_freq=2`; aucun override correspondant n’a été trouvé dans les pools. Après le remplacement, une attente supérieure à l’intervalle a été suivie d’un GET anonyme `/` (302) qui exécute la découverte des contrôleurs, et d’un GET anonyme à l’action POST-only `Invoices/recordPayment` (405). Aucun POST de paiement, phpinfo, route de diagnostic, reload ou restart n’a été effectué. Apache et PHP 8.4 FPM sont actifs ; aucun journal d’erreur Apache/FPM n’a été relevé depuis le hotfix.

Flags lus, non modifiés : `OFFICE_INVOICE_READ_API_ENABLED=true`, `OFFICE_INVOICE_DRAFT_WRITE_API_ENABLED=true`, `OFFICE_INVOICE_FACTURX_ENABLED=true`.

### Checkout source et rollback

Le même changement et le test sont dans le checkout existant `main`, plus cet addendum de rapport. Le checkout n’avait pas de changements préexistants au début ; les modifications locales du lot sont limitées à `src/Controllers/Invoices.php`, `tests/Unit/InvoicesRecordPaymentTest.php` et ce rapport. Après l’autorisation explicite de l’opérateur, ces trois fichiers sont publiés sur `origin/main` dans un commit ciblé ; les commits locaux antérieurs hors périmètre ne sont pas inclus.

Rollback ciblé, à effectuer uniquement si nécessaire. Il refuse un changement de release ou un fichier actif différent du SHA hotfix ; `install` crée le temporaire dans le dossier du fichier actif et `mv` fait le remplacement atomique en restaurant le propriétaire et mode précédents :

```sh
set -euo pipefail
release=/home/devsys/office-deploy/releases/office-invoice-compliance-1.2-20261203-5f2bf38-r1
current=/home/devsys/office-deploy/current
target="$release/src/Controllers/Invoices.php"
backup=/home/devsys/office-deploy/backups/office-invoice-payments-1.1-20261204T110833+0100/active.Invoices.php.before
test "$(readlink -f "$current")" = "$release"
test "$(sha256sum "$target" | awk '{print $1}')" = 4f7c1d55627cd07f24b228ed40c6bc7022c819ec93b6562e45e5d8c611333606
tmp=$(mktemp "$(dirname "$target")/.Invoices.php.rollback.XXXXXX")
install -o devsys -g www-data -m 0644 "$backup" "$tmp"
test "$(sha256sum "$tmp" | awk '{print $1}')" = c27a2b88f6d7d9429099adf3cedf55063915d5f805c1d74ab9954049e913bb11
mv -f -- "$tmp" "$target"
test "$(sha256sum "$target" | awk '{print $1}')" = c27a2b88f6d7d9429099adf3cedf55063915d5f805c1d74ab9954049e913bb11
sha256sum -c "$release/SHA256SUMS"
```

Après rollback, attendre l’intervalle de revalidation OPcache et faire les mêmes GET non mutatifs ; aucun reload FPM n’est requis avec la configuration observée. Ne pas modifier le manifeste durant le rollback.

### Recette opérateur restante

NOT_RUN par Codex. L’opérateur vérifiera d’abord le journal réel et le solde de `2026-0017 / SPC-22`. Si le reste dû est toujours 650 EUR, il pourra saisir successivement 250 EUR puis 400 EUR avec les dates et le moyen de paiement réellement choisis, vérifier le journal et le solde dans Office, et comparer les empreintes des archives avant/après. Aucune valeur ni tentative précédente n’a été présumée, et aucune opération de règlement n’a été envoyée pendant ce hotfix.
