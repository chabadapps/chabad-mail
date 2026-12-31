<?php
/**
 * What happens after a click: confirmed donations, registrations, RSVPs… (off until an administrator turns it on).
 *
 * 1. The click redirect (/m/c/) adds one parameter, cbo=<id>, to links that go to a site the administrator allows. The id is
 *    encrypted and signed; it holds only our own number for that copy of the email and the time. No name, no address.
 *    Links to Stripe payment pages (buy.stripe.com, when allowed) carry it as client_reference_id, the one field Stripe hands back.
 * 2. On this website the id is kept in a first-party cookie (HttpOnly, SameSite=Lax) for the chosen time.
 * 3. A provider (outcomes-*.php) reports something that really happened: cbm_outcome_record(). A visit or a click never does.
 *      direct = 1  it came with the id
 *      direct = 0  "likely": no id, but the same email address clicked a link in an email within the chosen time
 *    Neither: nothing is stored. Names are never compared.
 * New provider: a file that calls cbm_outcome_record() / cbm_outcome_status() and adds itself with the filter cbm_outcome_providers.
 * Tables: {prefix}cbm_outcome (signals.php); {prefix}cbm_attr remembers the id of an order or donation that is not paid yet.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- settings ---------- */
function cbm_oc_opts() {
	$o = get_option( 'cbm_outcomes', array() );
	return array_merge( array( 'on' => 0, 'window' => 7, 'sites' => array(), 'off' => array(), 'likely' => 1, 'gpc' => 1, 'team' => 0, 'events' => array(), 'stripe_type' => 'donation' ), is_array( $o ) ? $o : array() );
}
function cbm_oc_on( $provider = '' ) { $o = cbm_oc_opts(); return ! empty( $o['on'] ) && ( '' === $provider || ! in_array( $provider, (array) $o['off'], true ) ); }
function cbm_oc_window() { $d = (int) cbm_oc_opts()['window']; return ( in_array( $d, array( 1, 7, 30 ), true ) ? $d : 7 ) * DAY_IN_SECONDS; }
/** key => [ label of one, name of many ] */
function cbm_oc_types() {
	return array(
		'donation'     => array( 'Donation confirmed', 'confirmed donations', 'confirmed donation' ),
		'registration' => array( 'Registration confirmed', 'confirmed registrations', 'confirmed registration' ),
		'rsvp'         => array( 'RSVP received', 'RSVPs', 'RSVP' ),
		'volunteer'    => array( 'Volunteer signup confirmed', 'volunteer signups', 'volunteer signup' ),
		'appointment'  => array( 'Appointment booked', 'appointments booked', 'appointment booked' ),
		'school'       => array( 'Hebrew school registration confirmed', 'Hebrew school registrations', 'Hebrew school registration' ),
		'camp'         => array( 'Camp registration confirmed', 'camp registrations', 'camp registration' ),
		'purchase'     => array( 'Order paid', 'paid orders', 'paid order' ),
		'form'         => array( 'Form submitted', 'forms submitted', 'form submitted' ),
		'download'     => array( 'Document downloaded', 'documents downloaded', 'document downloaded' ),
		'newsletter'   => array( 'Newsletter subscription confirmed', 'newsletter subscriptions', 'newsletter subscription' ),
		'custom'       => array( 'Confirmed', 'other confirmed outcomes', 'other confirmed outcome' ),
	);
}
function cbm_oc_reg_types() { return array( 'registration', 'rsvp', 'volunteer', 'school', 'camp' ); }
function cbm_oc_count_words( $type, $n ) { $t = cbm_oc_types(); $t = $t[ $type ] ?? $t['custom']; return number_format_i18n( $n ) . ' ' . ( 1 === (int) $n ? $t[2] : $t[1] ); }
/** id => [ name, there on this site?, what it needs ]. */
function cbm_oc_providers() { return (array) apply_filters( 'cbm_outcome_providers', array() ); }

/** Who may see donation amounts: administrators; the shared team sign-in only when the setting allows it. */
function cbm_can_amounts() {
	if ( current_user_can( 'manage_options' ) ) return true;
	return ! empty( cbm_oc_opts()['team'] ) && function_exists( 'cbm_session' ) && (bool) cbm_session();
}
function cbm_money( $n, $cur = 'USD' ) {
	$n = (float) $n; $s = number_format( $n, floor( $n ) == $n ? 0 : 2 );
	$sym = array( 'USD' => '$', 'CAD' => 'CA$', 'AUD' => 'A$', 'EUR' => '€', 'GBP' => '£', 'ILS' => '₪', 'ZAR' => 'R ' );
	$cur = strtoupper( (string) $cur );
	return ( $sym[ $cur ] ?? ( $cur ? $cur . ' ' : '$' ) ) . $s;
}

/* ---------- the id ---------- */
function cbm_cbo_keys() { static $k = null; if ( null === $k ) $k = array( substr( hash_hmac( 'sha256', 'cbo-enc', wp_salt( 'auth' ), true ), 0, 16 ), hash_hmac( 'sha256', 'cbo-mac', wp_salt( 'auth' ), true ) ); return $k; }
function cbm_cbo_make( $msg_id, $link = 0, $ts = null ) {
	list( $ek, $mk ) = cbm_cbo_keys();
	$c = openssl_encrypt( pack( 'JNn', (int) $msg_id, null === $ts ? time() : (int) $ts, max( 0, min( 65535, (int) $link ) ) ) . random_bytes( 2 ), 'aes-128-ecb', $ek, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING ); // exactly one block
	return rtrim( strtr( base64_encode( $c . substr( hash_hmac( 'sha256', $c, $mk, true ), 0, 8 ) ), '+/', '-_' ), '=' );
}
/** → [ msg, t, link ] or null (made up, changed). Says nothing about its age. */
function cbm_cbo_read( $code ) {
	if ( ! is_string( $code ) || ! preg_match( '/^[A-Za-z0-9_-]{32}$/', $code ) ) return null;
	$b = base64_decode( strtr( $code, '-_', '+/' ) );
	list( $ek, $mk ) = cbm_cbo_keys();
	$c = substr( $b, 0, 16 );
	if ( ! hash_equals( substr( hash_hmac( 'sha256', $c, $mk, true ), 0, 8 ), substr( $b, 16 ) ) ) return null;
	$p = openssl_decrypt( $c, 'aes-128-ecb', $ek, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING );
	$u = false === $p ? false : unpack( 'Jmsg/Nt/nlink', $p );
	return $u ? $u : null;
}
function cbm_oc_home() { return strtolower( preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) ) ); }
/** Sites that may receive the id: this website and the administrator's list. */
function cbm_oc_site_ok( $host ) {
	$host = strtolower( (string) $host );
	if ( '' === $host ) return false;
	foreach ( array_merge( array( cbm_oc_home() ), (array) cbm_oc_opts()['sites'] ) as $s ) if ( $s && ( $host === $s || substr( $host, -strlen( $s ) - 1 ) === '.' . $s ) ) return true;
	return false;
}
/** The click redirect: add the id to a link to an allowed site. Everything else comes back unchanged. */
function cbm_cbo_url( $url, $msg_id, $link = 0 ) {
	if ( ! cbm_oc_on() || ! $msg_id ) return $url;
	if ( cbm_oc_opts()['gpc'] && ( '1' === (string) ( $_SERVER['HTTP_SEC_GPC'] ?? '' ) || '1' === (string) ( $_SERVER['HTTP_DNT'] ?? '' ) ) ) return $url; // the reader's browser asks not to be followed
	if ( function_exists( 'cbm_bot_ua' ) && cbm_bot_ua( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ) return $url;
	$path = (string) parse_url( $url, PHP_URL_PATH ); $host = (string) parse_url( $url, PHP_URL_HOST );
	if ( preg_match( '/\.(jpe?g|png|gif|webp|svg|pdf|docx?|xlsx?|pptx?|zip|ics|mp[34]|mov)$/i', $path ) || preg_match( '#^/m/#', $path ) || ! cbm_oc_site_ok( $host ) ) return $url; // same rules as prefill.php
	$k = preg_match( '/(^|\.)stripe\.com$/i', $host ) ? 'client_reference_id' : 'cbo';
	$hash = '';
	if ( false !== ( $p = strpos( $url, '#' ) ) ) { $hash = substr( $url, $p ); $url = substr( $url, 0, $p ); }
	$url = rtrim( preg_replace( '/([?&])' . $k . '=[^&]*&?/', '$1', $url ), '?&' );
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . cbm_cbo_make( $msg_id, $link ) . $hash;
}

/* ---------- on this website: remember the id for the chosen time ---------- */
add_action( 'init', function () {
	if ( empty( $_GET['cbo'] ) || ! cbm_oc_on() || headers_sent() ) return;
	$code = (string) wp_unslash( $_GET['cbo'] ); $c = cbm_cbo_read( $code );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	add_action( 'wp_footer', function () { echo '<script>(function(){try{var q=new URLSearchParams(location.search);q.delete("cbo");history.replaceState(null,"",location.pathname+(q.toString()?"?"+q:"")+location.hash)}catch(e){}})();</script>'; }, 98 ); // keep it out of the address bar, bookmarks and shared links
	if ( ! $c || $c['t'] + cbm_oc_window() < time() ) return;
	if ( function_exists( 'wp_has_consent' ) && ! wp_has_consent( 'statistics' ) ) return; // a cookie-consent plugin said no; this page itself still counts
	setcookie( 'cbm_cbo', $code, array( 'expires' => $c['t'] + cbm_oc_window(), 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	$_COOKIE['cbm_cbo'] = $code;
}, 1 );
/** The id this visitor came with, or ''. Never for staff working in wp-admin. */
function cbm_cbo_now() {
	if ( ( is_admin() && ! wp_doing_ajax() ) || current_user_can( 'edit_posts' ) ) return '';
	foreach ( array( $_GET['cbo'] ?? '', $_COOKIE['cbm_cbo'] ?? '' ) as $v ) if ( is_string( $v ) && ( $c = cbm_cbo_read( $v ) ) && $c['t'] + cbm_oc_window() >= time() ) return $v;
	return '';
}

/* ---------- something started but not paid yet ---------- */
function cbm_attr_t() { global $wpdb; return $wpdb->prefix . 'cbm_attr'; }
add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_attr_t() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(40) NOT NULL DEFAULT '',
  ext_id varchar(120) NOT NULL DEFAULT '',
  code varchar(40) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY one (source, ext_id),
  KEY created_at (created_at)
) " . $wpdb->get_charset_collate() . ';' );
} );
/** Called when an order, donation or registration is created: keep the visitor's id with it, for when it is confirmed later. */
function cbm_attr_keep( $source, $ext_id, $code = null ) {
	global $wpdb;
	if ( ! cbm_oc_on( $source ) ) return;
	if ( null === $code ) $code = cbm_cbo_now();
	if ( '' !== $code ) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . cbm_attr_t() . ' (source, ext_id, code, created_at) VALUES (%s, %s, %s, UTC_TIMESTAMP())', $source, (string) $ext_id, $code ) );
}
/** → [ code, unix time it was started ] */
function cbm_attr_get( $source, $ext_id ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT code, created_at FROM ' . cbm_attr_t() . ' WHERE source = %s AND ext_id = %s', $source, (string) $ext_id ) );
	return $r ? array( $r->code, strtotime( $r->created_at . ' UTC' ) ) : array( '', 0 );
}
add_action( 'cbm_sched_tick', function () {
	global $wpdb;
	if ( get_transient( 'cbm_attr_clean' ) ) return;
	set_transient( 'cbm_attr_clean', 1, DAY_IN_SECONDS );
	$wpdb->query( 'DELETE FROM ' . cbm_attr_t() . ' WHERE created_at < UTC_TIMESTAMP() - INTERVAL 90 DAY' );
}, 60 );

/* ---------- recording ---------- */
/** The administrator's own event for this place (a form, an event, a product…), or null. */
function cbm_oc_event( $source, $ref ) {
	foreach ( (array) cbm_oc_opts()['events'] as $e ) if ( ( $e['source'] ?? '' ) === $source && '' !== (string) $ref && strtolower( (string) ( $e['ref'] ?? '' ) ) === strtolower( (string) $ref ) ) return $e;
	return null;
}
/**
 * Something is confirmed. Keys: source + ext_id (what makes it unique), type (cbm_oc_types) or event (an own event's key), label,
 * email, cbo (the id), at (unix time the person acted, for the window), amount, currency, txn (payment id, to notice the same
 * payment reported by two systems).
 * @return array ok, recorded, id, direct, duplicate, why
 */
function cbm_outcome_record( array $a ) {
	global $wpdb;
	$no = function ( $why, $ok = true ) { return array( 'ok' => $ok, 'recorded' => false, 'why' => $why ); };
	if ( ! cbm_oc_on() ) return $no( 'Outcome tracking is off.', false );
	$source = substr( sanitize_key( $a['source'] ?? '' ), 0, 40 );
	$ext    = trim( (string) ( $a['ext_id'] ?? '' ) );
	if ( '' === $source || '' === $ext ) return $no( 'A source and a unique id are needed.', false );
	if ( strlen( $ext ) > 120 ) $ext = hash( 'sha256', $ext );
	$types = cbm_oc_types(); $type = sanitize_key( $a['type'] ?? '' ); $label = sanitize_text_field( (string) ( $a['label'] ?? '' ) );
	$key = '';
	if ( ! empty( $a['event'] ) && ( $ev = is_array( $a['event'] ) ? $a['event'] : cbm_oc_event( 'code', sanitize_key( $a['event'] ) ) ) ) { $type = (string) $ev['cat']; $label = (string) $ev['label']; $key = (string) $ev['key']; }
	if ( ! isset( $types[ $type ] ) ) return $no( 'Unknown type or event.', false );
	if ( '' === $label ) $label = $types[ $type ][0];
	$email = strtolower( sanitize_email( (string) ( $a['email'] ?? '' ) ) );
	$now   = time();
	$at    = ! empty( $a['at'] ) ? min( $now, (int) $a['at'] ) : $now;
	$amount = isset( $a['amount'] ) && is_numeric( $a['amount'] ) ? round( (float) $a['amount'], 2 ) : null;
	$cur    = null !== $amount ? substr( strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $a['currency'] ?? 'USD' ) ) ), 0, 3 ) : '';
	$row = cbm_oc_attribute( $email, (string) ( $a['cbo'] ?? '' ), $at );
	if ( ! $row ) return $no( 'No click in a Chabad Mail email within the chosen time, so nothing was stored.' );
	$data = $row['data'] + array_filter( array( 'event' => $key, 'txn' => substr( sanitize_text_field( (string) ( $a['txn'] ?? '' ) ), 0, 80 ) ) );
	unset( $row['data'] );

	// one at a time per email: the same payment often arrives from two places in the same second
	$lock = 'cbm_oc_' . md5( $wpdb->prefix . $row['batch_id'] );
	$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
	try {
		$old = cbm_oc_same( $source, $ext, $row, $type, $amount, $cur, $data['txn'] ?? '' );
		if ( $old ) {
			$od = (array) json_decode( (string) $old['data'], true ); $up = array();
			if ( $old['source'] !== $source ) { $od['also'] = array_values( array_unique( array_merge( (array) ( $od['also'] ?? array() ), array( $source . ':' . $ext ) ) ) ); $up['data'] = 1; }
			if ( ! (int) $old['direct'] && $row['direct'] ) { $up += $row; unset( $data['event'], $data['txn'] ); $od = array_merge( $od, $data ); $up['data'] = 1; } // the id arrived later: now certain
			if ( null === $old['amount'] && null !== $amount ) $up += array( 'amount' => $amount, 'currency' => $cur );
			if ( isset( $up['data'] ) ) $up['data'] = wp_json_encode( $od );
			if ( $up ) { $wpdb->update( cbm_sig_t( 'outcome' ), $up, array( 'id' => $old['id'] ) ); do_action( 'cbm_outcome_changed', array_merge( $old, $up ) ); }
			return array( 'ok' => true, 'recorded' => false, 'duplicate' => true, 'id' => (int) $old['id'], 'direct' => (bool) ( $up['direct'] ?? $old['direct'] ) );
		}
		$id = cbm_signal_add( 'outcome', $row + array( 'type' => $type, 'label' => mb_substr( $label, 0, 120 ), 'source' => $source, 'ext_id' => $ext, 'amount' => $amount, 'currency' => $cur, 'status' => 'confirmed', 'data' => wp_json_encode( $data ) ) );
	} finally { $wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) ); }
	if ( ! $id ) return $no( 'Already known.' ) + array( 'duplicate' => true );
	update_option( 'cbm_oc_last', array_merge( (array) get_option( 'cbm_oc_last', array() ), array( preg_replace( '/^(api|hook)-.*/', '$1', $source ) => $now ) ), false );
	return array( 'ok' => true, 'recorded' => true, 'id' => $id, 'direct' => (bool) $row['direct'] );
}
/** Which email led to it → the first columns of the row (+ data), or null. */
function cbm_oc_attribute( $email, $code, $at ) {
	global $wpdb;
	$t = cbm_t(); $w = cbm_oc_window();
	$c = '' !== $code ? cbm_cbo_read( $code ) : null;
	if ( $c && $c['t'] <= $at + 300 && $c['t'] + $w >= $at ) {
		$m = $wpdb->get_row( $wpdb->prepare( "SELECT id, batch_id, email, kind FROM {$t['m']} WHERE id = %d", $c['msg'] ), ARRAY_A );
		if ( $m ) {
			$mine = strtolower( (string) $m['email'] ); $mid = (int) $m['id']; $data = array( 'click_at' => gmdate( 'Y-m-d H:i:s', $c['t'] ), 'link' => (int) $c['link'] );
			if ( '' !== $email && $email !== $mine ) { // one shared email to several people, another address of the same person, or a forwarded email
				$o = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['m']} WHERE batch_id = %d AND email = %s AND kind <> 'all' LIMIT 1", $m['batch_id'], $email ) );
				if ( $o && 'all' === $m['kind'] ) $mid = (int) $o; else $data['other'] = 1;
			}
			$v = (string) $wpdb->get_var( $wpdb->prepare( "SELECT verdict FROM {$t['e']} WHERE msg_id = %d AND type = 'click' AND created_at BETWEEN %s AND %s ORDER BY ABS(IFNULL(link_index, -1) - %d), id LIMIT 1", $m['id'], gmdate( 'Y-m-d H:i:s', $c['t'] - 3 ), gmdate( 'Y-m-d H:i:s', $c['t'] + 30 ), $c['link'] ) );
			if ( 'auto' === $v ) $data['auto'] = 1; // the id was made for a security scanner: not certain who used it
			return array( 'batch_id' => (int) $m['batch_id'], 'msg_id' => $mid, 'email' => '' !== $email ? $email : $mine, 'direct' => 'auto' === $v ? 0 : 1, 'data' => $data );
		}
	}
	if ( '' === $email || empty( cbm_oc_opts()['likely'] ) ) return null;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.id, m.batch_id, e.url, e.link_index, e.created_at FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id
		WHERE e.created_at BETWEEN %s AND %s AND e.type = 'click' AND e.verdict = 'human' AND m.kind <> 'all' AND m.email = %s ORDER BY e.id DESC LIMIT 20", gmdate( 'Y-m-d H:i:s', $at - $w ), gmdate( 'Y-m-d H:i:s', $at + 300 ), $email ), ARRAY_A );
	if ( ! $rows ) return null;
	$r = $rows[0];
	foreach ( $rows as $x ) if ( cbm_oc_site_ok( parse_url( (string) $x['url'], PHP_URL_HOST ) ) ) { $r = $x; break; } // a click to one of our own sites says more than a click elsewhere
	return array( 'batch_id' => (int) $r['batch_id'], 'msg_id' => (int) $r['id'], 'email' => $email, 'direct' => 0, 'data' => array( 'click_at' => $r['created_at'], 'link' => (int) $r['link_index'] ) );
}
/** The click first looked automatic and was found to be a person's after all (engine.php needs a minute): what came with its id is certain. */
add_action( 'cbm_human_event', function ( $ev ) {
	global $wpdb;
	if ( 'click' !== $ev['type'] || ! cbm_oc_on() ) return;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . cbm_sig_t( 'outcome' ) . " WHERE msg_id = %d AND direct = 0 AND data LIKE %s", $ev['msg_id'], '%"auto":1%' ), ARRAY_A ) as $r ) {
		$d = (array) json_decode( $r['data'], true );
		if ( abs( strtotime( ( $d['click_at'] ?? '' ) . ' UTC' ) - strtotime( $ev['created_at'] . ' UTC' ) ) > 30 ) continue;
		unset( $d['auto'] ); $up = array( 'direct' => 1, 'data' => wp_json_encode( $d ) );
		$wpdb->update( cbm_sig_t( 'outcome' ), $up, array( 'id' => $r['id'] ) ); do_action( 'cbm_outcome_changed', array_merge( $r, $up ) );
	}
}, 5 );
/** The same thing already stored? By its own id, by the payment id, or the same amount from the same person in another system. */
function cbm_oc_same( $source, $ext, $row, $type, $amount, $cur, $txn ) {
	global $wpdb;
	$T = cbm_sig_t( 'outcome' );
	if ( $r = cbm_oc_find( $source, $ext ) ) return $r;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $T WHERE source <> %s AND created_at > UTC_TIMESTAMP() - INTERVAL 2 DAY AND (batch_id = %d OR email = %s) ORDER BY id DESC LIMIT 200", $source, $row['batch_id'], $row['email'] ), ARRAY_A ) as $r ) {
		$d = (array) json_decode( (string) $r['data'], true );
		foreach ( (array) ( $d['also'] ?? array() ) as $al ) if ( 0 === strpos( $al, $source . ':' ) ) continue 2; // that one already has its twin from this system
		if ( '' !== $txn && ( $txn === ( $d['txn'] ?? '' ) || $txn === $r['ext_id'] ) || '' !== ( $d['txn'] ?? '' ) && $d['txn'] === $ext ) return $r;
		if ( '' !== $txn && substr( $txn, 0, 3 ) === substr( (string) ( $d['txn'] ?? '' ), 0, 3 ) ) continue; // two different payments (pi_… and ch_… can be the same one)
		if ( $r['email'] !== $row['email'] || $r['type'] !== $type ) continue;
		$age = time() - strtotime( $r['created_at'] . ' UTC' );
		if ( null === $amount ? null === $r['amount'] && $age < 600 : null !== $r['amount'] && abs( (float) $r['amount'] - $amount ) < 0.005 && $r['currency'] === $cur && $age < 3600 ) return $r;
	}
	return null;
}
function cbm_oc_find( $source, $ext ) {
	global $wpdb;
	$T = cbm_sig_t( 'outcome' );
	$ext = strlen( (string) $ext ) > 120 ? hash( 'sha256', $ext ) : (string) $ext;
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE source = %s AND ext_id = %s", $source, $ext ), ARRAY_A );
	if ( $r ) return $r;
	$j = substr( (string) wp_json_encode( $source . ':' . $ext ), 1, -1 );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $T WHERE data LIKE %s AND created_at > UTC_TIMESTAMP() - INTERVAL 400 DAY LIMIT 1", '%"also":[%"' . $wpdb->esc_like( $j ) . '"%' ), ARRAY_A );
}
/** Refunded, cancelled, or confirmed again. $left = what remains after a partial refund. */
function cbm_outcome_status( $source, $ext_id, $status, $left = null ) {
	global $wpdb;
	if ( ! in_array( $status, array( 'confirmed', 'refunded', 'cancelled' ), true ) || ! ( $r = cbm_oc_find( sanitize_key( $source ), $ext_id ) ) ) return false;
	$up = array( 'status' => $status );
	if ( null !== $left && 'confirmed' === $status ) $up['amount'] = round( max( 0, (float) $left ), 2 );
	if ( $r['status'] === $status && ( ! isset( $up['amount'] ) || (float) $r['amount'] === $up['amount'] ) ) return true;
	$wpdb->update( cbm_sig_t( 'outcome' ), $up, array( 'id' => $r['id'] ) );
	do_action( 'cbm_outcome_changed', array_merge( $r, $up ) );
	return true;
}

/** Numbers for one email. Certain ones ("n", "sum") and likely ones apart; refunded and cancelled ones don't count. */
function cbm_outcome_totals( $batch_ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', (array) $batch_ids ) ); $out = array();
	if ( ! $ids ) return $out;
	foreach ( (array) $wpdb->get_results( 'SELECT batch_id, type, direct, currency, COUNT(*) n, COUNT(DISTINCT email) people, SUM(amount) amt FROM ' . cbm_sig_t( 'outcome' ) . ' WHERE batch_id IN (' . implode( ',', $ids ) . ") AND status = 'confirmed' GROUP BY batch_id, type, direct, currency", ARRAY_A ) as $r ) {
		$o = &$out[ (int) $r['batch_id'] ][ $r['type'] ]; $o = $o ? $o : array( 'n' => 0, 'people' => 0, 'likely' => 0, 'sum' => array(), 'lsum' => array() );
		if ( (int) $r['direct'] ) { $o['n'] += (int) $r['n']; $o['people'] += (int) $r['people']; if ( null !== $r['amt'] ) $o['sum'][ $r['currency'] ] = ( $o['sum'][ $r['currency'] ] ?? 0 ) + (float) $r['amt']; }
		else { $o['likely'] += (int) $r['n']; if ( null !== $r['amt'] ) $o['lsum'][ $r['currency'] ] = ( $o['lsum'][ $r['currency'] ] ?? 0 ) + (float) $r['amt']; }
		unset( $o );
	}
	return $out;
}
function cbm_oc_strip( $tot ) { // no amounts for people who may not see them
	if ( ! cbm_can_amounts() ) foreach ( $tot as $k => $x ) $tot[ $k ]['sum'] = $tot[ $k ]['lsum'] = array();
	foreach ( $tot as $k => $x ) foreach ( array( 'sum', 'lsum' ) as $s ) $tot[ $k ][ $s ] = implode( ' + ', array_map( function ( $c, $v ) { return cbm_money( $v, $c ); }, array_keys( $x[ $s ] && $tot[ $k ][ $s ] ? $x[ $s ] : array() ), $tot[ $k ][ $s ] ? $x[ $s ] : array() ) );
	return $tot;
}

/* ---------- the app ---------- */
add_filter( 'cbm_boot', function ( $b ) { $b['outcomes'] = cbm_oc_on() ? 1 : 0; return $b; } );
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/outcomes', array( 'methods' => 'GET', 'callback' => 'cbm_oc_r_batch', 'permission_callback' => 'cbm_can' ) );
	register_rest_route( 'cbmail/v1', '/outcomes/report', array( 'methods' => 'GET', 'callback' => 'cbm_oc_r_report', 'permission_callback' => 'cbm_can' ) );
} );
/** GET /outcomes?batch=ID → totals and each outcome with the steps that led to it. */
function cbm_oc_r_batch( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $id = (int) $req['batch']; $amt = cbm_can_amounts();
	$links = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT links FROM {$t['b']} WHERE id = %d", $id ) ), true );
	$ppl = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name, email, kind, sent_at, first_open FROM {$t['m']} WHERE batch_id = %d", $id ), ARRAY_A ) as $m ) $ppl[ (int) $m['id'] ] = $m;
	$items = array(); $z = function ( $d ) { return $d ? $d . 'Z' : null; };
	foreach ( cbm_signals( 'outcome', $id ) as $r ) {
		$m = $ppl[ (int) $r['msg_id'] ] ?? null; $d = (array) json_decode( (string) $r['data'], true ); $all = $m && 'all' === $m['kind'];
		$items[] = array(
			'id' => (int) $r['id'], 'msg' => (int) $r['msg_id'], 'who' => $m && ! $all ? ( '' !== trim( $m['name'] ) ? $m['name'] : $m['email'] ) : $r['email'], 'email' => $m && ! $all ? $m['email'] : $r['email'],
			'other' => ! empty( $d['other'] ) && ! $all ? $r['email'] : '', 'type' => $r['type'], 'label' => $r['label'], 'source' => cbm_oc_source_name( $r['source'] ), 'direct' => (int) $r['direct'], 'auto' => ! empty( $d['auto'] ), 'status' => $r['status'],
			'amount' => $amt && null !== $r['amount'] ? cbm_money( $r['amount'], $r['currency'] ) : '', 'at' => $z( $r['created_at'] ), 'sent' => $m ? $z( $m['sent_at'] ) : null,
			'open' => $m && $m['first_open'] && $m['first_open'] <= $r['created_at'] ? $z( $m['first_open'] ) : null, 'click' => $z( $d['click_at'] ?? '' ), 'link' => (string) ( $links[ $d['link'] ?? -1 ] ?? '' ),
		);
	}
	$tot = cbm_outcome_totals( $id );
	return array( 'items' => $items, 'totals' => (object) cbm_oc_strip( $tot[ $id ] ?? array() ), 'types' => cbm_oc_types(), 'on' => cbm_oc_on(), 'days' => (int) cbm_oc_opts()['window'] );
}
function cbm_oc_source_name( $s ) {
	$p = cbm_oc_providers(); $b = preg_replace( '/^(api|hook)-/', '', $s );
	return isset( $p[ $s ] ) ? $p[ $s ][0] : ( $b !== $s ? ucwords( str_replace( array( '-', '_' ), ' ', $b ) ) : $s );
}
/** GET /outcomes/report?days=N → totals per kind and the emails that led to something. */
function cbm_oc_r_report( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $days = in_array( (int) $req['days'], array( 1, 7, 30, 90, 365 ), true ) ? (int) $req['days'] : 30;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT o.batch_id FROM ' . cbm_sig_t( 'outcome' ) . " o JOIN {$t['b']} b ON b.id = o.batch_id WHERE b.created_at >= %s AND o.created_at >= %s AND " . cbm_not_test_sql( 'b' ), $f = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), $f ) );
	$per = cbm_outcome_totals( $ids ); $sum = array(); $em = array();
	foreach ( $per as $b => $ty ) foreach ( $ty as $k => $x ) {
		$s = $sum[ $k ] ?? array( 'n' => 0, 'people' => 0, 'likely' => 0, 'sum' => array(), 'lsum' => array() );
		foreach ( array( 'n', 'people', 'likely' ) as $q ) $s[ $q ] += $x[ $q ];
		foreach ( array( 'sum', 'lsum' ) as $q ) foreach ( $x[ $q ] as $c => $v ) $s[ $q ][ $c ] = ( $s[ $q ][ $c ] ?? 0 ) + $v;
		$sum[ $k ] = $s;
	}
	if ( $per ) foreach ( $wpdb->get_results( "SELECT b.id, b.subject, b.created_at, SUM(m.kind <> 'all') n, SUM(m.kind <> 'all' AND m.opens > 0) opened, SUM(m.kind <> 'all' AND m.opens = 0 AND m.uopens > 0) maybe, SUM(m.kind <> 'all' AND m.clicks > 0) clicked FROM {$t['b']} b JOIN {$t['m']} m ON m.batch_id = b.id WHERE b.id IN (" . implode( ',', array_map( 'intval', array_keys( $per ) ) ) . ') GROUP BY b.id ORDER BY b.id DESC LIMIT 25', ARRAY_A ) as $r )
		$em[] = array( 'id' => (int) $r['id'], 'subject' => $r['subject'], 'date' => $r['created_at'] . 'Z', 'n' => (int) $r['n'], 'opened' => (int) $r['opened'], 'maybe' => (int) $r['maybe'], 'clicked' => (int) $r['clicked'], 'totals' => cbm_oc_strip( $per[ (int) $r['id'] ] ) );
	return array( 'totals' => (object) cbm_oc_strip( $sum ), 'emails' => $em, 'types' => cbm_oc_types() );
}
// The activity feed lines are made in activity.php, where its filters work; mod-outcomes.js draws them.

foreach ( array( 'givewp', 'woo', 'civi', 'forms', 'stripe', 'hooks', 'setup' ) as $cbm_f ) if ( is_file( __DIR__ . "/outcomes-$cbm_f.php" ) ) require_once __DIR__ . "/outcomes-$cbm_f.php";
