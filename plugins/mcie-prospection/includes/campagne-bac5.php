<?php
/**
 * MCIE Prospection 1.5.0 — Campagne « Du Bac+1 au Bac+5 » (newsletter numéro 5 de MCIE Newsletter 1.10.0).
 *
 * Créée une seule fois, EN BROUILLON, vers tous les contacts actifs (aucun filtre de segment). Les contacts de la
 * liste d'opposition sont toujours exclus au lancement. Rien n'est envoyé tant que l'administrateur n'a pas cliqué
 * sur « Lancer » dans l'onglet Campagnes.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_init', function () {
	if ( get_option( 'mciepr_campagne_bac5' ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'mciepr_campagne_depuis_newsletter' ) ) { return; }
	$lettre = (int) get_option( 'mcienl_numero5_id', 0 );
	if ( ! $lettre || ! get_post( $lettre ) ) { return; } /* la newsletter numéro 5 n'est pas encore dans la bibliothèque */
	$id = mciepr_campagne_depuis_newsletter( $lettre, array() );
	if ( ! $id ) { return; }
	$c = mciepr_campagne( $id );
	if ( $c ) { /* une seule formule d'appel : celle, personnalisée, de la campagne */
		mciepr_campagne_enregistrer( array( 'titre' => 'Du Bac+1 au Bac+5 · tous les contacts', 'sujet' => $c->sujet, 'preheader' => 'BTS SIO, Bachelor, Master 1 et Master 2 : 15 jours d\'essai sans carte bancaire.', 'corps' => preg_replace( '#<p>Bonjour,</p>#', '', (string) $c->corps, 1 ), 'segment' => array() ), $id );
	}
	update_option( 'mciepr_campagne_bac5', (int) $id, false );
	set_transient( 'mciepr_campagne_bac5_notice', 1, DAY_IN_SECONDS );
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'mciepr_campagne_bac5_notice' ) ) { return; }
	delete_transient( 'mciepr_campagne_bac5_notice' );
	global $wpdb;
	$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . mciepr_t( 'contacts' ) . " WHERE statut = 'actif'" ); // phpcs:ignore
	echo '<div class="notice notice-info is-dismissible"><p><b>Campagne « Du Bac+1 au Bac+5 »</b> créée en brouillon vers tous les contacts actifs (' . (int) $n . '), liste d\'opposition exclue. Relisez-la dans MCIE Prospection › Campagnes : elle ne part qu\'après votre clic sur « Lancer ».</p></div>'; // phpcs:ignore
} );
