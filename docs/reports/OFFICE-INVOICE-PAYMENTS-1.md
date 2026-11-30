# OFFICE-INVOICE-PAYMENTS-1 — Office Web

**État :** `feature/office-invoice-payments-1`, non fusionnée et non déployée. Base : `05cf28a5e24f599f3b953e17ae9596bd40a5fb6e`.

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
