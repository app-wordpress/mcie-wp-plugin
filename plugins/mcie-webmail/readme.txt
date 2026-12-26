1.4.8 : « Répondre à tous » (et réponses citées) : correction de « Boîte introuvable » — le contenu du message envoyé au serveur (JSON) perdait ses guillemets échappés ; il est maintenant lu correctement.
=== MCIE Webmail ===
Version : 1.4.6
Webmail intégré au site + administration d'un serveur Postfix / Dovecot (domaines, boîtes, alias, quotas),
boîtes liées aux comptes WordPress et à l'annuaire LDAP Synology (extension MCIE LDAP).

== Nouveautés 1.4.6 ==
* Compatible MCIE Mail Server 2.5.3 (plus de « Première connexion ») : à l'écriture de mail2, le compte reçoit aussi la classe mcieMailCompte et mcieMailEtat = actif, indispensables pour que Dovecot accepte le mot de passe du compte. Le test « Annuaire LDAP » contrôle et corrige l'état.

== Nouveautés 1.4.5 ==
* Anti-spam : les e-mails du site partent par MCIE Mail Server en SMTP authentifié (signés DKIM) quand MWM_SITE_SMTP_USER et MWM_SITE_SMTP_PASS sont définis dans wp-config.php.
* Envoi : plus d'erreur 500 ni de fenêtre bloquée après l'envoi (le destinataire recevait le message). La copie dans « Envoyés », le brouillon, le drapeau « Répondu » et les destinataires récents ne peuvent plus faire échouer l'envoi ; un avertissement s'affiche si la copie échoue.

== Nouveautés 1.4.4 ==

== Nouveautés 1.4.3 ==
* Connexion par adresse d'inscription : si plusieurs entrées de l'annuaire portent la même adresse (compte admin du NAS…), les comptes réservés et d'administration sont écartés et le compte relié au site est choisi ; un ancien compte local non relié n'est plus pris à la place du compte de l'annuaire.

== Nouveautés 1.4.2 ==
* Connexion par adresse : l'annuaire du NAS est consulté avant les comptes du site, pour ne jamais ouvrir un ancien compte local qui porterait la même adresse.

== Nouveautés 1.4.1 ==
* Connexion au site avec l'identifiant, l'adresse d'inscription (attribut LDAP mail) ou l'adresse de la boîte (mail2) : l'adresse est convertie en identifiant avant la vérification du mot de passe sur le NAS (corrige l'erreur critique de la connexion par adresse e-mail).

== Nouveautés 1.4.0 ==
* Comptes protégés (serge.martins, administrateur LDAP) : un administrateur du site peut écrire uniquement mail2 (« Tester : Annuaire LDAP » ou enregistrement de la boîte). Les attributs d'identité (mail, uid, mot de passe…) ne sont jamais modifiés.

== Nouveautés 1.3.9 ==
* Fenêtre de connexion à la boîte : lien « Mot de passe oublié ? » vers la page de réinitialisation du site (/mot-de-passe-oublie/, mot de passe changé sur le NAS Synology).

== Nouveautés 1.3.8 ==
* Sécurité de l'annuaire : l'extension n'écrit plus jamais dans les attributs d'identité (mail, uid, mot de passe…), seulement dans mail2 ; les comptes serge.martins et le compte d'administration LDAP ne sont jamais modifiés (filtre mwm_ldap_comptes_proteges).

== Nouveautés 1.3.7 ==
* Annuaire LDAP mis à jour à chaque création, modification, liaison ou réactivation d'une boîte : l'adresse est écrite dans mail2 (et dans l'attribut de la connexion unique s'il est différent), relue pour vérification, et le résultat s'affiche. Plus besoin de cocher « Écrire l'adresse dans l'annuaire ».

== Nouveautés 1.3.6 ==
* Fenêtre « Mot de passe de la boîte » : en cas de refus, affiche la réponse de Dovecot et la cause (boîte à mot de passe propre, boîte non liée, attribut mail2 vide ou faux, mot de passe Synology refusé). Attribut mail2 corrigé automatiquement et connexion retentée.
* Correction : un mot de passe refusé rouvrait une nouvelle fenêtre identique au lieu d'afficher l'erreur (le message paraissait revenir sans fin).

== Nouveautés 1.3.5 ==
* Bouton « Enregistrer et tester » de la section « Connexion unique (annuaire LDAP du NAS Synology) » : ne répond plus « Test inconnu ». Il lit mail2, corrige l'attribut vide, vérifie la boîte, le mot de passe de session et ouvre réellement la boîte en IMAP.

== Nouveautés 1.3.4 ==
* Test « Annuaire LDAP » : lit l'attribut mail2 de chaque boîte LDAP, vérifie posixAccount, refait la recherche de Dovecot et réécrit automatiquement l'adresse manquante ou fausse.

== Nouveautés 1.3.3 ==
* Tests IMAP et SMTP toujours faits sur contact@ du domaine (contact@inframcie.fr), même si la boîte n'est pas dans la base de messagerie.
* « Utilisateur maître » saisi comme adresse (contact@inframcie.fr) : le test se connecte directement à cette boîte avec son mot de passe.

== Nouveautés 1.3.2 ==
* Tests IMAP et SMTP de la connexion unique faits sur la boîte contact@ du domaine (contact@inframcie.fr) quand elle existe.
* Test SMTP : n'annonce plus « authentification maître acceptée » quand « Authentification requise » est décochée (l'authentification n'était pas testée).
* Diagnostic quand l'utilisateur maître réglé est une adresse de boîte au lieu du nom de /etc/dovecot/master-users.

== Nouveautés 1.3.1 ==
* Test IMAP de la connexion unique : la réponse exacte de Dovecot est affichée avec la cause probable (mot de passe maître, userdb, dossier de la boîte) et la commande doveadm à lancer sur le serveur.

== Nouveautés 1.3.0 ==
* Connexion unique : au lancement du webmail, l'adresse de la boîte est lue dans l'attribut LDAP « mail2 » du compte
  (annuaire du NAS Synology, via MCIE LDAP) ; la boîte est rattachée au compte, ou créée si le domaine est géré.
* Ouverture automatique : le mot de passe saisi à la connexion au site est gardé chiffré pour la durée de la session
  et sert à ouvrir la boîte (IMAP et SMTP). Effacé à la déconnexion. À défaut : compte maître Dovecot, sinon une seule saisie.
* Réglages › Connexion unique : activer/désactiver, attribut LDAP (mail2 par défaut). L'attribut écrit lors de la
  création d'une boîte est aussi mail2 par défaut.

== Prérequis ==
* Serveur Postfix + Dovecot avec comptes virtuels dans MariaDB (modèles fournis : onglet « Assistant serveur »)
* PHP : mysqli (mysqlnd), openssl, mbstring, iconv, dom ; ldap + extension MCIE LDAP pour l'écriture dans l'annuaire
* Thème INFRAMCIE 2.70.28 (section Administration › Messagerie et lien « Ma messagerie » dans le menu du profil)

== Installation ==
1. Installer et activer l'extension (la page « Webmail » est créée avec le shortcode [mcie_webmail]).
2. Administration › Messagerie › Assistant serveur : suivre les étapes sur le serveur de messagerie.
3. Onglet Réglages : renseigner base, IMAP, SMTP, connexion unique ; « Enregistrer et tester » ; « Créer les tables ».
4. Onglet Domaines puis Boîtes : créer les boîtes (ou « Créer les boîtes des comptes liés à l'annuaire »).

== Fonctionnement ==
* Chaque utilisateur ne voit que les boîtes liées à son compte WordPress (même pour un administrateur).
* Boîte « LDAP » : mot de passe du compte Synology ; l'adresse est écrite dans l'attribut LDAP « mail ».
* Boîte « mot de passe propre » : hachage SHA512-CRYPT en base, lu par Dovecot.
* Désactiver une boîte ou un domaine coupe immédiatement réception et connexion (requêtes Postfix/Dovecot filtrées sur active=1).
* Connexion unique : utilisateur maître Dovecot ; sans cela, le mot de passe est demandé une fois par session (conservé chiffré côté serveur).
* Messages affichés dans un cadre isolé (iframe sandbox, sans script), images distantes bloquées par défaut.

== Limites ==
Pas de réponse automatique ni de filtres Sieve, pas de synchronisation de calendrier ou de contacts, pas de génération de clé DKIM,
pas de suppression des dossiers de messages sur le disque depuis le site (le chemin est indiqué à la suppression).
Modèles Dovecot 2.4 (Debian 13) d'après la documentation officielle, variante 2.3 (Debian 12) en fin de liste ; non testés sur un serveur.

== Journal ==
1.2.3 : Administration › Boîtes › « Configurer une boîte externe » : le bouton « Ajouter et vérifier » ne réagissait pas (erreur JavaScript), corrigé ;
        connexion Google / Microsoft : case « Me déconnecter d'abord des comptes ouverts » (cochée par défaut) — Google : déconnexion de tous les comptes
        du navigateur puis choix du compte ; Microsoft : nouvelle connexion obligatoire (la session ouverte est ignorée).
1.2.2 : ajout d'une adresse personnelle : l'adresse se saisit en premier et l'hébergeur est détecté d'après son domaine ;
        pour Gmail / Outlook / Microsoft 365 (OAuth configuré), valider l'adresse ouvre la fenêtre de connexion de l'hébergeur (pop-up, adresse pré-remplie),
        ou redirige la page si le navigateur bloque la fenêtre ; le compte connecté doit être celui de l'adresse saisie.
1.2.1 : rubrique « Messagerie » ajoutée à l'espace Administration du thème (/administration/messagerie/, cible du lien « Administration messagerie » du menu du profil) ;
        menu « Messagerie » de l'administration WordPress visible par tout compte connecté (Administration réservée aux administrateurs, Ouvrir le webmail) ;
        liens dans la barre d'outils (menu du profil) et sur la page Profil.
