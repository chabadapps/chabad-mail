<?php
/**
 * Tracking digest: one short summary a day (or a week) instead of single notifications. Off until someone turns it on, for themselves,
 * in Settings → Notifications. By notification and/or by email to their own address. Nothing is sent when nothing happened.
 * Option cbm_digest_subs: person (0 = the shared team login) → their choice + "last", the end of the last period looked at.
 * It waits for quiet hours, Shabbat and Yom Tov, and then covers the whole time since the last one.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_settings_defs', function ( $d ) {
	$bit = function ( $v ) { return $v ? 1 : 0; };
	return $d + array(
		'digest'       => array( '', function ( $v ) { return in_array( $v, array( 'daily', 'weekly' ), true ) ? $v : ''; } ),
		'digest_time'  => array( '18:00', function ( $v ) { return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : '18:00'; } ),
		'digest_day'   => array( 0, function ( $v ) { return max( 0, min( 6, (int) $v ) ); } ),
		'digest_push'  => array( 1, $bit ),
		'digest_email' => array( 0, $bit ),
		'digest_only'  => array( 1, $bit ),
	);
} );
function cbm_dg_subs() { $s = get_option( 'cbm_digest_subs', array() ); return is_array( $s ) ? $s : array(); }
/** The background job has no signed-in person, so everyone's choice is kept together as well. */
add_action( 'cbm_settings_save', function ( $in ) {
	$names = array( 'digest' => 'every', 'digest_time' => 'time', 'digest_day' => 'day', 'digest_push' => 'push', 'digest_email' => 'email', 'digest_only' => 'only' );
	if ( ! array_intersect_key( (array) $in, $names ) ) return;
	$defs = cbm_settings_defs(); $s = cbm_settings(); $o = array(); $uid = get_current_user_id(); $all = cbm_dg_subs(); $was = $all[ $uid ] ?? array();
	foreach ( $names as $k => $n ) $o[ $n ] = call_user_func( $defs[ $k ][1], array_key_exists( $k, $in ) ? $in[ $k ] : ( $s[ $k ] ?? $defs[ $k ][0] ) );
	if ( '' === $o['every'] ) unset( $all[ $uid ] );
	else { $o['last'] = $was['last'] ?? time(); $o['next'] = cbm_nt_at( $o['time'], 'weekly' === $o['every'] ? $o['day'] : -1 ); $all[ $uid ] = $o; }
	update_option( 'cbm_digest_subs', $all, false );
} );
add_filter( 'cbm_settings', function ( $s ) { $s['digest_to'] = cbm_dg_to( get_current_user_id() ); return $s; } );
function cbm_dg_to( $uid ) { $u = $uid ? get_userdata( $uid ) : null; return $u ? (string) $u->user_email : (string) get_option( 'admin_email' ); }
function cbm_dg_for( $uid ) { $s = cbm_dg_subs(); return ( $s[ $uid ] ?? array() ) + array( 'time' => '18:00', 'day' => 0 ); }
/** This person chose the digest instead of single notifications (and gets it somewhere). */
function cbm_dg_only( $uid ) { $s = cbm_dg_subs()[ $uid ] ?? array(); return ! empty( $s['only'] ) && ( ! empty( $s['push'] ) || ! empty( $s['email'] ) ); }

add_action( 'cbm_sched_tick', 'cbm_dg_tick', 36 );
function cbm_dg_tick() {
	$all = cbm_dg_subs(); $n = 0;
	foreach ( $all as $uid => $o ) {
		if ( ( $o['next'] ?? 0 ) > time() || cbm_nt_held() ) continue;
		$fresh = cbm_dg_subs(); if ( ( $fresh[ $uid ]['next'] ?? 0 ) !== $o['next'] ) continue; // another run took it
		if ( $uid && ! user_can( $uid, 'manage_options' ) ) { unset( $fresh[ $uid ] ); update_option( 'cbm_digest_subs', $fresh, false ); continue; } // can't sign in any more
		if ( ! $uid && ! get_option( 'cbm_pass_hash' ) ) continue; // the team login is off
		$to = time();
		$fresh[ $uid ]['last'] = $to; $fresh[ $uid ]['next'] = cbm_nt_at( $o['time'], 'weekly' === $o['every'] ? (int) $o['day'] : -1 );
		update_option( 'cbm_digest_subs', $fresh, false ); // first, so it never goes out twice
		$from = max( (int) $o['last'], $to - ( 'weekly' === $o['every'] ? 16 : 8 ) * DAY_IN_SECONDS );
		if ( cbm_dg_send( (int) $uid, $o, cbm_dg_collect( $from, $to, $uid ? true : ! empty( cbm_oc_opts()['team'] ) ) ) ) $n++;
	}
	return $n;
}

/** What happened between two moments. Only emails that are not left out of the digest. */
function cbm_dg_collect( $from, $to, $amounts ) {
	global $wpdb; $t = cbm_t();
	$a = gmdate( 'Y-m-d H:i:s', $from ); $z = gmdate( 'Y-m-d H:i:s', $to );
	$B = array(); // email => what happened
	$add = function ( $bid, $k, $who, $x = 1 ) use ( &$B ) { if ( $bid ) $B[ (int) $bid ][ $k ][ '' !== trim( (string) $who ) ? trim( (string) $who ) : 'Someone' ] = $x; };
	$nm = "IF(m.kind = 'all', 'Someone', IF(m.name = '', m.email, m.name)) who"; $nm2 = "IF(IFNULL(m.name, '') = '' OR m.kind = 'all', r.email, m.name) who";
	$q = function ( $sql ) use ( $wpdb, $a, $z ) { return (array) $wpdb->get_results( $wpdb->prepare( $sql, $a, $z ), ARRAY_A ); };
	foreach ( $q( "SELECT m.batch_id b, m.id, $nm, MAX(e.type = 'click' AND e.verdict = 'human') c, MAX(e.verdict = 'human') h FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id WHERE e.created_at > %s AND e.created_at <= %s AND e.type IN ('open', 'click') AND (e.verdict = 'human' OR e.class = 'proxy') GROUP BY m.id LIMIT 3000" ) as $r )
		$add( $r['b'], ! $r['h'] ? 'maybe' : ( $r['c'] ? 'click' : 'open' ), $r['who'] );
	foreach ( $q( "SELECT r.batch_id b, $nm2 FROM " . cbm_sig_t( 'reply' ) . " r LEFT JOIN {$t['m']} m ON m.id = r.msg_id WHERE r.created_at > %s AND r.created_at <= %s LIMIT 1000" ) as $r ) $add( $r['b'], 'reply', $r['who'] );
	foreach ( $q( "SELECT r.batch_id b, r.choice, $nm2 FROM " . cbm_sig_t( 'response' ) . " r LEFT JOIN {$t['m']} m ON m.id = r.msg_id WHERE r.created_at > %s AND r.created_at <= %s AND r.current = 1 LIMIT 1000" ) as $r ) $add( $r['b'], 'answer', $r['who'], $r['choice'] );
	foreach ( $q( 'SELECT o.batch_id b, o.type, o.amount, o.currency FROM ' . cbm_sig_t( 'outcome' ) . " o WHERE o.created_at > %s AND o.created_at <= %s AND o.direct = 1 AND o.status = 'confirmed' LIMIT 3000" ) as $r ) {
		$x = $B[ (int) $r['b'] ]['done'][ $r['type'] ] ?? array( 0, array() ); $x[0]++;
		if ( null !== $r['amount'] ) $x[1][ $r['currency'] ] = ( $x[1][ $r['currency'] ] ?? 0 ) + (float) $r['amount'];
		$B[ (int) $r['b'] ]['done'][ $r['type'] ] = $x;
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.batch_id b, $nm FROM {$t['m']} m WHERE m.kind <> 'all' AND ((m.status = 'failed' AND m.sent_at > %s AND m.sent_at <= %s) OR (m.delivery IN ('bounced', 'rejected') AND m.delivery_at > %s AND m.delivery_at <= %s)) LIMIT 500", $a, $z, $a, $z ), ARRAY_A ) as $r ) $add( $r['b'], 'fail', $r['who'] );
	if ( ! $B ) return array();
	$out = array();
	$names = function ( $h ) { $h = array_keys( $h ); $n = count( $h ); return $n > 4 ? implode( ', ', array_slice( $h, 0, 3 ) ) . ' and ' . ( $n - 3 ) . ' others' : implode( ', ', $h ); };
	foreach ( (array) $wpdb->get_results( "SELECT id, subject, created_at, opts FROM {$t['b']} WHERE id IN (" . implode( ',', array_map( 'intval', array_keys( $B ) ) ) . ') AND ' . cbm_not_test_sql( '' ) . ' ORDER BY id DESC', ARRAY_A ) as $b ) {
		$p = (array) json_decode( (string) $b['opts'], true ); $p = cbm_nt_clean( $p['notify'] ?? array() );
		if ( isset( $p['digest'] ) && ! $p['digest'] ) continue;
		$x = $B[ (int) $b['id'] ]; $lines = array(); $rank = 0;
		if ( ! empty( $x['reply'] ) ) { $lines[] = array( 'Replied', $names( $x['reply'] ), 1 ); $rank += 100; }
		if ( ! empty( $x['answer'] ) ) { $by = array(); foreach ( $x['answer'] as $w => $c ) $by[ $c ][ $w ] = 1; foreach ( $by as $c => $h ) $lines[] = array( 'Answered “' . $c . '”', $names( $h ), 1 ); $rank += 80; }
		if ( ! empty( $x['fail'] ) ) { $lines[] = array( 'Not delivered', $names( $x['fail'] ) . '. Check the address.', 2 ); $rank += 90; }
		foreach ( (array) ( $x['done'] ?? array() ) as $ty => $d ) { $lines[] = array( ucfirst( cbm_oc_count_words( $ty, $d[0] ) ), $amounts && $d[1] ? implode( ' + ', array_map( 'cbm_money', $d[1], array_keys( $d[1] ) ) ) : '', 3 ); $rank += 60; }
		if ( ! empty( $x['click'] ) ) { $lines[] = array( 'Clicked a link', $names( $x['click'] ), 0 ); $rank += 10; }
		if ( ! empty( $x['open'] ) ) $lines[] = array( 'Opened', $names( $x['open'] ), 0 );
		if ( ! empty( $x['maybe'] ) ) $lines[] = array( 'Possible opens', $names( $x['maybe'] ), 0 );
		$out[] = array( 'id' => (int) $b['id'], 'subject' => '' !== trim( $b['subject'] ) ? $b['subject'] : '(no subject)', 'sent' => $b['created_at'], 'lines' => $lines, 'rank' => $rank,
			'n' => array_map( 'count', array_diff_key( $x, array( 'done' => 1 ) ) ) + array( 'done' => array_map( function ( $d ) { return $d[0]; }, $x['done'] ?? array() ) ) );
	}
	usort( $out, function ( $p, $q ) { return $q['rank'] <=> $p['rank'] ?: $q['id'] <=> $p['id']; } );
	return $out;
}
/** One line for the whole period: "2 replies · 5 confirmed donations · 14 people opened or clicked". */
function cbm_dg_line( $items ) {
	$s = array( 'reply' => 0, 'answer' => 0, 'fail' => 0, 'act' => 0, 'maybe' => 0 ); $done = array();
	foreach ( $items as $i ) {
		foreach ( array( 'reply', 'answer', 'fail', 'maybe' ) as $k ) $s[ $k ] += $i['n'][ $k ] ?? 0;
		$s['act'] += ( $i['n']['open'] ?? 0 ) + ( $i['n']['click'] ?? 0 );
		foreach ( $i['n']['done'] as $k => $n ) $done[ $k ] = ( $done[ $k ] ?? 0 ) + $n;
	}
	$o = array(); $w = function ( $n, $one, $many ) { return $n . ' ' . ( 1 === $n ? $one : $many ); };
	if ( $s['reply'] ) $o[] = $w( $s['reply'], 'reply', 'replies' );
	if ( $s['answer'] ) $o[] = $w( $s['answer'], 'answer', 'answers' );
	foreach ( $done as $k => $n ) $o[] = cbm_oc_count_words( $k, $n );
	if ( $s['fail'] ) $o[] = $s['fail'] . ' not delivered';
	if ( $s['act'] ) $o[] = $w( $s['act'], 'person opened or clicked', 'people opened or clicked' );
	if ( $s['maybe'] ) $o[] = $w( $s['maybe'], 'possible open', 'possible opens' );
	return implode( ' · ', $o );
}
function cbm_dg_send( $uid, $o, $items ) {
	if ( ! $items ) return false; // nothing happened: nothing is sent
	$week = 'weekly' === $o['every']; $line = cbm_dg_line( $items );
	do_action( 'cbm_digest_ready', $uid, $items, $line );
	if ( ! empty( $o['push'] ) ) cbm_push_notify( 'digest', $week ? 'Your week in email' : 'Today in your email', $line, cbm_app_rel( '?box=activity' ), 'digest-' . $uid, array( 'uid' => $uid ) );
	$to = cbm_dg_to( $uid );
	if ( empty( $o['email'] ) || ! is_email( $to ) ) return true;
	$url = function ( $h ) { return cbm_app_url() . $h; }; $col = array( '#5f6368', '#0b57d0', '#b3261e', '#1e7a3c' );
	$h = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#202124;max-width:600px"><p style="margin:0 0 16px;font-size:16px"><b>' . esc_html( $line ) . '</b></p>';
	foreach ( array_slice( $items, 0, 12 ) as $i ) {
		$h .= '<div style="margin:0 0 14px;padding:12px 14px;border:1px solid #e3e6ea;border-radius:10px"><b>' . esc_html( $i['subject'] ) . '</b> <span style="color:#5f6368;font-size:12px">sent ' . esc_html( get_date_from_gmt( $i['sent'], 'M j' ) ) . '</span>';
		foreach ( $i['lines'] as $l ) $h .= '<div style="margin-top:4px"><span style="color:' . $col[ $l[2] ] . ( $l[2] ? ';font-weight:bold' : '' ) . '">' . esc_html( $l[0] ) . '</span>' . ( '' !== $l[1] ? ': ' . esc_html( $l[1] ) : '' ) . '</div>';
		$h .= '<div style="margin-top:8px"><a href="' . esc_url( $url( '#m' . $i['id'] ) ) . '" style="color:#0b57d0">Open this email</a></div></div>';
	}
	if ( count( $items ) > 12 ) $h .= '<p>And ' . ( count( $items ) - 12 ) . ' more emails with activity.</p>';
	$h .= '<p style="margin:16px 0 0"><a href="' . esc_url( $url( '?box=activity' ) ) . '" style="color:#0b57d0">See all activity</a></p>'
		. '<p style="margin:12px 0 0;color:#5f6368;font-size:12px">Opens are approximate. A possible open means Gmail or Yahoo loaded the pictures. To change or stop this summary: Chabad Mail → Settings → Notifications.</p></div>';
	return (bool) wp_mail( $to, ( $week ? 'Your week in email: ' : 'Today in your email: ' ) . $line, $h, array( 'Content-Type: text/html; charset=UTF-8' ) );
}
