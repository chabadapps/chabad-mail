<?php
/** Confirmed outcomes from GiveWP: a donation counts when GiveWP marks it complete (never test donations, never the monthly renewals). */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_outcome_providers', function ( $p ) { $p['give'] = array( 'GiveWP', defined( 'GIVE_VERSION' ) || class_exists( 'Give' ), 'Donations, when GiveWP marks them complete' ); return $p; } );

// created (often still pending): keep the visitor's id with the donation. The first is GiveWP 3 and 4, the second the older forms.
add_action( 'givewp_donation_created', function ( $d ) {
	$id = (int) ( $d->id ?? 0 ); if ( ! $id ) return;
	cbm_attr_keep( 'give', $id );
	try { if ( isset( $d->status ) && 'publish' === $d->status->getValue() ) cbm_oc_give( $id ); } catch ( Throwable $e ) {}
}, 20 );
add_action( 'give_insert_payment', function ( $id ) { cbm_attr_keep( 'give', (int) $id ); }, 20 );
add_action( 'give_update_payment_status', function ( $id, $new, $old = '' ) {
	if ( in_array( $new, array( 'publish', 'complete' ), true ) ) cbm_oc_give( (int) $id );
	elseif ( 'refunded' === $new ) cbm_outcome_status( 'give', (int) $id, 'refunded' );
	elseif ( in_array( $new, array( 'cancelled', 'failed', 'revoked', 'trash' ), true ) ) cbm_outcome_status( 'give', (int) $id, 'cancelled' );
}, 200, 3 );
add_action( 'givewp_donation_deleted', function ( $d ) { cbm_outcome_status( 'give', (int) ( $d->id ?? 0 ), 'cancelled' ); } );

function cbm_oc_give( $id ) {
	if ( ! cbm_oc_on( 'give' ) ) return;
	try {
		$x = apply_filters( 'cbm_oc_give_data', null, $id );
		if ( null === $x && class_exists( '\Give\Donations\Models\Donation' ) ) {
			$d = \Give\Donations\Models\Donation::find( $id ); if ( ! $d ) return;
			$x = array( 'mode' => $d->mode->getValue(), 'renewal' => 'renewal' === $d->type->getValue(), 'form' => (int) $d->formId, 'title' => (string) $d->formTitle, 'email' => (string) $d->email, 'amount' => $d->amount->formatToDecimal(), 'currency' => $d->amount->getCurrency()->getCode(), 'txn' => (string) $d->gatewayTransactionId );
		} elseif ( null === $x && class_exists( 'Give_Payment' ) ) {
			$d = new Give_Payment( $id );
			$x = array( 'mode' => (string) $d->mode, 'renewal' => (int) $d->parent_payment > 0, 'form' => (int) $d->form_id, 'title' => (string) $d->form_title, 'email' => (string) $d->email, 'amount' => $d->total, 'currency' => (string) $d->currency, 'txn' => (string) $d->transaction_id );
		}
		if ( ! $x || 'test' === $x['mode'] || $x['renewal'] ) return;
		list( $code, $at ) = cbm_attr_get( 'give', $id );
		cbm_outcome_record( array( 'source' => 'give', 'ext_id' => $id, 'type' => 'donation', 'event' => cbm_oc_event( 'give', $x['form'] ), 'email' => $x['email'], 'cbo' => $code, 'at' => $at, 'amount' => $x['amount'], 'currency' => $x['currency'], 'txn' => $x['txn'] ) );
	} catch ( Throwable $e ) { error_log( 'Chabad Mail outcomes (GiveWP): ' . $e->getMessage() ); }
}
