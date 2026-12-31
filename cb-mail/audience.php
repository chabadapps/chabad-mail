<?php
/**
 * Choose people: find recipients by what is known about them, look the list over, then add them to To (mod-audience.js). It never sends anything.
 *   GET  /audience/options   groups, recent emails (what was tracked, their links), and which filters this site has data for
 *   POST /audience {rules: [{k, not, …}], from}  → { people: [{email, name}], found, left_out: [{why, n, names}], max }
 * Every rule has to fit ("not" = must not fit). Rules (k):
 *   emailed days?   replied days?   personal days (wrote to them personally, or they answered)   group name   got batch   clicked batch, url?
 *   noopen batch    birthday days   donated days?
 * noopen = no image request, click or reply was detected: it does not say that they did not read it. Only for emails with open tracking on, one copy per person.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/audience/options', array( 'methods' => 'GET', 'callback' => 'cbm_aud_r_options', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/audience', array( 'methods' => 'POST', 'callback' => 'cbm_aud_r_find', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/audience/group', array( 'methods' => 'POST', 'callback' => 'cbm_aud_r_group', 'permission_callback' => 'cbm_can' ) );
} );

function cbm_aud_give() { global $wpdb; static $h = null; $m = $wpdb->prefix . 'give_donationmeta'; if ( null === $h ) $h = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $m ) ) === $m; return $h ? $m : ''; }
/** CiviCRM groups people can be in, smart ones included: [ id => title ]. */
function cbm_aud_civi_groups() {
	if ( ! cbm_civi() ) return array();
	try { $o = array(); foreach ( \Civi\Api4\Group::get( false )->addSelect( 'id', 'title' )->addWhere( 'is_active', '=', true )->addWhere( 'is_hidden', '=', false )->addOrderBy( 'title' )->setLimit( 300 )->execute() as $g ) $o[ (int) $g['id'] ] = html_entity_decode( (string) $g['title'], ENT_QUOTES, 'UTF-8' ); return $o; } catch ( Throwable $e ) { return array(); }
}
/** Each person got their own copy (one email shared by several people can't say who opened or clicked). b = batch, SQL. */
function cbm_aud_own_copy() { $t = cbm_t(); return "NOT EXISTS (SELECT 1 FROM {$t['m']} ax WHERE ax.batch_id = b.id AND ax.kind = 'all')"; }
function cbm_aud_gmail_on() { return (bool) array_filter( cbm_g_accounts(), function ( $a ) { return empty( $a['error'] ); } ); }

function cbm_aud_r_options() {
	global $wpdb;
	$t = cbm_t(); $emails = array();
	foreach ( (array) $wpdb->get_results( "SELECT b.id, b.subject, b.links, b.track_open, b.track_click, b.created_at, " . cbm_aud_own_copy() . " own, (SELECT COUNT(*) FROM {$t['m']} m WHERE m.batch_id = b.id AND m.kind <> 'all' AND m.status = 'sent') n
		FROM {$t['b']} b WHERE " . cbm_not_test_sql( 'b' ) . ' ORDER BY b.id DESC LIMIT 200', ARRAY_A ) as $b ) {
		if ( ! (int) $b['n'] ) continue;
		$urls = $b['own'] && $b['track_click'] ? array_values( array_unique( array_filter( (array) json_decode( (string) $b['links'], true ), 'is_string' ) ) ) : array();
		$emails[] = array( 'id' => (int) $b['id'], 'subject' => (string) $b['subject'], 'at' => str_replace( ' ', 'T', $b['created_at'] ) . 'Z', 'n' => (int) $b['n'], 'opens' => $b['own'] && $b['track_open'], 'links' => array_slice( $urls, 0, 40 ) );
	}
	$groups = array_map( function ( $g ) { return array( 'v' => $g, 'label' => $g ); }, cbm_tag_names() );
	foreach ( cbm_aud_civi_groups() as $id => $g ) $groups[] = array( 'v' => 'civi:' . $id, 'label' => $g . ' (CiviCRM group)' );
	return array( 'groups' => $groups, 'emails' => $emails, 'max' => CBM_MAX_SEP, 'gmail' => cbm_aud_gmail_on(),
		'has' => array( 'replied' => cbm_aud_gmail_on() || (bool) $wpdb->get_var( 'SELECT id FROM ' . cbm_sig_t( 'reply' ) . ' LIMIT 1' ), 'donated' => cbm_civi() || cbm_aud_give() ) );
}

/** The people one rule is about: [ email => 1 ], or WP_Error. */
function cbm_aud_set( $r ) {
	global $wpdb;
	$t = cbm_t(); $k = (string) ( $r['k'] ?? '' ); $days = max( 0, min( 3650, (int) ( $r['days'] ?? 0 ) ) ); $batch = (int) ( $r['batch'] ?? 0 );
	$since = gmdate( 'Y-m-d H:i:s', $days ? time() - $days * DAY_IN_SECONDS : 0 );
	$ok  = "m.kind <> 'all' AND m.status = 'sent' AND m.delivery NOT IN ('bounced','rejected')";
	$col = function ( $sql ) use ( $wpdb ) { return array_fill_keys( (array) $wpdb->get_col( $sql ), 1 ); };
	$bad = function ( $m ) { return new WP_Error( 'cbm', $m, array( 'status' => 400 ) ); };
	if ( in_array( $k, array( 'got', 'clicked', 'noopen' ), true ) ) {
		$b = $batch ? $wpdb->get_row( $wpdb->prepare( 'SELECT b.track_open, b.track_click, ' . cbm_aud_own_copy() . " own FROM {$t['b']} b WHERE b.id = %d", $batch ), ARRAY_A ) : null;
		if ( ! $b ) return $bad( 'Choose an email.' );
		if ( 'got' !== $k && ! $b['own'] ) return $bad( 'That was one email to several people, so nobody can say which of them opened it or clicked.' );
	}
	switch ( $k ) {
		case 'emailed':  return $col( $wpdb->prepare( "SELECT DISTINCT LOWER(m.email) FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE $ok AND " . cbm_not_test_sql( 'b' ) . ' AND m.sent_at >= %s', $since ) );
		case 'replied':  return $col( $wpdb->prepare( 'SELECT DISTINCT LOWER(email) FROM ' . cbm_sig_t( 'reply' ) . " WHERE email <> '' AND created_at >= %s", $since ) );
		case 'personal': return cbm_aud_personal( $days ? $days : 90 );
		case 'got':      return $col( $wpdb->prepare( "SELECT DISTINCT LOWER(m.email) FROM {$t['m']} m WHERE $ok AND m.batch_id = %d", $batch ) );
		case 'noopen':
			if ( ! $b['track_open'] ) return $bad( 'Open tracking was off for that email, so there is nothing to go by.' );
			return $col( $wpdb->prepare( "SELECT DISTINCT LOWER(m.email) FROM {$t['m']} m WHERE $ok AND m.batch_id = %d AND m.images = 0 AND m.opens = 0 AND m.uopens = 0 AND m.clicks = 0 AND m.first_reply IS NULL", $batch ) );
		case 'clicked':
			if ( ! $b['track_click'] ) return $bad( 'Link tracking was off for that email.' );
			$u = (string) ( $r['url'] ?? '' );
			if ( '' === $u ) return $col( $wpdb->prepare( "SELECT DISTINCT LOWER(m.email) FROM {$t['m']} m WHERE $ok AND m.batch_id = %d AND m.clicks > 0", $batch ) );
			return $col( $wpdb->prepare( "SELECT DISTINCT LOWER(m.email) FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id WHERE $ok AND m.batch_id = %d AND e.type = 'click' AND e.verdict = 'human' AND e.url = %s", $batch, $u ) );
		case 'group':
			$g = (string) ( $r['group'] ?? '' ); if ( '' === $g ) return $bad( 'Choose a group.' );
			if ( preg_match( '/^civi:(\d+)$/', $g, $mm ) && cbm_civi() ) {
				try { $o = array(); foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'email_primary.email' )->addWhere( 'groups', 'IN', array( (int) $mm[1] ) )->addWhere( 'is_deleted', '=', false )->setLimit( 20000 )->execute() as $c ) if ( $c['email_primary.email'] ) $o[ strtolower( $c['email_primary.email'] ) ] = 1; return $o; }
				catch ( Throwable $e ) { return $bad( 'CiviCRM: ' . $e->getMessage() ); }
			}
			$o = array(); foreach ( cbm_group_people( $g ) as $p ) $o[ strtolower( $p['email'] ) ] = 1; return $o;
		case 'birthday': return cbm_aud_birthdays( $days ? $days : 30 );
		case 'donated':  return cbm_aud_donors( $days );
	}
	return $bad( 'Unknown filter.' );
}
/** Somebody wrote: a personal email to them (Chabad Mail or Gmail), or an answer from them, in the last $days days. WP_Error when Gmail can't be asked: a guess would call people forgotten who are not. */
function cbm_aud_personal( $days ) {
	global $wpdb;
	$t = cbm_t(); $s = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	$g = cbm_aud_gmail_wrote( $days );
	if ( is_wp_error( $g ) ) return $g;
	return $g + array_fill_keys( array_merge( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT LOWER(m.email) FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.kind <> 'all' AND m.status = 'sent' AND m.sent_at >= %s AND " . cbm_personal_sql() . ' AND ' . cbm_not_test_sql( 'b' ), $s ) ),
		(array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT LOWER(email) FROM ' . cbm_sig_t( 'reply' ) . ' WHERE created_at >= %s', $s ) ) ), 1 );
}
/** Who was written to by hand in Gmail itself: the newest 500 emails of each account's Sent folder, except mailings (unsubscribe header, or more than 3 people) and Chabad Mail's own (counted above). Kept for an hour. */
function cbm_aud_gmail_wrote( $days ) {
	global $wpdb;
	$key = 'cbm_aud_gm_' . (int) $days; $c = get_transient( $key );
	if ( is_array( $c ) ) return $c;
	$out = array(); $calls = array(); $by = array(); $t = cbm_t(); $err = new WP_Error( 'cbm', 'Gmail did not answer, so personal emails could not be checked. Please try again in a minute.', array( 'status' => 503 ) );
	foreach ( cbm_g_accounts() as $a => $x ) if ( empty( $x['error'] ) ) $calls[ $a ] = array( $a, 'GET', 'messages', array( 'q' => 'in:sent newer_than:' . (int) $days . 'd', 'maxResults' => 500 ), null );
	if ( ! $calls ) return $out;
	foreach ( cbm_g_par( $calls ) as $a => $r ) {
		if ( is_wp_error( $r ) ) return $err;
		foreach ( (array) ( $r['messages'] ?? array() ) as $m ) $by[ $a ][ $a . '|' . $m['id'] ] = 'messages/' . rawurlencode( $m['id'] ) . '?format=metadata&metadataHeaders=To&metadataHeaders=Cc&metadataHeaders=List-Unsubscribe';
	}
	$ours = array_flip( (array) $wpdb->get_col( $wpdb->prepare( "SELECT gid FROM {$t['m']} WHERE gid <> '' AND sent_at >= %s", gmdate( 'Y-m-d H:i:s', time() - ( $days + 2 ) * DAY_IN_SECONDS ) ) ) );
	$got = $by ? cbm_g_batch( $by ) : array(); $n = 0;
	foreach ( $got as $k => $m ) {
		if ( ! is_array( $m ) ) continue;
		$n++;
		if ( isset( $ours[ substr( strrchr( $k, '|' ), 1 ) ] ) || cbm_g_hdr( $m, 'List-Unsubscribe' ) ) continue;
		preg_match_all( '/[^\s<>,;"]+@[^\s<>,;"]+/', cbm_g_hdr( $m, 'To' ) . ',' . cbm_g_hdr( $m, 'Cc' ), $mm );
		if ( count( $mm[0] ) <= 3 ) foreach ( $mm[0] as $e ) $out[ strtolower( $e ) ] = 1;
	}
	if ( $by && $n < 0.9 * array_sum( array_map( 'count', $by ) ) ) return $err;
	set_transient( $key, $out, HOUR_IN_SECONDS );
	return $out;
}
function cbm_aud_birthdays( $days ) {
	global $wpdb;
	$out = array(); $tz = wp_timezone(); $md = array();
	for ( $i = 0; $i <= min( 366, $days ); $i++ ) { $d = ( new DateTime( 'today', $tz ) )->modify( "+$i days" ); $md[ $d->format( 'm-d' ) ] = 1; if ( '02-28' === $d->format( 'm-d' ) && ! $d->format( 'L' ) ) $md['02-29'] = 1; }
	if ( ! cbm_civi() ) {
		foreach ( (array) $wpdb->get_results( 'SELECT LOWER(email) email, birth FROM ' . cbm_book_t() . ' WHERE birth IS NOT NULL', ARRAY_A ) as $r ) if ( isset( $md[ substr( $r['birth'], 5, 5 ) ] ) ) $out[ $r['email'] ] = 1;
		return $out;
	}
	try {
		foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'email_primary.email', 'birth_date' )->addWhere( 'birth_date', 'IS NOT NULL' )->addWhere( 'is_deleted', '=', false )->setLimit( 20000 )->execute() as $c )
			if ( $c['email_primary.email'] && isset( $md[ substr( $c['birth_date'], 5, 5 ) ] ) ) $out[ strtolower( $c['email_primary.email'] ) ] = 1;
		if ( cbm_civi_field( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday' ) ) foreach ( \Civi\Api4\Contact::get( false )->addSelect( 'email_primary.email' )
			->addWhere( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', '>=', wp_date( 'Y-m-d' ) )->addWhere( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', '<=', wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS ) )->addWhere( 'is_deleted', '=', false )->setLimit( 20000 )->execute() as $c )
			if ( $c['email_primary.email'] ) $out[ strtolower( $c['email_primary.email'] ) ] = 1;
	} catch ( Throwable $e ) { return new WP_Error( 'cbm', 'CiviCRM: ' . $e->getMessage(), array( 'status' => 500 ) ); }
	return $out;
}
function cbm_aud_donors( $days ) {
	global $wpdb;
	$out = array(); $d = $days ? wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '1970-01-01 00:00:00';
	if ( cbm_civi() ) try {
		foreach ( \Civi\Api4\Contribution::get( false )->addSelect( 'contact_id.email_primary.email' )->addWhere( 'contribution_status_id:name', '=', 'Completed' )->addWhere( 'is_test', '=', false )->addWhere( 'receive_date', '>=', $d )->setLimit( 100000 )->execute() as $c )
			if ( $c['contact_id.email_primary.email'] ) $out[ strtolower( $c['contact_id.email_primary.email'] ) ] = 1;
	} catch ( Throwable $e ) { return new WP_Error( 'cbm', 'CiviCRM: ' . $e->getMessage(), array( 'status' => 500 ) ); }
	if ( $m = cbm_aud_give() ) foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT LOWER(e.meta_value) FROM {$wpdb->posts} p JOIN $m e ON e.donation_id = p.ID AND e.meta_key = '_give_payment_donor_email'
		LEFT JOIN $m md ON md.donation_id = p.ID AND md.meta_key = '_give_payment_mode' WHERE p.post_type = 'give_payment' AND p.post_status IN ('publish', 'give_subscription') AND IFNULL(md.meta_value, 'live') = 'live' AND p.post_date >= %s", $d ) ) as $e ) $out[ $e ] = 1;
	return $out;
}

/** Everybody we know: [ email => name ], and why some can't be written to: [ email => reason ]. WP_Error when CiviCRM can't say who opted out. */
function cbm_aud_known( $from ) {
	global $wpdb;
	$t = cbm_t(); $names = array(); $why = array();
	foreach ( (array) $wpdb->get_results( "SELECT LOWER(email) e, MAX(name) n FROM {$t['m']} WHERE kind <> 'all' GROUP BY LOWER(email)", ARRAY_A ) as $r ) $names[ $r['e'] ] = (string) $r['n'];
	foreach ( cbm_groups() as $g ) foreach ( (array) $g['people'] as $e => $n ) if ( empty( $names[ $e ] ) ) $names[ $e ] = (string) $n;
	foreach ( cbm_lists() as $l ) foreach ( (array) ( $l['people'] ?? array() ) as $e => $p ) { $e = strtolower( trim( $e ) ); if ( empty( $names[ $e ] ) ) $names[ $e ] = (string) ( $p['name'] ?? '' ); }
	if ( cbm_civi() ) {
		try {
			foreach ( \Civi\Api4\Email::get( false )->addSelect( 'email', 'on_hold', 'is_primary', 'contact_id.display_name', 'contact_id.is_deceased', 'contact_id.is_opt_out', 'contact_id.do_not_email' )->addWhere( 'contact_id.is_deleted', '=', false )->setLimit( 50000 )->execute() as $c ) {
				$e = strtolower( (string) $c['email'] ); $n = html_entity_decode( (string) $c['contact_id.display_name'], ENT_QUOTES, 'UTF-8' );
				if ( ( $c['is_primary'] || isset( $names[ $e ] ) ) && ( ! isset( $names[ $e ] ) || ( '' !== $n && strtolower( $n ) !== $e ) ) ) $names[ $e ] = strtolower( $n ) === $e ? '' : $n;
				if ( $c['contact_id.is_deceased'] ) $why[ $e ] = 'dead'; elseif ( $c['contact_id.is_opt_out'] || $c['contact_id.do_not_email'] ) $why[ $e ] = 'optout'; elseif ( $c['on_hold'] ) $why[ $e ] = 'hold';
			}
		} catch ( Throwable $x ) { return new WP_Error( 'cbm', 'CiviCRM did not answer, so opt-outs could not be checked: ' . $x->getMessage(), array( 'status' => 500 ) ); }
	} else foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . cbm_book_t(), ARRAY_A ) as $r ) {
		$e = strtolower( $r['email'] ); $n = cbm_book_name( $r ); if ( '' !== $n || ! isset( $names[ $e ] ) ) $names[ $e ] = $n;
		if ( 'optout' === $r['status'] ) $why[ $e ] = 'optout'; elseif ( 'hold' === $r['status'] ) $why[ $e ] = 'hold';
	}
	if ( ! function_exists( 'cbm_suppressed' ) ) foreach ( (array) $wpdb->get_col( "SELECT LOWER(m.email) FROM {$t['m']} m JOIN (SELECT MAX(id) id FROM {$t['m']} WHERE kind <> 'all' AND status = 'sent' GROUP BY email) l ON l.id = m.id WHERE m.delivery IN ('bounced','rejected','spam')" ) as $e ) if ( empty( $why[ $e ] ) ) $why[ $e ] = 'hold'; // their newest email bounced
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT LOWER(email) FROM ' . cbm_unsub_table() . ' WHERE list = %s', cbm_unsub_list( $from ) ) ) as $e ) $why[ $e ] = 'unsub';
	$own = array_merge( array_keys( cbm_g_accounts() ), array_map( 'cbm_email_of', cbm_from_list() ) );
	foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_email' ) ) ) as $u ) $own[] = $u->user_email;
	foreach ( $own as $e ) $why[ strtolower( $e ) ] = 'own';
	return array( $names, $why );
}

function cbm_aud_r_find( WP_REST_Request $req ) {
	$rules = $req['rules']; if ( is_string( $rules ) ) $rules = json_decode( $rules, true );
	$rules = array_slice( array_values( array_filter( (array) $rules, 'is_array' ) ), 0, 12 );
	if ( ! $rules ) return new WP_Error( 'cbm', 'Choose at least one filter.', array( 'status' => 400 ) );
	$yes = null; $no = array();
	foreach ( $rules as $r ) {
		$s = cbm_aud_set( $r );
		if ( is_wp_error( $s ) ) return $s;
		if ( ! empty( $r['not'] ) ) $no += $s; else $yes = null === $yes ? $s : array_intersect_key( $yes, $s );
	}
	$from = (string) ( cbm_from_list()[0] ?? '' );
	foreach ( cbm_from_list() as $f ) if ( cbm_email_of( $f ) === cbm_email_of( (string) $req['from'] ) ) $from = $f;
	$known = cbm_aud_known( $from );
	if ( is_wp_error( $known ) ) return $known;
	list( $names, $why ) = $known;
	$hit = array_diff_key( null === $yes ? array_fill_keys( array_keys( $names ), 1 ) : $yes, $no ); // only "must not" rules: out of everybody we know
	$people = array(); $out = array();
	foreach ( array_keys( $hit ) as $e ) {
		$e = (string) $e; if ( ! is_email( $e ) ) continue;
		$w = $why[ $e ] ?? ''; $nm = (string) ( $names[ $e ] ?? '' );
		if ( '' === $w && function_exists( 'cbm_suppressed' ) && '' !== (string) cbm_suppressed( $e, $from ) ) $w = 'hold';
		if ( '' === $w ) $people[] = array( 'email' => $e, 'name' => $nm );
		else $out[ $w ][] = '' !== $nm ? $nm : $e;
	}
	usort( $people, function ( $a, $b ) { return strcasecmp( '' !== $a['name'] ? $a['name'] : $a['email'], '' !== $b['name'] ? $b['name'] : $b['email'] ); } );
	$left = array();
	foreach ( array( 'unsub' => 'unsubscribed from ' . cbm_unsub_list( $from ), 'hold' => 'bounced or on hold', 'optout' => 'asked not to get email', 'dead' => 'deceased', 'own' => 'your own addresses' ) as $k => $x )
		if ( ! empty( $out[ $k ] ) ) $left[] = array( 'why' => $x, 'n' => count( $out[ $k ] ), 'names' => array_slice( $out[ $k ], 0, 30 ) );
	return array( 'found' => count( $people ), 'people' => array_slice( $people, 0, 2000 ), 'left_out' => $left, 'max' => CBM_MAX_SEP );
}
/** Save the chosen people under a group name (the same groups as "Tag this group"). */
function cbm_aud_r_group( WP_REST_Request $req ) {
	$name = trim( sanitize_text_field( (string) $req['name'] ) ); $to = array();
	foreach ( array_slice( (array) $req['people'], 0, 2000 ) as $p ) {
		$e = strtolower( sanitize_email( (string) ( $p['email'] ?? '' ) ) );
		if ( is_email( $e ) ) $to[] = array( 'email' => $e, 'name' => sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 'cid' => cbm_side_cid( $e ) );
	}
	if ( '' === $name || ! $to ) return new WP_Error( 'cbm', '' === $name ? 'Give the group a name.' : 'Choose at least one person.', array( 'status' => 400 ) );
	cbm_tag_apply( $name, $to );
	return array( 'ok' => true, 'n' => count( $to ), 'tags' => cbm_tag_names() );
}
