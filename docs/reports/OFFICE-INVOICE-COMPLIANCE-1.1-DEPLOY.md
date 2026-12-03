# OFFICE-INVOICE-COMPLIANCE-1.1-DEPLOY

Rapport principal : [Office-Api `OFFICE-INVOICE-COMPLIANCE-1.1-DEPLOY`](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.1-DEPLOY.md).

Verdict : **`DEPLOYED_AWAITING_ISSUER_CONFIRMATION`**. Le rapport principal documente la sauvegarde, l’application des migrations 035/036, les releases actives, les scopes, les contrôles HTTP et le rollback : [Office-Api `OFFICE-INVOICE-COMPLIANCE-1.1-DEPLOY`](https://github.com/lgimet/Office-Api/blob/main/docs/reports/OFFICE-INVOICE-COMPLIANCE-1.1-DEPLOY.md).

Les corrections Office sont publiées sur `main` (`5c7f2fa1137b92fc0c59e353955c6215d24beea7`) et deux candidates Office ont été activées selon l’ordre transitoire puis complet :

- Transition SDK rétrocompatible `office-invoice-sdk-compat-1.1-20261203-3d374cb-r1`, source `3d374cbb2e2bdad8656468165d249ef7fa6db84d`, archive SHA-256 `3e90ce2456b594b3be5fe84cea31692b3159c0a8a1e9c359ade91ab5f1825286`, manifeste SHA-256 `ed8967c6310a5654d4b6b26dbf41155853b147ee3593addbcdb120277da161d0`.
- Office complet `office-invoice-compliance-1.1-20261203-5c7f2fa-r1`, archive SHA-256 `180d4c64caa3799ccbddb02243332fc8d9f4537e390f21725e94df5be6acb424`, manifeste SHA-256 `0996680797b4618f9f98f1bf2d8828e0af66a77fb3cd04775ceb4367391f829e`.

Le lock Composer Office pointe vers Shared `cf9f11aada43709a8bcc9d1246ef01160a2a68b6`. Les tests Office ciblés passent (25 tests, 116 assertions) avec le SDK publié. Le manifeste de l’ancienne release reste divergent uniquement pour `Invoices.js`, où le hotfix documentaire actif est conservé ; aucune somme immuable n’a été modifiée.

Release Office active : `/home/devsys/office-deploy/releases/office-invoice-compliance-1.1-20261203-5c7f2fa-r1`, via le pointeur `current`; vhost inchangé. Le SDK Shared est publié et verrouillé sur `cf9f11aada43709a8bcc9d1246ef01160a2a68b6`. L’API write gate est maintenu fermé jusqu’à confirmation authentifiée de l’identité de l’émetteur ; les deux scopes issuer ont été ajoutés uniquement à `office-web` et à la demande Office. Le flag Office existant ne suspend pas les émissions historiques SQL : la pause opérationnelle des utilisateurs doit rester en vigueur jusqu’à confirmation de reprise. Aucun contrôle Société authentifié ni aucune émission de facture n’a eu lieu.
