<?php
/**
 * 1.38.0 — Groupes « Certification Cisco » dans l'annuaire (Synology LDAP), par rubrique (pack) et par offre demandée.
 *
 *   certification-cisco                         toutes les personnes inscrites à une offre Certification Cisco
 *   cisco-<rubrique>                            par rubrique : developpement, systemes-reseaux, cybersecurite, ia
 *   cisco-<rubrique>-particulier / -ecole       par offre demandée (particulier 1 199 € ; école 999 € par étudiant)
 *
 * À l'inscription avec un pack Certification Cisco (champ « cisco » du formulaire du thème INFRAMCIE 2.83.0),
 * le compte est ajouté à ses groupes ; les groupes manquants sont créés. Outil : Outils › Groupes Certification Cisco.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_cisco_rubriques() {
	return (array) apply_filters( 'mciel_cisco_rubriques', array(
		'dev'    => array( 'developpement', 'Développement (Python, C, C++, JavaScript, HTML, CSS)' ),
		'reseau' => array( 'systemes-reseaux', 'Systèmes et réseaux (Packet Tracer, CCST Networking, CCST IT Support, Linux)' ),
		'cyber'  => array( 'cybersecurite', 'Cybersécurité (CCST Cybersecurity, Ethical Hacker)' ),
		'ia'     => array( 'ia', 'Intelligence artificielle (cours et badges de base)' ),
	) );
}

/** Tous les groupes : cn => description */
function mciel_cisco_groupes() {
	$g = array( 'certification-cisco' => 'Certification Cisco – toutes les offres' );
	foreach ( mciel_cisco_rubriques() as $r ) {
		$g[ 'cisco-' . $r[0] ]                 = 'Certification Cisco – ' . $r[1];
		$g[ 'cisco-' . $r[0] . '-particulier' ] = 'Certification Cisco – ' . $r[1] . ' – offre particulier';
		$g[ 'cisco-' . $r[0] . '-ecole' ]       = 'Certification Cisco – ' . $r[1] . ' – offre école';
	}
	return $g;
}

/** Groupes d'une inscription : pack (dev, reseau, cyber, ia ou « tous ») et type de compte */
function mciel_cisco_groupes_pour( $pack, $type = 'particulier' ) {
	$r   = mciel_cisco_rubriques();
	$out = array( 'certification-cisco' );
	if ( isset( $r[ $pack ] ) ) {
		$out[] = 'cisco-' . $r[ $pack ][0];
		$out[] = 'cisco-' . $r[ $pack ][0] . ( 'etablissement' === $type || 'ecole' === $type ? '-ecole' : '-particulier' );
	}
	return $out;
}

/** Crée les groupes manquants (connexion d'écriture). Retourne array( créés, erreurs ) */
function mciel_cisco_creer_groupes( $seulement = array() ) {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( array(), array( $conn->get_error_message() ) ); }
	$crees = array(); $errs = array();
	foreach ( mciel_cisco_groupes() as $cn => $desc ) {
		if ( $seulement && ! in_array( $cn, $seulement, true ) ) { continue; }
		if ( mciel_group( $conn, $cn ) ) { continue; }
		$x = mciel_create_group( $conn, $cn, $desc );
		if ( is_wp_error( $x ) ) { $errs[] = $cn . ' : ' . $x->get_error_message(); } else { $crees[] = $cn; }
	}
	ldap_unbind( $conn );
	return array( $crees, $errs );
}

/* Inscription : groupes de la rubrique et de l'offre demandées (créés au besoin) */
add_filter( 'mciel_signup_groups', function ( $groups, $f ) {
	$pack = isset( $_POST['cisco'] ) ? sanitize_key( wp_unslash( $_POST['cisco'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- formulaire du thème, nonce vérifié par le thème
	if ( '' === $pack ) { return $groups; }
	$cisco = mciel_cisco_groupes_pour( $pack, (string) ( $f['type_compte'] ?? 'particulier' ) );
	mciel_cisco_creer_groupes( $cisco );
	return array_values( array_unique( array_merge( (array) $groups, $cisco ) ) );
}, 20, 2 );

/* Outil : Outils › Groupes Certification Cisco */
add_action( 'admin_menu', function () {
	add_management_page( 'Groupes Certification Cisco', 'Groupes Certification Cisco', 'promote_users', 'mciel-cisco', 'mciel_cisco_page' );
} );
add_action( 'admin_post_mciel_cisco_groupes', function () {
	if ( ! current_user_can( 'promote_users' ) || ! check_admin_referer( 'mciel_cisco_groupes' ) ) { wp_die( 'Accès refusé.' ); }
	list( $c, $e ) = mciel_cisco_creer_groupes();
	set_transient( 'mciel_cisco_msg_' . get_current_user_id(), array( $c, $e ), 120 );
	wp_safe_redirect( admin_url( 'tools.php?page=mciel-cisco' ) );
	exit;
} );
function mciel_cisco_page() {
	$m = get_transient( 'mciel_cisco_msg_' . get_current_user_id() );
	delete_transient( 'mciel_cisco_msg_' . get_current_user_id() );
	echo '<div class="wrap"><h1>Groupes Certification Cisco</h1>';
	if ( $m ) {
		echo '<div class="notice ' . ( $m[1] ? 'notice-warning' : 'notice-success' ) . '"><p>' . esc_html( $m[0] ? 'Groupes créés : ' . implode( ', ', $m[0] ) : 'Aucun groupe à créer.' ) . ( $m[1] ? ' Erreurs : ' . esc_html( implode( ' ; ', $m[1] ) ) : '' ) . '</p></div>';
	}
	echo '<p>Un groupe par rubrique (pack) et par offre demandée. Les personnes qui s\'inscrivent avec un pack Certification Cisco y sont ajoutées automatiquement ; leur compte Cisco Networking Academy est à créer sous 48 heures (ticket « Certification Cisco » dans Assistance).</p>';
	$conn = mciel_connect( true );
	echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Groupe</th><th>Description</th><th>Dans l\'annuaire</th><th>Membres</th></tr></thead><tbody>';
	foreach ( mciel_cisco_groupes() as $cn => $desc ) {
		$ok = ! is_wp_error( $conn ) && mciel_group( $conn, $cn );
		$n  = $ok && function_exists( 'mciel_group_size' ) ? (int) mciel_group_size( $cn ) : 0;
		echo '<tr><td><code>' . esc_html( $cn ) . '</code></td><td>' . esc_html( $desc ) . '</td><td>' . ( $ok ? '✔' : '—' ) . '</td><td>' . ( $ok ? (int) $n : '' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( ! is_wp_error( $conn ) ) { ldap_unbind( $conn ); }
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px"><input type="hidden" name="action" value="mciel_cisco_groupes">';
	wp_nonce_field( 'mciel_cisco_groupes' );
	submit_button( 'Créer les groupes manquants dans l\'annuaire', 'primary', 'submit', false );
	echo '</form></div>';
}
