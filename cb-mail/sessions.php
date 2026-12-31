<?php
/**
 * Activity sessions: opens and clicks that belong together, shown as one step of the email's story.
 * GET /sessions?id=<email>&win=15|30|60  → the timeline (sent, sessions, answers, confirmed results, delivery problems) + summary + the
 *     separate measures per person. A session = one copy's requests with no gap longer than the window. Scanner requests get their own
 *     sessions, so they never mix with a person's. A session is a guess from picture and link requests; how long someone read is never claimed.
 * GET /track-thread?acct=&id=            → the tracked emails in one Gmail conversation
 * Filter cbm_g_list                      → adds "trk" (tracking status) to conversations in the Sent folder
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_settings_defs', function ( $d ) {
	$d['sess_win'] = array( 30, function ( $v ) { return in_array( (int) $v, array( 0, 15, 30, 60 ), true ) ? (int) $v : 30; } ); // 0 = no grouping
	return $d;
} );
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sessions', array( 'methods' => 'GET', 'callback' => 'cbm_r_sessions', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/track-thread', array( 'methods' => 'GET', 'callback' => 'cbm_r_track_thread', 'permission_callback' => 'cbm_can' ) );
} );

/** Events (oldest first, each with msg_id, type, at (unix), class) → sessions. $win = minutes. */
function cbm_sessions( $events, $win ) {
	$out = array(); $open = array();
	foreach ( $events as $e ) {
		$auto = in_array( $e['class'], array( 'auto', 'likelyauto' ), true );
		$k    = $e['msg_id'] . ( $auto ? 'a' : 'p' );
		if ( ! isset( $open[ $k ] ) || $e['at'] - $out[ $open[ $k ] ]['end'] > $win * 60 ) {
			$open[ $k ] = count( $out );
			$out[] = array( 'msg_id' => (int) $e['msg_id'], 'start' => $e['at'], 'end' => $e['at'], 'auto' => $auto, 'opens' => array(), 'clicks' => array(), 'links' => array(), 'checking' => 0, 'ev' => array() );
		}
		$s = &$out[ $open[ $k ] ];
		$s['end'] = $e['at'];
		$w = 'click' === $e['type'] ? 'clicks' : 'opens';
		$s[ $w ][ $e['class'] ] = ( $s[ $w ][ $e['class'] ] ?? 0 ) + 1;
		if ( 'click' === $e['type'] && ! empty( $e['label'] ) && ! in_array( $e['label'], $s['links'], true ) ) $s['links'][] = $e['label'];
		if ( empty( $e['final'] ) ) $s['checking']++;
		$s['ev'][] = $e;
		unset( $s );
	}
	foreach ( $out as &$s ) { // the strongest class in it names the session
		$c = $s['opens'] + $s['clicks'];
		$s['class'] = $s['auto'] ? 'auto' : ( isset( $c['human'] ) || isset( $c['confirmed'] ) ? 'human' : ( isset( $c['proxy'] ) ? 'proxy' : ( isset( $c['prefetch'] ) && ! isset( $c['possible'] ) ? 'prefetch' : 'possible' ) ) );
	}
	unset( $s );
	return $out;
}

/** Link address → the words people saw on it ("Event information"), else a short form of the address. */
function cbm_link_labels( $html ) {
	$out = array();
	if ( preg_match_all( '#<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', (string) $html, $m, PREG_SET_ORDER ) ) foreach ( $m as $x ) {
		$u = html_entity_decode( trim( $x[2] ), ENT_QUOTES, 'UTF-8' ); $w = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $x[3] ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' !== $w && ! preg_match( '#^(https?://|www\.)#i', $w ) && ! isset( $out[ $u ] ) ) $out[ $u ] = mb_substr( $w, 0, 60 );
	}
	return $out;
}
function cbm_link_short( $u ) { $p = (array) wp_parse_url( (string) $u ); return mb_substr( preg_replace( '/^www\./', '', (string) ( $p['host'] ?? $u ) ) . rtrim( (string) ( $p['path'] ?? '' ), '/' ), 0, 60 ); }

function cbm_r_sessions( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $z = function ( $ts ) { return gmdate( 'Y-m-d\TH:i:s\Z', $ts ); }; $u = function ( $d ) { return $d ? strtotime( $d . ' UTC' ) : 0; };
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT b.id, b.subject, b.body_html, b.from_header, b.links, b.created_at, b.track_open, b.track_click, b.via FROM {$t['b']} b WHERE b.id = %d", (int) $req['id'] ), ARRAY_A );
	if ( ! $b ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	$win = in_array( (int) $req['win'], array( 15, 30, 60 ), true ) ? (int) $req['win'] : ( (int) ( cbm_settings()['sess_win'] ?? 30 ) ?: 30 );
	$ms  = array(); $shared = false;
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['m']} WHERE batch_id = %d ORDER BY id", $b['id'] ), ARRAY_A ) as $m ) { $ms[ (int) $m['id'] ] = $m; if ( 'all' === $m['kind'] ) $shared = true; }
	$lab = cbm_link_labels( $b['body_html'] );
	$evs = array(); $other = array();
	$cap = 6000; // the newest ones, on an email with an extreme number of requests
	if ( $ms ) foreach ( array_reverse( $wpdb->get_results( "SELECT e.id, e.msg_id, e.type, e.url, e.client, e.final, e.reason, e.created_at, " . cbm_class_sql() . " class FROM {$t['e']} e WHERE e.msg_id IN (" . implode( ',', array_keys( $ms ) ) . ") ORDER BY e.id DESC LIMIT $cap", ARRAY_A ) ) as $e ) {
		if ( ! in_array( $e['type'], array( 'open', 'click' ), true ) ) { $other[] = $e; continue; }
		$url = 'click' === $e['type'] ? ( cbm_our_link( (string) $e['url'] ) ? (string) cbm_dest_of( $e['url'] ) : cbm_unsafe( (string) $e['url'] ) ) : '';
		$evs[] = array( 'id' => (int) $e['id'], 'msg_id' => (int) $e['msg_id'], 'type' => $e['type'], 'at' => $u( $e['created_at'] ), 'class' => $e['class'], 'client' => $e['client'], 'final' => (int) $e['final'], 'reason' => $e['reason'], 'url' => $url, 'label' => 'click' === $e['type'] ? ( $lab[ $url ] ?? cbm_link_short( $url ) ) : '' );
	}
	$who  = function ( $id, $email = '' ) use ( $ms ) { $m = $ms[ $id ] ?? null; return $m && 'all' !== $m['kind'] ? ( '' !== trim( $m['name'] ) ? $m['name'] : $m['email'] ) : ( $email ? $email : '' ); };
	$mail = function ( $id, $email = '' ) use ( $ms ) { $m = $ms[ $id ] ?? null; return $m && 'all' !== $m['kind'] ? $m['email'] : $email; };
	$sent = array(); foreach ( $ms as $id => $m ) $sent[ $id ] = $u( $m['submitted_at'] ? $m['submitted_at'] : $m['sent_at'] );

	$items = array(); $S = cbm_sessions( $evs, $win ); $n = array();
	foreach ( $S as $s ) {
		$id = $s['msg_id']; $n[ $id ] = $n[ $id ] ?? 0;
		$real = in_array( $s['class'], array( 'human', 'proxy' ), true );
		$items[] = array( 'k' => 'session', 'at' => $z( $s['start'] ), 'end' => $z( $s['end'] ), 'msg' => $id, 'who' => $who( $id ), 'email' => $mail( $id ), 'class' => $s['class'], 'first' => $real && ! $n[ $id ], 'sec' => max( 0, $s['start'] - $sent[ $id ] ),
			'opens' => (object) $s['opens'], 'clicks' => (object) $s['clicks'], 'links' => $s['links'], 'checking' => $s['checking'],
			'ev' => array_map( function ( $e ) use ( $z ) { return array( 'type' => $e['type'], 'at' => $z( $e['at'] ), 'class' => $e['class'], 'client' => $e['client'], 'final' => $e['final'], 'reason' => $e['reason'], 'url' => $e['url'], 'label' => $e['label'] ); }, array_slice( $s['ev'], 0, 200 ) ) );
		if ( $real ) $n[ $id ]++;
	}
	$rep = cbm_signals( 'reply', $b['id'] ); $res = cbm_signals( 'response', $b['id'] ); $out = array_values( array_filter( cbm_signals( 'outcome', $b['id'] ), function ( $o ) { return 'confirmed' === $o['status']; } ) );
	$money = function_exists( 'cbm_can_amounts' ) && cbm_can_amounts();
	foreach ( $rep as $r ) $items[] = array( 'k' => 'reply', 'at' => $z( $u( $r['created_at'] ) ), 'msg' => (int) $r['msg_id'], 'who' => $who( (int) $r['msg_id'], $r['email'] ), 'email' => $mail( (int) $r['msg_id'], $r['email'] ), 'from' => $r['email'], 'sec' => (int) $r['secs'], 'acct' => $r['acct'], 'thread' => $r['thread'] );
	foreach ( $res as $r ) $items[] = array( 'k' => 'response', 'at' => $z( $u( $r['created_at'] ) ), 'msg' => (int) $r['msg_id'], 'who' => $who( (int) $r['msg_id'], $r['email'] ), 'email' => $r['email'], 'label' => $r['choice'], 'changed' => (int) $r['changed'], 'old' => ! (int) $r['current'] );
	foreach ( $out as $r ) $items[] = array( 'k' => 'outcome', 'at' => $z( $u( $r['created_at'] ) ), 'msg' => (int) $r['msg_id'], 'who' => $who( (int) $r['msg_id'], $r['email'] ), 'email' => $r['email'], 'label' => $r['label'] ? $r['label'] : ucfirst( str_replace( '_', ' ', $r['type'] ) ), 'direct' => (bool) $r['direct'], 'amount' => $money && null !== $r['amount'] ? cbm_money( $r['amount'], $r['currency'] ) : null );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . cbm_sig_t( 'notice' ) . ' WHERE batch_id = %d', $b['id'] ), ARRAY_A ) as $r ) $items[] = array( 'k' => 'notice', 'at' => $z( $u( $r['created_at'] ) ), 'msg' => (int) $r['msg_id'], 'who' => $who( (int) $r['msg_id'], $r['email'] ), 'email' => $r['email'], 'label' => $r['kind'] );
	foreach ( $other as $e ) $items[] = array( 'k' => 'delivery', 'at' => $z( $u( $e['created_at'] ) ), 'msg' => (int) $e['msg_id'], 'who' => $who( (int) $e['msg_id'] ), 'email' => $mail( (int) $e['msg_id'] ), 'label' => $e['type'], 'note' => mb_substr( (string) $e['url'], 0, 200 ) );
	// what happened right after a session belongs to it: "Registration confirmed" within the window
	foreach ( $items as $i => $x ) if ( in_array( $x['k'], array( 'outcome', 'response', 'reply' ), true ) && $x['msg'] ) foreach ( $items as $j => $y ) if ( 'session' === $y['k'] && $y['msg'] === $x['msg'] && 'auto' !== $y['class'] && $x['at'] >= $y['at'] && strtotime( $x['at'] ) - strtotime( $y['end'] ) <= $win * 60 ) $items[ $j ]['rel'][] = 'reply' === $x['k'] ? 'Replied' : $x['label'];
	usort( $items, function ( $p, $q ) { return strcmp( $p['at'], $q['at'] ); } );

	// the separate measures of each copy. They overlap on purpose: one person can open, click and answer.
	$by = array(); foreach ( $evs as $e ) $by[ $e['msg_id'] ][] = $e;
	$people = array(); $tz = wp_timezone();
	foreach ( $ms as $id => $m ) {
		if ( $shared && 'all' !== $m['kind'] ) { // one shared email: opens and clicks can't be told apart per person, answers can
			$r = array_values( array_filter( $rep, function ( $x ) use ( $id ) { return (int) $x['msg_id'] === $id; } ) );
			$people[] = array( 'msg' => $id, 'who' => $who( $id ), 'email' => $m['email'], 'shared' => true, 'replies' => count( $r ), 'reply_sec' => $r ? (int) $r[0]['secs'] : null );
			continue;
		}
		$c = array( 'human' => 0, 'proxy' => 0, 'prefetch' => 0, 'possible' => 0, 'auto' => 0 ); $img = 0; $lk = 0; $uq = array(); $ulk = 0; $days = array(); $ses = 0; $fo = 0; $fa = 0; $last = 0;
		foreach ( $by[ $id ] ?? array() as $e ) {
			$k = 'likelyauto' === $e['class'] ? 'auto' : ( 'confirmed' === $e['class'] ? 'human' : $e['class'] );
			$real = in_array( $k, array( 'human', 'proxy' ), true );
			if ( 'open' === $e['type'] ) { $c[ $k ] = ( $c[ $k ] ?? 0 ) + 1; if ( 'auto' !== $k ) $img++; if ( $real && ! $fo ) $fo = $e['at']; }
			elseif ( 'human' === $k ) { $lk++; $uq[ $e['url'] ] = $e['label']; } elseif ( 'auto' !== $k ) $ulk++; else $c['auto']++;
			if ( $real ) { if ( ! $fa ) $fa = $e['at']; $last = max( $last, $e['at'] ); $days[ ( new DateTime( '@' . $e['at'] ) )->setTimezone( $tz )->format( 'Y-m-d' ) ] = 1; }
		}
		foreach ( $S as $s ) if ( $s['msg_id'] === $id && in_array( $s['class'], array( 'human', 'proxy' ), true ) ) $ses++;
		$f = function ( $L ) use ( $id ) { return array_values( array_filter( $L, function ( $x ) use ( $id ) { return (int) $x['msg_id'] === $id; } ) ); };
		$r = $f( $rep ); $a = array_values( array_filter( $f( $res ), function ( $x ) { return (int) $x['current']; } ) ); $o = $f( $out );
		foreach ( array_merge( $r, $a, $o ) as $x ) { $ts = $u( $x['created_at'] ); if ( ! $fa || $ts < $fa ) $fa = $ts; $last = max( $last, $ts ); }
		$people[] = array( 'msg' => $id, 'who' => 'all' === $m['kind'] ? '' : $who( $id ), 'email' => $m['email'], 'images' => $img, 'human' => $c['human'], 'proxy' => $c['proxy'], 'prefetch' => $c['prefetch'], 'possible' => $c['possible'], 'auto' => $c['auto'],
			'links' => count( $uq ), 'link_names' => array_values( $uq ), 'clicks' => $lk, 'uclicks' => $ulk, 'replies' => count( $r ), 'reply_sec' => $r ? (int) $r[0]['secs'] : null, 'acks' => count( $a ), 'outcomes' => count( $o ),
			'open_at' => $fo ? $z( $fo ) : null, 'open_sec' => $fo ? max( 0, $fo - $sent[ $id ] ) : null, 'act_at' => $fa ? $z( $fa ) : null, 'act_sec' => $fa ? max( 0, $fa - $sent[ $id ] ) : null, 'last' => $last ? $z( $last ) : null, 'sessions' => $ses, 'days' => count( $days ) );
	}
	return array( 'id' => (int) $b['id'], 'subject' => $b['subject'], 'win' => $win, 'sent' => $z( $sent ? min( $sent ) : $u( $b['created_at'] ) ), 'shared' => $shared, 'open_on' => (bool) (int) $b['track_open'], 'click_on' => (bool) (int) $b['track_click'],
		'reply_on' => function_exists( 'cbm_reply_on' ) && cbm_reply_on(), 'items' => $items, 'people' => $people, 'cut' => count( $evs ) >= $cap );
}

/* ---------- tracking status of sent Gmail conversations ---------- */
/** [ 'account|thread' => status ] for Gmail conversations with a tracked email in them. Two quick indexed queries for the whole list. */
function cbm_trk_threads( $pairs, $all = false ) {
	global $wpdb;
	$t = cbm_t(); $ids = array_values( array_unique( array_map( function ( $p ) { return (string) $p[1]; }, $pairs ) ) );
	if ( ! $ids ) return array();
	$in   = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
	$cols = 'm.id, m.batch_id, m.kind, m.name, m.email, m.status, m.error, m.delivery, m.opens, m.popens, m.prefetch, m.uopens, m.clicks, m.uclicks, m.first_reply, m.sent_at, b.from_header, b.track_open, b.track_click';
	$rows = array_merge(
		(array) $wpdb->get_results( $wpdb->prepare( "SELECT m.gthread th, $cols FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.gthread IN ($in) AND m.gthread <> ''", $ids ), ARRAY_A ),
		(array) $wpdb->get_results( $wpdb->prepare( "SELECT b.gmail_thread th, $cols FROM {$t['b']} b JOIN {$t['m']} m ON m.batch_id = b.id WHERE b.gmail_thread IN ($in) AND b.gmail_thread <> '' AND m.gthread = ''", $ids ), ARRAY_A ) );
	$seen = array(); $by = array();
	foreach ( $rows as $r ) if ( ! isset( $seen[ $r['id'] ] ) ) { $seen[ $r['id'] ] = 1; $by[ cbm_email_of( $r['from_header'] ) . '|' . $r['th'] ][ (int) $r['batch_id'] ][] = $r; }
	$want = array(); foreach ( $pairs as $p ) $want[ strtolower( $p[0] ) . '|' . $p[1] ] = 1;
	$out  = array(); $rank = array( 'replied' => 9, 'clicked' => 8, 'opened' => 7, 'proxy' => 6, 'maybe' => 5, 'prefetch' => 4, 'not' => 3, 'off' => 2, 'sending' => 1, 'unsure' => 1, 'spam' => 0, 'bounced' => 0, 'rejected' => 0, 'failed' => 0 );
	foreach ( $by as $k => $batches ) {
		if ( ! isset( $want[ $k ] ) ) continue;
		krsort( $batches ); $L = array();
		foreach ( $batches as $bid => $ms ) {
			$st = ''; $n = 0; $act = 0; $bad = 0; $group = false;
			foreach ( $ms as $m ) {
				if ( 'all' === $m['kind'] ) $group = true; else { $n++; if ( in_array( cbm_msg_state( $m ), array( 'failed', 'unsure', 'bounced', 'rejected' ), true ) ) $bad++; }
				$s = cbm_msg_state( $m, (bool) (int) $m['track_open'] );
				if ( in_array( $s, array( 'replied', 'clicked', 'opened', 'proxy' ), true ) ) $act++;
				if ( '' === $st || $rank[ $s ] > $rank[ $st ] ) $st = $s;
			}
			$L[] = array( 'id' => $bid, 'msg' => 1 === count( $ms ) ? (int) $ms[0]['id'] : 0, 'st' => $st, 'n' => $n, 'act' => $act, 'bad' => $bad, 'group' => $group, 'opens' => array_sum( array_column( $ms, 'opens' ) ) + array_sum( array_column( $ms, 'popens' ) ), 'clicks' => array_sum( array_column( $ms, 'clicks' ) ),
				'at' => str_replace( ' ', 'T', $ms[0]['sent_at'] ) . 'Z', 'noopen' => ! (int) $ms[0]['track_open'], 'noclick' => ! (int) $ms[0]['track_click'] );
		}
		$out[ $k ] = $all ? $L : $L[0] + array( 'more' => count( $L ) - 1 );
	}
	return $out;
}
add_filter( 'cbm_g_list', function ( $d, $box = '' ) {
	if ( empty( $d['items'] ) || 'gsent' !== $box ) return $d;
	$pairs = array();
	foreach ( $d['items'] as $x ) $pairs[] = array( $x['acct'], $x['id'] );
	$s = cbm_trk_threads( $pairs );
	foreach ( $d['items'] as $i => $x ) if ( isset( $s[ $x['acct'] . '|' . $x['id'] ] ) ) $d['items'][ $i ]['trk'] = $s[ $x['acct'] . '|' . $x['id'] ];
	return $d;
}, 10, 2 );
function cbm_r_track_thread( WP_REST_Request $req ) {
	$a = strtolower( (string) $req['acct'] ); $id = preg_replace( '/[^0-9a-zA-Z]/', '', (string) $req['id'] );
	$s = $id ? cbm_trk_threads( array( array( $a, $id ) ), true ) : array();
	return array( 'items' => array_values( $s ? reset( $s ) : array() ) );
}
