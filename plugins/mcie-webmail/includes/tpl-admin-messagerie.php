<?php
/**
 * Espace « Administration » du thème INFRAMCIE, rubrique « Messagerie » (/administration/messagerie/).
 * Même mise en page que administration.php du thème, avec la rubrique Messagerie dans la navigation.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$mwm_secs  = mwm_theme_sections();
$mwm_cur   = 'messagerie';
$mwm_flash = function_exists( 'mcie_adm_take_flash' ) ? mcie_adm_take_flash() : null;
get_header();
?>
<div class="wrap adm-page adm-wide">
<?php
get_template_part( 'template-parts/page-head', null, array(
	'eyebrow' => 'Administration',
	'title'   => 'Messagerie',
	'lead'    => '',
	'crumbs'  => array( array( 'Administration', mcie_adm_url() ), array( 'Messagerie', '' ) ),
) );
?>
<div class="adm-layout">
	<nav class="adm-nav" aria-label="Rubriques d'administration">
		<?php foreach ( $mwm_secs as $mwm_k => $mwm_s ) : if ( ! current_user_can( $mwm_s[2] ) ) { continue; } ?>
		<a href="<?php echo esc_url( mcie_adm_url( $mwm_k ) ); ?>"<?php echo $mwm_k === $mwm_cur ? ' class="on" aria-current="page"' : ''; ?>><?php echo function_exists( 'mcie_icon' ) ? mcie_icon( $mwm_s[1] ) : ''; // phpcs:ignore ?><span><?php echo esc_html( $mwm_s[0] ); ?></span></a>
		<?php endforeach; ?>
		<form class="adm-nav-cache" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mcie_vider_cache"><?php wp_nonce_field( 'mcie_vider_cache' ); ?><button type="submit" title="Vide le cache objet et de pages, OPcache et fichiers temporaires, et force le rechargement des CSS et JS"><?php echo function_exists( 'mcie_icon' ) ? mcie_icon( 'check' ) : ''; // phpcs:ignore ?><span>Vider le cache</span></button></form>
	</nav>
	<section class="adm-main">
		<?php if ( $mwm_flash ) : ?><div class="adm-note <?php echo 'ok' === $mwm_flash[0] ? 'ok' : 'err'; ?>" role="status"><?php echo esc_html( $mwm_flash[1] ); ?></div><?php endif; ?>
		<?php mwm_admin_render(); ?>
	</section>
</div>
</div>
<?php get_footer();
