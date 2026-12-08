<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Collects every link from content, then checks each distinct address in small time-budgeted steps. */
class SBLM_Scanner {

	const STATE = 'sblm_state';

	public static function init() {
		add_action( 'wp_ajax_sblm_scan_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_sblm_scan_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_sblm_scan_cancel', array( __CLASS__, 'ajax_cancel' ) );
	}

	private static function guard() {
		check_ajax_referer( 'sblm', 'nonce' );
		if ( ! current_user_can( SBLM_Admin::cap() ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
	}

	public static function ajax_start() {
		self::guard();
		wp_send_json_success( self::public_state( self::start( 'manual' ) ) );
	}

	public static function ajax_step() {
		self::guard();
		wp_send_json_success( self::public_state( self::step( 8 ) ) );
	}

	public static function ajax_cancel() {
		self::guard();
		delete_option( self::STATE );
		wp_send_json_success( array( 'running' => false ) );
	}

	public static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function public_state( $s ) {
		if ( empty( $s ) ) {
			return array( 'running' => false );
		}
		$pct = 0;
		if ( 'collect' === $s['phase'] ) {
			$pct = (int) round( 35 * $s['i'] / max( 1, count( $s['ids'] ) ) );
		} else {
			$pct = 35 + (int) round( 65 * $s['checked'] / max( 1, $s['to_check'] ) );
		}
		return array(
			'running' => ! empty( $s['running'] ),
			'done'    => ! empty( $s['finished'] ),
			'phase'   => $s['phase'],
			'pct'     => min( 100, $pct ),
			'checked' => (int) $s['checked'],
			'total'   => (int) $s['to_check'],
			'current' => isset( $s['current'] ) ? $s['current'] : '',
		);
	}

	public static function start( $trigger ) {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . SBLM_DB::t( 'refs' ) );
		$types = (array) SBLM_Settings::get( 'post_types' );
		$ph    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($ph) ORDER BY ID ASC LIMIT 20000", $types ) );
		$s     = array(
			'running'  => true,
			'finished' => false,
			'trigger'  => $trigger,
			'started'  => current_time( 'mysql', true ),
			'phase'    => 'collect',
			'ids'      => array_map( 'intval', $ids ),
			'i'        => 0,
			'menus'    => false,
			'to_check' => 0,
			'checked'  => 0,
			'current'  => '',
		);
		update_option( self::STATE, $s, false );
		return $s;
	}

	/** Find or create the link row for a URL. */
	private static function link_id( $url, $kind, array &$cache ) {
		global $wpdb;
		$h = md5( $url );
		if ( isset( $cache[ $h ] ) ) {
			return $cache[ $h ];
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE url_hash = %s', SBLM_DB::t( 'links' ), $h ) );
		if ( ! $id ) {
			$wpdb->insert(
				SBLM_DB::t( 'links' ),
				array(
					'url_hash' => $h,
					'url'      => $url,
					'host'     => substr( (string) wp_parse_url( $url, PHP_URL_HOST ), 0, 190 ),
					'internal' => SBLM_Checker::is_internal( $url ) ? 1 : 0,
					'kind'     => $kind,
				)
			);
			$id = (int) $wpdb->insert_id;
		}
		$cache[ $h ] = $id;
		return $id;
	}

	private static function skip( $url ) {
		if ( ! SBLM_Settings::get( 'check_external' ) && ! SBLM_Checker::is_internal( $url ) ) {
			return true;
		}
		$l = strtolower( $url );
		foreach ( SBLM_Settings::excludes() as $x ) {
			if ( false !== strpos( $l, $x ) ) {
				return true;
			}
		}
		return false;
	}

	private static function store_refs( $post_id, $src, $items, array &$cache ) {
		global $wpdb;
		$vals = array();
		$args = array( SBLM_DB::t( 'refs' ) );
		foreach ( $items as $it ) {
			if ( self::skip( $it['url'] ) ) {
				continue;
			}
			$vals[] = '(%d,%d,%s,%s,%s,%s)';
			array_push( $args, self::link_id( $it['url'], $it['kind'], $cache ), $post_id, $src, $it['kind'], $it['anchor'], $it['raw'] );
		}
		if ( $vals ) {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (link_id, post_id, src, kind, anchor, raw) VALUES ' . implode( ',', $vals ), $args ) );
		}
	}

	public static function step( $budget = 8 ) {
		global $wpdb;
		$s = self::state();
		if ( empty( $s ) || empty( $s['running'] ) ) {
			return $s;
		}
		$t0    = microtime( true );
		$cache = array();

		if ( 'collect' === $s['phase'] ) {
			$n = count( $s['ids'] );
			while ( $s['i'] < $n && ( microtime( true ) - $t0 ) < $budget ) {
				$chunk = array_slice( $s['ids'], $s['i'], 20 );
				$ph    = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID IN ($ph)", $chunk ) );
				foreach ( $rows as $r ) {
					self::store_refs( (int) $r->ID, 'post', SBLM_Extractor::extract( $r->post_content ), $cache );
				}
				$s['i'] += count( $chunk );
			}
			if ( $s['i'] >= $n && ( microtime( true ) - $t0 ) < $budget ) {
				if ( ! $s['menus'] && SBLM_Settings::get( 'check_menus' ) ) {
					foreach ( (array) get_terms( array( 'taxonomy' => 'nav_menu', 'hide_empty' => true, 'fields' => 'ids' ) ) as $mid ) {
						foreach ( (array) wp_get_nav_menu_items( $mid ) as $mi ) {
							if ( 'custom' === $mi->type && ! empty( $mi->url ) ) {
								$u = SBLM_Extractor::normalize( $mi->url );
								if ( $u ) {
									self::store_refs( (int) $mi->ID, 'menu', array( array( 'url' => $u, 'raw' => $mi->url, 'kind' => 'link', 'anchor' => mb_substr( $mi->title, 0, 120 ) ) ), $cache );
								}
							}
						}
					}
				}
				$s['menus'] = true;
				// Forget addresses no longer used anywhere, then count the work.
				$wpdb->query( 'DELETE FROM ' . SBLM_DB::t( 'links' ) . ' WHERE id NOT IN (SELECT link_id FROM ' . SBLM_DB::t( 'refs' ) . ')' );
				$s['to_check'] = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SBLM_DB::t( 'links' ) );
				$s['phase']    = 'check';
			}
		}

		if ( 'check' === $s['phase'] ) {
			while ( ( microtime( true ) - $t0 ) < $budget ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE checked IS NULL OR checked < %s ORDER BY id ASC LIMIT 1', SBLM_DB::t( 'links' ), $s['started'] ) );
				if ( ! $row ) {
					$s['running']  = false;
					$s['finished'] = true;
					break;
				}
				self::check_row( $row );
				$s['current'] = $row->url;
				++$s['checked'];
			}
		}

		if ( ! empty( $s['finished'] ) ) {
			self::finish( $s['trigger'] );
			delete_option( self::STATE );
			return $s;
		}
		update_option( self::STATE, $s, false );
		return $s;
	}

	public static function problem_states() {
		return array( 'broken', 'server', 'timeout' );
	}

	/** Check one stored link and save the result. */
	public static function check_row( $row ) {
		global $wpdb;
		$r   = SBLM_Checker::check( $row->url );
		$bad = in_array( $r['state'], self::problem_states(), true );
		$was = in_array( $row->state, self::problem_states(), true );
		$wpdb->update(
			SBLM_DB::t( 'links' ),
			array(
				'state'        => $r['state'],
				'code'         => $r['code'],
				'hops'         => $r['hops'],
				'final_url'    => $r['final'],
				'error'        => $r['error'],
				'checked'      => current_time( 'mysql', true ),
				'broken_since' => $bad ? ( $was && $row->broken_since ? $row->broken_since : current_time( 'mysql', true ) ) : null,
			),
			array( 'id' => (int) $row->id )
		);
		return $r;
	}

	/** Counts for the overview, ignoring links the user has dismissed. */
	public static function counts() {
		global $wpdb;
		$t   = SBLM_DB::t( 'links' );
		$out = array(
			'total'    => 0,
			'ok'       => 0,
			'broken'   => 0,
			'images'   => 0,
			'server'   => 0,
			'timeout'  => 0,
			'redirect' => 0,
			'blocked'  => 0,
			'ignored'  => 0,
		);
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT state, kind, ignored, COUNT(*) c FROM %i GROUP BY state, kind, ignored', $t ) ) as $r ) {
			$c = (int) $r->c;
			if ( $r->ignored ) {
				$out['ignored'] += $c;
				continue;
			}
			$out['total'] += $c;
			if ( 'ok' === $r->state ) {
				$out['ok'] += $c;
			} elseif ( 'broken' === $r->state ) {
				$out[ 'img' === $r->kind ? 'images' : 'broken' ] += $c;
			} elseif ( 'redirect' === $r->state || 'chain' === $r->state ) {
				$out['redirect'] += $c;
			} elseif ( isset( $out[ $r->state ] ) ) {
				$out[ $r->state ] += $c;
			}
		}
		return $out;
	}

	private static function finish( $trigger ) {
		global $wpdb;
		$c = self::counts();
		$wpdb->insert(
			SBLM_DB::t( 'scans' ),
			array(
				'finished'   => current_time( 'mysql', true ),
				'trigger_by' => 'scheduled' === $trigger ? 'scheduled' : 'manual',
				'total'      => $c['total'],
				'ok'         => $c['ok'],
				'c_broken'   => $c['broken'],
				'c_images'   => $c['images'],
				'c_server'   => $c['server'],
				'c_timeout'  => $c['timeout'],
				'c_redirect' => $c['redirect'],
				'c_blocked'  => $c['blocked'],
				'pages'      => (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT post_id) FROM ' . SBLM_DB::t( 'refs' ) ),
			)
		);
		$keep = max( 1, (int) apply_filters( 'sblm_keep_scans', 30 ) );
		$old  = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1000 OFFSET %d', SBLM_DB::t( 'scans' ), $keep ) );
		if ( $old ) {
			$wpdb->query( 'DELETE FROM ' . SBLM_DB::t( 'scans' ) . ' WHERE id IN (' . implode( ',', array_map( 'intval', $old ) ) . ')' );
		}
		$scan_id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . SBLM_DB::t( 'scans' ) );
		do_action( 'sblm_scan_complete', $scan_id, $trigger );
	}

	public static function latest() {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', SBLM_DB::t( 'scans' ) ) );
	}
}
