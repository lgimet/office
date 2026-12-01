# Recette navigateur Twig/DOM Office

Ce harness sert uniquement `public/` et les vraies vues Twig du worktree courant. Le routeur de test utilise le vrai `BaseController` pour obtenir l’environnement Twig, puis rend `DashboardController/dashboard.twig`, ses inclusions et les fragments clients/factures existants. Les modules JS et CSS sont chargés directement depuis ce dépôt. Les réponses API sont synthétiques et servies par `router.php`; aucune authentification OIDC, base métier, API distante ou écriture de facture n’est appelée.

Le serveur PHP est démarré par le script sur `127.0.0.1` avec un port libre. Le routeur refuse un hôte différent de celui fixé par le script, exige `OFFICE_TWIG_BROWSER_TEST=1` et limite son fichier d’état au répertoire privé des preuves. Le navigateur intercepte et bloque toute origine autre que son serveur local et utilise une règle de résolution qui refuse les hôtes externes. Le code du routeur n’effectue aucune requête sortante.

## Installation temporaire

Exemple pour Debian 11 x86-64, dans un répertoire temporaire privé; ne modifie pas les manifestes du dépôt :

```sh
mkdir -m 700 -p /tmp/office-twig-browser
npm install --prefix /tmp/office-twig-browser --no-audit --no-fund --save-exact playwright@1.58.2
PLAYWRIGHT_BROWSERS_PATH=/tmp/office-twig-browser/browsers \
  /tmp/office-twig-browser/node_modules/.bin/playwright install chromium
```

Playwright 1.58.2 télécharge Chrome for Testing 145.0.7632.6 dans le répertoire fourni par `PLAYWRIGHT_BROWSERS_PATH`. Cette version a été retenue car les versions 1.63.0 à 1.65.1 ont refusé le téléchargement sur Debian 11; les notes actuelles de Playwright indiquent que Debian 11 n’est plus supportée. Voir [les notes de version officielles](https://playwright.dev/docs/release-notes). Le script ne télécharge ni n’installe de dépendances système.

## Exécution

Après avoir vérifié que Chromium peut se lancer dans l’environnement isolé :

```sh
PLAYWRIGHT_BROWSERS_PATH=/tmp/office-twig-browser/browsers \
PLAYWRIGHT_NODE_MODULES=/tmp/office-twig-browser/node_modules \
OFFICE_TWIG_EVIDENCE_DIR=/tmp/office-twig-browser/evidence \
OFFICE_TWIG_BROWSER_TEST=1 \
node tests/browser/office-twig-security.mjs
```

Le script échoue si les variables de garde sont absentes, écrit des résultats et captures uniquement dans le répertoire privé indiqué, ferme le serveur et Chromium à la fin, et n’accepte aucun URL cible. B01–B10 ne sont qualifiés qu’après un vrai lancement Chromium; un résultat de lint, un smoke test PHP ou les tests DOM simulés ne vaut pas une recette navigateur.

## Vérification de l’environnement

La qualification du 1 décembre 2026 utilise Playwright 1.58.2 et Chrome for Testing 145.0.7632.6. Dans l’environnement alors utilisé, `ldd` doit résoudre `libnspr4.so`, `libnss3.so` et `libnssutil3.so`; le lancement Chromium est vérifié avant les scénarios B01–B10. La recette ne tente jamais d’installer des paquets système. Le rapport `docs/reports/OFFICE-TWIG-SECURITY-1-BROWSER.md` décrit les résultats obtenus, la politique réseau et les limites de l’authentification simulée.
