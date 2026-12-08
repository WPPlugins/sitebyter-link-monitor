<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Requests one address and works out its state, following redirects by hand so chains are visible. */
class SBLM_Checker {

	const MAX_HOPS = 6;

	public static function is_internal( $url ) {
		$u = wp_parse_url( $url );
		$h = wp_parse_url( home_url() );
		if ( empty( $u['host'] ) || empty( $h['host'] ) || strtolower( $u['host'] ) !== strtolower( $h['host'] ) ) {
			return false;
		}
		// Same host only counts as internal on the site's own port, so links to other ports go through the safe HTTP API.
		$def = array( 'http' => 80, 'https' => 443 );
		$up  = isset( $u['port'] ) ? (int) $u['port'] : ( isset( $u['scheme'], $def[ strtolower( $u['scheme'] ) ] ) ? $def[ strtolower( $u['scheme'] ) ] : 0 );
		$hp  = isset( $h['port'] ) ? (int) $h['port'] : ( isset( $h['scheme'], $def[ strtolower( $h['scheme'] ) ] ) ? $def[ strtolower( $h['scheme'] ) ] : 0 );
		return $up === $hp || ( in_array( $up, $def, true ) && in_array( $hp, $def, true ) );
	}

	private static function resolve( $loc, $base ) {
		if ( preg_match( '#^https?://#i', $loc ) ) {
			return $loc;
		}
		$p = wp_parse_url( $base );
		$o = $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
		if ( 0 === strpos( $loc, '//' ) ) {
			return $p['scheme'] . ':' . $loc;
		}
		if ( '' !== $loc && '/' === $loc[0] ) {
			return $o . $loc;
		}
		$dir = isset( $p['path'] ) ? preg_replace( '#/[^/]*$#', '/', $p['path'] ) : '/';
		return $o . $dir . $loc;
	}

	private static function request( $url, $method ) {
		$internal = self::is_internal( $url );
		$args     = array(
			'timeout'             => (int) SBLM_Settings::get( 'timeout' ),
			'redirection'         => 0,
			'user-agent'          => 'Mozilla/5.0 (compatible; SiteByterLinkMonitor/' . SBLM_VERSION . '; +https://sitebyter.com)',
			'sslverify'           => $internal ? apply_filters( 'https_local_ssl_verify', false ) : true, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, intentional.
			'headers'             => array( 'Accept' => '*/*' ),
			'limit_response_size' => 8192,
		);
		if ( 'GET' === $method ) {
			return $internal ? wp_remote_get( $url, $args ) : wp_safe_remote_get( $url, $args );
		}
		return $internal ? wp_remote_head( $url, $args ) : wp_safe_remote_head( $url, $args );
	}

	/** @return array{state:string,code:int,hops:int,final:string,error:string} */
	public static function check( $url ) {
		$start = microtime( true );
		$cur   = $url;
		$seen  = array( $url => 1 );
		$hops  = 0;
		$code  = 0;
		while ( true ) {
			$res = self::request( $cur, 'HEAD' );
			if ( ! is_wp_error( $res ) ) {
				$code = (int) wp_remote_retrieve_response_code( $res );
				if ( $code >= 400 ) {
					$retry = self::request( $cur, 'GET' ); // Many servers mishandle HEAD.
					if ( ! is_wp_error( $retry ) ) {
						$res  = $retry;
						$code = (int) wp_remote_retrieve_response_code( $res );
					}
				}
			}
			if ( is_wp_error( $res ) ) {
				$msg = $res->get_error_message();
				if ( preg_match( '/timed out|timeout|cURL error 28/i', $msg ) ) {
					return self::out( 'timeout', 0, $hops, $cur, __( 'Timed out', 'sitebyter-link-monitor' ) );
				}
				if ( preg_match( '/ssl|certificate/i', $msg ) ) {
					return self::out( 'broken', 0, $hops, $cur, __( 'Security certificate problem', 'sitebyter-link-monitor' ) );
				}
				if ( preg_match( '/resolve host|getaddrinfo|name or service|Could not resolve/i', $msg ) ) {
					return self::out( 'broken', 0, $hops, $cur, __( 'Domain not found', 'sitebyter-link-monitor' ) );
				}
				return self::out( 'broken', 0, $hops, $cur, __( 'Could not connect', 'sitebyter-link-monitor' ) );
			}
			if ( $code >= 300 && $code < 400 ) {
				$loc = wp_remote_retrieve_header( $res, 'location' );
				if ( is_array( $loc ) ) {
					$loc = reset( $loc );
				}
				if ( ! $loc ) {
					return self::out( 'broken', $code, $hops, $cur, __( 'Redirect without a destination', 'sitebyter-link-monitor' ) );
				}
				$next = self::resolve( $loc, $cur );
				++$hops;
				if ( isset( $seen[ $next ] ) ) {
					return self::out( 'broken', $code, $hops, $next, __( 'Redirect loop', 'sitebyter-link-monitor' ) );
				}
				if ( $hops > self::MAX_HOPS || ( microtime( true ) - $start ) > 25 ) {
					return self::out( 'broken', $code, $hops, $next, __( 'Too many redirects', 'sitebyter-link-monitor' ) );
				}
				$seen[ $next ] = 1;
				$cur           = $next;
				continue;
			}
			break;
		}
		if ( $code >= 200 && $code < 300 ) {
			return self::out( 0 === $hops ? 'ok' : ( 1 === $hops ? 'redirect' : 'chain' ), $code, $hops, $cur, '' );
		}
		if ( in_array( $code, array( 401, 403, 429, 999 ), true ) ) {
			return self::out( 'blocked', $code, $hops, $cur, __( 'The site refused an automated check', 'sitebyter-link-monitor' ) );
		}
		if ( $code >= 500 ) {
			return self::out( 'server', $code, $hops, $cur, __( 'Server error', 'sitebyter-link-monitor' ) );
		}
		return self::out( 'broken', $code, $hops, $cur, 404 === $code || 410 === $code ? __( 'Not found', 'sitebyter-link-monitor' ) : __( 'Page not available', 'sitebyter-link-monitor' ) );
	}

	private static function out( $state, $code, $hops, $final, $error ) {
		return array(
			'state' => $state,
			'code'  => (int) $code,
			'hops'  => (int) $hops,
			'final' => $final,
			'error' => $error,
		);
	}
}
