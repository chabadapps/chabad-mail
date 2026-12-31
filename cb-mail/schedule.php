<?php
/**
 * "Send later" for CB Mail.
 * The compose window posts to /send with send_at (ISO time). cbm_r_send() saves the message here instead of sending
 * (attachments are already stored under CBM_FILES). WP-Cron (run every 5 minutes by the server's crontab:
 * `wp cron event run --due-now`) sends anything due through the normal cbm_r_send() path, as the person who scheduled it.
 * No sending on Shabbat is a setting (cbm_shab(), off until turned on): from a time on Friday until a time on Saturday, site time.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_sched_table() { global $wpdb; return $wpdb->prefix . 'cbm_sched'; }
function cbm_sched_install() {
	global $wpdb;
	if ( ! function_exists( 'dbDelta' ) ) require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . cbm_sched_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  send_at datetime NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'scheduled',
  payload longtext NOT NULL,
  atts longtext NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
  error text NULL,
  req_id varchar(40) NOT NULL DEFAULT '',
  taken_at datetime NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status_send (status, send_at),
  KEY req_id (req_id)
) " . $wpdb->get_charset_collate() . ';' );
}

/** Settings → Sending: no scheduled emails on Shabbat, for the whole app. Off by default. */
function cbm_shab() { $o = get_option( 'cbm_shab', array() ); return array_merge( array( 'on' => 0, 'from' => '16:00', 'to' => '21:00' ), is_array( $o ) ? $o : array() ); }
/** Why a moment is held and until when; without a moment: the last one asked about, else the hours set by hand. */
function cbm_shab_words( $ts = 0 ) { $ts = $ts ? $ts : (int) ( $GLOBALS['cbm_shab_ts'] ?? 0 ); if ( $ts && ( $w = cbm_hold_words( 'send', $ts ) ) ) return $w; $o = cbm_shab(); $t = function ( $h ) { return date( 'g:i A', strtotime( "2000-01-01 $h UTC" ) ); }; $z = date_default_timezone_get(); date_default_timezone_set( 'UTC' ); $w = 'Friday ' . $t( $o['from'] ) . ' to Saturday ' . $t( $o['to'] ); date_default_timezone_set( $z ); return $w; }
/** Is this moment (unix ts) held for scheduled emails: the hours above, or the automatic Shabbat and Yom Tov times (jcal.php)? */
function cbm_is_shabbat_time( $ts ) { $GLOBALS['cbm_shab_ts'] = (int) $ts; return cbm_hold_until( 'send', $ts ) > 0; }

/** Called from cbm_r_send() after attachments are saved. Returns a REST response array or WP_Error. */
function cbm_sched_store( WP_REST_Request $req, $atts ) {
	global $wpdb;
	$ts = strtotime( (string) $req['send_at'] );
	if ( ! $ts ) return new WP_Error( 'cbm', 'That send time wasn’t understood. Please pick it again.', array( 'status' => 400 ) );
	if ( $ts < time() + 60 ) return new WP_Error( 'cbm', 'Please pick a time at least a couple of minutes from now.', array( 'status' => 400 ) );
	if ( $ts > time() + 366 * DAY_IN_SECONDS ) return new WP_Error( 'cbm', 'Please pick a time within the next year.', array( 'status' => 400 ) );
	if ( cbm_is_shabbat_time( $ts ) ) return new WP_Error( 'cbm', 'Nothing is sent at that time (' . cbm_shab_words( $ts ) . '). Please pick another time.', array( 'status' => 400 ) );
	$payload = array();
	foreach ( array( 'from', 'to', 'cc', 'bcc', 'subject', 'html', 'separate', 'reply', 'save', 'tag' ) as $k ) $payload[ $k ] = (string) $req[ $k ];
	$payload['opts'] = wp_json_encode( cbm_opts( $req['opts'] ) );
	$ok = $wpdb->insert( cbm_sched_table(), array(
		'req_id' => cbm_req_id( $req['req_id'] ), 'send_at' => gmdate( 'Y-m-d H:i:s', $ts ), 'status' => 'scheduled', 'payload' => wp_json_encode( $payload ), 'atts' => wp_json_encode( $atts ),
		'user_id' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ),
	) );
	if ( ! $ok ) return new WP_Error( 'cbm', 'It could not be scheduled. Try again.', array( 'status' => 500 ) );
	$id = (int) $wpdb->insert_id;
	cbm_sched_ensure_cron();
	return array( 'scheduled' => $id, 'send_at' => gmdate( 'c', $ts ) );
}

// ---------- cron ----------
add_filter( 'cron_schedules', function ( $s ) { $s['cbm_5min'] = array( 'interval' => 300, 'display' => 'Every 5 minutes (CB Mail)' ); return $s; } );
function cbm_sched_ensure_cron() { if ( ! wp_next_scheduled( 'cbm_sched_tick' ) ) wp_schedule_event( time() + 60, 'cbm_5min', 'cbm_sched_tick' ); }
add_action( 'init', function () { if ( get_option( 'cbm_db' ) && ! wp_next_scheduled( 'cbm_sched_tick' ) ) cbm_sched_ensure_cron(); } );
add_action( 'cbm_sched_tick', 'cbm_sched_run' );

function cbm_sched_run( $only_id = 0 ) {
	global $wpdb;
	$T = cbm_sched_table(); $only_id = (int) $only_id;
	if ( ! $only_id ) {
		// taken by a run that stopped: when nothing was written down for sending yet, it is safe to take it again
		foreach ( $wpdb->get_results( "SELECT id, batch_id FROM $T WHERE status = 'sending' AND (taken_at IS NULL OR taken_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE)", ARRAY_A ) as $r ) {
			$b = (int) $r['batch_id'] ? (int) $r['batch_id'] : cbm_sched_batch_of( $r['id'] );
			if ( $b ) cbm_sched_close( $r['id'], $b ); else $wpdb->update( $T, array( 'status' => 'scheduled' ), array( 'id' => $r['id'], 'status' => 'sending' ) );
		}
		if ( cbm_is_shabbat_time( time() ) ) return 0; // set earlier, before this setting was on: it waits until Shabbat is out
	}
	$due = $only_id
		? $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $T WHERE id=%d AND status='scheduled'", $only_id ) )
		: $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $T WHERE status='scheduled' AND send_at <= %s ORDER BY send_at LIMIT 10", current_time( 'mysql', true ) ) );
	$prev_user = get_current_user_id();
	foreach ( $due as $id ) {
		if ( ! $wpdb->update( $T, array( 'status' => 'sending', 'taken_at' => gmdate( 'Y-m-d H:i:s' ), 'error' => null, 'batch_id' => 0 ), array( 'id' => $id, 'status' => 'scheduled' ) ) ) continue; // someone else took it
		$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE id=%d", $id ), ARRAY_A );
		$p   = (array) json_decode( $job['payload'], true );
		unset( $p['send_at'], $p['draft_id'] );
		$p['req_id'] = 'sched-' . $id . '-' . strtotime( $job['taken_at'] . ' UTC' );
		wp_set_current_user( (int) $job['user_id'] );
		$req = new WP_REST_Request( 'POST', '/cbmail/v1/send' );
		$req->set_body_params( $p );
		$GLOBALS['cbm_cron_atts'] = (array) json_decode( $job['atts'], true );
		try { $res = cbm_r_send( $req ); } catch ( Throwable $e ) { $res = new WP_Error( 'cbm', 'Something went wrong: ' . $e->getMessage(), array( 'id' => cbm_sched_batch_of( $id ) ) ); }
		unset( $GLOBALS['cbm_cron_atts'] );
		$b = is_wp_error( $res ) ? (int) ( ( (array) $res->get_error_data() )['id'] ?? 0 ) : (int) $res['id'];
		if ( $b ) cbm_sched_close( $id, $b );
		else $wpdb->update( $T, array( 'status' => 'failed', 'error' => $res->get_error_message() ), array( 'id' => $id ) );
		$now = $wpdb->get_row( $wpdb->prepare( "SELECT status, error FROM $T WHERE id=%d", $id ), ARRAY_A );
		if ( in_array( $now['status'], array( 'failed', 'partly' ), true ) && ! $only_id ) {
			$u = get_userdata( (int) $job['user_id'] );
			wp_mail( $u && is_email( $u->user_email ) ? $u->user_email : get_option( 'admin_email' ), 'Chabad Mail: a scheduled email was not ' . ( 'partly' === $now['status'] ? 'sent to everybody' : 'sent' ), 'The email "' . ( $p['subject'] ?? '' ) . '" scheduled for ' . get_date_from_gmt( $job['send_at'], 'D, M j, g:i A' ) . ( 'partly' === $now['status'] ? " did not reach everybody:\n\n" : " could not be sent:\n\n" ) . $now['error'] . "\n\nOpen Chabad Mail → Scheduled to try again." );
		}
	}
	wp_set_current_user( $prev_user );
	return count( $due );
}
/** The email a scheduled one became, if it was written down for sending. */
function cbm_sched_batch_of( $id ) { global $wpdb; $t = cbm_t(); return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['b']} WHERE req_id LIKE %s ORDER BY id DESC LIMIT 1", $wpdb->esc_like( 'sched-' . (int) $id . '-' ) . '%' ) ); }
/** Copy the real result to the Scheduled list: sent only when everybody's copy went out. */
function cbm_sched_close( $id, $batch ) {
	global $wpdb;
	$s = cbm_q_status( $batch );
	if ( 'gone' === $s['state'] ) $v = array( 'status' => 'cancelled' );
	elseif ( 'done' !== $s['state'] ) $v = array( 'status' => 'sending', 'taken_at' => gmdate( 'Y-m-d H:i:s' ), 'error' => $s['note'] ? $s['note'] : null );
	elseif ( ! $s['failed'] ) $v = array( 'status' => 'sent', 'error' => null );
	else $v = array( 'status' => $s['sent'] ? 'partly' : 'failed', 'error' => ( $s['sent'] ? 'Sent to ' . $s['sent'] . ' of ' . $s['total'] . '. Not sent to: ' . implode( ', ', array_slice( $s['failed'], 0, 20 ) ) . ( count( $s['failed'] ) > 20 ? ' and ' . ( count( $s['failed'] ) - 20 ) . ' more' : '' ) . '. ' : '' ) . ( $s['why'][0]['error'] ?? '' ) );
	$wpdb->update( cbm_sched_table(), $v + array( 'batch_id' => (int) $batch ), array( 'id' => (int) $id ) );
}
add_action( 'cbm_batch_done', function ( $batch ) {
	global $wpdb;
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . cbm_sched_table() . " WHERE batch_id = %d AND status IN ('sending','partly','failed')", $batch ) ) as $id ) cbm_sched_close( $id, $batch );
} );

// ---------- REST ----------
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/scheduled', array( 'methods' => 'GET', 'callback' => 'cbm_sched_r_list', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/scheduled/(?P<id>\d+)', array(
		array( 'methods' => 'GET', 'callback' => 'cbm_sched_r_get', 'permission_callback' => 'cbm_can' ),
		array( 'methods' => 'POST', 'callback' => 'cbm_sched_r_act', 'permission_callback' => 'cbm_can' ),
	) );
} );
function cbm_sched_count() { global $wpdb; return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . cbm_sched_table() . " WHERE status IN ('scheduled','sending')" ); }
function cbm_sched_r_list() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT * FROM ' . cbm_sched_table() . " WHERE status IN ('scheduled','sending','failed','partly') ORDER BY send_at LIMIT 100", ARRAY_A );
	$out  = array();
	foreach ( $rows as $r ) {
		$p = (array) json_decode( $r['payload'], true );
		$people = array();
		foreach ( array( 'to', 'cc', 'bcc' ) as $k ) foreach ( (array) json_decode( (string) ( $p[ $k ] ?? '' ), true ) as $x ) $people[] = ! empty( $x['name'] ) ? $x['name'] : ( $x['email'] ?? '' );
		$out[] = array( 'id' => (int) $r['id'], 'status' => $r['status'], 'batch' => (int) $r['batch_id'], 'send_at' => $r['send_at'] . 'Z', 'subject' => $p['subject'] ?? '', 'from' => $p['from'] ?? '',
			'people' => $people, 'separate' => ! empty( $p['separate'] ), 'snippet' => mb_substr( trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) ( $p['html'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) ) ), 0, 140 ),
			'attach' => count( (array) json_decode( $r['atts'], true ) ), 'error' => $r['error'] );
	}
	return array( 'items' => $out, 'count' => cbm_sched_count() );
}
function cbm_sched_r_act( WP_REST_Request $req ) {
	global $wpdb;
	$id = (int) $req['id']; $T = cbm_sched_table();
	$action = (string) $req['action'];
	if ( 'cancel' === $action ) {
		$n = $wpdb->query( $wpdb->prepare( "UPDATE $T SET status='cancelled' WHERE id=%d AND status IN ('scheduled','failed','partly')", $id ) );
		return $n ? array( 'ok' => true, 'count' => cbm_sched_count() ) : new WP_Error( 'cbm', 'It is already being sent.', array( 'status' => 409 ) );
	}
	if ( 'edit' === $action ) { // take it off the schedule and back into Drafts, so it can be changed and scheduled again
		$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE id=%d AND status IN ('scheduled','failed')", $id ), ARRAY_A );
		if ( $job && (int) $job['batch_id'] && preg_grep( '/^' . preg_quote( CBM_UNSURE, '/' ) . '/', array_column( cbm_q_status( (int) $job['batch_id'] )['why'], 'error' ) ) )
			return new WP_Error( 'cbm', 'This email may have gone out, so it was not put back into Drafts. Check your Sent folder first.', array( 'status' => 409 ) );
		if ( ! $job || ! $wpdb->query( $wpdb->prepare( "UPDATE $T SET status='cancelled' WHERE id=%d AND status IN ('scheduled','failed')", $id ) ) )
			return new WP_Error( 'cbm', 'It is already being sent.', array( 'status' => 409 ) );
		$p = (array) json_decode( $job['payload'], true );
		$payload = array();
		foreach ( array( 'from', 'to', 'cc', 'bcc', 'subject', 'reply', 'html', 'save', 'tag', 'opts' ) as $k ) $payload[ $k ] = (string) ( $p[ $k ] ?? '' );
		$payload['separate'] = ! empty( $p['separate'] ) ? '1' : '';
		$now = current_time( 'mysql', true );
		$atts = array_map( function ( $a ) { return $a + array( 'id' => wp_generate_password( 10, false ) ); }, (array) json_decode( (string) $job['atts'], true ) ); // scheduled by an older version: no ids yet
		$wpdb->insert( cbm_draft_table(), array( 'user_id' => get_current_user_id(), 'payload' => wp_json_encode( $payload ), 'atts' => wp_json_encode( $atts ), 'created_at' => $now, 'updated_at' => $now ) );
		return array( 'ok' => true, 'draft' => (int) $wpdb->insert_id, 'was' => $job['send_at'] . 'Z', 'count' => cbm_sched_count(), 'drafts' => cbm_draft_count() );
	}
	if ( 'now' === $action ) {
		$b = (int) $wpdb->get_var( $wpdb->prepare( "SELECT batch_id FROM $T WHERE id=%d AND status IN ('failed','partly')", $id ) );
		if ( $b ) { // it was tried already: only the people who did not get it, never a second copy
			$r = new WP_REST_Request( 'POST', '/cbmail/v1/send/retry' ); $r->set_body_params( array( 'id' => $b ) );
			$x = cbm_q_r_retry( $r );
			if ( is_wp_error( $x ) ) return $x;
			unset( $GLOBALS['cbm_q_after'] );
			$wpdb->update( $T, array( 'status' => 'sending', 'taken_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) );
			cbm_q_run( $b, 60 ); cbm_sched_close( $id, $b );
			$s = cbm_q_status( $b );
			return $s['failed'] && 'done' === $s['state'] ? new WP_Error( 'cbm', $s['why'][0]['error'], array( 'status' => 502 ) ) : array( 'ok' => true, 'id' => $b, 'count' => cbm_sched_count() );
		}
		$wpdb->query( $wpdb->prepare( "UPDATE $T SET status='scheduled', send_at=%s WHERE id=%d AND status IN ('scheduled','failed')", current_time( 'mysql', true ), $id ) );
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 300 );
		cbm_sched_run( $id );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT status, batch_id, error FROM $T WHERE id=%d", $id ), ARRAY_A );
		if ( 'failed' === $row['status'] ) return new WP_Error( 'cbm', $row['error'] ? $row['error'] : 'Not sent.', array( 'status' => 502 ) );
		return array( 'ok' => true, 'id' => (int) $row['batch_id'], 'count' => cbm_sched_count() );
	}
	return new WP_Error( 'cbm', 'Unknown action.', array( 'status' => 400 ) );
}

/** Preview of a scheduled email: filled in as the first person, unsubscribe link harmless. */
function cbm_sched_r_get( WP_REST_Request $req ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_sched_table() . ' WHERE id=%d', (int) $req['id'] ), ARRAY_A );
	if ( ! $row ) return new WP_Error( 'cbm', 'That scheduled email is gone.', array( 'status' => 404 ) );
	$p = (array) json_decode( $row['payload'], true );
	$people = array(); $first = null;
	foreach ( array( 'to', 'cc', 'bcc' ) as $k ) foreach ( (array) json_decode( (string) ( $p[ $k ] ?? '' ), true ) as $x ) {
		$e = sanitize_email( $x['email'] ?? '' ); if ( ! $e ) continue;
		$people[] = array( 'email' => $e, 'name' => sanitize_text_field( $x['name'] ?? '' ) );
		if ( ! $first ) $first = $x;
	}
	$who = $first && function_exists( 'cbm_test_person' ) ? cbm_test_person( sanitize_email( $first['email'] ), sanitize_text_field( $first['name'] ?? '' ) ) : array( 'first' => '', 'last' => '', 'title' => '', 'name' => '' );
	$html = cbm_fill( cbm_kses( (string) ( $p['html'] ?? '' ) ), $who, true );
	if ( function_exists( 'cbm_unsub_apply' ) && defined( 'CBM_TEST_TOKEN' ) ) $html = cbm_unsub_apply( $html, cbm_track_base( (string) $p['from'] ), CBM_TEST_TOKEN );
	if ( function_exists( 'cbm_acks_apply' ) ) $html = cbm_acks_apply( $html, cbm_track_base( (string) $p['from'] ), CBM_TEST_TOKEN );
	return array( 'id' => (int) $row['id'], 'status' => $row['status'], 'send_at' => $row['send_at'] . 'Z', 'from' => (string) ( $p['from'] ?? '' ),
		'subject' => cbm_fill( (string) ( $p['subject'] ?? '' ), $who, false ), 'separate' => ! empty( $p['separate'] ), 'people' => $people,
		'as' => $who['name'] ? $who['name'] : ( $first['email'] ?? '' ), 'html' => $html, 'error' => $row['error'],
		'attach' => array_map( function ( $a ) { return array( 'name' => $a['name'] ?? '', 'size' => (int) ( $a['size'] ?? 0 ) ); }, (array) json_decode( $row['atts'], true ) ) );
}
