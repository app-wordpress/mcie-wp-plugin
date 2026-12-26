<?php
/**
 * Plugin Name: MCIE Webmail
 * Description: Webmail intégré au site et administration complète du serveur de messagerie Postfix + Dovecot (domaines, boîtes, alias, quotas), liée aux comptes WordPress et à l'annuaire LDAP Synology.
 * Version: 1.5.0
 * Author: INFRAMCIE
 * Text Domain: mcie-webmail
 * Requires PHP: 7.4
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MWM_VERSION', '1.5.0' );
define( 'MWM_DIR', plugin_dir_path( __FILE__ ) );
define( 'MWM_URL', plugin_dir_url( __FILE__ ) );

require_once MWM_DIR . 'includes/config.php';
require_once MWM_DIR . 'includes/maildb.php';
require_once MWM_DIR . 'includes/ldap-link.php';
require_once MWM_DIR . 'includes/imap.php';
require_once MWM_DIR . 'includes/mime.php';
require_once MWM_DIR . 'includes/session.php';
require_once MWM_DIR . 'includes/sso.php';
require_once MWM_DIR . 'includes/connexion-adresses.php'; /* 1.4.1 : connexion par identifiant, mail ou mail2 */
require_once MWM_DIR . 'includes/sender.php';
require_once MWM_DIR . 'includes/envoi-site.php'; /* 1.4.5 : e-mails du site par MCIE Mail Server (DKIM) */
require_once MWM_DIR . 'includes/externes.php';
require_once MWM_DIR . 'includes/oauth.php';
require_once MWM_DIR . 'includes/rest-webmail.php';
require_once MWM_DIR . 'includes/rest-admin.php';
require_once MWM_DIR . 'includes/guide.php';
require_once MWM_DIR . 'includes/front.php';
require_once MWM_DIR . 'includes/admin-menus.php';

register_activation_hook( __FILE__, 'mwm_activate' );
function mwm_activate() {
	if ( ! get_option( 'mwm_reglages' ) ) { add_option( 'mwm_reglages', array(), '', false ); }
	mwm_ensure_page();
}
