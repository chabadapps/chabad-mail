<?php
/**
 * Confirmed outcomes from Gravity Forms: only the forms the administrator listed as an event (Settings → Chabad Mail → Outcomes).
 * A form that takes a payment counts when the payment is complete, not when the form is sent.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_outcome_providers', function ( $p ) { $p['gf'] = array( 'Gravity Forms', class_exists( 'GFForms' ), 'The forms you list under “Your own events”' ); return $p; } );

add_action( 'gform_after_submission', function ( $entry, $form ) { cbm_attr_keep( 'gf', (int) $entry['id'] ); cbm_oc_gf( $entry, $form ); }, 50, 2 );
add_action( 'gform_post_payment_completed', function ( $entry ) { cbm_oc_gf( $entry, null, true ); }, 50 );
add_action( 'gform_post_subscription_started', function ( $entry ) { cbm_oc_gf( $entry, null, true ); }, 50 );
add_action( 'gform_post_payment_refunded', function ( $entry ) { cbm_outcome_status( 'gf', (int) $entry['id'], 'refunded' ); }, 50 );
add_action( 'gform_update_status', function ( $id, $new ) { if ( in_array( $new, array( 'spam', 'trash' ), true ) ) cbm_outcome_status( 'gf', (int) $id, 'cancelled' ); }, 50, 2 );

function cbm_oc_gf( $entry, $form = null, $paid = false ) {
	if ( ! cbm_oc_on( 'gf' ) || ! ( $ev = cbm_oc_event( 'gf', (int) ( $entry['form_id'] ?? 0 ) ) ) || 'spam' === ( $entry['status'] ?? '' ) ) return;
	try {
		if ( class_exists( 'GFAPI' ) ) { $f = GFAPI::get_entry( (int) $entry['id'] ); if ( ! is_wp_error( $f ) ) $entry = $f; if ( ! $form ) $form = GFAPI::get_form( (int) $entry['form_id'] ); }
		$st = strtolower( (string) ( $entry['payment_status'] ?? '' ) ); $paid = $paid || in_array( $st, array( 'paid', 'active', 'approved' ), true );
		if ( ! $paid && ( '' !== $st || 'donation' === $ev['cat'] || apply_filters( 'cbm_oc_gf_owes', cbm_oc_gf_total( $entry, $form ) > 0, $entry, $form ) ) ) return;
		$email = '';
		foreach ( (array) ( $form['fields'] ?? array() ) as $f ) { $f = (object) $f; if ( 'email' === ( $f->type ?? '' ) && is_email( $entry[ (string) $f->id ] ?? '' ) ) { $email = $entry[ (string) $f->id ]; break; } }
		list( $code, $at ) = cbm_attr_get( 'gf', (int) $entry['id'] );
		$a = array( 'source' => 'gf', 'ext_id' => (int) $entry['id'], 'event' => $ev, 'email' => $email, 'cbo' => $code, 'at' => $at, 'txn' => (string) ( $entry['transaction_id'] ?? '' ) );
		if ( $paid && (float) ( $entry['payment_amount'] ?? 0 ) > 0 ) $a += array( 'amount' => $entry['payment_amount'], 'currency' => $entry['currency'] ?? 'USD' );
		cbm_outcome_record( $a );
	} catch ( Throwable $e ) { error_log( 'Chabad Mail outcomes (Gravity Forms): ' . $e->getMessage() ); }
}
/** What this entry has to pay: 0 when the form has no payment feed (then a total is only for information). */
function cbm_oc_gf_total( $entry, $form ) {
	$pay = false; $fs = class_exists( 'GFAPI' ) ? GFAPI::get_feeds( null, (int) $entry['form_id'] ) : array();
	if ( is_array( $fs ) ) foreach ( $fs as $f ) if ( ! empty( $f['meta']['transactionType'] ) ) $pay = true;
	return $pay && class_exists( 'GFCommon' ) && is_callable( array( 'GFCommon', 'get_order_total' ) ) && $form ? (float) GFCommon::get_order_total( $form, $entry ) : 0;
}
