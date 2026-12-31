<?php
/**
 * Notification choices per email (the bell in the compose window and on a tracked email). Kept in cbm_batch.opts → notify:
 *   mode    '' = the usual notifications of each device | custom | none
 *   first, reply, don, reg, resp, fail   1 = tell me: first likely interaction, any reply, donation, registration, answer button, not delivered
 *   from    [emails] tell me when one of these replies        link  [urls] tell me when one of these is clicked
 *   noreply days without any reply                              imp   1 = important: every device with notifications on, whatever its switches
 *   people, regs, dons, sum   tell me once when so many people interacted / registered / donated / so much was given
 *   often   '' right away | hour | day | week                   digest 0 = leave it out of the digest
 * No choice (mode '') changes nothing: push.php does what it always did.
 *
 * cbm_notify( $kind, $batch_id, $msg_id, $data ) is the one door. Kinds: open, click, reply, response, outcome, fail, noreply, followup.
 *   Returns true when it took care of it (or was told to keep quiet), false when the usual behaviour should go on.
 * Table {prefix}cbm_notify_q: what waits to be told; events of one email go out together. {prefix}cbm_notify_log: what was told, so each thing
 * is told once. Nothing goes out in quiet hours, on Shabbat or Yom Tov: it waits and arrives together afterwards.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_nt_t( $k ) { global $wpdb; return $wpdb->prefix . 'cbm_notify_' . $k; } // q | log
add_action( 'cbm_install', function () {
	global $wpdb;
	$c = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . cbm_nt_t( 'q' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL,
  msg_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(16) NOT NULL,
  data text NULL,
  due_at datetime NOT NULL,
  sent_at datetime NULL,
  PRIMARY KEY  (id),
  KEY due (sent_at, due_at),
  KEY batch_id (batch_id)
) $c;" );
	dbDelta( 'CREATE TABLE ' . cbm_nt_t( 'log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL,
  k varchar(80) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY one (batch_id, k),
  KEY created_at (created_at)
) $c;" );
} );

/* ---------- the choices ---------- */
add_filter( 'cbm_opts_defs', function ( $d ) { $d['notify'] = array( array(), 'cbm_nt_clean' ); return $d; } );
/** Only what is switched on is kept. */
function cbm_nt_clean( $v ) {
	$v = is_array( $v ) ? $v : (array) json_decode( is_string( $v ) ? $v : '', true ); $o = array();
	if ( in_array( $v['mode'] ?? '', array( 'custom', 'none' ), true ) ) $o['mode'] = $v['mode'];
	if ( isset( $v['digest'] ) && ! $v['digest'] ) $o['digest'] = 0;
	if ( 'custom' !== ( $o['mode'] ?? '' ) ) return $o;
	foreach ( array( 'first', 'reply', 'don', 'reg', 'resp', 'fail', 'imp' ) as $k ) if ( ! empty( $v[ $k ] ) ) $o[ $k ] = 1;
	foreach ( array( 'noreply' => 60, 'people' => 100000, 'regs' => 100000, 'dons' => 100000, 'sum' => 100000000 ) as $k => $max ) if ( ( $n = (int) ( $v[ $k ] ?? 0 ) ) > 0 ) $o[ $k ] = min( $max, $n );
	if ( in_array( $v['often'] ?? '', array( 'hour', 'day', 'week' ), true ) ) $o['often'] = $v['often'];
	$from = array_values( array_unique( array_filter( array_map( function ( $e ) { return is_string( $e ) ? strtolower( sanitize_email( $e ) ) : ''; }, (array) ( $v['from'] ?? array() ) ) ) ) );
	$link = array_values( array_unique( array_filter( array_map( function ( $u ) { return is_string( $u ) && preg_match( '#^https?://#i', $u ) ? substr( esc_url_raw( $u ), 0, 1000 ) : ''; }, (array) ( $v['link'] ?? array() ) ) ) ) );
	if ( $from ) $o['from'] = array_slice( $from, 0, 50 );
	if ( $link ) $o['link'] = array_slice( $link, 0, 20 );
	return $o;
}
function cbm_nt_prefs( $batch_id, $fresh = false ) {
	static $c = array(); global $wpdb;
	$batch_id = (int) $batch_id;
	if ( $fresh || ! isset( $c[ $batch_id ] ) ) {
		$t = cbm_t(); $r = $wpdb->get_row( $wpdb->prepare( "SELECT opts, mailtype FROM {$t['b']} WHERE id = %d", $batch_id ), ARRAY_A ); $j = (array) json_decode( (string) ( $r['opts'] ?? '' ), true );
		$c[ $batch_id ] = 'test' === ( $r['mailtype'] ?? '' ) ? array( 'mode' => 'none', 'digest' => 0 ) : cbm_nt_clean( $j['notify'] ?? array() ); // tracking tests (lab.php) never notify
	}
	return $c[ $batch_id ];
}
/** The same link, however it was typed. */
function cbm_nt_link( $u ) { return rtrim( preg_replace( '#^https?://(www\.)?#i', '', html_entity_decode( (string) $u, ENT_QUOTES, 'UTF-8' ) ), '/' ); }
/** True the first time only. */
function cbm_nt_once( $batch_id, $k ) {
	global $wpdb;
	return (bool) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_nt_t( 'log' ) . ' (batch_id, k, created_at) VALUES (%d, %s, UTC_TIMESTAMP())', $batch_id, substr( $k, 0, 80 ) ) );
}
/** Replies can be seen only when the email went out from a connected Gmail account. */
function cbm_nt_sees( $from ) { return (bool) apply_filters( 'cbm_notify_sees_replies', function_exists( 'cbm_g_has' ) && cbm_g_has( cbm_email_of( $from ) ), $from ); }
/** Quiet hours, Shabbat or Yom Tov right now? */
function cbm_nt_held() { return ( function_exists( 'cbm_hold_until' ) && cbm_hold_until( 'notify' ) > 0 ) || ( function_exists( 'cbm_push_quiet_now' ) && cbm_push_quiet_now() ); }

/* ---------- the door ---------- */
function cbm_notify( $kind, $batch_id, $msg_id = 0, array $data = array() ) {
	global $wpdb;
	$batch_id = (int) $batch_id; $msg_id = (int) $msg_id;
	if ( 'followup' === $kind ) { // a reminder you asked for: always, with the "New mail" switch, as before
		cbm_push_notify( 'mail', (string) ( $data['title'] ?? 'Follow-up reminder' ), (string) ( $data['body'] ?? '' ), (string) ( $data['url'] ?? cbm_app_rel( '#m' . $batch_id ) ), (string) ( $data['tag'] ?? 'f' . $batch_id . '-' . $msg_id ) );
		return true;
	}
	if ( ! $batch_id ) return false;
	$p = cbm_nt_prefs( $batch_id ); $mode = $p['mode'] ?? '';
	if ( 'none' === $mode ) return true;
	if ( ! isset( $data['who'] ) && $msg_id ) $data['who'] = cbm_nt_who( $msg_id );
	if ( '' === $mode ) {
		if ( empty( $data['always'] ) ) return false; // the sender asked for this one in another place (an email with answer buttons)
		if ( cbm_nt_once( $batch_id, cbm_nt_key( $kind, $msg_id, $data ) ) ) cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p );
		return true;
	}
	$on = function ( $k ) use ( $p ) { return ! empty( $p[ $k ] ); };
	$told = false;
	if ( 'open' === $kind || 'click' === $kind ) {
		$proxy = 'open' === $kind && 'proxy' === ( $data['class'] ?? '' ); // Gmail showed it: possible, not certain, so the first certain one is still told later
		if ( $on( 'first' ) && cbm_nt_once( $batch_id, $proxy ? 'first?' : 'first' ) ) { cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p ); $told = true; }
		if ( 'click' === $kind && ! empty( $p['link'] ) && ! $told ) {
			$u = cbm_nt_link( $data['url'] ?? '' );
			if ( in_array( $u, array_map( 'cbm_nt_link', $p['link'] ), true ) && cbm_nt_once( $batch_id, 'link:' . md5( $u ) . ':' . $msg_id ) ) cbm_nt_add( $batch_id, $msg_id, 'link', $data, $p );
		}
	} elseif ( 'reply' === $kind ) {
		if ( ( $on( 'reply' ) || in_array( strtolower( (string) ( $data['email'] ?? '' ) ), $p['from'] ?? array(), true ) ) && cbm_nt_once( $batch_id, cbm_nt_key( $kind, $msg_id, $data ) ) ) cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p );
		elseif ( $on( 'first' ) && cbm_nt_once( $batch_id, 'first' ) ) cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p );
		cbm_nt_once( $batch_id, 'first' );
	} elseif ( 'outcome' === $kind ) {
		$d = 'donation' === ( $data['type'] ?? '' );
		if ( ! empty( $data['direct'] ) && $on( $d ? 'don' : 'reg' ) && cbm_nt_once( $batch_id, cbm_nt_key( $kind, $msg_id, $data ) ) ) cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p );
	} elseif ( 'response' === $kind ) {
		if ( ( $on( 'resp' ) || ! empty( $data['always'] ) ) && cbm_nt_once( $batch_id, cbm_nt_key( $kind, $msg_id, $data ) ) ) cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p );
	} elseif ( 'fail' === $kind ) {
		if ( $on( 'fail' ) && cbm_nt_once( $batch_id, 'fail:' . $msg_id ) ) cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p );
	} elseif ( 'noreply' === $kind ) {
		if ( $on( 'noreply' ) && cbm_nt_once( $batch_id, 'noreply:' . $p['noreply'] ) ) cbm_nt_add( $batch_id, 0, $kind, array( 'days' => $p['noreply'] ), $p );
	}
	if ( 'fail' !== $kind && 'noreply' !== $kind ) foreach ( cbm_nt_reached( $batch_id, $p ) as $k => $x ) if ( cbm_nt_once( $batch_id, $k . ':' . $p[ $k ] ) ) cbm_nt_add( $batch_id, 0, $k, $x, $p );
	return true;
}
function cbm_nt_key( $kind, $msg_id, $data ) {
	global $wpdb;
	if ( 'response' === $kind ) return 'response:' . $msg_id . ':' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sig_t( 'response' ) . ' WHERE msg_id = %d', $msg_id ) ); // a changed answer is a new one
	return $kind . ':' . ( isset( $data['id'] ) ? $data['id'] : $msg_id . ':' . md5( (string) ( $data['label'] ?? '' ) ) );
}
function cbm_nt_who( $msg_id ) {
	global $wpdb; $t = cbm_t();
	$m = $wpdb->get_row( $wpdb->prepare( "SELECT name, email, kind FROM {$t['m']} WHERE id = %d", $msg_id ) );
	return ! $m || 'all' === $m->kind ? 'Someone' : ( '' !== trim( (string) $m->name ) ? $m->name : $m->email );
}
/** Which of the chosen numbers are reached. Each person counts once; likely matches, possible opens and refunds don't count. */
function cbm_nt_reached( $batch_id, $p ) {
	global $wpdb; $t = cbm_t(); $out = array();
	if ( ! empty( $p['people'] ) ) {
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.email) FROM {$t['m']} m WHERE m.batch_id = %d AND m.kind <> 'all' AND (m.opens > 0 OR m.clicks > 0 OR EXISTS (SELECT 1 FROM " . cbm_sig_t( 'reply' ) . ' r WHERE r.msg_id = m.id) OR EXISTS (SELECT 1 FROM ' . cbm_sig_t( 'response' ) . ' s WHERE s.msg_id = m.id))', $batch_id ) );
		if ( $n >= $p['people'] ) $out['people'] = array( 'n' => $n );
	}
	if ( empty( $p['regs'] ) && empty( $p['dons'] ) && empty( $p['sum'] ) ) return $out;
	$reg = 0; $don = 0; $sum = array(); $seen = array();
	foreach ( cbm_signals( 'outcome', $batch_id ) as $r ) {
		if ( 'confirmed' !== $r['status'] || ! (int) $r['direct'] ) continue;
		if ( 'donation' === $r['type'] ) { $don++; $sum[ $r['currency'] ] = ( $sum[ $r['currency'] ] ?? 0 ) + (float) $r['amount']; }
		elseif ( in_array( $r['type'], function_exists( 'cbm_oc_reg_types' ) ? cbm_oc_reg_types() : array( 'registration', 'rsvp' ), true ) && ! isset( $seen[ $r['email'] . '|' . $r['label'] ] ) ) { $seen[ $r['email'] . '|' . $r['label'] ] = 1; $reg++; }
	}
	if ( ! empty( $p['regs'] ) && $reg >= $p['regs'] ) $out['regs'] = array( 'n' => $reg );
	if ( ! empty( $p['dons'] ) && $don >= $p['dons'] ) $out['dons'] = array( 'n' => $don );
	if ( ! empty( $p['sum'] ) && $sum ) { arsort( $sum ); $c = (string) key( $sum ); if ( $sum[ $c ] >= $p['sum'] ) $out['sum'] = array( 'amount' => cbm_money( $sum[ $c ], $c ) ); }
	return $out;
}

/* ---------- waiting line ---------- */
function cbm_nt_add( $batch_id, $msg_id, $kind, $data, $p ) {
	global $wpdb;
	$q = cbm_nt_t( 'q' ); $now = time(); $often = $p['often'] ?? '';
	$wait = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(due_at) FROM $q WHERE batch_id = %d AND sent_at IS NULL", $batch_id ) );
	if ( 'hour' === $often ) $due = $wait ? min( $now + HOUR_IN_SECONDS, strtotime( $wait . ' UTC' ) ) : $now + HOUR_IN_SECONDS;
	elseif ( 'day' === $often || 'week' === $often ) $due = cbm_nt_next( $batch_id, 'week' === $often );
	else { // right away, but a burst of the same kind goes out together ten minutes after the first
		$last = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sent_at) FROM $q WHERE batch_id = %d AND kind = %s", $batch_id, $kind ) );
		$due  = $last && strtotime( $last . ' UTC' ) > $now - 600 ? strtotime( $last . ' UTC' ) + 600 : $now;
	}
	$keep = array_intersect_key( $data, array_flip( array( 'who', 'class', 'url', 'choice', 'label', 'type', 'amount', 'n', 'days' ) ) );
	$wpdb->insert( $q, array( 'batch_id' => $batch_id, 'msg_id' => $msg_id, 'kind' => $kind, 'data' => wp_json_encode( $keep ), 'due_at' => gmdate( 'Y-m-d H:i:s', $due ) ) );
	if ( $due <= $now ) cbm_nt_flush();
}
/** The next daily or weekly moment: the sender's digest time, else 6 PM (Sunday for weekly), site time. */
function cbm_nt_next( $batch_id, $weekly ) {
	global $wpdb; $t = cbm_t();
	$s = function_exists( 'cbm_dg_for' ) ? cbm_dg_for( (int) $wpdb->get_var( $wpdb->prepare( "SELECT sent_by FROM {$t['b']} WHERE id = %d", $batch_id ) ) ) : array( 'time' => '18:00', 'day' => 0 );
	return cbm_nt_at( $s['time'], $weekly ? (int) $s['day'] : -1 );
}
/** Next time the clock shows $hm (on weekday $day, or any day when -1), site time → unix time. */
function cbm_nt_at( $hm, $day = -1, $from = null ) {
	$d = new DateTime( '@' . ( $from ? $from : time() ) ); $now = $d->getTimestamp(); $d->setTimezone( wp_timezone() );
	list( $h, $m ) = array_map( 'intval', explode( ':', $hm ) );
	for ( $i = 0; $i < 9; $i++ ) { $x = clone $d; $x->modify( "+$i day" ); $x->setTime( $h, $m ); if ( $x->getTimestamp() > $now && ( $day < 0 || (int) $x->format( 'w' ) === $day ) ) return $x->getTimestamp(); }
	return $now + DAY_IN_SECONDS;
}
add_action( 'cbm_sched_tick', 'cbm_nt_tick', 35 );
function cbm_nt_tick() {
	global $wpdb; $t = cbm_t();
	// not delivered, seen by any mail service; and nobody replied in time
	foreach ( (array) $wpdb->get_results( "SELECT m.id, m.batch_id FROM {$t['b']} b JOIN {$t['m']} m ON m.batch_id = b.id WHERE b.created_at > UTC_TIMESTAMP() - INTERVAL 5 DAY AND b.opts LIKE '%\"fail\":1%' AND m.kind <> 'all' AND (m.status = 'failed' OR m.delivery IN ('bounced', 'rejected')) LIMIT 500", ARRAY_A ) as $r ) cbm_notify( 'fail', $r['batch_id'], $r['id'] );
	foreach ( (array) $wpdb->get_results( "SELECT id, from_header, created_at FROM {$t['b']} WHERE created_at BETWEEN UTC_TIMESTAMP() - INTERVAL 70 DAY AND UTC_TIMESTAMP() - INTERVAL 1 DAY AND opts LIKE '%\"noreply\":%' LIMIT 500", ARRAY_A ) as $b ) {
		$p = cbm_nt_prefs( $b['id'] ); $n = (int) ( $p['noreply'] ?? 0 ); $age = time() - strtotime( $b['created_at'] . ' UTC' );
		if ( ! $n || $age < $n * DAY_IN_SECONDS || $age > ( $n + 7 ) * DAY_IN_SECONDS || ! cbm_nt_sees( $b['from_header'] ) ) continue;
		if ( cbm_signals( 'reply', $b['id'] ) || cbm_signals( 'response', $b['id'] ) ) continue;
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t['m']} WHERE batch_id = %d AND status = 'sent' AND delivery NOT IN ('bounced', 'rejected') LIMIT 1", $b['id'] ) ) ) continue; // it reached nobody
		cbm_notify( 'noreply', $b['id'] );
	}
	cbm_nt_flush();
	if ( ! get_transient( 'cbm_nt_clean' ) ) { set_transient( 'cbm_nt_clean', 1, DAY_IN_SECONDS ); $wpdb->query( 'DELETE FROM ' . cbm_nt_t( 'q' ) . ' WHERE sent_at < UTC_TIMESTAMP() - INTERVAL 30 DAY' ); }
}
/** Tell what is due: one notification per email. */
function cbm_nt_flush() {
	global $wpdb; $t = cbm_t(); $q = cbm_nt_t( 'q' );
	if ( cbm_nt_held() ) return 0;
	$lock = 'cbm_nt_' . md5( $q ); $n = 0;
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) return 0;
	$by = array();
	foreach ( (array) $wpdb->get_results( "SELECT * FROM $q WHERE sent_at IS NULL AND due_at <= UTC_TIMESTAMP() ORDER BY id LIMIT 1000", ARRAY_A ) as $r ) $by[ (int) $r['batch_id'] ][] = $r;
	foreach ( $by as $rows ) $wpdb->query( "UPDATE $q SET sent_at = UTC_TIMESTAMP() WHERE id IN (" . implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) ) . ')' ); // marked first: never told twice
	$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) );
	foreach ( $by as $bid => $rows ) {
		$p = cbm_nt_prefs( $bid, true ); if ( 'none' === ( $p['mode'] ?? '' ) ) continue; // turned off meanwhile
		$subj = $wpdb->get_var( $wpdb->prepare( "SELECT subject FROM {$t['b']} WHERE id = %d", $bid ) ); if ( null === $subj ) continue;
		foreach ( $rows as $k => $r ) $rows[ $k ]['data'] = (array) json_decode( (string) $r['data'], true );
		list( $ti, $bo ) = cbm_nt_text( $rows, $subj, true ); list( $ti2, $bo2 ) = cbm_nt_text( $rows, $subj, false );
		do_action( 'cbm_notify_sent', $bid, $ti2, $bo2, $rows );
		cbm_push_notify( 'choice', $ti, $bo, cbm_app_rel( '#m' . $bid ), 'n' . $bid . '-' . $rows[0]['id'], array( 'important' => ! empty( $p['imp'] ), 'plain' => array( $ti2, $bo2 ) ) );
		$n++;
	}
	return $n;
}
/** [ title, body ]. $amt = with amounts (administrators' devices only). */
function cbm_nt_text( $rows, $subject, $amt ) {
	$s = '“' . wp_html_excerpt( '' !== trim( (string) $subject ) ? (string) $subject : '(no subject)', 70, '…' ) . '”';
	$many = function ( $type, $n ) { return function_exists( 'cbm_oc_count_words' ) ? cbm_oc_count_words( $type, $n ) : $n . ' confirmed'; };
	if ( 1 === count( $rows ) ) {
		$d = $rows[0]['data']; $w = (string) ( $d['who'] ?? 'Someone' ); $n = (int) ( $d['n'] ?? 0 );
		switch ( $rows[0]['kind'] ) {
			case 'open': return 'proxy' === ( $d['class'] ?? '' ) ? array( 'Possible open: ' . $w, 'Gmail showed your email ' . $s . '.' ) : array( $w . ' opened your email', $s );
			case 'click': return array( $w . ' clicked a link', $s );
			case 'link': return array( $w . ' clicked your link', $s . ' → ' . wp_html_excerpt( cbm_nt_link( $d['url'] ?? '' ), 60, '…' ) );
			case 'reply': return array( $w . ' replied', $w . ' replied to your email ' . $s . '.' );
			case 'response': return array( $w . ( $n ? ' changed their answer' : ' answered' ) . ( ! empty( $d['choice'] ) ? ': ' . $d['choice'] : '' ), 'Confirmed answer to your email ' . $s . '.' . ( ! empty( $d['label'] ) ? ' ' . $d['label'] : '' ) );
			case 'outcome': return 'donation' === ( $d['type'] ?? '' ) ? array( 'Donation confirmed' . ( $amt && ! empty( $d['amount'] ) ? ': ' . $d['amount'] : '' ), $w . ' donated after your email ' . $s . '.' ) : array( $w . ': ' . ( $d['label'] ?? 'Confirmed' ), 'Confirmed after your email ' . $s . '.' );
			case 'fail': return array( 'Email not delivered', 'Your email to ' . $w . ' could not be delivered: ' . $s . '.' );
			case 'noreply': $x = (int) ( $d['days'] ?? 0 ); return array( 'No reply yet', 'No reply to your email ' . $s . ' after ' . $x . ( 1 === $x ? ' day.' : ' days.' ) );
			case 'people': return array( number_format_i18n( $n ) . ' people interacted', 'Your email ' . $s . ' has reached ' . number_format_i18n( $n ) . ' people who opened, clicked or answered.' );
			case 'regs': return array( $many( 'registration', $n ), 'Your email ' . $s . ' has received ' . $many( 'registration', $n ) . '.' );
			case 'dons': return array( $many( 'donation', $n ), 'Your email ' . $s . ' has generated ' . $many( 'donation', $n ) . '.' );
			case 'sum': return $amt ? array( ( $d['amount'] ?? '' ) . ' donated', 'Your email ' . $s . ' has generated ' . ( $d['amount'] ?? '' ) . ' in confirmed donations.' ) : array( 'Donation goal reached', 'Your email ' . $s . ' has reached the donation total you chose.' );
		}
	}
	$g = array(); $c = array(); $last = array();
	foreach ( $rows as $r ) {
		$k = $r['kind']; $d = $r['data'];
		if ( in_array( $k, array( 'people', 'regs', 'dons', 'sum', 'noreply' ), true ) ) { $last[ $k ] = $d; continue; }
		if ( 'outcome' === $k ) { $c[ $d['type'] ?? 'custom' ] = ( $c[ $d['type'] ?? 'custom' ] ?? 0 ) + 1; continue; }
		if ( 'open' === $k && 'proxy' === ( $d['class'] ?? '' ) ) $k = 'maybe';
		$g[ $k ][ (string) ( $d['who'] ?? 'Someone' ) ] = 1;
	}
	$names = function ( $a ) { $a = array_keys( $a ); $n = count( $a ); return $n <= 3 ? ( $n > 1 ? implode( ', ', array_slice( $a, 0, -1 ) ) . ' and ' . $a[ $n - 1 ] : $a[0] ) : $a[0] . ', ' . $a[1] . ' and ' . ( $n - 2 ) . ' others'; };
	$out = array();
	foreach ( array( 'reply' => ' replied', 'response' => ' answered', 'link' => ' clicked your link', 'click' => ' clicked a link', 'open' => ' opened it' ) as $k => $v ) if ( ! empty( $g[ $k ] ) ) $out[] = $names( $g[ $k ] ) . $v;
	foreach ( $c as $k => $n ) $out[] = $many( $k, $n );
	if ( isset( $last['regs'] ) && empty( $c['registration'] ) ) $out[] = $many( 'registration', $last['regs']['n'] ) . ' in total';
	if ( isset( $last['dons'] ) ) $out[] = $many( 'donation', $last['dons']['n'] ) . ' in total';
	if ( isset( $last['sum'] ) ) $out[] = $amt ? ( $last['sum']['amount'] ?? '' ) . ' donated in total' : 'donation goal reached';
	if ( isset( $last['people'] ) ) $out[] = number_format_i18n( $last['people']['n'] ) . ' people interacted';
	if ( ! empty( $g['fail'] ) ) $out[] = 'not delivered to ' . $names( $g['fail'] );
	if ( ! empty( $g['maybe'] ) ) $out[] = 'possible open: ' . $names( $g['maybe'] );
	if ( isset( $last['noreply'] ) ) $out[] = 'no reply yet';
	return array( $s, implode( ' · ', $out ) );
}

/* ---------- what happens → the door ---------- */
/** From push.php, for a verified open or click. True = this email has its own choice. */
function cbm_notify_event( $ev, $m ) { return cbm_notify( $ev['type'], $m['batch_id'], $m['id'], array( 'url' => (string) $ev['url'], 'class' => (string) ( $ev['class'] ?? '' ) ) ); }
add_action( 'cbm_reply', function ( $r ) { cbm_notify( 'reply', $r['batch_id'], $r['msg_id'] ?? 0, array( 'email' => $r['email'] ?? '', 'id' => $r['id'] ) + ( empty( $r['msg_id'] ) ? array( 'who' => $r['email'] ?? 'Someone' ) : array() ) ); }, 20 );
/** Details of an answer: how many people, when to call, their comment, and whether they changed it. */
function cbm_nt_resp( $r ) {
	$x = (array) json_decode( (string) ( $r['data'] ?? '' ), true ); $n = array(); $a = (int) ( $x['att'] ?? 0 );
	if ( $a ) $n[] = $a . ( 1 === $a ? ' person' : ' people' );
	if ( ! empty( $x['call'] ) ) $n[] = 'call ' . $x['call'];
	if ( ! empty( $x['comment'] ) ) $n[] = '“' . mb_substr( (string) $x['comment'], 0, 120 ) . '”';
	return array( 'choice' => (string) ( $r['choice'] ?? '' ), 'label' => implode( ' · ', $n ), 'n' => (int) ( $r['changed'] ?? 0 ) ) + ( ! empty( $x['name'] ) ? array( 'who' => (string) $x['name'] ) : array() );
}
add_action( 'cbm_response', function ( $r ) { cbm_notify( 'response', $r['batch_id'], $r['msg_id'], cbm_nt_resp( $r ) ); }, 20 );
add_filter( 'cbm_acks_notify', function ( $done, $a ) { // acks.php: the sender ticked "Notify me" with the answer buttons
	$r = (array) $a['row']; $who = (string) ( $a['who'] ?? '' );
	return cbm_notify( 'response', $r['batch_id'], $r['msg_id'], array( 'always' => 1 ) + cbm_nt_resp( $r ) + ( '' !== $who ? array( 'who' => $who ) : array() ) );
}, 10, 2 );
add_action( 'cbm_outcome', function ( $r ) {
	$d = (array) json_decode( (string) ( $r['data'] ?? '' ), true );
	cbm_notify( 'outcome', $r['batch_id'], $r['msg_id'], array( 'id' => $r['id'], 'type' => $r['type'], 'label' => $r['label'], 'direct' => $r['direct'], 'amount' => null !== ( $r['amount'] ?? null ) ? cbm_money( $r['amount'], $r['currency'] ) : '' ) + ( ! empty( $d['other'] ) ? array( 'who' => $r['email'] ) : array() ) );
}, 20 );
add_action( 'cbm_outcome_changed', function ( $r ) { // a likely one that became certain
	if ( ! empty( $r['direct'] ) && 'confirmed' === $r['status'] ) cbm_notify( 'outcome', $r['batch_id'], $r['msg_id'], array( 'id' => $r['id'], 'type' => $r['type'], 'label' => $r['label'], 'direct' => 1, 'amount' => null !== $r['amount'] ? cbm_money( $r['amount'], $r['currency'] ) : '' ) );
}, 20 );
add_action( 'cbm_batch_done', function ( $bid, $sent = 0, $failed = 0 ) { // sendq.php: copies that could not be sent
	global $wpdb; $t = cbm_t(); if ( ! $failed ) return;
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['m']} WHERE batch_id = %d AND status = 'failed' AND kind <> 'all' LIMIT 500", $bid ) ) as $id ) cbm_notify( 'fail', $bid, $id );
}, 20, 3 );
add_action( 'cbm_delivery_failed', function ( $msg_id ) { // webhook.php
	global $wpdb; $t = cbm_t(); $b = (int) $wpdb->get_var( $wpdb->prepare( "SELECT batch_id FROM {$t['m']} WHERE id = %d", $msg_id ) );
	if ( $b ) cbm_notify( 'fail', $b, $msg_id );
} );

/* ---------- the bell on a sent email ---------- */
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/notify', array(
		array( 'methods' => 'GET', 'callback' => 'cbm_nt_r_get', 'permission_callback' => 'cbm_can' ),
		array( 'methods' => 'POST', 'callback' => 'cbm_nt_r_set', 'permission_callback' => 'cbm_can' ),
	) );
} );
add_filter( 'cbm_boot', function ( $b ) { $b['pushn'] = count( cbm_push_subs() ); return $b; } );
function cbm_nt_r_get( WP_REST_Request $req ) {
	global $wpdb; $t = cbm_t(); $id = (int) $req['batch'];
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT links, from_header FROM {$t['b']} WHERE id = %d", $id ) );
	if ( ! $b ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	return array( 'notify' => (object) cbm_nt_prefs( $id, true ), 'links' => array_values( (array) json_decode( $b->links, true ) ), 'replies' => cbm_nt_sees( $b->from_header ), 'devices' => count( cbm_push_subs() ), 'told' => cbm_nt_told( $id ) );
}
/** Once-only things already told or already true: shown next to the choice. */
function cbm_nt_told( $id ) { global $wpdb; return $wpdb->get_col( $wpdb->prepare( 'SELECT k FROM ' . cbm_nt_t( 'log' ) . " WHERE batch_id = %d AND (k = 'first' OR k LIKE 'people:%%' OR k LIKE 'regs:%%' OR k LIKE 'dons:%%' OR k LIKE 'sum:%%' OR k LIKE 'noreply:%%')", $id ) ); }
function cbm_nt_r_set( WP_REST_Request $req ) {
	global $wpdb; $t = cbm_t(); $id = (int) $req['batch'];
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT id, opts FROM {$t['b']} WHERE id = %d", $id ) );
	if ( ! $b ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	$o = (array) json_decode( (string) $b->opts, true ); $old = cbm_nt_clean( $o['notify'] ?? array() );
	$p = $o['notify'] = cbm_nt_clean( $req['notify'] );
	$wpdb->update( $t['b'], array( 'opts' => wp_json_encode( $o ) ), array( 'id' => $id ) );
	cbm_nt_prefs( $id, true );
	// what is already true now is not news: mark it, so only what happens from here on is told
	if ( 'custom' === ( $p['mode'] ?? '' ) ) {
		foreach ( cbm_nt_reached( $id, $p ) as $k => $x ) cbm_nt_once( $id, $k . ':' . $p[ $k ] );
		if ( ! empty( $p['first'] ) && $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t['m']} WHERE batch_id = %d AND (opens > 0 OR clicks > 0) LIMIT 1", $id ) ) ) cbm_nt_once( $id, 'first' );
		if ( ! empty( $p['fail'] ) && empty( $old['fail'] ) ) foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['m']} WHERE batch_id = %d AND (status = 'failed' OR delivery IN ('bounced', 'rejected'))", $id ) ) as $mid ) cbm_nt_once( $id, 'fail:' . $mid );
	}
	if ( ( $old['often'] ?? '' ) !== ( $p['often'] ?? '' ) && empty( $p['often'] ) ) $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_nt_t( 'q' ) . ' SET due_at = UTC_TIMESTAMP() WHERE batch_id = %d AND sent_at IS NULL', $id ) );
	return array( 'ok' => true, 'notify' => (object) $p, 'told' => cbm_nt_told( $id ) );
}
require_once __DIR__ . '/digest.php';
