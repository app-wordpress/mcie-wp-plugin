<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'mcie_github' );
delete_option( 'mcie_github_article' ); // L'article reste en ligne.
