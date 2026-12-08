<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Edition check. The WordPress.org build contains no Pro code and reports false. */
class SBLM_License {
	public static function is_pro() {
		return false;
	}
}
