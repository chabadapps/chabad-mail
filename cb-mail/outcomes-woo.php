<?php
/** Confirmed outcomes from WooCommerce: an order counts when it is paid (never subscription renewals). */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_outcome_providers', function ( $p ) { $p['woo'] = array( 'WooCommerce', class_exists( 'WooCommerce' ), 'Orders, when they are paid' ); return $p; } );

add_action( 'woocommerce_new_order', function ( $id ) { cbm_attr_keep( 'woo', (int) $id ); }, 20 ); // both the classic and the block checkout
add_action( 'woocommerce_checkout_order_processed', function ( $id ) { cbm_attr_keep( 'woo', (int) $id ); }, 20 );
add_action( 'woocommerce_store_api_checkout_order_processed', function ( $o ) { if ( is_object( $o ) ) cbm_attr_keep( 'woo', (int) $o->get_id() ); }, 20 );
add_action( 'woocommerce_payment_complete', 'cbm_oc_woo', 50 );
add_action( 'woocommerce_order_status_processing', 'cbm_oc_woo', 50 );
add_action( 'woocommerce_order_status_completed', 'cbm_oc_woo', 50 );
add_action( 'woocommerce_order_status_refunded', function ( $id ) { cbm_outcome_status( 'woo', (int) $id, 'refunded' ); }, 50 );
add_action( 'woocommerce_order_status_cancelled', function ( $id ) { cbm_outcome_status( 'woo', (int) $id, 'cancelled' ); }, 50 );
add_action( 'woocommerce_order_refunded', function ( $id ) { // part of it
	$o = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
	if ( $o && ( $left = (float) $o->get_total() - (float) $o->get_total_refunded() ) > 0 ) cbm_outcome_status( 'woo', (int) $id, 'confirmed', $left );
}, 50 );

function cbm_oc_woo( $id ) {
	if ( ! cbm_oc_on( 'woo' ) || ! function_exists( 'wc_get_order' ) ) return;
	try {
		$o = wc_get_order( $id );
		if ( ! $o || ! $o->is_paid() || $o->get_meta( '_subscription_renewal' ) ) return;
		if ( 'cod' === $o->get_payment_method() && ! $o->has_status( 'completed' ) ) return; // paid on delivery: "processing" is not paid yet
		$ev = null;
		foreach ( $o->get_items() as $it ) if ( is_callable( array( $it, 'get_product_id' ) ) && ( $ev = cbm_oc_event( 'woo', $it->get_product_id() ) ) ) break;
		list( $code, $at ) = cbm_attr_get( 'woo', $id );
		cbm_outcome_record( array( 'source' => 'woo', 'ext_id' => $id, 'type' => 'purchase', 'event' => $ev, 'email' => $o->get_billing_email(), 'cbo' => $code, 'at' => $at, 'amount' => $o->get_total(), 'currency' => $o->get_currency(), 'txn' => $o->get_transaction_id() ) );
	} catch ( Throwable $e ) { error_log( 'Chabad Mail outcomes (WooCommerce): ' . $e->getMessage() ); }
}
