<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SBLM_Admin {

	const SLUG = 'sitebyter-link-monitor';
	const PER  = 40;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'widget_register' ) );
		add_action( 'wp_ajax_sblm_recheck', array( __CLASS__, 'ajax_recheck' ) );
		add_action( 'wp_ajax_sblm_ignore', array( __CLASS__, 'ajax_ignore' ) );
		add_action( 'admin_post_sblm_bulk', array( __CLASS__, 'bulk' ) );
		add_action( 'admin_post_sblm_save_settings', array( __CLASS__, 'save_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SBLM_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function cap() {
		return apply_filters( 'sblm_capability', 'manage_options' );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open', 'sitebyter-link-monitor' ) . '</a>' );
		return $links;
	}

	public static function menu() {
		add_menu_page( __( 'Link Monitor', 'sitebyter-link-monitor' ), __( 'Link Monitor', 'sitebyter-link-monitor' ), self::cap(), self::SLUG, array( __CLASS__, 'render' ), 'dashicons-admin-links', 82 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sblm-admin', SBLM_URL . 'assets/css/admin.css', array(), SBLM_VERSION );
		wp_enqueue_script( 'sblm-admin', SBLM_URL . 'assets/js/admin.js', array(), SBLM_VERSION, true );
		$st = SBLM_Scanner::state();
		wp_localize_script(
			'sblm-admin',
			'SBLM',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sblm' ),
				'running' => ! empty( $st['running'] ),
				'i18n'    => array(
					'collecting' => __( 'Finding links in your content…', 'sitebyter-link-monitor' ),
					'checking'   => __( 'Checking links', 'sitebyter-link-monitor' ),
					'done'       => __( 'Scan complete. Loading results…', 'sitebyter-link-monitor' ),
					'error'      => __( 'Something went wrong. Reload and press Scan; results so far are kept.', 'sitebyter-link-monitor' ),
					'working'    => __( 'Working…', 'sitebyter-link-monitor' ),
				),
			)
		);
		do_action( 'sblm_enqueue_assets' );
	}

	public static function tabs() {
		$tabs = array(
			'overview' => __( 'Overview', 'sitebyter-link-monitor' ),
			'links'    => __( 'Links', 'sitebyter-link-monitor' ),
			'pages'    => __( 'Pages', 'sitebyter-link-monitor' ),
		);
		$tabs = apply_filters( 'sblm_tabs', $tabs );
		$tabs['settings'] = __( 'Settings', 'sitebyter-link-monitor' );
		return $tabs;
	}

	/* ---------------------------- Labels and hints ---------------------------- */

	public static function label( $l ) {
		switch ( $l->state ) {
			case 'ok':
				return __( 'OK', 'sitebyter-link-monitor' );
			case 'redirect':
				return __( 'Redirects', 'sitebyter-link-monitor' );
			case 'chain':
				/* translators: %d: number of redirects */
				return sprintf( __( 'Chain of %d redirects', 'sitebyter-link-monitor' ), (int) $l->hops );
			case 'blocked':
				/* translators: %d: HTTP status */
				return sprintf( __( 'Blocked (%d)', 'sitebyter-link-monitor' ), (int) $l->code );
			case 'timeout':
				return __( 'Timed out', 'sitebyter-link-monitor' );
			case 'server':
				/* translators: %d: HTTP status */
				return sprintf( __( 'Server error %d', 'sitebyter-link-monitor' ), (int) $l->code );
			case 'pending':
				return __( 'Not checked', 'sitebyter-link-monitor' );
		}
		if ( $l->code ) {
			return $l->code . ' ' . $l->error;
		}
		return $l->error ? $l->error : __( 'Broken', 'sitebyter-link-monitor' );
	}

	public static function badge_class( $state ) {
		$m = array(
			'broken'   => 'bad',
			'server'   => 'bad',
			'timeout'  => 'warn',
			'redirect' => 'info',
			'chain'    => 'warn',
			'blocked'  => 'mute',
			'ok'       => 'good',
		);
		return isset( $m[ $state ] ) ? $m[ $state ] : 'mute';
	}

	public static function hint( $l ) {
		switch ( $l->state ) {
			case 'redirect':
			case 'chain':
				/* translators: %s: final address */
				return sprintf( __( 'Point the link straight at the final address: %s', 'sitebyter-link-monitor' ), $l->final_url );
			case 'timeout':
				return __( 'The site did not answer in time. Recheck later before changing anything.', 'sitebyter-link-monitor' );
			case 'server':
				return __( 'The other site had a server error. It may be temporary, so recheck later.', 'sitebyter-link-monitor' );
			case 'blocked':
				return __( 'This site refuses automated checks, so the link may still work. Open it in your browser to be sure, or ignore it.', 'sitebyter-link-monitor' );
			case 'broken':
				if ( false !== stripos( $l->error, 'redirect' ) ) {
					return __( 'This address redirects in a circle or too many times. Fix the redirect on that page, or point the link somewhere else.', 'sitebyter-link-monitor' );
				}
				if ( 'img' === $l->kind ) {
					return __( 'The image file is missing. Upload it again or remove the image from the page.', 'sitebyter-link-monitor' );
				}
				return $l->internal ? __( 'This page no longer exists on your site. Point the link at the right page, or remove it.', 'sitebyter-link-monitor' ) : __( 'The other site returns an error. Replace the link with a working one, or remove it.', 'sitebyter-link-monitor' );
		}
		return '';
	}

	public static function ago( $mysql_gmt ) {
		return $mysql_gmt ? human_time_diff( strtotime( $mysql_gmt . ' UTC' ) ) : '';
	}

	/* ---------------------------------- Render ---------------------------------- */

	public static function render() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'sitebyter-link-monitor' ) );
		}
		$tabs = self::tabs();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		echo '<div class="wrap sblm-wrap"><h1>' . esc_html__( 'SiteByter Link Monitor', 'sitebyter-link-monitor' ) . '</h1>';
		if ( isset( $_GET['sblm_msg'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['sblm_msg'] ) ) ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		echo '<nav class="nav-tab-wrapper sblm-tabs">';
		foreach ( $tabs as $slug => $label ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $tab === $slug ? ' nav-tab-active' : '', esc_url( self::url( 'overview' === $slug ? array() : array( 'tab' => $slug ) ) ), esc_html( $label ) );
		}
		echo '</nav><div class="sblm-body">';
		if ( 'overview' === $tab ) {
			self::tab_overview();
		} elseif ( 'links' === $tab ) {
			self::tab_links();
		} elseif ( 'pages' === $tab ) {
			self::tab_pages();
		} elseif ( 'settings' === $tab ) {
			self::tab_settings();
		} else {
			do_action( 'sblm_tab_' . $tab );
		}
		echo '</div></div>';
	}

	private static function tab_overview() {
		global $wpdb;
		$st   = SBLM_Scanner::state();
		$scan = SBLM_Scanner::latest();
		$c    = SBLM_Scanner::counts();
		echo '<div class="sblm-card sblm-scan"><div><h2>' . esc_html__( 'Scan your site', 'sitebyter-link-monitor' ) . '</h2><p>' . esc_html__( 'Finds every link and image in your pages, posts and menus, then checks that each one still works. Nothing on your site is changed.', 'sitebyter-link-monitor' ) . '</p>';
		if ( $scan ) {
			/* translators: %s: time ago */
			echo '<p class="sblm-muted">' . esc_html( sprintf( __( 'Last scan %s ago.', 'sitebyter-link-monitor' ), self::ago( $scan->finished ) ) ) . '</p>';
		}
		echo '</div><div><button type="button" class="button button-primary button-hero" id="sblm-scan">' . esc_html( $scan ? __( 'Scan again', 'sitebyter-link-monitor' ) : __( 'Scan now', 'sitebyter-link-monitor' ) ) . '</button> ';
		echo '<button type="button" class="button" id="sblm-cancel"' . ( empty( $st['running'] ) ? ' hidden' : '' ) . '>' . esc_html__( 'Stop', 'sitebyter-link-monitor' ) . '</button></div>';
		echo '<div class="sblm-progress" id="sblm-progress" hidden><div class="sblm-bar"><span id="sblm-bar"></span></div><p class="sblm-muted" id="sblm-status"></p></div></div>';

		if ( ! $scan ) {
			echo '<div class="sblm-card sblm-empty"><p>' . esc_html__( 'No results yet. Press Scan now to check your site.', 'sitebyter-link-monitor' ) . '</p></div>';
			self::footer_notes();
			return;
		}

		$cards = array(
			'broken'   => array( __( 'Broken links', 'sitebyter-link-monitor' ), 'bad' ),
			'images'   => array( __( 'Missing images', 'sitebyter-link-monitor' ), 'bad' ),
			'server'   => array( __( 'Server errors', 'sitebyter-link-monitor' ), 'bad' ),
			'timeout'  => array( __( 'Timed out', 'sitebyter-link-monitor' ), 'warn' ),
			'redirect' => array( __( 'Redirects', 'sitebyter-link-monitor' ), 'info' ),
			'blocked'  => array( __( 'Blocked checks', 'sitebyter-link-monitor' ), 'mute' ),
		);
		$problems = $c['broken'] + $c['images'] + $c['server'] + $c['timeout'];
		echo '<div class="sblm-summary sblm-card"><div class="sblm-big ' . ( $problems ? 'sblm-t-bad' : 'sblm-t-good' ) . '">' . (int) $problems . '</div><div><strong>' . esc_html( $problems ? _n( 'link needs attention', 'links need attention', $problems, 'sitebyter-link-monitor' ) : __( 'No broken links found', 'sitebyter-link-monitor' ) ) . '</strong><br><span class="sblm-muted">';
		/* translators: 1: links checked, 2: pages */
		echo esc_html( sprintf( __( '%1$d distinct links and images checked across %2$d pages.', 'sitebyter-link-monitor' ), $c['total'] + $c['ignored'], (int) $scan->pages ) );
		echo '</span></div></div><div class="sblm-cards">';
		$map = array( 'broken' => 'broken', 'images' => 'images', 'server' => 'server', 'timeout' => 'timeout', 'redirect' => 'redirect', 'blocked' => 'blocked' );
		foreach ( $cards as $k => $def ) {
			printf( '<a class="sblm-card sblm-stat sblm-s-%s" href="%s"><b>%d</b><span>%s</span></a>', esc_attr( $def[1] ), esc_url( self::url( array( 'tab' => 'links', 'f' => $map[ $k ] ) ) ), (int) $c[ $k ], esc_html( $def[0] ) );
		}
		echo '</div>';

		$top = $wpdb->get_results( $wpdb->prepare( "SELECT l.*, COUNT(DISTINCT r.post_id) pages FROM %i l JOIN %i r ON r.link_id = l.id WHERE l.ignored = 0 AND l.state IN ('broken','server','timeout') GROUP BY l.id ORDER BY pages DESC, l.id ASC LIMIT 8", SBLM_DB::t( 'links' ), SBLM_DB::t( 'refs' ) ) );
		if ( $top ) {
			echo '<div class="sblm-card"><h2>' . esc_html__( 'Fix these first', 'sitebyter-link-monitor' ) . '</h2><table class="widefat striped sblm-table"><tbody>';
			foreach ( $top as $l ) {
				echo '<tr><td class="sblm-url"><span class="sblm-badge sblm-b-' . esc_attr( self::badge_class( $l->state ) ) . '">' . esc_html( self::label( $l ) ) . '</span></td><td class="sblm-url"><span class="sblm-kind">' . esc_html( 'img' === $l->kind ? __( 'Image', 'sitebyter-link-monitor' ) : __( 'Link', 'sitebyter-link-monitor' ) ) . '</span> ' . esc_html( self::short( $l->url ) ) . '</td><td class="sblm-num">';
				/* translators: %d: number of pages */
				echo esc_html( sprintf( _n( '%d page', '%d pages', $l->pages, 'sitebyter-link-monitor' ), $l->pages ) ) . '</td><td class="sblm-act"><a class="button button-small" href="' . esc_url( self::url( array( 'tab' => 'links', 's' => $l->url ) ) ) . '">' . esc_html__( 'Show', 'sitebyter-link-monitor' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		do_action( 'sblm_overview_after', $scan );
		self::footer_notes();
	}

	private static function footer_notes() {
		echo '<div class="sblm-card sblm-note"><strong>' . esc_html__( 'Good to know.', 'sitebyter-link-monitor' ) . '</strong> ' . esc_html__( 'Some sites refuse automated checks or are slow, so a link marked blocked or timed out may still work in a browser. Social networks are skipped by default. Always open a link yourself before removing it.', 'sitebyter-link-monitor' ) . '</div>';
		echo '<div class="sblm-card sblm-pro-note"><strong>' . esc_html__( 'Want more?', 'sitebyter-link-monitor' ) . '</strong> ' . esc_html__( 'Link Monitor Pro adds scheduled monitoring, email alerts, bulk fixes (replace a link everywhere, update redirects, unlink, remove images, with undo) and client reports. See sitebyter.com.', 'sitebyter-link-monitor' ) . '</div>';
	}

	public static function short( $url, $n = 80 ) {
		$u = preg_replace( '#^https?://(www\.)?#i', '', $url );
		return mb_strlen( $u ) > $n ? mb_substr( $u, 0, $n - 1 ) . '…' : $u;
	}

	/* ----------------------------------- Links ----------------------------------- */

	public static function filters() {
		return array(
			'problems' => __( 'All problems', 'sitebyter-link-monitor' ),
			'broken'   => __( 'Broken links', 'sitebyter-link-monitor' ),
			'images'   => __( 'Missing images', 'sitebyter-link-monitor' ),
			'server'   => __( 'Server errors', 'sitebyter-link-monitor' ),
			'timeout'  => __( 'Timed out', 'sitebyter-link-monitor' ),
			'redirect' => __( 'Redirects', 'sitebyter-link-monitor' ),
			'blocked'  => __( 'Blocked', 'sitebyter-link-monitor' ),
			'ignored'  => __( 'Ignored', 'sitebyter-link-monitor' ),
			'all'      => __( 'Everything', 'sitebyter-link-monitor' ),
		);
	}

	public static function where( $f ) {
		switch ( $f ) {
			case 'broken':
				return "l.ignored = 0 AND l.state = 'broken' AND l.kind = 'link'";
			case 'images':
				return "l.ignored = 0 AND l.state = 'broken' AND l.kind = 'img'";
			case 'server':
				return "l.ignored = 0 AND l.state = 'server'";
			case 'timeout':
				return "l.ignored = 0 AND l.state = 'timeout'";
			case 'redirect':
				return "l.ignored = 0 AND l.state IN ('redirect','chain')";
			case 'blocked':
				return "l.ignored = 0 AND l.state = 'blocked'";
			case 'ignored':
				return 'l.ignored = 1';
			case 'all':
				return 'l.ignored = 0';
		}
		return "l.ignored = 0 AND l.state IN ('broken','server','timeout')";
	}

	private static function tab_links() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$f    = isset( $_GET['f'] ) ? sanitize_key( wp_unslash( $_GET['f'] ) ) : 'problems';
		$f    = isset( self::filters()[ $f ] ) ? $f : 'problems';
		$s    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$post = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$pg   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! SBLM_Scanner::latest() ) {
			echo '<div class="sblm-card sblm-empty"><p>' . esc_html__( 'Run a scan from the Overview tab first.', 'sitebyter-link-monitor' ) . '</p></div>';
			return;
		}
		$c    = SBLM_Scanner::counts();
		$cnt  = array(
			'problems' => $c['broken'] + $c['images'] + $c['server'] + $c['timeout'],
			'broken'   => $c['broken'],
			'images'   => $c['images'],
			'server'   => $c['server'],
			'timeout'  => $c['timeout'],
			'redirect' => $c['redirect'],
			'blocked'  => $c['blocked'],
			'ignored'  => $c['ignored'],
			'all'      => $c['total'],
		);
		echo '<div class="sblm-filters">';
		foreach ( self::filters() as $k => $label ) {
			printf( '<a class="button%s" href="%s">%s <span class="sblm-count">%d</span></a>', $k === $f ? ' button-primary' : '', esc_url( self::url( array( 'tab' => 'links', 'f' => $k ) ) ), esc_html( $label ), (int) $cnt[ $k ] );
		}
		echo '</div>';

		$joins = '';
		$args  = array( SBLM_DB::t( 'links' ) );
		$where = self::where( $f );
		if ( $post ) {
			$joins .= ' JOIN ' . SBLM_DB::t( 'refs' ) . ' rf ON rf.link_id = l.id AND rf.post_id = %d AND rf.src = %s';
			array_push( $args, $post, 'post' );
		}
		if ( '' !== $s ) {
			$where .= ' AND l.url LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $s ) . '%';
		}
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT l.id) FROM %i l' . $joins . ' WHERE ' . $where, $args ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT l.* FROM %i l' . $joins . ' WHERE ' . $where . ' ORDER BY l.id DESC LIMIT %d OFFSET %d', array_merge( $args, array( self::PER, ( $pg - 1 ) * self::PER ) ) ) );

		echo '<form method="get" class="sblm-search"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="links"><input type="hidden" name="f" value="' . esc_attr( $f ) . '">';
		echo '<input type="search" name="s" value="' . esc_attr( $s ) . '" placeholder="' . esc_attr__( 'Search addresses', 'sitebyter-link-monitor' ) . '"> <button class="button">' . esc_html__( 'Search', 'sitebyter-link-monitor' ) . '</button>';
		if ( $post ) {
			echo ' <input type="hidden" name="post" value="' . (int) $post . '"><span class="sblm-muted">' . esc_html( sprintf( /* translators: %s: page title */ __( 'Only links on “%s”', 'sitebyter-link-monitor' ), get_the_title( $post ) ) ) . '</span> <a href="' . esc_url( self::url( array( 'tab' => 'links', 'f' => $f ) ) ) . '">' . esc_html__( 'Clear', 'sitebyter-link-monitor' ) . '</a>';
		}
		echo '</form>';

		if ( ! $rows ) {
			echo '<div class="sblm-card sblm-empty"><p>' . esc_html__( 'Nothing here. Good news.', 'sitebyter-link-monitor' ) . '</p></div>';
			return;
		}

		$ids  = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$refs = array();
		foreach ( $wpdb->get_results( 'SELECT r.link_id, r.post_id, r.src, r.anchor, r.kind FROM ' . SBLM_DB::t( 'refs' ) . ' r WHERE r.link_id IN (' . implode( ',', $ids ) . ') ORDER BY r.id ASC' ) as $r ) {
			$refs[ $r->link_id ][] = $r;
		}

		$bulk = array_merge(
			array(
				'recheck'  => __( 'Recheck', 'sitebyter-link-monitor' ),
				'ignore'   => __( 'Ignore', 'sitebyter-link-monitor' ),
				'unignore' => __( 'Stop ignoring', 'sitebyter-link-monitor' ),
			),
			(array) apply_filters( 'sblm_bulk_actions', array() )
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="sblm-bulk-form"><input type="hidden" name="action" value="sblm_bulk"><input type="hidden" name="return" value="' . esc_url( add_query_arg( array() ) ) . '">';
		wp_nonce_field( 'sblm_bulk' );
		echo '<div class="sblm-bulkbar"><select name="bulk_action"><option value="">' . esc_html__( 'Bulk actions', 'sitebyter-link-monitor' ) . '</option>';
		foreach ( $bulk as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		do_action( 'sblm_bulk_extra' );
		echo '<button class="button">' . esc_html__( 'Apply', 'sitebyter-link-monitor' ) . '</button> <span class="sblm-muted">' . esc_html( sprintf( /* translators: %d: count */ _n( '%d link', '%d links', $total, 'sitebyter-link-monitor' ), $total ) ) . '</span></div>';

		echo '<table class="widefat striped sblm-table sblm-links"><thead><tr><td class="check-column"><input type="checkbox" id="sblm-all"></td><th>' . esc_html__( 'Link', 'sitebyter-link-monitor' ) . '</th><th>' . esc_html__( 'Status', 'sitebyter-link-monitor' ) . '</th><th>' . esc_html__( 'Found on', 'sitebyter-link-monitor' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $l ) {
			$list = isset( $refs[ $l->id ] ) ? $refs[ $l->id ] : array();
			echo '<tr data-id="' . (int) $l->id . '"><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $l->id . '"></th>';
			echo '<td class="sblm-url"><span class="sblm-kind">' . esc_html( 'img' === $l->kind ? __( 'Image', 'sitebyter-link-monitor' ) : __( 'Link', 'sitebyter-link-monitor' ) ) . '</span> <a href="' . esc_url( $l->url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( self::short( $l->url, 70 ) ) . '</a>';
			if ( $l->final_url && $l->final_url !== $l->url && in_array( $l->state, array( 'redirect', 'chain' ), true ) ) {
				echo '<div class="sblm-muted">→ ' . esc_html( self::short( $l->final_url, 70 ) ) . '</div>';
			}
			$h = self::hint( $l );
			if ( $h ) {
				echo '<div class="sblm-hint">' . esc_html( $h ) . '</div>';
			}
			echo '</td><td><span class="sblm-badge sblm-b-' . esc_attr( self::badge_class( $l->state ) ) . '">' . esc_html( self::label( $l ) ) . '</span>';
			if ( $l->checked ) {
				echo '<div class="sblm-muted">' . esc_html( sprintf( /* translators: %s: time ago */ __( 'checked %s ago', 'sitebyter-link-monitor' ), self::ago( $l->checked ) ) ) . '</div>';
			}
			echo '</td><td class="sblm-where">';
			foreach ( array_slice( $list, 0, 3 ) as $r ) {
				if ( 'menu' === $r->src ) {
					echo '<div><a href="' . esc_url( admin_url( 'nav-menus.php' ) ) . '">' . esc_html( sprintf( /* translators: %s: menu item title */ __( 'Menu: %s', 'sitebyter-link-monitor' ), $r->anchor ) ) . '</a></div>';
					continue;
				}
				$title = get_the_title( $r->post_id );
				$edit  = get_edit_post_link( $r->post_id, 'raw' );
				echo '<div>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ? $title : __( '(no title)', 'sitebyter-link-monitor' ) ) . '</a>' : esc_html( $title ) );
				if ( '' !== $r->anchor ) {
					echo ' <span class="sblm-muted">“' . esc_html( $r->anchor ) . '”</span>';
				}
				echo '</div>';
			}
			if ( count( $list ) > 3 ) {
				echo '<div class="sblm-muted">' . esc_html( sprintf( /* translators: %d: count */ __( '+ %d more', 'sitebyter-link-monitor' ), count( $list ) - 3 ) ) . '</div>';
			}
			$acts = array(
				'recheck' => '<button type="button" class="button button-small sblm-do" data-do="recheck" data-id="' . (int) $l->id . '">' . esc_html__( 'Recheck', 'sitebyter-link-monitor' ) . '</button>',
				'ignore'  => '<button type="button" class="button button-small sblm-do" data-do="' . ( $l->ignored ? 'unignore' : 'ignore' ) . '" data-id="' . (int) $l->id . '">' . esc_html( $l->ignored ? __( 'Stop ignoring', 'sitebyter-link-monitor' ) : __( 'Ignore', 'sitebyter-link-monitor' ) ) . '</button>',
			);
			$acts = apply_filters( 'sblm_row_actions', $acts, $l );
			echo '</td><td class="sblm-act">' . wp_kses(
				implode( ' ', $acts ),
				array(
					'button' => array(
						'type'    => true,
						'class'   => true,
						'data-do' => true,
						'data-id' => true,
					),
					'a'      => array(
						'href'   => true,
						'class'  => true,
						'target' => true,
						'rel'    => true,
					),
				)
			) . '</td></tr>';
		}
		echo '</tbody></table></form>';

		$pages = (int) ceil( $total / self::PER );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pg, 'total' => $pages ) ) ) . '</div></div>';
		}
	}

	/* ---------------------------------- Pages ---------------------------------- */

	private static function tab_pages() {
		global $wpdb;
		if ( ! SBLM_Scanner::latest() ) {
			echo '<div class="sblm-card sblm-empty"><p>' . esc_html__( 'Run a scan from the Overview tab first.', 'sitebyter-link-monitor' ) . '</p></div>';
			return;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.post_id, r.src, COUNT(DISTINCT l.id) n, SUM(CASE WHEN l.kind = 'img' THEN 1 ELSE 0 END) imgs FROM %i r JOIN %i l ON l.id = r.link_id WHERE l.ignored = 0 AND l.state IN ('broken','server','timeout') GROUP BY r.post_id, r.src ORDER BY n DESC LIMIT 200", SBLM_DB::t( 'refs' ), SBLM_DB::t( 'links' ) ) );
		echo '<div class="sblm-card"><h2>' . esc_html__( 'Pages with problems', 'sitebyter-link-monitor' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="sblm-muted">' . esc_html__( 'No page has a broken link or missing image.', 'sitebyter-link-monitor' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped sblm-table"><thead><tr><th>' . esc_html__( 'Page', 'sitebyter-link-monitor' ) . '</th><th class="sblm-num">' . esc_html__( 'Problems', 'sitebyter-link-monitor' ) . '</th><th class="sblm-num">' . esc_html__( 'of which images', 'sitebyter-link-monitor' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			if ( 'menu' === $r->src ) {
				echo '<tr><td>' . esc_html__( 'Navigation menus', 'sitebyter-link-monitor' ) . '</td><td class="sblm-num">' . (int) $r->n . '</td><td class="sblm-num">–</td><td class="sblm-act"><a class="button button-small" href="' . esc_url( admin_url( 'nav-menus.php' ) ) . '">' . esc_html__( 'Edit menus', 'sitebyter-link-monitor' ) . '</a></td></tr>';
				continue;
			}
			$edit  = get_edit_post_link( $r->post_id, 'raw' );
			$title = get_the_title( $r->post_id );
			echo '<tr><td><strong>' . esc_html( $title ? $title : __( '(no title)', 'sitebyter-link-monitor' ) ) . '</strong><div class="sblm-muted">' . esc_html( self::short( (string) get_permalink( $r->post_id ), 70 ) ) . '</div></td><td class="sblm-num">' . (int) $r->n . '</td><td class="sblm-num">' . (int) $r->imgs . '</td><td class="sblm-act"><a class="button button-small" href="' . esc_url( self::url( array( 'tab' => 'links', 'post' => (int) $r->post_id ) ) ) . '">' . esc_html__( 'Show links', 'sitebyter-link-monitor' ) . '</a> ' . ( $edit ? '<a class="button button-small" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit page', 'sitebyter-link-monitor' ) . '</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* --------------------------------- Actions --------------------------------- */

	private static function ids_from( $raw ) {
		return array_slice( array_values( array_filter( array_map( 'absint', (array) $raw ) ) ), 0, 500 );
	}

	public static function apply_simple( $action, array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		$list = implode( ',', array_map( 'intval', $ids ) );
		if ( 'ignore' === $action || 'unignore' === $action ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ignored = %d WHERE id IN (' . $list . ')', SBLM_DB::t( 'links' ), 'ignore' === $action ? 1 : 0 ) );
			return count( $ids );
		}
		$n  = 0;
		$t0 = microtime( true );
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . SBLM_DB::t( 'links' ) . ' WHERE id IN (' . $list . ')' ) as $row ) {
			if ( ( microtime( true ) - $t0 ) > 20 ) {
				break;
			}
			SBLM_Scanner::check_row( $row );
			++$n;
		}
		return $n;
	}

	public static function ajax_recheck() {
		check_ajax_referer( 'sblm', 'nonce' );
		if ( ! current_user_can( self::cap() ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; ids are cast to integers.
		$ids = self::ids_from( isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array() );
		wp_send_json_success( array( 'n' => self::apply_simple( 'recheck', $ids ) ) );
	}

	public static function ajax_ignore() {
		check_ajax_referer( 'sblm', 'nonce' );
		if ( ! current_user_can( self::cap() ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ids = self::ids_from( isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array() );
		$act = isset( $_POST['flag'] ) && 'unignore' === sanitize_key( wp_unslash( $_POST['flag'] ) ) ? 'unignore' : 'ignore';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		wp_send_json_success( array( 'n' => self::apply_simple( $act, $ids ) ) );
	}

	public static function bulk() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'sitebyter-link-monitor' ) );
		}
		check_admin_referer( 'sblm_bulk' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$act = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids = self::ids_from( isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array() );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$msg = __( 'Choose an action and at least one link.', 'sitebyter-link-monitor' );
		if ( $act && $ids ) {
			if ( in_array( $act, array( 'recheck', 'ignore', 'unignore' ), true ) ) {
				/* translators: %d: number of links */
				$msg = sprintf( _n( 'Updated %d link.', 'Updated %d links.', self::apply_simple( $act, $ids ), 'sitebyter-link-monitor' ), count( $ids ) );
			} else {
				$msg = apply_filters( 'sblm_bulk_result', __( 'That action is not available.', 'sitebyter-link-monitor' ), $act, $ids );
			}
		}
		$back = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : self::url( array( 'tab' => 'links' ) );
		if ( 0 !== strpos( $back, admin_url() ) ) {
			$back = self::url( array( 'tab' => 'links' ) );
		}
		wp_safe_redirect( add_query_arg( 'sblm_msg', rawurlencode( $msg ), $back ) );
		exit;
	}

	/* --------------------------------- Settings --------------------------------- */

	private static function tab_settings() {
		$s     = SBLM_Settings::all();
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sblm-card sblm-settings"><input type="hidden" name="action" value="sblm_save_settings">';
		wp_nonce_field( 'sblm_settings' );
		echo '<h2>' . esc_html__( 'What to scan', 'sitebyter-link-monitor' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Content types', 'sitebyter-link-monitor' ) . '</th><td>';
		foreach ( $types as $t ) {
			echo '<label style="display:block"><input type="checkbox" name="sblm[post_types][]" value="' . esc_attr( $t->name ) . '"' . checked( in_array( $t->name, (array) $s['post_types'], true ), true, false ) . '> ' . esc_html( $t->labels->name ) . '</label>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Also check', 'sitebyter-link-monitor' ) . '</th><td><label style="display:block"><input type="checkbox" name="sblm[check_external]" value="1"' . checked( ! empty( $s['check_external'] ), true, false ) . '> ' . esc_html__( 'Links to other websites', 'sitebyter-link-monitor' ) . '</label><label style="display:block"><input type="checkbox" name="sblm[check_menus]" value="1"' . checked( ! empty( $s['check_menus'] ), true, false ) . '> ' . esc_html__( 'Custom links in navigation menus', 'sitebyter-link-monitor' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="sblm_to">' . esc_html__( 'Timeout', 'sitebyter-link-monitor' ) . '</label></th><td><input type="number" id="sblm_to" min="3" max="20" class="small-text" name="sblm[timeout]" value="' . esc_attr( $s['timeout'] ) . '"> ' . esc_html__( 'seconds per request', 'sitebyter-link-monitor' ) . '</td></tr>';
		echo '<tr><th scope="row"><label for="sblm_ex">' . esc_html__( 'Skip addresses containing', 'sitebyter-link-monitor' ) . '</label></th><td><textarea id="sblm_ex" name="sblm[exclude]" rows="5" class="large-text code">' . esc_textarea( $s['exclude'] ) . '</textarea><p class="description">' . esc_html__( 'One per line. Useful for sites that always block automated checks, such as social networks.', 'sitebyter-link-monitor' ) . '</p></td></tr></table>';
		do_action( 'sblm_settings_fields', $s );
		submit_button( __( 'Save settings', 'sitebyter-link-monitor' ) );
		echo '</form>';
	}

	public static function save_settings() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'sitebyter-link-monitor' ) );
		}
		check_admin_referer( 'sblm_settings' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in SBLM_Settings::sanitize().
		$in = isset( $_POST['sblm'] ) && is_array( $_POST['sblm'] ) ? map_deep( wp_unslash( $_POST['sblm'] ), 'sanitize_textarea_field' ) : array();
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_option( SBLM_Settings::OPTION, SBLM_Settings::sanitize( $in ), false );
		do_action( 'sblm_settings_saved' );
		wp_safe_redirect( self::url( array( 'tab' => 'settings', 'sblm_msg' => rawurlencode( __( 'Settings saved.', 'sitebyter-link-monitor' ) ) ) ) );
		exit;
	}

	/* ---------------------------- Dashboard widget ---------------------------- */

	public static function widget_register() {
		if ( current_user_can( self::cap() ) ) {
			wp_add_dashboard_widget( 'sblm_widget', __( 'Link Monitor', 'sitebyter-link-monitor' ), array( __CLASS__, 'widget' ) );
		}
	}

	public static function widget() {
		$scan = SBLM_Scanner::latest();
		if ( ! $scan ) {
			echo '<p>' . esc_html__( 'No scan yet.', 'sitebyter-link-monitor' ) . '</p><p><a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Scan now', 'sitebyter-link-monitor' ) . '</a></p>';
			return;
		}
		$c = SBLM_Scanner::counts();
		$p = $c['broken'] + $c['images'] + $c['server'] + $c['timeout'];
		echo '<p style="font-size:22px;margin:0"><strong>' . (int) $p . '</strong> <span style="font-size:13px">' . esc_html( _n( 'link needs attention', 'links need attention', $p, 'sitebyter-link-monitor' ) ) . '</span></p>';
		/* translators: 1: broken links, 2: missing images, 3: redirects */
		echo '<p>' . esc_html( sprintf( __( '%1$d broken links · %2$d missing images · %3$d redirects', 'sitebyter-link-monitor' ), $c['broken'], $c['images'], $c['redirect'] ) ) . '</p>';
		/* translators: %s: time ago */
		echo '<p class="description">' . esc_html( sprintf( __( 'Last scan %s ago.', 'sitebyter-link-monitor' ), self::ago( $scan->finished ) ) ) . '</p><p><a href="' . esc_url( self::url( array( 'tab' => 'links' ) ) ) . '">' . esc_html__( 'View details', 'sitebyter-link-monitor' ) . '</a></p>';
	}
}
