# Guide — MCIE Assistance 1.29.0

> Extension WordPress de l'intranet **inframcie.fr** · dossier `mcie-assistance` · mise à jour du 15 décembre 2026 · dépôt **mcie-wp-plugin**

## 1. À quoi sert-elle ?

Application d'assistance (helpdesk) : demandes et incidents, suivi, échanges avec les techniciens, notifications par e-mail. S'ajoute au sous-menu « Applications » du thème INFRAMCIE.

**Pour qui :** Utilisateurs (ouvrir une demande), techniciens N1 / N2 / N3, administrateurs.

## 2. Installer ou mettre à jour

1. Télécharger `mcie-assistance-1.29.0.zip` (Releases du dépôt ou dossier de livraison).
2. WordPress › **Extensions › Ajouter › Téléverser une extension** › choisir le zip › **Installer** (mise à jour : « Remplacer la version actuelle par la version téléversée »).
3. **Activer**. Les réglages et les données sont conservés lors d'une mise à jour.

## 3. Réglages

- **Assistance › Réglages** : e-mail du support, préfixe des numéros, catégories, demandes sans compte.
- Rôle **Technicien assistance** à donner aux comptes du support.
- Catégories ajoutées en 1.28.0 : **Messagerie MCIE Mail**, **Certificats et délivrabilité**, **Portfolio SMPortfolio** ; en 1.29.0 : **Certification Cisco** (devis des packs Cisco, création du compte Cisco Networking Academy sous 48 heures) et **Offres et devis**.

## 4. Utilisation

- Page **/assistance/** (`[mcie_assistance]`) : nouvelle demande, suivi, échanges, pièces jointes.
- **Devis Certification Cisco** : le formulaire de contact du thème (sujet « Certification Cisco · devis ») crée un ticket dans « Certification Cisco » ; chaque inscription avec un pack crée un ticket prioritaire « création du compte Cisco » (48 heures).
- Techniciens : file par niveau (N1, N2, N3), prise en charge, escalade, résolution, clôture.
- **Base de connaissances** : les tickets **résolus et clôturés** sont versés dans la base, visible selon le niveau (N1, N2, N3, administrateurs web, administrateurs WordPress, tous les administrateurs).

## 5. Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| Pas de notification e-mail | envoi du site non configuré | MCIE Webmail › envoi par MCIE Mail Server |
| Catégorie absente | réglages enregistrés avant 1.28.0 | Assistance › Réglages › Enregistrer (ajout automatique une fois) |

---
Assistance : ouvrir un ticket dans **Assistance** (inframcie.fr/assistance/). Guides MCIE Mail : dépôt [app-debian/mcie-mail](https://github.com/app-debian/mcie-mail).
