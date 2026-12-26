# Guide — MCIE Webmail 1.4.6

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-webmail` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Webmail intégré au site et administration complète du serveur de messagerie Postfix + Dovecot (domaines, boîtes, alias, quotas), liée aux comptes WordPress et à l'annuaire LDAP Synology.

**Pour qui :** Tous les utilisateurs (webmail) ; administrateurs pour l'administration du serveur de messagerie.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-webmail-1.4.6.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- **Webmail › Réglages** : serveur IMAP (`mail.inframcie.fr:10993` SSL), SMTP (`10587` STARTTLS), Sieve (4190), compte maître Dovecot éventuel.
- **Envoi des e-mails du site** par MCIE Mail Server : constantes `MWM_SITE_SMTP_USER` / `MWM_SITE_SMTP_PASS` dans `wp-config.php` (SMTP authentifié, signé DKIM : plus de spam).
- **Outils** : diagnostic IMAP, test des identifiants, vérification et réparation LDAP `mail2`, test SSO, réparation de compte.

## 4. Utilisation

- **Se connecter** : identifiant, adresse d'inscription (`mail`) ou adresse de messagerie (`mail2`), **avec le mot de passe du compte Synology / WordPress**. Il n'y a **plus de « Première connexion »** (1.4.5).
- **Mot de passe oublié ?** sous le formulaire : lien envoyé à l'adresse d'inscription.
- **Écrire** : l'envoi réussi est confirmé tout de suite ; si une étape annexe échoue (copie dans « Envoyés », carnet), un simple avertissement s'affiche — plus d'erreur 500 ni de fenêtre bloquée (1.4.5).
- **Administration** : domaines, boîtes, alias, quotas ; à la création ou modification d'une boîte, `mail2` est écrit dans le LDAP **avec la classe `mcieMailCompte` et l'état `actif`** (1.4.6), indispensables pour que Dovecot accepte la connexion.
- **Active Directory** : la boîte est rangée dans `msDS-cloudExtensionAttribute1` (au lieu de `mail2`) et son état dans `msDS-cloudExtensionAttribute2` ; aucun changement de schéma.
- **Protections** : `mail`, `uid` et mot de passe ne sont jamais modifiés ; comptes protégés (serge.martins) : seul `mail2`, par un administrateur du site.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| « Identifiants incorrects » avec l'adresse mail2 | boîte non active ou sans classe `mcieMailCompte` | Outils › « Vérifier LDAP » puis « Réparer » ; mettre à jour en 1.4.6 |
| Le destinataire reçoit, l'expéditeur voit une erreur 500 | version ≤ 1.4.4 | installer 1.4.6 |
| Messages du site dans les spams | envoi direct par PHP mail() | définir `MWM_SITE_SMTP_USER/PASS` ; DNS SPF/DKIM/DMARC (guide MCIE Mail 5, § 11) |

## 6. Dernières versions

| Version | Changements |
|---|---|
| 1.4.6 | Compatible MCIE Mail Server 2.5.3 (plus de « Première connexion ») : à l'écriture de mail2, le compte reçoit aussi la classe mcieMailCompte et mcieMailEtat = actif, indispensables pour que Dovecot accepte le mot de passe du compte. Le test « Annuaire LDAP » contrôle et corrige l'état. |
| 1.4.5 | Anti-spam : les e-mails du site partent par MCIE Mail Server en SMTP authentifié (signés DKIM) quand MWM_SITE_SMTP_USER et MWM_SITE_SMTP_PASS sont définis dans wp-config.php. Envoi : plus d'erreur 500 ni de fenêtre bloquée après l'envoi (le destinataire recevait le message). La copie dans « Envoyés », le brouillon, le drapeau « Répondu » et les destinataires récents ne peuvent plus faire échouer l'envoi ; un avertissement s'affiche si la copie échoue. |
| 1.4.3 | Connexion par adresse d'inscription : si plusieurs entrées de l'annuaire portent la même adresse (compte admin du NAS…), les comptes réservés et d'administration sont écartés et le compte relié au site est choisi ; un ancien compte local non relié n'est plus pris à la place du compte de l'annuaire. |
| 1.4.2 | Connexion par adresse : l'annuaire du NAS est consulté avant les comptes du site, pour ne jamais ouvrir un ancien compte local qui porterait la même adresse. |
| 1.4.1 | Connexion au site avec l'identifiant, l'adresse d'inscription (attribut LDAP mail) ou l'adresse de la boîte (mail2) : l'adresse est convertie en identifiant avant la vérification du mot de passe sur le NAS (corrige l'erreur critique de la connexion par adresse e-mail). |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).
