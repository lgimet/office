# OFFICE-INVOICE-DOCUMENT-UX-1 — Correctif UI documentaire direct

**Verdict : `READY_FOR_MANUAL_UI_CHECK`** — le contrôle navigateur par un opérateur reste à faire.

## Périmètre et cause

Le vhost actif `/etc/apache2/sites-enabled/office.devsys.fr.conf` sert `/home/devsys/office-deploy/current/public`. `current` résout vers la release `/home/devsys/office-deploy/releases/office-spotcard-api-1-deploy-20261201-00785c9-r1`, déclarée sur `lgimet/office` commit `00785c9f27a8a562dfa24a1f69589b9ed8e37277`.

La cause UI a été confirmée dans le JavaScript actif et dans `origin/main` : après `pdfGenerate` ou `facturxGenerate`, le callback appelait `view(id)` sans `refresh: true`. `Core.callAction` évite alors une nouvelle requête si la fenêtre existe déjà. `recordPayment` utilisait déjà `refresh: true`. Les liens du template dépendent des statuts réels `pdf_available` et `facturx_available`, que le contrôleur relit dans l’action `view`. Les endpoints de génération renvoient toujours leur contrat existant; aucun PHP, Twig, moteur documentaire, donnée ou flag n’a été modifié.

Les handlers `{ once: true }` consommaient le clic avant de savoir si la confirmation était annulée ou si la requête échouait. Le refresh implicite choisissait la fenêtre active; le correctif fournit donc l’ID `Invoices_view_<id>` afin de viser la fiche concernée quand plusieurs fenêtres sont ouvertes.

## Fichiers et déploiement

Un seul fichier UI a été modifié, avec le même SHA-256 dans la release active et le checkout source :

- `public/assets/js/Object/Invoices.js` — SHA-256 avant `8834372aaa138951b51df4479cd96940407db8dee5c0c7ac87f203fedb515670`, après `e772cc9a69ab7bfca906346a25e1e6af831666b1f88a23c7f49db2c950c53185`.
- Release active : `/home/devsys/office-deploy/current/public/assets/js/Object/Invoices.js` (mode conservé `0440`, propriétaire `devsys:www-data`).
- Checkout source existant : `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security/public/assets/js/Object/Invoices.js` (mode `0644`). La copie active avant patch est identique à `origin/main:public/assets/js/Object/Invoices.js`; les templates et le contrôleur actifs sont également identiques à `origin/main`.

Le checkout Git existant `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security` était sur `feature/office-twig-security-1` (HEAD `fc44ed333448b0c4be400759d96ed7c07f8cf4d3`), dont le contenu est repris dans `origin/main` au commit `00785c9f27a8a562dfa24a1f69589b9ed8e37277`. Pour publier le correctif demandé, ce checkout existant a été basculé sur `main` à partir de `origin/main`, sans créer de worktree. Le répertoire `/home/devsys/office` n’a pas de métadonnées Git et son JavaScript est une copie historique plus ancienne, sans ces handlers de génération; il n’a pas été écrasé afin de préserver ses divergences. Le commit de publication contient uniquement le JavaScript UI et ce rapport.

Le manifeste et `SHA256SUMS` de la release sont immuables et n’ont pas été falsifiés. Leur entrée préexistante `Invoices.js` conserve l’empreinte avant patch; elle diverge maintenant volontairement pour ce seul fichier. Aucun asset CSS compilé/versionné n’était nécessaire : le spinner est un SVG compact directement dans le bouton. Le contrôleur d’assets JS renvoie `no-store, no-cache`; la page importe les modules JS à la demande. Aucun cache-buster, reload de service, ni changement de release n’a été effectué.

## Comportement livré

- Désactivation du bouton dès l’ouverture de la confirmation, avec verrou interne contre les clics multiples; annulation et exceptions de confirmation rétablissent le bouton.
- Après confirmation, spinner SVG discret, libellé « Génération… », largeur conservée et `aria-busy="true"` pendant l’appel.
- Échec HTTP applicatif (dont 422) ou réseau : rétablissement du bouton de génération et affichage du message d’erreur retourné ou du message existant.
- Succès : relecture `view` avec `refresh: true` et `windowId` explicite de la fiche. La réponse Twig existante affiche les liens selon les statuts disponibles. Aucun nouveau dialogue ni rechargement du bureau n’est créé.
- Échec de relecture : message indiquant que la génération a réussi; le bouton devient « Actualiser la fiche » et ne réémet pas la génération. Une nouvelle tentative ne relit que la fiche.
- Liaison de clic idempotente et limitée au corps de la bonne fenêtre. Le formulaire de paiement reste attaché à la fiche ciblée et son flux de refresh existant est conservé.

## Sauvegarde et rollback

Sauvegardes individuelles hors webroot, dans `/home/devsys/office-deploy/backups/office-invoice-document-ux-1-pre` (répertoire `0700`, fichiers `0600`) :

- `Invoices.active.before.js` SHA-256 `8834372aaa138951b51df4479cd96940407db8dee5c0c7ac87f203fedb515670`.
- `Invoices.main-checkout.before.js` SHA-256 `8834372aaa138951b51df4479cd96940407db8dee5c0c7ac87f203fedb515670`.

Rollback exact du hotfix actif : recopier `Invoices.active.before.js` sur `/home/devsys/office-deploy/releases/office-spotcard-api-1-deploy-20261201-00785c9-r1/public/assets/js/Object/Invoices.js` en conservant propriétaire `devsys:www-data` et mode `0440`. Rollback source : recopier `Invoices.main-checkout.before.js` sur `/home/devsys/office-deploy/worktrees/office-spotcard-api-1-security/public/assets/js/Object/Invoices.js` en conservant propriétaire et mode `0644`. Ne pas modifier le manifeste ou `SHA256SUMS` lors du rollback.

## Vérifications

- `node --check` sur les deux fichiers JS modifiés : PASS.
- `git diff --check` dans le checkout Office : PASS.
- Double léger Node avec doubles DOM : PASS pour annulation, double clic pendant confirmation, erreur 422, erreur réseau, refresh ciblé Factur-X/PDF, échec de refresh et reprise en mode refresh-only sans nouvelle génération.
- Lecture comparée : release et `origin/main` concordent avant patch pour le JS, Twig et contrôleur concernés. Les conditions Twig et les valeurs de disponibilité contrôleur sont inchangées.
- Recette navigateur opérateur : non effectuée. Aucune facture de recette ni archive n’a été modifiée et aucun document n’a été généré pendant cette intervention.
