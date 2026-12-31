<?php
/**
 * Follow-up reminders (table {prefix}cbm_followup). Kinds:
 *   noreply     remind me if they have not replied. An answer (Gmail conversation, cbm_reply, a confirmed response button) clears it by itself
 *   regardless  remind me either way
 *   thank       remind me to thank this person
 *   date        remind me to contact this person on a date
 * About a Gmail conversation (acct + thread), a tracked email (batch_id) or just a person (email).
 * A missing open is never read as "ignored": only a missing reply counts, and only where replies can be seen (connected Gmail accounts).
 * When it is time: a notification, the conversation comes back to the Inbox as unread, and it stays under Follow-ups until marked done.
 * Never on Shabbat (cbm_hold_until( 'followup' ), jcal.php).
 *   GET /followups [?view=all]   POST /followup   POST /followup/act {fid, action: done|undo|snooze|delete}   POST /followup/cancel
 * Other parts of the app: cbm_followup_add( array( type, email | batch_id | acct + thread, name, subject, note, due | days ) ) → id or WP_Error.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_flw_t() { global $wpdb; return $wpdb->prefix . 'cbm_followup'; }
function cbm_flw_types() { return array( 'noreply', 'regardless', 'thank', 'date' ); }
add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_flw_t() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  type varchar(12) NOT NULL DEFAULT 'noreply',
  status varchar(10) NOT NULL DEFAULT 'pending',
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  acct varchar(190) NOT NULL DEFAULT '',
  thread varchar(40) NOT NULL DEFAULT '',
  batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
  subject varchar(255) NOT NULL DEFAULT '',
  note text NULL,
  since datetime NOT NULL,
  due_at datetime NOT NULL,
  notified_at datetime NULL,
  checked_at datetime NULL,
  done_at datetime NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status_due (status, due_at),
  KEY email (email),
  KEY batch_id (batch_id),
  KEY thread (thread)
) " . $wpdb->get_charset_collate() . ';' );
	$old = get_option( 'cbm_followups', array() ); // reminders from before there was a table
	if ( is_array( $old ) && $old && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', cbm_flw_t() ) ) ) {
		foreach ( $old as $x ) {
			if ( empty( $x['id'] ) || empty( $x['due'] ) ) continue;
			$wpdb->insert( cbm_flw_t(), array( 'type' => 'noreply', 'acct' => (string) ( $x['acct'] ?? '' ), 'thread' => (string) $x['id'], 'name' => (string) ( $x['to'] ?? '' ), 'subject' => (string) ( $x['subject'] ?? '' ),
				'since' => gmdate( 'Y-m-d H:i:s', (int) ( $x['since'] ?? time() ) ), 'due_at' => gmdate( 'Y-m-d H:i:s', (int) $x['due'] ), 'created_at' => gmdate( 'Y-m-d H:i:s', (int) ( $x['since'] ?? time() ) ) ) );
		}
		delete_option( 'cbm_followups' );
	}
} );

/** Per-message choice in the compose window: { type, days | at (unix), note }, or '' for none. Made into a reminder once the email is sent. */
add_filter( 'cbm_opts_defs', function ( $d ) {
	$d['followup'] = array( '', function ( $v ) {
		if ( ! is_array( $v ) || ! in_array( $v['type'] ?? '', cbm_flw_types(), true ) ) return '';
		return array( 'type' => $v['type'], 'days' => max( 0, min( 365, (int) ( $v['days'] ?? 0 ) ) ), 'at' => max( 0, (int) ( $v['at'] ?? 0 ) ), 'note' => mb_substr( sanitize_textarea_field( (string) ( $v['note'] ?? '' ) ), 0, 1000 ) );
	} );
	return $d;
} );
add_action( 'cbm_sent', function ( $batch_id, $req = null ) {
	global $wpdb;
	$t = cbm_t();
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT id, subject, from_header, separate, gmail_thread, opts, created_at FROM {$t['b']} WHERE id = %d", (int) $batch_id ), ARRAY_A );
	if ( ! $b ) return;
	$raw = json_decode( (string) $b['opts'], true );
	if ( empty( $raw['followup'] ) && null !== $req ) { $o = $req['opts'] ?? ''; $raw = is_array( $o ) ? $o : json_decode( (string) $o, true ); }
	$f = empty( $raw['followup'] ) ? '' : cbm_opts( array( 'followup' => $raw['followup'] ) )['followup'];
	if ( ! $f || $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_flw_t() . ' WHERE batch_id = %d LIMIT 1', (int) $b['id'] ) ) ) return; // told twice about one email: one reminder
	cbm_followup_add( array( 'type' => $f['type'], 'batch_id' => (int) $b['id'], 'due' => $f['at'] > time() + 60 ? $f['at'] : 0, 'days' => $f['days'] ? $f['days'] : 1, 'since' => (int) strtotime( $b['created_at'] . ' UTC' ), 'note' => $f['note'] ) );
}, 10, 2 );

/** People on a tracked email: [ email => name ]. */
function cbm_flw_people( $batch ) {
	global $wpdb;
	$t = cbm_t(); $out = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT LOWER(email) email, name FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' AND status <> 'failed' ORDER BY id", (int) $batch ), ARRAY_A ) as $r ) $out[ $r['email'] ] = (string) $r['name'];
	return $out;
}
function cbm_flw_name( $email ) {
	global $wpdb;
	if ( function_exists( 'cbm_book_get' ) && ! cbm_civi() && ( $b = cbm_book_get( $email ) ) && '' !== cbm_book_name( $b ) ) return cbm_book_name( $b );
	$t = cbm_t();
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$t['m']} WHERE email = %s AND name <> '' ORDER BY id DESC LIMIT 1", $email ) );
}

function cbm_followup_add( $a ) {
	global $wpdb;
	$a = array_merge( array( 'type' => 'noreply', 'email' => '', 'name' => '', 'acct' => '', 'thread' => '', 'batch_id' => 0, 'subject' => '', 'note' => '', 'due' => 0, 'days' => 0, 'since' => 0, 'id' => 0 ), (array) $a );
	$type = in_array( $a['type'], cbm_flw_types(), true ) ? $a['type'] : 'noreply';
	$email = strtolower( sanitize_email( (string) $a['email'] ) ); $acct = strtolower( trim( (string) $a['acct'] ) ); $thread = preg_replace( '/[^0-9a-f]/i', '', (string) $a['thread'] ); $batch = (int) $a['batch_id'];
	$name = trim( sanitize_text_field( (string) $a['name'] ) ); $subject = trim( sanitize_text_field( (string) $a['subject'] ) ); $since = (int) $a['since'] ? (int) $a['since'] : time();
	if ( $batch ) {
		$t = cbm_t();
		$b = $wpdb->get_row( $wpdb->prepare( "SELECT subject, from_header, separate, gmail_thread FROM {$t['b']} WHERE id = %d", $batch ), ARRAY_A );
		if ( ! $b ) return new WP_Error( 'cbm', 'That email was not found.', array( 'status' => 404 ) );
		if ( '' === $subject ) $subject = (string) $b['subject'];
		$p = cbm_flw_people( $batch );
		if ( 1 === count( $p ) ) { $email = $email ? $email : (string) key( $p ); if ( '' === $name ) $name = (string) reset( $p ); }
		elseif ( '' === $name && ! $email && $p ) $name = count( $p ) . ' people';
		if ( ! $thread && ! $b['separate'] && $b['gmail_thread'] ) { $thread = $b['gmail_thread']; $acct = cbm_email_of( $b['from_header'] ); } // sent through Gmail: the conversation itself can come back
	}
	if ( ! $batch && ! $thread && ! is_email( $email ) ) return new WP_Error( 'cbm', 'Choose a person or an email first.', array( 'status' => 400 ) );
	if ( $thread && '' === $acct ) return new WP_Error( 'cbm', 'That conversation was not found.', array( 'status' => 404 ) );
	if ( '' === $name && $email ) $name = cbm_flw_name( $email );
	$due = is_numeric( $a['due'] ) ? (int) $a['due'] : (int) strtotime( (string) $a['due'] );
	if ( ! $due ) $due = time() + max( 1, min( 365, (int) $a['days'] ) ) * DAY_IN_SECONDS;
	if ( $due < time() - HOUR_IN_SECONDS ) return new WP_Error( 'cbm', 'Please pick a time in the future.', array( 'status' => 400 ) );
	if ( $due > time() + 5 * YEAR_IN_SECONDS ) return new WP_Error( 'cbm', 'Please pick a closer date.', array( 'status' => 400 ) );
	$row = array( 'type' => $type, 'email' => $email, 'name' => mb_substr( $name, 0, 190 ), 'acct' => $acct, 'thread' => $thread, 'batch_id' => $batch, 'subject' => mb_substr( $subject, 0, 250 ),
		'note' => mb_substr( trim( sanitize_textarea_field( (string) $a['note'] ) ), 0, 2000 ), 'due_at' => gmdate( 'Y-m-d H:i:s', cbm_after_shabbat( $due ) ), 'notified_at' => null, 'checked_at' => null, 'status' => 'pending', 'done_at' => null );
	$id = (int) $a['id'];
	if ( ! $id && $thread ) $id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_flw_t() . " WHERE status = 'pending' AND acct = %s AND thread = %s ORDER BY id DESC LIMIT 1", $acct, $thread ) ); // one reminder per conversation or email: setting it again changes it
	elseif ( ! $id && $batch ) $id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_flw_t() . " WHERE status = 'pending' AND batch_id = %d AND email = %s ORDER BY id DESC LIMIT 1", $batch, $email ) );
	if ( $id ) { $wpdb->update( cbm_flw_t(), $row, array( 'id' => $id ) ); return $id; }
	$row += array( 'user_id' => get_current_user_id(), 'since' => gmdate( 'Y-m-d H:i:s', $since ), 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
	return $wpdb->insert( cbm_flw_t(), $row ) ? (int) $wpdb->insert_id : new WP_Error( 'cbm', 'The reminder was not saved.', array( 'status' => 500 ) );
}

/** Reminders for the list, a person (sidebar) or a check. $w = extra SQL after WHERE. */
function cbm_flw_rows( $w, $limit = 300 ) { global $wpdb; return (array) $wpdb->get_results( 'SELECT * FROM ' . cbm_flw_t() . " WHERE $w LIMIT " . (int) $limit, ARRAY_A ); }
function cbm_flw_of( $email ) { global $wpdb; return array_map( 'cbm_flw_out', cbm_flw_rows( $wpdb->prepare( "status = 'pending' AND email = %s ORDER BY due_at", strtolower( $email ) ), 10 ) ); }
function cbm_flw_due_count() { global $wpdb; return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . cbm_flw_t() . " WHERE status = 'pending' AND due_at <= UTC_TIMESTAMP()" ); }
function cbm_flw_out( $r ) {
	$z   = function ( $d ) { return $d ? str_replace( ' ', 'T', $d ) . 'Z' : null; };
	$due = strtotime( $r['due_at'] . ' UTC' ) <= time();
	$out = array( 'fid' => (int) $r['id'], 'type' => $r['type'], 'state' => 'pending' === $r['status'] ? ( $due ? 'due' : 'upcoming' ) : 'done', 'status' => $r['status'], 'email' => $r['email'], 'name' => $r['name'], 'batch' => (int) $r['batch_id'],
		'acct' => $r['acct'], 'id' => $r['thread'], 'subject' => $r['subject'], 'to' => '' !== $r['name'] ? $r['name'] : $r['email'], 'note' => (string) $r['note'], 'due' => $z( $r['due_at'] ), 'since' => $z( $r['since'] ), 'done' => $z( $r['done_at'] ),
		'checking' => 'noreply' === $r['type'] && $due && ! $r['notified_at'] );
	if ( 'pending' === $r['status'] && $r['batch_id'] && ! $r['email'] ) { // several people: who has not answered yet
		$p = cbm_flw_people( $r['batch_id'] ); $left = 'noreply' === $r['type'] ? array_diff_key( $p, cbm_flw_answers( $r ) ) : $p;
		$out['of'] = count( $p ); $out['left'] = array();
		foreach ( $left as $e => $n ) $out['left'][] = array( 'email' => $e, 'name' => $n );
	}
	return $out;
}

/* ---------- has it been answered? ---------- */
/** Who answered a tracked email since the reminder was set: [ email => 1 ]. Replies seen in Gmail + confirmed response buttons. */
function cbm_flw_answers( $r ) {
	global $wpdb;
	$l = array();
	foreach ( array( 'reply', 'response' ) as $k ) $l = array_merge( $l, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT LOWER(email) FROM ' . cbm_sig_t( $k ) . ' WHERE batch_id = %d AND created_at >= %s', (int) $r['batch_id'], $r['since'] ) ) );
	return array_fill_keys( $l, 1 );
}
/** true = answered, false = no answer seen, null = could not look just now. */
function cbm_flw_answered( $r ) {
	global $wpdb;
	$since = strtotime( $r['since'] . ' UTC' );
	if ( $r['batch_id'] ) {
		$a = cbm_flw_answers( $r );
		if ( $r['email'] ? isset( $a[ $r['email'] ] ) : ( $a && ! array_diff_key( cbm_flw_people( $r['batch_id'] ), $a ) ) ) return true;
	}
	if ( $r['thread'] && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sig_t( 'reply' ) . ' WHERE acct = %s AND thread = %s AND created_at >= %s LIMIT 1', $r['acct'], $r['thread'], $r['since'] ) ) ) return true;
	if ( ! $r['batch_id'] && ! $r['thread'] && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sig_t( 'reply' ) . ' WHERE email = %s AND created_at >= %s LIMIT 1', $r['email'], $r['since'] ) ) ) return true;
	$heads = array( 'format' => 'metadata', 'metadataHeaders' => array( 'From', 'Auto-Submitted', 'X-Autoreply', 'X-Autorespond', 'Precedence' ) );
	if ( $r['thread'] ) {
		if ( ! cbm_g_has( $r['acct'] ) ) return null;
		$th = cbm_g_call( $r['acct'], 'GET', 'threads/' . $r['thread'], $heads );
		if ( is_wp_error( $th ) ) return null;
		foreach ( (array) ( $th['messages'] ?? array() ) as $m ) if ( (int) ( $m['internalDate'] ?? 0 ) / 1000 > $since && cbm_flw_real( $m ) ) return true;
		return false;
	}
	if ( ! $r['email'] ) return false;
	$null = false;
	foreach ( cbm_g_accounts() as $e => $x ) { // sent another way: did they write to one of the connected Gmail accounts?
		if ( ! empty( $x['error'] ) ) continue;
		$l = cbm_g_call( $e, 'GET', 'messages', array( 'q' => 'from:' . $r['email'] . ' after:' . $since, 'maxResults' => 3 ) );
		if ( is_wp_error( $l ) ) { $null = true; continue; }
		foreach ( (array) ( $l['messages'] ?? array() ) as $m ) {
			$m = cbm_g_call( $e, 'GET', 'messages/' . rawurlencode( $m['id'] ), $heads );
			if ( ! is_wp_error( $m ) && (int) ( $m['internalDate'] ?? 0 ) / 1000 > $since && cbm_flw_real( $m ) ) return true;
		}
	}
	return $null ? null : false;
}
/** A message somebody else wrote: not ours, not an automatic answer, not a bounce. */
function cbm_flw_real( $m ) {
	static $mine = null;
	if ( null === $mine ) $mine = array_merge( array_keys( cbm_g_accounts() ), array_map( 'cbm_email_of', cbm_from_list() ) );
	$from = cbm_email_of( (string) cbm_g_hdr( $m, 'From' ) );
	if ( in_array( $from, $mine, true ) || preg_match( '/^(mailer-daemon|postmaster)@/i', $from ) ) return false;
	$auto = strtolower( trim( (string) cbm_g_hdr( $m, 'Auto-Submitted' ) ) );
	return ( '' === $auto || 'no' === $auto ) && ! cbm_g_hdr( $m, 'X-Autoreply' ) && ! cbm_g_hdr( $m, 'X-Autorespond' ) && ! preg_match( '/auto_reply/i', (string) cbm_g_hdr( $m, 'Precedence' ) );
}
function cbm_flw_close( $id, $status ) { global $wpdb; $wpdb->update( cbm_flw_t(), array( 'status' => $status, 'done_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $id ) ); }

/** Somebody answered (or pressed and confirmed a response button): "if no reply" reminders about it are over. */
function cbm_flw_on_answer( $row ) {
	global $wpdb;
	$email = strtolower( (string) ( $row['email'] ?? '' ) ); $thread = (string) ( $row['thread'] ?? '' );
	foreach ( cbm_flw_rows( $wpdb->prepare( "status = 'pending' AND type = 'noreply' AND ((batch_id > 0 AND batch_id = %d) OR (thread <> '' AND thread = %s) OR (email <> '' AND email = %s AND batch_id = 0 AND thread = ''))", (int) ( $row['batch_id'] ?? 0 ), $thread, $email ), 50 ) as $r ) {
		if ( (string) ( $row['created_at'] ?? '' ) < $r['since'] ) continue;
		$left = $r['batch_id'] && ! $r['email'] ? array_diff_key( cbm_flw_people( $r['batch_id'] ), cbm_flw_answers( $r ) ) : array();
		if ( $r['batch_id'] && $r['email'] && $email && $r['email'] !== $email ) continue;
		if ( ! $left || ( $r['thread'] && $thread === $r['thread'] ) ) cbm_flw_close( $r['id'], 'replied' );
	}
}
add_action( 'cbm_reply', 'cbm_flw_on_answer' );
add_action( 'cbm_response', 'cbm_flw_on_answer' );

/* ---------- every 5 minutes ---------- */
add_action( 'cbm_sched_tick', 'cbm_flw_tick', 27 );
function cbm_flw_tick() {
	global $wpdb;
	if ( cbm_hold_until( 'followup' ) ) return; // Shabbat or Yom Tov: afterwards
	$now = gmdate( 'Y-m-d H:i:s' );
	foreach ( cbm_flw_rows( $wpdb->prepare( "status = 'pending' AND notified_at IS NULL AND due_at <= %s ORDER BY due_at", $now ), 20 ) as $r ) {
		$sure = true;
		if ( 'noreply' === $r['type'] ) {
			$a = cbm_flw_answered( $r );
			if ( true === $a ) { cbm_flw_close( $r['id'], 'replied' ); continue; }
			if ( null === $a ) { if ( strtotime( $r['due_at'] . ' UTC' ) > time() - DAY_IN_SECONDS && ( ! $r['thread'] || cbm_g_has( $r['acct'] ) ) ) continue; $sure = false; } // Gmail did not answer: try again for a day, then remind anyway
		}
		if ( ! $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_flw_t() . " SET notified_at = %s, checked_at = %s WHERE id = %d AND notified_at IS NULL AND status = 'pending'", $now, $now, $r['id'] ) ) ) continue;
		if ( $r['thread'] && cbm_g_has( $r['acct'] ) ) { // the conversation comes back to the top of the Inbox
			cbm_g_call( $r['acct'], 'POST', 'threads/' . $r['thread'] . '/modify', array(), array( 'addLabelIds' => array( 'INBOX', 'UNREAD' ) ) );
			delete_transient( 'cbm_gunread' );
		}
		if ( ! function_exists( 'cbm_push_notify' ) ) continue;
		$who  = '' !== $r['name'] ? $r['name'] : $r['email'];
		$head = array( 'noreply' => $sure ? 'No reply yet' : 'Time to follow up', 'regardless' => 'Time to follow up', 'thank' => 'Thank', 'date' => 'Contact' )[ $r['type'] ] ?? 'Time to follow up';
		$head = $who ? ( in_array( $r['type'], array( 'thank', 'date' ), true ) ? $head . ' ' . $who : $head . ': ' . $who ) : $head;
		$body = trim( (string) $r['note'] ) ? wp_html_excerpt( (string) $r['note'], 120, '…' ) : ( '' !== $r['subject'] ? $r['subject'] : 'Reminder' );
		$url  = $r['thread'] ? cbm_app_rel( '#t/' ) . rawurlencode( $r['acct'] ) . '/' . $r['thread'] : ( $r['batch_id'] ? cbm_app_rel( '#m' . (int) $r['batch_id'] ) : cbm_app_rel( '?box=followups' ) );
		cbm_push_notify( 'mail', $head, $body, $url, 'f' . $r['id'] );
	}
	// answers that came in meanwhile: each waiting reminder is looked at every half hour (twice a day once it is due), a few at a time
	foreach ( cbm_flw_rows( $wpdb->prepare( "status = 'pending' AND type = 'noreply' AND due_at > %s AND (checked_at IS NULL OR checked_at < %s) AND (notified_at IS NULL OR checked_at < %s) ORDER BY checked_at",
		gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - 1800 ), gmdate( 'Y-m-d H:i:s', time() - 12 * HOUR_IN_SECONDS ) ), 8 ) as $r ) {
		if ( true === cbm_flw_answered( $r ) ) cbm_flw_close( $r['id'], 'replied' );
		else $wpdb->update( cbm_flw_t(), array( 'checked_at' => $now ), array( 'id' => (int) $r['id'] ) );
	}
}

/* ---------- REST ---------- */
add_filter( 'cbm_boot', function ( $b ) { $b['fu_due'] = cbm_flw_due_count(); return $b; } );
add_action( 'rest_api_init', function () {
	$r = function ( $route, $method, $cb ) { register_rest_route( 'cbmail/v1', $route, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => 'cbm_can' ) ); };
	$r( '/followups', 'GET', 'cbm_flw_r_list' );
	$r( '/followup', 'POST', 'cbm_flw_r_add' );
	$r( '/followup/act', 'POST', 'cbm_flw_r_act' );
	$r( '/followup/cancel', 'POST', 'cbm_flw_r_cancel' );
} );
function cbm_flw_r_list( $req = null ) {
	$l = cbm_flw_rows( "status = 'pending' ORDER BY due_at", 500 );
	if ( $req && 'all' === $req['view'] ) $l = array_merge( $l, cbm_flw_rows( "status IN ('done','replied') AND done_at > UTC_TIMESTAMP() - INTERVAL 90 DAY ORDER BY done_at DESC", 60 ) );
	return array( 'items' => array_map( 'cbm_flw_out', $l ), 'due' => cbm_flw_due_count(), 'replies' => (bool) array_filter( cbm_g_accounts(), function ( $a ) { return empty( $a['error'] ); } ) );
}
function cbm_flw_r_add( WP_REST_Request $req ) {
	$thread = preg_replace( '/[^0-9a-f]/i', '', (string) $req['id'] ); $acct = strtolower( (string) $req['acct'] );
	if ( $thread && ! cbm_g_has( $acct ) ) return new WP_Error( 'cbm', 'That conversation was not found.', array( 'status' => 404 ) );
	$id = cbm_followup_add( array( 'id' => (int) $req['fid'], 'type' => (string) ( $req['type'] ? $req['type'] : 'noreply' ), 'acct' => $acct, 'thread' => $thread, 'batch_id' => (int) $req['batch'], 'email' => (string) $req['email'],
		'name' => (string) ( $req['name'] ? $req['name'] : $req['to'] ), 'subject' => (string) $req['subject'], 'note' => (string) $req['note'], 'due' => $req['due'] ? $req['due'] : 0, 'days' => (int) $req['days'] ) );
	if ( is_wp_error( $id ) ) return $id;
	$x = cbm_flw_out( cbm_flw_rows( 'id = ' . (int) $id, 1 )[0] );
	return array( 'ok' => true, 'due' => $x['due'], 'item' => $x, 'n' => cbm_flw_due_count() );
}
function cbm_flw_r_cancel( WP_REST_Request $req ) {
	global $wpdb;
	if ( (int) $req['fid'] ) $wpdb->delete( cbm_flw_t(), array( 'id' => (int) $req['fid'] ) );
	else $wpdb->delete( cbm_flw_t(), array( 'acct' => strtolower( (string) $req['acct'] ), 'thread' => preg_replace( '/[^0-9a-f]/i', '', (string) $req['id'] ), 'status' => 'pending' ) );
	return array( 'ok' => true, 'n' => cbm_flw_due_count() );
}
function cbm_flw_r_act( WP_REST_Request $req ) {
	global $wpdb;
	$id = (int) $req['fid']; $r = cbm_flw_rows( 'id = ' . $id, 1 ); $a = (string) $req['action'];
	if ( ! $r ) return new WP_Error( 'cbm', 'That reminder is gone.', array( 'status' => 404 ) );
	if ( 'done' === $a ) cbm_flw_close( $id, 'done' );
	elseif ( 'undo' === $a ) $wpdb->update( cbm_flw_t(), array( 'status' => 'pending', 'done_at' => null ), array( 'id' => $id ) );
	elseif ( 'delete' === $a ) { $wpdb->delete( cbm_flw_t(), array( 'id' => $id ) ); return array( 'ok' => true, 'n' => cbm_flw_due_count() ); }
	elseif ( 'snooze' === $a ) {
		$due = is_numeric( $req['due'] ) ? (int) $req['due'] : (int) strtotime( (string) $req['due'] );
		if ( ! $due && (int) $req['days'] ) $due = time() + min( 365, (int) $req['days'] ) * DAY_IN_SECONDS;
		if ( $due < time() + 60 ) return new WP_Error( 'cbm', 'Please pick a time in the future.', array( 'status' => 400 ) );
		$wpdb->update( cbm_flw_t(), array( 'status' => 'pending', 'done_at' => null, 'notified_at' => null, 'due_at' => gmdate( 'Y-m-d H:i:s', cbm_after_shabbat( $due ) ) ), array( 'id' => $id ) );
	} else return new WP_Error( 'cbm', 'Unknown action.', array( 'status' => 400 ) );
	return array( 'ok' => true, 'item' => cbm_flw_out( cbm_flw_rows( 'id = ' . $id, 1 )[0] ), 'n' => cbm_flw_due_count() );
}
