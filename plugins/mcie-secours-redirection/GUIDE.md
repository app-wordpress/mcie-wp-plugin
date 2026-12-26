# Guide — MCIE Secours – redirection 1.0.1

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-secours-redirection` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

À installer sur inframcie.fr. Quand le site ne peut plus s'afficher (erreur PHP fatale, base de données indisponible, maintenance prolongée), les visiteurs sont redirigés vers le site de secours inframcie.assistance.fr. Fournit aussi la configuration du proxy inverse du Synology (erreurs 502, 503, 504) et la marche à suivre pour la bascule DNS quand le NAS entier est arrêté.

**Pour qui :** Administrateurs.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-secours-redirection-1.0.1.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- Réglages › **Site de secours** : adresse du site de secours (inframcie.assistance.fr), test de bascule.
- Configuration du proxy inverse du Synology (pages d'erreur 502, 503, 504) fournie dans la page.

## 4. Utilisation

- Erreur PHP fatale, base indisponible, maintenance prolongée : les visiteurs sont redirigés vers le site de secours.
- NAS arrêté : marche à suivre pour la bascule DNS.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| Pas de redirection quand le NAS est arrêté | PHP ne tourne plus | bascule DNS (procédure de la page) |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).
