<?php
/**
 * MCIE Assistance – « Assistance » dans le sous-menu Applications et sur la page Applications.
 *
 * Thème INFRAMCIE 2.22.2 et plus : filtre mcie_apps_list (menu + cartes de la page).
 * Autres cas (thème plus ancien, sous-menu défini dans Apparence > Menus, autre thème) :
 * l'élément est ajouté directement sous l'entrée « Applications » du menu principal.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciea_menu_actif() {
	return (bool) mciea_opt( 'menu' );
}

/* Thème INFRAMCIE : ajout à la liste des applications */
add_filter( 'mcie_apps_list', function ( $apps ) {
	if ( ! mciea_menu_actif() ) { return $apps; }
	$apps[] = array(
		'name'     => 'MCIE Assistance',
		'url'      => mciea_page_url(),
		'icon'     => 'support',
		'desc'     => 'Signaler un incident ou faire une demande au support, puis suivre son traitement.',
		'pill'     => 'Support',
		'external' => false,
	);
	return $apps;
} );

/* Filet de sécurité : sous-menu « Applications » sans l'élément Assistance */
add_filter( 'wp_nav_menu_objects', function ( $items, $args ) {
	if ( ! mciea_menu_actif() || empty( $args->theme_location ) || 'primary' !== $args->theme_location ) { return $items; }
	$url    = mciea_page_url();
	$parent = null;
	foreach ( $items as $it ) {
		if ( untrailingslashit( (string) $it->url ) === untrailingslashit( $url ) ) { return $items; } /* déjà présent */
		if ( ! $parent && empty( $it->menu_item_parent ) && ( 0 === strcasecmp( trim( wp_strip_all_tags( $it->title ) ), 'Applications' ) || false !== strpos( (string) $it->url, '/applications' ) ) ) {
			$parent = $it;
		}
	}
	if ( ! $parent ) { return $items; }
	$parent->classes = array_unique( array_merge( (array) $parent->classes, array( 'menu-item-has-children' ) ) );
	$cur             = is_page( (int) mciea_opt( 'page_id' ) );
	$o               = new stdClass();
	$o->ID                    = -2001;
	$o->db_id                 = -2001;
	$o->menu_item_parent      = (string) $parent->db_id;
	$o->object_id             = (int) mciea_opt( 'page_id' );
	$o->post_parent           = 0;
	$o->type                  = 'custom';
	$o->object                = 'custom';
	$o->type_label            = 'Lien';
	$o->title                 = 'MCIE Assistance';
	$o->url                   = $url;
	$o->target                = '';
	$o->attr_title            = '';
	$o->description           = '';
	$o->classes               = array( 'menu-item', 'menu-item-type-custom', 'menu-item-app', 'menu-item-app-internal', 'menu-item-assistance' );
	if ( $cur ) { $o->classes[] = 'current-menu-item'; $parent->classes[] = 'current-menu-ancestor'; }
	$o->xfn                   = '';
	$o->current               = $cur;
	$o->current_item_ancestor = false;
	$o->current_item_parent   = false;
	$o->menu_order            = 9999;
	$o->post_type             = 'nav_menu_item';
	$o->post_status           = 'publish';
	$o->filter                = 'raw';
	$items[]                  = $o;
	return $items;
}, 20, 2 );
