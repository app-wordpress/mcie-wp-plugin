# Guide — MCIE LDAP 1.38.0

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-ldap` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Connexion à WordPress avec les comptes Active Directory ou du serveur LDAP Synology (LDAP / LDAPS), création des comptes LDAP à l'inscription sur le site : création automatique des comptes, synchronisation du nom et de l'e-mail, groupes AD convertis en rôles WordPress. Conçu pour le domaine exemple.lan et le thème INFRAMCIE.

**Pour qui :** Administrateurs du site (N3, administrateurs web / WordPress) ; tous les utilisateurs pour la connexion.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-ldap-1.38.0.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- Réglages › MCIE LDAP : serveur `ldaps://NAS:636` (ou `ldap://…:389` + StartTLS), base `dc=…`, compte de liaison (Bind DN) et son mot de passe, attribut identifiant `uid`.
- Onglet **Groupes** : correspondance groupes LDAP ↔ rôles WordPress (N1, N2, N3, administrateurs web / WordPress, développeur web).
- Onglet **Messagerie** : domaine des boîtes (`inframcie.fr`) et serveur MCIE Mail ; création des boîtes à la création des comptes.

## 4. Utilisation

- **Connexion** : identifiant, adresse `mail` ou adresse de messagerie `mail2`, avec le mot de passe du compte Synology.
- **Inscription** : le compte est créé dans le LDAP du Synology puis dans WordPress.
- **Comptes par lot** : cocher les comptes, « Créer / lier la boîte » ; **si la boîte existe déjà sur MCIE Mail Server, elle est liée et activée directement** (mail2, classe `mcieMailCompte`, état `actif`), sinon elle est créée.
- **Active Directory** : même extension, mêmes écrans ; serveur `ldaps://dc.domaine.local:636`, base `DC=domaine,DC=local`, identifiant `sAMAccountName` (ou `userPrincipalName`), groupes de sécurité AD ; écriture du mot de passe par `unicodePwd` (connexion chiffrée obligatoire).
- **Groupes Certification Cisco** (1.38.0) : `certification-cisco`, `cisco-<rubrique>` (developpement, systemes-reseaux, cybersecurite, ia), `cisco-<rubrique>-particulier` et `cisco-<rubrique>-ecole` ; ajout automatique à l'inscription avec un pack ; outil **Outils › Groupes Certification Cisco** (création des groupes manquants, nombre de membres).
- **Groupe développeur web / WordPress** (1.37.0) : mêmes droits que serge.martins (administration complète du site) — option `mciel_devweb_admin_complet`.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| Connexion refusée pour un compte LDAP | mot de passe, compte désactivé sur le NAS, LDAPS injoignable | Réglages › MCIE LDAP › « Tester la connexion » ; `apt install php-ldap` |
| La boîte n'est pas activée | compte créé avant 1.37.0 / MCIE Mail 2.5.3 | Comptes par lot › « Créer / lier la boîte » ou `sudo mc-email-admin --activer-attente` sur le serveur mail |
| Compte protégé non modifiable | serge.martins : protégés | modifier depuis DSM ; seul `mail2` peut être écrit par un administrateur du site |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).


## Connexion unique (SSO) aux applications Synology — 1.39.0

1. Site : Comptes et applications › onglet **Serveurs LDAP** › « Connexion unique (SSO) » : cochez **Activer**, enregistrez.
2. DSM : Panneau de configuration › Domaine/LDAP › **Client SSO** › activez **OpenID Connect** et recopiez : URL Well-known `https://inframcie.fr/.well-known/openid-configuration`, ID d'application `synology-dsm`, secret (affiché sur la page des réglages), portée `openid profile email`, revendication du nom d'utilisateur `preferred_username`.
3. DSM : Client SSO › paramètres de connexion : connexion SSO **par défaut**.
4. Test : connecté à inframcie.fr, ouvrez une application Synology : la session s'ouvre sans mot de passe.
