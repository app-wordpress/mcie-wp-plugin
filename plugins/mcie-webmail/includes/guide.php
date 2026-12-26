<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Fichiers de configuration Postfix / Dovecot / DNS générés à partir des réglages du plugin */
function mwm_guide() {
	$o   = mwm_opt();
	$p   = preg_replace( '/[^A-Za-z0-9_]/', '', $o['db_prefix'] );
	$db  = $o['db_name']; $host = $o['hostname'] ?: ( $o['imap_host'] && 'localhost' !== $o['imap_host'] ? $o['imap_host'] : 'mail.exemple.fr' );
	$dom = $o['default_domain'] ?: 'exemple.fr';
	$home = rtrim( $o['vmail_home'], '/' ); $uid = (int) $o['vmail_uid'];
	$sep = $o['master_sep'] ?: '*'; $mu = $o['master_user'] ?: 'webmail';
	$ldap = array( 'uri' => 'ldaps://ldap.exemple.fr', 'base' => 'dc=exemple,dc=fr', 'users' => 'cn=users,dc=exemple,dc=fr' );
	if ( function_exists( 'mciel_opt' ) ) {
		$sch = 'starttls' === mciel_opt( 'chiffrement' ) ? 'ldap' : ( 'aucun' === mciel_opt( 'chiffrement' ) ? 'ldap' : 'ldaps' );
		$ldap = array( 'uri' => $sch . '://' . mciel_opt( 'hote' ) . ':' . mciel_opt( 'port' ), 'base' => strtolower( function_exists( 'mciel_base' ) ? mciel_base() : (string) mciel_opt( 'base_dn' ) ), 'users' => strtolower( (string) mciel_opt( 'users_dn' ) ) );
	}
	$g = array();

	$g[] = array( 'id' => 'sql', 'titre' => '1. Base de données MariaDB', 'fichier' => 'mysql -u root -p',
		'note' => 'Crée la base et deux comptes : « mailadmin » (écriture, utilisé par ce plugin) et « mailread » (lecture seule, utilisé par Postfix et Dovecot). Remplacez les mots de passe.',
		'code' => "CREATE DATABASE `$db` CHARACTER SET utf8mb4;\nCREATE USER 'mailadmin'@'%' IDENTIFIED BY 'CHANGER_MOT_DE_PASSE_ADMIN';\nGRANT ALL PRIVILEGES ON `$db`.* TO 'mailadmin'@'%';\nCREATE USER 'mailread'@'127.0.0.1' IDENTIFIED BY 'CHANGER_MOT_DE_PASSE_LECTURE';\nGRANT SELECT ON `$db`.* TO 'mailread'@'127.0.0.1';\nFLUSH PRIVILEGES;\n-- Les tables se créent ensuite depuis le plugin (onglet Assistant serveur › Créer les tables)." );

	$g[] = array( 'id' => 'vmail', 'titre' => '2. Utilisateur et dossier des messages', 'fichier' => 'shell (root)',
		'note' => 'Tous les messages sont stockés sous un seul utilisateur système (vmail). Le dossier doit être sauvegardé.',
		'code' => "groupadd -g $uid vmail\nuseradd -g vmail -u $uid -d $home -s /usr/sbin/nologin vmail\nmkdir -p $home && chown -R vmail:vmail $home && chmod 770 $home" );

	$my = function ( $query ) use ( $db ) { return "user = mailread\npassword = CHANGER_MOT_DE_PASSE_LECTURE\nhosts = 127.0.0.1\ndbname = $db\nquery = $query\n"; };
	$g[] = array( 'id' => 'pf-maps', 'titre' => '3. Postfix — tables de correspondance', 'fichier' => '/etc/postfix/mysql-*.cf (droits 0640, groupe postfix)',
		'note' => 'Quatre fichiers. Un alias « @domaine » est une adresse fourre-tout ; les boîtes réelles sont prioritaires grâce à la requête UNION. Une boîte ou un domaine désactivé cesse immédiatement de recevoir du courrier.',
		'code' => "# --- /etc/postfix/mysql-virtual-domains.cf\n" . $my( "SELECT 1 FROM {$p}domains WHERE name='%s' AND active=1" )
			. "\n# --- /etc/postfix/mysql-virtual-mailbox-maps.cf\n" . $my( "SELECT 1 FROM {$p}users u JOIN {$p}domains d ON d.id=u.domain_id WHERE u.email='%s' AND u.active=1 AND d.active=1" )
			. "\n# --- /etc/postfix/mysql-virtual-alias-maps.cf\n" . $my( "SELECT u.email FROM {$p}users u JOIN {$p}domains d ON d.id=u.domain_id WHERE u.email='%s' AND u.active=1 AND d.active=1 UNION SELECT a.destination FROM {$p}aliases a JOIN {$p}domains d ON d.id=a.domain_id WHERE a.source='%s' AND a.active=1 AND d.active=1" )
			. "\n# --- /etc/postfix/mysql-sender-login-maps.cf\n" . $my( "SELECT email FROM {$p}users WHERE email='%s' AND active=1" ) );

	$g[] = array( 'id' => 'pf-main', 'titre' => '4. Postfix — main.cf et master.cf', 'fichier' => '/etc/postfix/main.cf (ajouts) et master.cf',
		'note' => 'Les messages sont remis à Dovecot (LMTP) ; l\'authentification SMTP passe par Dovecot. Le certificat doit correspondre à « ' . $host . ' ». Contrôlez avec « postconf -n » puis « systemctl reload postfix ».',
		'code' => "# --- main.cf\nmyhostname = $host\nvirtual_mailbox_domains = mysql:/etc/postfix/mysql-virtual-domains.cf\nvirtual_mailbox_maps = mysql:/etc/postfix/mysql-virtual-mailbox-maps.cf\nvirtual_alias_maps = mysql:/etc/postfix/mysql-virtual-alias-maps.cf\nvirtual_transport = lmtp:unix:private/dovecot-lmtp\nsmtpd_sender_login_maps = mysql:/etc/postfix/mysql-sender-login-maps.cf\nsmtpd_sasl_type = dovecot\nsmtpd_sasl_path = private/auth\nsmtpd_sasl_auth_enable = yes\nsmtpd_tls_cert_file = /etc/letsencrypt/live/$host/fullchain.pem\nsmtpd_tls_key_file = /etc/letsencrypt/live/$host/privkey.pem\nsmtpd_tls_security_level = may\nsmtp_tls_security_level = may\nsmtpd_relay_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination\nsmtpd_recipient_restrictions = permit_sasl_authenticated, permit_mynetworks, reject_unauth_destination, reject_unlisted_recipient\n\n# --- master.cf (port 587 : soumission authentifiée et chiffrée)\nsubmission inet n - y - - smtpd\n  -o syslog_name=postfix/submission\n  -o smtpd_tls_security_level=encrypt\n  -o smtpd_sasl_auth_enable=yes\n  -o smtpd_tls_auth_only=yes\n  -o smtpd_client_restrictions=permit_sasl_authenticated,reject\n  -o smtpd_sender_restrictions=reject_sender_login_mismatch\n  -o smtpd_recipient_restrictions=permit_sasl_authenticated,reject" );

	$g[] = array( 'id' => 'dv-sql', 'titre' => '5. Dovecot — accès SQL', 'fichier' => '/etc/dovecot/dovecot-sql.conf.ext',
		'note' => 'Authentifie les boîtes à mot de passe propre et fournit le dossier, l\'identifiant système et le quota de chaque boîte. Une boîte désactivée n\'est plus retrouvée : la connexion IMAP échoue, même pour une boîte LDAP.',
		'code' => "driver = mysql\nconnect = host=127.0.0.1 dbname=$db user=mailread password=CHANGER_MOT_DE_PASSE_LECTURE\ndefault_pass_scheme = SHA512-CRYPT\npassword_query = SELECT email AS user, password FROM {$p}users WHERE email='%u' AND active=1 AND auth='local'\nuser_query = SELECT '$home/%d/%n' AS home, $uid AS uid, $uid AS gid, CONCAT('*:storage=', quota_mb, 'M') AS quota_rule FROM {$p}users WHERE email='%u' AND active=1\niterate_query = SELECT email AS user FROM {$p}users WHERE active=1" );

	$g[] = array( 'id' => 'dv-ldap', 'titre' => '6. Dovecot — authentification par l\'annuaire LDAP Synology', 'fichier' => '/etc/dovecot/dovecot-ldap.conf.ext',
		'note' => 'Les boîtes « LDAP » se connectent avec le mot de passe du compte Synology : la correspondance se fait sur l\'attribut « ' . $o['ldap_mail_attr'] . ' », que ce plugin renseigne dans l\'annuaire à la création de la boîte. Le DN et le mot de passe de liaison sont ceux d\'un compte de service en lecture.',
		'code' => "uris = {$ldap['uri']}\ndn = uid=svc-mail,{$ldap['users']}\ndnpass = CHANGER_MOT_DE_PASSE_SERVICE\nauth_bind = yes\nauth_bind_userdn =\nbase = {$ldap['users']}\nscope = onelevel\nldap_version = 3\nuser_attrs = =home=$home/%Ld/%Ln\nuser_filter = (&(objectClass=posixAccount)({$o['ldap_mail_attr']}=%u))\npass_filter = (&(objectClass=posixAccount)({$o['ldap_mail_attr']}=%u))\ntls_ca_cert_file = /etc/ssl/certs/ca-certificates.crt" );

	$g[] = array( 'id' => 'dv-auth', 'titre' => '7. Dovecot — 10-auth.conf, 10-master.conf et connexion unique', 'fichier' => '/etc/dovecot/conf.d/10-auth.conf et 10-master.conf',
		'note' => 'L\'« utilisateur maître » permet au webmail d\'ouvrir la boîte de l\'utilisateur connecté au site sans connaître son mot de passe (connexion unique). Générez le mot de passe maître avec « doveadm pw -s SHA512-CRYPT » et saisissez le même, en clair, dans l\'onglet Réglages. Sans cela, le webmail demande le mot de passe de la boîte à chaque session.',
		'code' => "# --- 10-auth.conf\nauth_mechanisms = plain login\ndisable_plaintext_auth = yes\nauth_master_user_separator = $sep\n\npassdb {\n  driver = passwd-file\n  args = /etc/dovecot/master-users\n  master = yes\n  pass = yes\n}\npassdb {\n  driver = sql\n  args = /etc/dovecot/dovecot-sql.conf.ext\n}\npassdb {\n  driver = ldap\n  args = /etc/dovecot/dovecot-ldap.conf.ext\n}\nuserdb {\n  driver = sql\n  args = /etc/dovecot/dovecot-sql.conf.ext\n}\n\n# --- /etc/dovecot/master-users (une ligne ; hachage obtenu par doveadm pw)\n$mu:{SHA512-CRYPT}\$6\$REMPLACER_PAR_LE_HACHAGE\n\n# --- 10-master.conf (liaison avec Postfix)\nservice lmtp {\n  unix_listener /var/spool/postfix/private/dovecot-lmtp {\n    mode = 0600\n    user = postfix\n    group = postfix\n  }\n}\nservice auth {\n  unix_listener /var/spool/postfix/private/auth {\n    mode = 0660\n    user = postfix\n    group = postfix\n  }\n}\n\n# --- 10-mail.conf et 90-quota.conf\nmail_location = maildir:~/Maildir\nmail_plugins = \$mail_plugins quota\nprotocol imap { mail_plugins = \$mail_plugins imap_quota }\nplugin { quota = maildir:User quota }\nnamespace inbox {\n  inbox = yes\n  mailbox Drafts { special_use = \\Drafts auto = subscribe }\n  mailbox Sent { special_use = \\Sent auto = subscribe }\n  mailbox Trash { special_use = \\Trash auto = subscribe }\n  mailbox Junk { special_use = \\Junk auto = subscribe }\n  mailbox Archive { special_use = \\Archive auto = create }\n}" );

	$g[] = array( 'id' => 'dns', 'titre' => '8. Enregistrements DNS à publier', 'fichier' => 'Zone DNS de ' . $dom,
		'note' => 'Sans ces enregistrements, le courrier sort en indésirables ou n\'arrive pas. La clé DKIM s\'obtient avec OpenDKIM ou Rspamd (hors périmètre de ce plugin). Demandez aussi à l\'hébergeur le DNS inverse (PTR) de l\'adresse publique.',
		'code' => "$dom.            MX  10 $host.\n$host.   A   ADRESSE_IP_PUBLIQUE\n$dom.            TXT \"v=spf1 mx -all\"\n_dmarc.$dom.     TXT \"v=DMARC1; p=none; rua=mailto:dmarc@$dom\"\ndefault._domainkey.$dom. TXT \"v=DKIM1; k=rsa; p=CLE_PUBLIQUE\"\n_autodiscover._tcp.$dom. SRV 0 1 443 $host.\n; Ports à ouvrir : 25 (réception), 587 (envoi authentifié), 993 (IMAP chiffré)." );

	$g[] = array( 'id' => 'webmail', 'titre' => '9. Réglages à saisir dans ce plugin', 'fichier' => 'Onglet Réglages',
		'note' => 'Puis testez chaque connexion avec les boutons de test.',
		'code' => "Base de données : hôte (IP du serveur MariaDB), base « $db », utilisateur « mailadmin », préfixe « $p »\nIMAP : $host, port 993, SSL/TLS\nSMTP : $host, port 587, STARTTLS, authentification activée\nConnexion unique : utilisateur « $mu », séparateur « $sep », mot de passe maître en clair\nLDAP : écriture de « {$o['ldap_mail_attr']} » activée (compte d'administration LDAP défini dans l'extension MCIE LDAP)" );

	/* ---- Dovecot 2.4 (Debian 13) : remplace les étapes 2.3, conservées en variante à la fin ---- */
	$legacy = array(); $keep = array();
	foreach ( $g as $sec ) { if ( 0 === strpos( $sec['id'], 'dv-' ) ) { $sec['id'] .= '-23'; $sec['titre'] = 'Variante Dovecot 2.3 (Debian 12) — ' . preg_replace( '/^\d+\.\s*/', '', $sec['titre'] ); $legacy[] = $sec; } else { $keep[] = $sec; } }
	$conf = "# --- /etc/dovecot/dovecot.conf (remplace le fichier d'origine ; sauvegardez-le d'abord : cp dovecot.conf dovecot.conf.orig)\n"
		. "dovecot_config_version = 2.4.0\ndovecot_storage_version = 2.4.0\n\n"
		. "protocols = imap lmtp\nauth_mechanisms = plain login\nauth_username_format = %{user | lower}\n\n"
		. "ssl = required\nssl_server_cert_file = /etc/letsencrypt/live/$host/fullchain.pem\nssl_server_key_file = /etc/letsencrypt/live/$host/privkey.pem\n\n"
		. "mail_driver = maildir\nmail_path = ~/Maildir\nmailbox_list_index = yes\n\n"
		. "mail_plugins {\n  quota = yes\n}\nprotocol imap {\n  mail_plugins {\n    imap_quota = yes\n  }\n}\n"
		. "quota_storage_size = 0\nquota \"User quota\" {\n}\n\n"
		. "namespace inbox {\n  inbox = yes\n  mailbox Drafts {\n    special_use = \\Drafts\n    auto = subscribe\n  }\n  mailbox Sent {\n    special_use = \\Sent\n    auto = subscribe\n  }\n  mailbox Trash {\n    special_use = \\Trash\n    auto = subscribe\n  }\n  mailbox Junk {\n    special_use = \\Junk\n    auto = subscribe\n  }\n  mailbox Archive {\n    special_use = \\Archive\n    auto = create\n  }\n}\n\n"
		. "# --- Base de données (lecture seule)\nsql_driver = mysql\nmysql 127.0.0.1 {\n  user = mailread\n  password = CHANGER_MOT_DE_PASSE_LECTURE\n  dbname = $db\n}\n\n"
		. "# --- Annuaire LDAP (connexion de service en lecture)\nldap_uris = {$ldap['uri']}\nldap_auth_dn = uid=svc-mail,{$ldap['users']}\nldap_auth_dn_password = CHANGER_MOT_DE_PASSE_SERVICE\nldap_base = {$ldap['users']}\n\n"
		. "# --- Authentification : 1) utilisateur maître (connexion unique du webmail) 2) mot de passe propre (SQL) 3) mot de passe LDAP\nauth_master_user_separator = $sep\npassdb_default_password_scheme = SHA512-CRYPT\n\n"
		. "passdb passwd-file maitre {\n  master = yes\n  passwd_file_path = /etc/dovecot/master-users\n  result_success = continue\n}\n"
		. "passdb sql propre {\n  query = SELECT u.localpart AS username, d.name AS domain, u.password AS password FROM {$p}users u JOIN {$p}domains d ON d.id = u.domain_id WHERE u.email = '%{user}' AND u.active = 1 AND d.active = 1 AND u.auth = 'local'\n}\n"
		. "passdb ldap annuaire {\n  bind = yes\n  filter = (&(objectClass=posixAccount)({$o['ldap_mail_attr']}=%{user}))\n}\n\n"
		. "# --- Boîtes : dossier, utilisateur système et quota. Une boîte ou un domaine désactivé n'est plus trouvé : connexion et remise refusées.\n"
		. "userdb sql boites {\n  query = SELECT CONCAT('$home/', d.name, '/', u.localpart) AS home, $uid AS uid, $uid AS gid, CONCAT(u.quota_mb, 'M') AS quota_storage_size FROM {$p}users u JOIN {$p}domains d ON d.id = u.domain_id WHERE u.email = '%{user}' AND u.active = 1 AND d.active = 1\n  iterate_query = SELECT u.localpart AS username, d.name AS domain FROM {$p}users u JOIN {$p}domains d ON d.id = u.domain_id WHERE u.active = 1\n}\n\n"
		. "# --- Liaison avec Postfix (LMTP pour la remise, SASL pour l'authentification SMTP)\nservice lmtp {\n  unix_listener /var/spool/postfix/private/dovecot-lmtp {\n    mode = 0600\n    user = postfix\n    group = postfix\n  }\n}\nservice auth {\n  unix_listener /var/spool/postfix/private/auth {\n    mode = 0660\n    user = postfix\n    group = postfix\n  }\n}\n";
	$keep[] = array( 'id' => 'dv24', 'titre' => 'Dovecot 2.4 (Debian 13) — dovecot.conf complet', 'fichier' => '/etc/dovecot/dovecot.conf',
		'note' => 'Un seul fichier, sans les anciens dossiers conf.d (retirez ou commentez « !include conf.d/*.conf » s\'il subsiste). Contrôlez avec « doveconf -n », puis « systemctl restart dovecot ». Une boîte LDAP se connecte avec le mot de passe du compte Synology ; la correspondance se fait sur l\'attribut « ' . $o['ldap_mail_attr'] . ' » que ce plugin écrit dans l\'annuaire. Sur Dovecot 2.3, utilisez la variante de fin de page.',
		'code' => $conf );
	$keep[] = array( 'id' => 'dv24-master', 'titre' => 'Dovecot 2.4 — mot de passe de l\'utilisateur maître', 'fichier' => '/etc/dovecot/master-users (droits 0640, groupe dovecot)',
		'note' => 'Le webmail ouvre la boîte de l\'utilisateur connecté au site avec « adresse' . $sep . $mu . ' » et ce mot de passe maître (connexion unique). Générez le hachage avec « doveadm pw -s SHA512-CRYPT », collez-le ici, et saisissez le mot de passe en clair dans l\'onglet Réglages du plugin. Ne réutilisez jamais un mot de passe existant.',
		'code' => "$mu:{SHA512-CRYPT}\$6\$REMPLACER_PAR_LE_HACHAGE" );
	$g = array_merge( $keep, $legacy );
	$n = 0; $webmail_idx = null;
	foreach ( $g as $k => $sec ) { $n++; $g[ $k ]['titre'] = ( 0 === strpos( $sec['id'], 'dv' ) && false !== strpos( $sec['id'], '-23' ) ) ? $sec['titre'] : $n . '. ' . preg_replace( '/^\d+\.\s*/', '', $sec['titre'] ); }

	return array(
		'sections' => $g,
		'avertissement' => 'Modèles pour Dovecot 2.4 (Debian 13), établis d\'après la documentation officielle de Dovecot ; la version 2.3 (Debian 12) est fournie en variante à la fin de la liste. Les paramètres de Dovecot 2.4 évoluent entre ses versions : vérifiez toujours avec « doveconf -n » et « postconf -n » avant de recharger, et consultez les journaux (« journalctl -u dovecot »). Ces fichiers n\'ont pas été testés sur votre serveur.',
	);
}
