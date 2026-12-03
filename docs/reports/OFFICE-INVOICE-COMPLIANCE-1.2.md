# OFFICE-INVOICE-COMPLIANCE-1.2 — Office

**État : code et release publiés ; déploiement coordonné effectué, écriture API toujours suspendue.**

## Code et contrat

Le code Office est publié sur `main` au commit `5f2bf38e4a7df611af7c4ce5f9defb9a966e07fb` ; les rapports de déploiement et de conformité sont publiés après ce commit. La release active est `/home/devsys/office-deploy/releases/office-invoice-compliance-1.2-20261203-5f2bf38-r1`. `DevsysInvoiceDraftService` lit et envoie les champs de nature, date effective et période au SDK ; `DevsysInvoiceReadService` expose le snapshot. Le formulaire de brouillon API n’a pas de valeur présélectionnée et relit les valeurs d’un brouillon existant. Les champs sont envoyés ensemble pour distinguer les valeurs `null` explicites des champs omis par les anciens callers du SDK. La fiche affiche les données figées.

Le mode de facture historique reste inchangé. Les dates de campagne SpotCard ne sont pas assimilées à une prestation ni à une période facturée. Le détail des validations, mappings et limites normatives est dans le [rapport Office-Api 1.2](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.2.md).

## Dépendance et tests

`composer.lock` épingle uniquement `devsys/shared` à la révision publiée `1d779b8cb2d4aeef3f16f3b77d53925e7d877ab2` ; les dépendances transitives n’ont pas changé. Une installation propre avec `--prefer-dist` a reçu HTTP 404 pour l’archive GitHub de Shared ; Composer a installé la révision exacte depuis Git avec `--prefer-source`. La candidate consomme ce lock et contient le DTO 1.2.

`DevsysInvoiceReadServiceTest.php` et `DevsysInvoiceDraftServiceTest.php` : PASS, 28 tests / 182 assertions. `composer validate`, contrôle de plateforme, lint des PHP modifiés et `git diff --check` : PASS. Composer signale le champ `license` non renseigné du package Office, préexistant. L’ancien SDK actif lit une réponse API enrichie, vérifié avec un exemple synthétique ; le nouvel Office ne doit toutefois être basculé qu’après l’API.

Le formulaire expose les quatre champs SpotCard 4 côté Office ; la migration 037 et l’API compatible sont actives. Les flags API d’écriture restent désactivés et inchangés ; aucune nouvelle facture ne peut être émise par ce flux tant que l’opérateur ne réactive pas ces flags séparément. QR-Api/QR_Promotion ont leur propre livraison manuelle via Pro Deployer et n’ont pas été modifiés depuis ce serveur.

Candidate, SHA, flags, état migration, sauvegarde, smoke checks, tests SQL non exécutés, rollback et handoff SpotCard : [rapport OFFICE-INVOICE-COMPLIANCE-1.2-DEPLOY](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.2-DEPLOY.md). Aucun test navigateur, accès authentifié ou émission n’a été réalisé.
