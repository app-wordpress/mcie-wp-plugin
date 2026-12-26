=== MCIE Visio ===
Contributors: sergemartins
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

Visioconférence pour l'intranet INFRAMCIE, liée à l'annuaire LDAP (plugin MCIE LDAP).

== Description ==
* Réunions immédiates, planifiées, récurrentes ; salle personnelle permanente.
* Accès : tous les comptes, groupes LDAP choisis, ou invités seulement ; invités externes par lien (avec ou sans code d'accès).
* Salle d'attente, verrouillage, retrait, co-organisateurs, micros coupés par l'organisateur, mise en vedette.
* Partage d'écran (avec le son), chat (public et privé), sondages, main levée, réactions, sous-titres (navigateur), sous-commissions, enregistrement local (.webm).
* Rapport de présence exportable en CSV ; invitations par courriel avec fichier .ics ; rappels.
* Deux moteurs : WebRTC intégré (jusqu'à 8 personnes, sans serveur de médias) ou Jitsi Meet (JWT) pour les grandes réunions.
* Rôles WordPress liés aux groupes LDAP : visio-admins, visio-organisateurs, visio-utilisateurs.

== Installation ==
1. Téléverser le dossier mcie-visio dans wp-content/plugins et activer l'extension (la page « Visio » est créée).
2. Réglages > Visio : lire le diagnostic. HTTPS est indispensable (caméra et micro).
3. Recommandé : un serveur TURN (coturn) pour les personnes derrière un pare-feu strict ; l'extrait d'installation est dans les réglages.

== Changelog ==
= 1.1.3 =
* Réunions récentes et Historique : bouton Supprimer pour l'organisateur et l'administrateur, bouton Retirer de ma liste pour les participants.

= 1.1.2 =
* Caméra : l'aperçu ne coupe plus la caméra en entrant dans la réunion ; une caméra arrêtée est redemandée automatiquement ; la vidéo démarre dès qu'elle est prête.

= 1.1.1 =
* Affiche le nom de la personne (jamais l'identifiant) : carnet de contacts, présence, listes. Sans prénom/nom, l'identifiant serge.martins devient « Serge Martins ».

= 1.1.0 =
* Carnet de contacts : dans la planification, choix d'un groupe (annuaire LDAP du Synology, rôles WordPress), cases à cocher, « tout cocher », filtre, rôle des invités (participants ou co-organisateurs), ouverture de la réunion à tout un groupe.
* Le menu principal du site reste visible pendant une réunion ; l'écran d'appel se place dessous.

= 1.0.1 =
* Le choix du micro, de la caméra et du haut-parleur s'applique vraiment : sélecteurs ajoutés à l'écran d'entrée, périphérique choisi demandé en priorité (repli sur celui par défaut), ancien flux arrêté avant d'ouvrir le nouveau, messages d'erreur clairs.

= 1.0.0 =
* Première version.
