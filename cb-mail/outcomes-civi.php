<?php
/**
 * Confirmed outcomes from CiviCRM: a contribution that is Completed, or an event participant whose status counts as registered.
 * CiviCRM calls civicrm_post inside its own transaction, so the work waits until the end of the request.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cbm_outcome_providers', function ( $p ) { $p['civi'] = array( 'CiviCRM', function_exists( 'civicrm_initialize' ), 'Completed contributions and event registrations' ); return $p; } );

add_action( 'civicrm_post', function ( $op, $name, $id, $ref = null ) {
	if ( ! in_array( $name, array( 'Contribution', 'Participant' ), true ) || ! in_array( $op, array( 'create', 'edit', 'delete' ), true ) || ! cbm_oc_on( 'civi' ) ) return;
	static $todo = array(), $set = false;
	$k = ( 'Contribution' === $name ? 'c' : 'p' ) . (int) $id;
	if ( 'create' === $op ) cbm_attr_keep( 'civi', $k );
	$todo[ $k ] = array( $name, (int) $id, $op );
	if ( ! $set ) { $set = true; add_action( 'shutdown', function () use ( &$todo ) { foreach ( $todo as $k => $x ) cbm_oc_civi( $k, $x[0], $x[1], $x[2] ); $todo = array(); }, 5 ); }
}, 10, 4 );

function cbm_oc_civi( $k, $name, $id, $op ) {
	try {
		if ( 'delete' === $op ) { cbm_outcome_status( 'civi', $k, 'cancelled' ); return; }
		if ( 'Contribution' === $name ) {
			$c = \Civi\Api4\Contribution::get( false )->addSelect( 'contact_id', 'total_amount', 'currency', 'trxn_id', 'is_test', 'contribution_recur_id', 'contribution_page_id', 'contribution_status_id:name', 'financial_type_id:name' )->addWhere( 'id', '=', $id )->execute()->first();
			if ( ! $c || $c['is_test'] ) return;
			$st = (string) $c['contribution_status_id:name'];
			if ( in_array( $st, array( 'Refunded', 'Chargeback' ), true ) ) { cbm_outcome_status( 'civi', $k, 'refunded' ); return; }
			if ( in_array( $st, array( 'Cancelled', 'Failed' ), true ) ) { cbm_outcome_status( 'civi', $k, 'cancelled' ); return; }
			if ( 'Completed' !== $st ) return;
			if ( \Civi\Api4\ParticipantPayment::get( false )->addWhere( 'contribution_id', '=', $id )->selectRowCount()->execute()->count() ) return; // an event fee: the registration itself is counted
			if ( $c['contribution_recur_id'] && \Civi\Api4\Contribution::get( false )->addWhere( 'contribution_recur_id', '=', $c['contribution_recur_id'] )->addWhere( 'id', '<', $id )->addWhere( 'contribution_status_id:name', '=', 'Completed' )->selectRowCount()->execute()->count() ) return; // a monthly renewal
			$ev = $c['contribution_page_id'] ? cbm_oc_event( 'civi_page', $c['contribution_page_id'] ) : null;
			$row = array( 'type' => 'donation', 'event' => $ev, 'amount' => $c['total_amount'], 'currency' => $c['currency'], 'txn' => (string) $c['trxn_id'] ); $cid = (int) $c['contact_id'];
		} else {
			$p = \Civi\Api4\Participant::get( false )->addSelect( 'contact_id', 'event_id', 'is_test', 'registered_by_id', 'status_id.is_counted', 'status_id.class' )->addWhere( 'id', '=', $id )->execute()->first();
			if ( ! $p || $p['is_test'] || $p['registered_by_id'] ) return; // guests registered by someone are part of that person's registration
			if ( 'Negative' === $p['status_id.class'] ) { cbm_outcome_status( 'civi', $k, 'cancelled' ); return; }
			if ( ! $p['status_id.is_counted'] || 'Positive' !== $p['status_id.class'] ) return; // pending payment, waiting list
			$row = array( 'type' => 'registration', 'event' => cbm_oc_event( 'civi', $p['event_id'] ) ); $cid = (int) $p['contact_id'];
		}
		$e = \Civi\Api4\Email::get( false )->addSelect( 'email' )->addWhere( 'contact_id', '=', $cid )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		list( $code, $at ) = cbm_attr_get( 'civi', $k );
		cbm_outcome_record( $row + array( 'source' => 'civi', 'ext_id' => $k, 'email' => (string) ( $e['email'] ?? '' ), 'cbo' => $code, 'at' => $at ) );
	} catch ( Throwable $e ) { error_log( 'Chabad Mail outcomes (CiviCRM): ' . $e->getMessage() ); }
}
