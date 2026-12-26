<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Connexion mysqli à la base de messagerie (distincte de celle de WordPress). Retourne mysqli ou WP_Error. */
function mwm_db() {
	static $c = null;
	if ( null !== $c ) { return $c; }
	if ( ! class_exists( 'mysqli' ) ) { return $c = new WP_Error( 'mwm_db', 'L\'extension PHP mysqli est absente.' ); }
	$o = mwm_opt();
	mysqli_report( MYSQLI_REPORT_OFF );
	$m = @new mysqli( $o['db_host'], $o['db_user'], $o['db_pass'], $o['db_name'], (int) $o['db_port'] ); // phpcs:ignore
	if ( $m->connect_errno ) { return $c = new WP_Error( 'mwm_db', 'Connexion à la base de messagerie impossible : ' . $m->connect_error ); }
	$m->set_charset( 'utf8mb4' );
	return $c = $m;
}
function mwm_t( $name ) { return '`' . preg_replace( '/[^A-Za-z0-9_]/', '', (string) mwm_opt( 'db_prefix' ) ) . $name . '`'; }

/** Requête préparée. $types : chaîne bind_param. SELECT → tableau de lignes ; sinon nombre de lignes touchées. */
function mwm_q( $sql, $types = '', $params = array() ) {
	$db = mwm_db();
	if ( is_wp_error( $db ) ) { return $db; }
	$st = $db->prepare( $sql );
	if ( ! $st ) { return new WP_Error( 'mwm_sql', 'Requête refusée : ' . $db->error ); }
	if ( $params ) { $st->bind_param( $types, ...$params ); }
	if ( ! $st->execute() ) { $e = $st->error; $st->close(); return new WP_Error( 'mwm_sql', 'Erreur SQL : ' . $e ); }
	$res = $st->get_result();
	if ( $res ) { $rows = $res->fetch_all( MYSQLI_ASSOC ); $st->close(); return $rows; }
	$n = $st->affected_rows; $id = $st->insert_id; $st->close();
	return array( 'affected' => $n, 'id' => $id );
}

function mwm_schema_sql() {
	$d = mwm_t( 'domains' ); $u = mwm_t( 'users' ); $a = mwm_t( 'aliases' ); $cu = trim( $u, '`' ); $ca = trim( $a, '`' );
	return array(
		"CREATE TABLE IF NOT EXISTS $d (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
		"CREATE TABLE IF NOT EXISTS $u (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, domain_id INT UNSIGNED NOT NULL, localpart VARCHAR(64) NOT NULL, email VARCHAR(255) NOT NULL, name VARCHAR(190) NOT NULL DEFAULT '', wp_user_id BIGINT UNSIGNED NULL, ldap_uid VARCHAR(190) NOT NULL DEFAULT '', auth ENUM('ldap','local') NOT NULL DEFAULT 'ldap', password VARCHAR(255) NULL, quota_mb INT UNSIGNED NOT NULL DEFAULT 1024, active TINYINT(1) NOT NULL DEFAULT 1, created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated DATETIME NULL, UNIQUE KEY email (email), KEY wp (wp_user_id), KEY dom (domain_id), CONSTRAINT {$cu}_dom FOREIGN KEY (domain_id) REFERENCES $d (id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
		"CREATE TABLE IF NOT EXISTS $a (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, domain_id INT UNSIGNED NOT NULL, source VARCHAR(255) NOT NULL, destination TEXT NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY source (source), KEY dom (domain_id), CONSTRAINT {$ca}_dom FOREIGN KEY (domain_id) REFERENCES $d (id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
	);
}
function mwm_install_schema() {
	$db = mwm_db();
	if ( is_wp_error( $db ) ) { return $db; }
	foreach ( mwm_schema_sql() as $q ) { if ( ! $db->query( $q ) ) { return new WP_Error( 'mwm_sql', 'Création des tables : ' . $db->error ); } }
	mwm_log( 'schéma', 'Tables de messagerie créées ou vérifiées' );
	return true;
}
function mwm_schema_ok() {
	$r = mwm_q( 'SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (?,?,?)', 'sss', array( trim( mwm_t( 'domains' ), '`' ), trim( mwm_t( 'users' ), '`' ), trim( mwm_t( 'aliases' ), '`' ) ) );
	return ! is_wp_error( $r ) && 3 === (int) $r[0]['n'];
}

/* ---------------------------- Validation ---------------------------- */
function mwm_valid_domain( $d ) { return (bool) preg_match( '/^(?=.{3,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $d ); }
function mwm_valid_local( $l ) { return (bool) preg_match( '/^[a-z0-9]([a-z0-9._+-]{0,62}[a-z0-9])?$/', $l ) && false === strpos( $l, '..' ); }

/* ----------------------------- Domaines ----------------------------- */
function mwm_domains() {
	return mwm_q( 'SELECT d.*, (SELECT COUNT(*) FROM ' . mwm_t( 'users' ) . ' u WHERE u.domain_id = d.id) AS boites, (SELECT COUNT(*) FROM ' . mwm_t( 'aliases' ) . ' a WHERE a.domain_id = d.id) AS alias FROM ' . mwm_t( 'domains' ) . ' d ORDER BY d.name' );
}
function mwm_domain_by( $name ) {
	$r = mwm_q( 'SELECT * FROM ' . mwm_t( 'domains' ) . ' WHERE name = ?', 's', array( strtolower( $name ) ) );
	return ( is_wp_error( $r ) || ! $r ) ? null : $r[0];
}
function mwm_domain_add( $name ) {
	$name = strtolower( trim( $name ) );
	if ( ! mwm_valid_domain( $name ) ) { return new WP_Error( 'mwm', 'Nom de domaine invalide.' ); }
	if ( mwm_domain_by( $name ) ) { return new WP_Error( 'mwm', 'Ce domaine existe déjà.' ); }
	$r = mwm_q( 'INSERT INTO ' . mwm_t( 'domains' ) . ' (name) VALUES (?)', 's', array( $name ) );
	if ( ! is_wp_error( $r ) ) { mwm_log( 'domaine créé', $name ); }
	return is_wp_error( $r ) ? $r : (int) $r['id'];
}
function mwm_domain_set_active( $id, $on ) {
	$r = mwm_q( 'UPDATE ' . mwm_t( 'domains' ) . ' SET active = ? WHERE id = ?', 'ii', array( $on ? 1 : 0, (int) $id ) );
	if ( ! is_wp_error( $r ) ) { mwm_log( $on ? 'domaine activé' : 'domaine désactivé', '#' . $id ); }
	return $r;
}
function mwm_domain_delete( $id ) {
	$n = mwm_q( 'SELECT COUNT(*) AS n FROM ' . mwm_t( 'users' ) . ' WHERE domain_id = ?', 'i', array( (int) $id ) );
	if ( is_wp_error( $n ) ) { return $n; }
	if ( (int) $n[0]['n'] > 0 ) { return new WP_Error( 'mwm', 'Supprimez d\'abord les boîtes de ce domaine.' ); }
	$r = mwm_q( 'DELETE FROM ' . mwm_t( 'domains' ) . ' WHERE id = ?', 'i', array( (int) $id ) );
	if ( ! is_wp_error( $r ) ) { mwm_log( 'domaine supprimé', '#' . $id ); }
	return $r;
}

/* ------------------------------ Boîtes ------------------------------ */
function mwm_hash_password( $pw ) {
	$salt = substr( strtr( base64_encode( random_bytes( 12 ) ), '+', '.' ), 0, 16 );
	return '{SHA512-CRYPT}' . crypt( $pw, '$6$rounds=5000$' . $salt . '$' );
}
function mwm_users( $search = '', $domain_id = 0, $limit = 50, $offset = 0 ) {
	$w = array( '1=1' ); $t = ''; $p = array();
	if ( '' !== $search ) { $w[] = '(u.email LIKE ? OR u.name LIKE ? OR u.ldap_uid LIKE ?)'; $t .= 'sss'; $l = '%' . $search . '%'; array_push( $p, $l, $l, $l ); }
	if ( $domain_id ) { $w[] = 'u.domain_id = ?'; $t .= 'i'; $p[] = (int) $domain_id; }
	$where = implode( ' AND ', $w );
	$rows  = mwm_q( 'SELECT u.id,u.domain_id,u.localpart,u.email,u.name,u.wp_user_id,u.ldap_uid,u.auth,u.quota_mb,u.active,u.created,u.updated,(u.password IS NOT NULL AND u.password<>\'\') AS has_pw FROM ' . mwm_t( 'users' ) . ' u WHERE ' . $where . ' ORDER BY u.email LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $t, $p );
	if ( is_wp_error( $rows ) ) { return $rows; }
	$tot = mwm_q( 'SELECT COUNT(*) AS n FROM ' . mwm_t( 'users' ) . ' u WHERE ' . $where, $t, $p );
	foreach ( $rows as &$r ) {
		$r['wp_label'] = '';
		if ( $r['wp_user_id'] ) { $wu = get_userdata( (int) $r['wp_user_id'] ); $r['wp_label'] = $wu ? $wu->display_name . ' (' . $wu->user_login . ')' : '⚠ compte WordPress supprimé'; }
		$r['id'] = (int) $r['id']; $r['active'] = (int) $r['active']; $r['quota_mb'] = (int) $r['quota_mb']; $r['has_pw'] = (int) $r['has_pw'];
	}
	return array( 'rows' => $rows, 'total' => is_wp_error( $tot ) ? count( $rows ) : (int) $tot[0]['n'] );
}
function mwm_user_get( $id ) {
	$r = mwm_q( 'SELECT * FROM ' . mwm_t( 'users' ) . ' WHERE id = ?', 'i', array( (int) $id ) );
	return ( is_wp_error( $r ) || ! $r ) ? null : $r[0];
}
function mwm_user_by_email( $email ) {
	$r = mwm_q( 'SELECT * FROM ' . mwm_t( 'users' ) . ' WHERE email = ?', 's', array( strtolower( $email ) ) );
	return ( is_wp_error( $r ) || ! $r ) ? null : $r[0];
}
function mwm_user_boxes_for_wp( $wp_id, $only_active = true ) {
	$r = mwm_q( 'SELECT id,email,name,auth,quota_mb,active FROM ' . mwm_t( 'users' ) . ' WHERE wp_user_id = ?' . ( $only_active ? ' AND active = 1' : '' ) . ' ORDER BY id', 'i', array( (int) $wp_id ) );
	return is_wp_error( $r ) ? array() : $r;
}

/** Création : $a = local, domain, name, wp_user_id, auth, password, quota_mb */
function mwm_user_create( $a ) {
	$local  = strtolower( trim( (string) ( $a['local'] ?? '' ) ) );
	$dom    = mwm_domain_by( (string) ( $a['domain'] ?? '' ) );
	if ( ! mwm_valid_local( $local ) ) { return new WP_Error( 'mwm', 'Partie locale de l\'adresse invalide (lettres, chiffres, point, tiret, souligné).' ); }
	if ( ! $dom ) { return new WP_Error( 'mwm', 'Domaine inconnu : créez-le d\'abord.' ); }
	$email = $local . '@' . $dom['name'];
	if ( mwm_user_by_email( $email ) ) { return new WP_Error( 'mwm', 'Cette adresse existe déjà.' ); }
	$auth  = 'local' === ( $a['auth'] ?? 'ldap' ) ? 'local' : 'ldap';
	$wp_id = (int) ( $a['wp_user_id'] ?? 0 );
	$uid   = '';
	if ( $wp_id ) {
		$wu = get_userdata( $wp_id );
		if ( ! $wu ) { return new WP_Error( 'mwm', 'Compte WordPress introuvable.' ); }
		$uid = $wu->user_login;
	}
	if ( 'ldap' === $auth && ! $wp_id ) { return new WP_Error( 'mwm', 'Une boîte à authentification LDAP doit être liée à un compte WordPress (lui-même lié à l\'annuaire). Sinon choisissez un mot de passe propre à la boîte.' ); }
	if ( 'ldap' === $auth && function_exists( 'mciel_is_linked' ) && ! mciel_is_linked( $wp_id ) ) { return new WP_Error( 'mwm', 'Ce compte WordPress n\'est pas lié à l\'annuaire LDAP : choisissez l\'authentification « mot de passe propre ».' ); }
	$hash = null;
	if ( 'local' === $auth ) {
		$pw = (string) ( $a['password'] ?? '' );
		if ( strlen( $pw ) < 10 ) { return new WP_Error( 'mwm', 'Mot de passe : 10 caractères minimum.' ); }
		$hash = mwm_hash_password( $pw );
	}
	$name  = sanitize_text_field( (string) ( $a['name'] ?? '' ) );
	if ( '' === $name && $wp_id ) { $name = $wu->display_name; }
	$quota = max( 0, (int) ( $a['quota_mb'] ?? mwm_opt( 'default_quota' ) ) );
	$r = mwm_q( 'INSERT INTO ' . mwm_t( 'users' ) . ' (domain_id,localpart,email,name,wp_user_id,ldap_uid,auth,password,quota_mb) VALUES (?,?,?,?,?,?,?,?,?)', 'isssisssi', array( (int) $dom['id'], $local, $email, $name, $wp_id ?: null, $uid, $auth, $hash, $quota ) );
	if ( is_wp_error( $r ) ) { return $r; }
	$id = (int) $r['id'];
	$msg = array();
	if ( $wp_id ) {
		update_user_meta( $wp_id, 'mwm_email', $email );
		$s = mwm_ldap_set_mail( $wp_id, $email );
		if ( is_wp_error( $s ) ) { $msg[] = 'Annuaire : ' . $s->get_error_message(); }
		elseif ( true === $s ) { $msg[] = 'Annuaire LDAP mis à jour et vérifié : ' . implode( ' / ', mwm_ldap_mail_attrs() ) . ' = ' . $email . '.'; }
		else { $msg[] = 'Annuaire LDAP non modifié : le compte lié n\'est pas un compte du NAS Synology.'; }
	}
	mwm_log( 'boîte créée', $email );
	return array( 'id' => $id, 'email' => $email, 'notes' => $msg );
}

function mwm_user_update( $id, $a ) {
	$u = mwm_user_get( $id );
	if ( ! $u ) { return new WP_Error( 'mwm', 'Boîte introuvable.' ); }
	$set = array(); $t = ''; $p = array(); $notes = array();
	if ( array_key_exists( 'name', $a ) ) { $set[] = 'name = ?'; $t .= 's'; $p[] = sanitize_text_field( (string) $a['name'] ); }
	if ( array_key_exists( 'quota_mb', $a ) ) { $set[] = 'quota_mb = ?'; $t .= 'i'; $p[] = max( 0, (int) $a['quota_mb'] ); }
	$new_wp = array_key_exists( 'wp_user_id', $a ) ? (int) $a['wp_user_id'] : (int) $u['wp_user_id'];
	$auth   = array_key_exists( 'auth', $a ) ? ( 'local' === $a['auth'] ? 'local' : 'ldap' ) : $u['auth'];
	if ( 'ldap' === $auth && ! $new_wp ) { return new WP_Error( 'mwm', 'Authentification LDAP : liez la boîte à un compte WordPress.' ); }
	if ( 'ldap' === $auth && $new_wp && function_exists( 'mciel_is_linked' ) && ! mciel_is_linked( $new_wp ) ) { return new WP_Error( 'mwm', 'Ce compte WordPress n\'est pas lié à l\'annuaire LDAP.' ); }
	$pw = (string) ( $a['password'] ?? '' );
	if ( 'local' === $auth ) {
		if ( '' !== $pw ) {
			if ( strlen( $pw ) < 10 ) { return new WP_Error( 'mwm', 'Mot de passe : 10 caractères minimum.' ); }
			$set[] = 'password = ?'; $t .= 's'; $p[] = mwm_hash_password( $pw );
		} elseif ( 'local' !== $u['auth'] || empty( $u['password'] ) ) {
			return new WP_Error( 'mwm', 'Définissez un mot de passe pour l\'authentification locale.' );
		}
	} else {
		$set[] = 'password = NULL';
	}
	if ( $auth !== $u['auth'] ) { $set[] = 'auth = ?'; $t .= 's'; $p[] = $auth; }
	if ( $new_wp !== (int) $u['wp_user_id'] ) {
		$wu = $new_wp ? get_userdata( $new_wp ) : null;
		if ( $new_wp && ! $wu ) { return new WP_Error( 'mwm', 'Compte WordPress introuvable.' ); }
		$set[] = 'wp_user_id = ?'; $t .= 'i'; $p[] = $new_wp ?: null;
		$set[] = 'ldap_uid = ?'; $t .= 's'; $p[] = $wu ? $wu->user_login : '';
		if ( $u['wp_user_id'] ) { mwm_ldap_clear_mail( (int) $u['wp_user_id'], $u['email'] ); delete_user_meta( (int) $u['wp_user_id'], 'mwm_email' ); }
		if ( $new_wp ) {
			update_user_meta( $new_wp, 'mwm_email', $u['email'] );
			$s = mwm_ldap_set_mail( $new_wp, $u['email'] );
			if ( is_wp_error( $s ) ) { $notes[] = 'Annuaire : ' . $s->get_error_message(); }
		}
	}
	$set[] = 'updated = NOW()';
	$t .= 'i'; $p[] = (int) $id;
	$r = mwm_q( 'UPDATE ' . mwm_t( 'users' ) . ' SET ' . implode( ', ', $set ) . ' WHERE id = ?', $t, $p );
	if ( is_wp_error( $r ) ) { return $r; }
	/* 1.3.7 : à chaque enregistrement, l'annuaire (mail2) est remis à jour pour le compte lié */
	if ( $new_wp && $new_wp === (int) $u['wp_user_id'] ) {
		$s = mwm_ldap_set_mail( $new_wp, $u['email'] );
		if ( is_wp_error( $s ) ) { $notes[] = 'Annuaire : ' . $s->get_error_message(); }
		elseif ( true === $s ) { $notes[] = 'Annuaire LDAP vérifié : ' . implode( ' / ', mwm_ldap_mail_attrs() ) . ' = ' . $u['email'] . '.'; }
	}
	mwm_log( 'boîte modifiée', $u['email'] );
	return array( 'notes' => $notes );
}
function mwm_user_set_active( $id, $on ) {
	$u = mwm_user_get( $id );
	if ( ! $u ) { return new WP_Error( 'mwm', 'Boîte introuvable.' ); }
	$r = mwm_q( 'UPDATE ' . mwm_t( 'users' ) . ' SET active = ?, updated = NOW() WHERE id = ?', 'ii', array( $on ? 1 : 0, (int) $id ) );
	if ( ! is_wp_error( $r ) ) { mwm_log( $on ? 'boîte activée' : 'boîte désactivée', $u['email'] ); if ( $on && ! empty( $u['wp_user_id'] ) ) { mwm_ldap_set_mail( (int) $u['wp_user_id'], $u['email'] ); } }
	return $r;
}
function mwm_user_delete( $id ) {
	$u = mwm_user_get( $id );
	if ( ! $u ) { return new WP_Error( 'mwm', 'Boîte introuvable.' ); }
	$r = mwm_q( 'DELETE FROM ' . mwm_t( 'users' ) . ' WHERE id = ?', 'i', array( (int) $id ) );
	if ( is_wp_error( $r ) ) { return $r; }
	if ( $u['wp_user_id'] ) {
		delete_user_meta( (int) $u['wp_user_id'], 'mwm_email' );
		mwm_ldap_clear_mail( (int) $u['wp_user_id'], $u['email'] );
	}
	/* Retire cette adresse des destinations d'alias */
	$al = mwm_q( 'SELECT id,destination FROM ' . mwm_t( 'aliases' ) . ' WHERE destination LIKE ?', 's', array( '%' . $u['email'] . '%' ) );
	if ( ! is_wp_error( $al ) ) {
		foreach ( $al as $a ) {
			$d = array_values( array_diff( mwm_split_dest( $a['destination'] ), array( $u['email'] ) ) );
			if ( ! $d ) { mwm_q( 'DELETE FROM ' . mwm_t( 'aliases' ) . ' WHERE id = ?', 'i', array( (int) $a['id'] ) ); }
			else { mwm_q( 'UPDATE ' . mwm_t( 'aliases' ) . ' SET destination = ? WHERE id = ?', 'si', array( implode( ',', $d ), (int) $a['id'] ) ); }
		}
	}
	mwm_log( 'boîte supprimée', $u['email'] );
	return array( 'maildir' => rtrim( mwm_opt( 'vmail_home' ), '/' ) . '/' . substr( $u['email'], strpos( $u['email'], '@' ) + 1 ) . '/' . $u['localpart'] );
}

/** Crée les boîtes manquantes. $tous = false : comptes liés à l'annuaire seulement (mot de passe LDAP).
 *  $tous = true : tous les comptes WordPress ; ceux qui ne sont pas liés à l'annuaire reçoivent une boîte à mot de passe propre
 *  généré (renvoyé une seule fois dans « mots_de_passe »). */
function mwm_bulk_create( $domain, $tous = false ) {
	$out = array( 'crees' => 0, 'ignores' => 0, 'erreurs' => array(), 'mots_de_passe' => array() );
	foreach ( get_users( array( 'fields' => 'all' ) ) as $wu ) {
		$lie = ! function_exists( 'mciel_is_linked' ) || mciel_is_linked( $wu->ID );
		if ( ! $lie && ! $tous ) { $out['ignores']++; continue; }
		if ( mwm_user_boxes_for_wp( $wu->ID, false ) ) { $out['ignores']++; continue; }
		$local = strtolower( preg_replace( '/[^a-z0-9._+-]/i', '', remove_accents( $wu->user_login ) ) );
		$local = trim( $local, '.-_+' );
		$a = array( 'local' => $local, 'domain' => $domain, 'wp_user_id' => $wu->ID, 'auth' => 'ldap', 'name' => $wu->display_name );
		$pw = '';
		if ( ! $lie ) { $pw = wp_generate_password( 14, false ); $a['auth'] = 'local'; $a['password'] = $pw; }
		$r = mwm_user_create( $a );
		if ( is_wp_error( $r ) ) { $out['erreurs'][] = $wu->user_login . ' : ' . $r->get_error_message(); continue; }
		$out['crees']++;
		if ( $pw ) { $out['mots_de_passe'][] = $r['email'] . ' ; ' . $pw; }
	}
	mwm_log( 'création en masse', $out['crees'] . ' boîtes sur ' . $domain . ( $tous ? ' (tous les comptes)' : '' ) );
	return $out;
}

/* ------------------------------- Alias ------------------------------- */
function mwm_split_dest( $s ) { return array_values( array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) $s ) ) ) ); }
function mwm_aliases( $search = '' ) {
	$r = mwm_q( 'SELECT a.*, d.name AS domain FROM ' . mwm_t( 'aliases' ) . ' a JOIN ' . mwm_t( 'domains' ) . ' d ON d.id = a.domain_id' . ( '' !== $search ? ' WHERE a.source LIKE ? OR a.destination LIKE ?' : '' ) . ' ORDER BY a.source', '' !== $search ? 'ss' : '', '' !== $search ? array( '%' . $search . '%', '%' . $search . '%' ) : array() );
	if ( is_wp_error( $r ) ) { return $r; }
	foreach ( $r as &$a ) { $a['id'] = (int) $a['id']; $a['active'] = (int) $a['active']; }
	return $r;
}
function mwm_alias_save( $id, $source, $dest, $active = 1 ) {
	$source = strtolower( trim( $source ) );
	$domain = '';
	if ( preg_match( '/^@(.+)$/', $source, $m ) ) { $domain = $m[1]; }
	elseif ( preg_match( '/^([^@\s]+)@(.+)$/', $source, $m ) && mwm_valid_local( $m[1] ) ) { $domain = $m[2]; }
	else { return new WP_Error( 'mwm', 'Adresse source invalide (utilisez nom@domaine ou @domaine pour une adresse « fourre-tout »).' ); }
	$dom = mwm_domain_by( $domain );
	if ( ! $dom ) { return new WP_Error( 'mwm', 'Le domaine de la source n\'existe pas.' ); }
	$dests = array();
	foreach ( mwm_split_dest( strtolower( $dest ) ) as $d ) {
		if ( ! is_email( $d ) ) { return new WP_Error( 'mwm', 'Destination invalide : ' . $d ); }
		$dests[] = $d;
	}
	$dests = array_values( array_unique( $dests ) );
	if ( ! $dests ) { return new WP_Error( 'mwm', 'Indiquez au moins une destination.' ); }
	if ( in_array( $source, $dests, true ) && count( $dests ) === 1 ) { return new WP_Error( 'mwm', 'Une adresse ne peut pas se rediriger uniquement vers elle-même.' ); }
	if ( $id ) {
		$r = mwm_q( 'UPDATE ' . mwm_t( 'aliases' ) . ' SET domain_id = ?, source = ?, destination = ?, active = ? WHERE id = ?', 'issii', array( (int) $dom['id'], $source, implode( ',', $dests ), $active ? 1 : 0, (int) $id ) );
	} else {
		if ( mwm_q( 'SELECT id FROM ' . mwm_t( 'aliases' ) . ' WHERE source = ?', 's', array( $source ) ) ) { return new WP_Error( 'mwm', 'Un alias existe déjà pour cette adresse : modifiez-le.' ); }
		$r = mwm_q( 'INSERT INTO ' . mwm_t( 'aliases' ) . ' (domain_id,source,destination,active) VALUES (?,?,?,?)', 'issi', array( (int) $dom['id'], $source, implode( ',', $dests ), $active ? 1 : 0 ) );
	}
	if ( ! is_wp_error( $r ) ) { mwm_log( $id ? 'alias modifié' : 'alias créé', $source . ' → ' . implode( ', ', $dests ) ); }
	return $r;
}
function mwm_alias_delete( $id ) {
	$r = mwm_q( 'DELETE FROM ' . mwm_t( 'aliases' ) . ' WHERE id = ?', 'i', array( (int) $id ) );
	if ( ! is_wp_error( $r ) ) { mwm_log( 'alias supprimé', '#' . $id ); }
	return $r;
}
function mwm_alias_set_active( $id, $on ) {
	return mwm_q( 'UPDATE ' . mwm_t( 'aliases' ) . ' SET active = ? WHERE id = ?', 'ii', array( $on ? 1 : 0, (int) $id ) );
}
