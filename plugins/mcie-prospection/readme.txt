=== MCIE Prospection ===
Version : 1.0.0
Requiert : WordPress 6.0, PHP 7.4 (extension « zip » pour Excel)
Auteur : Serge Martins – INFRAMCIE

Campagnes d'e-mails de prospection, à la manière de Mailchimp, vers 2 000 contacts au plus :
personnes, établissements et organismes. Menu « Prospection » de l'administration.

== 1.1.3 ==
- Tableau de bord : bouton « Envoyer la dernière newsletter à toute la liste de prospection » (désinscrits exclus, envoi étalé selon le quota du jour).
- Groupes autorisés : support-n3-systeme et support-n3-wordpress.

== 1.1.2 ==
* Accès : super utilisateur et tout compte de niveau 3 (MCIE Assistance) reconnus ; lien « MCIE Prospection » dans Mon compte et rubrique Prospection dans l'Administration du site (thème 2.70.77).

== 1.1.0 ==
* Quota du jour calculé : limite de l'hébergeur (Amen : 500 / jour par défaut) − 10 en réserve − tous les comptes du site (+ abonnés sans compte), destinataires des lettres de nouveautés et de veille ; 2 000 par jour au plus ; le reste d'une campagne part le lendemain.
* Type de contact « Autres ».

== Contacts ==
- Ajout à la main, modification, recherche, filtres (type, statut, étiquette), actions groupées.
- 2 000 contacts au plus (filtre mciepr_max_contacts pour changer la limite).
- Champs : e-mail, prénom, nom, organisation, type (Personne, Établissement, Organisme), fonction,
  téléphone, ville, code postal, secteur, étiquettes, source, base légale, statut, notes.

== Importer / Exporter ==
- Import Excel (.xlsx) ou CSV (séparateur ; ou , – UTF-8 ou Windows-1252). Seule la colonne « E-mail » est obligatoire.
- Modèle à télécharger (Excel avec une feuille « Aide », ou CSV) : colonnes attendues et 3 exemples
  (adresses @example.org, ignorées à l'import).
- Export Excel ou CSV de tous les contacts ou d'une sélection ; le fichier exporté se réimporte tel quel.
- Un ancien fichier .xls doit être enregistré au format .xlsx depuis Excel.

== Campagnes ==
- Objet, texte d'aperçu, contenu (éditeur WordPress), personnalisation {prenom}, {nom}, {organisation},
  {fonction}, {ville}, {secteur}, {email}, avec valeur par défaut : {prenom|Madame, Monsieur}.
- Destinataires : types, étiquette, ville ou code postal, secteur, base légale.
- E-mail de test, envoi immédiat ou programmé, pause et reprise, duplication.
- Envoi par lots toutes les 5 minutes avec quotas par heure et par jour (réglages).
- Statistiques : envoyés, ouvertures, clics, désinscriptions, erreurs.
- Newsletters : une lettre de la bibliothèque MCIE Newsletter peut être envoyée à la liste de
  prospection (onglet Campagnes > « Envoyer une newsletter à la liste de prospection »).

== RGPD ==
- Pied de message obligatoire : identité de l'expéditeur, motif, lien de désinscription.
- Désinscription en un clic (en-têtes List-Unsubscribe et List-Unsubscribe-Post, RFC 8058).
- Liste d'opposition : une adresse désinscrite n'est plus jamais contactée ni réimportée.
- Suppression automatique des contacts sans interaction après 36 mois (réglable).
- Les liens publics (désinscription, suivi) fonctionnent même avec MCIE Accès privé.

== Envoi ==
Par wp_mail() : le serveur SMTP réglé dans MCIE Newsletter (ou une extension SMTP) est utilisé.

== 1.0.0 ==
Première version.

1.2.0 : prospection des établissements d'informatique (BTS SIO, BTS CIEL, bachelors, CDA, administrateur systèmes et réseaux, cybersécurité, masters 1 et 2) – 184 établissements avec adresse officielle (ONISEP + Annuaire de l'éducation), 511 à compléter ; campagnes « Offre Établissement » et dernière newsletter, en brouillon ou envoyées en un clic.
1.3.0 : campagne « Écoles BTS SIO » (présentation complète de l'intranet avec l'image récapitulative, personnalisée {prenom} / {organisation}) pour les établissements étiquetés « bts-sio » ; créée en brouillon à la mise à jour et depuis le tableau de bord (avec ou sans import des établissements) ; rien n'est envoyé sans « Lancer ».
1.2.1 : offre établissement à 6,99 € par utilisateur et par mois ; envoi par lots de 10 limité à 20 s par passage (le site n'est plus ralenti pendant une campagne).

== Changelog ==

= 1.4.0 =
* Onglet Annuaire France : import en tâche de fond des écoles, centres de formation et entreprises actives de France depuis le répertoire national SIRENE (par département et secteur), export CSV/Excel à compléter, copie dans les contacts ; limite de contacts réglable (100 000 par défaut).

