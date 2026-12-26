# Guide — MCIE SMPortfolio – Administration depuis l'intranet 1.2.0

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-smportfolio-admin` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Connexion unique depuis l'intranet inframcie.fr : les profils niveau 3, administrateurs web et administrateurs WordPress de l'intranet administrent complètement SM Portfolio (thèmes, extensions, Personnaliser, pages, médias, utilisateurs, réglages, mises à jour) sans mot de passe séparé. Liens signés (HMAC-SHA256), valables 2 minutes, à usage unique. Fonctionne en extension normale ou en extension « must-use ».

**Pour qui :** Profils niveau 3, administrateurs web et administrateurs WordPress de l'intranet.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-smportfolio-admin-1.2.0.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- S'installe **dans le portfolio** (inframcie.fr/smportfolio), pas dans l'intranet ; l'intranet peut l'installer lui-même : **Administration › SMPortfolio › « Installer la connexion »** (extension ou must-use).
- Réglages › Connexion intranet (dans le portfolio) : secret partagé, état.

## 4. Utilisation

- Menu du compte de l'intranet › **Administrer SMPortfolio** : ouverture de l'administration du portfolio sans mot de passe séparé.
- Liens signés HMAC-SHA256, valables 2 minutes, à usage unique.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| « Lien expiré » | horloges décalées ou lien réutilisé | recliquer depuis l'intranet ; vérifier l'heure du serveur |
| Bouton absent | droit `mcie_smp_admin` manquant | donner le profil N3 / administrateur web / WordPress |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).
