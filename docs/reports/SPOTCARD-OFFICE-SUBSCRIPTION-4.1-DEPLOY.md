# SPOTCARD-OFFICE-SUBSCRIPTION-4.1-DEPLOY — Office Web

Date : 2026-12-05

Verdict : **`READY_FOR_GO`**. Les adaptations Shared et Office Web sont publiées, testées et préparées en releases candidates. Rien n'est déployé en production. La migration 039, le scope OAuth manquant, les gates, les pointeurs et les services n'ont pas été modifiés. Aucun POST de collecte, paiement, émission ou action QR n'a été exécuté. Ce rapport n'autorise ni le déploiement ni un pilote.

## Révisions publiées

- Shared `main` : `1530b4848500895f80d5b4c040f813943f904f43` (`feat(invoice): read durable SpotCard collection proof`). Le DTO journal expose une preuve nullable, valide strictement sa forme réelle et échoue fermé si `collection` contredit `permissions.can_record`. Les réponses historiques sans propriété et `collection: null` restent compatibles; les constructeurs existants restent compatibles.
- Office `main` : `f0b97eb7eed4114f3df16b9b1c3675e32388a311` (`feat(invoices): hide manual collection after SpotCard reservation`). Le lock n'épingle que ce SHA Shared; Guzzle et les autres dépendances restent inchangés. Le `.phpunit.result.cache` du checkout Shared étranger est préservé.
- La révision précédente de l'interface reste son ancêtre `250ee11`; elle n'a pas été recréée. Le hotfix `idempotency_key` reste présent.

## Changements Office Web

- `src/Views/Invoices/view.twig` affiche « Collecte gérée par SpotCard » avec l'explication de saisie manuelle indisponible et masque le formulaire dès qu'une preuve existe, y compris si une réponse contradictoire présente aussi `can_record=true`.
- Les journaux, le solde courant, les montants figés à émission et l'affichage historique restent visibles. Sans journal disponible, aucun formulaire ni faux solde n'est rendu. Les factures historiques et campagnes non engagées gardent leurs permissions serveur habituelles.
- `src/Controllers/Invoices.php` traduit le conflit de réservation en message compréhensible sans repli SQL local. `public/assets/js/Object/Invoices.js` rafraîchit le journal sur 409 et conserve le retour d'erreur.
- Shared : `src/Api/Devsys/Invoices/Dto/InvoicePaymentCollection.php`, `InvoicePaymentJournal.php`, `tests/Api/Devsys/Invoices/InvoicesApiTest.php`.
- Office : `composer.lock`, `src/Controllers/Invoices.php`, `src/Views/Invoices/view.twig`, `public/assets/js/Object/Invoices.js`, tests unitaires ciblés et fixture navigateur B11.

## Vérifications

- Shared `InvoicesApiTest.php` : **42 tests / 247 assertions — PASS**. Couvre réponse ancienne, null, preuve conforme/invalide, contradiction de permission et méthodes de paiement existantes.
- Office `DevsysInvoiceReadServiceTest.php` + `InvoicesRecordPaymentTest.php` : **16 tests / 117 assertions — PASS**. Le 409 n'est pas rejoué ni remplacé par une lecture SQL locale; la clé d'idempotence reste transmise.
- Harness navigateur local isolé : **B01–B11 PASS**, 0 erreur JavaScript, 0 erreur HTTP locale inattendue. B11 vérifie 409, actualisation du journal et disparition du formulaire. Le serveur PHP fixture écoute en loopback et le navigateur bloque les origines externes; aucun endpoint réel, OAuth ou base métier n'est utilisé.
- `php -l`, `node --check`, `git diff --check` : PASS.
- Office candidate `composer validate`, `composer check-platform-reqs --no-dev`, `composer audit --locked --no-dev` : PASS sur PHP 8.4.24. Le dist GitHub privé de Shared renvoie 404; le paquet source a été vérifié au SHA `1530b4848500895f80d5b4c040f813943f904f43`, puis son `.git` a été retiré du `vendor` final. L'autoload du DTO dans la candidate passe.
- Il n'y a pas de session Office opérateur légitime dans cette qualification; le parcours authentifié en production reste `NOT_RUN`.

## Candidate Office inactive

- Release : `/home/devsys/office-deploy/releases/office-spotcard-subscription-4.1-20261205-f0b97eb-r1`.
- Archive : `/home/devsys/office-deploy/artifacts/office-spotcard-subscription-4.1-20261205-f0b97eb-r1.tar.gz`.
- Archive SHA-256 : `f342482a385c4cf92ae09e5b34233b7d10c76c48bd3f079c9f9b1cc4df019474`.
- Manifeste interne `SHA256SUMS` : SHA-256 `14c5e83ae3f6d9c56573909daf01ddbe1b1a8b1ea38863acbc4aadb283072c54`; validé. Aucun hardlink inter-release.
- `.env` conserve la cible observée `/home/devsys/office/.env`; le release actif ne contient pas d'entrée `storage`, état reproduit sans inventer de lien. Le pointeur actif reste `office-spotcard-subscription-2-20261204-250ee11-r1`.

## État production lu sans modification

Le journal et la preuve de base de données sont dans le rapport principal Office-Api : [SPOTCARD-OFFICE-SUBSCRIPTION-4.1-DEPLOY.md](https://github.com/lgimet/Office-Api/blob/main/docs/reports/SPOTCARD-OFFICE-SUBSCRIPTION-4.1-DEPLOY.md). `read:invoice-payments` manque au client OAuth SpotCard; aucune valeur secrète n'a été consultée. Le rapport principal contient la liste complète de scopes avant/après prévue et la commande de changement à exécuter uniquement dans la fenêtre approuvée.

**Aucun GO de production n'est inclus dans ce rapport.**
