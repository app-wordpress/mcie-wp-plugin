=== MCIE Newsletter ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.6.8
License: GPL-2.0-or-later

Newsletter avec double confirmation (RGPD), thèmes au choix, désinscription en un clic, envoi par lots, annonce automatique des articles et SMTP intégré.

== Installation ==
1. Extensions > Ajouter > Téléverser, puis activer.
2. Newsletter > Réglages : renseigner le serveur SMTP, puis « Envoyer un e-mail de test ».
3. Placer le shortcode [mcie_newsletter] dans une page, ou activer l'affichage en pied de page.

== 1.9.1 ==
* Envoi par lots limité à 20 s par passage depuis une page vue (40 s par WP-Cron) : une campagne ne ralentit plus le site.

== 1.9.0 ==
- Lettre hebdomadaire automatique (lundi 8 h) « Les articles de la semaine » aux abonnés ; semaine sans nouvel article : renvoi d'articles déjà publiés, à tour de rôle, une fois par semaine. Réglages › Lecture.

== 1.8.0 ==
* Expéditeur newsletter@inframcie.fr (mot de passe SMTP déjà enregistré, identique à contact@) ; les abonnés ne peuvent pas répondre.
* Lettres de nouveautés ou de veille technologique : envoyées à tous les comptes du site, abonnés ou non (sans les abonner).

== 1.7.2 ==
Onglet Newsletters : bouton « Envoyer à tous les comptes » (envoi exceptionnel). La lettre part à tous les comptes du site (utilisateurs, techniciens, administrateurs…), abonnés ou non, sans abonner personne à la newsletter. Les adresses désinscrites restent exclues ; le lien de désinscription figure seulement pour les abonnés.

== 1.7.0 ==
Numéro 4 « Six mois d’intranet : toutes les fonctions et les nouveautés » (décembre 2026), avec images (bandeau et visuel des fonctions, dans assets/numero-4/), ajouté une seule fois à la bibliothèque, en brouillon. Rien n’est envoyé sans le clic « Envoyer aux abonnés ».

== 1.3.0 ==
Numéro 1 (décembre 2026, nouveautés INFRAMCIE) et bouton « Abonner tous les comptes (site + LDAP) et préparer le numéro 1 » : abonne les utilisateurs WordPress et les comptes actifs de l'annuaire LDAP (désinscrits non réinscrits), puis place la lettre dans « Écrire et envoyer ». L'envoi reste un clic manuel.

== 1.3.1 ==
Modèle « Vérifiez vos courriers indésirables (spam) » avec expéditeur contact@inframcie.fr (bouton en haut de la page Newsletter : règle l'expéditeur et prépare la lettre, n'envoie rien).

== 1.4.0 ==
Rubrique Culture : nouveau thème d’abonnement « Culture » (ajouté aux réglages existants), lettre « Culture : l’histoire de l’informatique » (bouton en haut de la page Newsletter : prépare la lettre, n’envoie rien) et annonce automatique des articles de la catégorie « Culture » aux seuls abonnés de ce thème.

== 1.6.8 ==
* Numéro 3 « Nouveautés du 6 décembre 2026 » ajouté une seule fois à la bibliothèque, en brouillon. Rien n’est envoyé sans le clic « Envoyer aux abonnés ».

== 1.6.7 ==
* Aucun e-mail automatique n'est plus envoyé quand un article est publié.

== 1.6.6 ==
* Mode sombre : encadrés, formulaire d inscription et boutons utilisent les couleurs du thème.

== 1.6.5 ==
* Bouton « Désabonner tous les utilisateurs » (onglet Abonnés, profil utilisateur, action groupée de la liste des utilisateurs).

== 1.6.4 ==
Limite quotidienne du fournisseur de messagerie (« Max RcptTo Daily limit », quota, 452…) : l’envoi se met en pause 3 h sans perdre aucun destinataire (avant, les e-mails refusés étaient abandonnés) puis reprend seul. Nouveau réglage « Limite par jour » (0 = aucune) : le reste part le lendemain. Bandeau « Envoi en pause » avec le motif.

== 1.6.3 ==
Journal : affiche la configuration réellement utilisée par PHPMailer (même si une autre extension fournit le SMTP) et la réponse exacte du serveur en cas de refus. Le SMTP des réglages de la newsletter passe après les autres extensions (il l’emporte s’il est activé).

== 1.6.2 ==
Diagnostic d’envoi : journal des 10 derniers e-mails (résultat, serveur d’envoi, expéditeur) toujours visible dans « Écrire et envoyer » ; message de résultat conservé même si l’adresse de retour perd ses paramètres ; détection d’un envoi bloqué en silence par un filtre (ex. MCIE Mailblock) ; la page n’est plus mise en cache.

== 1.6.1 ==
Correctif : les newsletters envoyées n’arrivaient pas. L’envoi part maintenant tout de suite (premiers lots sans attendre WP-Cron) avec le nombre d’e-mails remis ou en échec ; un expéditeur d’un autre domaine sans SMTP (ex. icloud.com) n’est plus utilisé comme adresse d’expédition (rejet SPF/DMARC) mais comme adresse de réponse ; avertissement si votre adresse n’est pas abonnée ou si aucun destinataire ne correspond.

== 1.6.0 ==
L’interface complète (newsletters, écrire et envoyer, abonnés, réglages) peut s’afficher dans l’espace Administration du thème INFRAMCIE (mcienl_front_render), sans passer par l’administration WordPress ; les redirections reviennent à cette page.
Numéro 2 « Nouveautés, mises à jour et correctifs » (décembre 2026) ajouté une seule fois à la bibliothèque, en brouillon. Rien n’est envoyé sans le clic « Envoyer aux abonnés ».

== 1.5.0 ==
Nouvel onglet « Newsletters » : liste des lettres enregistrées avec les boutons Créer, Modifier, Dupliquer, Supprimer et « Préparer l’envoi ». La lettre « Culture : l’histoire de l’informatique », le numéro 1 et le modèle anti-spam y sont ajoutés au premier passage d’un administrateur.
