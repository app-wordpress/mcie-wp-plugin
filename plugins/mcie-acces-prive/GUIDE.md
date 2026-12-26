# Guide — MCIE Accès privé 1.2.0

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-acces-prive` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Site privé (connexion obligatoire) avec essai gratuit de 15 jours sans carte bleue (compte désactivé au bout de 15 jours, connexion redirigée vers les offres) via le formulaire d'inscription de wp-login.php. Retire le lien « Aller sur … » et « Pas encore de compte ? Inscription » de la page de connexion.

**Pour qui :** Administrateurs.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-acces-prive-1.2.0.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- Activer l'extension : tout le site demande une connexion.
- Essai gratuit de 15 jours **sans carte bleue** via le formulaire d'inscription de wp-login.php (aucune carte bancaire à saisir).
- Filtre `mcie_acces_prive_offres_url` : page des offres (par défaut /offres/ du thème INFRAMCIE).

## 4. Utilisation

- Les visiteurs non connectés sont renvoyés vers la connexion ; les liens « Aller sur … » et « Inscription » sont retirés de la page de connexion.
- Au bout de 15 jours, le compte est désactivé ; une tentative de connexion **redirige vers les offres** (1.2.0).
- Écoles et établissements de formation : justificatifs à fournir dans le profil après l'inscription.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| Page publique inaccessible | site privé | la vitrine du thème reste publique ; sinon désactiver temporairement |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).
