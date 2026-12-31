<?php
/**
 * One contact's own email habits, and how far tracking can be trusted for them.
 * GET /patterns?email=&days=30|90|182|365|0 (0 = all time)
 * Everything is measured against the person's own history, never against other people. Medians, and only with enough examples (cbm_pat_min).
 * Left out: automated requests, test emails, emails with tracking off, one shared email to several people, returned mail, and emails from
 * the last 24 hours that nothing has happened with yet. No detected activity never means "not read".
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_settings_defs', function ( $d ) {
	$d['pat_insights'] = array( 0, function ( $v ) { return $v && 'false' !== $v ? 1 : 0; } ); // short observations under the numbers
	return $d;
} );
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/patterns', array( 'methods' => 'GET', 'callback' => 'cbm_r_patterns', 'permission_callback' => 'cbm_can' ) );
} );

/** Fewest examples before a number is shown. */
function cbm_pat_min( $k ) { $m = array( 'open' => 5, 'reply' => 3, 'rate' => 5, 'when' => 8, 'compare' => 5 ); return $m[ $k ]; }
function cbm_median( $a ) { $a = array_values( $a ); $n = count( $a ); if ( ! $n ) return null; sort( $a ); $h = intdiv( $n, 2 ); return $n % 2 ? $a[ $h ] : ( $a[ $h - 1 ] + $a[ $h ] ) / 2; }

/** The mail app an open came from as it was stored with the event, or ''. A click shows the browser, not the mail app. */
function cbm_seen_client( $e ) {
	if ( 'open' !== $e['type'] || in_array( $e['class'], array( 'auto', 'likelyauto' ), true ) ) return '';
	return 'prefetch' === $e['class'] ? 'Apple Mail' : ( in_array( $e['client'], array( 'Gmail', 'Yahoo Mail', 'Outlook', 'Thunderbird', 'Apple Mail' ), true ) ? $e['client'] : '' );
}
/** How far opens can be trusted, from what was seen: good | fair | limited | unknown. $n = { class: number of opens }. */
function cbm_open_trust( $n, $emails = 0 ) {
	$h = (int) ( $n['human'] ?? 0 ) + (int) ( $n['confirmed'] ?? 0 ); $x = (int) ( $n['proxy'] ?? 0 ); $a = (int) ( $n['prefetch'] ?? 0 ); $p = (int) ( $n['possible'] ?? 0 );
	if ( ! ( $h + $x + $a + $p ) ) return 'unknown';
	if ( $a + $p > ( $h + $x ) / 3 ) return 'limited';
	return $x > $h ? 'fair' : 'good';
}

/** Rates and medians of a set of this person's emails. */
function cbm_pat_stats( $L ) {
	$o = array_filter( $L, function ( $e ) { return $e['open_on']; } ); $c = array_filter( $L, function ( $e ) { return $e['click_on']; } ); $r = array_filter( $L, function ( $e ) { return $e['reply_on']; } );
	$cnt  = function ( $S, $k ) { return count( array_filter( $S, function ( $e ) use ( $k ) { return null !== $e[ $k ]; } ) ); };
	$rate = function ( $S, $k ) use ( $cnt ) { $n = count( $S ); return array( 'n' => $n, 'x' => $cnt( $S, $k ), 'p' => $n >= cbm_pat_min( 'rate' ) ? round( $cnt( $S, $k ) / $n, 3 ) : null ); };
	$med  = function ( $S, $k, $min ) { $v = array_filter( array_column( $S, $k ), function ( $x ) { return null !== $x; } ); return array( 'n' => count( $v ), 'sec' => count( $v ) >= cbm_pat_min( $min ) ? (int) cbm_median( $v ) : null ); };
	return array( 'emails' => count( $L ), 'open' => $rate( $o, 'open' ), 'click' => $rate( $c, 'click' ), 'reply' => $rate( $r, 'reply' ), 'act' => $rate( $L, 'act' ), 'open_time' => $med( $o, 'open', 'open' ), 'reply_time' => $med( $r, 'reply', 'reply' ) );
}

function cbm_r_patterns( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $email = strtolower( sanitize_email( (string) $req['email'] ) );
	if ( ! $email ) return new WP_Error( 'cbm', 'No email address', array( 'status' => 400 ) );
	$days = in_array( (int) $req['days'], array( 0, 30, 90, 182, 365 ), true ) && null !== $req['days'] ? (int) $req['days'] : 365;
	$u = function ( $d ) { return $d ? strtotime( $d . ' UTC' ) : 0; }; $z = function ( $ts ) { return $ts ? gmdate( 'Y-m-d\TH:i:s\Z', $ts ) : null; }; $now = time();
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT m.id, m.batch_id, m.sent_at, m.status, m.delivery, b.subject, b.track_open, b.track_click, ' . cbm_mailtype_sql() . " mt,
		(SELECT COUNT(*) FROM {$t['m']} g WHERE g.batch_id = b.id AND g.kind = 'all') shared
		FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.email = %s AND m.kind <> 'all' AND m.status = 'sent'" . cbm_nt() . ' ORDER BY m.sent_at DESC, m.id DESC LIMIT 1000', $email ), ARRAY_A );
	$since = function_exists( 'cbm_reply_since' ) ? cbm_reply_since() : '';
	$rep   = array(); $last_rep = 0; $lastc = 0;
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT r.batch_id, r.secs, r.created_at FROM ' . cbm_sig_t( 'reply' ) . " r LEFT JOIN {$t['m']} m ON m.id = r.msg_id WHERE r.email = %s OR m.email = %s ORDER BY r.created_at", $email, $email ), ARRAY_A ) as $r ) {
		if ( ! isset( $rep[ (int) $r['batch_id'] ] ) ) $rep[ (int) $r['batch_id'] ] = (int) $r['secs'];
		$last_rep = max( $last_rep, $u( $r['created_at'] ) );
	}
	$lastc = $last_rep;
	foreach ( array( 'outcome' => " AND status = 'confirmed'", 'response' => '' ) as $k => $w ) $lastc = max( $lastc, $u( $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created_at) FROM ' . cbm_sig_t( $k ) . " WHERE email = %s$w", $email ) ) ) );

	$ev = array(); $ids = array_map( 'intval', array_column( $rows, 'id' ) );
	if ( $ids ) foreach ( $wpdb->get_results( "SELECT e.msg_id, e.type, e.client, e.ua, e.ip, e.asn, e.host, e.ref, e.created_at, " . cbm_class_sql() . " class FROM {$t['e']} e WHERE e.msg_id IN (" . implode( ',', $ids ) . ") AND e.type IN ('open', 'click') AND e.verdict <> 'auto' AND e.auto = 0 ORDER BY e.created_at, e.id LIMIT 8000", ARRAY_A ) as $e ) $ev[ (int) $e['msg_id'] ][] = $e;

	$all = array(); $trust = array(); $clients = array(); $obs = 0; $last = 0; $moments = array(); $last_personal = 0; $link_on = false; $from = $days ? $now - $days * DAY_IN_SECONDS : 0;
	foreach ( $rows as $r ) {
		$sent = $u( $r['sent_at'] ); $x = array( 'id' => (int) $r['batch_id'], 'subject' => (string) $r['subject'], 'at' => $sent, 'type' => $r['mt'], 'open_on' => (bool) (int) $r['track_open'], 'click_on' => (bool) (int) $r['track_click'], 'reply_on' => '' !== $since && $r['sent_at'] >= $since, 'open' => null, 'click' => null, 'reply' => null, 'act' => null, 'maybe' => false );
		if ( 'personal' === $r['mt'] ) $last_personal = max( $last_personal, $sent );
		if ( $x['click_on'] ) $link_on = true;
		$good = false;
		foreach ( $ev[ (int) $r['id'] ] ?? array() as $e ) {
			$at = $u( $e['created_at'] ); $c = $e['class'];
			if ( 'open' === $e['type'] ) $trust[ $c ] = ( $trust[ $c ] ?? 0 ) + 1;
			$cl = 'click' === $e['type'] ? '' : cbm_observed( $e )['app']; if ( $cl ) { if ( ! isset( $clients[ $cl ] ) ) $clients[ $cl ] = array( 'n' => 0, 'last' => 0 ); $clients[ $cl ]['n']++; $clients[ $cl ]['last'] = max( $clients[ $cl ]['last'], $at ); }
			if ( ! in_array( $c, array( 'human', 'proxy', 'confirmed' ), true ) ) { $x['maybe'] = true; continue; }
			$good = true; $last = max( $last, $at );
			$k = $e['type']; if ( null === $x[ $k ] ) $x[ $k ] = max( 0, $at - $sent );
			if ( $at >= $from && ( ! $moments || $at - end( $moments ) > 1800 || $at < end( $moments ) ) ) $moments[] = $at;
		}
		if ( isset( $rep[ $x['id'] ] ) ) { $x['reply'] = $rep[ $x['id'] ]; $x['reply_on'] = true; $good = true; }
		if ( $good ) $obs++;
		foreach ( array( 'open', 'click', 'reply' ) as $k ) if ( null !== $x[ $k ] ) $x['act'] = null === $x['act'] ? $x[ $k ] : min( $x['act'], $x[ $k ] );
		if ( (int) $r['shared'] || in_array( $r['delivery'], array( 'bounced', 'rejected' ), true ) ) continue; // can't be told apart per person, or never arrived
		$all[] = $x;
	}
	$ripe  = array_values( array_filter( $all, function ( $e ) use ( $now ) { return null !== $e['act'] || $now - $e['at'] > DAY_IN_SECONDS; } ) );
	$in    = array_values( array_filter( $ripe, function ( $e ) use ( $from ) { return $e['at'] >= $from; } ) );
	$S     = cbm_pat_stats( $in ); $A = cbm_pat_stats( $ripe );

	// days and hours, in the site's time zone; requests within half an hour count once
	$tz = wp_timezone(); $wd = array_fill( 0, 7, 0 ); $hr = array_fill( 0, 24, 0 );
	foreach ( $moments as $m ) { $d = ( new DateTime( '@' . $m ) )->setTimezone( $tz ); $wd[ (int) $d->format( 'w' ) ]++; $hr[ (int) $d->format( 'G' ) ]++; }
	$when = array( 'n' => count( $moments ), 'days' => $wd, 'hours' => $hr, 'ok' => count( $moments ) >= cbm_pat_min( 'when' ) );

	// this period against the person's own earlier history
	$cut = $days ? $from : $now - 90 * DAY_IN_SECONDS; $newer = array(); $older = array();
	foreach ( $ripe as $e ) if ( $e['at'] >= $cut ) $newer[] = $e; else $older[] = $e;
	$N = cbm_pat_stats( $newer ); $O = cbm_pat_stats( $older ); $cmp = array( 'ok' => false, 'days' => $days ? $days : 90 );
	if ( null !== $N['act']['p'] && null !== $O['act']['p'] ) { $df = $N['act']['p'] - $O['act']['p']; $cmp = array( 'ok' => true, 'days' => $days ? $days : 90, 'now' => $N['act']['p'], 'before' => $O['act']['p'], 'dir' => $df <= -0.2 ? 'lower' : ( $df >= 0.2 ? 'higher' : 'same' ), 'now_n' => $N['act']['n'], 'before_n' => $O['act']['n'], 'open_now' => $N['open_time']['sec'], 'open_before' => $O['open_time']['sec'] ); }

	$months = array();
	for ( $i = 11; $i >= 0; $i-- ) $months[ wp_date( 'Y-m', strtotime( wp_date( 'Y-m-15' ) . " -$i months" ) ) ] = array( 0, 0, 0 );
	foreach ( $ripe as $e ) { $k = wp_date( 'Y-m', $e['at'] ); if ( isset( $months[ $k ] ) ) { $months[ $k ][0]++; if ( null !== $e['act'] ) $months[ $k ][1]++; if ( null !== $e['reply'] ) $months[ $k ][2]++; } }

	$P = cbm_pat_stats( array_values( array_filter( $in, function ( $e ) { return 'personal' === $e['type']; } ) ) );
	$G = cbm_pat_stats( array_values( array_filter( $in, function ( $e ) { return 'list' === $e['type']; } ) ) );
	$T = cbm_open_trust( $trust );
	$lt = null;
	if ( $all ) { // the newest email, against their own usual time
		$e = $all[0]; $age = $now - $e['at']; $typ = null !== $A['open_time']['sec'] ? $A['open_time']['sec'] : null; $slow = 0; $v = array();
		foreach ( $ripe as $x ) if ( $x['id'] !== $e['id'] && null !== $x['act'] ) $v[] = $x['act'];
		if ( count( $v ) >= cbm_pat_min( 'open' ) ) { sort( $v ); $slow = $v[ (int) floor( count( $v ) * 0.8 ) ]; } // 4 of 5 emails were quicker than this
		$lt = array( 'id' => $e['id'], 'subject' => $e['subject'], 'at' => $z( $e['at'] ), 'age' => $age, 'act' => $e['act'], 'reply' => $e['reply'], 'maybe' => $e['maybe'], 'off' => ! $e['open_on'] && ! $e['click_on'], 'late' => null === $e['act'] && ! $e['maybe'] && ( $e['open_on'] || $e['click_on'] ) && 'limited' !== $T && $slow && $age > max( DAY_IN_SECONDS, 1.5 * $slow ), 'usual' => $typ );
	}

	$ins = array(); $few = $obs < cbm_pat_min( 'open' );
	if ( null !== $P['act']['p'] && null !== $G['act']['p'] ) {
		$d = null !== $P['reply']['p'] && null !== $G['reply']['p'] ? $P['reply']['p'] - $G['reply']['p'] : 0;
		if ( $P['act']['p'] - $G['act']['p'] >= 0.2 || $d >= 0.2 ) $ins[] = 'Responds more often to personal emails than to announcements.';
		elseif ( $G['act']['p'] - $P['act']['p'] >= 0.2 ) $ins[] = 'More activity on announcements than on personal emails.';
	}
	if ( null !== $S['reply_time']['sec'] && $S['reply_time']['sec'] <= DAY_IN_SECONDS ) $ins[] = 'Usually replies within one day.';
	if ( $cmp['ok'] && 'lower' === $cmp['dir'] ) $ins[] = 'Recent email activity is lower than usual for them.';
	if ( $cmp['ok'] && 'higher' === $cmp['dir'] ) $ins[] = 'Recent email activity is higher than usual for them.';
	if ( null !== $G['act']['p'] && $G['act']['p'] >= 0.6 ) $ins[] = 'Often interacts with announcements.';
	if ( $rows && ( ! $last_personal || $now - $last_personal > 90 * DAY_IN_SECONDS ) ) $ins[] = $last_personal ? 'Has not received a personal email from here in the last 90 days.' : 'Has not received a personal email from here yet.';
	if ( $few || 'limited' === $T ) $ins[] = 'Not enough reliable tracking data to say more.';

	uasort( $clients, function ( $a, $b ) { return $b['n'] - $a['n']; } );
	$why = array(
		'good'    => 'Pictures are loaded by their own mail app, so a detected open is a fair sign. Still not proof that someone read the email.',
		'fair'    => 'Their mail company loads pictures through its own servers when an email is displayed. The first open is usually seen; repeat opens, place and device are not.',
		'limited' => 'Apple Mail and some other apps may load pictures on their own, or not at all, so open numbers say little here. Links and replies are better signs.',
		'unknown' => 'No picture requests were seen yet. Many mail apps block pictures, so this does not mean emails were not read.',
	);
	return array( 'email' => $email, 'days' => $days, 'total' => count( $rows ), 'stats' => $S, 'personal' => $P, 'list' => $G, 'when' => $when, 'compare' => $cmp,
		'months' => array_map( function ( $k, $v ) { return array( 'm' => $k, 'n' => $v[0], 'act' => $v[1], 'reply' => $v[2] ); }, array_keys( $months ), $months ),
		'last_personal' => $z( $last_personal ), 'last_reply' => $z( $last_rep ), 'last_act' => $z( max( $last, $lastc ) ), 'latest' => $lt, 'insights' => $ins,
		'rel' => array( 'clients' => array_map( function ( $k, $v ) use ( $z ) { return array( 'name' => $k, 'n' => $v['n'], 'last' => $z( $v['last'] ) ); }, array_keys( $clients ), $clients ), 'provider' => cbm_provider( $email )['label'], 'open' => $T, 'why' => $why[ $T ], 'links' => ! $rows || $link_on, 'replies' => function_exists( 'cbm_reply_on' ) && cbm_reply_on(), 'since' => '' !== $since ? $z( $u( $since ) ) : null, 'obs' => $obs, 'last_detected' => $z( $last ), 'last_confirmed' => $z( $lastc ) ) );
}
