<?php
/**
 * Confirmed outcomes from Stripe: POST /wp-json/cbmail/v1/conversions/stripe, checked with the endpoint's signing secret.
 * The id comes back as metadata.cbo or as client_reference_id (payment links). Test-mode events are answered but never stored.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_oc_stripe_secret() { $s = (string) get_option( 'cbm_oc_stripe', '' ); return '' !== $s ? (string) cbm_g_dec( $s ) : ''; }
add_filter( 'cbm_outcome_providers', function ( $p ) { $p['stripe'] = array( 'Stripe', '' !== (string) get_option( 'cbm_oc_stripe', '' ), 'Payments, through a Stripe webhook' ); return $p; } );
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/conversions/stripe', array( 'methods' => 'POST', 'callback' => 'cbm_oc_r_stripe', 'permission_callback' => '__return_true' ) ); // the signature is the permission
} );
function cbm_oc_sig_ok( $header, $body, $secret, $prefix = 'v1' ) {
	$t = 0; $ok = false; $sig = array();
	foreach ( explode( ',', (string) $header ) as $p ) { $p = explode( '=', trim( $p ), 2 ); if ( 2 !== count( $p ) ) continue; if ( 't' === $p[0] ) $t = (int) $p[1]; elseif ( $prefix === $p[0] ) $sig[] = $p[1]; }
	if ( '' === $secret || abs( time() - $t ) > 300 ) return false;
	$want = hash_hmac( 'sha256', $t . '.' . $body, $secret );
	foreach ( $sig as $s ) if ( hash_equals( $want, $s ) ) $ok = true;
	return $ok;
}
function cbm_oc_stripe_amount( $n, $cur ) { return in_array( strtoupper( (string) $cur ), array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ), true ) ? (float) $n : $n / 100; }
function cbm_oc_r_stripe( WP_REST_Request $req ) {
	$body = (string) $req->get_body();
	if ( ! cbm_oc_on( 'stripe' ) || ! cbm_oc_sig_ok( $req->get_header( 'stripe_signature' ), $body, cbm_oc_stripe_secret() ) ) return new WP_Error( 'cbm', 'Signature check failed.', array( 'status' => 400 ) );
	$e = (array) json_decode( $body, true ); $o = (array) ( $e['data']['object'] ?? array() ); $type = (string) ( $e['type'] ?? '' );
	update_option( 'cbm_oc_stripe_seen', array( 't' => time(), 'type' => substr( sanitize_text_field( $type ), 0, 60 ), 'live' => ! empty( $e['livemode'] ) ), false );
	if ( empty( $e['livemode'] ) && ! apply_filters( 'cbm_oc_stripe_test', false ) ) return array( 'ok' => true, 'recorded' => false, 'why' => 'Test mode: the connection works, nothing was stored.' );
	$md = (array) ( $o['metadata'] ?? array() ); $id = function ( $v ) { return is_array( $v ) ? (string) ( $v['id'] ?? '' ) : (string) $v; };
	$cbo = (string) ( $md['cbo'] ?? ( $o['client_reference_id'] ?? '' ) ); $cur = (string) ( $o['currency'] ?? 'usd' );
	$base = array( 'source' => 'stripe', 'cbo' => $cbo, 'currency' => $cur, 'at' => (int) ( $o['created'] ?? 0 ), 'type' => ! empty( $md['cbm_type'] ) ? $md['cbm_type'] : cbm_oc_opts()['stripe_type'], 'event' => $md['cbm_event'] ?? '' );
	if ( in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
		if ( 'paid' !== ( $o['payment_status'] ?? '' ) ) return array( 'ok' => true, 'recorded' => false, 'why' => 'Not paid yet.' );
		$pi = $id( $o['payment_intent'] ?? '' ); $ext = $pi ? $pi : ( $id( $o['invoice'] ?? '' ) ?: $id( $o['id'] ?? '' ) );
		return cbm_outcome_record( $base + array( 'ext_id' => $ext, 'txn' => $ext, 'email' => $o['customer_details']['email'] ?? ( $o['customer_email'] ?? '' ), 'amount' => cbm_oc_stripe_amount( $o['amount_total'] ?? 0, $cur ) ) );
	}
	if ( 'payment_intent.succeeded' === $type ) {
		if ( empty( $md['cbo'] ) ) return array( 'ok' => true, 'recorded' => false, 'why' => 'No id on this payment.' ); // checkout payments are counted from their session; other plugins report their own
		return cbm_outcome_record( $base + array( 'ext_id' => $id( $o['id'] ?? '' ), 'txn' => $id( $o['id'] ?? '' ), 'email' => (string) ( $o['receipt_email'] ?? '' ), 'amount' => cbm_oc_stripe_amount( $o['amount_received'] ?? ( $o['amount'] ?? 0 ), $cur ) ) );
	}
	if ( 'charge.refunded' === $type ) {
		$left = cbm_oc_stripe_amount( (int) ( $o['amount'] ?? 0 ) - (int) ( $o['amount_refunded'] ?? 0 ), $cur ); $done = false;
		foreach ( array_filter( array( $id( $o['payment_intent'] ?? '' ), $id( $o['invoice'] ?? '' ) ) ) as $x ) $done = cbm_outcome_status( 'stripe', $x, $left > 0 ? 'confirmed' : 'refunded', $left > 0 ? $left : null ) || $done;
		return array( 'ok' => true, 'changed' => $done );
	}
	return array( 'ok' => true, 'recorded' => false, 'why' => 'This kind of event is not used.' );
}
