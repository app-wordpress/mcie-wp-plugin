1.29.0 : catégories « Certification Cisco » (devis des packs Cisco du formulaire de contact, création du compte Cisco Networking Academy sous 48 heures à l’inscription) et « Offres et devis » ; 3 solutions types (compte Cisco sous 48 h, création du compte d’un apprenant sur NetAcad, essai de 15 jours sans carte bleue).
1.28.0 : nouvelles catégories « Messagerie MCIE Mail », « Certificats et délivrabilité » et « Portfolio SMPortfolio » (réglages et classement automatique) ; 16 solutions types (N1, N2, N3, administrateurs web et WordPress) importées comme tickets résolus ou clos dans la base de connaissances : connexion par identifiant, adresse d’inscription ou mail2, mot de passe de la boîte, erreur 500 à l’envoi, indésirables, boîte existante liée et activée, attribut mail2, boîte à mot de passe propre, mot de passe DSM, comptes fusionnés, utilisateur maître Dovecot, certificat unique, SPF/DKIM/DMARC, erreur critique à la connexion, schéma mail2, administration du portfolio, droits des développeurs web.
1.27.0 : compteurs de tickets mis en cache 10 minutes par personne et renouvelés à chaque modification d'un ticket (jusqu'à 15 requêtes de moins par page de l'espace technicien), réglages mis en cache pendant la requête, relance automatique du demandeur pour un ticket « En attente du demandeur » sans activité depuis 5 jours (une relance, note dans le fil ; filtre mciea_relance_jours, 0 = jamais).
=== MCIE Assistance ===
Version : 1.4.0
Nécessite : WordPress 6.0, PHP 7.4
Site : https://inframcie.fr

Application d'assistance (helpdesk) de l'intranet INFRAMCIE : les utilisateurs signalent
un incident ou font une demande, les techniciens les traitent et échangent avec eux.

== Installation ==
1. Extensions > Ajouter > Téléverser : mcie-assistance-1.0.0.zip, puis Activer.
2. À l'activation, la page « Assistance » (/assistance/) est créée avec le shortcode
   [mcie_assistance], et le rôle « Technicien assistance » est ajouté.
3. Assistance > Réglages : e-mail du support, préfixe des numéros, catégories,
   demandes sans compte (oui/non).
4. Utilisateurs : donnez le rôle « Technicien assistance » aux comptes du support.
5. Avec le thème INFRAMCIE 2.22.2 ou plus, « Assistance » apparaît dans le sous-menu
   « Applications » et en carte sur la page Applications (même onglet).

== Côté utilisateur ==
- Nouvelle demande : type (incident ou demande), catégorie, priorité, poste ou salle,
  objet et description. Numéro automatique : AST-2026-0001.
- Sans compte : nom + e-mail ; un lien de suivi privé est envoyé par e-mail.
  « Suivre une demande » renvoie les liens à partir de l'adresse e-mail.
- Avec un compte : onglet « Mes demandes ».
- Échanges avec le technicien, « Mon problème est résolu », « Rouvrir ».

== Côté technicien ==
- File des tickets : compteurs par statut, filtres (statut, assignés à moi, non assignés),
  recherche par numéro ou par mots.
- Prendre en charge, répondre, note interne (invisible pour le demandeur),
  changer le statut, la priorité et le technicien.
- Statuts : Nouveau, En cours, En attente du demandeur, Résolu, Clos.
- Aussi dans l'administration : menu « Assistance » (liste, filtres, fiche de traitement)
  et widget du tableau de bord.

== E-mails ==
Nouveau ticket (support + accusé au demandeur), réponse du technicien, message du
demandeur (technicien assigné ou support), prise en charge, mise en attente, résolution,
clôture, assignation. Envoyés par wp_mail : configurez un SMTP sur le site.

== Sécurité ==
Tickets privés (jamais publiés), jetons de formulaire, clé de suivi aléatoire, champ piège
et limite de 5 envois par heure et par adresse IP pour les visiteurs sans compte.
Aucune pièce jointe : demandez une capture par un autre canal si besoin.

== Désinstallation ==
Supprime les réglages et le rôle ; les tickets sont conservés.

== 1.2.0 ==
Shortcode [mcie_ticket_bouton texte="..."] : bouton « Ouvrir un ticket » utilisable sur toute page. Le thème INFRAMCIE 2.23.15 l'affiche aussi dans l'en-tête et sur la page Contact.

== 1.2.0 ==
L'onglet « Nouvelle demande » devient le bouton « Créer un ticket » (en évidence).

== 1.3.0 – Espace technicien (administration) ==
Menu Assistance > Espace technicien (accessible aux techniciens et administrateurs) :
- Tableau de bord : compteurs cliquables (nouveaux, en cours, en attente, non assignés, mes tickets, urgents, résolus).
- File des tickets : filtres (statut, priorité, type, technicien, recherche par numéro ou mots), tri par dernière activité,
  « Prendre en charge » en un clic, actions groupées (statut, priorité, assignation).
- Fiche de traitement : fil complet, réponse au demandeur (e-mail), note interne, réponses types, statut, priorité,
  technicien, type, catégorie, autres demandes du même demandeur. Première réponse = ticket « En cours » et prise en charge.
- Ouvrir un ticket pour un utilisateur (demande reçue par téléphone ou en personne) ; accusé de réception envoyé.
- Réponses types : Assistance > Réglages (une par ligne : Titre | texte).

== 1.4.0 – Administration assistance (côté site) ==
Espace réservé aux techniciens et administrateurs, aux couleurs du site :
/assistance/?vue=admin, onglet « Administration » de la page Assistance et menu du profil
connecté (thème INFRAMCIE 2.23.24 et plus : « Administration assistance »).
- Indicateurs cliquables : nouveaux, non assignés, mes tickets ouverts, urgents / haute,
  en attente du demandeur, résolus sur 7 jours.
- À traiter en priorité (urgents, haute priorité, non assignés) avec « Prendre » en un clic.
- Mes tickets en cours, charge de l'équipe (tickets ouverts par technicien), activité récente.
- Raccourcis : ouvrir un ticket pour un utilisateur, file des tickets, espace technicien
  complet, réglages et techniciens (administrateurs).
- File des tickets : nouveaux filtres par technicien et par priorité.
Les autres utilisateurs voient « Espace réservé aux techniciens du support ».

== 1.24.0 – Dépôt de devoirs, assistance sans compte ==
* Bouton « Déposer mon devoir » dans la rubrique Devoirs des portails SIO 1 / SIO 2 (SISR, SLAM) et dans Mon profil : ticket « Dépôt de devoirs » avec les fichiers, envoyé à l'adresse Contact.
* Menu « Devoirs déposés » réservé aux formateurs et au niveau 3 ; ces tickets sont masqués aux autres techniciens.
* Visiteurs non connectés (même hors annuaire LDAP) : page Assistance, création et suivi de ticket sans passer par Contact.
* Catégorie « Autre » toujours proposée en dernier.

== 1.23.0 – Formulaires de contact → tickets ==
Chaque message envoyé par un formulaire de contact ouvre un ticket « Nouveau » :
- formulaire Contact du thème INFRAMCIE (2.70.74 et plus) ;
- Contact Form 7, s'il est installé ;
- tout autre formulaire : do_action( 'mciea_formulaire_contact', array( 'nom', 'email', 'sujet', 'message' ) ).
Catégorie et type déduits du sujet (filtres mciea_formulaire_regles et mciea_formulaire_type).
Le support reçoit la notification habituelle, le demandeur l'accusé avec son lien de suivi.
Fonction publique : mciea_creer_ticket( $args ) renvoie l'ID du ticket ou un WP_Error.

== 1.25.0 – Niveau 3 en deux sous-catégories, catégories visiteurs, incidents INFRAMCIE ==
- Niveau 3 « Système et réseau Synology » (rôle mciea_tech_n3, groupe support-n3-systeme) et niveau 3 « Administrateur WordPress » (rôle Administrateur WordPress, groupe support-n3-wordpress, ancien admins-wordpress). Migration unique : les anciens niveaux 3 deviennent Administrateurs WordPress, tickets réaffectés.
- Le niveau 2 s'appelle « Administrateur Utilisateurs et applications » (gère uniquement les comptes).
- Visiteurs non connectés : catégories orientées offres et site (offres et tarifs, essai gratuit, inscription, abonnement, école partenaire, formations, portails, connexion, partenariat, autre).
- Base de connaissances : 20 tickets résolus N1/N2/N3 tirés des incidents réels du projet (DNSSEC, zip vide, SMTP, devoirs, écoles, quotas…), importés automatiquement.

1.26.0 : correction des devoirs – corrigés et modèles par portail, modèle Word et devoir à remplir en ligne (/devoir-en-ligne/), lecture du texte des fichiers, indice de provenance IA (0 proposé au-dessus du seuil, confirmé par le correcteur), note proposée par comparaison au corrigé, validation par les formateurs, niveaux 1 et 3, développeurs web et administrateurs (profil et administration), « Mes notes » dans le profil des élèves, copie dans le dossier partagé « correction » du NAS (devoir / classe / établissement / promotion / élève).
