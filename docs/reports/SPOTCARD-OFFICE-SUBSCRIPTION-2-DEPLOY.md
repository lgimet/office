# SPOTCARD-OFFICE-SUBSCRIPTION-2-DEPLOY

**Verdict : `READY_FOR_CONSOLIDATED_GO`.** Le lot Office Web est publié sur `main` (`250ee11bce766e95c6af24c1bc76b8190226c32c`) et une candidate inactive est préparée à `/home/devsys/office-deploy/releases/office-spotcard-subscription-2-20261204-250ee11-r1`. Le SDK candidat `devsys/shared` est épinglé à `4433feec5b412d5d908eba02524a8f20408197db`; checksums, Composer et test ciblé passent. Le hotfix paiement 1.1 reste intact.

Le pointeur `current` et le vhost Office n'ont pas changé; aucune release active n'a été modifiée. Aucune sauvegarde fraîche, bascule, migration, modification de flag ou reload n'a été exécuté. La suite de livraison, les candidates API/login, les tests, les empreintes, les gates initiaux, le rollback et les validations restantes figurent dans le [rapport principal Office-Api](https://github.com/lgimet/Office-Api/blob/main/docs/reports/SPOTCARD-OFFICE-SUBSCRIPTION-2-DEPLOY.md).

La fenêtre nécessite un GO unique couvrant la sauvegarde, le pointeur Office et son reload FPM global, la migration 038, les quatre vhosts API/login, le reload Apache global, les gates et le rollback. Aucune saisie de règlement ni activation Stripe n'est incluse.
