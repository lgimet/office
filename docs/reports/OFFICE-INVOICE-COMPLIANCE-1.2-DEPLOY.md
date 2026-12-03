# OFFICE-INVOICE-COMPLIANCE-1.2-DEPLOY — Office

**État : `BLOCKED` pour l’activation ; code publié et candidate prête.** Aucun changement de pointeur `current`, fichier de release active, configuration, flag, base, émission ou service n’a été effectué.

Office `main` est publié au SHA `5f2bf38e4a7df611af7c4ce5f9defb9a966e07fb`. Le lock épingle Shared publié `1d779b8cb2d4aeef3f16f3b77d53925e7d877ab2` ; aucun changement transitif. Les tests de lecture/brouillon passent après installation depuis le lock : 28 tests / 182 assertions. Détails de compatibilité API, tests, état runtime, migration, candidate, empreintes, manifeste Office précédent, rollback et approbation requise : [rapport principal Office-Api](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.2-DEPLOY.md).

Candidate inactive : `/home/devsys/office-deploy/releases/office-invoice-compliance-1.2-20261203-5f2bf38-r1`, SHA-256 de `SHA256SUMS` `5921adf232553d6c5da844ffc88bcc4f49c62b1f98b85ef35611bff352c446f6`. Son manifeste référence le commit Office et le SHA Shared ; `.env` reste lié à la configuration partagée. Les sommes et le contrôle de plateforme sont valides. Une reconstruction propre a nécessité `composer install --no-dev --no-interaction --prefer-source`, car l’archive dist GitHub du commit Shared répondait 404 dans cet environnement.

L’ancien Office actif peut lire une réponse API contenant les champs 1.2. L’activation de l’Office final attend la migration 037 et la bascule API/login approuvées afin de ne pas émettre les nouvelles clés vers l’ancienne API. Aucun accès de session authentifiée ni contrôle navigateur n’a été exécuté. L’API writes gate reste fermé ; la pause des émissions historiques SQL Office doit être confirmée par l’opérateur avant la fenêtre.

**Handoff SpotCard : `BLOCKED` jusqu’à l’activation coordonnée Office-Api/Office.** QR-Api et QR_Promotion restent à transférer manuellement ensuite via Pro Deployer ; ce serveur n’a réalisé aucun transfert.
