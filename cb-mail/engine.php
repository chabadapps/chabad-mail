<?php
/**
 * The tracking engine: decides what one picture load or link request most likely was.
 *
 * Classes (cbm_event.class) and the older three-way verdict:
 *   human      likely a person                                           → human
 *   confirmed  a link followed by something the person confirmed         → human
 *   proxy      the mail company's image proxy (Gmail, Yahoo) showed it   → unsure
 *   prefetch   Apple privacy protection loaded it, reading time unknown  → unsure
 *   possible   could be either                                           → unsure
 *   likelyauto several signs of a program                                → auto
 *   auto       a program that shows what it is                           → auto
 *
 * The knowledge (names, networks, points) is in engine-rules.php; cbm_engine_judge() below only combines it and has no
 * side effects, so events can be judged again at any time. All reasons are kept with the event (cbm_event.why).
 * An event is judged when it arrives (provisional, final = 0) and again after the check time (track.php).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'CBM_ENGINE', '4.0' ); // raise when the logic in this file changes

function cbm_rules( $k = null ) {
	static $r = null;
	if ( null === $r ) $r = apply_filters( 'cbm_engine_rules', require __DIR__ . '/engine-rules.php' );
	return null === $k ? $r : ( $r[ $k ] ?? array() );
}
/** Version stored with each event (up to 16 letters): engine / scanners.bots.proxies.apple.cloud.points. */
function cbm_engine_ver() {
	$v = array(); foreach ( array( 'scanners', 'bots', 'proxies', 'apple', 'cloud', 'points' ) as $k ) $v[] = (int) ( cbm_rules( $k )['v'] ?? 0 );
	return substr( CBM_ENGINE . '/' . implode( '.', $v ), 0, 16 );
}

/** Tracking tests (lab.php) never count anywhere: add this to every query that counts emails, opens or clicks. */
function cbm_not_test_sql( $b = 'b' ) { return ( '' !== $b ? $b . '.' : '' ) . "mailtype <> 'test'"; }

function cbm_verdict_of( $class ) {
	$m = array( 'human' => 'human', 'confirmed' => 'human', 'proxy' => 'unsure', 'prefetch' => 'unsure', 'possible' => 'unsure', 'likelyauto' => 'auto', 'auto' => 'auto' );
	return $m[ $class ] ?? '';
}
/** Class of an event row; events from before the classes existed show what they were judged then. */
function cbm_class_of( $e ) {
	if ( ! empty( $e['class'] ) ) return $e['class'];
	$m = array( 'human' => 'human', 'unsure' => 'possible', 'auto' => 'auto' );
	return $m[ (string) ( $e['verdict'] ?? '' ) ] ?? '';
}
function cbm_class_sql( $e = 'e' ) { return "IF($e.class <> '', $e.class, CASE $e.verdict WHEN 'human' THEN 'human' WHEN 'unsure' THEN 'possible' WHEN 'auto' THEN 'auto' ELSE '' END)"; }
/** Words for the screen: [ short label, what it means ]. $type = open | click, $app = observed mail app if known. */
function cbm_class_words( $class, $type = 'open', $app = '' ) {
	$click = 'click' === $type;
	switch ( $class ) {
		case 'human':      return $click ? array( 'Likely click', 'Nothing about this link request looks automatic.' ) : array( 'Likely open', 'The pictures loaded the way they do when a person opens an email.' );
		case 'confirmed':  return array( 'Confirmed', 'The person confirmed something right after this.' );
		case 'proxy':      $y = 'Yahoo Mail' === $app ? 'Yahoo Mail' : 'Gmail'; return array( 'Opened through ' . $y . '’s image proxy', 'The email was probably displayed. It does not prove that someone read it, and ' . $y . ' keeps a copy of the pictures, so opening it again may not show up.' );
		case 'prefetch':   return array( 'Apple privacy protection', 'Actual opening time unknown. Apple Mail can load pictures by itself, whether or not the email is opened.' );
		case 'possible':   return $click ? array( 'Possible click', 'Could be a person or an automatic check.' ) : array( 'Apple Mail' === $app ? 'Possible Apple Mail activity' : 'Possible open', 'Could be a person or an automatic check.' );
		case 'likelyauto': return array( 'Likely automated', 'Several signs together point to a program.' );
		case 'auto':       return array( 'Automated', 'A security check, robot or preview.' );
	}
	return array( '', '' );
}

/* ---------- networks ---------- */
function cbm_ip_bin( $ip ) { $b = @inet_pton( (string) $ip ); return false === $b ? '' : ( 4 === strlen( $b ) ? str_repeat( "\0", 10 ) . "\xff\xff" . $b : $b ); }
/** [first, last] address of a range, 16 bytes each. */
function cbm_net_range( $cidr ) {
	list( $ip, $n ) = array_pad( explode( '/', trim( $cidr ), 2 ), 2, null );
	$b = cbm_ip_bin( $ip ); if ( '' === $b ) return null;
	$v4 = false === strpos( $ip, ':' ); $n = null === $n ? 128 : (int) $n + ( $v4 ? 96 : 0 );
	if ( $n < 0 || $n > 128 ) return null;
	$mask = ''; for ( $i = 0; $i < 16; $i++ ) { $k = max( 0, min( 8, $n - 8 * $i ) ); $mask .= chr( ( 0xff << ( 8 - $k ) ) & 0xff ); }
	return array( $b & $mask, $b | ~$mask );
}
function cbm_in_nets( $ip, $nets ) {
	$b = cbm_ip_bin( $ip ); if ( '' === $b ) return false;
	static $c = array();
	foreach ( (array) $nets as $n ) { $r = $c[ $n ] ?? ( $c[ $n ] = cbm_net_range( $n ) ); if ( $r && strcmp( $b, $r[0] ) >= 0 && strcmp( $b, $r[1] ) <= 0 ) return true; }
	return false;
}
function cbm_relay_file() { return CBM_FILES . '/geo/relay.bin'; }
/** Is this address one of Apple's relay addresses? 2 = in Apple's own list, 1 = in a network Apple uses among others, 0 = no. */
function cbm_apple_net( $ip, $asn = 0, $host = '' ) {
	if ( '' === (string) $ip ) return 0;
	$A = cbm_rules( 'apple' );
	if ( in_array( (int) $asn, $A['asn'], true ) || ( '' !== (string) $host && preg_match( $A['host'], $host ) ) ) return 2;
	static $c = array(), $fh = null, $n = 0;
	if ( isset( $c[ $ip ] ) ) return $c[ $ip ];
	if ( null === $fh ) { $fh = is_file( cbm_relay_file() ) ? @fopen( cbm_relay_file(), 'rb' ) : false; $n = $fh ? intdiv( (int) filesize( cbm_relay_file() ), 32 ) : 0; }
	if ( $n ) { // sorted [first, last] pairs
		$b = cbm_ip_bin( $ip ); $lo = 0; $hi = $n - 1; $in = 0;
		while ( '' !== $b && $lo <= $hi ) {
			$mid = ( $lo + $hi ) >> 1; fseek( $fh, $mid * 32 ); $r = (string) fread( $fh, 32 );
			if ( strcmp( $b, substr( $r, 0, 16 ) ) < 0 ) $hi = $mid - 1; elseif ( strcmp( $b, substr( $r, 16 ) ) > 0 ) $lo = $mid + 1; else { $in = 2; break; }
		}
		if ( $in ) return $c[ $ip ] = 2;
	}
	return $c[ $ip ] = cbm_in_nets( $ip, $A['broad'] ) ? 1 : 0;
}
/** Apple's published list of relay addresses → a small sorted file. Weekly, with the city database (same switch). Nothing about readers is sent. */
function cbm_relay_refresh( $force = false ) {
	if ( function_exists( 'cbm_geo_on' ) && ! cbm_geo_on() ) return 'off';
	$f = cbm_relay_file();
	if ( ! $force && is_file( $f ) && filemtime( $f ) > time() - 6 * DAY_IN_SECONDS ) return 'current';
	if ( ! is_dir( dirname( $f ) ) ) wp_mkdir_p( dirname( $f ) );
	$csv = $f . '.csv';
	$r = wp_remote_get( 'https://mask-api.icloud.com/egress-ip-ranges.csv', array( 'timeout' => 120, 'stream' => true, 'filename' => $csv ) );
	$ok = ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) && @filesize( $csv ) > 100000;
	if ( $ok ) $ok = cbm_relay_build( $csv, $f );
	@unlink( $csv );
	return $ok ? 'updated' : 'failed';
}
function cbm_relay_build( $csv, $f ) {
	$h = fopen( $csv, 'rb' ); if ( ! $h ) return false;
	$L = array();
	while ( false !== ( $line = fgets( $h ) ) ) { $r = cbm_net_range( strtok( $line, ',' ) ); if ( $r ) $L[] = $r[0] . $r[1]; }
	fclose( $h );
	if ( count( $L ) < 1000 ) return false; // not the list we expect: keep the old one
	sort( $L, SORT_STRING );
	$out = ''; $a = substr( $L[0], 0, 16 ); $z = substr( $L[0], 16 );
	$next = function ( $b ) { for ( $i = 15; $i >= 0; $i-- ) { if ( "\xff" !== $b[ $i ] ) { $b[ $i ] = chr( ord( $b[ $i ] ) + 1 ); break; } $b[ $i ] = "\0"; } return $b; };
	foreach ( $L as $p ) {
		$s = substr( $p, 0, 16 ); $e = substr( $p, 16 );
		if ( strcmp( $s, $next( $z ) ) <= 0 ) { if ( strcmp( $e, $z ) > 0 ) $z = $e; } else { $out .= $a . $z; $a = $s; $z = $e; } // ranges that touch become one
	}
	$out .= $a . $z;
	return false !== file_put_contents( $f . '.new', $out ) && rename( $f . '.new', $f );
}
add_action( 'cbm_geo_weekly', 'cbm_relay_refresh' );
add_action( 'cbm_geo_first', 'cbm_relay_refresh' );

/** 'scan' = an email-security service, 'cloud' = a data center (not a home or office line), '' = nothing known. */
function cbm_host_kind( $host, $asn = 0, $isp = '', $ip = '' ) {
	$S = cbm_rules( 'scanners' ); $C = cbm_rules( 'cloud' );
	if ( ( '' !== (string) $host && preg_match( $S['host'], $host ) ) || ( '' !== (string) $isp && preg_match( $S['isp'], $isp ) ) || ( '' !== (string) $ip && cbm_in_nets( $ip, $S['nets'] ) ) ) return 'scan';
	if ( ( '' !== (string) $host && preg_match( $C['host'], $host ) ) || in_array( (int) $asn, $C['asn'], true ) ) return 'cloud';
	return '';
}
function cbm_bot_ua( $ua ) { return '' === (string) $ua || preg_match( cbm_rules( 'scanners' )['ua'], $ua ) || preg_match( cbm_rules( 'bots' )['ua'], $ua ) || preg_match( cbm_rules( 'bots' )['preview'], $ua ); }

/* ---------- the recipient's mail provider (from the address; says nothing about the app they read with) ---------- */
function cbm_provider_names() { return array( 'gmail' => 'Gmail', 'workspace' => 'Google Workspace', 'icloud' => 'iCloud Mail', 'outlook' => 'Outlook.com', 'm365' => 'Microsoft 365', 'yahoo' => 'Yahoo Mail', 'proton' => 'Proton Mail', 'other' => 'Other' ); }
/** [ 'id' => gmail|workspace|icloud|outlook|m365|yahoo|proton|other|'' , 'label', 'gate' => security service in front ('' = none known) ].
 *  '' = not looked up yet. DNS is asked only when $lookup and after the answer was sent (or in a background job); kept 30 days. */
function cbm_provider( $email, $lookup = false ) {
	static $c = null, $rev = null;
	$M = cbm_rules( 'mx' ); $N = cbm_provider_names();
	if ( null === $rev ) { $rev = array(); foreach ( $M['domains'] as $id => $ds ) foreach ( $ds as $d ) $rev[ $d ] = $id; }
	$d = strtolower( substr( (string) strrchr( (string) $email, '@' ), 1 ) );
	if ( '' === $d ) return array( 'id' => '', 'label' => '', 'gate' => '' );
	if ( isset( $rev[ $d ] ) ) return array( 'id' => $rev[ $d ], 'label' => $N[ $rev[ $d ] ], 'gate' => '' );
	if ( null === $c ) $c = (array) get_option( 'cbm_mx', array() );
	$x = $c[ $d ] ?? null;
	if ( $lookup && ( ! $x || $x[2] < time() - 30 * DAY_IN_SECONDS ) && function_exists( 'dns_get_record' ) && preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $d ) && ! preg_match( '/(^|\.)(example\.(org|com|net)|test|invalid|localhost)$/', $d ) ) {
		$id = 'other'; $gate = ''; $mx = @dns_get_record( $d, DNS_MX ); $mx = is_array( $mx ) ? $mx : array();
		usort( $mx, function ( $a, $b ) { return $a['pri'] <=> $b['pri']; } );
		foreach ( $mx as $r ) foreach ( $M['list'] as $m ) if ( preg_match( $m[0], strtolower( rtrim( (string) $r['target'], '.' ) ) ) ) { if ( '' !== $m[1] ) $id = $m[1]; $gate = $m[2]; break 2; }
		$x = array( $id, $gate, $mx ? time() : time() - 23 * DAY_IN_SECONDS ); // no answer: ask again in a week
		$c = array( $d => $x ) + (array) get_option( 'cbm_mx', array() );
		if ( count( $c ) > 3000 ) $c = array_slice( $c, 0, 3000, true );
		update_option( 'cbm_mx', $c, false );
	}
	return $x ? array( 'id' => $x[0], 'label' => $N[ $x[0] ] ?? 'Other', 'gate' => $x[1] ) : array( 'id' => '', 'label' => '', 'gate' => '' );
}

/* ---------- the mail app or browser that made the request (from the request; says nothing about the address) ---------- */
/** [ 'app' => name or '', 'sure' => bool ]. An app is never assumed to be the only one a person uses. */
function cbm_observed( $e ) {
	$ua = trim( (string) ( $e['ua'] ?? '' ) ); $P = cbm_rules( 'proxies' ); $A = cbm_rules( 'apple' );
	if ( preg_match( $P['gmail'], $ua ) ) return array( 'app' => 'Gmail', 'sure' => true );
	if ( preg_match( $P['yahoo'], $ua ) ) return array( 'app' => 'Yahoo Mail', 'sure' => true );
	if ( preg_match( $P['gmail_pre'], $ua ) ) return array( 'app' => 'Gmail', 'sure' => false );
	if ( preg_match( '/ms-office|MSOffice|Microsoft Outlook|OneOutlook|Outlook-(iOS|Android)/i', $ua ) ) return array( 'app' => 'Outlook', 'sure' => true );
	if ( preg_match( '/Thunderbird\//', $ua ) ) return array( 'app' => 'Thunderbird', 'sure' => true );
	if ( 'open' !== ( $e['type'] ?? 'open' ) ) return array( 'app' => '', 'sure' => false ); // a click shows the browser, not the mail app
	$net = cbm_apple_net( $e['ip'] ?? '', $e['asn'] ?? 0, $e['host'] ?? '' );
	if ( preg_match( $A['bare'], $ua ) ) return array( 'app' => 'Apple Mail', 'sure' => $net > 1 );
	if ( preg_match( $A['mail'], $ua ) ) return array( 'app' => 'Apple Mail', 'sure' => false ); // some other apps look the same
	$ref = strtolower( (string) parse_url( (string) ( $e['ref'] ?? '' ), PHP_URL_HOST ) );
	if ( preg_match( '/(^|\.)outlook\.(live|office|office365)\.com$|^outlook\.cloud\.microsoft$/', $ref ) ) return array( 'app' => 'Outlook', 'sure' => true );
	return array( 'app' => '', 'sure' => false );
}

/* ---------- judging ---------- */
function cbm_secs( $n ) { return $n <= 1 ? 'a second' : (int) $n . ' seconds'; }
function cbm_ago( $s ) { $s = max( 0, (int) $s ); return $s < 120 ? cbm_secs( $s ) : ( $s < 7200 ? round( $s / 60 ) . ' minutes' : ( $s < 172800 ? round( $s / 3600 ) . ' hours' : round( $s / 86400 ) . ' days' ) ); }

/** Everything around one event that the engine needs, read from the database. */
function cbm_engine_ctx( $ev, $lookup = false ) {
	global $wpdb;
	$t  = cbm_t();
	$at = strtotime( $ev['created_at'] . ' UTC' );
	$utc = function ( $s ) { return gmdate( 'Y-m-d H:i:s', $s ); };
	$cols = 'e.id, e.msg_id, e.type, e.link_index, e.url, e.ua, e.ip, e.host, e.isp, e.method, e.hdr, e.created_at';
	// this person's own copy: what else happened around this moment, and earlier picture loads
	$own  = $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM {$t['e']} e WHERE e.msg_id = %d AND e.id <> %d AND e.type IN ('open','click') AND e.created_at BETWEEN %s AND %s ORDER BY e.id DESC LIMIT 200",
		$ev['msg_id'], $ev['id'], $utc( $at - 172800 ), $utc( $at + 120 ) ), ARRAY_A );
	// other emails, same network address, within 15 seconds (only when the address is known: many people can share one)
	$near = '' === (string) $ev['ip'] ? array() : $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.msg_id, e.type, e.ua, m.email, m.batch_id FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id
		WHERE e.created_at BETWEEN %s AND %s AND e.ip = %s AND e.msg_id <> %d AND e.type = %s LIMIT 60", $utc( $at - 15 ), $utc( $at + 15 ), $ev['ip'], $ev['msg_id'], $ev['type'] ), ARRAY_A );
	$conf = array();
	if ( 'click' === $ev['type'] && function_exists( 'cbm_sig_t' ) ) { // a button response within 30 minutes, or a donation, registration… within 2 hours after this link
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sig_t( 'response' ) . ' WHERE msg_id = %d AND created_at BETWEEN %s AND %s', $ev['msg_id'], $utc( $at - 5 ), $utc( $at + 1800 ) ) ) ) $conf[] = 'an answer';
		$o = $wpdb->get_var( $wpdb->prepare( 'SELECT label FROM ' . cbm_sig_t( 'outcome' ) . " WHERE batch_id = %d AND msg_id = %d AND direct = 1 AND status = 'confirmed' AND created_at BETWEEN %s AND %s LIMIT 1", $ev['batch_id'] ?? 0, $ev['msg_id'], $utc( $at - 5 ), $utc( $at + 7200 ) ) );
		if ( null !== $o ) $conf[] = '' !== $o ? $o : 'a confirmed result';
	}
	return array( 'own' => $own, 'near' => $near, 'confirmed' => $conf, 'provider' => cbm_provider( $ev['email'] ?? '', $lookup ), 'nlinks' => (int) ( $ev['nlinks'] ?? 0 ) );
}

/** A request that shows by itself that no person made it: [ why ] or ''. */
function cbm_engine_known( $r ) {
	$ua = trim( (string) $r['ua'] ); $S = cbm_rules( 'scanners' ); $B = cbm_rules( 'bots' ); $P = cbm_rules( 'proxies' );
	$h  = (array) json_decode( (string) ( $r['hdr'] ?? '' ), true ); $m = strtoupper( (string) ( $r['method'] ?? '' ) );
	if ( preg_match( $P['gmail'], $ua ) || preg_match( $P['yahoo'], $ua ) ) return '';
	if ( '' !== $m && 'GET' !== $m ) return 'It only asked whether the address exists (' . substr( $m, 0, 7 ) . '), which browsers do not do when a person opens or clicks something';
	if ( ! empty( $h['purpose'] ) ) return 'A program loading it in advance (“' . $h['purpose'] . '”), before anyone asked for it';
	if ( '' !== $ua && preg_match( $S['ua'], $ua ) ) return 'It names itself as an email-security service';
	if ( '' !== $ua && preg_match( $B['preview'], $ua ) ) return 'A chat or social app making a link preview';
	if ( '' !== $ua && preg_match( $B['ua'], $ua ) ) return 'The browser name says it is an automatic program';
	if ( 'scan' === cbm_host_kind( $r['host'] ?? '', $r['asn'] ?? 0, $r['isp'] ?? '', $r['ip'] ?? '' ) ) return 'From an email-security service’s network (' . ( ! empty( $r['host'] ) ? $r['host'] : ( ! empty( $r['isp'] ) ? $r['isp'] : 'known addresses' ) ) . ')';
	return '';
}

/**
 * Judge one event. $ev = the event row plus sent_ref (when this person's copy really went out), email, nlinks.
 * → [ 'class', 'reason' (one line), 'signs' => [ [ kind, points, text ], … ], 'score' ]
 */
function cbm_engine_judge( $ev, $ctx ) {
	$W  = cbm_rules( 'points' ); $P = cbm_rules( 'proxies' ); $A = cbm_rules( 'apple' ); $C = cbm_rules( 'cloud' );
	$ua = trim( (string) $ev['ua'] ); $ip = (string) $ev['ip']; $host = (string) $ev['host']; $asn = (int) ( $ev['asn'] ?? 0 ); $isp = (string) ( $ev['isp'] ?? '' );
	$h  = (array) json_decode( (string) ( $ev['hdr'] ?? '' ), true );
	$at = strtotime( $ev['created_at'] . ' UTC' ); $age = $at - strtotime( $ev['sent_ref'] . ' UTC' );
	$click = 'click' === $ev['type']; $prov = $ctx['provider'];
	$signs = array();
	$add  = function ( $kind, $key, $text ) use ( &$signs, $W ) { $signs[] = array( $kind, (int) ( $W[ $key ] ?? 0 ), $text ); };
	$done = function ( $class, $reason ) use ( &$signs ) { return array( 'class' => $class, 'reason' => $reason, 'signs' => $signs, 'score' => array_sum( array_column( $signs, 1 ) ) ); };

	if ( $click && $ctx['confirmed'] ) return $done( 'confirmed', 'Confirmed: right after this the person completed ' . $ctx['confirmed'][0] );
	$known = cbm_engine_known( $ev );
	if ( $known ) return $done( 'auto', $known );

	$net = cbm_apple_net( $ip, $asn, $host );
	if ( ! $click ) {
		if ( preg_match( $P['gmail'], $ua ) ) {
			if ( ( '' !== $host && ! preg_match( $P['google_net'], $host ) ) || ( $asn && ! in_array( $asn, $P['google_asn'], true ) ) ) return $done( 'possible', 'It says it is Gmail’s image proxy, but the address is not Google’s' );
			return $done( 'proxy', 'Gmail’s image proxy loaded the pictures' . ( $age < 5 ? ' within seconds of sending' : '' ) . '. The email was probably displayed; that does not prove someone read it' . ( in_array( $prov['id'], array( 'icloud', 'outlook', 'yahoo' ), true ) ? ' (a ' . $prov['label'] . ' address read or forwarded through Gmail)' : '' ) );
		}
		if ( preg_match( $P['yahoo'], $ua ) ) return $done( 'proxy', 'Yahoo Mail’s image proxy loaded the pictures. The email was probably displayed; that does not prove someone read it' );
		if ( preg_match( $P['gmail_pre'], $ua ) && ( preg_match( $P['gmail_pre_ref'], (string) ( $ev['ref'] ?? '' ) ) || preg_match( $P['google_net'], $host ) || in_array( $asn, $P['google_asn'], true ) ) )
			return $done( 'likelyauto', 'Gmail loading the pictures ahead of time, before the email is opened' );
		if ( preg_match( $P['other'], $ua ) ) return $done( 'proxy', 'A mail service’s image proxy loaded the pictures. The email was probably displayed; that does not prove someone read it' );
		if ( '' !== $isp && preg_match( $P['proton_isp'], $isp ) ) return $done( 'possible', 'Proton Mail’s servers loaded the pictures. They do this both in advance and when the email is opened' );
		if ( preg_match( $A['bare'], $ua ) ) {
			if ( 2 === $net ) return $done( 'prefetch', 'Apple privacy protection, actual opening time unknown. The pictures came through Apple’s relay, which loads them whether or not the email is read' );
			if ( 1 === $net ) return $done( 'prefetch', 'Probably Apple privacy protection, actual opening time unknown (a network Apple’s relay uses)' );
			return $done( 'possible', 'Possible Apple Mail activity. The browser name is as short as Apple’s privacy protection makes it, but the address is not known to be Apple’s, so this is not certain' );
		}
		if ( $net && ( preg_match( $A['mail'], $ua ) || ! preg_match( '/(Safari|Chrome|Firefox)\//', $ua ) ) ) return $done( 'possible', 'Possible Apple Mail activity through Apple’s relay. It may have loaded the pictures by itself' );
	}

	/* no single answer: add up the signs */
	if ( '' === $ua ) $add( 'browser', 'noua', 'No browser name, which is unusual for a person' );
	elseif ( preg_match( '/MSIE [4-9]\.|Chrome\/([1-6]?\d)\.|Firefox\/([1-5]?\d)\./', $ua ) && ! preg_match( '/ms-office|MSOffice|Outlook/i', $ua ) ) $add( 'browser', 'oldbrowser', 'A browser many years old, often used by programs' );
	else $add( 'browser', 'browser', 'An ordinary browser or mail app (programs can pretend to be one)' );

	$kind = cbm_host_kind( $host, $asn, $isp, $ip );
	if ( $net ) $add( 'network', 'net_unknown', 'Through Apple’s private relay, so the network says little' );
	elseif ( 'cloud' === $kind ) {
		$ms = in_array( $asn, $C['ms'], true ) || preg_match( '/azure|cloudapp|msedge/', $host );
		if ( $ms ) $add( 'network', 'net_ms', 'From Microsoft’s network, where Outlook’s automatic link and picture checks run' . ( in_array( $prov['id'], array( 'outlook', 'm365' ), true ) ? ' (this address is on ' . $prov['label'] . ')' : '' ) );
		else $add( 'network', 'net_cloud', 'From a data center (' . ( '' !== $host ? $host : $isp ) . '): a program, a VPN or a company network' );
	}
	elseif ( '' === $ip || ( '' === $host && ! $asn ) ) $add( 'network', 'net_unknown', 'Nothing is known about the network' );
	else $add( 'network', 'net_real', 'An ordinary internet connection' . ( '' !== $isp ? ' (' . $isp . ')' : '' ) );

	if ( '' !== (string) ( $ev['lang'] ?? '' ) ) $add( 'request', 'lang', 'The browser sent a language' );
	if ( $click && empty( $h['relay'] ) ) {
		if ( '?1' === ( $h['user'] ?? '' ) ) $add( 'request', 'user_nav', 'The browser says a person started it' );
		elseif ( ! empty( $h['tls'] ) && empty( $h['mode'] ) && preg_match( '/Chrome\/(\d+)/', $ua, $m ) && (int) $m[1] >= 80 && ! preg_match( '/; wv\)/', $ua ) ) $add( 'request', 'no_nav', 'It says it is Chrome but leaves out what Chrome always sends' );
	} elseif ( 'image' === ( $h['dest'] ?? '' ) ) $add( 'request', 'image_dest', 'Loaded as a picture inside a page' );

	// time since this person's copy went out: a hint only, people do open mail from a notification
	$after = $age < 0 ? 'before the mail service had even confirmed it' : cbm_ago( $age ) . ' after sending';
	if ( $click ) { foreach ( array( 3 => 'click_3', 20 => 'click_20', 60 => 'click_60' ) as $s => $k ) if ( $age < $s ) { $add( 'timing', $k, 'Very soon: ' . $after ); break; } }
	else foreach ( array( 2 => 'open_2', 5 => 'open_5' ) as $s => $k ) if ( $age < $s ) { $add( 'timing', $k, 'Very soon: ' . $after ); break; }
	if ( $age >= 600 ) $add( 'later', 'later', cbm_ago( $age ) . ' after sending' );
	if ( $age < 60 && '' !== $prov['gate'] ) $add( 'timing', 'gate_fast', 'Mail for this address goes through ' . $prov['gate'] . ', which tests links and pictures right away' );

	// what else happened with this same copy of the email
	$same = function ( $r ) use ( $ip, $ua ) { return '' !== $ip ? $r['ip'] === $ip : ( '' === (string) $r['ip'] && $r['ua'] === $ua ); };
	$gap  = function ( $r ) use ( $at ) { return strtotime( $r['created_at'] . ' UTC' ) - $at; };
	$comp = false; $shown = false; $back = false; $links = array(); $times = array( $at );
	foreach ( $ctx['own'] as $r ) {
		$g = $gap( $r ); $s = $same( $r );
		if ( $s && abs( $g ) <= 120 && ! $comp && ( cbm_engine_known( $r ) || ( 'click' === $r['type'] && $r['url'] && cbm_skip_url( $r['url'] ) && abs( $g ) <= 15 ) ) ) $comp = true;
		if ( 'open' === $r['type'] && $g < 0 && ! cbm_engine_known( $r ) ) $shown = true;
		if ( $s && $g < -120 && ! cbm_engine_known( $r ) ) $back = true;
		if ( $click && 'click' === $r['type'] && abs( $g ) <= 10 && (string) $r['link_index'] !== (string) $ev['link_index'] && ( $s || $r['ua'] === $ua ) ) { $links[ (string) $r['link_index'] ] = 1; $times[] = $at + $g; }
	}
	if ( $click && $ev['url'] && cbm_skip_url( $ev['url'] ) ) $add( 'link', 'banner', 'A link in a security banner that people almost never click' );
	if ( $comp ) $add( 'companion', 'companion', 'The same address ran an automatic check of this email within two minutes' );
	if ( $shown && $click ) $add( 'history', 'shown', 'The pictures in this email had loaded before' );
	if ( $back ) $add( 'history', 'back', 'The same connection came back to this email at a different time' );
	if ( $links ) {
		$n = count( $links ) + 1; $span = max( $times ) - min( $times ); $all = $n >= 3 && $ctx['nlinks'] && $n >= $ctx['nlinks'];
		$add( 'burst', $n >= 5 || $all ? 'burst_5' : ( $n >= 3 ? 'burst_3' : 'burst_2' ), ( $all ? 'Every link' : $n . ' different links' ) . ' within ' . cbm_secs( $span ) );
		if ( $n >= 3 && $span <= 2 ) $add( 'burst', 'burst_second', 'Faster than a person can click' );
	}
	// other emails from the same address in the same seconds: a shared connection is not the same person
	if ( $ctx['near'] ) {
		$sameua = array_filter( $ctx['near'], function ( $r ) use ( $ua ) { return $r['ua'] === $ua; } ); $me = strtolower( (string) ( $ev['email'] ?? '' ) );
		$mine = array_filter( $sameua, function ( $r ) use ( $me, $ev ) { return '' !== $me && strtolower( $r['email'] ) === $me && (int) $r['batch_id'] !== (int) ( $ev['batch_id'] ?? 0 ); } );
		$n = count( array_unique( array_column( $sameua, 'msg_id' ) ) );
		if ( $click && $mine ) $add( 'others', 'same_reader', 'Links in several emails to this person within seconds, the way a scanner follows links in quoted text' );
		elseif ( $n >= 3 ) $add( 'others', 'shared_3', 'The same address and browser touched ' . ( $n + 1 ) . ' different emails within 15 seconds' );
		else $add( 'others', 'shared_1', 'Another email was used from the same internet connection (this can simply be a shared one)' );
	}

	$score = array_sum( array_column( $signs, 1 ) );
	$minus = array_filter( $signs, function ( $s ) { return $s[1] < 0; } ); $plus = array_filter( $signs, function ( $s ) { return $s[1] > 0; } );
	usort( $minus, function ( $a, $b ) { return $a[1] <=> $b[1]; } ); usort( $plus, function ( $a, $b ) { return $b[1] <=> $a[1]; } );
	$txt = function ( $L, $n ) { return implode( '. ', array_map( function ( $s ) { return $s[2]; }, array_slice( $L, 0, $n ) ) ); };
	if ( $score <= $W['auto'] && count( array_unique( array_column( $minus, 0 ) ) ) >= 2 ) return $done( 'likelyauto', $txt( $minus, 2 ) );
	if ( $score >= $W['human'] ) {
		$app = cbm_observed( $ev )['app']; $c = $app ? $app : cbm_client( $ua );
		return $done( 'human', ( $click ? 'Link opened' : 'Pictures loaded' ) . ( $c ? ' (' . $c . ')' : '' ) . ' ' . $after . ( $minus ? '. ' . $txt( $minus, 1 ) . ', but the other signs look like a person' : ', with no sign of an automatic check' ) );
	}
	return $done( 'possible', 'Could be a person or an automatic check. ' . ( $minus ? $txt( $minus, 2 ) : $txt( $plus, 1 ) ) );
}
