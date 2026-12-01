# OFFICE-TWIG-SECURITY-1-BROWSER — qualification navigateur

Date : 1 décembre 2026

Verdict : **`TWIG_SECURITY_BROWSER_BLOCKED`**

## Résumé

La recette n’a pas atteint l’étape de chargement des pages : Chromium téléchargé par Playwright quitte immédiatement avant de créer une page, car l’hôte Debian 11 ne possède pas trois bibliothèques nécessaires (`libnspr4.so`, `libnss3.so`, `libnssutil3.so`). Je n’ai installé aucune dépendance système et n’ai pas contourné le contrôle de lancement. Les scénarios B01–B10 sont donc tous **`NOT_RUN`**. Ce résultat ne confirme ni n’infirme le comportement dans un navigateur.

Le harness de recette reproductible est ajouté sous `tests/browser/`. Son routeur a été smoke-testé en local : il a rendu le vrai dashboard Twig et un fragment de liste client avec HTTP 200. Ce smoke test PHP ne constitue pas un test Chromium. Le flux authentifié Office/OIDC est **`AUTHENTICATED_FLOW_NOT_RUN`**.

## Références et état Git

- `origin/main`, vérifié par `git ls-remote` puis fetch explicite : `8fbef3b023994da5e202178417fbb325bc88e1c0`.
- PR Office #33 : [https://github.com/lgimet/office/pull/33](https://github.com/lgimet/office/pull/33), base `main` toujours à ce SHA, état `OPEN` lors du préflight.
- HEAD de PR au préflight : `0c8790ce3342f3b3599f5075abe5b330e7b18629` (rapport et correctifs de la phase précédente). Le harness et ce rapport ont été poussés dans le commit `f0d35d113ba62cd6e7a66e0da47da1024d81dd8e` sur la même branche/PR.
- Worktree de développement : `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security`, branche `feature/office-twig-security-1`. Aucune release ou copie servie n’a été utilisée.
- Aucun changement à `composer.json`, `composer.lock`, `package.json` ou lock npm.

## Environnement et isolation

- Debian GNU/Linux 11 (Bullseye), x86-64 ; PHP 8.4.24, Node 22.23.1, npm 12.1.0.
- Playwright 1.65.1, 1.64.1 et 1.63.0 ont tous refusé l’installation de Chromium avec `Playwright does not support chromium on debian11-x64`. La documentation de version Playwright annonce la fin de prise en charge de Debian 11 dans la version 1.65 : [notes de version Playwright](https://playwright.dev/docs/release-notes).
- Playwright **1.58.2** a été installé temporairement sous `/tmp/office-twig-browser-20261201`; il a téléchargé Chrome for Testing **145.0.7632.6** (Chromium Playwright v1208) et son headless shell. Aucun fichier Composer/npm du dépôt n’a été modifié.
- Le lancement de `chrome-headless-shell` échoue avec `error while loading shared libraries: libnspr4.so: cannot open shared object file`. `ldd` confirme également l’absence de `libnss3.so` et `libnssutil3.so`; aucune de ces bibliothèques n’a été trouvée dans les emplacements vérifiés (`ldconfig`, `/usr/lib`, `/lib`, `/opt`, `/home/devsys/office-deploy`).
- Un essai de namespace réseau local (`unshare -n`) échoue avec `Operation not permitted`. Le harness serveur ne contient aucun client HTTP sortant et ne sert que des fixtures; le script Playwright, lorsqu’il peut démarrer, n’autorise que `127.0.0.1`, intercepte et bloque les autres origines et refuse leur résolution DNS. Aucun navigateur n’ayant démarré, ces protections n’ont pas été exercées par cette exécution.
- Avant installation : `/tmp` disposait de 14 Gio libres et `/home/devsys` de 17 Gio. Après téléchargement temporaire : environ 13 Gio libres sur `/tmp` et 17 Gio sur `/home/devsys`; le répertoire Playwright occupe environ 641 Mio. Aucun cache, worktree, release ou backup n’a été supprimé.
- Serveur PHP de recette bindé uniquement sur `127.0.0.1`, terminé après les requêtes de smoke test. Le routeur exige `OFFICE_TWIG_BROWSER_TEST=1`, le Host loopback exact et un fichier d’état contenu dans le répertoire de preuves privé (mode 0700). Pas de DB, secrets, cookies, session OIDC ou API distante.

## Harness ajouté

- `tests/browser/router.php` : routeur local uniquement. Il récupère l’environnement Twig de `BaseController` par réflexion et rend les vrais `DashboardController/dashboard.twig`, inclusions et fragments `Clients/list.twig`, `Clients/form.twig`, `Client/form.twig`, `ClientTypes/list.twig`, `Invoices/list.twig`, `Invoices/form.twig`, `Invoices/view.twig`. Les réponses de données/persistance sont synthétiques et enregistrées dans un fichier de test sous `/tmp`.
- `tests/browser/office-twig-security.mjs` : script Playwright fail-closed, démarre son serveur PHP local, configure le blocage des origines distantes, exécute les scénarios B01–B10 et écrit les preuves sous le répertoire privé configuré. Il ferme navigateur/serveur dans son `finally`.
- `tests/browser/README.md` : installation temporaire sans dépendance de dépôt et commande de reproduction.
- Aucun contrôleur applicatif, middleware, OIDC ou code métier n’a été contourné ou modifié. Le harness appelle les vrais templates et modules JavaScript, mais ne construit pas une session authentifiée et n’invoque pas les vrais contrôleurs API.

### Résultat de la matrice navigateur

| ID | Résultat | Motif |
|---|---|---|
| B01 | `NOT_RUN` | Chromium n’a pas démarré; fenêtres/navigation non exercées. |
| B02 | `NOT_RUN` | Tables, pagination, tri, recherche et actions non exercés au navigateur. Les tests DOM simulés précédents ne sont pas comptés. |
| B03 | `NOT_RUN` | Sélection, clavier et valeur soumise non exercés au navigateur. |
| B04 | `NOT_RUN` | Sélection multiple et formulaire réel non exercés au navigateur. |
| B05 | `NOT_RUN` | Toasts et confirmations réels non exercés au navigateur. |
| B06 | `NOT_RUN` | Soumission client locale non exercée au navigateur. |
| B07 | `NOT_RUN` | Lignes, taux, calculs et sauvegarde facture non exercés au navigateur. |
| B08 | `NOT_RUN` | Journal, erreur/retry, clé d’idempotence et facture externe lecture seule non exercés au navigateur. |
| B09 | `NOT_RUN` | Pas d’assertion DOM ni de marqueur exécuté dans Chromium. |
| B10 | `NOT_RUN` | Pas de capture desktop/mobile; aucun rendu visuel n’est revendiqué. |

## Commandes et résultats

- Installation temporaire : `npm install --prefix /tmp/office-twig-browser-20261201 --no-audit --no-fund --save-exact playwright@1.58.2` — PASS.
- Installation navigateur : `PLAYWRIGHT_BROWSERS_PATH=/tmp/office-twig-browser-20261201/browsers npx playwright install chromium` — PASS; Chrome for Testing 145.0.7632.6 téléchargé.
- Lancement du navigateur par `tests/browser/office-twig-security.mjs` — **FAIL avant page/context** pour les bibliothèques manquantes ci-dessus.
- Smoke test du vrai routeur Twig, sans navigateur : `GET /` → HTTP 200, 8 092 octets; `POST /Clients/list` → HTTP 200, 3 420 octets; le fragment renvoyé contient le vrai template `Clients/list.twig` — PASS, mais pas un résultat B01–B10.
- `composer test` — PASS, 185 tests / 624 assertions.
- `node tests/js/twig-security-dom.test.mjs` — PASS, 4 tests; avertissement Node préexistant sur le mode ESM implicite des modules JS.
- `npm run build` — PASS.
- `node --check` sur les modules concernés et le script navigateur — PASS.
- `php -l tests/browser/router.php` — PASS.
- `composer audit --locked` et `composer audit --locked --no-dev` — PASS, aucune advisory ni dépendance abandonnée.
- `git diff --check` — PASS.
- Audits API/shared et pipeline PDF/Factur-X non rejoués : aucun contrat, SDK ou pipeline documentaire n’a été modifié dans ce complément.

Les preuves techniques non sensibles et synthétiques sont conservées hors dépôt dans `/tmp/office-twig-browser-20261201/evidence/` (mode 0700) : `failure.json`, `dashboard.html`, `list.json`, `router.log` et états synthétiques. Aucune capture d’écran n’existe, car aucune page Chromium n’a été créée. Aucun token, cookie ou donnée métier réelle n’y figure.

## Anomalies, corrections et non-actions

Aucune régression applicative n’a pu être observée faute de navigateur. Aucun correctif applicatif n’a été apporté dans ce complément; seuls le harness et ce rapport sont ajoutés. Aucun accès à Office, API, login, MCP ou autre service réel; aucune connexion de données, écriture métier, migration, facture, paiement, document, configuration, OIDC, gate, release ou vhost n’a été utilisé ou modifié. La PR #33 reste non fusionnée.

**Prochaine action unique :** exécuter ce harness dans un conteneur de test isolé disposant déjà de `libnspr4`, `libnss3` et `libnssutil3`, puis renseigner les résultats B01–B10 avant la fusion de la PR #33.
