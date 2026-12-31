<?php
/**
 * ACTIVITY page.
 *
 * GET /activity?before=<UTC datetime>&type=all|open|click|reply|confirmed|delivery|sent|you&auto=0|1&peek=0|1&who=&acct=&since=&until=
 * One feed, newest first, from:
 *   - cbm_reply, cbm_outcome, cbm_response: answers and confirmed results (signals.php)
 *   - cbm_event: opens and clicks (automated only with auto=1), delivery events from the SMTP2GO webhook
 *     (deliveries of one email within the same minute are grouped into one line)
 *   - cbm_unsub: unsubscribes
 *   - cbm_batch: each email sent (one line per email, with how many were not sent)
 * "new" = newer than that email's seen_at (the same mark the tracking lists use). Loading the page (not peek) moves each shown
 * email's seen_at up to the newest activity shown for it, so it stops being bold in All tracked / Opened / Clicked too.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- the same measures everywhere (lists, timeline, patterns, reports) ---------- */
/** " AND …": leave out tracking tests. */
function cbm_nt( $a = 'b' ) { return ' AND ' . cbm_not_test_sql( $a ); }
/** personal | list. Older emails don't say: a list email has an unsubscribe link or went to more than 5 people. */
function cbm_mailtype_sql( $b = 'b' ) {
	$t = cbm_t();
	return "(CASE WHEN $b.mailtype IN ('personal', 'list') THEN $b.mailtype WHEN $b.body_html LIKE CONCAT(CHAR(37), '{unsubscribe}', CHAR(37)) OR (SELECT COUNT(*) FROM {$t['m']} mx WHERE mx.batch_id = $b.id AND mx.kind <> 'all') > 5 THEN 'list' ELSE 'personal' END)";
}
/** One word for the strongest thing known about one copy. $m = its row; $open_on = open tracking was on. */
function cbm_msg_state( $m, $open_on = true ) {
	if ( 'failed' === $m['status'] ) return 0 === strpos( (string) ( $m['error'] ?? '' ), 'Unconfirmed: ' ) ? 'unsure' : 'failed'; // unsure = nobody knows if it went out (sendq.php)
	if ( in_array( $m['delivery'] ?? '', array( 'bounced', 'rejected', 'spam' ), true ) ) return $m['delivery'];
	if ( in_array( $m['status'], array( 'queued', 'sending' ), true ) ) return 'sending';
	if ( ! empty( $m['first_reply'] ) ) return 'replied';
	if ( $m['clicks'] > 0 ) return 'clicked';
	if ( $m['opens'] > 0 ) return 'opened';
	if ( $m['popens'] > 0 ) return 'proxy';
	if ( $m['prefetch'] > 0 ) return 'prefetch';
	if ( $m['uopens'] > 0 || $m['uclicks'] > 0 ) return 'maybe';
	if ( ! empty( $m['shared'] ) ) return 'shared'; // one email for several people: nobody can say who opened it
	return $open_on ? 'not' : 'off';
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/activity', array( 'methods' => 'GET', 'callback' => 'cbm_act_r_list', 'permission_callback' => 'cbm_can' ) );
} );

/** New (unseen) real opens, clicks and unsubscribes in the last CBM_NEW_DAYS days — the Activity badge. */
/** Emails (ids) with a new open through Gmail's or Yahoo's image proxy: those don't change last_open. */
function cbm_new_proxy_ids() {
	global $wpdb;
	$t = cbm_t(); static $c = null;
	if ( null === $c ) $c = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT b.id FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id
		WHERE e.created_at > UTC_TIMESTAMP() - INTERVAL " . (int) CBM_NEW_DAYS . " DAY AND e.type = 'open' AND e.class = 'proxy' AND e.created_at > IFNULL(b.seen_at, '1970-01-01')" . cbm_nt() ) );
	return $c;
}
function cbm_act_new_count() {
	global $wpdb;
	$t = cbm_t();
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id
		WHERE e.created_at > UTC_TIMESTAMP() - INTERVAL " . (int) CBM_NEW_DAYS . " DAY AND e.type IN ('open','click') AND (e.verdict = 'human' OR e.class = 'proxy')
		AND e.created_at > IFNULL(b.seen_at, '1970-01-01')" . cbm_nt() )
		+ (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . cbm_unsub_table() . " u JOIN {$t['b']} b ON b.id = u.batch_id
		WHERE u.created_at > UTC_TIMESTAMP() - INTERVAL " . (int) CBM_NEW_DAYS . " DAY AND u.created_at > IFNULL(b.seen_at, '1970-01-01')" ); // unsubscribes count as new too
}

function cbm_act_r_list( WP_REST_Request $req ) {
	global $wpdb;
	$t      = cbm_t();
	$lim    = 120;
	$before = preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $req['before'] ) ? (string) $req['before'] : gmdate( 'Y-m-d H:i:s', time() + 60 );
	$type   = in_array( (string) $req['type'], array( 'open', 'click', 'reply', 'confirmed', 'delivery', 'sent', 'you' ), true ) ? (string) $req['type'] : 'all';
	$auto   = ! empty( $req['auto'] );
	$items  = array();
	// filters: a person (part of a name or address), a sending account, dates (UTC moments from the browser)
	$ts     = function ( $v ) { return preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $v ) ? (string) $v : ''; };
	$since  = $ts( $req['since'] ); $until = $ts( $req['until'] );
	if ( '' !== $until && $until < $before ) $before = $until;
	$fwho   = mb_substr( trim( (string) $req['who'] ), 0, 100 ); $facct = strtolower( trim( (string) $req['acct'] ) );
	// " AND …" + its values. $c = the columns holding [address, name, date]
	$fil    = function ( $c, $from = 'b.from_header' ) use ( $wpdb, $since, $fwho, $facct ) {
		$q = ''; $v = array();
		if ( '' !== $since ) { $q .= " AND {$c[2]} >= %s"; $v[] = $since; }
		if ( '' !== $fwho ) { $q .= " AND ({$c[0]} LIKE %s OR {$c[1]} LIKE %s)"; $l = '%' . $wpdb->esc_like( $fwho ) . '%'; $v[] = $l; $v[] = $l; }
		if ( '' !== $facct ) { $q .= " AND $from LIKE %s"; $v[] = '%' . $wpdb->esc_like( $facct ) . '%'; }
		return array( $q, $v );
	};
	$who    = function ( $r ) { return 'all' === $r['kind'] ? 'Someone' : ( '' !== trim( (string) $r['name'] ) ? $r['name'] : $r['email'] ); };

	// opens + clicks, one line each
	if ( in_array( $type, array( 'all', 'open', 'click' ), true ) ) {
		$types = 'all' === $type ? "'open','click'" : "'" . $type . "'";
		$verd  = $auto ? "'human','unsure','auto',''" : "'human','unsure',''";
		list( $fq, $fv ) = $fil( array( 'm.email', 'm.name', 'e.created_at' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.type, e.url, e.client, e.verdict, " . cbm_class_sql() . " class, e.final, e.reason, e.created_at, e.ua, e.ip, e.host, e.country, e.city, e.region, e.postal, e.asn, m.id mid, m.name, m.email, m.kind, m.sent_at, b.id bid, b.subject, b.seen_at
			FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id
			WHERE e.created_at <= %s AND e.type IN ($types) AND e.verdict IN ($verd)$fq" . cbm_nt() . " ORDER BY e.created_at DESC, e.id DESC LIMIT %d", array_merge( array( $before ), $fv, array( $lim ) ) ), ARRAY_A );
		$mids  = array_values( array_unique( array_map( 'intval', array_column( $rows, 'mid' ) ) ) );
		$first = array(); // the first detected open of each copy, to tell it from repeat opens
		if ( $mids ) foreach ( $wpdb->get_results( "SELECT e.msg_id, MIN(e.id) id FROM {$t['e']} e WHERE e.msg_id IN (" . implode( ',', $mids ) . ") AND e.type = 'open' AND " . cbm_class_sql() . " IN ('human', 'proxy', 'confirmed') GROUP BY e.msg_id", ARRAY_A ) as $f ) $first[ (int) $f['id'] ] = 1;
		foreach ( $rows as $r ) {
			$items[] = array(
				'key' => 'e' . $r['id'], 'type' => $r['type'], 'at' => $r['created_at'], 'batch' => (int) $r['bid'], 'msg' => (int) $r['mid'],
				'who' => $who( $r ), 'email' => 'all' === $r['kind'] ? '' : $r['email'], 'subject' => (string) $r['subject'],
				'url' => 'click' === $r['type'] ? (string) $r['url'] : '', 'client' => (string) $r['client'], 'verdict' => (string) $r['verdict'], 'class' => (string) $r['class'], 'final' => (int) $r['final'], 'reason' => (string) $r['reason'], 'place' => function_exists( 'cbm_place_short' ) ? cbm_place_short( $r ) : '',
				'first' => isset( $first[ (int) $r['id'] ] ), 'sec' => max( 0, strtotime( $r['created_at'] . ' UTC' ) - strtotime( $r['sent_at'] . ' UTC' ) ),
				'new' => in_array( $r['class'], array( 'human', 'proxy', 'confirmed' ), true ) && $r['created_at'] > (string) $r['seen_at'], 'seen_at' => (string) $r['seen_at'],
			);
		}
	}
	// answers, and what was confirmed afterwards (response buttons, donations, registrations…)
	if ( function_exists( 'cbm_sig_t' ) && in_array( $type, array( 'all', 'reply' ), true ) ) {
		list( $fq, $fv ) = $fil( array( 'r.email', "IFNULL(m.name, '')", 'r.created_at' ) );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT r.id, r.email, r.acct, r.thread, r.secs, r.created_at, r.batch_id, r.msg_id, m.name, b.subject, b.seen_at FROM ' . cbm_sig_t( 'reply' ) . " r JOIN {$t['b']} b ON b.id = r.batch_id LEFT JOIN {$t['m']} m ON m.id = r.msg_id
			WHERE r.created_at <= %s$fq" . cbm_nt() . ' ORDER BY r.created_at DESC LIMIT 60', array_merge( array( $before ), $fv ) ), ARRAY_A ) as $r )
			$items[] = array( 'key' => 'r' . $r['id'], 'type' => 'reply', 'at' => $r['created_at'], 'batch' => (int) $r['batch_id'], 'msg' => (int) $r['msg_id'], 'who' => '' !== trim( (string) $r['name'] ) ? $r['name'] : $r['email'], 'email' => $r['email'],
				'subject' => (string) $r['subject'], 'sec' => (int) $r['secs'], 'acct' => $r['acct'], 'thread' => $r['thread'], 'new' => $r['created_at'] > (string) $r['seen_at'], 'seen_at' => (string) $r['seen_at'] );
	}
	if ( function_exists( 'cbm_sig_t' ) && in_array( $type, array( 'all', 'confirmed' ), true ) ) {
		list( $fq, $fv ) = $fil( array( 'r.email', "IFNULL(m.name, '')", 'r.created_at' ), "IFNULL(b.from_header, '')" );
		$money = function_exists( 'cbm_can_amounts' ) && cbm_can_amounts();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT r.*, m.name, b.subject, b.seen_at FROM ' . cbm_sig_t( 'outcome' ) . " r LEFT JOIN {$t['b']} b ON b.id = r.batch_id LEFT JOIN {$t['m']} m ON m.id = r.msg_id
			WHERE r.created_at <= %s AND r.batch_id > 0$fq" . cbm_nt() . ' ORDER BY r.created_at DESC LIMIT 60', array_merge( array( $before ), $fv ) ), ARRAY_A ) as $r )
			$items[] = array( 'key' => 'o' . $r['id'], 'type' => 'outcome', 'at' => $r['created_at'], 'batch' => (int) $r['batch_id'], 'msg' => (int) $r['msg_id'], 'who' => '' !== trim( (string) $r['name'] ) && ! strpos( (string) $r['data'], '"other"' ) ? $r['name'] : $r['email'], 'email' => $r['email'],
				'subject' => (string) $r['subject'], 'label' => (string) ( $r['label'] ? $r['label'] : str_replace( '_', ' ', $r['type'] ) ), 'amount' => $money && null !== $r['amount'] ? cbm_money( $r['amount'], $r['currency'] ) : '', 'status' => $r['status'], 'direct' => (int) $r['direct'], 'new' => $r['created_at'] > (string) $r['seen_at'], 'seen_at' => (string) $r['seen_at'] );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT r.id, r.batch_id, r.msg_id, r.email, r.choice, r.changed, r.created_at, m.name, b.subject, b.seen_at FROM ' . cbm_sig_t( 'response' ) . " r JOIN {$t['b']} b ON b.id = r.batch_id LEFT JOIN {$t['m']} m ON m.id = r.msg_id
			WHERE r.created_at <= %s$fq" . cbm_nt() . ' ORDER BY r.created_at DESC LIMIT 60', array_merge( array( $before ), $fv ) ), ARRAY_A ) as $r )
			$items[] = array( 'key' => 'c' . $r['id'], 'type' => 'response', 'at' => $r['created_at'], 'batch' => (int) $r['batch_id'], 'msg' => (int) $r['msg_id'], 'who' => '' !== trim( (string) $r['name'] ) ? $r['name'] : $r['email'], 'email' => $r['email'],
				'subject' => (string) $r['subject'], 'label' => (string) $r['choice'], 'changed' => (int) $r['changed'], 'new' => $r['created_at'] > (string) $r['seen_at'], 'seen_at' => (string) $r['seen_at'] );
	}
	if ( function_exists( 'cbm_last_place' ) ) { // no place of their own for this one (Gmail, Yahoo, Apple…) → the person's last known place
		$need = array();
		foreach ( $items as $it ) if ( in_array( $it['type'], array( 'open', 'click' ), true ) && '' === ( $it['place'] ?? '' ) && '' !== $it['email'] && 'auto' !== $it['verdict'] ) $need[ strtolower( $it['email'] ) ] = 1;
		$last = $need ? cbm_last_place( array_keys( $need ) ) : array();
		foreach ( $items as $k => $it ) if ( in_array( $it['type'], array( 'open', 'click' ), true ) && '' === ( $it['place'] ?? '' ) && 'auto' !== $it['verdict'] && isset( $last[ strtolower( $it['email'] ) ] ) ) $items[ $k ]['place'] = cbm_last_text( $last[ strtolower( $it['email'] ) ] );
	}
	// delivery events (SMTP2GO): delivered grouped per email per minute; problems one line each
	if ( in_array( $type, array( 'all', 'delivery' ), true ) ) {
		list( $fq, $fv ) = $fil( array( 'm.email', 'm.name', 'e.created_at' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.type, b.id bid, b.subject, b.seen_at, MAX(e.created_at) at, MIN(e.id) id, COUNT(*) n,
				SUBSTRING_INDEX(GROUP_CONCAT(IF(m.name = '', m.email, m.name) ORDER BY e.id SEPARATOR '\n'), '\n', 4) names, MAX(m.id) mid, MAX(e.url) note, MAX(m.email) email
			FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id
			WHERE e.created_at <= %s AND e.type IN ('delivered','bounce','delayed','reject','spam','unsubscribe','resubscribe')$fq" . cbm_nt() . "
			GROUP BY e.type, b.id, IF(e.type = 'delivered', DATE_FORMAT(e.created_at, '%%Y-%%m-%%d %%H:%%i'), e.id)
			ORDER BY at DESC LIMIT %d", array_merge( array( $before ), $fv, array( $lim ) ) ), ARRAY_A );
		foreach ( $rows as $r ) {
			$items[] = array(
				'key' => 'd' . $r['id'], 'type' => $r['type'], 'at' => $r['at'], 'batch' => (int) $r['bid'], 'msg' => (int) $r['mid'], 'n' => (int) $r['n'],
				'who' => str_replace( "\n", ', ', (string) $r['names'] ), 'email' => 1 === (int) $r['n'] ? (string) $r['email'] : '', 'subject' => (string) $r['subject'], 'note' => (string) $r['note'],
				'new' => 'delivered' !== $r['type'] && $r['at'] > (string) $r['seen_at'], 'seen_at' => (string) $r['seen_at'],
			);
		}
		// unsubscribes from the unsubscribe page / one-click header
		$U = cbm_unsub_table();
		list( $fq, $fv ) = $fil( array( 'u.email', "IFNULL(m.name, '')", 'u.created_at' ), "IFNULL(b.from_header, '')" );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.id, u.email, u.created_at, u.batch_id, u.msg_id, b.subject, b.seen_at, m.name
			FROM $U u LEFT JOIN {$t['b']} b ON b.id = u.batch_id LEFT JOIN {$t['m']} m ON m.id = u.msg_id
			WHERE u.created_at <= %s$fq ORDER BY u.created_at DESC LIMIT 40", array_merge( array( $before ), $fv ) ), ARRAY_A );
		foreach ( $rows as $r ) {
			$items[] = array(
				'key' => 'u' . $r['id'], 'type' => 'unsubscribe', 'at' => $r['created_at'], 'batch' => (int) $r['batch_id'], 'msg' => (int) $r['msg_id'],
				'who' => '' !== trim( (string) $r['name'] ) ? $r['name'] : $r['email'], 'email' => (string) $r['email'], 'subject' => (string) $r['subject'],
				'new' => $r['batch_id'] && $r['created_at'] > (string) $r['seen_at'], 'seen_at' => (string) $r['seen_at'],
			);
		}
	}
	// each email sent (one line per email)
	if ( in_array( $type, array( 'all', 'sent' ), true ) ) {
		list( $fq, $fv ) = $fil( array( 'm.email', 'm.name', 'b.created_at' ) );
		if ( '' !== $fwho ) { $fq = str_replace( '(m.email LIKE %s OR m.name LIKE %s)', "b.id IN (SELECT mf.batch_id FROM {$t['m']} mf WHERE mf.email LIKE %s OR mf.name LIKE %s)", $fq ); } // keep everyone on the line
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT b.id, b.subject, b.created_at, b.via, b.separate, b.track_open, b.track_click,
				SUM(m.kind <> 'all') n, SUM(m.status = 'failed') failed, SUM(m.status = 'failed' AND m.error LIKE 'Unconfirmed: %%') unsure, SUM(m.status IN ('queued', 'sending')) waiting,
				SUBSTRING_INDEX(GROUP_CONCAT(IF(m.kind = 'all', NULL, IF(m.name = '', m.email, m.name)) ORDER BY m.id SEPARATOR '\n'), '\n', 3) names
			FROM {$t['b']} b JOIN {$t['m']} m ON m.batch_id = b.id WHERE b.created_at <= %s$fq" . cbm_nt() . " GROUP BY b.id ORDER BY b.created_at DESC LIMIT 40", array_merge( array( $before ), $fv ) ), ARRAY_A );
		foreach ( $rows as $r ) {
			$items[] = array(
				'key' => 's' . $r['id'], 'type' => 'sent', 'at' => $r['created_at'], 'batch' => (int) $r['id'], 'msg' => 0, 'n' => (int) $r['n'], 'failed' => (int) $r['failed'],
				'who' => str_replace( "\n", ', ', (string) $r['names'] ), 'subject' => (string) $r['subject'], 'via' => (string) $r['via'], 'waiting' => (int) $r['waiting'], 'unsure' => (int) $r['unsure'], 'noopen' => ! (int) $r['track_open'], 'noclick' => ! (int) $r['track_click'], 'new' => false,
			);
		}
	}

	// your actions, failed send attempts (actlog.php)
	if ( in_array( $type, array( 'all', 'sent', 'you' ), true ) && function_exists( 'cbm_log_items' ) ) $items = array_merge( $items, array_filter( cbm_log_items( $before, $lim, 'sent' === $type ), function ( $x ) use ( $since, $fwho, $facct ) {
		return ( '' === $since || $x['at'] >= $since ) && ( '' === $fwho || false !== mb_stripos( $x['who'], $fwho ) ) && ( '' === $facct || false !== stripos( $x['acct'] . ' ' . $x['detail'], $facct ) );
	} ) );

	$items = (array) apply_filters( 'cbm_activity_items', $items, $before, $lim, $type ); // lines of the add-ons
	usort( $items, function ( $a, $b ) { return strcmp( $b['at'], $a['at'] ) ?: strcmp( $b['key'], $a['key'] ); } );
	$more  = count( $items ) > $lim;
	$items = array_slice( $items, 0, $lim );
	$next  = $more && $items ? $items[ count( $items ) - 1 ]['at'] : null; // inclusive: the app drops lines it already has (same key)

	// seen: each email shown gets seen_at = newest activity shown for it (newer activity that arrives later stays new)
	if ( empty( $req['peek'] ) ) {
		$upto = array();
		foreach ( $items as $it ) if ( $it['batch'] && ! in_array( $it['type'], array( 'sent', 'action' ), true ) && ( ! isset( $upto[ $it['batch'] ] ) || $it['at'] > $upto[ $it['batch'] ] ) ) $upto[ $it['batch'] ] = $it['at'];
		foreach ( $upto as $bid => $at ) $wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET seen_at = %s WHERE id = %d AND (seen_at IS NULL OR seen_at < %s)", $at, $bid, $at ) );
	}
	// activity on a REPLY you sent (Gmail, "Re: …") opens that person's conversation — their copy of the original email, their reply and
	// yours — scrolled to your reply with the rest folded. th = [account, thread, sent time].
	$bids = array_values( array_unique( array_filter( array_column( $items, 'batch' ) ) ) );
	$th   = array();
	if ( $bids && function_exists( 'cbm_g_has' ) ) {
		foreach ( $wpdb->get_results( "SELECT id, from_header, gmail_thread, created_at FROM {$t['b']} WHERE via = 'gmail' AND gmail_thread <> '' AND subject LIKE 'Re:%' AND id IN (" . implode( ',', array_map( 'intval', $bids ) ) . ')', ARRAY_A ) as $b ) {
			$acct = cbm_email_of( $b['from_header'] );
			if ( cbm_g_has( $acct ) ) $th[ (int) $b['id'] ] = array( $acct, $b['gmail_thread'], $b['created_at'] . 'Z' );
		}
	}
	foreach ( $items as &$it ) { $it['at'] .= 'Z'; unset( $it['seen_at'] ); if ( isset( $th[ $it['batch'] ] ) ) $it['th'] = $th[ $it['batch'] ]; }
	unset( $it );
	return array( 'items' => $items, 'more' => $more, 'next' => $next, 'counts' => cbm_counts() );
}
