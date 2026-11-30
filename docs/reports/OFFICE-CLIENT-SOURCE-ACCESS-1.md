# OFFICE-CLIENT-SOURCE-ACCESS-1 — Office

## Changements

La fiche client existante affiche les associations réellement lues par l'API dans le bloc « Applications autorisées à facturer » : SpotCard, StationID et MenuFlow. Seuls les utilisateurs dont l'API autorise la gestion voient l'action d'enregistrement. L'état initial n'est jamais coché par défaut. Le POST Office conserve la session et le contrôle CSRF, puis appelle `DevsysClientService` → `shared/ClientsApi`; aucune requête HTTP directe, aucun SQL métier Office et aucun tenant navigateur ne sont ajoutés. La révocation avertit qu'elle bloque les futures opérations commerciales sans toucher aux factures déjà émises.

La mise à jour Composer est limitée à `devsys/shared`, révision `51373759fa2531e3a409dc6f15afc51cf8c5c45e`. La préférence d'installation du SDK est `dist` afin de ne pas installer le dépôt Git entier sous `vendor`; le lock et le vendor vérifiés pointent tous deux sur ce SHA. L'archive dist GitHub privée a répondu 404 sans authentification API Composer; la révision verrouillée a donc été installée depuis la source Git déjà authentifiée. Le vendor final contient le SDK du SHA attendu (~844 KiB); aucun update global n'a été fait.

## Vérifications

- Environnement : PHP 8.4.24. `composer test` : **183 tests, 595 assertions, 0 échec**. Un test vérifie le POST Office, l'ETag, l'erreur de concurrence, l'absence d'autorité du tenant navigateur et la réponse de validation.
- `npm run build` : PASS.
- `php -l` des sources et tests Office : PASS.
- `git diff --check` : PASS.
- `vendor/devsys/shared` et `composer.lock` : SDK `51373759fa2531e3a409dc6f15afc51cf8c5c45e`.
- `composer update devsys/shared --no-install --no-interaction --prefer-dist` : une seule mise à jour de package, aucun autre package changé.

Les tests Twig vérifient l'affichage de l'état courant, les trois sources, l'ETag échappé, le mode lecture seule pour un non-gestionnaire et l'absence du bloc lors de la création d'un client. Aucun client réel n'a été associé. Aucun appel métier en production.

## Livraison et limites

Branche `feature/office-client-source-access-1`, PR #29 (https://github.com/lgimet/office/pull/29), ouverte et non fusionnée. Le contrat dépend de l'API PR #35 (`06c925b3a7652af4a163346049f18aeec4346356`) et du SDK shared PR #15, code `51373759fa2531e3a409dc6f15afc51cf8c5c45e`.

Environnement de travail avant/après qualifications : `/home/devsys` sur `/dev/sdb`, **17 Gio disponibles**, 12 % d'inodes utilisés. Aucun nettoyage ni déploiement. Les releases actuelles et les fonctionnalités existantes ne sont pas modifiées. Aucun scope ou grant n'a été activé.
