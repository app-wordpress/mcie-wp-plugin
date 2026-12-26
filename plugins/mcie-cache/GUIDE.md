# Guide — MCIE Cache 1.2.2

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-cache` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Gestion du cache de l'intranet INFRAMCIE : vider le cache en un clic (barre d'administration), cache navigateur des fichiers statiques et compression (.htaccess), pages privées jamais mises en cache, nettoyage des données temporaires, OPcache, rechargement forcé des CSS/JS après une mise à jour.

**Pour qui :** Administrateurs.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-cache-1.2.2.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- Barre d'administration › **Vider le cache** ; règles `.htaccess` (cache navigateur, compression) écrites à l'activation.

## 4. Utilisation

- Pages privées jamais mises en cache ; nettoyage des données temporaires ; OPcache ; rechargement forcé des CSS / JS après mise à jour du thème ou d'une extension.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| Ancienne version du thème encore affichée | cache navigateur | « Vider le cache » puis Ctrl+F5 |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).
