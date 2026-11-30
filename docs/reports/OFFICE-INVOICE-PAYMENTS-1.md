# OFFICE-INVOICE-PAYMENTS-1 — Office Web

**État :** `feature/office-invoice-payments-1`, non fusionnée et non déployée. Base : `05cf28a5e24f599f3b953e17ae9596bd40a5fb6e`.

La fiche facture API affiche un bloc « Règlements » avec le total TTC, encaissé, reste dû, statut calculé et historique. L'action d'enregistrement n'est affichée que lorsque le service SDK confirme l'autorisation. Le formulaire est authentifié, CSRF-protégé et ne permet pas de saisir un statut ; l'idempotency key est conservée lors d'un retry. Les erreurs ou indisponibilités API sont présentées comme telles, sans solde fictif ni fallback SQL. Les factures historiques sans journal sont décrites comme « aucun règlement enregistré », non comme une preuve qu'elles n'ont pas été payées. Un brouillon déjà réglé indique que l'émission est temporairement bloquée jusqu'à qualification du rendu payé.

Le trajet reste contrôleur/service Office → `shared/InvoicesApi` → API. Aucun SQL métier Office ni appel HTTP direct ajouté. La lecture commerciale et les protections des factures externes restent inchangées.

| Contrôle | Résultat |
|---|---|
| `composer test` | PASS — 184 tests, 608 assertions |
| `npm run build` | PASS |
| PHP lint ciblé | PASS |
| `git diff --check` | PASS |
| SDK dans lock et vendor | PASS — `90609ffed069ecd80fb55b7e247184cb677826ed` |

La mise à jour Composer est limitée à `devsys/shared`; aucune mise à jour globale. `vendor/devsys/shared` occupe 1,3 Mio, dont 784 Kio de métadonnées Git. Les 17 Gio libres signalés au contrôle de fin sont sur `/dev/sdb`; aucun cache/worktree/release n'a été supprimé.

Branche : `feature/office-invoice-payments-1`. PR Office à créer après la PR SDK. Aucune modification des assets compilés suivis n'a été détectée. Aucun déploiement ni accès métier de production.

**Verdict : `PARTIAL`** — UI et tests prêts à revue ; dépend de l'API et du SDK non encore intégrés.
