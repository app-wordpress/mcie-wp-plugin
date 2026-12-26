<?php
namespace PHPMailer\PHPMailer {
	if ( ! interface_exists( 'PHPMailer\PHPMailer\OAuthTokenProvider' ) ) {
		interface OAuthTokenProvider { public function getOauth64(); }
	}
}
namespace {
	/** Fournisseur de jeton XOAUTH2 pour PHPMailer */
	class MWM_OAuth_TP implements PHPMailer\PHPMailer\OAuthTokenProvider {
		private $u; private $t;
		public function __construct( $u, $t ) { $this->u = $u; $this->t = $t; }
		public function getOauth64(): string { return base64_encode( 'user=' . $this->u . "\x01auth=Bearer " . $this->t . "\x01\x01" ); }
	}
}
