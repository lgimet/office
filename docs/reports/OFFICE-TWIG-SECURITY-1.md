# OFFICE-TWIG-SECURITY-1 — rapport d’audit et de correction

Date : 30 novembre 2026

Dépôt : `lgimet/office`

Verdict : **`TWIG_SECURITY_PARTIAL`**

## Résumé

L’absence d’option `autoescape` dans `BaseController` ne désactive pas l’échappement : dans Twig 3.31.1 réellement verrouillé et installé, la stratégie par défaut de l’environnement utilisé par Office est `html`. Un test instancie le vrai `BaseController`, récupère son environnement Twig et rend le dashboard avec ses inclusions et des valeurs synthétiques hostiles.

L’audit a toutefois identifié des puits DOM qui inséraient en HTML des valeurs venant des API ou des formulaires. Les changements de ce lot remplacent ces insertions par des nœuds DOM et du texte, et ajoutent des tests ciblés. La recette dans un navigateur isolé n’a pas pu être exécutée : aucun navigateur headless ou framework E2E n’est installé dans cet environnement. La revue du code et les tests locaux ne valent donc pas cette recette.

## Références et environnement

- `origin/main` vérifié par `git ls-remote` et fetch explicite : `8fbef3b023994da5e202178417fbb325bc88e1c0`.
- Branche de travail `feature/office-twig-security-1`, créée depuis ce main ; son point de départ et son arbre étaient identiques au main vérifié.
- Twig verrouillé et installé : `v3.31.1`, référence source `6f6ec372231b53d1d564567a78beb8844cafa132`.
- `devsys/shared` reste verrouillé sur `e7c6f5eb8616f953037084bd95ec028c1eccec1f`. `composer.json` et `composer.lock` n’ont pas été modifiés.
- Commit de code et rapport : `2d1f0a2` (`fix(security): escape dynamic Office UI content`). PR Office **#33** : https://github.com/lgimet/office/pull/33, ouverte vers `main`, non fusionnée.
- PHP CLI : 8.4.24 ; Composer : 2.10.2. `vendor/` : environ 540 Mio ; assets : 3,9 Mio. Pendant les contrôles, `/home/devsys` (`/dev/sdb`) disposait de 17 Gio libres et 12 % d’inodes utilisés. Aucun nettoyage ni installation Composer n’a été effectué.
- La branche active, les releases et les configurations de production n’ont pas été consultées dans ce lot.

## Comportement Twig vérifié

`BaseController::__construct()` construit `new Environment($this->loader)` sans option explicite. L’inspection de `vendor/twig/twig/src/Environment.php` confirme que l’option effective `autoescape` vaut `html`; `EscaperExtension::getDefaultStrategy()` rend également `html` pour les noms réels testés (`DashboardController/dashboard.twig` et `Clients/form.twig`). Aucune extension Office ne remplace cette stratégie. `InvoicePdfService` configure explicitement le même échappement HTML.

Le test `tests/Unit/BaseControllerTwigSecurityTest.php` emploie le véritable environnement de `BaseController` et rend `DashboardController/dashboard.twig`, qui inclut la barre latérale et la barre supérieure. Les valeurs synthétiques contenant balises, guillemets et fermeture de script restent échappées dans le texte, les attributs et le contexte JavaScript testé (`csrf|e('js')`). Il vérifie aussi que les chaînes dangereuses ne réapparaissent pas littéralement dans la sortie. Ce résultat réfute l’hypothèse d’une désactivation de l’échappement par défaut ; il ne prouve pas l’absence générale de vulnérabilité.

Dans la version installée, `nl2br` échappe en HTML avant de produire des `<br>` sûrs. Le PDF Twig emploie ce filtre pour descriptions, notes et pied de facture. Aucun `|raw`, `autoescape false`, `Markup`, filtre déclaré sûr ou macro de confiance n’a été trouvé sous `src/Views`/`src` dans l’inventaire réalisé.

## Usages sensibles examinés

| Usage | Sources / contexte | Résultat et traitement |
|---|---|---|
| `src/Core/BaseController.php` et vues Twig | Données des contrôleurs, client, facture, tenant, CSRF | Échappement HTML par défaut confirmé sur le véritable environnement. Pas de changement global gratuit. |
| `src/Services/InvoicePdfService.php`, `src/Views/Invoices/pdf.twig` | Noms, libellés, descriptions, notes et clauses de facture | Autoescape HTML explicite ; `nl2br` pré-échappe les valeurs. Test d’échappement PDF existant conservé et inclus dans `composer test`. |
| `public/assets/js/ui/DynamicTable.js` (`innerHTML` des cellules et `refreshRow`) | Résultats API, notamment clients, factures et types | Le texte et les résultats chaîne des formateurs sont désormais posés via `textContent`; les formateurs métier retournent des éléments DOM construits avec texte. `eval` de l’identifiant de ligne supprimé. Icônes créées comme nœuds et classes limitées à des tokens. |
| `public/assets/js/ui/UI.js` (toast et confirmation) | Messages d’erreur API et paramètres de confirmation | Messages, libellés et icônes construits par DOM/textContent. La convention historique `<br>` de confirmation est conservée en créant des éléments `br`; le reste du contenu devient du texte. Type visuel limité à une liste connue. |
| `public/assets/js/ui/CustomMultiSelect.js` | Valeurs et libellés de client/type provenant des données applicatives | Badges et attributs `data-value` construits par DOM ; libellés/placeholder affichés comme texte. |
| `public/assets/js/ui/CustomSelect.js` | Résultats de sélection | Le rendu de l’état vide n’emploie plus `innerHTML`; le rendu des options existant utilise des propriétés texte/attributs DOM. |
| `public/assets/js/Object/Invoices.js::addLine()` | `data-default-tax-rate` du formulaire | La valeur est validée comme taux numérique dans `[0,100]`, avec fallback `20`, puis affectée à la propriété `.value`; elle n’est plus interpolée dans le fragment HTML. Le fragment restant est statique. |
| `public/assets/js/Core/Core.js` | Titre/action et fragment HTML de fenêtre | Titres et libellés d’actions sont maintenant du texte DOM ; classes d’icônes filtrées. `loadWindowContent()` conserve `innerHTML` uniquement pour `responseJson.html`, construit côté serveur par `Response::setHtml($this->render(...))`. Les contrôleurs inspectés utilisent des templates Twig. Ce contrat de confiance reste à respecter pour toute nouvelle réponse HTML. |
| Liens/vues | Email client, retour OIDC, identifiants documentaires | Le préfixe `mailto:` est fixe et les valeurs HTML sont échappées ; le paramètre de retour OIDC est `url_encode`. L’échappement HTML ne valide pas un schéma URL arbitraire : aucun schéma dynamique arbitraire n’a été identifié dans les usages examinés. |

Les recherches d’inventaire ont couvert les vues Twig et JS associés pour `raw`, `autoescape false`, includes, sérialisation, URLs, événements inline, `innerHTML`, `insertAdjacentHTML`, `outerHTML`, `document.write`, `eval` et `new Function`. Les seules insertions HTML restantes repérées dans le périmètre JS sont le fragment Twig serveur décrit ci-dessus et le gabarit statique de ligne de facture. Cet audit ciblé n’est pas une certification exhaustive d’absence de XSS.

## Modifications

- `public/assets/js/Core/Core.js`
- `public/assets/js/Object/ClientTypes.js`
- `public/assets/js/Object/Clients.js`
- `public/assets/js/Object/Invoices.js`
- `public/assets/js/ui/CustomMultiSelect.js`
- `public/assets/js/ui/CustomSelect.js`
- `public/assets/js/ui/DynamicTable.js`
- `public/assets/js/ui/UI.js`
- `tests/Unit/BaseControllerTwigSecurityTest.php`
- `tests/js/twig-security-dom.test.mjs`

Aucune dépendance, vue métier, API, SDK, configuration ou donnée de facture n’a été changée. Le test DOM JS utilise le runner Node natif et un DOM minimal simulé ; il ne constitue pas une recette navigateur.

## Vérifications exécutées

| Vérification | Résultat |
|---|---|
| `composer test` | PASS — 185 tests, 624 assertions, 0 échec. Les messages de statuts API simulés par des tests sont attendus. |
| Test Twig ciblé `vendor/bin/phpunit tests/Unit/BaseControllerTwigSecurityTest.php` | PASS — 1 test, 9 assertions. |
| `node tests/js/twig-security-dom.test.mjs` | PASS — 4 tests, 0 échec. Node signale seulement le mode ESM implicite des modules existants ; aucun changement de `package.json` n’a été fait pour cela. |
| `npm run build` | PASS — code retour 0. Aucun asset généré suivi inattendu ; les assets ne figurent pas dans le diff. |
| `node --check` sur les huit JS modifiés et le test JS | PASS. |
| `php -l tests/Unit/BaseControllerTwigSecurityTest.php` | PASS. |
| `composer audit --locked --format=json` et `composer audit --locked --no-dev --format=json` | PASS — zéro advisory et zéro package abandonné dans les deux sorties. |
| `composer validate --no-check-publish` | PASS avec avertissement préexistant : licence non déclarée dans `composer.json`. |
| `composer check-platform-reqs` et `composer check-platform-reqs --no-dev` | PASS sur PHP 8.4.24 et extensions installées. |
| `git diff --check` | PASS. |
| Vérification `composer.json`/`composer.lock` | Aucun changement. |
| Recette navigateur isolée | **NOT_RUN** — aucun Chromium/Chrome/Firefox ni Playwright/Puppeteer/jsdom/happy-dom disponible ; aucune infrastructure lourde installée pour ce lot. |

Les tests API/shared et la chaîne de documents PDF/Factur-X n’ont pas été exécutés : aucun contrat API/SDK, moteur PDF, archive ou modèle documentaire n’a été modifié. Aucun test navigateur authentifié n’a été réalisé.

## Limites et suite

Les changements protègent les puits DOM identifiés par construction de nœuds et texte, mais une qualification visuelle et fonctionnelle dans un navigateur isolé reste nécessaire pour vérifier navigation, tableaux, fenêtres, toasts, confirmations et formulaires. Le fragment `responseJson.html` reste un fragment HTML de confiance produit par les contrôleurs/templates ; un producteur futur qui y injecterait directement des données non fiables invaliderait cette hypothèse.

Aucune production, base active, release, migration, vhost, service, configuration, facture, paiement ou archive n’a été consultée ou modifiée. Aucun déploiement, merge, test métier réel ou changement OIDC n’a été effectué.

**Prochaine action unique :** exécuter la recette navigateur sur un environnement Office isolé avant fusion.
