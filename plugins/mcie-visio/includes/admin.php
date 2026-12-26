<?php
/**
 * MCIE Visio – Réglages > Visio : moteur, STUN/TURN, invités, limites, Jitsi, rôles ↔ groupes du Synology, diagnostic, réunions en cours.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	add_options_page( 'Visio', 'Visio', 'manage_options', 'mcv-reglages', 'mcv_page_reglages' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( MCV_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=mcv-reglages' ) ) . '">Réglages</a>', '<a href="' . esc_url( mcv_page_url() ) . '">Ouvrir Visio</a>' );
	return $links;
} );

function mcv_clean_lines( $v, $prefixes ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', (string) $v ) as $l ) {
		$l = trim( sanitize_text_field( $l ) );
		foreach ( $prefixes as $p ) { if ( 0 === stripos( $l, $p ) ) { $out[] = $l; break; } }
	}
	return implode( "\n", array_unique( $out ) );
}

add_action( 'admin_init', function () {
	if ( empty( $_POST['mcv_save'] ) && empty( $_POST['mcv_end_room'] ) ) { return; } // phpcs:ignore
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( ! empty( $_POST['mcv_end_room'] ) ) {
		check_admin_referer( 'mcv_end' );
		global $wpdb;
		$room = mcv_room_by_uid( sanitize_text_field( wp_unslash( $_POST['mcv_end_room'] ) ) ); // phpcs:ignore
		if ( $room ) {
			mcv_ctl( $room->id, '', '', 'end', array( 'msg' => 'Un administrateur a mis fin à la réunion.' ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . mcv_t( 'parts' ) . " SET status = 'ended', left_at = %s WHERE room_id = %d AND status IN ('in','waiting')", mcv_now(), (int) $room->id ) ); // phpcs:ignore
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=mcv-reglages&ok=1' ) );
		exit;
	}
	check_admin_referer( 'mcv_save' );
	$P   = wp_unslash( $_POST ); // phpcs:ignore
	$old = mcv_opt();
	$o   = array();
	$o['moteur']            = 'jitsi' === ( $P['moteur'] ?? '' ) ? 'jitsi' : 'builtin';
	$o['stun']              = mcv_clean_lines( $P['stun'] ?? '', array( 'stun:', 'stuns:' ) );
	$o['turn_urls']         = mcv_clean_lines( $P['turn_urls'] ?? '', array( 'turn:', 'turns:' ) );
	$o['turn_secret']       = '' !== trim( (string) ( $P['turn_secret'] ?? '' ) ) ? trim( (string) $P['turn_secret'] ) : $old['turn_secret'];
	$o['turn_user']         = sanitize_text_field( $P['turn_user'] ?? '' );
	$o['turn_pass']         = '' !== trim( (string) ( $P['turn_pass'] ?? '' ) ) ? trim( (string) $P['turn_pass'] ) : $old['turn_pass'];
	$o['max_builtin']       = max( 2, min( 16, (int) ( $P['max_builtin'] ?? 8 ) ) );
	$o['max_jitsi']         = max( 2, min( 1000, (int) ( $P['max_jitsi'] ?? 100 ) ) );
	$o['guests']            = empty( $P['guests'] ) ? 0 : 1;
	$o['creation_reservee'] = empty( $P['creation_reservee'] ) ? 0 : 1;
	$o['lobby_defaut']      = max( 0, min( 2, (int) ( $P['lobby_defaut'] ?? 1 ) ) );
	$o['duree_defaut']      = max( 5, min( 480, (int) ( $P['duree_defaut'] ?? 60 ) ) );
	$o['mail_invites']      = empty( $P['mail_invites'] ) ? 0 : 1;
	$o['rappel_min']        = max( 1, min( 120, (int) ( $P['rappel_min'] ?? 15 ) ) );
	$o['retention_jours']   = max( 0, min( 3650, (int) ( $P['retention_jours'] ?? 180 ) ) );
	$o['qualite']           = in_array( $P['qualite'] ?? '', array( 'basse', 'haute' ), true ) ? $P['qualite'] : 'auto';
	$o['jitsi_domain']      = sanitize_text_field( $P['jitsi_domain'] ?? '' );
	$o['jitsi_app_id']      = sanitize_text_field( $P['jitsi_app_id'] ?? '' );
	$o['jitsi_aud']         = sanitize_text_field( $P['jitsi_aud'] ?? '' );
	$o['jitsi_secret']      = '' !== trim( (string) ( $P['jitsi_secret'] ?? '' ) ) ? trim( (string) $P['jitsi_secret'] ) : $old['jitsi_secret'];
	$g = array();
	foreach ( array_keys( mcv_app_roles() ) as $slug ) {
		$v = isset( $P['groupe'][ $slug ] ) ? strtolower( sanitize_text_field( $P['groupe'][ $slug ] ) ) : '';
		$g[ $slug ] = preg_replace( '/[^a-z0-9._-]/', '', $v );
	}
	$o['groupes'] = $g;
	update_option( 'mcv_reglages', $o, false );
	set_transient( 'mcv_roles_msg', mcv_roles_sync(), 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=mcv-reglages&ok=1' ) );
	exit;
} );

/** Diagnostic : array( niveau ok|warn|err, texte ) */
function mcv_diagnostic() {
	global $wpdb;
	$d = array();
	$d[] = is_ssl() ? array( 'ok', 'Site en HTTPS : la caméra et le micro sont autorisés par les navigateurs.' ) : array( 'err', 'Site en HTTP : les navigateurs refusent la caméra et le micro (hors localhost). Passez le site en HTTPS.' );
	$tables = 0;
	foreach ( array( 'rooms', 'invites', 'parts', 'signals', 'chat', 'polls', 'votes' ) as $t ) { if ( $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( mcv_t( $t ) ) . "'" ) ) { $tables++; } } // phpcs:ignore
	$d[] = 7 === $tables ? array( 'ok', 'Tables de la base : 7 sur 7.' ) : array( 'err', 'Tables de la base : ' . $tables . ' sur 7. Désactivez puis réactivez l\'extension.' );
	$d[] = get_option( 'permalink_structure' ) ? array( 'ok', 'Permaliens actifs : liens de réunion de la forme /visio/r/abc-defg-hij/.' ) : array( 'warn', 'Permaliens simples : les liens de réunion prennent la forme ?mcv_room=… (fonctionne, moins lisible).' );
	if ( function_exists( 'mciel_is_linked' ) ) {
		$n = count( mcv_known_groups() );
		$d[] = array( 'ok', 'MCIE LDAP actif : ' . $n . ' groupe(s) de l\'annuaire utilisables pour réserver des réunions.' );
	} else {
		$d[] = array( 'warn', 'MCIE LDAP absent : les réunions fonctionnent mais sans groupes ni comptes du Synology.' );
	}
	if ( 'jitsi' === mcv_opt( 'moteur' ) ) {
		$d[] = mcv_jitsi_ready() ? array( 'ok', 'Moteur Jitsi : ' . mcv_jitsi_domain() . ' (jeton JWT).' ) : array( 'err', 'Moteur Jitsi choisi mais incomplet (domaine, app_id, secret) : le moteur intégré est utilisé.' );
	} else {
		$turn = trim( (string) mcv_opt( 'turn_urls' ) );
		$d[]  = '' !== $turn ? array( 'ok', 'Serveur TURN configuré : les participants derrière un pare-feu strict peuvent se connecter.' ) : array( 'warn', 'Pas de serveur TURN : sur le réseau local tout fonctionne ; depuis l\'extérieur, certaines connexions (4G, pare-feu d\'entreprise) peuvent échouer. Installez coturn (voir l\'aide ci-dessous).' );
		if ( '' === trim( (string) mcv_opt( 'stun' ) ) ) { $d[] = array( 'warn', 'Aucun serveur STUN : seules les connexions sur le même réseau local sont possibles.' ); }
	}
	$nx = wp_next_scheduled( 'mcv_cron' );
	$d[] = $nx ? array( 'ok', 'Tâche planifiée active (rappels, nettoyage) : prochain passage ' . wp_date( 'H:i:s', $nx ) . '.' ) : array( 'warn', 'Tâche planifiée absente : elle sera recréée au prochain chargement.' );
	$d[] = mcv_opt( 'mail_invites' ) ? array( 'ok', 'Invitations par e-mail activées (nécessite un SMTP configuré sur le site).' ) : array( 'warn', 'Invitations par e-mail désactivées.' );
	return $d;
}

function mcv_page_reglages() {
	global $wpdb;
	$msg   = get_transient( 'mcv_roles_msg' );
	delete_transient( 'mcv_roles_msg' );
	$o     = mcv_opt();
	$ldap  = function_exists( 'mciel_link_role_group' );
	$users = count_users();
	$live  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT room_id, COUNT(*) AS n FROM ' . mcv_t( 'parts' ) . " WHERE status = 'in' AND last_seen >= %s GROUP BY room_id", mcv_mysql( time() - MCV_STALE ) ) ) as $x ) { // phpcs:ignore
		$r = mcv_room( $x->room_id );
		if ( $r ) { $live[] = array( $r, (int) $x->n ); }
	}
	$f = function ( $k ) use ( $o ) { return esc_attr( $o[ $k ] ); };
	$has_ts = defined( 'MCIE_VISIO_TURN_SECRET' );
	$has_js = defined( 'MCIE_VISIO_JITSI_SECRET' );
	?>
	<div class="wrap">
		<h1>Visio – visioconférence liée à l'annuaire LDAP</h1>
		<?php if ( isset( $_GET['ok'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Réglages enregistrés.</p></div><?php endif; // phpcs:ignore ?>
		<?php if ( $msg ) : ?><div class="notice notice-info"><p><?php echo esc_html( implode( ' · ', (array) $msg ) ); ?></p></div><?php endif; ?>
		<p>Page des réunions : <a href="<?php echo esc_url( mcv_page_url() ); ?>"><?php echo esc_html( mcv_page_url() ); ?></a> · version <?php echo esc_html( MCV_VERSION ); ?></p>

		<h2>Diagnostic</h2>
		<table class="widefat striped" style="max-width:980px"><tbody>
		<?php foreach ( mcv_diagnostic() as $d ) : ?>
			<tr><td style="width:34px;text-align:center;font-weight:700;color:<?php echo 'ok' === $d[0] ? '#0e8a5f' : ( 'warn' === $d[0] ? '#a8650a' : '#b42318' ); ?>"><?php echo 'ok' === $d[0] ? '✓' : ( 'warn' === $d[0] ? '!' : '✕' ); ?></td><td><?php echo esc_html( $d[1] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>

		<h2 style="margin-top:28px">Réunions en cours (<?php echo count( $live ); ?>)</h2>
		<?php if ( ! $live ) : ?><p class="description">Aucune réunion en cours.</p><?php else : ?>
		<table class="widefat striped" style="max-width:980px"><thead><tr><th>Réunion</th><th>Organisateur</th><th>Présents</th><th></th></tr></thead><tbody>
		<?php foreach ( $live as $x ) : ?>
			<tr><td><a href="<?php echo esc_url( mcv_room_url( $x[0]->uid ) ); ?>"><?php echo esc_html( $x[0]->title ); ?></a></td><td><?php echo esc_html( mcv_user_name( $x[0]->owner_id ) ); ?></td><td><?php echo (int) $x[1]; ?></td>
			<td><form method="post" onsubmit="return confirm('Terminer cette réunion pour tous les participants ?')"><?php wp_nonce_field( 'mcv_end' ); ?><input type="hidden" name="mcv_end_room" value="<?php echo esc_attr( $x[0]->uid ); ?>"><button class="button">Terminer</button></form></td></tr>
		<?php endforeach; ?></tbody></table><?php endif; ?>

		<form method="post" style="margin-top:28px">
			<?php wp_nonce_field( 'mcv_save' ); ?>
			<input type="hidden" name="mcv_save" value="1">

			<h2>Rôles et groupes du Synology</h2>
			<p>Chaque rôle correspond à un groupe du LDAP Server du Synology : donner le rôle à un compte l'ajoute au groupe, et ajouter un compte au groupe sur le Synology lui donne le rôle (à sa connexion ou à l'import horaire de MCIE LDAP).</p>
			<table class="widefat striped" style="max-width:980px">
				<thead><tr><th>Rôle</th><th>Droits</th><th>Groupe du Synology</th><th>Comptes</th></tr></thead><tbody>
				<?php foreach ( mcv_app_roles() as $slug => $r ) :
					$linked = $ldap && function_exists( 'mciel_role_group' ) ? mciel_role_group( $slug ) : ''; ?>
					<tr><td><b><?php echo esc_html( $r[0] ); ?></b><br><code><?php echo esc_html( $slug ); ?></code></td><td><?php echo esc_html( $r[2] ); ?></td>
					<td><input type="text" name="groupe[<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( mcv_role_group( $slug ) ); ?>" pattern="[a-z0-9._-]+" required>
						<p class="description"><?php echo $linked ? '✓ relié à « ' . esc_html( $linked ) . ' »' : ( $ldap ? 'pas encore relié' : 'MCIE LDAP absent' ); ?></p></td>
					<td><a href="<?php echo esc_url( admin_url( 'users.php?role=' . $slug ) ); ?>"><?php echo (int) ( $users['avail_roles'][ $slug ] ?? 0 ); ?></a></td></tr>
				<?php endforeach; ?></tbody></table>
			<p><label><input type="checkbox" name="creation_reservee" value="1" <?php checked( (bool) $o['creation_reservee'] ); ?>> Réserver la création de réunions aux « Organisateurs Visio » et « Administrateurs Visio » (sinon tous les comptes connectés peuvent en créer)</label></p>

			<h2>Réunions</h2>
			<table class="form-table"><tbody>
				<tr><th>Moteur</th><td><select name="moteur"><option value="builtin" <?php selected( $o['moteur'], 'builtin' ); ?>>Intégré (WebRTC maillé, sans serveur de médias)</option><option value="jitsi" <?php selected( $o['moteur'], 'jitsi' ); ?>>Jitsi Meet (serveur auto-hébergé, jeton JWT)</option></select>
					<p class="description">Intégré : de 2 à environ 8 personnes, rien d'autre à installer. Jitsi : grandes réunions, arrière-plans virtuels, enregistrement serveur.</p></td></tr>
				<tr><th>Participants maximum</th><td>Intégré <input type="number" name="max_builtin" min="2" max="16" value="<?php echo (int) $o['max_builtin']; ?>" style="width:70px"> · Jitsi <input type="number" name="max_jitsi" min="2" max="1000" value="<?php echo (int) $o['max_jitsi']; ?>" style="width:80px"></td></tr>
				<tr><th>Salle d'attente par défaut</th><td><select name="lobby_defaut"><option value="0" <?php selected( (int) $o['lobby_defaut'], 0 ); ?>>Aucune</option><option value="1" <?php selected( (int) $o['lobby_defaut'], 1 ); ?>>Invités externes seulement</option><option value="2" <?php selected( (int) $o['lobby_defaut'], 2 ); ?>>Tout le monde sauf les organisateurs</option></select></td></tr>
				<tr><th>Invités externes</th><td><label><input type="checkbox" name="guests" value="1" <?php checked( (bool) $o['guests'] ); ?>> Autoriser, réunion par réunion, l'entrée par lien sans compte (nom demandé, salle d'attente)</label></td></tr>
				<tr><th>Durée par défaut</th><td><input type="number" name="duree_defaut" min="5" max="480" value="<?php echo (int) $o['duree_defaut']; ?>" style="width:80px"> minutes</td></tr>
				<tr><th>Qualité vidéo</th><td><select name="qualite"><option value="auto" <?php selected( $o['qualite'], 'auto' ); ?>>Automatique (selon le nombre de participants)</option><option value="basse" <?php selected( $o['qualite'], 'basse' ); ?>>Économique</option><option value="haute" <?php selected( $o['qualite'], 'haute' ); ?>>Haute</option></select></td></tr>
				<tr><th>E-mails</th><td><label><input type="checkbox" name="mail_invites" value="1" <?php checked( (bool) $o['mail_invites'] ); ?>> Invitation, modification, annulation et rappel (fichier .ics joint)</label> · rappel <input type="number" name="rappel_min" min="1" max="120" value="<?php echo (int) $o['rappel_min']; ?>" style="width:70px"> min avant</td></tr>
				<tr><th>Conservation</th><td>Présence, messages et sondages gardés <input type="number" name="retention_jours" min="0" max="3650" value="<?php echo (int) $o['retention_jours']; ?>" style="width:80px"> jours (0 = indéfiniment)</td></tr>
			</tbody></table>

			<h2>Réseau : STUN et TURN (moteur intégré)</h2>
			<table class="form-table"><tbody>
				<tr><th>Serveurs STUN</th><td><textarea name="stun" rows="2" cols="60" class="code"><?php echo esc_textarea( $o['stun'] ); ?></textarea><p class="description">Un par ligne (stun:hôte:3478). Le STUN public de Google est proposé par défaut : il voit l'adresse IP publique des participants. Préférez votre propre serveur coturn.</p></td></tr>
				<tr><th>Serveurs TURN</th><td><textarea name="turn_urls" rows="2" cols="60" class="code" placeholder="turn:visio.exemple.fr:3478&#10;turns:visio.exemple.fr:5349"><?php echo esc_textarea( $o['turn_urls'] ); ?></textarea><p class="description">Relais pour les réseaux qui bloquent le pair-à-pair.</p></td></tr>
				<tr><th>Secret partagé TURN</th><td><input type="password" name="turn_secret" value="" autocomplete="new-password" placeholder="<?php echo $o['turn_secret'] ? '•••••• (enregistré)' : ''; ?>" <?php disabled( $has_ts ); ?> class="regular-text"><p class="description"><?php echo $has_ts ? 'Défini dans wp-config.php (MCIE_VISIO_TURN_SECRET).' : 'Valeur « static-auth-secret » de coturn (identifiants temporaires). Conseillé : define( \'MCIE_VISIO_TURN_SECRET\', \'…\' ); dans wp-config.php.'; ?></p></td></tr>
				<tr><th>Ou identifiants fixes</th><td><input type="text" name="turn_user" value="<?php echo $f( 'turn_user' ); ?>" placeholder="utilisateur" autocomplete="off"> <input type="password" name="turn_pass" value="" placeholder="<?php echo $o['turn_pass'] ? '•••••• (enregistré)' : 'mot de passe'; ?>" autocomplete="new-password"></td></tr>
			</tbody></table>

			<h2>Jitsi Meet (facultatif)</h2>
			<table class="form-table"><tbody>
				<tr><th>Domaine</th><td><input type="text" name="jitsi_domain" value="<?php echo $f( 'jitsi_domain' ); ?>" class="regular-text" placeholder="meet.exemple.fr"></td></tr>
				<tr><th>app_id (iss)</th><td><input type="text" name="jitsi_app_id" value="<?php echo $f( 'jitsi_app_id' ); ?>" class="regular-text"> audience (aud, facultatif) <input type="text" name="jitsi_aud" value="<?php echo $f( 'jitsi_aud' ); ?>"></td></tr>
				<tr><th>Secret JWT</th><td><input type="password" name="jitsi_secret" value="" autocomplete="new-password" placeholder="<?php echo $o['jitsi_secret'] ? '•••••• (enregistré)' : ''; ?>" <?php disabled( $has_js ); ?> class="regular-text"><p class="description"><?php echo $has_js ? 'Défini dans wp-config.php (MCIE_VISIO_JITSI_SECRET).' : 'Même valeur que JWT_APP_SECRET côté Jitsi. Conseillé : define( \'MCIE_VISIO_JITSI_SECRET\', \'…\' );'; ?></p></td></tr>
			</tbody></table>
			<p><button class="button button-primary">Enregistrer et relier au Synology</button></p>
		</form>

		<h2>Installer coturn (serveur TURN) sous Debian</h2>
		<pre style="background:#0f1b2d;color:#d6e2f5;padding:14px;border-radius:8px;max-width:980px;overflow:auto">apt install coturn
# /etc/turnserver.conf
listening-port=3478
tls-listening-port=5349
use-auth-secret
static-auth-secret=UN_LONG_SECRET_ALEATOIRE
realm=visio.exemple.fr
no-multicast-peers
no-cli
# ouvrir sur le pare-feu : 3478 et 5349 (TCP+UDP) et 49152-65535/UDP (relais)
systemctl enable --now coturn</pre>
	</div>
	<?php
}
