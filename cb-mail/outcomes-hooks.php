<?php
/**
 * Confirmed outcomes from your own code:
 *   do_action( 'cbm_conversion', array( 'id' => 'reg-1042', 'type' => 'registration', 'email' => 'person@example.org' ) );   on this website
 *   POST /wp-json/cbmail/v1/conversions                                                                                  from anywhere
 * The address needs the key (Authorization: Bearer, or X-CBM-Key) or a signature made with it. All fields: docs/OUTCOMES.md.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_outcome_providers', function ( $p ) {
	$p['hook'] = array( 'WordPress hook', ! defined( 'CBM_STANDALONE' ), 'do_action( \'cbm_conversion\', … ) in your own code' );
	$p['api']  = array( 'Webhook / API', '' !== (string) get_option( 'cbm_oc_key', '' ), 'Any other system, with a key' );
	return $p;
} );
/** Our field names → cbm_outcome_record(). */
function cbm_oc_from( $d, $src ) {
	$s = sanitize_key( $d['source'] ?? '' );
	return array( 'source' => substr( '' !== $s ? $src . '-' . $s : $src, 0, 40 ), 'ext_id' => (string) ( $d['id'] ?? '' ), 'type' => (string) ( $d['type'] ?? '' ), 'event' => is_scalar( $d['event'] ?? '' ) ? (string) ( $d['event'] ?? '' ) : '', 'label' => (string) ( $d['label'] ?? '' ),
		'email' => (string) ( $d['email'] ?? '' ), 'cbo' => (string) ( $d['cbo'] ?? '' ), 'amount' => $d['amount'] ?? null, 'currency' => (string) ( $d['currency'] ?? 'USD' ), 'txn' => (string) ( $d['transaction'] ?? '' ), 'at' => ! empty( $d['time'] ) ? ( is_numeric( $d['time'] ) ? (int) $d['time'] : (int) strtotime( (string) $d['time'] ) ) : 0 );
}
add_action( 'cbm_conversion', function ( $d ) {
	if ( ! is_array( $d ) || ! cbm_oc_on( 'hook' ) ) return;
	$a = cbm_oc_from( $d, 'hook' ); $st = sanitize_key( $d['status'] ?? 'confirmed' );
	if ( 'confirmed' !== $st ) { cbm_outcome_status( $a['source'], $a['ext_id'], $st ); return; }
	if ( '' === $a['cbo'] ) $a['cbo'] = cbm_cbo_now();
	$r = cbm_outcome_record( $a );
	if ( empty( $r['ok'] ) ) error_log( 'Chabad Mail outcomes (cbm_conversion): ' . $r['why'] );
} );

function cbm_oc_key() { $s = (string) get_option( 'cbm_oc_key', '' ); return '' !== $s ? (string) cbm_g_dec( $s ) : ''; }
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/conversions', array( 'methods' => 'POST', 'callback' => 'cbm_oc_r_api', 'permission_callback' => 'cbm_oc_api_ok' ) );
} );
function cbm_oc_api_ok( $req ) {
	$k = cbm_oc_key();
	if ( '' === $k || ! cbm_oc_on( 'api' ) ) return new WP_Error( 'cbm', 'Not turned on.', array( 'status' => 403 ) );
	$ip = 'cbm_ocf_' . md5( (string) cbm_req_ip() ); $n = (int) get_transient( $ip );
	if ( $n >= 30 ) return new WP_Error( 'cbm', 'Too many tries with a wrong key. Wait ten minutes.', array( 'status' => 429 ) );
	$sig = (string) $req->get_header( 'x_cbm_signature' );
	if ( '' !== $sig ) $ok = cbm_oc_sig_ok( $sig, (string) $req->get_body(), $k );
	else { $given = (string) $req->get_header( 'x_cbm_key' ); if ( '' === $given && preg_match( '/^Bearer\s+(\S+)$/i', (string) $req->get_header( 'authorization' ), $m ) ) $given = $m[1]; $ok = '' !== $given && hash_equals( $k, $given ); }
	if ( $ok ) return true;
	set_transient( $ip, $n + 1, 10 * MINUTE_IN_SECONDS );
	return new WP_Error( 'cbm', 'Wrong or missing key.', array( 'status' => 401 ) );
}
function cbm_oc_r_api( WP_REST_Request $req ) {
	$d = $req->get_json_params(); if ( ! is_array( $d ) ) $d = $req->get_body_params();
	$bad = function ( $m ) { return new WP_Error( 'cbm', $m, array( 'status' => 400 ) ); };
	if ( ! empty( $d['test'] ) ) return array( 'ok' => true, 'test' => true );
	if ( '' === (string) ( $d['id'] ?? '' ) ) $d['id'] = (string) $req->get_header( 'idempotency_key' );
	if ( ! is_scalar( $d['id'] ) || '' === (string) $d['id'] ) return $bad( 'Send “id”: your own number for this registration, donation… (or an Idempotency-Key header).' );
	$a = cbm_oc_from( $d, 'api' ); $st = sanitize_key( $d['status'] ?? 'confirmed' );
	if ( ! in_array( $st, array( 'confirmed', 'refunded', 'cancelled' ), true ) ) return $bad( 'status can be confirmed, refunded or cancelled.' );
	if ( 'confirmed' !== $st ) return array( 'ok' => true, 'changed' => cbm_outcome_status( $a['source'], $a['ext_id'], $st ) );
	if ( null !== $a['amount'] && ( ! is_numeric( $a['amount'] ) || $a['amount'] < 0 ) ) return $bad( 'amount must be a number, like 180 or 18.50.' );
	if ( '' === $a['cbo'] && ! is_email( $a['email'] ) ) return $bad( 'Send “cbo” (the id from the link) or “email”.' );
	$r = cbm_outcome_record( $a );
	return empty( $r['ok'] ) ? $bad( $r['why'] ) : $r;
}
