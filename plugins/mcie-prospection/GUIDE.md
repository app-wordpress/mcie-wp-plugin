# Guide — MCIE Prospection 1.3.0

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-prospection` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Campagnes d'e-mails de prospection (à la manière de Mailchimp) vers 2 000 contacts au plus : personnes, établissements et organismes. Import CSV, segments, personnalisation, e-mail de test, envoi par lots programmé, suivi des ouvertures et des clics, désinscription en un clic, liste d'opposition et purge RGPD.

**Pour qui :** Administrateurs, chargés de communication.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-prospection-1.3.0.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- Menu **Prospection** : expéditeur, adresse de réponse, limite d'envois par heure, désinscription.
- Envoi par MCIE Mail Server (SMTP authentifié) recommandé pour la délivrabilité.

## 4. Utilisation

- Contacts (2 000 au plus) : personnes, établissements, organismes ; import CSV ; segments.
- Campagnes : modèle, personnalisation, test, envoi progressif, statistiques, lien de désinscription obligatoire.

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| Campagne classée en spam | SPF/DKIM/DMARC | guide MCIE Mail 5, § 11 ; envoi par MCIE Mail Server |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).


## Campagne « Écoles BTS SIO » (1.3.0)

À la mise à jour, une campagne « Écoles BTS SIO » est créée en brouillon dans **Prospection › Campagnes**. Elle présente l'intranet (portails, 160 devoirs, guides, comptes, Cisco, Bachelor, tarifs, essai de 15 jours) avec l'image récapitulative, et vise les établissements étiquetés `bts-sio`. Si la liste est vide, utilisez **Tableau de bord › Importer les établissements et préparer la campagne**. Envoyez-vous un test, puis cliquez sur **Lancer**.
