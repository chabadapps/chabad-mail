<?php
/**
 * TRACKING TESTS (Settings → Reading → Tracking tests; administrators only).
 *
 * How right is the tracking? Send a test to your own account, do something with it (or nothing), write down what you really did,
 * and compare. Tests are ordinary tracked emails with cbm_batch.mailtype = 'test': left out of every list, number and notification
 * (cbm_not_test_sql() in engine.php). They only go to addresses that were confirmed with a code sent to them.
 *   GET  /lab                                      everything the dialog shows
 *   POST /lab/address { email, do: add|confirm|remove, code, agree }
 *   POST /lab/send    { email, env, from }
 *   POST /lab/record  { id, action, note }         what really happened
 *   POST /lab/delete  { id }
 *   POST /lab/rules   { do: preview|run|undo, run, after }   judge old activity with today's rules, in small steps (track.php)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_lab_t() { global $wpdb; return $wpdb->prefix . 'cbm_lab'; }
add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_lab_t() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
  msg_id bigint(20) unsigned NOT NULL DEFAULT 0,
  env varchar(20) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  action varchar(12) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  result text NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  recorded_at datetime NULL,
  PRIMARY KEY  (id),
  KEY msg_id (msg_id)
) " . $wpdb->get_charset_collate() . ';' );
} );
function cbm_lab_envs() {
	return array( 'gmail_web' => 'Gmail on a computer', 'gmail_android' => 'Gmail app, Android', 'gmail_ios' => 'Gmail app, iPhone', 'apple_iphone' => 'Apple Mail, iPhone', 'apple_ipad' => 'Apple Mail, iPad', 'apple_mac' => 'Apple Mail, Mac',
		'apple_mpp' => 'Apple Mail with Privacy Protection on', 'outlook' => 'Outlook', 'yahoo' => 'Yahoo Mail', 'noimages' => 'Mail app with pictures turned off', 'shared' => 'Shared internet connection', 'scanner' => 'Account behind a security scanner', 'forwarded' => 'Forwarded email', 'other' => 'Something else' );
}
/** What was really done: [ words, opened, clicked, replied ]. */
function cbm_lab_actions() {
	return array( 'none' => array( 'Received it, never opened it', 0, 0, 0 ), 'once' => array( 'Opened it once', 1, 0, 0 ), 'many' => array( 'Opened it several times', 1, 0, 0 ), 'link' => array( 'Opened it and clicked one link', 1, 1, 0 ),
		'links' => array( 'Opened it and clicked several links', 1, 1, 0 ), 'reply' => array( 'Opened it and replied', 1, 0, 1 ), 'noimg' => array( 'Opened it with pictures turned off', 1, 0, 0 ), 'auto' => array( 'Nobody touched it, only automatic checks', 0, 0, 0 ) );
}
function cbm_lab_can() { return cbm_can() && current_user_can( 'manage_options' ); }
add_action( 'rest_api_init', function () {
	foreach ( array( array( '/lab', 'GET', 'cbm_lab_r_get' ), array( '/lab/address', 'POST', 'cbm_lab_r_address' ), array( '/lab/send', 'POST', 'cbm_lab_r_send' ), array( '/lab/record', 'POST', 'cbm_lab_r_record' ), array( '/lab/delete', 'POST', 'cbm_lab_r_delete' ), array( '/lab/rules', 'POST', 'cbm_lab_r_rules' ) ) as $r )
		register_rest_route( 'cbmail/v1', $r[0], array( 'methods' => $r[1], 'callback' => $r[2], 'permission_callback' => 'cbm_lab_can' ) );
} );
function cbm_lab_err( $m, $s = 400 ) { return new WP_Error( 'cbm', $m, array( 'status' => $s ) ); }

/** Where the test links go. */
function cbm_lab_page( $n ) {
	header( 'Content-Type: text/html; charset=utf-8' ); header( 'X-Robots-Tag: noindex, nofollow' ); header( 'Cache-Control: no-store' );
	echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tracking test</title></head><body style="margin:0;background:#f6f8fc;color:#222;font:17px/1.5 Arial,Helvetica,sans-serif"><div style="max-width:420px;margin:15vh auto;background:#fff;border-radius:16px;padding:28px;text-align:center"><b>Test link ' . (int) $n . ' opened</b><p>You can close this page. Then write down what you did in Settings → Tracking tests.</p></div></body></html>';
}

/* ---------- addresses that may get tests ---------- */
function cbm_lab_addresses() { return array_filter( (array) get_option( 'cbm_lab_addr', array() ), 'is_array' ); }
function cbm_lab_from( $want ) {
	$L = cbm_from_list(); foreach ( $L as $f ) if ( cbm_email_of( $f ) === cbm_email_of( $want ) ) return $f;
	return $L ? $L[0] : '';
}
/** One email to a test account. → true or the error; $ids gets the Gmail ids. */
function cbm_lab_mail( $from, $email, $subject, $html, $mid = '', &$ids = array() ) {
	$fe = cbm_email_of( $from ); $err = null;
	$doc = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0"><div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222222">' . $html . '</div></body></html>';
	$p = array( 'from' => $from, 'subject' => $subject, 'html' => $doc, 'text' => cbm_text( $html ), 'attachments' => array(), 'toName' => '', 'toEmail' => '<' . $email . '>', 'cbm_extra' => array() );
	if ( '' !== $mid ) $p['cbm_mid'] = '<' . $mid . '>';
	if ( function_exists( 'cbm_g_has' ) && cbm_g_has( $fe ) ) {
		if ( '' !== $mid ) $p['cbm_extra']['Message-ID'] = $p['cbm_mid'];
		$r = cbm_g_send( $fe, $p, '' );
		if ( is_wp_error( $r ) ) return $r->get_error_message();
		$ids = array( 'gid' => (string) ( $r['id'] ?? '' ), 'gthread' => (string) ( $r['threadId'] ?? '' ) );
		return true;
	}
	return cbm_mail_one( $email, '<' . $email . '>', '', $p, $err ) ? true : ( $err ? $err : 'The mail server did not accept it.' );
}
function cbm_lab_r_address( WP_REST_Request $req ) {
	$do = (string) $req['do']; $e = strtolower( sanitize_email( (string) $req['email'] ) ); $L = cbm_lab_addresses();
	if ( ! is_email( $e ) ) return cbm_lab_err( 'That email address is not valid.' );
	if ( 'remove' === $do ) { unset( $L[ $e ] ); update_option( 'cbm_lab_addr', $L, false ); return cbm_lab_r_get(); }
	if ( 'confirm' === $do ) {
		$a = $L[ $e ] ?? null;
		if ( ! $a || ! empty( $a['ok'] ) ) return cbm_lab_err( 'Add the address first.' );
		if ( $a['at'] < time() - HOUR_IN_SECONDS || $a['tries'] >= 5 ) return cbm_lab_err( 'That code no longer works. Send a new one.' );
		$L[ $e ]['tries']++;
		$good = hash_equals( $a['code'], hash_hmac( 'sha256', preg_replace( '/\D/', '', (string) $req['code'] ) . $e, wp_salt( 'auth' ) ) );
		if ( $good ) $L[ $e ] = array( 'ok' => 1, 'at' => time(), 'by' => get_current_user_id() );
		update_option( 'cbm_lab_addr', $L, false );
		return $good ? cbm_lab_r_get() : cbm_lab_err( 'That is not the code in the email.' );
	}
	if ( empty( $req['agree'] ) ) return cbm_lab_err( 'Please confirm that this is your own account, or that its owner agreed.' );
	if ( ! empty( $L[ $e ]['ok'] ) ) return cbm_lab_r_get();
	if ( ! isset( $L[ $e ] ) && count( $L ) >= 30 ) return cbm_lab_err( 'Up to 30 test accounts. Remove one first.' );
	if ( isset( $L[ $e ] ) && $L[ $e ]['at'] > time() - 60 ) return cbm_lab_err( 'A code was just sent. Wait a minute before asking for another.', 429 );
	$from = cbm_lab_from( (string) $req['from'] ); if ( ! $from ) return cbm_lab_err( 'There is no From address to send with yet.' );
	$code = (string) random_int( 100000, 999999 );
	$r = cbm_lab_mail( $from, $e, 'Your code for Chabad Mail tracking tests: ' . $code, '<p>Someone at ' . esc_html( get_option( 'blogname' ) ) . ' wants to use this address for email tracking tests.</p><p>The code is <b style="font-size:20px">' . $code . '</b></p><p>If you did not expect this, you can ignore it. Without the code no tests are sent here.</p>' );
	if ( true !== $r ) return cbm_lab_err( 'The code was not sent: ' . $r, 502 );
	$L[ $e ] = array( 'ok' => 0, 'at' => time(), 'tries' => 0, 'code' => hash_hmac( 'sha256', $code . $e, wp_salt( 'auth' ) ) );
	update_option( 'cbm_lab_addr', $L, false );
	return cbm_lab_r_get();
}

/* ---------- a test ---------- */
function cbm_lab_r_send( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $e = strtolower( sanitize_email( (string) $req['email'] ) ); $env = (string) $req['env']; $E = cbm_lab_envs();
	if ( ! isset( $E[ $env ] ) ) return cbm_lab_err( 'Choose where the email will be read.' );
	if ( empty( cbm_lab_addresses()[ $e ]['ok'] ) ) return cbm_lab_err( 'Tests only go to confirmed test accounts.' );
	$from = cbm_lab_from( (string) $req['from'] ); if ( ! $from ) return cbm_lab_err( 'There is no From address to send with yet.' );
	if ( function_exists( 'cbm_suppressed' ) && ( $why = cbm_suppressed( $e, $from ) ) ) return cbm_lab_err( 'This address is on the do-not-send list (' . $why . ').' );
	$no   = 1 + (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . cbm_lab_t() );
	$subj = 'Tracking test ' . $no . ': ' . $E[ $env ];
	$html = '<p>This is a tracking test from Chabad Mail (' . esc_html( $E[ $env ] ) . ').</p><p>Do what you planned to test: leave it unopened, open it, click, or reply. Then write down what you really did in Settings → Tracking tests.</p><ul>';
	for ( $i = 1; $i <= 3; $i++ ) $html .= '<li><a href="' . esc_url( home_url( '/m/t/' . $i ) ) . '">Test link ' . $i . '</a></li>';
	$html .= '</ul>';
	$base = cbm_track_base( $from ); list( $clean, $tpl, $links ) = cbm_wrap_links( $html, $base );
	$now  = gmdate( 'Y-m-d H:i:s' ); $token = wp_generate_password( 20, false ); $gm = function_exists( 'cbm_g_has' ) && cbm_g_has( cbm_email_of( $from ) );
	$mid  = 'cbm-' . $token . '@' . preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) );
	$wpdb->insert( $t['b'], array( 'sent_by' => get_current_user_id(), 'from_header' => $from, 'subject' => $subj, 'body_html' => $clean, 'links' => wp_json_encode( $links ), 'attachments' => '[]', 'via' => $gm ? 'gmail' : 'smtp2go', 'mailtype' => 'test', 'state' => 'done', 'created_at' => $now ) );
	$bid = (int) $wpdb->insert_id; if ( ! $bid ) return cbm_lab_err( 'The test could not be saved.', 500 );
	$wpdb->insert( $t['m'], array( 'batch_id' => $bid, 'token' => $token, 'email' => $e, 'status' => 'sending', 'mid' => $mid, 'sent_at' => $now, 'queued_at' => $now, 'submitted_at' => $now ) );
	$m = (int) $wpdb->insert_id;
	$body = str_replace( '%%CBM_TOKEN%%', $token, $tpl ) . '<img src="' . esc_url( $base . 'o/' . $token ) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">';
	$ids  = array(); $r = cbm_lab_mail( $from, $e, $subj, $body, $mid, $ids );
	if ( true !== $r ) {
		foreach ( array( 'm' => $m, 'b' => $bid ) as $k => $id ) $wpdb->delete( $t[ $k ], array( 'id' => $id ) );
		return cbm_lab_err( 'The test was not sent: ' . $r, 502 );
	}
	$wpdb->update( $t['m'], array( 'status' => 'sent', 'accepted_at' => gmdate( 'Y-m-d H:i:s' ) ) + $ids, array( 'id' => $m ) );
	if ( ! empty( $ids['gthread'] ) ) $wpdb->update( $t['b'], array( 'gmail_thread' => $ids['gthread'] ), array( 'id' => $bid ) );
	$wpdb->insert( cbm_lab_t(), array( 'batch_id' => $bid, 'msg_id' => $m, 'env' => $env, 'email' => $e, 'created_by' => get_current_user_id(), 'created_at' => $now ) );
	return cbm_lab_r_get();
}
function cbm_lab_r_record( WP_REST_Request $req ) {
	global $wpdb;
	$a = (string) $req['action']; if ( '' !== $a && ! isset( cbm_lab_actions()[ $a ] ) ) return cbm_lab_err( 'Choose what you did.' );
	$wpdb->update( cbm_lab_t(), array( 'action' => $a, 'note' => mb_substr( sanitize_text_field( (string) $req['note'] ), 0, 255 ), 'recorded_at' => '' === $a ? null : gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $req['id'] ) );
	return cbm_lab_r_get();
}
function cbm_lab_r_delete( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $x = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_lab_t() . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A );
	if ( ! $x ) return cbm_lab_err( 'That test is gone.', 404 );
	if ( 'test' === $wpdb->get_var( $wpdb->prepare( "SELECT mailtype FROM {$t['b']} WHERE id = %d", $x['batch_id'] ) ) ) { // only ever the test's own email
		$wpdb->delete( $t['e'], array( 'msg_id' => (int) $x['msg_id'] ) ); $wpdb->delete( $t['m'], array( 'batch_id' => (int) $x['batch_id'] ) ); $wpdb->delete( $t['b'], array( 'id' => (int) $x['batch_id'] ) );
	}
	$wpdb->delete( cbm_lab_t(), array( 'id' => (int) $x['id'] ) );
	return cbm_lab_r_get();
}

/* ---------- comparing ---------- */
/** What the engine saw of one test: open / click = human | unsure | none; notify = would the phone have been told; ev / un = events, uncertain ones. */
function cbm_lab_seen( $evs ) {
	$s = array( 'open' => 'none', 'click' => 'none', 'notify' => 0, 'ev' => count( $evs ), 'un' => 0 );
	foreach ( $evs as $e ) {
		$c = cbm_class_of( $e ); $v = cbm_verdict_of( $c );
		if ( 'unsure' === $v ) $s['un']++;
		if ( 'auto' !== $v && 'human' !== $s[ $e['type'] ] ) $s[ $e['type'] ] = $v;
		if ( in_array( $c, array( 'human', 'confirmed', 'proxy' ), true ) ) $s['notify'] = 1;
	}
	return $s;
}
/** Rates over recorded tests. $R = list of [ action, seen ]. Each test is asked twice: was it opened, was a link clicked? */
function cbm_lab_rates( $R ) {
	$A = cbm_lab_actions(); $z = array( 'tp' => 0, 'fp' => 0, 'fn' => 0, 'tn' => 0, 'u1' => 0, 'u0' => 0 );
	$c = array( 'open' => $z, 'click' => $z ); $nok = 0; $ev = 0; $un = 0;
	foreach ( $R as $r ) {
		list( , $op, $cl, $re ) = $A[ $r[0] ]; $s = $r[1];
		foreach ( array( 'open' => $op, 'click' => $cl ) as $k => $true ) $c[ $k ][ 'human' === $s[ $k ] ? ( $true ? 'tp' : 'fp' ) : ( 'unsure' === $s[ $k ] ? ( $true ? 'u1' : 'u0' ) : ( $true ? 'fn' : 'tn' ) ) ]++;
		if ( (bool) $s['notify'] === (bool) ( $op || $cl || $re ) ) $nok++;
		$ev += $s['ev']; $un += $s['un'];
	}
	$pc = function ( $a, $b ) { return $b ? (int) round( 100 * $a / $b ) : null; };
	$rate = function ( $x ) use ( $pc ) {
		$p = $x['tp'] + $x['fn'] + $x['u1']; $n = $x['fp'] + $x['tn'] + $x['u0'];
		return array( 'n' => $p + $n, 'yes' => $p, 'no' => $n, 'tpr' => $pc( $x['tp'], $p ), 'fnr' => $pc( $x['fn'], $p ), 'fpr' => $pc( $x['fp'], $n ), 'acc' => $pc( $x['tp'] + $x['tn'], $p + $n ), 'unsure' => $pc( $x['u1'] + $x['u0'], $p + $n ) );
	};
	return array( 'n' => count( $R ), 'open' => $rate( $c['open'] ), 'click' => $rate( $c['click'] ), 'notify' => $pc( $nok, count( $R ) ), 'events' => $ev, 'ev_unsure' => $pc( $un, $ev ) );
}
function cbm_lab_r_get() {
	global $wpdb;
	$t = cbm_t(); $now = cbm_engine_ver();
	$rows = $wpdb->get_results( 'SELECT l.*, m.first_reply FROM ' . cbm_lab_t() . " l LEFT JOIN {$t['m']} m ON m.id = l.msg_id ORDER BY l.id DESC LIMIT 300", ARRAY_A );
	$evs = array(); $ids = array_filter( array_map( 'intval', array_column( $rows, 'msg_id' ) ) );
	if ( $ids ) foreach ( $wpdb->get_results( "SELECT msg_id, type, class, verdict, reason, client, engine, final, created_at FROM {$t['e']} WHERE type IN ('open','click') AND msg_id IN (" . implode( ',', $ids ) . ') ORDER BY id', ARRAY_A ) as $e ) $evs[ (int) $e['msg_id'] ][] = $e;
	$tests = array(); $by = array();
	foreach ( $rows as $r ) {
		$L = $evs[ (int) $r['msg_id'] ] ?? array(); $wait = (bool) array_filter( $L, function ( $e ) { return ! (int) $e['final']; } );
		$seen = cbm_lab_seen( $L ); $eng = $L ? max( array_column( $L, 'engine' ) ) : $now;
		if ( '' !== $r['action'] ) {
			$res = (array) json_decode( (string) $r['result'], true );
			if ( ! $wait && ( $res[ $eng ] ?? null ) !== $seen ) { $res[ $eng ] = $seen; $wpdb->update( cbm_lab_t(), array( 'result' => wp_json_encode( $res ) ), array( 'id' => (int) $r['id'] ) ); } // each version's result stays, to compare
			foreach ( $res as $v => $s ) $by[ $v ][] = array( $r['action'], $s, $r['env'] );
		}
		$tests[] = array( 'id' => (int) $r['id'], 'env' => $r['env'], 'email' => $r['email'], 'action' => $r['action'], 'note' => $r['note'], 'at' => $r['created_at'] . 'Z', 'seen' => $seen, 'reply' => ! empty( $r['first_reply'] ), 'wait' => $wait,
			'events' => array_map( function ( $e ) { $c = cbm_class_of( $e ); $w = cbm_class_words( $c, $e['type'], $e['client'] ); return array( 'type' => $e['type'], 'cls' => $c, 'label' => $w[0], 'reason' => $e['reason'], 'at' => $e['created_at'] . 'Z', 'final' => (int) $e['final'] ); }, array_slice( $L, 0, 30 ) ) );
	}
	krsort( $by ); $stats = array();
	foreach ( $by as $v => $R ) {
		$envs = array(); foreach ( $R as $x ) $envs[ $x[2] ][] = $x;
		$stats[] = array( 'engine' => (string) $v, 'now' => (string) $v === $now, 'all' => cbm_lab_rates( $R ), 'envs' => array_map( 'cbm_lab_rates', $envs ) );
	}
	$addr = array(); foreach ( cbm_lab_addresses() as $e => $a ) $addr[] = array( 'email' => $e, 'ok' => ! empty( $a['ok'] ) );
	$old = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['e']} WHERE type IN ('open','click') AND engine <> %s", $now ) );
	return array( 'engine' => $now, 'verify' => cbm_track_set()['verify'], 'envs' => cbm_lab_envs(), 'actions' => array_map( function ( $a ) { return $a[0]; }, cbm_lab_actions() ), 'addresses' => $addr, 'tests' => $tests, 'stats' => $stats, 'old' => $old, 'runs' => array_reverse( array_values( (array) get_option( 'cbm_engine_runs', array() ) ) ) );
}

/* ---------- today's rules on old activity ---------- */
function cbm_lab_r_rules( WP_REST_Request $req ) {
	$do = (string) $req['do'];
	if ( 'preview' === $do ) return cbm_rejudge_step( (int) $req['after'] );
	if ( ! cbm_lock( 'rejudge', 10 ) ) return cbm_lab_err( 'Another step is still running. Try again in a moment.', 409 ); // two windows never write at once
	$r = cbm_lab_rules_write( $do, (int) $req['run'] );
	cbm_unlock( 'rejudge' );
	return $r;
}
function cbm_lab_rules_write( $do, $id ) {
	global $wpdb;
	wp_cache_delete( 'cbm_engine_runs', 'options' );
	$runs = (array) get_option( 'cbm_engine_runs', array() ); $J = $wpdb->prefix . 'cbm_rejudge';
	if ( 'run' === $do ) {
		if ( ! $id ) {
			foreach ( $runs as $r ) if ( in_array( $r['state'], array( 'running', 'undoing' ), true ) ) return cbm_lab_err( 'Finish or undo the last run first.', 409 );
			$id = 1 + max( array_merge( array( 0 ), array_map( 'intval', array_column( $runs, 'id' ) ) ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM $J WHERE run < %d", $id ) ); // only the newest run can be undone
			foreach ( $runs as $k => $r ) $runs[ $k ]['undo'] = 0;
			$runs[ $id ] = array( 'id' => $id, 'at' => time(), 'by' => get_current_user_id(), 'engine' => cbm_engine_ver(), 'state' => 'running', 'after' => 0, 'undo' => 1, 'sum' => array() );
		}
		if ( ! isset( $runs[ $id ] ) || 'running' !== $runs[ $id ]['state'] ) return cbm_lab_err( 'That run is already finished.', 409 );
		$s = cbm_rejudge_step( (int) $runs[ $id ]['after'], $id ); if ( is_wp_error( $s ) ) return $s;
		$sum = $runs[ $id ]['sum'];
		foreach ( array( 'events', 'changed' ) as $k ) $sum[ $k ] = ( $sum[ $k ] ?? 0 ) + $s[ $k ];
		foreach ( array( 'move', 'people' ) as $g ) foreach ( $s[ $g ] as $k => $n ) $sum[ $g ][ $k ] = ( $sum[ $g ][ $k ] ?? 0 ) + $n;
		$runs[ $id ]['sum'] = $sum; $runs[ $id ]['after'] = $s['after'];
		if ( $s['done'] ) { $runs[ $id ]['state'] = 'done'; cbm_scores_refresh(); }
		update_option( 'cbm_engine_runs', array_slice( $runs, -8, null, true ), false );
		return array( 'run' => $id ) + $s;
	}
	if ( 'undo' === $do ) {
		if ( empty( $runs[ $id ]['undo'] ) ) return cbm_lab_err( 'Only the newest run can be undone.', 409 );
		$runs[ $id ]['state'] = 'undoing'; $s = cbm_rejudge_undo_step( $id );
		if ( $s['done'] ) { $runs[ $id ]['state'] = 'undone'; $runs[ $id ]['undo'] = 0; cbm_scores_refresh(); }
		update_option( 'cbm_engine_runs', $runs, false );
		return $s;
	}
	return cbm_lab_err( 'Unknown step.' );
}
