1.38.2 : correctif « Il y a eu une erreur critique sur ce site » — MCIE LDAP ne déclare plus la fonction mcie_connexion_resoudre (partagée avec MCIE Webmail : avec MCIE Webmail 1.4.6 ou plus ancien, PHP s'arrêtait sur « Cannot redeclare ») ; chargement protégé : avant de charger ses modules, l'extension vérifie qu'aucune de ses fonctions n'est déjà déclarée ailleurs (ancienne copie, autre extension, thème) — en cas de conflit elle se met en pause avec un message dans l'administration au lieu de faire tomber le site.
1.38.0 : groupes « Certification Cisco » dans l'annuaire, par rubrique (developpement, systemes-reseaux, cybersecurite, ia) et par offre demandée (particulier / ecole) : certification-cisco, cisco-<rubrique>, cisco-<rubrique>-particulier, cisco-<rubrique>-ecole ; ajout automatique à l'inscription avec un pack (thème INFRAMCIE 2.83.0), groupes créés au besoin ; outil Outils › Groupes Certification Cisco. Compte Cisco Networking Academy créé sous 48 heures (ticket Assistance « Certification Cisco »).
1.37.0 : boîte mail du compte sur MCIE Mail Server — une boîte existante (adresse mail2, sinon identifiant@domaine) est liée au compte WordPress/LDAP, activée et passe au mot de passe du compte (Synology = WordPress) ; boîtes désactivées réactivées ; groupes développeur web, admins-wordpress et support-n3-wordpress avec les mêmes droits que serge.martins (administrateur complet site + annuaire, toutes les applications ; option mciel_devweb_admin_complet = 0 pour désactiver). Connexion avec l'identifiant, l'adresse d'inscription (mail) ou l'adresse de la boîte (mail2).
1.35.0 : limitation des essais de connexion (5 échecs par identifiant et adresse IP, 50 par adresse IP, sur 15 minutes ; filtres mciel_essais_max_compte, mciel_essais_max_ip, mciel_essais_duree), pause d'une minute quand l'annuaire est injoignable (réponse immédiate au lieu d'attendre le délai réseau), groupes du compte lus directement à la connexion et dans le profil (plus la liste complète des groupes), photo absente de l'annuaire relue au plus une fois par semaine, réglages mis en cache pendant la requête.
=== MCIE LDAP ===
Version : 1.6.0
Nécessite : WordPress 6.0, PHP 7.4 avec l'extension LDAP (Debian : apt install php-ldap)
Site : https://inframcie.fr

Connexion à WordPress avec les comptes Active Directory du domaine exemple.lan.

== Ce que fait l'extension ==
- Connexion avec l'identifiant AD : jdupont, EXEMPLE\jdupont ou jdupont@exemple.lan.
- Mot de passe vérifié par le contrôleur de domaine (LDAPS 636 par défaut, ou StartTLS).
- Compte WordPress créé à la première connexion ; nom, prénom, e-mail mis à jour à chaque connexion.
- Groupes AD → rôles WordPress (groupes imbriqués compris), ex. :
    CN=GG_Support,OU=Groupes,DC=exemple,DC=lan | mcie_technicien   (extension MCIE Assistance)
    CN=GG_Formateurs,OU=Groupes,DC=exemple,DC=lan | editor
- Groupe requis facultatif pour restreindre l'accès au site.
- Messages clairs : mot de passe expiré, changement obligatoire, compte verrouillé ou désactivé,
  avec un lien facultatif vers la page de changement de mot de passe (ex. RD Web Access).
- Les comptes locaux WordPress continuent de fonctionner (gardez un administrateur local de secours).

== Mise en place ==
1. Sur DC01 : créer un compte de service standard (ex. svc-wordpress), mot de passe long,
   « le mot de passe n'expire jamais », aucun droit d'administration.
2. Sur le serveur web : apt install php-ldap ; pour LDAPS, installer la racine de l'autorité de
   certification dans /usr/local/share/ca-certificates puis update-ca-certificates.
3. Réglages > Active Directory : serveur, DN de base, compte de service, groupes → rôles.
4. « Tester » avec un identifiant, puis cocher « Activer ».
5. Conseillé : mot de passe du compte de service dans wp-config.php :
   define( 'MCIE_LDAP_BIND_PASS', '…' );

== Sécurité ==
- Aucune liaison anonyme (mot de passe vide refusé), identifiant échappé dans le filtre LDAP.
- Un compte local existant n'est pas relié à l'AD sans autorisation explicite.
- Un administrateur WordPress n'est jamais rétrogradé par la synchronisation des groupes.
- Les comptes de l'annuaire ne peuvent pas réinitialiser leur mot de passe dans WordPress.
- Le verrouillage de compte de l'AD protège contre les essais répétés.

== 1.1.0 – Serveur LDAP du Synology et création des comptes à l'inscription ==
Réglages > Annuaire LDAP > Type d'annuaire : « Serveur LDAP du Synology (LDAP Server / OpenLDAP) ».
- Connexion au site avec les comptes du serveur LDAP du Synology (uid, entryUUID, groupes POSIX
  memberUid / member), rôles WordPress selon les groupes, comme pour l'AD.
- Création automatique : quand la case est cochée, le formulaire d'inscription du thème
  INFRAMCIE (2.23.26 et plus) demande un mot de passe et crée aussitôt :
    uid=identifiant,cn=users,dc=… (inetOrgPerson, posixAccount, shadowAccount)
    + sambaSamAccount si le domaine Samba du Synology est trouvé (accès SMB),
  l'ajoute au groupe principal (users) et aux groupes supplémentaires, puis crée le compte
  WordPress relié. Le demandeur reçoit un e-mail de confirmation (sans mot de passe) ;
  l'administrateur est prévenu ; la demande apparaît « Validée » dans Inscriptions.
- Contrôles : identifiant en minuscules (3 à 32 caractères), noms réservés (root, admin…),
  identifiant ou e-mail déjà pris (annuaire et WordPress), mot de passe (longueur réglable,
  majuscule, minuscule, chiffre, ni identifiant ni nom), domaines d'e-mail autorisés (facultatif).
- Le mot de passe n'est jamais enregistré dans WordPress ni envoyé par e-mail : l'annuaire en garde
  l'empreinte {SSHA} (et NT pour Samba).
- « Tester l'écriture » vérifie le compte d'administration, les conteneurs, les groupes, le prochain
  uidNumber et le domaine Samba sans rien créer.

Mise en place sur le Synology (Centre de paquets > LDAP Server) :
1. LDAP Server > Paramètres : activer le serveur LDAP ; noter le DN de base et le Bind DN
   (ex. dc=exemple,dc=lan et uid=root,cn=users,dc=exemple,dc=lan).
2. Créer un groupe « inscrits » (facultatif) et lui donner les droits sur les applications
   voulues (Panneau de configuration > Groupes du domaine/LDAP > Applications).
3. Dans WordPress : type « Serveur LDAP du Synology », hôte du NAS, LDAPS 636 (ou StartTLS 389),
   DN de base, compte d'administration (mot de passe de préférence dans wp-config.php :
   define( 'MCIE_LDAP_ADMIN_PASS', '…' ); ), « Tester l'écriture », puis cocher
   « Créer le compte sur le serveur LDAP » et « Activer » la connexion par l'annuaire.

== 1.2.0 – Bouton « Tester la connexion au serveur LDAP » ==
En haut de Réglages > Annuaire LDAP (et lien « Tester la connexion » dans la liste des extensions,
qui lance le test directement). Diagnostic pas à pas, sans rechargement de la page :
extension PHP LDAP, résolution DNS, port ouvert, chiffrement (LDAPS / StartTLS, certificat),
compte de service, DN de base, nombre de comptes visibles, groupes configurés ; avec un identifiant
(et éventuellement son mot de passe) : recherche de l'utilisateur et vraie connexion, rôle attribué.
Chaque échec est accompagné de la cause probable (pare-feu, certificat, Bind DN…).
Rien n'est modifié ; le mot de passe saisi n'est pas conservé.

== 1.2.1 – Correctif de connexion (serveur LDAP du Synology) ==
- Type d'annuaire « Détection automatique » par défaut : les réglages enregistrés avec la 1.0.0
  (sans type) étaient traités comme un Active Directory, ce qui empêchait toute connexion sur un
  serveur LDAP Synology (recherche par sAMAccountName). L'extension lit maintenant le rootDSE du
  serveur et choisit le bon mode (résultat gardé 12 h, recalculé à chaque test et enregistrement).
- Compte de service saisi au format AD (svc@domaine, DOMAINE\svc, svc) converti en DN LDAP
  du Synology : uid=svc,cn=users,<DN de base>.
- Conteneurs et compte d'administration recalés sur le DN de base réel
  (ex. dc=inframcie,dc=fr au lieu des exemples dc=exemple,dc=lan).

== 1.2.2 – Diagnostic détaillé ==
- « Tester la connexion » compte les comptes selon plusieurs classes (posixAccount, inetOrgPerson,
  person, uid=*) ; s'il n'en voit aucun, il affiche ce que le compte utilisé voit sous le DN de base
  et la cause probable (Bind DN sans droit de lecture, DN de base différent…).
- Liste des groupes disponibles sur le serveur, au bon format pour « Groupes → rôles » ;
  les exemples Active Directory livrés avec l'extension sont signalés comme tels.
- Recherche des comptes Synology plus tolérante (posixAccount, inetOrgPerson ou person).

== 1.2.3 ==
- Une adresse e-mail appartenant à un compte WordPress local non relié à l'annuaire (ex. :
  l'administrateur) passe toujours par la connexion locale : elle n'est plus convertie en
  identifiant LDAP (prenom.nom@domaine → prenom.nom), ce qui créait un second compte sans droits.

== 1.3.0 – Mot de passe oublié (serveur LDAP du Synology) ==
- « Mot de passe oublié » fonctionne pour les comptes de l'annuaire : lien par e-mail (parcours
  standard de WordPress), puis le nouveau mot de passe est écrit sur le serveur LDAP avec le compte
  d'administration ({SSHA}, empreinte NT si le compte a l'accès SMB, shadowLastChange). Il vaut
  aussitôt pour le site et pour les applications Synology.
- Mêmes règles qu'à l'inscription (longueur, majuscule, minuscule, chiffre, ni identifiant ni nom).
  Si l'annuaire refuse, rien n'est changé et l'erreur s'affiche.
- Le mot de passe WordPress local des comptes de l'annuaire reste aléatoire.
- Nécessite le type « Serveur LDAP du Synology » et le compte d'administration ; sinon (Active
  Directory) le comportement précédent est conservé (changement depuis un poste du domaine).
Le thème INFRAMCIE 2.23.27 ajoute un petit bouton « Mot de passe oublié » dans l'en-tête.

== 1.4.0 – Profils de l'inscription → groupes du Synology ==
- Réglage « Profils → groupes » : le profil choisi dans le formulaire d'inscription place le compte
  dans le ou les groupes correspondants (en plus du groupe principal). Par défaut :
    sio1 → etudiants-sio1, sio2 → etudiants-sio2, ciel → etudiants-ciel, formateur → formateurs,
    personnel → personnel, partenaire → partenaires, autre → inscrits.
- Les groupes absents du serveur LDAP sont créés automatiquement (posixGroup, gidNumber suivant,
  mappage Samba si le domaine existe) ; case à décocher pour désactiver.
- Bouton « Créer les groupes manquants » : crée d'avance tous les groupes de la table, pour leur
  donner leurs droits dans DSM avant les premières inscriptions.
- « Tester l'écriture » indique, pour chaque profil, si son groupe existe.
Associez ensuite les groupes aux rôles WordPress si besoin (ex. formateurs → editor).

== 1.4.1 ==
- Identifiant généré par le thème INFRAMCIE 2.23.30 (premier prénom . nom de famille) : s'il est déjà
  pris (site, annuaire ou nom réservé), l'extension prend le suivant libre : jean.martin2, jean.martin3…

== 1.5.0 – Adresse e-mail déjà utilisée par un compte du site ==
- Si l'adresse saisie à l'inscription appartient à un compte WordPress local (ex. : l'administrateur),
  l'inscription n'est plus refusée : un e-mail de confirmation est envoyé à cette adresse. Le clic
  sur le lien (valable 24 h) crée le compte sur le serveur LDAP du Synology et le relie au compte
  existant, qui garde son rôle. Sans clic, rien n'est créé : personne ne peut s'approprier l'adresse
  d'un autre. Seules les empreintes du mot de passe sont gardées 24 h, jamais le mot de passe.
- Adresse déjà reliée à un compte de l'annuaire : message invitant à se connecter ou à utiliser
  « Mot de passe oublié ».

== 1.6.0 – Synchronisation WordPress ↔ serveur LDAP du Synology ==
Réglages > Annuaire LDAP > « Synchronisation WordPress ↔ annuaire » (tout est activé par défaut).

Synology → WordPress
- Chaque groupe LDAP devient un rôle WordPress « Groupe : nom » (sauf les groupes exclus :
  administrators, users). Les membres du groupe reçoivent ce rôle en plus de leur rôle principal.
- « Synchroniser maintenant » (et automatiquement chaque heure) : crée les rôles, importe les comptes
  du Synology absents de WordPress, met à jour noms, e-mails et groupes des comptes reliés.
  Les comptes absents de l'annuaire sont signalés, jamais supprimés automatiquement.

WordPress → Synology (comptes reliés à l'annuaire)
- Modification du prénom, du nom, du nom affiché ou de l'e-mail : mise à jour dans l'annuaire.
- Mot de passe changé dans la fiche du compte : règles de l'annuaire, puis écriture sur le Synology.
- Fiche du compte : section « Groupes de l'annuaire » à cocher → appartenance aux groupes LDAP.
- Rôle « Groupe : … » choisi dans la liste des rôles → ajout au groupe LDAP correspondant.
- Suppression du compte : retrait des groupes et suppression de l'entrée dans l'annuaire.
- Comptes > Ajouter : case « Créer aussi ce compte sur le serveur LDAP du Synology » (identifiant en
  minuscules, même mot de passe) ; le rôle « Groupe : … » choisi place le compte dans le groupe.
- Le compte d'administration LDAP (Bind DN) n'est jamais modifié ni supprimé ; les comptes locaux
  non reliés ne sont pas concernés. Les erreurs de l'annuaire s'affichent en haut de l'administration.

== 1.28.0 – Toutes les applications pour tous, à la connexion ==
- À chaque connexion d'un compte relié à l'annuaire, toutes les applications Synology lui sont ouvertes
  (réglage « Toutes les applications pour tous les comptes », activé par défaut ; une vérification au plus
  toutes les 10 minutes par compte). L'inscription et le passage de chaque nuit font de même.
- Aucun droit n'est modifié dans leur fonctionnement : seules les cases sont cochées par défaut.
- Retrait à la demande : la personne ouvre un ticket ; l'administrateur décoche l'application dans
  Comptes et applications > fiche du compte > « Enregistrer les accès ». L'application est retenue comme
  retirée (option mciel_apps_exclues) et n'est plus redonnée automatiquement ; la recocher la rouvre.
- Installation : Extensions > Ajouter > Téléverser > mcie-ldap-1.28.0.zip > Remplacer l'actuelle ;
  côté Synology, chaque groupe d'application sur « Autoriser » (Panneau de configuration > Privilèges
  des applications).

== 1.29.0 ==
- Connexion avec l'adresse e-mail : pour un compte relié à l'annuaire, l'adresse e-mail du compte fonctionne désormais comme identifiant (avant, seul l'identifiant fonctionnait). Les comptes WordPress locaux non reliés (administrateur) gardent la connexion locale.

== 1.34.0 – Nouveaux inscrits et abonnés, rôles à la création ==
- Utilisateurs et applications : onglet « Nouveaux inscrits et abonnés » (7 jours, 30 jours, 3 mois, 12 mois) : inscriptions, abonnements payants, abonnés à la newsletter.
- Créer un compte : liste unique de rôles (Utilisateur, N1 Technicien, N2 Administrateur Utilisateurs et applications, N3 Système et réseau Synology, N3 Administrateur WordPress, Administrateur du site, Administrateur Synology) ; groupes support-n3-systeme / support-n3-wordpress créés si besoin.
- Groupe admins-wordpress renommé support-n3-wordpress sur le Synology (membres conservés).

== 1.34.1 ==
- Liste des comptes : la date d'expiration s'affiche avec l'année (« Expire le 31/08/2027 »).
1.34.2 : filtres mciel_signup_groups (groupes donnés à l'inscription) et mciel_membership_refus (contrôle des ajouts aux groupes, ex. scolarité réservée à la direction).

== Changelog ==


= 1.41.0 =
* Entreprise des comptes (attribut o de l'annuaire ; ou = établissement), groupes « entreprises », « entreprise-<nom> », « ecoles » et « etab-<établissement> » créés et tenus à jour ; champ Entreprise (fiche du compte, Nouveau compte, Créer plusieurs comptes, profil) ; comptes d'envoi contact, newsletter, noreply (permanents, connexion refusée, aucun droit ni application, boîte « envoi seul », noreply sans réception) ; serge.martins rattaché à Martins CIE ; pack Systèmes et réseaux avec Packet Tracer.

= 1.40.0 =
* Boîte mail automatique : chaque nouveau compte (inscription sur le site, Nouveau compte, Créer plusieurs comptes, première connexion d'un compte de l'annuaire, wp-admin › Utilisateurs) reçoit sa boîte prenom.nom@inframcie.fr sur MCIE Mail Server, liée au compte, avec le mot de passe du compte (annuaire = site = applications = messagerie). L'adresse est écrite dans l'attribut mail2 de l'annuaire ; une boîte existante libre à cette adresse est liée et activée. La personne reçoit un e-mail « Votre adresse … est prête » à son adresse d'inscription. Si le serveur de messagerie ne répond pas, nouvel essai chaque heure pendant 7 jours. Désactivation : option mciel_boite_auto = 0 ; domaine : filtre mciel_boite_auto_domaine. Nécessite MCIE Webmail actif avec le domaine inframcie.fr.

= 1.39.3 =
* Le compte contact@inframcie.fr n'expire jamais : pas de fin d'essai, pas de date d'expiration, jamais désactivé par la vérification horaire. Toute date existante est retirée du site et de l'annuaire du Synology (shadowExpire) à la connexion, dans l'heure, ou à la prochaine visite de l'administration. Dans Comptes et applications, une date d'expiration ou « Expirer maintenant » est refusée pour ce compte ; « Sans expiration » reste possible. Liste modifiable par le filtre mciel_comptes_permanents (par défaut : celle du thème INFRAMCIE 2.91.9, filtre mcie_abo_illimites_mails). Les comptes illimités du thème (serge.martins) sont traités de la même façon.

= 1.39.2 =
* Comptes et applications : « prévenir la personne par e-mail de la nouvelle date » est coché par défaut sur tous les comptes (fiche d'un compte › Expiration du compte, et onglet Expirations pour les comptes cochés). L'adresse utilisée est affichée ; sans adresse dans l'annuaire, l'e-mail part à l'adresse du compte WordPress. Message plus clair avec la nouvelle date en toutes lettres.

= 1.39.1 =
* Règle ESUP supprimée : plus de durée « ESUP 24 mois » par défaut (les lignes ESUP enregistrées dans les règles de validité sont ignorées), bouton « École ESUP Paris pour tous » retiré, affectations ESUP en attente abandonnées. ESUP et ses membres ont l'essai de 15 jours comme tout nouveau compte.
* Options Bachelor : profils bssr, bcyber, bdev, bweb, bia → groupes LDAP etudiants-bachelor et etudiants-bachelor-<option> (réglage par défaut), groupes de promotion bachelor-ssr, bachelor-cyber, bachelor-dev, bachelor-web, bachelor-ia sur le NAS.

= 1.39.0 =
* Connexion unique (SSO) aux applications Synology : inframcie.fr devient fournisseur d'identité OpenID Connect pour DSM (découverte /.well-known/openid-configuration, autorisation, jeton signé RS256, userinfo, JWKS, PKCE). Quand une application Synology s'ouvre, DSM obtient l'identifiant LDAP du compte connecté au site : aucun mot de passe transmis ni enregistré, fonctionne aussi pour les administrateurs et après expiration de la session DSM. Réglages : Comptes et applications › onglet Serveurs LDAP › « Connexion unique (SSO) », avec les valeurs à recopier dans DSM (Client SSO › OpenID Connect).

