# OFFICE-TWIG-SECURITY-1-BROWSER — qualification navigateur

Date : 1 décembre 2026

Verdict : **`TWIG_SECURITY_BROWSER_PASSED_READY_FOR_MERGE`**

## Résumé

Le navigateur Chromium démarre désormais avec Playwright 1.58.2. Les dix scénarios B01–B10 ont réussi dans un harness isolé, avec les vues Twig et les modules JavaScript réels de la branche, des réponses API synthétiques et un serveur PHP lié uniquement à `127.0.0.1`. Aucun appel à Office, à l'API, à OIDC ou à un autre service réel n'a été exécuté. Aucun défaut applicatif n'a été confirmé; les corrections de ce complément portent sur les sélecteurs, séquences et fixtures du harness.

Le flux authentifié Office/OIDC est **`AUTHENTICATED_FLOW_NOT_RUN`** : les vues et actions ont été exercées dans le contexte local synthétique autorisé par le lot, sans prétendre qualifier OIDC. Le code de la PR n'est pas fusionné ni déployé.

## Références et état Git

- `origin/main`, vérifié par `git ls-remote` puis fetch explicite : `8fbef3b023994da5e202178417fbb325bc88e1c0`.
- Worktree de développement : `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security`, branche `feature/office-twig-security-1`; HEAD avant ce complément : `de0ab6e4f05f8a897a1388f949cca63e5084997a`.
- PR Office #33 : [lgimet/office#33](https://github.com/lgimet/office/pull/33), base `main` au SHA ci-dessus, état `OPEN` lors de la vérification finale avant mise à jour.
- Branche distante avant ce complément : `de0ab6e4f05f8a897a1388f949cca63e5084997a`; la PR est restée ouverte sur cette même branche pendant la qualification.
- Aucun changement à `composer.json`, `composer.lock`, `package.json`, lock npm, aux modules applicatifs, ni au SDK.

## Navigateur et isolation

- Debian GNU/Linux 11 x86-64; PHP 8.4.24, Node 22.23.1, npm 12.1.0, Composer 2.10.2.
- `ldd` sur `chrome-headless-shell` ne signale plus de bibliothèque `not found`; `libnspr4.so`, `libnss3.so` et `libnssutil3.so` sont résolues par le linker. Leur installation système a été faite manuellement par l'opérateur avant cette reprise; aucun paquet système n'a été installé ou modifié par ce lot.
- Smoke test réel : Playwright 1.58.2 lance Chrome for Testing / Chromium **145.0.7632.6**, crée une page Chromium, lit son titre et ferme le navigateur avec succès.
- Le script démarre le serveur de test sur `127.0.0.1` avec un port libre, la racine `public/` du worktree et `tests/browser/router.php`. Le routeur exige `OFFICE_TWIG_BROWSER_TEST=1`, le Host loopback exact et un fichier d'état privé sous `/tmp/office-twig-browser-20261201/evidence` (mode 0700). Il utilise le vrai environnement Twig de `BaseController` et des réponses de fixtures synthétiques; aucune base de données, session réelle, donnée client réelle, API distante ou écriture métier n'est utilisée.
- Le navigateur n'a atteint que l'origine locale `http://127.0.0.1:<port>`. Les demandes de ressources vers `https://cdn.jsdelivr.net` et `https://fonts.googleapis.com` ont été interceptées puis abandonnées; aucune requête n'a atteint ces origines. Les icônes de police externe apparaissent donc sous forme de ligatures textuelles dans les captures, ce qui limite l'inspection visuelle de ces glyphes mais n'affecte pas les assertions fonctionnelles/sécurité.
- `Client/form.css` répond 404 dans la fixture car cette feuille optionnelle n'existe pas; le chargeur CSS traite explicitement un probe `HEAD` non réussi comme une feuille absente. Aucun autre HTTP local inattendu ni aucune erreur JavaScript/page n'a été observé. Le 503 de B08 est la première réponse simulée attendue du formulaire de règlement.
- Aucune sortie serveur vers un service réel, aucun cookie ou token réel. L'instance PHP et Chromium se sont fermés à la fin de chaque exécution. Les preuves synthétiques non sensibles sont restées privées dans `/tmp/office-twig-browser-20261201/evidence/` : `results.json`, `desktop.png`, `mobile.png`; ces artefacts ne sont pas ajoutés au dépôt.
- Espace au contrôle final : `/home/devsys` (volume `/dev/sdb`) 17 Gio libres, 12 % d'inodes utilisés; `/tmp` 13 Gio libres, 23 % d'inodes utilisés. Aucun cache, worktree, release ou backup n'a été supprimé.

## Résultats B01–B10

| ID | Résultat | Couverture observée |
|---|---|---|
| B01 | `PASS` | Dashboard et vrai fragment Twig Clients; ouverture, fermeture et réouverture sans fenêtre/tab dupliquée; nombre de requêtes synthétiques attendu. |
| B02 | `PASS` | Tables clients, types et factures; tri, recherche, défilement vers page 2 avec fixtures assez longues, actions, rafraîchissement et facture externe en lecture seule. |
| B03 | `PASS` | CustomSelect réel; options, navigation clavier, sélection et valeur cachée exacte. |
| B04 | `PASS` | Formulaire Twig legacy et CustomMultiSelect; options rendues comme texte, sélection multiple, badges, suppression, réouverture, valeurs cachées et aucun nœud SVG/IMG injecté. |
| B05 | `PASS` | Toasts/confirmations; message hostile rendu comme texte, retour `<br>` converti en élément, actions oui/non et aucun marqueur exécuté. |
| B06 | `PASS` | Formulaire client Twig; saisie et soumission vers le faux endpoint local, CSRF synthétique, valeurs exactes et rafraîchissement confirmé. |
| B07 | `PASS` | Formulaire facture Twig; ajout de lignes, taux 0/20/100 et valeur hostile, sélection client, affichage de données littérales, calcul total/remise et sauvegarde synthétique. |
| B08 | `PASS` | Vue facture et règlement synthétiques; snapshot à l'émission distinct du journal courant, erreur 503 puis retry à clé d'idempotence identique, double clic sans double envoi, rafraîchissement, nouvelle clé, état journal indisponible. |
| B09 | `PASS` | Assertions Chromium sur les valeurs hostiles initiales et mises à jour, absence de balises/handlers injectés ou marqueur exécuté, aucun endpoint Office/API/OIDC contacté; toutes les origines non locales bloquées. |
| B10 | `PASS` | Captures inspectées visuellement à 1440×1000 et 768×1024; le détail facture reste dans la largeur étroite testée, la fenêtre active ne déborde pas horizontalement, carte de règlements visible. Une inspection exploratoire à 390 px a montré l'espace principal fortement comprimé par la barre latérale fixe de 260 px; le support smartphone n'est pas qualifié ici et ce point de mise en page préexistant est hors du correctif de sécurité. La fonte d'icônes distante est bloquée conformément à l'isolation décrite ci-dessus. |

Résultat enregistré par le harness : **10 scénarios PASS**, 0 erreur JavaScript, 0 erreur HTTP locale inattendue, 1 réponse 503 synthétique attendue, 1 réponse 404 CSS optionnelle attendue. Une tentative de paiement échoue puis réussit au retry; deux tentatives réseau au total et un seul succès synthétique.

## Corrections ciblées du harness

- Les sélecteurs de navigation sont exacts pour éviter l'ambiguïté « Clients » / « Types de clients »; le test réactive explicitement les onglets avant d'agir.
- La fixture de pagination fournit maintenant assez de lignes pour exercer le vrai défilement et une page suivante distincte; elle ne duplique pas les identifiants sur les pages.
- Le test de sélection distingue options conservées dans le DOM d'un menu visible, utilise des séquences réalistes d'ouverture/fermeture et attend les vraies réponses HTTP avant de tester la pagination.
- Les données de formulaire attendues respectent la valeur par défaut réelle `20.00`; les champs cachés de validation du CustomSelect sont exclus des sélecteurs de saisie.
- Le routeur sert les ressources statiques sur `GET` et `HEAD`, comme requis par le chargeur CSS; la feuille optionnelle `Client/form.css` absente est documentée et contrôlée séparément.
- Les captures sont prises après disparition des toasts de scénario et le contrôle étroit vérifie le débordement de la fenêtre active.
- Aucun défaut confirmé dans les modules applicatifs de la PR n'a nécessité de correction.

## Commandes et résultats

- `ldd <chrome-headless-shell>` — PASS, aucune entrée `not found`; `ldconfig -p` résout `libnspr4.so`, `libnss3.so`, `libnssutil3.so`.
- Smoke test Playwright/Chromium — PASS, Playwright 1.58.2, Chromium 145.0.7632.6.
- `PLAYWRIGHT_BROWSERS_PATH=... PLAYWRIGHT_NODE_MODULES=... OFFICE_TWIG_EVIDENCE_DIR=... OFFICE_TWIG_BROWSER_TEST=1 node tests/browser/office-twig-security.mjs` — PASS, B01–B10.
- `composer test` — PASS, 185 tests / 624 assertions.
- `node tests/js/twig-security-dom.test.mjs` — PASS, 4 sous-tests; avertissement Node préexistant `MODULE_TYPELESS_PACKAGE_JSON` pour `DynamicTable.js`.
- `npm run build` — PASS; aucun asset suivi inattendu généré.
- `php -l tests/browser/router.php` — PASS.
- `node --check` sur `tests/browser/office-twig-security.mjs`, `tests/js/twig-security-dom.test.mjs` et les huit modules applicatifs JS concernés — PASS.
- `composer audit --locked` et `composer audit --locked --no-dev` — PASS, aucune advisory signalée.
- `git diff --check` — PASS.
- Pipelines API/PDF/Factur-X non rejoués : aucun contrat API, SDK, modèle ou générateur documentaire n'a changé dans ce complément. La recette navigateur authentifiée reste non exécutée.

## Non-actions et prochaine étape

Aucune fusion, aucun déploiement, migration, accès à un service réel, base, facture, paiement, document, OIDC, gate, release, vhost ou configuration n'a été utilisé ou modifié. La PR #33 reste non fusionnée.

**Prochaine action unique :** revue et fusion normale de la PR #33 après approbation par le mainteneur; ce rapport ne vaut pas autorisation de déploiement.
