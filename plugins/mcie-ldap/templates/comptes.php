<?php
/**
 * Page /comptes/ : comptes de l'annuaire et droits sur les applications Synology.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$mciel_tab = isset( $_GET['onglet'] ) ? sanitize_key( wp_unslash( $_GET['onglet'] ) ) : 'comptes';
$mciel_uid = isset( $_GET['compte'] ) ? strtolower( sanitize_user( wp_unslash( $_GET['compte'] ), true ) ) : '';
$mciel_q   = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
// phpcs:enable
if ( ! in_array( $mciel_tab, array( 'comptes', 'nouveaux', 'demandes', 'abonnements', 'expirations', 'applications', 'groupes', 'serveurs', 'promos' ), true ) ) { $mciel_tab = 'comptes'; }
$mciel_flash = get_transient( 'mciel_cflash_' . get_current_user_id() );
if ( $mciel_flash ) { delete_transient( 'mciel_cflash_' . get_current_user_id() ); }
$mciel_ico = function ( $n ) { return function_exists( 'mcie_icon' ) ? mcie_icon( $n ) : ''; };
/* École du compte (champ « École » du site ; rien tant que le compte ne s'est jamais connecté) */
$mciel_promo = function ( $uid ) { $w = mciel_wp_user_for( $uid ); $e = $w && function_exists( 'mcie_promo_label' ) ? mcie_promo_label( $w->ID ) : ''; return '' !== $e ? esc_html( $e ) : '<span class="muted">—</span>'; };
$mciel_ecole = function ( $uid ) { $w = mciel_wp_user_for( $uid ); $e = $w ? trim( (string) get_user_meta( $w->ID, 'mcie_ecole', true ) ) : trim( (string) ( ( (array) get_option( 'mciel_ecole_attente', array() ) )[ strtolower( (string) $uid ) ] ?? '' ) ); return '' !== $e ? esc_html( $e ) : '<span class="muted">—</span>'; };
$mciel_form = function ( $do, $uid = '', $tab = '' ) {
	wp_nonce_field( 'mciel_comptes' );
	echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="uid" value="' . esc_attr( $uid ) . '"><input type="hidden" name="onglet" value="' . esc_attr( $tab ) . '">';
};

/* Menu d'actions d'une ligne de compte */
$mciel_menu = function ( $c ) use ( $mciel_form, $mciel_tab ) {
	$u = mciel_comptes_url( array( 'compte' => $c['uid'] ) );
	ob_start(); ?>
	<details class="mciel-menu"><summary class="btn">Actions</summary>
		<ul>
			<li><a href="<?php echo esc_url( $u ); ?>">Modifier</a></li>
			<li><form method="post"<?php echo $c['off'] ? '' : ' onsubmit="return confirm(\'Désactiver ce compte ? Plus de connexion au site, au NAS ni aux applications.\')"'; ?>><?php $mciel_form( $c['off'] ? 'activer' : 'desactiver', $c['uid'], $mciel_tab ); ?><button type="submit"><?php echo $c['off'] ? 'Activer' : 'Désactiver'; ?></button></form></li>
			<li><a href="<?php echo esc_url( $u . '#mciel-apps' ); ?>">Accès application</a></li>
			<li><a href="<?php echo esc_url( $u . '#mciel-groupes' ); ?>">Attribution de groupe</a></li>
			<li><a href="<?php echo esc_url( $u . '#mciel-newsletter' ); ?>">Abonnement newsletter</a></li>
		</ul>
	</details>
	<?php
	return ob_get_clean();
};

get_header();
echo '<div class="wrap mciel-comptes">';
if ( function_exists( 'get_template_part' ) ) {
	get_template_part( 'template-parts/page-head', null, array(
		'eyebrow' => 'Administration',
		'title'   => 'Comptes et applications',
		'lead'    => 'Comptes de l\'annuaire du Synology : accès aux applications (Drive, Calendar, Chat…), groupes, expiration, suppression ; demandes de l\'inscription, abonnements et codes promo.',
		'crumbs'  => array( array( 'Mon compte', function_exists( 'mcie_profile_link' ) ? mcie_profile_link() : home_url( '/' ) ), array( 'Comptes et applications', '' ) ),
	) );
}

if ( ! mciel_comptes_can() ) {
	echo '<div class="notice err">Cette page est réservée aux administrateurs du site.</div></div>';
	get_footer();
	return;
}

$mciel_apps   = mciel_apps();
$mciel_conn   = mciel_connect( true );
$mciel_groups = is_wp_error( $mciel_conn ) ? array() : mciel_ldap_groups( $mciel_conn );
$mciel_wait_users = get_users( array( 'meta_key' => 'mciel_apps_attente', 'meta_compare' => 'EXISTS', 'number' => 200 ) );
$mciel_pend_cpt   = post_type_exists( 'mcie_inscription' ) ? count( get_posts( array( 'post_type' => 'mcie_inscription', 'post_status' => 'private', 'posts_per_page' => 99, 'fields' => 'ids', 'meta_key' => '_statut', 'meta_value' => 'attente' ) ) ) : 0;

$mciel_tabs = array(
	'comptes'      => array( 'Comptes', 'contact' ),
	'nouveaux'     => array( 'Nouveaux inscrits et abonnés', 'check' ),
	'demandes'     => array( 'Demandes' . ( $mciel_wait_users ? ' (' . count( $mciel_wait_users ) . ')' : '' ), 'alert' ),
	'abonnements'  => array( 'Abonnements', 'check' ),
	'expirations'  => array( 'Expirations', 'clock' ),
	'applications' => array( 'Applications et groupes', 'apps' ),
	'groupes'      => array( 'Groupes', 'contact' ),
	'serveurs'     => array( 'Serveurs LDAP', 'apps' ),
	'promos'       => array( 'Codes promo et validité', 'tag' ),
);
echo '<nav class="mciel-tabs" aria-label="Rubriques">';
foreach ( $mciel_tabs as $k => $t ) {
	printf( '<a href="%s" class="%s"%s>%s<span>%s</span></a>', esc_url( mciel_comptes_url( array( 'onglet' => $k ) ) ), $mciel_tab === $k && ! $mciel_uid ? 'on' : '', $mciel_tab === $k && ! $mciel_uid ? ' aria-current="page"' : '', $mciel_ico( $t[1] ), esc_html( $t[0] ) ); // phpcs:ignore
}
echo '</nav>';

if ( $mciel_flash ) { printf( '<div class="notice %s" role="status">%s</div>', esc_attr( $mciel_flash[0] ), esc_html( $mciel_flash[1] ) ); }
$mciel_rapport = get_transient( 'mciel_force_rapport_' . get_current_user_id() );
if ( $mciel_rapport ) {
	delete_transient( 'mciel_force_rapport_' . get_current_user_id() );
	echo '<details class="panel mciel-rapport" open><summary><b>Rapport de la suppression forcée</b></summary><ul>';
	foreach ( (array) $mciel_rapport as $l ) { echo '<li class="' . ( false !== strpos( $l, 'ÉCHEC' ) || 0 === strpos( $l, 'Refusé' ) ? 'is-err' : '' ) . '">' . esc_html( $l ) . '</li>'; }
	echo '</ul></details>';
}
if ( is_wp_error( $mciel_conn ) ) {
	echo '<div class="notice err">Annuaire injoignable : ' . esc_html( $mciel_conn->get_error_message() ) . '. Vérifiez Réglages &gt; MCIE LDAP (compte d\'administration).</div>';
}

/* Pastilles des applications d'un compte */
$mciel_pills = function ( $uid, $dn ) use ( $mciel_apps, $mciel_groups ) {
	$mine = mciel_user_groups( $mciel_groups, $uid, $dn );
	$h    = '';
	foreach ( $mciel_apps as $a ) {
		$exists = isset( $mciel_groups[ $a['cn'] ] );
		$on     = in_array( $a['cn'], $mine, true );
		$cls    = ! $exists ? 'na' : ( $on ? 'on' : 'off' );
		$tip    = ! $exists ? 'groupe ' . $a['cn'] . ' absent : accès selon DSM' : ( $on ? 'autorisée' : 'non autorisée' );
		$h     .= '<span class="mciel-pill ' . $cls . '" title="' . esc_attr( $a['name'] . ' : ' . $tip ) . '">' . esc_html( preg_replace( '/^Synology\s+/i', '', $a['name'] ) ) . '</span>';
	}
	return $h;
};

/* ================= Fiche d'un compte ================= */
if ( $mciel_uid && ! is_wp_error( $mciel_conn ) ) {
	$mciel_l = mciel_comptes_list( $mciel_conn, $mciel_uid );
	$mciel_c = $mciel_l[ $mciel_uid ] ?? null;
	echo '<p><a class="btn" href="' . esc_url( mciel_comptes_url() ) . '">← Tous les comptes</a></p>';
	if ( ! $mciel_c ) {
		echo '<div class="notice err">Compte introuvable dans l\'annuaire.</div>';
	} else {
		$mine = mciel_user_groups( $mciel_groups, $mciel_uid, $mciel_c['dn'] );
		$prot = mciel_compte_protege( $mciel_uid, $mciel_c['dn'], $mciel_groups );
		$wp   = mciel_wp_user_for( $mciel_uid );
		$wait = $wp ? array_filter( (array) get_user_meta( $wp->ID, 'mciel_apps_attente', true ) ) : array();
		?>
		<section class="panel mciel-fiche">
			<div class="mciel-who">
				<?php echo $wp && function_exists( 'mcie_avatar_html' ) ? mcie_avatar_html( $wp, 'big' ) : ''; // phpcs:ignore ?>
				<div><h2><?php echo esc_html( $mciel_c['nom'] ); ?></h2>
				<p><code><?php echo esc_html( $mciel_uid ); ?></code> · <?php echo esc_html( $mciel_c['mail'] ?: 'pas d\'e-mail' ); ?> ·
				<?php echo $mciel_c['off'] ? '<span class="mciel-state off">Désactivé' . ( $wp && get_user_meta( $wp->ID, 'mciel_essai_desactive', true ) ? ' (fin d\'essai)' : '' ) . '</span>' : '<span class="mciel-state on">Actif</span>'; ?>
				<?php echo $wp ? '' : ' · <span class="muted">jamais connecté au site</span>'; ?>
				<?php if ( $mciel_c['expire'] ) : ?> · <span class="mciel-state essai">Expire le <?php echo esc_html( wp_date( 'd/m/Y', $mciel_c['expire'] ) ); ?><?php echo $wp && get_user_meta( $wp->ID, 'mciel_essai_fin', true ) ? ' (essai gratuit)' : ''; ?></span><?php endif; ?></p>
				<?php if ( $mciel_c['desc'] ) : ?><p class="muted"><?php echo esc_html( $mciel_c['desc'] ); ?></p><?php endif; ?>
				<?php if ( $wp && get_user_meta( $wp->ID, 'mciel_code_promo', true ) ) : ?><p class="muted">Inscrit avec le code promo <code><?php echo esc_html( get_user_meta( $wp->ID, 'mciel_code_promo', true ) ); ?></code></p><?php endif; ?>
				</div>
			</div>
			<?php if ( $prot ) : ?><div class="notice warn">Compte protégé (<?php echo esc_html( $prot ); ?>) : état et groupes se gèrent dans DSM. Les applications restent modifiables.</div><?php endif; ?>
			<?php if ( $wait ) : ?>
			<form method="post" class="notice warn mciel-wait"><?php $mciel_form( 'accorder', $mciel_uid ); ?>
				<span>Applications demandées à l'inscription : <b><?php echo esc_html( implode( ', ', $wait ) ); ?></b></span>
				<label><input type="checkbox" name="prevenir" value="1" checked> prévenir par e-mail</label>
				<button class="btn primary">Accorder</button>
				<button class="btn danger-outline" name="do" value="refuser">Refuser</button>
			</form>
			<?php endif; ?>

			<?php
			$mciel_ie = array( 'givenname' => '', 'sn' => '' );
			$mciel_sr = @ldap_read( $mciel_conn, $mciel_c['dn'], '(objectClass=*)', array( 'givenname', 'sn' ) ); // phpcs:ignore
			$mciel_ee = $mciel_sr ? ldap_get_entries( $mciel_conn, $mciel_sr ) : array();
			$mciel_pn = trim( (string) ( $mciel_ee[0]['givenname'][0] ?? '' ) ) ?: ( $wp ? (string) $wp->first_name : '' );
			$mciel_nm = trim( (string) ( $mciel_ee[0]['sn'][0] ?? '' ) ) ?: ( $wp ? (string) $wp->last_name : '' );
			?>
			<form method="post" class="card" id="mciel-identite" autocomplete="off"><?php $mciel_form( 'identite', $mciel_uid ); ?>
				<h3>Identité et mot de passe</h3>
				<div class="mciel-two">
					<label>Prénom<input name="prenom" value="<?php echo esc_attr( $mciel_pn ); ?>"></label>
					<label>Nom<input name="nom" value="<?php echo esc_attr( $mciel_nm ); ?>"></label>
					<label>Identifiant<input name="nouvel_uid" value="<?php echo esc_attr( $mciel_uid ); ?>"<?php echo $prot ? ' disabled' : ''; ?> autocapitalize="none"><?php echo $prot ? '<small class="muted">Non modifiable : ' . esc_html( $prot ) . '.</small>' : '<small class="muted">Le dossier personnel du NAS garde son ancien nom.</small>'; ?></label>
					<label>Adresse e-mail<input type="email" name="mail" value="<?php echo esc_attr( $mciel_c['mail'] ); ?>"></label>
					<label>École<?php
						$mciel_eco = $wp ? ( function_exists( 'mcie_ecole_get' ) ? mcie_ecole_get( $wp->ID ) : (string) get_user_meta( $wp->ID, 'mcie_ecole', true ) ) : '';
						if ( function_exists( 'mcie_ecole_field' ) ) { echo mcie_ecole_field( 'ecole', $mciel_eco, 'mciel-ecole', ! $wp ); } // phpcs:ignore
						else { echo '<input name="ecole" value="' . esc_attr( $mciel_eco ) . '" placeholder="ESUP Paris"' . ( $wp ? '' : ' disabled' ) . '>'; } // phpcs:ignore
						?><small class="muted"><?php echo $wp ? 'Les élèves d\'une école qui m\'appartient ont un accès gratuit pendant 2 ans après l\'inscription.' : 'Disponible après la première connexion du compte au site.'; ?></small><?php if ( function_exists( 'mcie_ecole_mienne_field' ) ) { echo mcie_ecole_mienne_field( $wp ? $wp->ID : 0, 'mciel-ecole-mienne', ! $wp ); } // phpcs:ignore ?></label>
					<label>Promotion<?php if ( function_exists( 'mcie_promo_field' ) ) { echo mcie_promo_field( 'promo', $wp ? $wp->ID : 0, 'mciel-promo', ! $wp ); } // phpcs:ignore ?><small class="muted">Mêmes choix que le formulaire d'inscription (SISR 1, SISR 2…).</small></label>
					<label>Entreprise<?php /* 1.41.0 */
						$mciel_ent = $wp && function_exists( 'mciel_entreprise_get' ) ? mciel_entreprise_get( $wp->ID ) : '';
						if ( function_exists( 'mcie_entreprise_champ' ) ) { mcie_entreprise_champ( 'entreprise', $mciel_ent, 'mciel-entreprise', ! $wp ); }
						else { echo '<input name="entreprise" value="' . esc_attr( $mciel_ent ) . '" placeholder="Pas d\'entreprise"' . ( $wp ? '' : ' disabled' ) . '>'; } // phpcs:ignore
						?><small class="muted">Attribut « o » de l'annuaire, groupes « entreprises » et « entreprise-&lt;nom&gt; ». Vide = pas d'entreprise.</small></label>
				</div>
				<div class="mciel-two">
					<label>Nouveau mot de passe<span class="mciel-passwrap"><input type="password" name="pass" id="mciel-pass" autocomplete="new-password"><button type="button" class="btn" id="mciel-pass-show" aria-controls="mciel-pass mciel-pass2" aria-pressed="false">Afficher</button></span></label>
					<label>Confirmer le mot de passe<input type="password" name="pass2" id="mciel-pass2" autocomplete="new-password"><small class="muted" id="mciel-pass-msg" role="status"></small></label>
				</div>
				<p class="muted"><small>Laissez vide pour ne pas le changer. S'il est modifié, un lien « mot de passe oublié » est envoyé à l'adresse e-mail du compte.</small></p>
				<script>(function(){var a=document.getElementById('mciel-pass'),b=document.getElementById('mciel-pass2'),t=document.getElementById('mciel-pass-show'),m=document.getElementById('mciel-pass-msg');if(!a){return;}t.addEventListener('click',function(){var on=a.type==='password';a.type=b.type=on?'text':'password';t.textContent=on?'Masquer':'Afficher';t.setAttribute('aria-pressed',on?'true':'false');});function chk(){if(!b.value){m.textContent='';b.setCustomValidity('');return;}var ok=a.value===b.value;m.textContent=ok?'Les mots de passe correspondent.':'Les mots de passe ne correspondent pas.';b.setCustomValidity(ok?'':'Les mots de passe ne correspondent pas.');}a.addEventListener('input',chk);b.addEventListener('input',chk);a.form.addEventListener('submit',function(e){if(a.value!==b.value){e.preventDefault();b.setCustomValidity('Les mots de passe ne correspondent pas.');b.reportValidity();}});})();</script>
				<p><button class="btn primary">Enregistrer</button></p>
			</form>

			<div class="mciel-grid">
				<form method="post" class="card" id="mciel-apps"><?php $mciel_form( 'apps', $mciel_uid ); ?>
					<h3>Applications Synology</h3>
					<p>Cocher une application ajoute le compte à son groupe ; DSM n'ouvre l'application qu'aux membres du groupe. Par défaut tout le monde a toutes les applications ; une application décochée ici à la demande de la personne reste retirée.</p>
					<label class="mciel-all"><input type="checkbox" data-all="apps"> Tout sélectionner</label>
					<ul class="mciel-checks" data-group="apps">
					<?php foreach ( $mciel_apps as $a ) : $ex = isset( $mciel_groups[ $a['cn'] ] ); ?>
						<li><label><input type="checkbox" name="apps[]" value="<?php echo esc_attr( $a['name'] ); ?>"<?php checked( in_array( $a['cn'], $mine, true ) ); ?>>
						<span><?php echo esc_html( $a['name'] ); ?><small><code><?php echo esc_html( $a['cn'] ); ?></code><?php echo $ex ? '' : ' — groupe créé au premier accès'; ?></small></span></label></li>
					<?php endforeach; ?>
					<?php if ( ! $mciel_apps ) : ?><li class="muted">Aucune application Synology dans la liste du thème (Apparence &gt; Personnaliser &gt; Applications).</li><?php endif; ?>
					</ul>
					<p><button class="btn primary">Enregistrer les accès</button></p>
				</form>

				<?php $mciel_nls = mciel_nl_statut( $mciel_c['mail'] ); ?>
				<form method="post" class="card" id="mciel-newsletter"><?php $mciel_form( 'newsletter_compte', $mciel_uid ); ?>
					<h3>Abonnement newsletter</h3>
					<?php if ( null === $mciel_nls ) : ?>
						<p class="muted">Aucune extension newsletter active (installez MCIE Newsletter).</p>
					<?php else : ?>
						<p><?php echo 'actif' === $mciel_nls ? '<span class="mciel-state on">Abonné(e)</span>' : ( 'attente' === $mciel_nls ? '<span class="mciel-state essai">En attente de confirmation</span>' : '<span class="mciel-state off">Non abonné(e)</span>' ); ?> <small class="muted"><?php echo esc_html( $mciel_c['mail'] ?: 'pas d\'adresse e-mail' ); ?></small></p>
						<p><?php if ( 'actif' === $mciel_nls ) : ?><button class="btn danger-outline" name="nl" value="off">Désabonner</button><?php else : ?><button class="btn primary" name="nl" value="on"<?php disabled( '' === (string) $mciel_c['mail'] ); ?>>Abonner</button><?php endif; ?></p>
					<?php endif; ?>
				</form>
				<form method="post" class="card" id="mciel-groupes"><?php $mciel_form( 'groupes', $mciel_uid ); ?>
					<h3>Groupes de l'annuaire</h3>
					<p>Les groupes donnent aussi les rôles du site (Assistance, Kanban…). Les groupes protégés se gèrent dans DSM.</p>
					<ul class="mciel-checks mciel-scroll">
					<?php
					$app_cns = wp_list_pluck( $mciel_apps, 'cn' );
					$prin    = strtolower( (string) mciel_opt( 'groupe_principal' ) );
					foreach ( $mciel_groups as $cn => $g ) :
						if ( in_array( $cn, $app_cns, true ) ) { continue; }
						$lock = $prot || mciel_group_protected( $cn ) || $cn === $prin;
						?>
						<li><label<?php echo $lock ? ' class="locked"' : ''; ?>><input type="checkbox" name="groupes[]" value="<?php echo esc_attr( $cn ); ?>"<?php checked( in_array( $cn, $mine, true ) ); disabled( $lock ); ?>>
						<span><?php echo esc_html( $cn ); ?><small><?php echo esc_html( count( $g[3] ) . ' membre(s)' . ( mciel_group_protected( $cn ) ? ' · protégé' : '' ) . ( $cn === $prin ? ' · groupe principal' : '' ) ); ?></small></span></label></li>
					<?php endforeach; ?>
					</ul>
					<?php if ( ! $prot ) : ?><div class="mciel-newgrp">
						<label>+ Nouveau groupe <small>créé dans l'annuaire du Synology puis ajouté au compte · plusieurs noms séparés par des virgules (ex. sio2-sisr, projet-web)</small><input name="nouveaux_groupes" autocomplete="off" spellcheck="false" placeholder="nom-du-groupe" data-newgrp></label>
						<label>Description <small>facultative, visible dans DSM</small><input name="groupe_desc" autocomplete="off" placeholder="Ex. Étudiants BTS SIO 2 SISR"></label>
						<p class="muted mciel-newgrp-apercu" data-newgrp-apercu hidden></p>
					</div><?php endif; ?>
					<p><button class="btn primary"<?php disabled( (bool) $prot ); ?>>Enregistrer les groupes</button> <a class="btn" href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'groupes' ) ) ); ?>">Renommer ou supprimer des groupes</a></p>
				</form>

				<?php
				$mciel_moi   = strtolower( wp_get_current_user()->user_login ) === strtolower( $mciel_uid );
				$mciel_gadm  = '';
				foreach ( array( 'administrators', 'administrateurs', 'admin' ) as $mciel_cn ) { if ( isset( $mciel_groups[ $mciel_cn ] ) ) { $mciel_gadm = $mciel_cn; break; } }
				$mciel_nas   = $mciel_gadm && in_array( $mciel_gadm, $mine, true );
				$mciel_siteA = $wp && in_array( 'administrator', (array) $wp->roles, true );
				$mciel_lock  = $mciel_moi || strtolower( $mciel_c['dn'] ) === strtolower( mciel_dn( 'admin_dn' ) ) || ! current_user_can( 'manage_options' );
				?>
				<form method="post" class="card mciel-admin-card"><?php $mciel_form( 'admin', $mciel_uid ); ?>
					<h3>Administrateur</h3>
					<p>Donne les droits d'administration du site et, si besoin, du NAS Synology.</p>
					<ul class="mciel-checks">
						<li><label<?php echo $mciel_lock ? ' class="locked"' : ''; ?>><input type="checkbox" name="site_admin" value="1"<?php checked( $mciel_siteA ); disabled( $mciel_lock ); ?>>
						<span>Administrateur du site<small>gestion des comptes, abonnements, contenus, assistance et réglages<?php echo $wp ? '' : ' — le compte du site sera créé'; ?></small></span></label></li>
						<li><label<?php echo $mciel_lock || ! $mciel_gadm ? ' class="locked"' : ''; ?>><input type="checkbox" name="nas_admin" value="1" data-nas-admin<?php checked( $mciel_nas ); disabled( $mciel_lock || ! $mciel_gadm ); ?>>
						<span>Administrateur du NAS Synology<small><?php echo $mciel_gadm ? 'groupe « ' . esc_html( $mciel_gadm ) . ' » : contrôle total de DSM et de toutes les données' : 'groupe des administrateurs introuvable'; ?></small></span></label></li>
					</ul>
					<p class="mciel-nas-conf" hidden><label>Pour confirmer les droits NAS, recopiez l'identifiant <code><?php echo esc_html( $mciel_uid ); ?></code><input name="confirmer" autocomplete="off" spellcheck="false"></label></p>
					<?php if ( $mciel_moi ) : ?><p class="muted">Vous ne pouvez pas modifier vos propres droits.</p><?php endif; ?>
					<p><button class="btn primary"<?php disabled( $mciel_lock ); ?>>Enregistrer les droits</button></p>
				</form>
				<script>(function(){var f=document.querySelector('.mciel-admin-card');if(!f){return;}var n=f.querySelector('[data-nas-admin]'),c=f.querySelector('.mciel-nas-conf');if(!n||!c){return;}var d=n.checked;n.addEventListener('change',function(){c.hidden=!(n.checked&&!d);});})();</script>
			</div>

			<?php
			$mciel_exp_ts = (int) $mciel_c['expire'];
			$mciel_exp_or = '';
			if ( $wp && get_user_meta( $wp->ID, 'mciel_essai_fin', true ) ) { $mciel_exp_or = 'fin de l\'essai gratuit'; }
			elseif ( $wp && function_exists( 'mcie_abo_get' ) && ( $mciel_ab = mcie_abo_get( $wp->ID ) ) && 'actif' === ( $mciel_ab['statut'] ?? '' ) ) { $mciel_exp_or = 'fin de la période d\'abonnement payée'; }
			elseif ( $wp && get_user_meta( $wp->ID, 'mciel_expire_le', true ) ) { $mciel_exp_or = 'date fixée par un administrateur ou une règle de validité'; }
			?>
			<div class="mciel-grid">
				<form method="post" class="card mciel-exp"><?php $mciel_form( 'expiration', $mciel_uid ); ?>
					<h3>Expiration du compte</h3>
					<p class="mciel-exp-etat"><?php echo $mciel_c['off'] ? '<span class="mciel-state off">Désactivé</span>' : '<span class="mciel-state ' . ( $mciel_exp_ts ? 'essai' : 'on' ) . '">' . esc_html( mciel_exp_texte( $mciel_exp_ts ) ) . '</span>'; ?>
					<?php if ( $mciel_exp_or ) : ?><br><small class="muted">Origine : <?php echo esc_html( $mciel_exp_or ); ?>.</small><?php endif; ?></p>
					<p class="muted">À la date prévue (fin de journée), le compte est désactivé sur le site, le NAS et les applications. Ses fichiers sont conservés ; une nouvelle date dans le futur le réactive.</p>
					<p class="mciel-chips">
						<?php foreach ( mciel_exp_raccourcis() as $k => $l ) : ?><button class="btn" name="exp_quoi" value="<?php echo esc_attr( $k ); ?>"<?php disabled( (bool) $prot ); ?> title="<?php echo esc_attr( 'À partir de ' . ( $mciel_exp_ts > time() ? 'la date prévue' : 'aujourd\'hui' ) ); ?>"><?php echo esc_html( $l ); ?></button><?php endforeach; ?>
					</p>
					<p class="mciel-inline"><label for="mciel-exp-date">Date précise</label>
						<input id="mciel-exp-date" type="date" name="exp_date" value="<?php echo esc_attr( $mciel_exp_ts ? wp_date( 'Y-m-d', $mciel_exp_ts ) : '' ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
						<button class="btn primary" name="exp_quoi" value="date"<?php disabled( (bool) $prot ); ?>>Appliquer</button></p>
					<p class="mciel-chips">
						<button class="btn" name="exp_quoi" value="aucune"<?php disabled( (bool) $prot || ( ! $mciel_exp_ts && ! $mciel_c['off'] ) ); ?>>Sans expiration</button>
						<button class="btn danger-outline" name="exp_quoi" value="maintenant"<?php disabled( (bool) $prot || $mciel_c['off'] ); ?> onclick="return confirm('Faire expirer ce compte maintenant ? Il sera désactivé tout de suite.');">Expirer maintenant</button>
					</p>
					<?php $mciel_exp_mail = $mciel_c['mail'] ? $mciel_c['mail'] : ( $wp ? $wp->user_email : '' ); /* 1.39.2 : coché par défaut sur tous les comptes */ ?>
					<label><input type="checkbox" name="prevenir" value="1"<?php checked( (bool) $mciel_exp_mail ); disabled( ! $mciel_exp_mail ); ?>> prévenir la personne par e-mail de la nouvelle date<?php echo $mciel_exp_mail ? ' (' . esc_html( $mciel_exp_mail ) . ')' : ' — aucune adresse e-mail pour ce compte'; ?></label>
					<?php if ( $mciel_exp_or && false === strpos( $mciel_exp_or, 'administrateur' ) ) : ?><p class="muted mciel-small">Note : un paiement d'abonnement ou un nouvel essai réécrit la date d'expiration.</p><?php endif; ?>
				</form>

				<form method="post" class="card mciel-danger" onsubmit="return confirm('Supprimer définitivement ce compte ? Cette action est irréversible.');"><?php $mciel_form( 'supprimer', $mciel_uid ); ?>
					<h3>Supprimer le compte</h3>
					<p class="muted">Suppression définitive et irréversible. Pour suspendre l'accès sans rien perdre, préférez « Désactiver le compte » ou une date d'expiration.</p>
					<label class="mciel-switch"><input type="checkbox" name="forcer" value="1" data-forcer<?php disabled( (bool) $prot ); ?>> Forcer la suppression <small>Synology et autres serveurs LDAP : retire le compte de tous les groupes, supprime l'entrée et ses sous-entrées, continue malgré les erreurs, et supprime le compte du site même si l'annuaire ne le trouve plus.</small></label>
					<div data-si-forcer hidden><?php mciel_force_cases( (bool) $wp ); ?></div>
					<ul class="mciel-checks" data-si-normal>
						<li><label><input type="checkbox" name="suppr_ldap" value="1" checked<?php disabled( (bool) $prot ); ?>><span>Supprimer de l'annuaire du Synology<small>Plus de connexion au NAS ni aux applications ; le compte est retiré de tous ses groupes. Son dossier personnel (homes) reste sur le NAS : supprimez-le dans File Station si besoin.</small></span></label></li>
						<li><label><input type="checkbox" name="suppr_site" value="1" checked<?php disabled( (bool) $prot ); ?>><span>Supprimer le compte du site<small><?php echo $wp ? 'Profil, abonnement, préférences. Les tickets d\'assistance restent dans l\'historique.' : 'Ce compte ne s\'est jamais connecté au site : rien à supprimer côté site.'; ?></small></span></label></li>
					</ul>
					<?php if ( $wp ) : ?>
					<fieldset class="mciel-radios"><legend>Ses contenus sur le site (articles, pages, fichiers)</legend>
						<label><input type="radio" name="contenus" value="moi" checked> me les attribuer</label>
						<label><input type="radio" name="contenus" value="suppr"> les supprimer</label>
					</fieldset>
					<?php endif; ?>
					<label><input type="checkbox" name="prevenir" value="1"<?php disabled( ! $mciel_c['mail'] ); ?>> prévenir la personne par e-mail<?php echo $mciel_c['mail'] ? ' (' . esc_html( $mciel_c['mail'] ) . ')' : ''; ?></label>
					<p class="mciel-inline"><label for="mciel-conf">Recopiez l'identifiant <code><?php echo esc_html( $mciel_uid ); ?></code></label>
						<input id="mciel-conf" name="confirmer" autocomplete="off" spellcheck="false" required pattern="<?php echo esc_attr( preg_quote( $mciel_uid, '/' ) ); ?>" data-attendu="<?php echo esc_attr( $mciel_uid ); ?>"<?php disabled( (bool) $prot ); ?>>
						<button class="btn danger" data-suppr disabled>Supprimer le compte</button></p>
					<?php if ( $prot ) : ?><p class="notice warn">Compte protégé (<?php echo esc_html( $prot ); ?>) : suppression dans DSM uniquement.</p><?php endif; ?>
				</form>
			</div>

			<div class="mciel-actions">
				<form method="post"><?php $mciel_form( 'reset', $mciel_uid ); ?><button class="btn"<?php disabled( ! $wp ); ?>>Envoyer un lien de nouveau mot de passe</button></form>
				<?php if ( $mciel_c['expire'] && ! $mciel_c['off'] ) : ?>
				<form method="post"><?php $mciel_form( 'permanent', $mciel_uid ); ?><button class="btn primary"<?php disabled( (bool) $prot ); ?>>Rendre le compte permanent</button></form>
				<?php endif; ?>
				<?php if ( $mciel_c['off'] ) : ?>
				<form method="post"><?php $mciel_form( 'activer', $mciel_uid ); ?><button class="btn primary"<?php disabled( (bool) $prot ); ?>>Réactiver le compte</button></form>
				<?php else : ?>
				<form method="post" onsubmit="return confirm('Désactiver ce compte ? La personne ne pourra plus se connecter au site, au NAS ni aux applications.');"><?php $mciel_form( 'desactiver', $mciel_uid ); ?><button class="btn danger-outline"<?php disabled( (bool) $prot ); ?>>Désactiver le compte</button></form>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

/* ================= Liste des comptes ================= */
} elseif ( 'comptes' === $mciel_tab ) {
	$mciel_list = is_wp_error( $mciel_conn ) ? array() : mciel_comptes_list( $mciel_conn, $mciel_q );
	?>
	<?php do_action( 'mciel_comptes_panneaux', $mciel_form ); /* 1.41.0 : comptes d'envoi, groupes entreprise / école */ ?>
	<form method="post" class="panel"><?php $mciel_form( 'newsletter_tous', '', 'comptes' ); ?>
		<h2>Newsletter : abonner tout le monde</h2>
		<p class="muted">Abonne chaque compte de l'annuaire LDAP et du site à la newsletter (tous les thèmes). Les personnes désinscrites volontairement ne sont jamais réinscrites.</p>
		<p><label><input type="checkbox" name="prevenir" value="1" checked> Prévenir chaque nouvel abonné par e-mail (avec le lien de désinscription)</label></p>
		<p><button class="btn primary" onclick="return confirm('Abonner tous les comptes à la newsletter ?')">Abonner tout le monde à la newsletter</button></p>
	</form>
	<form class="mciel-search" method="get" action="<?php echo esc_url( mciel_comptes_url() ); ?>" role="search">
		<?php if ( ! get_option( 'permalink_structure' ) ) : ?><input type="hidden" name="mciel_comptes" value="1"><?php endif; ?>
		<label class="screen-reader-text" for="mciel-q">Rechercher un compte</label>
		<input id="mciel-q" type="search" name="q" value="<?php echo esc_attr( $mciel_q ); ?>" placeholder="Nom, identifiant ou e-mail">
		<button class="btn primary">Rechercher</button>
		<span class="muted"><?php echo esc_html( count( $mciel_list ) . ' compte(s)' . ( 300 <= count( $mciel_list ) ? ' — affinez la recherche' : '' ) ); ?></span>
	</form>
	<details class="panel mciel-creer"<?php echo isset( $_GET['creer'] ) ? ' open' : ''; // phpcs:ignore ?>>
		<summary class="btn primary">+ Créer un compte</summary>
		<form method="post" class="mciel-creer-form"><?php $mciel_form( 'creer_compte', '', 'comptes' ); ?>
			<h2>Nouveau compte</h2>
			<p class="muted">Le compte est créé dans l'annuaire LDAP du Synology et sur le site, avec ses applications, ses groupes et ses droits, en une seule fois.</p>
			<fieldset><legend>1. Identité</legend>
				<div class="mciel-f3">
					<p><label>Prénom<input name="prenom" required autocomplete="off" data-cc-prenom></label></p>
					<p><label>Nom<input name="nom" required autocomplete="off" data-cc-nom></label></p>
					<p><label>Identifiant <small>prenom.nom, rempli automatiquement</small><input name="login" pattern="[a-z][a-z0-9._\-]{2,31}" autocomplete="off" spellcheck="false" data-cc-login></label></p>
					<p><label>Adresse e-mail<input type="email" name="email" required autocomplete="off"></label></p>
					<p><label>Mot de passe <small>vide = la personne le choisit via le lien reçu par e-mail</small><input type="password" name="pass" autocomplete="new-password"></label></p>
					<p><label>Expiration <small>vide = compte permanent</small><input type="date" name="expire"></label></p>
					<p><label>École <small>groupes « ecoles » et « etab-… »</small><?php if ( function_exists( 'mcie_ecole_field' ) ) { echo mcie_ecole_field( 'structure', '', 'mciel-cc-ecole', false ); } else { echo '<input name="structure" autocomplete="off">'; } // phpcs:ignore ?></label></p>
					<p><label>Entreprise <small>groupes « entreprises » et « entreprise-… »</small><?php if ( function_exists( 'mcie_entreprise_champ' ) ) { mcie_entreprise_champ( 'entreprise', '', 'mciel-cc-entreprise' ); } else { echo '<input name="entreprise" autocomplete="off" placeholder="Pas d\'entreprise">'; } ?></label></p>
				</div>
				<label class="mciel-chip"><input type="checkbox" name="envoyer_lien" value="1" checked> Envoyer à la personne le lien pour choisir son mot de passe</label>
			</fieldset>
			<fieldset><legend>2. Applications Synology</legend>
				<label class="mciel-all"><input type="checkbox" data-all="cc-apps" checked> Tout sélectionner</label>
				<ul class="mciel-checks" data-group="cc-apps">
				<?php foreach ( $mciel_apps as $a ) : ?><li><label><input type="checkbox" name="apps[]" value="<?php echo esc_attr( $a['name'] ); ?>" checked><span><?php echo esc_html( $a['name'] ); ?><small><code><?php echo esc_html( $a['cn'] ); ?></code></small></span></label></li><?php endforeach; ?>
				</ul>
			</fieldset>
			<fieldset><legend>3. Niveau et droits</legend>
				<?php $mciel_n3ok = current_user_can( 'manage_options' ) || current_user_can( 'mcie_dev_web' ) || current_user_can( 'mciea_kb_niveau_3' ); ?>
				<p><label>Rôle du compte <select name="niveau" data-cc-niveau>
					<option value="">Utilisateur</option>
					<option value="mciea_tech_n1">Niveau 1 – Technicien</option>
					<option value="mciea_tech_n2">Niveau 2 – Administrateur Utilisateurs et applications (gère uniquement les comptes)</option>
					<?php if ( $mciel_n3ok ) : ?>
					<option value="n3_systeme">Niveau 3 – Système et réseau Synology</option>
					<option value="n3_wordpress">Niveau 3 – Administrateur WordPress</option>
					<?php endif; ?>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<option value="site_admin">Administrateur du site</option>
					<option value="nas_admin">Administrateur Synology (contrôle total de DSM)</option>
					<?php endif; ?>
				</select></label></p>
				<p class="muted mciel-small">Groupes du Synology : support-n1, support-n2, support-n3-systeme, support-n3-wordpress, administrators. Un niveau 2 n'est ni administrateur WordPress ni niveau 3.</p>
			</fieldset>
			<fieldset><legend>4. Groupes de l'annuaire</legend>
				<input type="search" class="mciel-grp-filtre" placeholder="Filtrer les groupes…" data-grp-filtre="cc-grp" aria-label="Filtrer les groupes">
				<ul class="mciel-checks mciel-scroll" data-group="cc-grp">
				<?php
				$mciel_app_cns = wp_list_pluck( $mciel_apps, 'cn' );
				$mciel_prin    = strtolower( (string) mciel_opt( 'groupe_principal' ) );
				foreach ( $mciel_groups as $cn => $g ) :
					if ( in_array( $cn, $mciel_app_cns, true ) || mciel_group_protected( $cn ) || $cn === $mciel_prin ) { continue; }
					?><li><label><input type="checkbox" name="groupes[]" value="<?php echo esc_attr( $cn ); ?>"><span><?php echo esc_html( $cn ); ?><small><?php echo esc_html( count( $g[3] ) . ' membre(s)' ); ?></small></span></label></li>
				<?php endforeach; ?>
				</ul>
				<div class="mciel-newgrp">
						<label>+ Nouveau groupe <small>créé dans l'annuaire du Synology puis ajouté au compte · plusieurs noms séparés par des virgules (ex. sio2-sisr, projet-web)</small><input name="nouveaux_groupes" autocomplete="off" spellcheck="false" placeholder="nom-du-groupe" data-newgrp></label>
						<label>Description <small>facultative, visible dans DSM</small><input name="groupe_desc" autocomplete="off" placeholder="Ex. Étudiants BTS SIO 2 SISR"></label>
						<p class="muted mciel-newgrp-apercu" data-newgrp-apercu hidden></p>
					</div>
			</fieldset>
			<fieldset><legend>5. Messagerie</legend><?php if ( function_exists( 'mciel_lot_champs_mail' ) ) { mciel_lot_champs_mail( true ); } ?></fieldset>
			<p class="mciel-actions"><button class="btn primary">Créer le compte, la boîte mail et activer les droits</button></p>
		</form>
	</details>
	<details class="panel mciel-creer"<?php echo isset( $_GET['lot'] ) ? ' open' : ''; // phpcs:ignore ?>>
		<summary class="btn">+ Créer plusieurs comptes (annuaire LDAP + site + boîtes mail)</summary>
		<form method="post" class="mciel-creer-form"><?php $mciel_form( 'creer_lot', '', 'comptes' ); ?>
			<h2>Créer plusieurs comptes en une fois</h2>
			<p class="muted">Pour chaque ligne : compte dans l'annuaire LDAP du Synology, compte du site, applications, groupes et boîte mail sur le serveur de messagerie. Identifiant prenom.nom (suffixe 2, 3… s'il est pris).</p>
			<fieldset><legend>1. Personnes</legend>
				<label>Une personne par ligne : <code>Prénom;Nom;E-mail;groupe1,groupe2;École;Entreprise</code> (groupes, école et entreprise facultatifs ; copier-coller depuis un tableur accepté)
				<textarea name="personnes" rows="8" required spellcheck="false" placeholder="Inès;Martin;ines.martin@exemple.fr;bts-sio-sisr1&#10;Karim;Benali;karim.benali@exemple.fr"></textarea></label>
				<div class="mciel-f3"><p><label>Groupes pour tous <small>séparés par des virgules, créés s'ils manquent</small><input name="groupes_lot" autocomplete="off" spellcheck="false" placeholder="bts-sio-sisr1"></label></p>
				<p><label>Expiration <small>vide = permanent</small><input type="date" name="expire"></label></p>
				<p><label>École pour tous <small>si la ligne n'en donne pas</small><?php if ( function_exists( 'mcie_ecole_field' ) ) { echo mcie_ecole_field( 'ecole_lot', '', 'mciel-lot-ecole', false ); } else { echo '<input name="ecole_lot" autocomplete="off">'; } // phpcs:ignore ?></label></p>
				<p><label>Entreprise pour tous <small>si la ligne n'en donne pas</small><?php if ( function_exists( 'mcie_entreprise_champ' ) ) { mcie_entreprise_champ( 'entreprise_lot', '', 'mciel-lot-entreprise' ); } else { echo '<input name="entreprise_lot" autocomplete="off" placeholder="Pas d\'entreprise">'; } ?></label></p></div>
				<label class="mciel-chip"><input type="checkbox" name="envoyer_lien" value="1" checked> Envoyer à chaque personne le lien pour choisir son mot de passe</label>
			</fieldset>
			<fieldset><legend>2. Applications Synology</legend>
				<label class="mciel-all"><input type="checkbox" data-all="lot-apps" checked> Tout sélectionner</label>
				<ul class="mciel-checks" data-group="lot-apps">
				<?php foreach ( $mciel_apps as $a ) : ?><li><label><input type="checkbox" name="apps[]" value="<?php echo esc_attr( $a['name'] ); ?>" checked><span><?php echo esc_html( $a['name'] ); ?></span></label></li><?php endforeach; ?>
				</ul>
			</fieldset>
			<fieldset><legend>3. Messagerie</legend><?php if ( function_exists( 'mciel_lot_champs_mail' ) ) { mciel_lot_champs_mail( true ); } ?></fieldset>
			<p class="mciel-actions"><button class="btn primary">Créer les comptes LDAP, les comptes du site et les boîtes mail</button></p>
		</form>
	</details>
	<script>(function(){function norm(s){return s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim().replace(/[^a-z0-9._-]+/g,'-').replace(/^[-._]+|[-._]+$/g,'');}
	document.addEventListener('change',function(e){var t=e.target;if(!t.matches||!t.matches('[data-cc-niveau]')){return;}var f=t.form,n2=t.value==='mciea_tech_n2',sa=f.querySelector('[data-site-admin] input'),no=f.querySelector('[data-n2-note]');if(sa){if(n2){sa.checked=false;}sa.disabled=n2;sa.parentNode.style.opacity=n2?.5:'';}if(no){no.hidden=!n2;}});
	document.addEventListener('input',function(e){var t=e.target;
		if(t.matches&&t.matches('[data-newgrp]')){var box=t.closest('.mciel-newgrp'),ap=box&&box.querySelector('[data-newgrp-apercu]');if(!ap){return;}var l=t.value.split(/[,;\n]+/).map(norm).filter(Boolean);ap.hidden=!l.length;ap.textContent=l.length?'Sera créé ou ajouté : '+l.join(', '):'';}
		if(t.matches&&t.matches('[data-grp-filtre]')){var q=norm(t.value),ul=document.querySelector('[data-group="'+t.getAttribute('data-grp-filtre')+'"]');if(!ul){return;}ul.querySelectorAll('li').forEach(function(li){li.hidden=q&&li.textContent.toLowerCase().indexOf(q)<0;});}
	});})();</script>
	<script>(function(){var p=document.querySelector('[data-cc-prenom]'),n=document.querySelector('[data-cc-nom]'),l=document.querySelector('[data-cc-login]');if(!p||!n||!l){return;}var touche=false;l.addEventListener('input',function(){touche=l.value!=='';});function f(s){return s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'');}function maj(){if(touche){return;}var a=f(p.value),b=f(n.value);l.value=a&&b?(a+'.'+b).slice(0,32):'';}p.addEventListener('input',maj);n.addEventListener('input',maj);})();</script>
<script>(function(){function pos(d){var u=d.querySelector('ul'),s=d.querySelector('summary');if(!u||!s){return;}var r=s.getBoundingClientRect(),w=u.offsetWidth||220,h=u.offsetHeight||240;u.style.left=Math.max(8,Math.min(r.right-w,window.innerWidth-w-8))+'px';u.style.top=(r.bottom+h+8>window.innerHeight&&r.top>h+8?r.top-h-6:r.bottom+6)+'px';}
function fermer(sauf){document.querySelectorAll('details.mciel-menu[open]').forEach(function(d){if(d!==sauf){d.removeAttribute('open');}});}
document.addEventListener('toggle',function(e){var d=e.target;if(d.matches&&d.matches('details.mciel-menu')&&d.open){fermer(d);pos(d);}},true);
document.addEventListener('click',function(e){if(!e.target.closest||!e.target.closest('details.mciel-menu')){fermer(null);}});
window.addEventListener('scroll',function(){fermer(null);},true);window.addEventListener('resize',function(){fermer(null);});})();</script>
	<?php /* 1.39.0 : bouton « École ESUP Paris pour tous » retiré (règle ESUP supprimée) */ ?>
	<?php if ( function_exists( 'mciel_lot_afficher_rapport' ) ) { mciel_lot_afficher_rapport(); } ?>
	<?php if ( $mciel_list ) : ?>
	<form method="post" id="mciel-lot-comptes" class="mciel-lot" onsubmit="var n=document.querySelectorAll('.mciel-lot-cb:checked').length;if(!n){alert('Cochez au moins un compte.');return false;}return confirm('Appliquer l\'action à '+n+' compte(s) ?');"><?php $mciel_form( 'lot_comptes', '', 'comptes' ); ?>
		<button type="button" class="btn" data-lot-tout>Tout sélectionner (<?php echo (int) count( $mciel_list ); ?>)</button>
		<button type="button" class="btn" data-lot-rien>Tout désélectionner</button>
		<b data-lot-compte>0 compte coché</b>
		<label for="mciel-lot-action"><b>Pour les comptes cochés :</b></label>
		<select id="mciel-lot-action" name="lot_quoi">
			<option value="boites">Créer les boîtes mail (serveur de messagerie + attribut mail LDAP)</option>
			<option value="apps">Ouvrir toutes les applications Synology (groupes LDAP)</option>
			<option value="lien">Envoyer le lien pour choisir le mot de passe</option>
		</select>
		<?php $mciel_doms = function_exists( 'mciel_lot_domaines' ) ? mciel_lot_domaines() : array(); if ( $mciel_doms ) : ?>
		<select name="domaine" aria-label="Domaine de messagerie"><?php foreach ( $mciel_doms as $d ) : ?><option value="<?php echo esc_attr( $d ); ?>">@<?php echo esc_html( $d ); ?></option><?php endforeach; ?></select>
		<select name="mode_mdp" aria-label="Mot de passe de la boîte"><option value="ldap">mot de passe LDAP</option><option value="propre">mot de passe propre généré</option></select>
		<?php endif; ?>
		<button class="btn primary">Appliquer</button>
	</form>
	<script>(function(){var f=document.getElementById('mciel-lot-comptes');if(!f){return;}function cbs(){return [].slice.call(document.querySelectorAll('.mciel-lot-cb'));}var all=document.querySelector('[data-lot-all]'),cpt=f.querySelector('[data-lot-compte]');
	function maj(){var b=cbs(),n=b.filter(function(x){return x.checked;}).length;cpt.textContent=n+(n>1?' comptes cochés':' compte coché');if(all){all.checked=n===b.length&&n>0;all.indeterminate=n>0&&n<b.length;}}
	function tout(v){cbs().forEach(function(x){x.checked=v;});maj();}
	if(all){all.addEventListener('change',function(){tout(all.checked);});}
	f.querySelector('[data-lot-tout]').addEventListener('click',function(){tout(true);});f.querySelector('[data-lot-rien]').addEventListener('click',function(){tout(false);});
	document.addEventListener('change',function(e){if(e.target.classList&&e.target.classList.contains('mciel-lot-cb')){maj();}});maj();})();</script>
	<?php endif; ?>
	<div class="mciel-legend"><span class="mciel-pill on">autorisée</span><span class="mciel-pill off">non autorisée</span><span class="mciel-pill na">groupe absent (accès selon DSM)</span></div>
	<div class="mciel-table-wrap"><table class="mciel-table">
		<thead><tr><th><input type="checkbox" data-lot-all aria-label="Tout sélectionner"></th><th>Compte</th><th>E-mail</th><th>École</th><th>Promotion</th><th>État</th><th>Applications</th><th><span class="screen-reader-text">Action</span></th></tr></thead>
		<tbody>
		<?php foreach ( $mciel_list as $c ) : ?>
			<tr>
				<td><input type="checkbox" class="mciel-lot-cb" name="uids[]" form="mciel-lot-comptes" value="<?php echo esc_attr( $c['uid'] ); ?>" aria-label="<?php echo esc_attr( $c['nom'] ); ?>"></td>
				<td><b><?php echo esc_html( $c['nom'] ); ?></b><br><code><?php echo esc_html( $c['uid'] ); ?></code><?php $mciel_wu = get_user_by( 'login', $c['uid'] ); if ( $mciel_wu && 'etablissement' === apply_filters( 'mcie_type_compte', 'particulier', $mciel_wu->ID ) ) : $mciel_js = (string) get_user_meta( $mciel_wu->ID, 'mcie_justif_statut', true ); ?> <span class="mciel-state <?php echo 'valide' === $mciel_js ? 'on' : 'essai'; ?>" title="Établissement, école ou centre de formation">🏫 École<?php echo 'valide' === $mciel_js ? ' vérifiée' : ' · pièces à vérifier'; ?></span><?php endif; ?></td>
				<td><?php echo esc_html( $c['mail'] ); ?></td>
				<td class="mciel-ecole"><?php echo $mciel_ecole( $c['uid'] ); // phpcs:ignore ?></td>
				<td class="mciel-ecole"><?php echo $mciel_promo( $c['uid'] ); // phpcs:ignore ?></td>
				<td><?php echo $c['off'] ? '<span class="mciel-state off">Désactivé</span>' : ( $c['expire'] ? '<span class="mciel-state essai" title="Expiration du compte">Expire le ' . esc_html( wp_date( 'd/m/Y', $c['expire'] ) ) . '</span>' : '<span class="mciel-state on">Actif</span>' ); ?></td>
				<td class="mciel-pills"><?php echo $mciel_pills( $c['uid'], $c['dn'] ); // phpcs:ignore ?></td>
				<td><?php echo $mciel_menu( $c ); // phpcs:ignore ?></td>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $mciel_list ) : ?><tr><td colspan="8" class="muted">Aucun compte.</td></tr><?php endif; ?>
		</tbody>
	</table></div>
	<details class="panel mciel-danger">
		<summary><b>Suppression forcée par identifiant</b> <small class="muted">— comptes restés sur un serveur LDAP ou sur le site, absents de cette liste</small></summary>
		<form method="post" onsubmit="return confirm('Supprimer définitivement ce compte partout où il est coché ?');"><?php $mciel_form( 'forcer_uid', '', 'comptes' ); ?>
			<p class="muted">Le compte est cherché par son identifiant sur chaque serveur coché, retiré de tous les groupes puis supprimé. Une erreur sur un serveur n'arrête pas les autres ; un rapport détaillé s'affiche ensuite. Jamais possible pour votre compte, un administrateur du site, le compte d'administration de l'annuaire ou un administrateur du NAS.</p>
			<?php mciel_force_cases( true ); ?>
			<fieldset class="mciel-radios"><legend>Contenus du site</legend><label><input type="radio" name="contenus" value="moi" checked> me les attribuer</label><label><input type="radio" name="contenus" value="suppr"> les supprimer</label></fieldset>
			<label><input type="checkbox" name="prevenir" value="1"> prévenir la personne par e-mail (si elle a un compte sur le site)</label>
			<p class="mciel-inline"><label for="mciel-fu">Identifiant</label><input id="mciel-fu" name="uid_force" required autocomplete="off" spellcheck="false" placeholder="prenom.nom">
			<label for="mciel-fc">Recopiez-le</label><input id="mciel-fc" name="confirmer" required autocomplete="off" spellcheck="false">
			<button class="btn danger">Forcer la suppression</button></p>
		</form>
	</details>
	<?php $mciel_log = (array) get_option( 'mciel_suppr_log', array() ); if ( $mciel_log ) : ?>
	<details class="panel mciel-log"><summary><b>Dernières suppressions de comptes</b> (<?php echo count( $mciel_log ); ?>)</summary>
		<ul><?php foreach ( $mciel_log as $l ) : ?><li><?php echo esc_html( wp_date( 'd/m/Y H:i', $l[0] ) . ' — ' . $l[2] . ' (' . $l[1] . ') : ' . $l[3] . ' — par ' . $l[4] ); ?></li><?php endforeach; ?></ul>
	</details>
	<?php endif; ?>
	<?php

/* ================= Demandes ================= */
} elseif ( 'demandes' === $mciel_tab ) {
	?>
	<section class="panel">
		<h2>Applications demandées à l'inscription</h2>
		<p class="muted">Comptes déjà créés dans l'annuaire, en attente de vos droits sur les applications. L'option « accorder automatiquement » (onglet Applications et groupes) est activée : les nouvelles inscriptions n'arrivent plus ici, sauf erreur.</p>
		<?php if ( $mciel_pend_cpt ) : ?><div class="notice warn"><?php echo esc_html( $mciel_pend_cpt ); ?> demande(s) d'inscription sans compte attendent aussi une validation : <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=mcie_inscription' ) ); ?>">Demandes d'inscription</a>.</div><?php endif; ?>
		<?php if ( ! $mciel_wait_users ) : ?><p>Aucune demande en attente.</p><?php else : ?>
		<form method="post" class="mciel-inline" style="margin:8px 0 14px"><?php $mciel_form( 'accorder_tout', '', 'demandes' ); ?><button class="btn primary">Accorder toutes les demandes (<?php echo count( $mciel_wait_users ); ?>)</button></form>
		<?php endif; ?>
		<?php $mciel_bilan = get_option( 'mciel_accord_auto_bilan' ); if ( $mciel_bilan ) : ?><p class="muted">Accord automatique du <?php echo esc_html( wp_date( 'd/m/Y H:i', $mciel_bilan['date'] ) ); ?> : <?php echo (int) $mciel_bilan['comptes']; ?> compte(s), <?php echo (int) $mciel_bilan['apps']; ?> application(s) ouverte(s)<?php echo $mciel_bilan['erreurs'] ? ' — erreurs : ' . esc_html( implode( ' ; ', $mciel_bilan['erreurs'] ) ) : ''; ?>.</p><?php endif; ?>
		<ul class="mciel-demandes">
		<?php foreach ( $mciel_wait_users as $wu ) : ?>
			<li><form method="post"><?php $mciel_form( 'accorder', $wu->user_login, 'demandes' ); ?>
				<span><b><?php echo esc_html( $wu->display_name ); ?></b> <code><?php echo esc_html( $wu->user_login ); ?></code><br><small><?php echo esc_html( implode( ', ', (array) get_user_meta( $wu->ID, 'mciel_apps_attente', true ) ) ); ?> · inscrit le <?php echo esc_html( wp_date( 'd/m/Y', strtotime( $wu->user_registered ) ) ); ?></small></span>
				<label><input type="checkbox" name="prevenir" value="1" checked> prévenir</label>
				<button class="btn primary">Accorder</button>
				<button class="btn danger-outline" name="do" value="refuser">Refuser</button>
				<a class="btn" href="<?php echo esc_url( mciel_comptes_url( array( 'compte' => $wu->user_login ) ) ); ?>">Fiche</a>
			</form></li>
		<?php endforeach; ?>
		</ul>
	</section>
	<?php

/* ================= Nouveaux inscrits et abonnés (1.34.0) ================= */
} elseif ( 'nouveaux' === $mciel_tab ) {
	global $wpdb;
	$mciel_j    = isset( $_GET['jours'] ) ? (int) $_GET['jours'] : 30; // phpcs:ignore
	$mciel_j    = in_array( $mciel_j, array( 7, 30, 90, 365 ), true ) ? $mciel_j : 30;
	$mciel_dep  = gmdate( 'Y-m-d H:i:s', time() - $mciel_j * DAY_IN_SECONDS );
	$mciel_ins  = get_users( array( 'number' => 500, 'orderby' => 'registered', 'order' => 'DESC', 'date_query' => array( array( 'after' => $mciel_dep, 'column' => 'user_registered', 'inclusive' => true ) ) ) );
	$mciel_abos = array();
	foreach ( get_users( array( 'meta_key' => 'mcie_abo', 'meta_compare' => 'EXISTS', 'number' => 1000, 'fields' => 'all' ) ) as $mciel_u ) {
		$mciel_a = function_exists( 'mcie_abo_get' ) ? mcie_abo_get( $mciel_u->ID ) : null;
		if ( $mciel_a && in_array( $mciel_a['statut'], array( 'actif', 'attente', 'programme' ), true ) && (int) ( $mciel_a['debut'] ? $mciel_a['debut'] : $mciel_a['demande'] ) >= time() - $mciel_j * DAY_IN_SECONDS ) { $mciel_abos[] = array( $mciel_u, $mciel_a ); }
	}
	usort( $mciel_abos, function ( $x, $y ) { return (int) ( $y[1]['debut'] ? $y[1]['debut'] : $y[1]['demande'] ) - (int) ( $x[1]['debut'] ? $x[1]['debut'] : $x[1]['demande'] ); } );
	$mciel_nlt  = $wpdb->prefix . 'mcienl_abonnes';
	$mciel_nl   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $mciel_nlt ) ) === $mciel_nlt ? $wpdb->get_results( $wpdb->prepare( "SELECT email, sujets, statut, cree, confirme, source FROM $mciel_nlt WHERE cree >= %s ORDER BY cree DESC LIMIT 500", get_date_from_gmt( $mciel_dep ) ) ) : null; // phpcs:ignore
	$mciel_st   = function_exists( 'mcie_abo_statuts' ) ? mcie_abo_statuts() : array();
	$mciel_acc  = function ( $u ) use ( $mciel_st ) {
		if ( function_exists( 'mcie_ecole_acces_gratuit' ) && mcie_ecole_acces_gratuit( $u->ID ) ) { return '<span class="mciel-state on">École (2 ans gratuits)</span>'; }
		$a = function_exists( 'mcie_abo_get' ) ? mcie_abo_get( $u->ID ) : null;
		if ( $a && '' !== $a['statut'] ) { return '<span class="mciel-state ' . ( 'actif' === $a['statut'] ? 'on' : 'essai' ) . '">' . esc_html( ( $mciel_st[ $a['statut'] ] ?? $a['statut'] ) . ( $a['plan'] ? ' · ' . $a['plan'] : '' ) ) . '</span>'; }
		$e = (int) get_user_meta( $u->ID, 'mciel_essai_fin', true );
		if ( $e ) { return '<span class="mciel-state essai">' . ( $e > time() ? 'Essai jusqu\'au ' . esc_html( wp_date( 'd/m/Y', $e ) ) : 'Essai terminé' ) . '</span>'; }
		return '<span class="mciel-state on">Accès libre</span>';
	};
	?>
	<section class="panel">
		<h2>Nouveaux inscrits et abonnés</h2>
		<p class="mciel-inline">Période :
		<?php foreach ( array( 7 => '7 jours', 30 => '30 jours', 90 => '3 mois', 365 => '12 mois' ) as $mciel_k => $mciel_l ) : ?>
			<a class="btn<?php echo $mciel_k === $mciel_j ? ' primary' : ''; ?>" href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'nouveaux', 'jours' => $mciel_k ) ) ); ?>"><?php echo esc_html( $mciel_l ); ?></a>
		<?php endforeach; ?></p>
		<p class="muted"><b><?php echo count( $mciel_ins ); ?></b> inscription(s) · <b><?php echo count( $mciel_abos ); ?></b> abonnement(s) · <b><?php echo null === $mciel_nl ? '—' : count( $mciel_nl ); ?></b> abonné(s) à la newsletter sur la période.</p>

		<h3>Nouveaux inscrits</h3>
		<div class="mciel-table-wrap"><table class="mciel-table">
			<thead><tr><th>Inscrit le</th><th>Compte</th><th>E-mail</th><th>École</th><th>Promotion</th><th>Accès</th><th><span class="screen-reader-text">Fiche</span></th></tr></thead>
			<tbody>
			<?php foreach ( $mciel_ins as $mciel_u ) : ?>
				<tr>
					<td><?php echo esc_html( get_date_from_gmt( $mciel_u->user_registered, 'd/m/Y H:i' ) ); ?></td>
					<td><b><?php echo esc_html( $mciel_u->display_name ); ?></b><br><code><?php echo esc_html( $mciel_u->user_login ); ?></code><?php $mciel_wu = get_user_by( 'login', $mciel_u->user_login ); if ( $mciel_wu && 'etablissement' === apply_filters( 'mcie_type_compte', 'particulier', $mciel_wu->ID ) ) : $mciel_js = (string) get_user_meta( $mciel_wu->ID, 'mcie_justif_statut', true ); ?> <span class="mciel-state <?php echo 'valide' === $mciel_js ? 'on' : 'essai'; ?>" title="Établissement, école ou centre de formation">🏫 École<?php echo 'valide' === $mciel_js ? ' vérifiée' : ' · pièces à vérifier'; ?></span><?php endif; ?></td>
					<td><?php echo esc_html( $mciel_u->user_email ); ?></td>
					<td><?php echo esc_html( (string) get_user_meta( $mciel_u->ID, 'mcie_ecole', true ) ); ?></td>
					<td><?php echo esc_html( (string) get_user_meta( $mciel_u->ID, 'mcie_promo', true ) ); ?></td>
					<td><?php echo $mciel_acc( $mciel_u ); // phpcs:ignore ?></td>
					<td><a class="btn" href="<?php echo esc_url( mciel_comptes_url( array( 'compte' => $mciel_u->user_login ) ) ); ?>">Fiche</a></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $mciel_ins ) : ?><tr><td colspan="7" class="muted">Aucune inscription sur la période.</td></tr><?php endif; ?>
			</tbody>
		</table></div>

		<h3>Nouveaux abonnements (offres payantes)</h3>
		<div class="mciel-table-wrap"><table class="mciel-table">
			<thead><tr><th>Date</th><th>Compte</th><th>E-mail</th><th>Offre</th><th>État</th><th>Fin</th></tr></thead>
			<tbody>
			<?php foreach ( $mciel_abos as $mciel_r ) : list( $mciel_u, $mciel_a ) = $mciel_r; ?>
				<tr>
					<td><?php echo esc_html( wp_date( 'd/m/Y', (int) ( $mciel_a['debut'] ? $mciel_a['debut'] : $mciel_a['demande'] ) ) ); ?></td>
					<td><b><?php echo esc_html( $mciel_u->display_name ); ?></b><br><code><?php echo esc_html( $mciel_u->user_login ); ?></code><?php $mciel_wu = get_user_by( 'login', $mciel_u->user_login ); if ( $mciel_wu && 'etablissement' === apply_filters( 'mcie_type_compte', 'particulier', $mciel_wu->ID ) ) : $mciel_js = (string) get_user_meta( $mciel_wu->ID, 'mcie_justif_statut', true ); ?> <span class="mciel-state <?php echo 'valide' === $mciel_js ? 'on' : 'essai'; ?>" title="Établissement, école ou centre de formation">🏫 École<?php echo 'valide' === $mciel_js ? ' vérifiée' : ' · pièces à vérifier'; ?></span><?php endif; ?></td>
					<td><?php echo esc_html( $mciel_u->user_email ); ?></td>
					<td><?php echo esc_html( (string) $mciel_a['plan'] ); ?></td>
					<td><?php echo esc_html( $mciel_st[ $mciel_a['statut'] ] ?? $mciel_a['statut'] ); ?></td>
					<td><?php echo $mciel_a['fin'] ? esc_html( wp_date( 'd/m/Y', (int) $mciel_a['fin'] ) ) : '—'; ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $mciel_abos ) : ?><tr><td colspan="6" class="muted">Aucun nouvel abonnement sur la période.</td></tr><?php endif; ?>
			</tbody>
		</table></div>

		<h3>Nouveaux abonnés à la newsletter</h3>
		<?php if ( null === $mciel_nl ) : ?><p class="muted">Extension MCIE Newsletter non installée.</p><?php else : ?>
		<div class="mciel-table-wrap"><table class="mciel-table">
			<thead><tr><th>Inscrit le</th><th>E-mail</th><th>Compte du site</th><th>Thèmes</th><th>État</th><th>Origine</th></tr></thead>
			<tbody>
			<?php foreach ( $mciel_nl as $mciel_n ) : $mciel_wu = get_user_by( 'email', $mciel_n->email ); ?>
				<tr>
					<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $mciel_n->cree ) ); ?></td>
					<td><?php echo esc_html( $mciel_n->email ); ?></td>
					<td><?php echo $mciel_wu ? '<code>' . esc_html( $mciel_wu->user_login ) . '</code>' : '<span class="muted">sans compte</span>'; ?></td>
					<td><?php echo esc_html( str_replace( ',', ', ', (string) $mciel_n->sujets ) ); ?></td>
					<td><?php echo 'actif' === $mciel_n->statut ? '<span class="mciel-state on">Confirmé</span>' : ( 'attente' === $mciel_n->statut ? '<span class="mciel-state essai">En attente de confirmation</span>' : '<span class="mciel-state off">' . esc_html( $mciel_n->statut ) . '</span>' ); ?></td>
					<td><?php echo esc_html( (string) $mciel_n->source ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $mciel_nl ) : ?><tr><td colspan="6" class="muted">Aucun nouvel abonné sur la période.</td></tr><?php endif; ?>
			</tbody>
		</table></div>
		<?php endif; ?>
	</section>
	<?php

/* ================= Abonnements (thème INFRAMCIE) ================= */
} elseif ( 'abonnements' === $mciel_tab ) {
	if ( function_exists( 'mcie_abo_admin_panel' ) ) { mcie_abo_admin_panel(); } else { echo '<div class="notice warn">Les abonnements sont fournis par le thème INFRAMCIE 2.28 ou plus récent.</div>'; }

/* ================= Applications ================= */
} elseif ( 'applications' === $mciel_tab ) {
	$o = mciel_cset();
	?>
	<form method="post" class="panel"><?php $mciel_form( 'newsletter_tous', '', 'applications' ); ?>
		<h2>Newsletter : abonner tout le monde</h2>
		<p class="muted">Abonne chaque compte de l'annuaire LDAP et du site à la newsletter (tous les thèmes). Les personnes désinscrites volontairement ne sont jamais réinscrites.</p>
		<p><label><input type="checkbox" name="prevenir" value="1" checked> Prévenir chaque nouvel abonné par e-mail (avec le lien de désinscription)</label></p>
		<p><button class="btn primary" onclick="return confirm('Abonner tous les comptes à la newsletter ?')">Abonner tout le monde à la newsletter</button></p>
	</form>
	<form method="post" class="panel"><?php $mciel_form( 'promo_groupes', '', 'applications' ); ?>
		<h2>Groupes de promotion (BTS SIO)</h2>
		<p class="muted">Crée les groupes <code>bts-sio-sisr1</code>, <code>bts-sio-sisr2</code>, <code>bts-sio-slam1</code> et <code>bts-sio-slam2</code> sur le Synology, y place chaque compte selon son champ Promotion (repris du formulaire d'inscription) et le retire des autres groupes de promotion. Ensuite, changer la promotion d'un compte change son groupe.</p>
		<p><button class="btn primary">Placer les comptes dans les groupes de promotion</button></p>
	</form>
	<?php $mciel_tb = get_option( 'mciel_tout_a_tous_bilan' ); ?>
	<form method="post" class="panel"><?php $mciel_form( 'tout_a_tous', '', 'applications' ); ?>
		<h2>Toutes les applications pour tous</h2>
		<p class="muted">Ajoute chaque compte de l'annuaire LDAP du Synology (et donc chaque compte du site) au groupe de chaque application. Les accès déjà présents ne sont pas touchés.<?php if ( $mciel_tb ) : ?> Dernière exécution : <?php echo esc_html( wp_date( 'd/m/Y H:i', $mciel_tb['date'] ) . ' — ' . $mciel_tb['comptes'] . ' compte(s), ' . $mciel_tb['apps'] . ' accès ajouté(s)' . ( $mciel_tb['erreurs'] ? ' — erreurs : ' . implode( ' ; ', $mciel_tb['erreurs'] ) : '' ) ); ?>.<?php endif; ?></p>
		<p><button class="btn primary">Ouvrir toutes les applications à tous les comptes maintenant</button></p>
	</form>
	<form method="post" class="panel"><?php $mciel_form( 'reglages', '', 'applications' ); ?>
		<h2>Une application = un groupe</h2>
		<div class="mciel-table-wrap"><table class="mciel-table">
			<thead><tr><th>Application</th><th>Groupe de l'annuaire</th><th>Dans l'annuaire</th></tr></thead>
			<tbody>
			<?php foreach ( $mciel_apps as $a ) : $ex = isset( $mciel_groups[ $a['cn'] ] ); ?>
				<tr><td><b><?php echo esc_html( $a['name'] ); ?></b></td>
				<td><input name="grp[<?php echo esc_attr( $a['name'] ); ?>]" value="<?php echo esc_attr( $a['cn'] ); ?>" pattern="[a-z0-9][a-z0-9._-]{1,63}" aria-label="<?php echo esc_attr( 'Groupe pour ' . $a['name'] ); ?>"></td>
				<td><?php echo $ex ? '<span class="mciel-state on">Oui · ' . esc_html( count( $mciel_groups[ $a['cn'] ][3] ) ) . ' membre(s)</span>' : '<span class="mciel-state off">Absent</span>'; ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<ul class="mciel-checks">
			<li><label><input type="checkbox" name="apps_tous" value="1"<?php checked( $o['apps_tous'] ); ?>><span>Toutes les applications pour tous les comptes<small>Chaque compte de l'annuaire (donc du site) est ajouté au groupe de chaque application : à l'inscription, à chaque connexion et chaque nuit. Si une personne ne veut pas d'une application, elle ouvre un ticket ; décochez-la dans sa fiche (« Enregistrer les accès ») : elle est retenue comme retirée et n'est plus redonnée automatiquement. Recochez-la pour la rouvrir.</small></span></label></li>
			<li><label for="mciel-gt"><span><b>Toutes les applications pour les groupes LDAP</b><small>Les membres de ces groupes (séparés par des virgules) reçoivent toutes les applications : à l'inscription, à la connexion et chaque nuit, même si la case ci-dessus est décochée. Par défaut : <code>etudiants-slam</code> (SIO SLAM 1 et 2). Le bouton « Ouvrir toutes les applications… » (au-dessus) l'applique tout de suite aux comptes existants.</small></span></label><input id="mciel-gt" name="groupes_tout" class="regular-text" value="<?php echo esc_attr( $o['groupes_tout'] ); ?>" placeholder="etudiants-slam"></li>
			<li><label><input type="checkbox" name="apps_auto" value="1"<?php checked( $o['apps_auto'] ); ?>><span>Accorder automatiquement les applications demandées à l'inscription<small>Sinon elles arrivent dans « Demandes » (un code promo valable les accorde toujours).</small></span></label></li>
			<li><label><input type="checkbox" name="masquer" value="1"<?php checked( $o['masquer'] ); ?>><span>Masquer sur le site les applications non autorisées<small>Menu Applications et page Applications, selon les groupes du compte connecté. Les administrateurs voient tout.</small></span></label></li>
			<li><label><input type="checkbox" name="creer" value="1"<?php checked( $o['creer'] ); ?>><span>Créer le groupe d'une application s'il manque, au premier accès donné</span></label></li>
		</ul>
		<p><button class="btn primary">Enregistrer</button></p>
	</form>
	<form method="post" class="panel"><?php $mciel_form( 'creer_groupes', '', 'applications' ); ?>
		<h2>Sur le Synology (une seule fois)</h2>
		<ol class="mciel-steps">
			<li><b>Créer les groupes</b> des applications dans l'annuaire : <button class="btn primary">Créer les groupes manquants</button></li>
			<li>Dans <b>DSM</b> : <b>Panneau de configuration › Domaine/LDAP › LDAP</b> : vérifiez que le NAS est client de son LDAP Server et que les groupes apparaissent (onglet <b>Groupe LDAP</b>, bouton « Mettre à jour les données » si besoin).</li>
			<li><b>Panneau de configuration › Privilèges des applications</b>, pour chaque application de la liste (Synology Drive, Calendar, Chat, Contacts, Audio Station, File Station…) :
				<ol type="a">
					<li>sélectionnez-la puis <b>Modifier</b> ;</li>
					<li>dans <b>Autorisations par défaut</b>, décochez « Autoriser l'accès à tous les utilisateurs » ;</li>
					<li>choisissez <b>Groupes LDAP</b> dans la liste déroulante, cochez <b>Autoriser</b> pour le groupe de l'application (<code>app-drive</code> pour Drive, etc.), puis <b>Enregistrer</b>.</li>
				</ol></li>
			<li>Ne cochez jamais <b>Refuser</b> sur un groupe : dans DSM le refus l'emporte sur l'autorisation. Le groupe <code>administrators</code> garde toujours l'accès.</li>
			<li>Testez avec un compte d'essai : décochez une application dans sa fiche, l'application doit disparaître de son DSM (déconnexion / reconnexion).</li>
		</ol>
		<p class="muted">Les droits sur les dossiers partagés (File Station, Drive) restent ceux des dossiers : Panneau de configuration › Dossier partagé › Modifier › Permissions.</p>
	</form>
	<?php

/* ================= Expirations ================= */
} elseif ( 'expirations' === $mciel_tab ) {
	$mciel_vue  = isset( $_GET['vue'] ) ? sanitize_key( wp_unslash( $_GET['vue'] ) ) : 'bientot'; // phpcs:ignore
	$mciel_all  = is_wp_error( $mciel_conn ) ? array() : mciel_comptes_list( $mciel_conn, $mciel_q );
	/* filtres : groupe de l'annuaire (ex. esup-paris) et domaine de l'adresse e-mail (ex. esup.fr) */
	$mciel_fg = isset( $_GET['grp'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['grp'] ) ) ) : ''; // phpcs:ignore
	$mciel_fd = isset( $_GET['dom'] ) ? strtolower( ltrim( sanitize_text_field( wp_unslash( $_GET['dom'] ) ), '@' ) ) : ''; // phpcs:ignore
	if ( '' !== $mciel_fg && isset( $mciel_groups[ $mciel_fg ] ) ) {
		$mciel_mem = array_flip( $mciel_groups[ $mciel_fg ][3] );
		$mciel_all = array_filter( $mciel_all, function ( $c ) use ( $mciel_mem ) { return isset( $mciel_mem[ $c['uid'] ] ); } );
	} else { $mciel_fg = ''; }
	if ( '' !== $mciel_fd ) {
		$mciel_all = array_filter( $mciel_all, function ( $c ) use ( $mciel_fd ) { return (bool) preg_match( '/@' . preg_quote( $mciel_fd, '/' ) . '$/i', (string) $c['mail'] ); } );
	}
	$mciel_j30  = time() + 30 * DAY_IN_SECONDS;
	$mciel_cats = array(
		'bientot' => array( 'Expirent sous 30 jours', function ( $c ) use ( $mciel_j30 ) { return ! $c['off'] && $c['expire'] && $c['expire'] <= $mciel_j30; } ),
		'plus'    => array( 'Expirent plus tard', function ( $c ) use ( $mciel_j30 ) { return ! $c['off'] && $c['expire'] > $mciel_j30; } ),
		'expires' => array( 'Expirés ou désactivés', function ( $c ) { return (bool) $c['off']; } ),
		'aucune'  => array( 'Sans expiration', function ( $c ) { return ! $c['off'] && ! $c['expire']; } ),
		'tous'    => array( 'Tous', function () { return true; } ),
	);
	if ( ! isset( $mciel_cats[ $mciel_vue ] ) ) { $mciel_vue = 'bientot'; }
	$mciel_rows = array_filter( $mciel_all, $mciel_cats[ $mciel_vue ][1] );
	uasort( $mciel_rows, function ( $a, $b ) { return ( $a['expire'] ?: PHP_INT_MAX ) <=> ( $b['expire'] ?: PHP_INT_MAX ); } );
	$o = mciel_cset();
	?>
	<section class="panel">
		<h2>Expiration des comptes</h2>
		<form method="get" class="mciel-filtre" action="<?php echo esc_url( mciel_comptes_url() ); ?>">
			<?php if ( ! get_option( 'permalink_structure' ) ) : ?><input type="hidden" name="mciel_comptes" value="1"><?php endif; ?>
			<input type="hidden" name="onglet" value="expirations"><input type="hidden" name="vue" value="<?php echo esc_attr( 'bientot' === $mciel_vue && ( $mciel_fg || $mciel_fd ) ? 'tous' : $mciel_vue ); ?>">
			<label>Groupe <select name="grp"><option value="">Tous les groupes</option>
				<?php foreach ( $mciel_groups as $gcn => $gg ) : if ( function_exists( 'mciel_grp_systeme' ) && '' !== mciel_grp_systeme( $gcn ) ) { continue; } ?>
				<option value="<?php echo esc_attr( $gcn ); ?>"<?php selected( $mciel_fg, $gcn ); ?>><?php echo esc_html( $gcn . ' (' . count( $gg[3] ) . ')' ); ?></option>
				<?php endforeach; ?></select></label>
			<label>Domaine e-mail <input name="dom" value="<?php echo esc_attr( $mciel_fd ); ?>" placeholder="esup.fr"></label>
			<button class="btn">Filtrer</button>
			<?php if ( $mciel_fg || $mciel_fd ) : ?><a href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'expirations', 'vue' => 'tous' ) ) ); ?>">Effacer le filtre</a><?php endif; ?>
		</form>
		<p class="muted">Date au-delà de laquelle un compte est désactivé sur le site, le NAS et les applications (attribut <code>shadowExpire</code> de l'annuaire). Elle vient de la fin d'un essai gratuit, de la fin d'une période d'abonnement payée, d'une règle de validité (ex. ESUP : 2 ans) ou d'un administrateur. Les comptes protégés (administrateurs du NAS) ne sont jamais modifiés.</p>
		<nav class="mciel-subtabs" aria-label="Filtrer">
			<?php foreach ( $mciel_cats as $k => $cat ) : $n = count( array_filter( $mciel_all, $cat[1] ) ); ?>
				<a href="<?php echo esc_url( mciel_comptes_url( array_filter( array( 'onglet' => 'expirations', 'vue' => $k, 'q' => $mciel_q, 'grp' => $mciel_fg, 'dom' => $mciel_fd ) ) ) ); ?>" class="<?php echo $k === $mciel_vue ? 'on' : ''; ?>"<?php echo $k === $mciel_vue ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $cat[0] ); ?> <b><?php echo (int) $n; ?></b></a>
			<?php endforeach; ?>
		</nav>
		<form method="post" id="mciel-exp-lot"><?php $mciel_form( 'exp_lot', '', 'expirations' ); ?><input type="hidden" name="vue" value="<?php echo esc_attr( $mciel_vue ); ?>">
		<div class="mciel-table-wrap"><table class="mciel-table">
			<thead><tr><th><input type="checkbox" data-all="exp" aria-label="Tout sélectionner"></th><th>Compte</th><th>École</th><th>Promotion</th><th>État</th><th>Expiration</th><th>Origine</th><th><span class="screen-reader-text">Action</span></th></tr></thead>
			<tbody data-group="exp">
			<?php foreach ( $mciel_rows as $c ) :
				$wpu = mciel_wp_user_for( $c['uid'] );
				$ori = '—';
				if ( $wpu && get_user_meta( $wpu->ID, 'mciel_essai_fin', true ) ) { $ori = 'Essai gratuit'; }
				elseif ( $wpu && function_exists( 'mcie_abo_get' ) && ( $ab = mcie_abo_get( $wpu->ID ) ) && in_array( $ab['statut'] ?? '', array( 'actif', 'expire' ), true ) ) { $ori = 'Abonnement'; }
				elseif ( $wpu && get_user_meta( $wpu->ID, 'mciel_expire_le', true ) ) { $ori = 'Administrateur / règle'; }
				elseif ( $c['expire'] || $c['off'] ) { $ori = $wpu ? 'Annuaire (DSM)' : 'Annuaire (jamais connecté)'; }
				$j = $c['expire'] ? (int) ceil( ( $c['expire'] - time() ) / DAY_IN_SECONDS ) : null;
				?>
				<tr>
					<td><input type="checkbox" name="uids[]" value="<?php echo esc_attr( $c['uid'] ); ?>" aria-label="<?php echo esc_attr( $c['nom'] ); ?>"></td>
					<td><b><?php echo esc_html( $c['nom'] ); ?></b><br><code><?php echo esc_html( $c['uid'] ); ?></code></td>
					<td class="mciel-ecole"><?php echo $mciel_ecole( $c['uid'] ); // phpcs:ignore ?></td>
				<td class="mciel-ecole"><?php echo $mciel_promo( $c['uid'] ); // phpcs:ignore ?></td>
					<td><?php echo $c['off'] ? '<span class="mciel-state off">Désactivé</span>' : '<span class="mciel-state on">Actif</span>'; ?></td>
					<td><?php echo $c['expire'] ? '<span class="mciel-state ' . ( $j <= 7 ? 'off' : 'essai' ) . '">' . esc_html( wp_date( 'd/m/Y', $c['expire'] ) ) . '</span> <small class="muted">' . esc_html( $j . ' j' ) . '</small>' : '<span class="muted">—</span>'; ?></td>
					<td><?php echo esc_html( $ori ); ?></td>
					<td><?php echo $mciel_menu( $c ); // phpcs:ignore ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $mciel_rows ) : ?><tr><td colspan="8" class="muted">Aucun compte dans cette catégorie.</td></tr><?php endif; ?>
			</tbody>
		</table></div>
		<?php if ( $mciel_rows ) : ?>
		<div class="mciel-lot">
			<label for="mciel-lot-quoi"><b>Pour les comptes cochés :</b></label>
			<select id="mciel-lot-quoi" name="exp_quoi">
				<option value="=24m">Fixer l'expiration à 2 ans à partir d'aujourd'hui</option>
				<option value="=12m">Fixer l'expiration à 1 an à partir d'aujourd'hui</option>
				<?php foreach ( mciel_exp_raccourcis() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>">Prolonger de <?php echo esc_html( ltrim( $l, '+' ) ); ?></option><?php endforeach; ?>
				<option value="date">Fixer une date précise…</option>
				<option value="aucune">Retirer l'expiration (compte permanent)</option>
				<option value="maintenant">Faire expirer maintenant (désactiver)</option>
			</select>
			<input type="date" name="exp_date" aria-label="Date précise" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
			<label><input type="checkbox" name="prevenir" value="1" checked> prévenir chaque personne par e-mail de la nouvelle date</label>
			<button class="btn primary">Appliquer</button>
		</div>
		<p class="muted mciel-small">« Prolonger » part de la date prévue si elle est dans le futur, sinon d'aujourd'hui. Un compte désactivé par expiration est réactivé dès qu'il reçoit une date future ou « sans expiration ».</p>
		<?php endif; ?>
		</form>
	</section>
	<form method="post" class="panel"><?php $mciel_form( 'exp_reglages', '', 'expirations' ); ?>
		<h2>Rappel avant expiration</h2>
		<ul class="mciel-checks">
			<li><label><input type="checkbox" name="exp_mail" value="1"<?php checked( ! empty( $o['exp_mail'] ) ); ?>><span>Envoyer un e-mail de rappel avant la date d'expiration<small>Comptes reliés au site dont la date a été fixée par un administrateur, une règle de validité ou un code promo. Les essais et abonnements ont leurs propres rappels (Mon abonnement).</small></span></label></li>
		</ul>
		<p class="mciel-inline"><label for="mciel-rappel">Nombre de jours avant</label> <input id="mciel-rappel" type="number" name="exp_rappel" min="1" max="60" value="<?php echo (int) $o['exp_rappel']; ?>"> <button class="btn primary">Enregistrer</button></p>
		<p class="muted mciel-small">Vérification toutes les heures. À la date d'expiration, la personne reçoit aussi un e-mail « Votre compte a expiré ». Dans wp-admin › Utilisateurs, la colonne « Expiration » et les actions groupées +1 mois / +1 an / +2 ans restent disponibles.</p>
	</form>
	<?php

/* ================= Groupes : créer, renommer, supprimer ================= */
} elseif ( 'groupes' === $mciel_tab ) {
	mciel_groupes_panel( $mciel_form );

/* ================= Autres serveurs LDAP ================= */
} elseif ( 'serveurs' === $mciel_tab ) {
	if ( function_exists( 'mciel_oidc_panel' ) ) { mciel_oidc_panel( $mciel_form ); }
	mciel_sso_panel( $mciel_form );
	mciel_serveurs_panel( $mciel_form );

/* ================= Codes promo ================= */
} else {
	$used   = mciel_promo_used();
	$promos = mciel_promos();
	$plans  = function_exists( 'mcie_plans' ) ? mcie_plans( 0 ) : array();
	/* « pcode » (et non « code », que le thème lit comme un code à appliquer au compte) */
	$edit   = isset( $_GET['pcode'] ) ? mciel_promo_code_propre( wp_unslash( $_GET['pcode'] ) ) : ( isset( $_GET['code'] ) ? mciel_promo_code_propre( wp_unslash( $_GET['code'] ) ) : '' ); // phpcs:ignore
	$nouveau = 'NOUVEAU' === $edit;
	$ep     = $nouveau ? array_merge( mciel_promo_defaut(), array( 'code' => mciel_promo_generer() ) ) : ( $promos[ $edit ] ?? null );
	if ( $ep ) :
		$ep_apps_all = in_array( '*', $ep['apps'], true );
		?>
	<p><a class="btn" href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'promos' ) ) ); ?>">← Tous les codes</a></p>
	<form method="post" class="panel mciel-promo-form"><?php $mciel_form( 'promo_save', '', 'promos' ); ?>
		<input type="hidden" name="orig" value="<?php echo esc_attr( $nouveau ? '' : $ep['code'] ); ?>">
		<h2><?php echo $nouveau ? 'Créer un code promo' : 'Modifier le code ' . esc_html( $ep['code'] ); ?></h2>

		<fieldset><legend>1. Le code</legend>
			<div class="mciel-f2">
				<p><label for="pc-code">Code à saisir <small>lettres, chiffres, tiret ; majuscules automatiques</small></label>
				<span class="mciel-inline"><input id="pc-code" name="code" value="<?php echo esc_attr( $ep['code'] ); ?>" maxlength="40" pattern="[A-Za-z0-9_-]{3,40}" required class="mciel-code"> <button type="button" class="btn" data-generer>Générer</button></span></p>
				<p><label for="pc-note">Note interne <small>visible seulement ici (ex. « Rentrée ESUP 2026 »)</small></label><input id="pc-note" name="note" value="<?php echo esc_attr( $ep['note'] ); ?>" maxlength="120"></p>
			</div>
			<label class="mciel-switch"><input type="checkbox" name="actif" value="1"<?php checked( $ep['actif'] ); ?>> Code actif <small>(décoché : refusé partout, et la réduction cesse pour les comptes qui l'utilisent)</small></label>
		</fieldset>

		<fieldset><legend>2. Réduction sur l'abonnement</legend>
			<div class="mciel-f2">
				<p><label for="pc-type">Type de réduction</label>
				<select id="pc-type" name="type" data-type><?php foreach ( mciel_promo_types() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $ep['type'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></p>
				<p data-si-reduc><label for="pc-val">Valeur <small data-unite>%</small></label><input id="pc-val" type="number" name="valeur" step="0.01" min="0" value="<?php echo esc_attr( $ep['valeur'] ); ?>"></p>
			</div>
			<div data-si-reduc>
				<p class="mciel-lbl">Offres concernées <small>aucune case cochée = toutes les offres</small></p>
				<div class="mciel-chips"><?php foreach ( $plans as $k => $pl ) : ?><label class="mciel-chip"><input type="checkbox" name="plans[]" value="<?php echo esc_attr( $k ); ?>"<?php checked( in_array( $k, $ep['plans'], true ) ); ?> data-plan="<?php echo esc_attr( wp_json_encode( array( 'mois' => $pl['mois'], 'plein' => $pl['plein'], 'total' => $pl['total'], 'label' => $pl['label'] ) ) ); ?>"> <?php echo esc_html( $pl['label'] ); ?></label><?php endforeach; ?></div>
				<div class="mciel-f2">
					<p><label for="pc-duree">Durée de la réduction</label>
					<select id="pc-duree" name="duree" data-duree><?php foreach ( mciel_promo_durees() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $ep['duree'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></p>
					<p data-si-rep><label for="pc-per">Nombre de périodes <small>une période = la durée de l'offre (1, 3, 6, 12 ou 24 mois)</small></label><input id="pc-per" type="number" name="periodes" min="1" max="36" value="<?php echo (int) $ep['periodes']; ?>"></p>
				</div>
				<label class="mciel-switch"><input type="checkbox" name="cumul" value="1"<?php checked( $ep['cumul'] ); ?> data-cumul> Cumulable avec la remise de durée <small>(-5 % à -30 %) ; décoché : calcul sur le prix plein et la meilleure des deux remises s'applique</small></label>
				<div class="mciel-apercu" aria-live="polite"><p class="mciel-lbl">Aperçu des prix avec ce code</p><table class="mciel-table"><thead><tr><th>Offre</th><th>Prix normal</th><th>Avec le code</th><th>Par mois</th></tr></thead><tbody data-apercu></tbody></table></div>
				<p class="muted mciel-small">Carte bancaire : la remise s'applique au prélèvement Stripe (coupon Stripe pour « 1re période » ou « N périodes »). Virement et PayPal : le montant affiché sur Mon abonnement est déjà réduit.</p>
			</div>
		</fieldset>

		<fieldset><legend>3. Avantages du compte</legend>
			<label class="mciel-switch"><input type="checkbox" name="permanent" value="1"<?php checked( $ep['permanent'] ); ?>> Accès permanent <small>(ni essai, ni carte, ni abonnement : l'ancien fonctionnement des codes ; inscription seulement)</small></label>
			<div class="mciel-f3">
				<p><label for="pc-essai">Jours d'essai en plus <small>ajoutés aux <?php echo (int) mciel_essai_jours(); ?> jours</small></label><input id="pc-essai" type="number" name="essai_plus" min="0" max="365" value="<?php echo (int) $ep['essai_plus']; ?>"></p>
				<p><label for="pc-val-m">Validité du compte (mois) <small>expiration fixée à l'utilisation ; 0 = aucune</small></label><input id="pc-val-m" type="number" name="validite_mois" min="0" max="120" value="<?php echo (int) $ep['validite_mois']; ?>"></p>
				<p><label for="pc-grp">Groupes de l'annuaire <small>séparés par des virgules (ex. sio1, support-n1)</small></label><input id="pc-grp" name="groupes" value="<?php echo esc_attr( implode( ', ', $ep['groupes'] ) ); ?>" list="pc-grp-list"><datalist id="pc-grp-list"><?php foreach ( array_keys( $mciel_groups ) as $cn ) { if ( ! mciel_group_protected( $cn ) ) { echo '<option value="' . esc_attr( $cn ) . '">'; } } ?></datalist></p>
			</div>
			<p class="mciel-lbl">Applications Synology ouvertes</p>
			<label class="mciel-chip"><input type="checkbox" name="apps_toutes" value="1"<?php checked( $ep_apps_all ); ?>> <b>Toutes</b></label>
			<div class="mciel-chips"><?php foreach ( $mciel_apps as $a ) : ?><label class="mciel-chip"><input type="checkbox" name="apps[]" value="<?php echo esc_attr( $a['name'] ); ?>"<?php checked( ! $ep_apps_all && in_array( $a['name'], $ep['apps'], true ) ); ?>> <?php echo esc_html( preg_replace( '/^Synology\s+/i', '', $a['name'] ) ); ?></label><?php endforeach; ?></div>
		</fieldset>

		<fieldset><legend>4. Conditions d'utilisation</legend>
			<div class="mciel-f3">
				<p><label for="pc-debut">Valable à partir du <small>vide = tout de suite</small></label><input id="pc-debut" type="date" name="debut" value="<?php echo esc_attr( $ep['debut'] ); ?>"></p>
				<p><label for="pc-fin">Jusqu'au (inclus) <small>vide = sans limite</small></label><input id="pc-fin" type="date" name="expire" value="<?php echo esc_attr( $ep['expire'] ); ?>"></p>
				<p><label for="pc-max">Utilisations maximum <small>0 = illimité ; déjà utilisé : <?php echo (int) ( $used[ $ep['code'] ] ?? 0 ); ?></small></label><input id="pc-max" type="number" name="max" min="0" value="<?php echo (int) $ep['max']; ?>"></p>
			</div>
			<div class="mciel-f2">
				<p><label for="pc-cible">Où le code est accepté</label>
				<select id="pc-cible" name="cible"><?php foreach ( mciel_promo_cibles() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $ep['cible'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></p>
				<p><label for="pc-dom">Réservé aux adresses e-mail <small>domaines séparés par des virgules (ex. esup.fr, ac-versailles.fr) ; vide = tout le monde</small></label><input id="pc-dom" name="domaines" value="<?php echo esc_attr( $ep['domaines'] ); ?>" placeholder="esup.fr"></p>
			</div>
		</fieldset>
		<p class="mciel-actions"><button class="btn primary"><?php echo $nouveau ? 'Créer le code' : 'Enregistrer les modifications'; ?></button> <a class="btn" href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'promos' ) ) ); ?>">Annuler</a></p>
	</form>
	<?php if ( ! $nouveau ) : $mciel_pu = mciel_promo_comptes( $ep['code'] ); ?>
	<section class="panel"><h2>Comptes qui ont utilisé ce code (<?php echo count( $mciel_pu ); ?>)</h2>
		<?php if ( ! $mciel_pu ) : ?><p class="muted">Aucun pour l'instant.</p><?php else : ?><ul class="mciel-pu"><?php foreach ( $mciel_pu as $pu ) : ?><li><a href="<?php echo esc_url( mciel_comptes_url( array( 'compte' => $pu->user_login ) ) ); ?>"><?php echo esc_html( $pu->display_name ); ?></a> <code><?php echo esc_html( $pu->user_login ); ?></code></li><?php endforeach; ?></ul><?php endif; ?>
	</section>
	<?php endif; ?>
	<?php else : ?>
	<section class="panel">
		<div class="mciel-head-row"><h2>Codes promo</h2><a class="btn primary" href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'promos', 'pcode' => 'nouveau' ) ) ); ?>">+ Créer un code promo</a></div>
		<p class="muted">Un code peut donner une réduction (pourcentage, montant ou prix mensuel fixe), un accès permanent, des jours d'essai, des applications, des groupes et une durée de validité du compte. Il se saisit à l'inscription (« Code promo ») et/ou sur la page Mon abonnement.</p>
		<div class="mciel-table-wrap"><table class="mciel-table">
			<thead><tr><th>Code</th><th>Avantages</th><th>Validité</th><th>Utilisé</th><th>État</th><th><span class="screen-reader-text">Actions</span></th></tr></thead>
			<tbody>
			<?php foreach ( $promos as $p ) : $why = mciel_promo_refus( $p ); ?>
				<tr>
					<td><code class="mciel-code"><?php echo esc_html( $p['code'] ); ?></code><?php echo $p['note'] ? '<br><small class="muted">' . esc_html( $p['note'] ) . '</small>' : ''; ?></td>
					<td><?php echo esc_html( mciel_promo_resume( $p ) ); ?></td>
					<td><small><?php echo esc_html( ( $p['debut'] ? 'du ' . wp_date( 'd/m/Y', strtotime( $p['debut'] ) ) . ' ' : '' ) . ( $p['expire'] ? 'au ' . wp_date( 'd/m/Y', strtotime( $p['expire'] ) ) : 'sans date de fin' ) ); ?><br><?php echo esc_html( mciel_promo_cibles()[ $p['cible'] ] ?? '' ); ?><?php echo $p['domaines'] ? '<br>' . esc_html( $p['domaines'] ) : ''; ?></small></td>
					<td><?php echo (int) ( $used[ $p['code'] ] ?? 0 ) . ( $p['max'] ? ' / ' . (int) $p['max'] : '' ); ?></td>
					<td><?php echo '' === $why ? '<span class="mciel-state on">Valable</span>' : '<span class="mciel-state off" title="' . esc_attr( $why ) . '">' . esc_html( $p['actif'] ? 'Expiré / épuisé' : 'Désactivé' ) . '</span>'; ?></td>
					<td class="mciel-row-actions">
						<a class="btn" href="<?php echo esc_url( mciel_comptes_url( array( 'onglet' => 'promos', 'pcode' => $p['code'] ) ) ); ?>">Modifier</a>
						<form method="post"><?php $mciel_form( 'promo_toggle', '', 'promos' ); ?><input type="hidden" name="code" value="<?php echo esc_attr( $p['code'] ); ?>"><button class="btn"><?php echo $p['actif'] ? 'Désactiver' : 'Activer'; ?></button></form>
						<form method="post"><?php $mciel_form( 'promo_dupliquer', '', 'promos' ); ?><input type="hidden" name="code" value="<?php echo esc_attr( $p['code'] ); ?>"><button class="btn">Dupliquer</button></form>
						<?php if ( ! empty( $used[ $p['code'] ] ) ) : ?><form method="post" onsubmit="return confirm('Remettre le compteur à zéro ?');"><?php $mciel_form( 'promo_raz', '', 'promos' ); ?><input type="hidden" name="code" value="<?php echo esc_attr( $p['code'] ); ?>"><button class="btn">Compteur à 0</button></form><?php endif; ?>
						<form method="post" onsubmit="return confirm('Supprimer le code <?php echo esc_js( $p['code'] ); ?> ? Les comptes qui l\'utilisent repassent au prix normal.');"><?php $mciel_form( 'promo_suppr', '', 'promos' ); ?><input type="hidden" name="code" value="<?php echo esc_attr( $p['code'] ); ?>"><button class="btn danger-outline">Supprimer</button></form>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $promos ) : ?><tr><td colspan="6" class="muted">Aucun code. Cliquez sur « Créer un code promo ».</td></tr><?php endif; ?>
			</tbody>
		</table></div>
	</section>
	<?php if ( function_exists( 'mciel_validite_panel' ) ) { mciel_validite_panel(); } ?>
	<?php endif;
}
if ( ! is_wp_error( $mciel_conn ) ) { ldap_unbind( $mciel_conn ); }
?>
</div>
<style>
.mciel-comptes .panel{background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:22px;margin:18px 0}
.mciel-comptes h2{font-size:1.2rem;margin:0 0 10px}.mciel-comptes h3{font-size:1.05rem;margin:0}
.mciel-comptes .muted{color:var(--muted)}
.mciel-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 18px;border-bottom:1px solid var(--line)}
.mciel-tabs a{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:10px 10px 0 0;color:var(--muted);text-decoration:none;font-weight:600;border-bottom:2px solid transparent;margin-bottom:-1px}
.mciel-tabs a svg{width:18px;height:18px}.mciel-tabs a.on,.mciel-tabs a:hover{color:var(--accent);border-bottom-color:var(--accent)}
.mciel-search{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px}
.mciel-search input{flex:1 1 280px;padding:11px 14px;border:1px solid var(--line);border-radius:10px;background:var(--surface);color:var(--fg);font:inherit}
.mciel-legend{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 10px;font-size:.82rem}
.mciel-table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:12px;background:var(--surface)}
.mciel-table{width:100%;border-collapse:collapse;font-size:.92rem}
.mciel-table th,.mciel-table td{padding:10px 12px;border-bottom:1px solid var(--line);text-align:left;vertical-align:middle}
.mciel-table th{background:var(--surface-2);font-size:.8rem;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
.mciel-table tr:last-child td{border-bottom:0}
.mciel-table input{width:100%;max-width:260px;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--fg);font-family:var(--font-mono)}
.mciel-pills{display:flex;flex-wrap:wrap;gap:4px}
.mciel-pill{display:inline-block;padding:2px 9px;border-radius:99px;font-size:.76rem;font-weight:600;border:1px solid var(--line)}
.mciel-pill.on{background:var(--ok-soft);color:var(--ok);border-color:transparent}
.mciel-pill.off{color:var(--muted);text-decoration:line-through}
.mciel-pill.na{color:var(--muted);border-style:dashed}
.mciel-menu{position:relative;white-space:nowrap}.mciel-menu[open] ul{position:fixed;z-index:9999;max-height:calc(100vh - 20px);overflow:auto;white-space:normal}.mciel-table td:last-child{text-align:right;white-space:nowrap;width:1%}.mciel-menu summary{cursor:pointer;list-style:none;display:inline-block}.mciel-menu summary::-webkit-details-marker{display:none}.mciel-menu summary::after{content:' ▾'}.mciel-menu ul{list-style:none;margin:6px 0 0;padding:6px;min-width:200px;border:1px solid var(--line,#dde3ee);border-radius:10px;background:var(--page,#f5f7fb)!important;color:var(--fg,#0e1726);opacity:1;-webkit-backdrop-filter:none;backdrop-filter:none;box-shadow:0 10px 28px rgba(0,0,0,.28)}.mciel-menu[open]{z-index:9999}@media (prefers-color-scheme:dark){:root:not([data-theme="light"]) .mciel-menu ul{background:var(--page,#0a111b)!important}}.mciel-menu li{margin:0}.mciel-menu li a,.mciel-menu li button{display:block;width:100%;text-align:left;padding:7px 10px;border:0;background:none;border-radius:6px;font:inherit;color:inherit;text-decoration:none;cursor:pointer}.mciel-menu li a:hover,.mciel-menu li button:hover{background:rgba(36,87,255,.1)}.mciel-menu form{margin:0}
.mciel-state{display:inline-block;padding:2px 10px;border-radius:99px;font-size:.8rem;font-weight:600}
.mciel-state.essai{background:var(--warn-soft);color:var(--warn)}
.mciel-state.on{background:var(--ok-soft);color:var(--ok)}.mciel-state.off{background:var(--err-soft);color:var(--err)}
.mciel-who{display:flex;gap:16px;align-items:center;margin-bottom:14px}.mciel-who p{margin:4px 0}
.mciel-ecole{max-width:240px;font-size:.85rem}
.mciel-filtre{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:0 0 14px}.mciel-filtre label{display:grid;gap:4px;font-weight:600}
.mciel-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.mciel-two label,#mciel-identite label{display:grid;gap:4px;font-weight:600}#mciel-identite input,#mciel-identite select{width:100%}#mciel-identite small{font-weight:400}.mciel-passwrap{display:flex;gap:8px;align-items:center}.mciel-passwrap input{flex:1}.mciel-passwrap .btn{white-space:nowrap}
.mciel-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin:16px 0}
.mciel-checks{list-style:none;margin:6px 0;padding:0;display:grid;gap:6px}
.mciel-checks label{display:flex;gap:10px;align-items:flex-start;padding:8px 10px;border:1px solid var(--line);border-radius:10px;cursor:pointer}
.mciel-checks label:hover{background:var(--surface-2)}.mciel-checks label.locked{opacity:.6;cursor:not-allowed}
.mciel-checks input{margin-top:3px;accent-color:var(--accent)}
.mciel-checks small{display:block;color:var(--muted);font-size:.8rem}
.mciel-scroll{max-height:340px;overflow:auto}
.mciel-all{display:inline-flex;gap:8px;align-items:center;font-weight:600;color:var(--accent);font-size:.88rem;cursor:pointer}
.mciel-actions{display:flex;flex-wrap:wrap;gap:10px}
.mciel-wait{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
.mciel-demandes{list-style:none;padding:0;margin:0;display:grid;gap:8px}
.mciel-demandes form{display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:12px;border:1px solid var(--line);border-radius:12px}
.mciel-demandes form>span{flex:1 1 260px}
.mciel-steps{display:grid;gap:10px;padding-left:22px}.mciel-steps ol{margin-top:6px;display:grid;gap:4px}
.mciel-mono{width:100%;font-family:var(--font-mono);padding:12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg)}
.mciel-help{margin:6px 0 12px;padding-left:20px;font-size:.88rem}
.mciel-subtabs{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 12px}
.mciel-subtabs a{padding:6px 12px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--fg);font-size:.88rem}
.mciel-subtabs a b{margin-left:4px;color:var(--muted)}.mciel-subtabs a.on{background:var(--accent);border-color:var(--accent);color:#fff}.mciel-subtabs a.on b{color:#fff}
.mciel-lot{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:12px;padding:12px;border:1px dashed var(--line);border-radius:12px}
.mciel-lot select,.mciel-lot input[type=date],.mciel-inline input,.mciel-promo-form input:not([type=checkbox]):not([type=radio]),.mciel-promo-form select{padding:9px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg);font:inherit;max-width:100%}
.mciel-inline{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.mciel-chips{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0}
.mciel-chip{display:inline-flex;gap:6px;align-items:center;padding:6px 12px;border:1px solid var(--line);border-radius:99px;cursor:pointer;font-size:.9rem}
.mciel-chip:has(input:checked){border-color:var(--accent);background:var(--accent-soft,rgba(37,99,235,.08))}
.mciel-small{font-size:.84rem}
.mciel-danger{border-color:var(--err)!important}.mciel-danger h3{color:var(--err)}
.btn.danger{background:var(--err);border-color:var(--err);color:#fff}.btn.danger:disabled{opacity:.45;cursor:not-allowed}
.mciel-radios{border:0;padding:0;margin:8px 0;display:flex;flex-wrap:wrap;gap:12px}.mciel-radios legend{font-weight:600;margin-bottom:4px}
.mciel-promo-form fieldset{border:1px solid var(--line);border-radius:12px;padding:16px;margin:0 0 14px}
.mciel-promo-form legend{font-weight:700;padding:0 6px}
.mciel-promo-form label small,.mciel-lbl small{display:block;color:var(--muted);font-weight:400;font-size:.8rem}
.mciel-promo-form p>label{display:block;font-weight:600;margin-bottom:4px}
.mciel-promo-form p>input,.mciel-promo-form p>select{width:100%}
.mciel-lbl{font-weight:600;margin:10px 0 4px}
.mciel-f2{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:0 16px}
.mciel-f3{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:0 16px}
.mciel-switch{display:flex;gap:8px;align-items:baseline;flex-wrap:wrap;margin:8px 0;font-weight:600}.mciel-switch small{font-weight:400;color:var(--muted)}
.mciel-code{font-family:var(--font-mono);text-transform:uppercase;letter-spacing:.05em;font-weight:700}
.mciel-apercu{margin-top:10px}.mciel-apercu .mciel-table{border:1px solid var(--line);border-radius:10px}
.mciel-head-row{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px}
.mciel-row-actions{display:flex;flex-wrap:wrap;gap:6px}.mciel-row-actions form{margin:0}.mciel-row-actions .btn{padding:5px 10px;font-size:.84rem}
.mciel-pu{columns:2 260px;padding-left:18px}
.mciel-rapport ul{margin:10px 0 0;padding-left:18px;font-family:var(--font-mono);font-size:.82rem}.mciel-rapport li.is-err{color:var(--err);font-weight:700}
.mciel-danger summary{cursor:pointer}.mciel-danger form{margin-top:12px}
.mciel-srv-row{border:1px solid var(--line);border-radius:12px;padding:14px;margin:0 0 12px}.mciel-srv-row legend{font-weight:700;padding:0 6px}
.mciel-srv-row label{display:block;font-weight:600}.mciel-srv-row label small{display:block;font-weight:400;color:var(--muted);font-size:.8rem}
.mciel-srv-row input:not([type=checkbox]),.mciel-srv-row select{width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg);font:inherit;margin-top:4px}
.mciel-srv-row .mciel-chip{display:inline-flex;font-weight:400}
.mciel-newgrp{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px;margin-top:12px;padding:12px;border:1px dashed var(--line);border-radius:12px}.mciel-newgrp label{font-weight:600;display:block}.mciel-newgrp label small{display:block;font-weight:400;color:var(--muted);font-size:.8rem}.mciel-newgrp input{width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg);font:inherit;margin-top:4px}.mciel-newgrp-apercu{grid-column:1/-1;margin:0}.mciel-grp-filtre{width:100%;margin:0 0 8px;padding:8px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg);font:inherit}@media(max-width:700px){.mciel-newgrp{grid-template-columns:1fr}}
.mciel-creer>summary{display:inline-flex;list-style:none;cursor:pointer;margin-bottom:6px}.mciel-creer>summary::-webkit-details-marker{display:none}.mciel-creer[open]>summary{margin-bottom:14px}.mciel-creer fieldset{border:1px solid var(--line);border-radius:12px;padding:14px;margin:0 0 12px}.mciel-creer legend{font-weight:700;padding:0 6px}.mciel-creer label{font-weight:600}.mciel-creer label small{display:block;font-weight:400;color:var(--muted);font-size:.8rem}.mciel-creer input:not([type=checkbox]),.mciel-creer select{width:100%;padding:9px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg);font:inherit;margin-top:4px}.mciel-creer .mciel-chip{display:inline-flex;gap:6px;align-items:center;font-weight:400;margin:4px 12px 0 0}
.mciel-log ul{margin:10px 0 0;padding-left:18px;font-size:.88rem}
</style>
<script>
/* Date précise : Entrée = « Appliquer » (et non le premier bouton +1 mois) */
document.querySelectorAll('#mciel-exp-date').forEach(function (d) {
	d.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var b = d.form.querySelector('button[value=date]'); if (b) { b.click(); } } });
});
/* Forcer la suppression : cases des serveurs à la place des cases normales */
document.querySelectorAll('[data-forcer]').forEach(function (c) {
	var f = c.form, a = f && f.querySelector('[data-si-forcer]'), b = f && f.querySelector('[data-si-normal]');
	function s() { if (a) { a.hidden = !c.checked; } if (b) { b.hidden = c.checked; } }
	c.addEventListener('change', s); s();
});
/* Suppression : bouton actif seulement quand l'identifiant est recopié */
document.querySelectorAll('[data-attendu]').forEach(function (i) {
	var b = i.form && i.form.querySelector('[data-suppr]'); if (!b) { return; }
	i.addEventListener('input', function () { b.disabled = i.value.trim().toLowerCase() !== i.dataset.attendu; });
});
/* Formulaire de code promo : champs selon le type, aperçu des prix, génération */
(function () {
	var f = document.querySelector('.mciel-promo-form'); if (!f) { return; }
	var type = f.querySelector('[data-type]'), duree = f.querySelector('[data-duree]'), val = f.querySelector('[name=valeur]'), cumul = f.querySelector('[data-cumul]'), body = f.querySelector('[data-apercu]');
	var eur = function (v) { return v.toFixed(2).replace('.', ',') + ' €'; };
	function maj() {
		var t = type.value, v = parseFloat(String(val.value).replace(',', '.')) || 0;
		f.querySelectorAll('[data-si-reduc]').forEach(function (e) { e.hidden = t === 'aucune'; });
		f.querySelectorAll('[data-si-rep]').forEach(function (e) { e.hidden = duree.value !== 'repeating'; });
		var u = f.querySelector('[data-unite]'); if (u) { u.textContent = t === 'pourcent' ? '% de réduction (1 à 100)' : (t === 'montant' ? '€ retirés à chaque période' : '€ par mois, quelle que soit l’offre'); }
		var boxes = [].slice.call(f.querySelectorAll('[data-plan]')), sel = boxes.filter(function (b) { return b.checked; });
		body.innerHTML = '';
		boxes.forEach(function (b) {
			var p = JSON.parse(b.dataset.plan), on = !sel.length || b.checked, base = cumul.checked ? p.total : p.plein, n = p.total;
			if (on && t !== 'aucune') {
				n = t === 'pourcent' ? base * (100 - Math.min(100, v)) / 100 : (t === 'montant' ? base - v : v * p.mois);
				n = Math.max(0, Math.round(n * 100) / 100); if (!cumul.checked) { n = Math.min(n, p.total); }
			}
			var tr = document.createElement('tr');
			tr.innerHTML = '<td>' + p.label + '</td><td>' + eur(p.total) + '</td><td><b>' + (n < p.total ? eur(n) : '<span class="muted">inchangé</span>') + '</b></td><td>' + eur(n / p.mois) + '</td>';
			body.appendChild(tr);
		});
	}
	[type, duree, val, cumul].forEach(function (e) { e.addEventListener('input', maj); e.addEventListener('change', maj); });
	f.querySelectorAll('[data-plan]').forEach(function (e) { e.addEventListener('change', maj); });
	var all = f.querySelector('[name=apps_toutes]');
	if (all) { all.addEventListener('change', function () { if (all.checked) { f.querySelectorAll('[name="apps[]"]').forEach(function (b) { b.checked = false; }); } }); f.querySelectorAll('[name="apps[]"]').forEach(function (b) { b.addEventListener('change', function () { if (b.checked) { all.checked = false; } }); }); }
	var g = f.querySelector('[data-generer]');
	if (g) { g.addEventListener('click', function () { var c = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', s = ''; for (var i = 0; i < 6; i++) { s += c[Math.floor(Math.random() * c.length)]; } f.querySelector('[name=code]').value = s; }); }
	maj();
})();
/* « Tout sélectionner » : délégation d'événements (fonctionne même si un autre script de la page échoue) */
(function () {
	function boxes(all) {
		var g = all.getAttribute('data-all'), scope = all.closest('form') || document;
		var c = scope.querySelector('[data-group="' + g + '"]') || document.querySelector('[data-group="' + g + '"]');
		return c ? [].slice.call(c.querySelectorAll('input[type=checkbox]:not(:disabled)')) : [];
	}
	function sync(all) { var b = boxes(all), n = b.filter(function (x) { return x.checked; }).length; all.checked = n === b.length && n > 0; all.indeterminate = n > 0 && n < b.length; }
	document.addEventListener('change', function (e) {
		var t = e.target;
		if (t.matches && t.matches('[data-all]')) { boxes(t).forEach(function (b) { b.checked = t.checked; }); return; }
		var grp = t.closest && t.closest('[data-group]');
		if (grp) { document.querySelectorAll('[data-all="' + grp.getAttribute('data-group') + '"]').forEach(sync); }
	});
	document.querySelectorAll('[data-all]').forEach(sync);
})();
</script>
<?php
get_footer();
