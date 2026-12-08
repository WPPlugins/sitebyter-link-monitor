<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Finds links and image addresses in post content, including page-builder shortcode attributes. */
class SBLM_Extractor {

	const IMG_EXT = 'jpe?g|png|gif|webp|avif|svg|bmp|ico';

	/** Turn a raw address into an absolute http(s) URL, or '' when it should not be checked. */
	public static function normalize( $raw ) {
		$u = trim( html_entity_decode( (string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $u || '#' === $u[0] || strlen( $u ) > 1800 ) {
			return '';
		}
		if ( preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $u, $m ) && ! in_array( strtolower( $m[1] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$home = home_url( '/' );
		if ( 0 === strpos( $u, '//' ) ) {
			$u = ( is_ssl() ? 'https:' : 'http:' ) . $u;
		} elseif ( ! preg_match( '#^https?://#i', $u ) ) {
			if ( preg_match( '#[\s{}\[\]]#', $u ) || false !== strpos( $u, '$' ) ) {
				return '';
			}
			$u = ( '/' === $u[0] ) ? untrailingslashit( home_url() ) . $u : $home . ltrim( $u, './' );
		}
		$u = preg_replace( '/#.*$/', '', $u );
		$p = wp_parse_url( $u );
		if ( empty( $p['host'] ) || ! preg_match( '/^[a-z0-9.\-]+$/i', $p['host'] ) || false === strpos( $p['host'], '.' ) && 'localhost' !== strtolower( $p['host'] ) ) {
			return '';
		}
		$u = strtolower( $p['scheme'] ) . '://' . strtolower( $p['host'] ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) . ( isset( $p['path'] ) ? $p['path'] : '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
		return $u;
	}

	private static function noise( $url ) {
		return (bool) preg_match( '#^https?://([a-z0-9.\-]*\.)?(w3\.org|schema\.org|gmpg\.org|ogp\.me|purl\.org|example\.(com|org|net)|wordpress\.org/(ns|xmlrpc)|youtube-nocookie\.com/embed|googletagmanager\.com|google-analytics\.com|gravatar\.com/avatar)#i', $url ) || false !== strpos( $url, 'wp-json/oembed' );
	}

	public static function is_image_url( $url ) {
		return (bool) preg_match( '#\.(' . self::IMG_EXT . ')(\?|$)#i', $url );
	}

	/**
	 * @return array<int,array{url:string,raw:string,kind:string,anchor:string}>
	 */
	public static function extract( $content ) {
		$found = array();
		$seen  = array();
		$add   = function ( $raw, $kind, $anchor ) use ( &$found, &$seen ) {
			$url = self::normalize( $raw );
			if ( '' === $url || self::noise( $url ) ) {
				return;
			}
			$key = $kind . '|' . $url;
			if ( isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = 1;
			$seen[ ( 'img' === $kind ? 'link' : 'img' ) . '|' . $url ] = 1; // The same address is never reported twice from one page.
			$found[]      = array(
				'url'    => $url,
				'raw'    => substr( $raw, 0, 1000 ),
				'kind'   => $kind,
				'anchor' => $anchor,
			);
		};

		if ( false !== stripos( $content, '<' ) && class_exists( 'DOMDocument' ) ) {
			$prev = libxml_use_internal_errors( true );
			$doc  = new DOMDocument();
			$doc->loadHTML( '<?xml encoding="utf-8" ?><div>' . $content . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
			foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
				$href = $a->getAttribute( 'href' );
				if ( '' === $href ) {
					continue;
				}
				$t = trim( preg_replace( '/\s+/', ' ', $a->textContent ) );
				if ( '' === $t && $a->getElementsByTagName( 'img' )->length ) {
					$t = '[image]';
				}
				$add( $href, 'link', mb_substr( $t, 0, 120 ) );
			}
			foreach ( $doc->getElementsByTagName( 'img' ) as $img ) {
				foreach ( array( 'src', 'data-src' ) as $att ) {
					if ( $img->hasAttribute( $att ) && '' !== $img->getAttribute( $att ) ) {
						$add( $img->getAttribute( $att ), 'img', mb_substr( $img->getAttribute( 'alt' ), 0, 120 ) );
					}
				}
			}
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
		}

		// Page builders keep addresses in shortcode attributes and block JSON.
		$flat = str_replace( '\/', '/', $content );
		if ( preg_match_all( '#https?://[^\s"\'<>\]\)\}\\\\]+#i', $flat, $m ) ) {
			foreach ( $m[0] as $u ) {
				$u = rtrim( $u, '.,;:' );
				$add( $u, self::is_image_url( $u ) ? 'img' : 'link', '' );
			}
		}
		return $found;
	}
}
