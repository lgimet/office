# SPOTCARD-OFFICE-SUBSCRIPTION-2-DEPLOY

**Verdict : `DEPLOYED_READY_FOR_SUBSCRIPTION_3`.** Office Web est actif sur `office-spotcard-subscription-2-20261204-250ee11-r1`; son hotfix de paiement 1.1 est préservé. Le SDK Shared installé épingle `4433feec5b412d5d908eba02524a8f20408197db`. Le journal Office affiche les modes de règlement renvoyés par l'API.

Office-Api/login est actif sur `api-office-subscription-2-20261204-24f8e78-r1`; la migration 038 est appliquée et vérifiée. Le reload gracieux FPM global et le reload gracieux Apache global ont réussi. Les healthchecks API/OIDC et témoins correspondent à la baseline. Les gates d'écriture ont retrouvé leurs valeurs initiales. Aucun paiement, facture, numéro, appel Stripe ni déploiement SpotCard n'a été exécuté.

Les tests ciblés, empreintes, état SQL, backups/restauration, valeurs des gates, contrôles et rollback sont consignés dans le [rapport principal Office-Api](https://github.com/lgimet/Office-Api/blob/main/docs/reports/SPOTCARD-OFFICE-SUBSCRIPTION-2-DEPLOY.md). La recette authentifiée du journal reste `NOT_RUN` faute de session opérateur. La modalité documentaire SEPA reste fermée.
