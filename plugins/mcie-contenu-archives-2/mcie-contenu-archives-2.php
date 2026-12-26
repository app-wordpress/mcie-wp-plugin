<?php
/**
 * Plugin Name: MCIE Contenu – archives 2/3
 * Description: Fichiers PDF et schémas des anciens articles de veille (partie 2 sur 3). À activer avec MCIE Contenu.
 * Version: 1.0.3
 * Author: MARTINS CIE
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
add_filter( 'mcie_content_dirs', function ( $d ) { $d[] = plugin_dir_path( __FILE__ ) . 'content/'; return $d; } );
