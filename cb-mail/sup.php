<?php
/**
 * Addresses Chabad Mail does not send to any more ("do not send" list), so bad addresses don't hurt the reputation of the others.
 *   hard bounce     the receiving mail server said the address does not exist
 *   spam complaint  the person pressed "Report spam" on one of our emails
 *   added by hand   someone here blocked it
 * Filled by the delivery reports (webhook.php, ses.php) and by bounce emails in connected Gmail accounts. Anyone can be put back
 * (Settings → Sender health): the row stays with active = 0, and only a NEW bounce or complaint blocks the address again.
 * A refusal because of the message or the sender (blocked, policy, over quota) says nothing about the address, so it is not listed.
 * Sending asks cbm_suppressed(); unsubscribes are a separate list (unsub.php). CiviCRM's "on hold" is still set by webhook.php as before.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_sup_t() { global $wpdb; return $wpdb->prefix . 'cbm_sup'; }
add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_sup_t() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email varchar(190) NOT NULL,
  reason varchar(20) NOT NULL DEFAULT 'bounce',
  src varchar(20) NOT NULL DEFAULT '',
  note varchar(500) NOT NULL DEFAULT '',
  msg_id bigint(20) unsigned NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  times int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  removed_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  KEY active (active, created_at)
) " . $wpdb->get_charset_collate() . ';' );
	if ( ! get_option( 'cbm_sup_filled' ) ) { update_option( 'cbm_sup_filled', 1, false ); cbm_sup_backfill(); }
} );

/** The delivery reports we already have (last 6 months): confirmed bounces and complaints, unless something was delivered there since. */
function cbm_sup_backfill() {
	global $wpdb;
	$h = cbm_t()['h'];
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT rcpt, event, bounce, note, msg_id, created_at FROM $h WHERE event IN ('bounce','spam') AND rcpt <> '' AND created_at > %s ORDER BY id", gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ), ARRAY_A );
	foreach ( $rows as $r ) {
		if ( 'bounce' === $r['event'] && ( 'hard' !== cbm_bounce_kind( $r['bounce'], $r['note'] )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $h WHERE rcpt = %s AND event = 'delivered' AND created_at > %s LIMIT 1", $r['rcpt'], $r['created_at'] ) ) ) ) continue;
		cbm_suppress( $r['rcpt'], 'spam' === $r['event'] ? 'complaint' : 'bounce', $r['note'], 'history', (int) $r['msg_id'], $r['created_at'] );
	}
}

function cbm_sup_words( $reason ) { return array( 'bounce' => 'hard bounce', 'complaint' => 'spam complaint', 'hand' => 'added by hand' )[ $reason ] ?? 'hard bounce'; }

/** '' = fine to send, else why not, as a sentence for the screen. The list counts for every From address. */
function cbm_suppressed( $email, $from = '' ) {
	$m = cbm_suppressed_many( array( $email ) );
	return $m ? array( 'hard bounce' => 'An earlier email came back: the address does not exist.', 'spam complaint' => 'They marked an earlier email as spam.', 'added by hand' => 'It is on your “do not send” list.' )[ reset( $m ) ] : '';
}
/** Many at once → [ lowercase email => reason ], only the blocked ones. */
function cbm_suppressed_many( $emails ) {
	global $wpdb;
	$emails = array_values( array_unique( array_filter( array_map( function ( $e ) { return strtolower( trim( (string) $e ) ); }, (array) $emails ) ) ) );
	$out    = array();
	foreach ( array_chunk( $emails, 200 ) as $c )
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT email, reason FROM ' . cbm_sup_t() . ' WHERE active = 1 AND email IN (' . implode( ',', array_fill( 0, count( $c ), '%s' ) ) . ')', $c ), ARRAY_A ) as $r ) $out[ strtolower( $r['email'] ) ] = cbm_sup_words( $r['reason'] );
	return $out;
}
/** Put an address on the list. $reason: bounce | complaint | hand. Returns true when it was not blocked before. */
function cbm_suppress( $email, $reason = 'bounce', $note = '', $src = '', $msg_id = 0, $at = '' ) {
	global $wpdb;
	$email  = strtolower( trim( (string) $email ) );
	$reason = in_array( $reason, array( 'bounce', 'complaint', 'hand' ), true ) ? $reason : 'bounce';
	if ( ! is_email( $email ) ) return false;
	$at   = $at ? $at : gmdate( 'Y-m-d H:i:s' );
	$note = mb_substr( trim( wp_strip_all_tags( (string) $note ) ), 0, 500 );
	$old  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_sup_t() . ' WHERE email = %s', $email ), ARRAY_A );
	if ( $old ) {
		$v = array( 'note' => $note, 'src' => (string) $src, 'msg_id' => (int) $msg_id, 'active' => 1, 'times' => (int) $old['times'] + 1 );
		if ( ! (int) $old['active'] || 'complaint' !== $old['reason'] ) $v['reason'] = $reason; // a complaint is never turned into something milder
		if ( ! (int) $old['active'] ) $v['created_at'] = $at;
		$wpdb->update( cbm_sup_t(), $v, array( 'id' => $old['id'] ) );
		return ! (int) $old['active'];
	}
	return (bool) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_sup_t() . ' (email, reason, src, note, msg_id, created_at) VALUES (%s, %s, %s, %s, %d, %s)', $email, $reason, (string) $src, $note, (int) $msg_id, $at ) );
}
function cbm_unsuppress( $email ) {
	global $wpdb;
	return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_sup_t() . ' SET active = 0, removed_at = UTC_TIMESTAMP() WHERE email = %s AND active = 1', strtolower( trim( (string) $email ) ) ) );
}

/** What a bounce means for the address: hard = it does not exist; soft = try again later; blocked = refused because of the email or the sender. */
function cbm_bounce_kind( $bounce, $note ) {
	$n = strtolower( (string) $note );
	if ( 'soft' === strtolower( (string) $bounce ) ) return 'soft';
	if ( preg_match( '/\b5\.1\.(1|2|3|6|10)\b|(user|recipient|address|mailbox|account)[^.;]{0,30}(unknown|not found|does ?n.t exist|does not exist|no longer|disabled|invalid)|no such (user|recipient|mailbox|address)|unknown (user|recipient|address)|invalid (recipient|mailbox)/', $n ) ) return 'hard';
	if ( preg_match( '/\b[45]\.2\.2\b|\b4\.\d+\.\d+\b|over ?quota|quota exceeded|mailbox (is )?full|try again/', $n ) ) return 'soft';
	if ( preg_match( '/\b5\.7\.\d+|spam|blacklist|blocklist|block list|\bblocked\b|policy|reputation|dmarc|\bspf\b|dkim|unauthenticated|rate limit|too many/', $n ) ) return 'blocked';
	return 'hard' === strtolower( (string) $bounce ) ? 'hard' : 'soft';
}
/** One delivery report (webhook.php): keeps the list up to date. */
function cbm_sup_feed( $ev, $bounce, $note, $rcpt, $msg_id = 0 ) {
	if ( 'spam' === $ev ) return cbm_suppress( $rcpt, 'complaint', $note, 'report', $msg_id );
	if ( 'bounce' === $ev && 'hard' === cbm_bounce_kind( $bounce, $note ) ) return cbm_suppress( $rcpt, 'bounce', $note, 'report', $msg_id );
	return false;
}
/** The mail server refused the address while sending. Only a clear "does not exist" counts. */
function cbm_sup_from_error( $email, $error, $msg_id = 0 ) {
	return 'hard' === cbm_bounce_kind( '', $error ) ? cbm_suppress( $email, 'bounce', $error, 'send', $msg_id ) : false;
}

/** Take the bounce mark off the address in CiviCRM or Contacts too. Someone who asked for no email stays opted out. */
function cbm_unhold( $email ) {
	global $wpdb;
	if ( ! cbm_civi() ) { if ( function_exists( 'cbm_book_t' ) ) $wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_book_t() . " SET status = '' WHERE email = %s AND status = 'hold'", $email ) ); return; }
	try { \Civi\Api4\Email::update( false )->addWhere( 'email', '=', $email )->addWhere( 'on_hold', '>', 0 )->addValue( 'on_hold', 0 )->execute(); } catch ( Throwable $x ) { return; }
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/suppressed', array( 'methods' => 'GET', 'permission_callback' => 'cbm_can', 'callback' => function ( WP_REST_Request $req ) {
		global $wpdb;
		$q = trim( (string) $req['q'] ); $off = max( 0, (int) $req['off'] );
		$w = 'active = 1' . ( '' !== $q ? $wpdb->prepare( ' AND email LIKE %s', '%' . $wpdb->esc_like( $q ) . '%' ) : '' );
		$rows = (array) $wpdb->get_results( 'SELECT email, reason, note, times, created_at FROM ' . cbm_sup_t() . " WHERE $w ORDER BY created_at DESC, id DESC LIMIT 51 OFFSET $off", ARRAY_A );
		return array( 'more' => count( $rows ) > 50, 'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . cbm_sup_t() . " WHERE $w" ), 'items' => array_map( function ( $r ) {
			return array( 'email' => $r['email'], 'reason' => cbm_sup_words( $r['reason'] ), 'kind' => $r['reason'], 'note' => $r['note'], 'times' => (int) $r['times'], 'at' => $r['created_at'] . 'Z' ); }, array_slice( $rows, 0, 50 ) ) );
	} ) );
	register_rest_route( 'cbmail/v1', '/suppressed', array( 'methods' => 'POST', 'permission_callback' => 'cbm_can', 'callback' => function ( WP_REST_Request $req ) {
		$e = sanitize_email( (string) $req['email'] );
		if ( ! is_email( $e ) ) return new WP_Error( 'cbm', 'That email address is not valid.', array( 'status' => 400 ) );
		if ( 'remove' === (string) $req['do'] ) { $ok = cbm_unsuppress( $e ); cbm_unhold( $e ); return array( 'ok' => $ok ); }
		return array( 'ok' => true, 'new' => cbm_suppress( $e, 'hand', sanitize_text_field( (string) $req['note'] ), 'hand' ) );
	} ) );
} );
