# OFFICE-INVOICE-COMPLIANCE-1.2 — Office

**Verdict : READY_FOR_REVIEW.** Le code UI/API est préparé dans le checkout `main` HEAD `fc715e70743052d7c72f9dbf10b012c985563724` avant lot. Aucun déploiement, changement de flag, émission, commit ou push.

## Modifications

`DevsysInvoiceDraftService` lit les nouveaux champs depuis le DTO, les transmet à create/update et refuse les appels API si le SDK installé ne sait pas les représenter. `DevsysInvoiceReadService` expose le snapshot. Le formulaire de brouillon API offre une nature explicite sans présélection, une date effective facultative et une paire de bornes de période facultative ; la fiche affiche les données snapshot. Le PDF reste rendu par Office-Api.

Le mode historique n’est pas changé. Pas de valeur par défaut basée sur une campagne. Les campagnes SpotCard `starts_at`/`ends_at` ne sont pas assimilées à une prestation ou à une période facturée.

Fichiers modifiés : `src/Services/DevsysInvoiceDraftService.php`, `src/Services/DevsysInvoiceReadService.php`, `src/Views/Invoices/form.twig`, `src/Views/Invoices/view.twig`.

## Dépendance et tests

Le `composer.lock` et le `vendor` actifs dans ce checkout sont épinglés à Shared `cf9f11aada43709a8bcc9d1246ef01160a2a68b6`, qui ne possède pas encore les quatre champs DTO. Les guards bloquent proprement les appels qui seraient incompatibles ; il faut publier Shared, mettre à jour uniquement `devsys/shared` du lock Office vers le SHA publié, puis rejouer les tests. Aucun fichier `vendor` ou lock n’a été modifié.

`php -l` sur les services modifiés et `git diff --check` : PASS. Les tests lancés `DevsysInvoiceReadServiceTest.php` et `DevsysInvoiceDraftServiceTest.php` ne passent pas avec le SDK installé (9 erreurs, 4 échecs dus à l’absence des propriétés et au guard attendu). Ils devront être rejoués après pin du SDK modifié. Pas de test navigateur ni de recette opérateur.

Le contrat, les résultats PDF/XML et l’avertissement R008 période-seule sont détaillés dans le [rapport Office-Api](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.2.md). L’adaptation QR-Api/QR_Promotion est un lot séparé et reste nécessaire avant d’exposer ces champs aux factures SpotCard.

Rollback applicatif : remettre le SHA Office précédent et conserver les drafts/champs snapshots de l’API ; aucune migration ou release n’a été appliquée ici.
