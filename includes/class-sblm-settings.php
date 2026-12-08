<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SBLM_Settings {
	const OPTION = 'sblm_settings';

	public static function defaults() {
		return apply_filters(
			'sblm_default_settings',
			array(
				'post_types'     => array( 'page', 'post' ),
				'check_external' => 1,
				'check_menus'    => 1,
				'timeout'        => 8,
				'exclude'        => "linkedin.com\nfacebook.com\ninstagram.com\ntwitter.com\nx.com",
			)
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function excludes() {
		$out = array();
		foreach ( preg_split( '/[\r\n]+/', (string) self::get( 'exclude' ) ) as $l ) {
			$l = strtolower( trim( $l ) );
			if ( '' !== $l ) {
				$out[] = $l;
			}
		}
		return $out;
	}

	public static function sanitize( $in ) {
		$d     = self::defaults();
		$valid = get_post_types( array( 'public' => true ) );
		unset( $valid['attachment'] );
		$types = array();
		$src   = isset( $in['post_types'] ) && is_array( $in['post_types'] ) ? $in['post_types'] : $d['post_types'];
		foreach ( $src as $t ) {
			$t = sanitize_key( $t );
			if ( isset( $valid[ $t ] ) ) {
				$types[] = $t;
			}
		}
		$ex = array();
		foreach ( preg_split( '/[\r\n]+/', isset( $in['exclude'] ) ? (string) $in['exclude'] : '' ) as $l ) {
			$l = strtolower( sanitize_text_field( $l ) );
			if ( '' !== $l ) {
				$ex[] = $l;
			}
		}
		$out = array(
			'post_types'     => $types ? $types : array( 'page' ),
			'check_external' => empty( $in['check_external'] ) ? 0 : 1,
			'check_menus'    => empty( $in['check_menus'] ) ? 0 : 1,
			'timeout'        => max( 3, min( 20, absint( isset( $in['timeout'] ) ? $in['timeout'] : $d['timeout'] ) ) ),
			'exclude'        => implode( "\n", array_slice( array_unique( $ex ), 0, 100 ) ),
		);
		return apply_filters( 'sblm_sanitize_settings', $out, $in );
	}
}
