<?php
/**
 * What happened after an email went out, beyond opens and clicks. Three small tables every part of the app reads:
 *   {prefix}cbm_reply     someone answered (seen in a connected Gmail account)
 *   {prefix}cbm_outcome   something confirmed: a donation, a registration, an RSVP… (never just a click)
 *   {prefix}cbm_response  a response button in an email that the person pressed AND confirmed
 * Add rows only with the functions below: they ignore repeats and tell the rest of the app (actions cbm_reply, cbm_outcome, cbm_response).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_sig_t( $k ) { global $wpdb; return $wpdb->prefix . 'cbm_' . $k; } // reply | outcome | response
add_action( 'cbm_install', function () {
	global $wpdb;
	$c = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . cbm_sig_t( 'reply' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL,
  msg_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  acct varchar(190) NOT NULL DEFAULT '',
  thread varchar(40) NOT NULL DEFAULT '',
  ext_id varchar(64) NOT NULL DEFAULT '',
  secs int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY one (batch_id, ext_id),
  KEY email (email),
  KEY created_at (created_at)
) $c;" );
	dbDelta( 'CREATE TABLE ' . cbm_sig_t( 'outcome' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
  msg_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  type varchar(40) NOT NULL,
  label varchar(120) NOT NULL DEFAULT '',
  source varchar(40) NOT NULL DEFAULT '',
  ext_id varchar(120) NOT NULL,
  amount decimal(12,2) NULL,
  currency char(3) NOT NULL DEFAULT '',
  direct tinyint(1) NOT NULL DEFAULT 0,
  status varchar(12) NOT NULL DEFAULT 'confirmed',
  data text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY one (source, ext_id),
  KEY batch_id (batch_id),
  KEY email (email),
  KEY created_at (created_at)
) $c;" );
	dbDelta( 'CREATE TABLE ' . cbm_sig_t( 'response' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL,
  msg_id bigint(20) unsigned NOT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  choice varchar(190) NOT NULL DEFAULT '',
  data text NULL,
  changed int(10) unsigned NOT NULL DEFAULT 0,
  current tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY batch_id (batch_id),
  KEY msg_id (msg_id),
  KEY email (email)
) $c;" );
} );

/** $live = false: something from the past that is only being caught up with; nobody is told (no action).
 *  @return int new row id, or 0 when it was already known */
function cbm_signal_add( $kind, $row, $live = true ) {
	global $wpdb;
	$row  = array_merge( array( 'created_at' => gmdate( 'Y-m-d H:i:s' ) ), $row );
	$cols = array_keys( $row );
	$sql  = 'INSERT IGNORE INTO ' . cbm_sig_t( $kind ) . ' (' . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_map( function ( $v ) { global $wpdb; return null === $v ? 'NULL' : $wpdb->prepare( '%s', $v ); }, array_values( $row ) ) ) . ')';
	if ( ! $wpdb->query( $sql ) ) return 0;
	$row['id'] = (int) $wpdb->insert_id;
	if ( $live ) do_action( 'cbm_' . $kind, $row );
	return $row['id'];
}
/** All rows of one kind for some emails (batches), oldest first. */
function cbm_signals( $kind, $batches ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', (array) $batches ) );
	return $ids ? (array) $wpdb->get_results( 'SELECT * FROM ' . cbm_sig_t( $kind ) . ' WHERE batch_id IN (' . implode( ',', $ids ) . ') ORDER BY created_at, id', ARRAY_A ) : array();
}
