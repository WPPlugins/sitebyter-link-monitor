<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SBLM_DB {
	const VERSION = '1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'sblm_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( 'CREATE TABLE ' . self::t( 'links' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url_hash char(32) NOT NULL,
  url text NOT NULL,
  host varchar(190) NOT NULL DEFAULT '',
  internal tinyint(1) unsigned NOT NULL DEFAULT 0,
  kind varchar(6) NOT NULL DEFAULT 'link',
  state varchar(12) NOT NULL DEFAULT 'pending',
  code smallint(5) unsigned NOT NULL DEFAULT 0,
  hops tinyint(3) unsigned NOT NULL DEFAULT 0,
  final_url text,
  error varchar(190) NOT NULL DEFAULT '',
  checked datetime DEFAULT NULL,
  broken_since datetime DEFAULT NULL,
  ignored tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY state (state)
) $c;" );

		dbDelta( 'CREATE TABLE ' . self::t( 'refs' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  link_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  src varchar(6) NOT NULL DEFAULT 'post',
  kind varchar(6) NOT NULL DEFAULT 'link',
  anchor varchar(190) NOT NULL DEFAULT '',
  raw varchar(1000) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY link_id (link_id),
  KEY post_id (post_id)
) $c;" );

		dbDelta( 'CREATE TABLE ' . self::t( 'scans' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  finished datetime DEFAULT NULL,
  trigger_by varchar(12) NOT NULL DEFAULT 'manual',
  total int(11) unsigned NOT NULL DEFAULT 0,
  ok int(11) unsigned NOT NULL DEFAULT 0,
  c_broken int(11) unsigned NOT NULL DEFAULT 0,
  c_images int(11) unsigned NOT NULL DEFAULT 0,
  c_server int(11) unsigned NOT NULL DEFAULT 0,
  c_timeout int(11) unsigned NOT NULL DEFAULT 0,
  c_redirect int(11) unsigned NOT NULL DEFAULT 0,
  c_blocked int(11) unsigned NOT NULL DEFAULT 0,
  pages int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id)
) $c;" );

		dbDelta( 'CREATE TABLE ' . self::t( 'fixlog' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch varchar(20) NOT NULL DEFAULT '',
  made datetime DEFAULT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(16) NOT NULL DEFAULT '',
  detail varchar(255) NOT NULL DEFAULT '',
  before_content longtext,
  after_hash char(32) NOT NULL DEFAULT '',
  undone tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY batch (batch)
) $c;" );

		update_option( 'sblm_db_version', self::VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'sblm_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}
}
