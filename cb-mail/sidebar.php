<?php
/**
 * What matters about one person while you read or write to them (mod-sidebar.js shows it in the person panel and in the compose window).
 *   GET  /sidebar?email=[&part=gmail]   from the app's own tables at once; part=gmail asks the connected Gmail accounts (kept 10 minutes)
 *        { email, name, score, sent: {at, subject, go}, reply: {…}, recent: [{at, subject, go}], fus: [reminders], notes: [{key, note, at, by, where}], dates: [{kind, label, date, days}] }
 *   POST /sidebar/note {email, key, note}   change a note (empty = delete it). New ones: /person-note
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/sidebar', array( 'methods' => 'GET', 'callback' => 'cbm_side_r_get', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/sidebar/note', array( 'methods' => 'POST', 'callback' => 'cbm_side_r_note', 'permission_callback' => 'cbm_can' ) );
} );

/** A personal email: chosen as one, or (older emails) to three people at most and without an unsubscribe link. b = batch, SQL. */
function cbm_personal_sql() {
	$t = cbm_t();
	return "( b.mailtype = 'personal' OR ( b.mailtype = '' AND LOCATE( 'unsubscribe', b.body_html ) = 0 AND ( SELECT COUNT(*) FROM {$t['m']} px WHERE px.batch_id = b.id AND px.kind <> 'all' ) <= 3 ) )";
}
function cbm_side_cid( $email ) {
	if ( ! cbm_civi() ) return 0;
	$lp = function_exists( 'cbm_list_person' ) ? cbm_list_person( $email ) : null;
	if ( $lp && empty( $lp['soft'] ) ) return 0; // kept lists never look in CiviCRM
	try {
		$e = \Civi\Api4\Email::get( false )->addSelect( 'contact_id' )->addWhere( 'email', '=', $email )->addWhere( 'contact_id.is_deleted', '=', false )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		return $e ? (int) $e['contact_id'] : 0;
	} catch ( Throwable $x ) { return 0; }
}
function cbm_side_notes( $email, $cid ) {
	return array_map( function ( $n ) { $n['key'] = 'mail' === $n['where'] ? md5( $n['at'] . $n['note'] ) : (string) ( $n['id'] ?? '' ); return $n; }, cbm_person_notes( $email, $cid ) );
}
/** Birthdays and yahrzeits of this person in the next $days days. */
function cbm_side_dates( $email, $cid, $days = 45 ) {
	$out = array(); $tz = wp_timezone(); $today = new DateTime( 'today', $tz ); $dec = function ( $v ) { return html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ); };
	$add = function ( $kind, $label, $date ) use ( &$out, $today, $tz, $days ) {
		if ( ! $date ) return;
		$n = (int) round( ( ( new DateTime( substr( $date, 0, 10 ), $tz ) )->getTimestamp() - $today->getTimestamp() ) / DAY_IN_SECONDS );
		if ( $n >= 0 && $n <= $days ) $out[] = array( 'kind' => $kind, 'label' => $label, 'date' => substr( $date, 0, 10 ), 'days' => $n );
	};
	$birth = function ( $b ) use ( $add, $today ) {
		if ( ! $b || ! preg_match( '/^\d{4}-(\d\d)-(\d\d)/', $b, $m ) ) return;
		foreach ( array( 0, 1 ) as $y ) { $y += (int) $today->format( 'Y' ); $add( 'birthday', 'Birthday', $y . '-' . ( '02-29' === "$m[1]-$m[2]" && ! checkdate( 2, 29, $y ) ? '02-28' : "$m[1]-$m[2]" ) ); }
	};
	if ( ! cbm_civi() ) { $r = cbm_book_get( $email ); if ( $r ) $birth( (string) $r['birth'] ); }
	elseif ( $cid ) {
		try {
			$hb = cbm_civi_field( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday' ); $sel = array( 'birth_date' ); if ( $hb ) $sel[] = 'Hebrew_Birth_Dates.Next_Hebrew_Birthday';
			$c = \Civi\Api4\Contact::get( false )->setSelect( $sel )->addWhere( 'id', '=', $cid )->execute()->first();
			$birth( (string) ( $c['birth_date'] ?? '' ) );
			if ( $hb ) $add( 'hbirthday', 'Hebrew birthday', (string) $c['Hebrew_Birth_Dates.Next_Hebrew_Birthday'] );
			if ( cbm_civi_field( 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit' ) ) foreach ( \Civi\Api4\Relationship::get( false )->addSelect( 'contact_id_a.display_name', 'contact_id_a.Yahrzeit_Dates.Next_Hebrew_Yahrzeit' )
				->addWhere( 'contact_id_b', '=', $cid )->addWhere( 'relationship_type_id:name', '=', 'Yahrzeit_observed_by' )->addWhere( 'is_active', '=', true )->setLimit( 20 )->execute() as $r )
				$add( 'yahrzeit', 'Yahrzeit of ' . $dec( $r['contact_id_a.display_name'] ), (string) $r['contact_id_a.Yahrzeit_Dates.Next_Hebrew_Yahrzeit'] );
		} catch ( Throwable $x ) {}
	}
	usort( $out, function ( $a, $b ) { return $a['days'] - $b['days']; } );
	return $out;
}

function cbm_side_r_get( WP_REST_Request $req ) {
	global $wpdb;
	$email = strtolower( sanitize_email( (string) $req['email'] ) );
	if ( ! is_email( $email ) ) return new WP_Error( 'cbm', 'No address.', array( 'status' => 400 ) );
	if ( 'gmail' === $req['part'] ) return cbm_side_gmail( $email );
	$t = cbm_t(); $z = function ( $d ) { return $d ? str_replace( ' ', 'T', $d ) . 'Z' : null; };
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT b.id, b.subject, m.sent_at, " . cbm_personal_sql() . " p FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id
		WHERE m.email = %s AND m.kind <> 'all' AND m.status = 'sent' AND " . cbm_not_test_sql( 'b' ) . ' ORDER BY m.sent_at DESC LIMIT 60', $email ), ARRAY_A );
	$one = function ( $r ) use ( $z ) { return array( 'at' => $z( $r['sent_at'] ), 'subject' => $r['subject'], 'go' => 'm' . $r['id'], 'personal' => (bool) $r['p'] ); };
	$pers = array_values( array_filter( $rows, function ( $r ) { return (int) $r['p']; } ) );
	$rep = $wpdb->get_row( $wpdb->prepare( 'SELECT r.created_at, r.batch_id, r.acct, r.thread, b.subject FROM ' . cbm_sig_t( 'reply' ) . " r LEFT JOIN {$t['b']} b ON b.id = r.batch_id WHERE r.email = %s ORDER BY r.created_at DESC LIMIT 1", $email ), ARRAY_A );
	$cid = cbm_side_cid( $email );
	$ea  = function_exists( 'cbm_eng_all' ) ? cbm_eng_all() : array();
	return array( 'email' => $email, 'score' => cbm_eng_brief( $ea[ $email ] ?? null ),
		'sent'   => $pers ? $one( $pers[0] ) : null, 'recent' => array_map( $one, array_slice( $rows, 0, 4 ) ),
		'reply'  => $rep ? array( 'at' => $z( $rep['created_at'] ), 'subject' => (string) $rep['subject'], 'go' => $rep['thread'] && $rep['acct'] ? 't/' . $rep['acct'] . '/' . $rep['thread'] : ( $rep['batch_id'] ? 'm' . $rep['batch_id'] : '' ) ) : null,
		'fus'    => function_exists( 'cbm_flw_of' ) ? cbm_flw_of( $email ) : array(), 'notes' => array_slice( cbm_side_notes( $email, $cid ), 0, 10 ), 'dates' => cbm_side_dates( $email, $cid ),
		'gmail'  => (bool) array_filter( cbm_g_accounts(), function ( $a ) { return empty( $a['error'] ); } ) );
}

/** The same from Gmail: newest email from them, newest one written to them by hand, newest conversations. */
function cbm_side_gmail( $email ) {
	global $wpdb;
	$key = 'cbm_side_' . md5( $email ); $c = get_transient( $key );
	if ( is_array( $c ) ) return $c;
	$calls = array(); $by = array(); $err = false; $t = cbm_t();
	foreach ( cbm_g_accounts() as $a => $x ) {
		if ( ! empty( $x['error'] ) ) continue;
		$calls[ 'f|' . $a ] = array( $a, 'GET', 'messages', array( 'q' => 'from:' . $email, 'maxResults' => 4 ), null );
		$calls[ 't|' . $a ] = array( $a, 'GET', 'messages', array( 'q' => 'in:sent (to:' . $email . ' OR cc:' . $email . ')', 'maxResults' => 6 ), null );
	}
	$out = array( 'reply' => null, 'sent' => null, 'recent' => array() );
	if ( ! $calls ) return $out;
	foreach ( cbm_g_par( $calls ) as $k => $r ) {
		if ( is_wp_error( $r ) ) { $err = true; continue; }
		list( $side, $a ) = explode( '|', $k, 2 );
		foreach ( (array) ( $r['messages'] ?? array() ) as $m ) $by[ $side . '|' . $a . '|' . $m['id'] ] = array( $a, 'GET', 'messages/' . rawurlencode( $m['id'] ), array( 'format' => 'metadata', 'metadataHeaders' => array( 'Subject', 'From', 'Auto-Submitted', 'X-Autoreply', 'X-Autorespond', 'Precedence', 'List-Unsubscribe' ) ), null );
	}
	$th = array();
	foreach ( $by ? cbm_g_par( $by ) : array() as $k => $m ) {
		if ( is_wp_error( $m ) ) { $err = true; continue; }
		list( $side, $a, $id ) = explode( '|', $k, 3 );
		$x = array( 'at' => gmdate( 'Y-m-d\TH:i:s\Z', (int) ( ( $m['internalDate'] ?? 0 ) / 1000 ) ), 'subject' => (string) cbm_g_hdr( $m, 'Subject' ), 'go' => 't/' . $a . '/' . ( $m['threadId'] ?? $id ) );
		if ( 'f' === $side ) { if ( ( ! $out['reply'] || $x['at'] > $out['reply']['at'] ) && cbm_flw_real( $m ) ) $out['reply'] = $x; }
		elseif ( ! $out['sent'] || $x['at'] > $out['sent']['at'] ) { // a mailing sent through Gmail is not a personal email
			$mass = cbm_g_hdr( $m, 'List-Unsubscribe' ) || $wpdb->get_var( $wpdb->prepare( "SELECT b.id FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.gid = %s AND NOT " . cbm_personal_sql() . ' LIMIT 1', $id ) );
			if ( ! $mass ) $out['sent'] = $x;
		}
		$s = strtolower( preg_replace( '/^((re|fwd?):\s*)+/i', '', $x['subject'] ) ); // one conversation can be in two of our accounts
		if ( empty( $th[ $s ] ) || $th[ $s ]['at'] < $x['at'] ) $th[ $s ] = $x;
	}
	usort( $th, function ( $a, $b ) { return strcmp( $b['at'], $a['at'] ); } );
	$out['recent'] = array_slice( $th, 0, 4 );
	set_transient( $key, $out, $err ? 60 : 600 );
	return $out;
}

function cbm_side_r_note( WP_REST_Request $req ) {
	$email = strtolower( sanitize_email( (string) $req['email'] ) ); $key = (string) $req['key']; $note = mb_substr( trim( sanitize_textarea_field( (string) $req['note'] ) ), 0, 4000 );
	$cid = cbm_side_cid( $email ); $hit = null;
	foreach ( cbm_side_notes( $email, $cid ) as $n ) if ( '' !== $key && hash_equals( (string) $n['key'], $key ) ) $hit = $n;
	if ( ! $hit ) return new WP_Error( 'cbm', 'That note was changed or removed meanwhile.', array( 'status' => 404 ) );
	if ( 'civi' === $hit['where'] ) { // only notes on this person: checked above
		try {
			if ( '' === $note ) \Civi\Api4\Note::delete( false )->addWhere( 'id', '=', (int) $key )->execute();
			else \Civi\Api4\Note::update( false )->addValue( 'note', $note )->addWhere( 'id', '=', (int) $key )->execute();
		} catch ( Throwable $x ) { return new WP_Error( 'cbm', 'CiviCRM did not save the note: ' . $x->getMessage(), array( 'status' => 500 ) ); }
	} else {
		$o = get_option( 'cbm_notes', array() );
		foreach ( (array) ( $o[ $email ] ?? array() ) as $i => $n ) if ( md5( $n['at'] . $n['note'] ) === $key ) { if ( '' === $note ) unset( $o[ $email ][ $i ] ); else $o[ $email ][ $i ]['note'] = $note; break; }
		$o[ $email ] = array_values( $o[ $email ] ); if ( ! $o[ $email ] ) unset( $o[ $email ] );
		update_option( 'cbm_notes', $o, false );
	}
	return array( 'ok' => true, 'notes' => cbm_side_notes( $email, $cid ) );
}
