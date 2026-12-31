<?php
/**
 * Reports
 * GET /reports?days=1|7|30|90|365 (or from=&to= as Y-m-d) + filters acct, type (personal|list), group, prov, client, rel
 * Two kinds of numbers, never mixed: people (each copy counts once per measure) and events (every request). One person can be in several
 * measures: opened, clicked and replied. "Accepted" = the sending service took it; "delivered" only when a delivery report came back.
 * Left out of the per-person numbers: one shared email to several people (kind 'all'), test emails; open rates leave out emails with open tracking off.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/reports', array( 'methods' => 'GET', 'callback' => 'cbm_r_reports', 'permission_callback' => 'cbm_can' ) );
} );

/** Emails sent in [from, to) (UTC) with what is known about each copy, after the filters. */
function cbm_rep_rows( $from, $to, $f ) {
	global $wpdb;
	$t = cbm_t(); $B = array(); $M = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT b.id, b.subject, b.created_at, b.from_header, b.track_open, b.track_click, ' . cbm_mailtype_sql() . " mt FROM {$t['b']} b WHERE b.created_at >= %s AND b.created_at < %s" . cbm_nt(), $from, $to ), ARRAY_A ) as $b ) {
		$b['acct'] = cbm_email_of( $b['from_header'] );
		if ( ( $f['acct'] && $f['acct'] !== $b['acct'] ) || ( $f['type'] && $f['type'] !== $b['mt'] ) ) continue;
		$B[ (int) $b['id'] ] = $b;
	}
	if ( ! $B ) return array( $B, $M );
	$in = implode( ',', array_keys( $B ) );
	foreach ( $wpdb->get_results( "SELECT m.id, m.batch_id, m.kind, LOWER(m.email) email, m.name, m.status, m.error, m.delivery, m.delivery_at, m.delivery_note, m.sent_at, m.submitted_at, m.accepted_at, m.first_reply FROM {$t['m']} m WHERE m.batch_id IN ($in)", ARRAY_A ) as $m ) {
		if ( 'all' === $m['kind'] ) { $B[ (int) $m['batch_id'] ]['shared'] = 1; $m['ev'] = array(); $M[ (int) $m['id'] ] = $m; continue; }
		if ( ( $f['prov'] && $f['prov'] !== ( cbm_provider( $m['email'] )['id'] ?: 'other' ) ) || ( null !== $f['people'] && ! isset( $f['people'][ $m['email'] ] ) ) ) continue;
		$m['ev'] = array(); $m['clients'] = array(); $m['reply'] = null; $m['ack'] = 0; $m['out'] = 0; $M[ (int) $m['id'] ] = $m;
	}
	foreach ( $wpdb->get_results( "SELECT e.msg_id, e.type, e.client, " . cbm_class_sql() . " class, COUNT(*) c FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id WHERE m.batch_id IN ($in) AND e.type IN ('open', 'click') GROUP BY 1, 2, 3, 4", ARRAY_A ) as $e ) {
		$i = (int) $e['msg_id']; if ( ! isset( $M[ $i ] ) ) continue;
		$k = $e['type'] . '.' . ( 'likelyauto' === $e['class'] ? 'auto' : ( 'confirmed' === $e['class'] ? 'human' : $e['class'] ) );
		$M[ $i ]['ev'][ $k ] = ( $M[ $i ]['ev'][ $k ] ?? 0 ) + (int) $e['c'];
		$c = cbm_seen_client( $e ); if ( $c ) $M[ $i ]['clients'][ $c ] = 1;
	}
	foreach ( cbm_signals( 'reply', array_keys( $B ) ) as $r ) { $i = (int) $r['msg_id']; if ( isset( $M[ $i ] ) && null === ( $M[ $i ]['reply'] ?? null ) ) $M[ $i ]['reply'] = (int) $r['secs']; $B[ (int) $r['batch_id'] ]['replies'] = ( $B[ (int) $r['batch_id'] ]['replies'] ?? 0 ) + 1; }
	foreach ( cbm_signals( 'response', array_keys( $B ) ) as $r ) if ( (int) $r['current'] && isset( $M[ (int) $r['msg_id'] ] ) ) $M[ (int) $r['msg_id'] ]['ack'] = 1;
	foreach ( cbm_signals( 'outcome', array_keys( $B ) ) as $r ) if ( 'confirmed' === $r['status'] && isset( $M[ (int) $r['msg_id'] ] ) ) $M[ (int) $r['msg_id'] ]['out'] = ( $M[ (int) $r['msg_id'] ]['out'] ?? 0 ) + 1;
	if ( $f['client'] || $f['rel'] ) foreach ( $M as $i => $m ) {
		$n = array(); foreach ( $m['ev'] as $k => $c ) if ( 0 === strpos( $k, 'open.' ) ) $n[ substr( $k, 5 ) ] = $c;
		if ( 'all' === $m['kind'] || ( $f['client'] && ! isset( $m['clients'][ $f['client'] ] ) ) || ( $f['rel'] && $f['rel'] !== cbm_open_trust( $n ) ) ) unset( $M[ $i ] );
	}
	return array( $B, $M );
}

/** The separate measures for a set of copies. */
function cbm_rep_sum( $B, $M ) {
	$z = array( 'n' => 0, 'submitted' => 0, 'accepted' => 0, 'delivered' => 0, 'delayed' => 0, 'bounced' => 0, 'rejected' => 0, 'spam' => 0, 'failed' => 0, 'unsure' => 0, 'waiting' => 0, 'reached' => 0, 'open_base' => 0, 'click_base' => 0,
		'human' => 0, 'proxy' => 0, 'prefetch' => 0, 'possible' => 0, 'auto' => 0, 'opened' => 0, 'clicked' => 0, 'uclicked' => 0, 'replied' => 0, 'acks' => 0, 'outcomes' => 0, 'any' => 0,
		'ev' => array( 'human' => 0, 'proxy' => 0, 'prefetch' => 0, 'possible' => 0, 'auto' => 0, 'clicks' => 0, 'uclicks' => 0, 'outcomes' => 0 ), 'median' => null, 'median_n' => 0 );
	$secs = array();
	foreach ( $M as $m ) {
		if ( 'all' === $m['kind'] || ! empty( $B[ (int) $m['batch_id'] ]['shared'] ) ) continue;
		$b = $B[ (int) $m['batch_id'] ]; $e = $m['ev']; $z['n']++;
		if ( in_array( $m['status'], array( 'queued', 'sending' ), true ) ) { $z['waiting']++; continue; } // still on its way: counts nowhere
		$sent = 'sent' === $m['status']; $dl = $m['delivery'];
		if ( ! $sent ) { $z[ 'unsure' === cbm_msg_state( $m + array( 'clicks' => 0, 'opens' => 0, 'popens' => 0, 'prefetch' => 0, 'uopens' => 0, 'uclicks' => 0 ) ) ? 'unsure' : 'failed' ]++; continue; }
		$z['submitted']++;
		if ( 'rejected' !== $dl ) $z['accepted']++;
		if ( isset( $z[ $dl ] ) && in_array( $dl, array( 'delivered', 'delayed', 'bounced', 'rejected', 'spam' ), true ) ) $z[ $dl ]++;
		if ( 'spam' === $dl ) $z['delivered']++; // someone marked it as spam, so it arrived
		if ( in_array( $dl, array( 'bounced', 'rejected' ), true ) ) continue;
		$z['reached']++;
		if ( (int) $b['track_open'] ) $z['open_base']++;
		if ( (int) $b['track_click'] ) $z['click_base']++;
		foreach ( array( 'human', 'proxy', 'prefetch', 'possible', 'auto' ) as $k ) { $c = $e[ 'open.' . $k ] ?? 0; if ( 'auto' === $k ) $c += $e['click.auto'] ?? 0; $z['ev'][ $k ] += $c; if ( $c ) $z[ $k ]++; }
		$op = ! empty( $e['open.human'] ) || ! empty( $e['open.proxy'] ); $cl = $e['click.human'] ?? 0; $uc = ( $e['click.possible'] ?? 0 ) + ( $e['click.prefetch'] ?? 0 ) + ( $e['click.proxy'] ?? 0 );
		$z['ev']['clicks'] += $cl; $z['ev']['uclicks'] += $uc; $z['ev']['outcomes'] += $m['out'];
		if ( $op ) $z['opened']++; if ( $cl ) $z['clicked']++; elseif ( $uc ) $z['uclicked']++;
		if ( null !== $m['reply'] ) { $z['replied']++; $secs[] = $m['reply']; }
		if ( $m['ack'] ) $z['acks']++; if ( $m['out'] ) $z['outcomes']++;
		if ( $op || $cl || null !== $m['reply'] || $m['ack'] || $m['out'] ) $z['any']++;
	}
	$z['median_n'] = count( $secs ); if ( count( $secs ) >= 3 ) $z['median'] = (int) cbm_median( $secs );
	return $z;
}
/** Short version for tables. */
function cbm_rep_mini( $s ) { return array( 'n' => $s['n'], 'reached' => $s['reached'], 'click_base' => $s['click_base'], 'delivered' => $s['delivered'], 'open_base' => $s['open_base'], 'opened' => $s['opened'], 'clicked' => $s['clicked'], 'replied' => $s['replied'], 'median' => $s['median'], 'failed' => $s['failed'] + $s['unsure'] + $s['bounced'] + $s['rejected'] ); }

function cbm_r_reports( WP_REST_Request $req ) {
	global $wpdb;
	$t    = cbm_t();
	$days = in_array( (int) $req['days'], array( 1, 7, 30, 90, 365 ), true ) ? (int) $req['days'] : 30; // 1 = last 24 hours (by hour)
	$now  = time(); $to = $now + 60; $from = $now - $days * DAY_IN_SECONDS; $tz = wp_timezone(); $custom = false;
	$day  = function ( $v, $end ) use ( $tz ) { if ( ! preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $v ) ) return 0; try { $d = new DateTime( $v . ' 00:00:00', $tz ); if ( $end ) $d->modify( '+1 day' ); return $d->getTimestamp(); } catch ( Exception $e ) { return 0; } };
	$a = $day( $req['from'], false ); $b = $day( $req['to'], true );
	if ( $a && ( ! $b || $b > $a ) ) { $from = $a; $to = $b ? min( $b, $now + 60 ) : $now + 60; if ( $to <= $from ) $to = $from + DAY_IN_SECONDS; if ( $to - $from > 1100 * DAY_IN_SECONDS ) $from = $to - 1100 * DAY_IN_SECONDS; $days = max( 1, (int) round( ( $to - $from ) / DAY_IN_SECONDS ) ); $custom = true; }
	$groups = function_exists( 'cbm_groups' ) ? cbm_groups() : array();
	$one  = function ( $v, $ok ) { return in_array( (string) $v, $ok, true ) ? (string) $v : ''; };
	$provs = cbm_provider_names();
	$f    = array( 'acct' => strtolower( trim( (string) $req['acct'] ) ), 'type' => $one( $req['type'], array( 'personal', 'list' ) ), 'group' => isset( $groups[ (string) $req['group'] ] ) ? (string) $req['group'] : '', 'prov' => $one( $req['prov'], array_keys( $provs ) ),
		'client' => mb_substr( trim( (string) $req['client'] ), 0, 40 ), 'rel' => $one( $req['rel'], array( 'good', 'fair', 'limited', 'unknown' ) ), 'people' => null );
	if ( $f['group'] ) $f['people'] = array_change_key_case( (array) $groups[ $f['group'] ]['people'], CASE_LOWER );
	$filtered = (bool) array_filter( array( $f['acct'], $f['type'], $f['group'], $f['prov'], $f['client'], $f['rel'] ) );
	$u = function ( $ts ) { return gmdate( 'Y-m-d H:i:s', $ts ); };

	list( $B, $M ) = cbm_rep_rows( $u( $from ), $u( $to ), $f );
	$S = cbm_rep_sum( $B, $M ); $by = array(); $shared = array(); $bad = array(); $clients = array(); $accts = array();
	foreach ( $M as $i => $m ) {
		$bt = $B[ (int) $m['batch_id'] ]; if ( ! empty( $bt['shared'] ) ) { $shared[ (int) $m['batch_id'] ] = 1; continue; }
		$by[ (int) $m['batch_id'] ][ $i ] = $m; $accts[ $bt['acct'] ][ $i ] = $m;
		foreach ( $m['clients'] as $c => $_ ) $clients[ $c ] = ( $clients[ $c ] ?? 0 ) + 1;
		if ( 'failed' === $m['status'] || in_array( $m['delivery'], array( 'bounced', 'rejected', 'delayed', 'spam' ), true ) )
			$bad[] = array( 'id' => (int) $m['batch_id'], 'who' => '' !== trim( $m['name'] ) ? $m['name'] : $m['email'], 'email' => $m['email'], 'subject' => (string) $bt['subject'], 'what' => 'failed' === $m['status'] ? ( 0 === strpos( (string) $m['error'], 'Unconfirmed: ' ) ? 'unsure' : 'failed' ) : $m['delivery'], 'why' => mb_substr( (string) ( 'failed' === $m['status'] ? $m['error'] : $m['delivery_note'] ), 0, 200 ), 'date' => str_replace( ' ', 'T', $m['delivery_at'] ? $m['delivery_at'] : $m['sent_at'] ) . 'Z' );
	}
	$emails = array();
	foreach ( $by as $id => $L ) { $s = cbm_rep_mini( cbm_rep_sum( $B, $L ) ); $emails[] = array( 'id' => $id, 'subject' => (string) $B[ $id ]['subject'], 'date' => $B[ $id ]['created_at'] . 'Z', 'type' => $B[ $id ]['mt'], 'noopen' => ! (int) $B[ $id ]['track_open'] ) + $s; }
	usort( $emails, function ( $p, $q ) { return $q['id'] - $p['id']; } );
	usort( $bad, function ( $p, $q ) { return strcmp( $q['date'], $p['date'] ); } );
	$S['emails'] = count( $emails ); $S['shared'] = count( $shared ); $S['people'] = count( array_unique( array_map( function ( $m ) { return $m['email']; }, array_filter( $M, function ( $m ) use ( $shared ) { return ! isset( $shared[ (int) $m['batch_id'] ] ); } ) ) ) );
	$S['unsub'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}cbm_unsub WHERE created_at >= %s AND created_at < %s", $u( $from ), $u( $to ) ) );

	// the same length of time just before
	list( $PB, $PM ) = cbm_rep_rows( $u( 2 * $from - $to ), $u( $from ), $f ); $prev = cbm_rep_mini( cbm_rep_sum( $PB, $PM ) );

	$kinds = array();
	foreach ( array( 'personal', 'list' ) as $k ) $kinds[ $k ] = cbm_rep_mini( cbm_rep_sum( $B, array_filter( $M, function ( $m ) use ( $B, $k ) { return $B[ (int) $m['batch_id'] ]['mt'] === $k; } ) ) );
	$ba = array(); foreach ( $accts as $k => $L ) $ba[] = array( 'name' => $k ) + cbm_rep_mini( cbm_rep_sum( $B, $L ) );
	$bg = array(); foreach ( $groups as $k => $g ) { $p = array_change_key_case( (array) ( $g['people'] ?? array() ), CASE_LOWER ); $L = $p ? array_filter( $M, function ( $m ) use ( $p ) { return isset( $p[ $m['email'] ] ); } ) : array(); if ( $L ) $bg[] = array( 'key' => $k, 'name' => (string) $g['label'] ) + cbm_rep_mini( cbm_rep_sum( $B, $L ) ); }
	$most = function ( $p, $q ) { return $q['n'] - $p['n']; }; usort( $ba, $most ); usort( $bg, $most );

	// most used links (likely human clicks on the emails above)
	$links = array();
	if ( $by ) foreach ( $wpdb->get_results( "SELECT e.url, e.msg_id, COUNT(*) c FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id WHERE m.batch_id IN (" . implode( ',', array_keys( $by ) ) . ") AND e.type = 'click' AND " . cbm_class_sql() . " IN ('human', 'confirmed') GROUP BY e.url, e.msg_id", ARRAY_A ) as $r ) {
		if ( ! isset( $M[ (int) $r['msg_id'] ] ) ) continue;
		$l = cbm_our_link( (string) $r['url'] ) ? (string) cbm_dest_of( $r['url'] ) : cbm_unsafe( (string) $r['url'] ); if ( '' === $l ) continue;
		if ( ! isset( $links[ $l ] ) ) $links[ $l ] = array( 'url' => $l, 'label' => function_exists( 'cbm_link_short' ) ? cbm_link_short( $l ) : $l, 'people' => 0, 'clicks' => 0 );
		$links[ $l ]['people']++; $links[ $l ]['clicks'] += (int) $r['c'];
	}
	$links = array_values( $links ); usort( $links, function ( $p, $q ) { return $q['people'] - $p['people'] ?: $q['clicks'] - $p['clicks']; } );

	// activity over time, site time. Without filters: everything that happened in the period, also on older emails
	$hourly = 1 === $days; $off = $tz->getOffset( new DateTime( '@' . $now ) ); $fmt = $hourly ? '%%Y-%%m-%%d %%H' : '%%Y-%%m-%%d'; $map = array();
	$ids = $filtered ? ( $M ? ' AND e.msg_id IN (' . implode( ',', array_keys( $M ) ) . ')' : ' AND 0' ) : '';
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(e.created_at + INTERVAL %d SECOND, '$fmt') d, e.type, " . cbm_class_sql() . " class, COUNT(*) c FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id
		WHERE e.created_at >= %s AND e.created_at < %s AND e.type IN ('open', 'click')$ids" . cbm_nt() . ' GROUP BY 1, 2, 3', $off, $u( $from ), $u( $to ) ), ARRAY_A ) as $e )
		if ( in_array( $e['class'], 'open' === $e['type'] ? array( 'human', 'proxy', 'confirmed' ) : array( 'human', 'confirmed' ), true ) ) $map[ $e['d'] ][ $e['type'] ] = ( $map[ $e['d'] ][ $e['type'] ] ?? 0 ) + (int) $e['c'];
	$series = array(); $step = $hourly ? HOUR_IN_SECONDS : DAY_IN_SECONDS; $end = min( $to, $now ); $n = $hourly ? 24 : min( $days, 90 ); // a longer daily chart is unreadable; the totals still cover everything
	for ( $i = $n - 1; $i >= 0; $i-- ) { $k = gmdate( $hourly ? 'Y-m-d H' : 'Y-m-d', $end - 1 + $off - $i * $step ); $series[] = array( 'd' => $k, 'opens' => (int) ( $map[ $k ]['open'] ?? 0 ), 'clicks' => (int) ( $map[ $k ]['click'] ?? 0 ) ); }

	arsort( $clients ); $froms = array();
	foreach ( cbm_from_list() as $x ) $froms[ cbm_email_of( $x ) ] = 1;
	foreach ( array_keys( $accts ) as $x ) $froms[ $x ] = 1;
	unset( $f['people'] );
	return array( 'days' => $days, 'custom' => $custom, 'hourly' => $hourly, 'filters' => $f, 'filtered' => $filtered, 'totals' => $S, 'prev' => $prev, 'emails' => array_slice( $emails, 0, 40 ), 'daily' => $series, 'kinds' => $kinds, 'accts' => $ba, 'groups' => array_slice( $bg, 0, 12 ), 'links' => array_slice( $links, 0, 10 ), 'failures' => array_slice( $bad, 0, 30 ),
		'reply_on' => function_exists( 'cbm_reply_on' ) && cbm_reply_on(), 'opts' => array( 'accts' => array_keys( $froms ), 'groups' => array_map( function ( $k, $g ) { return array( (string) $k, (string) $g['label'] ); }, array_keys( $groups ), $groups ), 'provs' => array_map( null, array_keys( $provs ), array_values( $provs ) ), 'clients' => array_values( array_unique( array_merge( array_keys( $clients ), $f['client'] ? array( $f['client'] ) : array() ) ) ) ) );
}
