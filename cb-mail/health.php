<?php
/**
 * Sender health (administrators): is email from each From address set up well, does tracking work, how did sending go lately.
 * - Records in DNS only say "record found". "Passed" is said only after a real copy arrived in one of your own mailboxes and the headers
 *   there said so (placement.php sends and reads that copy).
 * - No scores. Every line is Healthy, Needs attention, Insufficient data or Configuration issue, with what to change.
 * - Everything is kept in option cbm_health and looked at again once a day, one small piece at a time; GET /health never waits for the network.
 * - The administrator gets an email only when something that worked stops working (seen twice), never on Shabbat or in quiet hours.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_health() { $o = get_option( 'cbm_health', array() ); $o = is_array( $o ) ? $o : array(); return $o + array( 'addr' => array(), 'base' => array(), 'q' => array(), 'known' => null, 'pend' => array(), 'next' => 0, 'mail' => 1 ); }
function cbm_health_put( $o ) { update_option( 'cbm_health', $o, false ); }
function cbm_health_from() { $o = array(); foreach ( cbm_from_list() as $f ) $o[ cbm_email_of( $f ) ] = $f; return $o; }
function cbm_health_domains() { $o = array(); foreach ( array_keys( cbm_health_from() ) as $e ) $o[ substr( (string) strrchr( $e, '@' ), 1 ) ] = 1; return array_keys( $o ); }
function cbm_health_worst( $states ) { foreach ( array( 'config', 'attention', 'nodata' ) as $s ) if ( in_array( $s, $states, true ) ) return $s; return 'healthy'; }

/* ---------- DNS ---------- */
/** Records of one name: TXT / MX / PTR / CNAME / A as a list of strings. [] = there are none, null = could not look. Kept for some hours. */
function cbm_dns( $name, $type, $fresh = false ) {
	$name = strtolower( rtrim( $name, '.' ) );
	if ( defined( 'CBM_DNS_FAKE' ) ) { $j = (array) json_decode( (string) @file_get_contents( CBM_DNS_FAKE ), true ); $x = $j[ "$name $type" ] ?? array(); return 'down' === $x ? null : (array) $x; } // test copy only
	$k = 'cbm_dns_' . md5( "$name $type" ); $c = $fresh ? false : get_transient( $k );
	if ( is_array( $c ) ) return $c;
	putenv( 'RES_OPTIONS=timeout:2 attempts:1' );
	$r = @dns_get_record( $name, array( 'TXT' => DNS_TXT, 'MX' => DNS_MX, 'PTR' => DNS_PTR, 'CNAME' => DNS_CNAME, 'A' => DNS_A )[ $type ] );
	if ( ! is_array( $r ) ) return null;
	$out = array(); $f = array( 'TXT' => 'txt', 'A' => 'ip' )[ $type ] ?? 'target';
	foreach ( $r as $x ) if ( $type === ( $x['type'] ?? '' ) && isset( $x[ $f ] ) ) $out[] = (string) $x[ $f ];
	set_transient( $k, $out, $out ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $out;
}
function cbm_spf_only( $t ) { return array_values( array_filter( $t, function ( $x ) { return (bool) preg_match( '/^v=spf1(\s|$)/i', trim( $x ) ); } ) ); }
/** SPF of a domain → [ list of records | null, lookups, all includes, error ]. SPF allows at most 10 lookups. */
function cbm_spf( $dom, $fresh = false ) {
	$t = cbm_dns( $dom, 'TXT', $fresh ); if ( null === $t ) return array( null, 0, array(), '' );
	$rec = cbm_spf_only( $t ); if ( ! $rec ) return array( array(), 0, array(), '' );
	$n = 0; $inc = array(); $err = '';
	$walk = function ( $r, $deep ) use ( &$walk, &$n, &$inc, &$err ) {
		foreach ( preg_split( '/\s+/', strtolower( trim( $r ) ) ) as $m ) {
			$m = ltrim( $m, '+-~?' );
			if ( preg_match( '/^(a|mx|ptr|exists)([:\/]|$)/', $m ) ) $n++;
			if ( ! preg_match( '/^(?:include:|redirect=)(\S+)$/', $m, $x ) ) continue;
			$n++; if ( isset( $inc[ $x[1] ] ) || $n > 14 || $deep > 6 ) continue;
			$inc[ $x[1] ] = 1; $c = false !== strpos( $x[1], '%' ) ? null : cbm_dns( $x[1], 'TXT' );
			if ( null === $c ) continue;
			$s = cbm_spf_only( $c );
			if ( $s ) $walk( $s[0], $deep + 1 ); else $err = 'It includes ' . $x[1] . ', which has no SPF record.';
		}
	};
	$walk( $rec[0], 0 );
	return array( $rec, $n, array_keys( $inc ), $err );
}
/** DMARC record that counts for a domain → [ record | '' | null, domain it was found at, how many ]. */
function cbm_dmarc( $dom, $fresh = false ) {
	foreach ( array_unique( array( $dom, cbm_org_domain( $dom ) ) ) as $d ) {
		$t = cbm_dns( '_dmarc.' . $d, 'TXT', $fresh ); if ( null === $t ) return array( null, $d, 0 );
		$r = array_values( array_filter( $t, function ( $x ) { return (bool) preg_match( '/^v=DMARC1\b/i', trim( $x ) ); } ) );
		if ( $r ) return array( $r[0], $d, count( $r ) );
	}
	return array( '', $dom, 0 );
}

/* ---------- one From address ---------- */
/** The way this address sends: [ id, name, SPF include (or ''), usual DKIM names ] */
function cbm_health_route( $email ) {
	if ( function_exists( 'cbm_g_has' ) && cbm_g_has( $email ) ) return 'Gmail' === cbm_provider_of( $email ) ? array( 'gmail', 'Gmail', '', array() ) : array( 'workspace', 'Google Workspace', '_spf.google.com', array( 'google' ) );
	$n = cbm_out_name(); $l = strtolower( $n );
	foreach ( array( 'smtp2go' => array(), 'amazon' => array(), 'sendgrid' => array( 's1', 's2' ), 'mailgun' => array( 'smtp', 'k1', 'mailo', 'pic' ), 'postmark' => array( 'pm' ), 'brevo' => array( 'mail', 'brevo1' ), 'mailjet' => array( 'mailjet' ), 'sparkpost' => array() ) as $k => $v )
		if ( false !== strpos( $l, $k ) ) return array( $k, $n, '', $v );
	return array( 'server', $n, '', array( 'default', 'mail', 'dkim', 's1', 'selector1' ) );
}
/** The newest real copy of this address that arrived, sent the way it is sent now (at most 60 days old), or null. */
function cbm_health_proof( $email ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT auth, email, provider, checked_at FROM ' . cbm_place_t() . " WHERE from_email = %s AND route = %s AND status = 'found' AND created_at > UTC_TIMESTAMP() - INTERVAL 60 DAY ORDER BY id DESC LIMIT 1", $email, mb_substr( cbm_route_name( $email ), 0, 60 ) ), ARRAY_A );
	$a = $r ? json_decode( (string) $r['auth'], true ) : null;
	return is_array( $a ) && ( $a['spf'] || $a['dkim'] || $a['dmarc'] ) ? $a + array( 'to' => $r['email'], 'provider' => $r['provider'], 'at' => $r['checked_at'] . 'Z' ) : null;
}
/** Look at one address → [ email, domain, route, kind, state, title, rows, proof, at ] */
function cbm_health_addr( $email, $fresh = false ) {
	$dom = substr( (string) strrchr( $email, '@' ), 1 ); list( $rid, $rname, $inc, $sels ) = cbm_health_route( $email );
	$rows = array(); $p = cbm_health_proof( $email );
	$add  = function ( $id, $st, $title, $text = '', $dns = null ) use ( &$rows ) { $rows[] = array( 'id' => $id, 'state' => $st, 'title' => $title, 'text' => $text, 'dns' => $dns ); };
	$when = $p ? 'in a real copy that arrived at ' . $p['provider'] : ''; $When = ucfirst( $when ) . '.';
	if ( 'gmail' === $rid ) {
		$add( 'google', 'healthy', 'Google takes care of this', 'Email from a personal Gmail address is signed and secured by Google. There is nothing to set up.' );
	} elseif ( preg_match( '/^(gmail|googlemail|yahoo|ymail|aol|outlook|hotmail|live|msn|icloud|me|mac)\.(com|[a-z]{2}|co\.[a-z]{2})$/', $dom ) ) {
		$add( 'free', 'config', 'Email from ' . $dom . ' can’t go out through ' . $rname, $dom . ' only trusts its own servers, so these emails are refused or go to spam. ' . ( preg_match( '/^g/', $dom ) ? 'Connect this Gmail account under Accounts, or use an address on your own domain.' : 'Use an address on your own domain.' ) );
	} else {
		$svc = ! in_array( $rid, array( 'server', 'workspace' ), true ); // these services use their own return address, so the domain's SPF does not need to name them
		// SPF
		list( $rec, $n, $incs, $err ) = cbm_spf( $dom, $fresh );
		$ok = $p && 'pass' === $p['spf'];
		if ( null === $rec ) $add( 'spf', $ok ? 'healthy' : 'nodata', $ok ? 'SPF passed' : 'SPF could not be looked up', $ok ? $When : 'The DNS server did not answer. It is tried again tomorrow.' );
		elseif ( count( $rec ) > 1 ) $add( 'spf', 'config', 'There are ' . count( $rec ) . ' SPF records', 'A domain may have only one, so mail systems ignore them all. Join them into this one and delete the others.', array( 'type' => 'TXT', 'host' => $dom, 'value' => cbm_spf_join( $rec ) ) );
		elseif ( $rec && $n > 10 ) $add( 'spf', 'config', 'The SPF record is too long', 'It needs ' . $n . ( $n > 13 ? ' or more' : '' ) . ' lookups and only 10 are allowed, so it counts as broken. Remove services you no longer use from it.' );
		elseif ( $rec && $err ) $add( 'spf', 'attention', 'The SPF record has a mistake', $err . ' Remove that part.' );
		elseif ( $rec && preg_match( '/\s\+?all\b/i', $rec[0] ) ) $add( 'spf', 'config', 'The SPF record lets anyone send as you', 'It ends with “+all”. Change that to “~all”.', array( 'type' => 'TXT', 'host' => $dom, 'value' => preg_replace( '/\s\+?all\b/i', ' ~all', $rec[0] ) ) );
		elseif ( $ok ) $add( 'spf', 'healthy', 'SPF passed', $When . ( $p['aligned_spf'] || ! $p['spf_domain'] ? '' : ' It passed for ' . $p['spf_domain'] . ', the service’s own address, which is normal.' ) );
		elseif ( $p && $p['spf'] ) $add( 'spf', $p['aligned_dkim'] ? 'attention' : 'config', 'SPF did not pass', 'The answer was “' . $p['spf'] . '” ' . $when . '.', $inc ? cbm_spf_fix( $dom, $rec, $inc ) : null );
		elseif ( $inc && ! in_array( $inc, $incs, true ) ) $add( 'spf', 'config', $rec ? 'The SPF record does not name Google' : 'There is no SPF record', 'This address sends through Google Workspace.', cbm_spf_fix( $dom, $rec, $inc ) );
		elseif ( ! $rec ) $add( 'spf', 'nodata', 'No SPF record found', $svc ? $rname . ' may use its own address for this, so it can still be fine. Send a test copy to know.' : 'Mail systems like to see which servers may send for ' . $dom . '. Ask your hosting company for the right record.' );
		else $add( 'spf', 'nodata', 'SPF record found', 'Not tested yet. Send a test copy to see if it passes.' );
		// DKIM
		if ( $p && 'pass' === $p['dkim'] && $p['aligned_dkim'] ) $add( 'dkim', 'healthy', 'DKIM signature passed', $When . ' Signed for ' . $p['dkim_domain'] . '.' );
		elseif ( $p && 'pass' === $p['dkim'] ) $add( 'dkim', 'attention', 'Emails are signed for another domain', 'The signature is for ' . $p['dkim_domain'] . ', not ' . $dom . '. ' . cbm_dkim_help( $rid, $rname, $dom ) );
		elseif ( $p ) $add( 'dkim', 'config', $p['dkim'] && 'none' !== $p['dkim'] ? 'The DKIM signature did not pass' : 'Emails are not signed (DKIM)', cbm_dkim_help( $rid, $rname, $dom ) );
		else {
			$hit = ''; $down = false;
			foreach ( $sels as $s ) { $t = cbm_dns( $s . '._domainkey.' . $dom, 'TXT', $fresh ); if ( null === $t ) $down = true; elseif ( $t && preg_match( '/\bp=[A-Za-z0-9+\/]/', preg_replace( '/\s/', '', implode( '', $t ) ) ) ) { $hit = $s; break; } }
			if ( $hit ) $add( 'dkim', 'nodata', 'DKIM record found', 'Not tested yet. Send a test copy to see if it passes.' );
			elseif ( 'workspace' === $rid && ! $down ) $add( 'dkim', 'attention', 'No DKIM record found under the usual name', cbm_dkim_help( $rid, $rname, $dom ) . ' If another name was chosen for it, a test copy will show that it works.' );
			else $add( 'dkim', 'nodata', 'DKIM is not tested yet', 'The record can have any name, so this can only be seen in a real email. Send a test copy.' );
		}
		// DMARC: does the From address match who sent it
		list( $d, $at, $cnt ) = cbm_dmarc( $dom, $fresh ); $org = cbm_org_domain( $dom );
		if ( null === $d ) $add( 'dmarc', 'nodata', 'DMARC could not be looked up', 'The DNS server did not answer. It is tried again tomorrow.' );
		elseif ( $p && ! $p['aligned_spf'] && ! $p['aligned_dkim'] ) $add( 'dmarc', 'config', 'The From address does not match who sent it', 'The email was sent and signed for ' . ( $p['dkim_domain'] ? $p['dkim_domain'] : ( $p['spf_domain'] ? $p['spf_domain'] : 'another domain' ) ) . ', not ' . $dom . '. Signing for your own domain (DKIM, above) solves this.' );
		elseif ( '' === $d ) $add( 'dmarc', 'attention', 'There is no DMARC record', 'Google requires one from anyone who sends a lot. This one changes nothing about delivery and only asks for reports. Use a mailbox that exists.', array( 'type' => 'TXT', 'host' => '_dmarc.' . $org, 'value' => 'v=DMARC1; p=none; rua=mailto:postmaster@' . $org ) );
		elseif ( $cnt > 1 ) $add( 'dmarc', 'config', 'There are ' . $cnt . ' DMARC records', 'Only one is allowed, so mail systems ignore them all. Keep one at _dmarc.' . $at . '.' );
		elseif ( ! preg_match( '/;\s*p\s*=\s*(none|quarantine|reject)\b/i', $d ) ) $add( 'dmarc', 'config', 'The DMARC record has a mistake', 'It has no valid policy (p=none, p=quarantine or p=reject).', array( 'type' => 'TXT', 'host' => '_dmarc.' . $at, 'value' => 'v=DMARC1; p=none; rua=mailto:postmaster@' . $org ) );
		elseif ( $p && 'pass' === $p['dmarc'] ) $add( 'dmarc', 'healthy', 'DMARC passed', 'The From address matches who really sent it, ' . $when . '.' );
		elseif ( $p && $p['dmarc'] ) $add( 'dmarc', 'attention', 'DMARC did not pass', 'The answer was “' . $p['dmarc'] . '” ' . $when . '.' );
		else $add( 'dmarc', 'nodata', 'DMARC record found', $p ? 'The test mailbox did not report on it.' : 'Not tested yet. Send a test copy to see if it passes.' );
		// the sending server's name, and encryption
		if ( $svc || 'workspace' === $rid ) $add( 'ptr', 'healthy', 'Sending servers', 'They belong to ' . $rname . ', which looks after their names (reverse DNS).' );
		else {
			$ip = $p['ip'] ?? '';
			if ( ! $ip || ! cbm_ip_public( $ip ) ) $add( 'ptr', 'nodata', 'The sending server is not known yet', 'Send a test copy to see which server your email comes from.' );
			else {
				$h = cbm_dns( false !== strpos( $ip, ':' ) ? implode( '.', str_split( strrev( bin2hex( inet_pton( $ip ) ) ) ) ) . '.ip6.arpa' : implode( '.', array_reverse( explode( '.', $ip ) ) ) . '.in-addr.arpa', 'PTR', $fresh );
				$back = $h && false === strpos( $ip, ':' ) ? cbm_dns( $h[0], 'A', $fresh ) : null;
				if ( null === $h ) $add( 'ptr', 'nodata', 'The server’s name could not be looked up' );
				elseif ( ! $h ) $add( 'ptr', 'config', 'The sending server has no name (reverse DNS)', 'Gmail refuses email from servers like that. Ask your hosting company to set reverse DNS for ' . $ip . '.' );
				elseif ( is_array( $back ) && ! in_array( $ip, $back, true ) ) $add( 'ptr', 'attention', 'The sending server’s name does not match', $ip . ' is called ' . $h[0] . ', but that name points somewhere else. Ask your hosting company to fix reverse DNS.' );
				else $add( 'ptr', 'healthy', 'The sending server has a proper name', $h[0] );
			}
		}
		if ( $p && $p['tls'] ) $add( 'tls', 'healthy', 'Sent encrypted', 'Seen ' . $when . '.' );
		elseif ( 'workspace' === $rid ) $add( 'tls', 'healthy', 'Sent encrypted', 'Google sends over an encrypted connection whenever the other side can.' );
		else { list( $st, $tt, $tx ) = cbm_health_tls( $fresh ); $add( 'tls', $st, $tt, $tx ); }
	}
	$st = cbm_health_worst( array_column( $rows, 'state' ) );
	$need = array_values( array_filter( $rows, function ( $r ) use ( $st ) { return $r['state'] === $st; } ) );
	return array( 'email' => $email, 'domain' => $dom, 'route' => $rname, 'kind' => $rid, 'state' => $st, 'title' => 'healthy' === $st ? ( 'gmail' === $rid ? 'Google takes care of this' : 'Signed and verified' ) : ( 'nodata' === $st && ! $p ? 'Not tested yet' : $need[0]['title'] ), 'rows' => $rows, 'proof' => $p, 'at' => time() );
}
/** SPF record to publish so that $inc is in it. */
function cbm_spf_fix( $dom, $rec, $inc ) {
	if ( ! $rec ) $v = 'v=spf1 include:' . $inc . ' ~all';
	elseif ( false !== stripos( $rec[0], 'include:' . $inc ) ) return null;
	else $v = preg_match( '/\s[-~?+]?all\b/i', $rec[0] ) ? preg_replace( '/(\s[-~?+]?all\b)/i', ' include:' . $inc . '$1', $rec[0], 1 ) : trim( $rec[0] ) . ' include:' . $inc . ' ~all';
	return array( 'type' => 'TXT', 'host' => $dom, 'value' => $v, 'was' => $rec[0] ?? '' );
}
function cbm_spf_join( $recs ) {
	$m = array(); $all = '~all';
	foreach ( $recs as $r ) foreach ( array_slice( preg_split( '/\s+/', trim( $r ) ), 1 ) as $x ) { if ( preg_match( '/^[-~?+]?all$/i', $x ) ) $all = '-all' === $x ? '-all' : $all; else $m[ strtolower( $x ) ] = $x; }
	return trim( 'v=spf1 ' . implode( ' ', $m ) ) . ' ' . $all;
}
function cbm_dkim_help( $rid, $rname, $dom ) {
	if ( 'workspace' === $rid ) return 'In the Google Admin console open Apps → Google Workspace → Gmail → Authenticate email, make a record for ' . $dom . ', add it to your DNS, then press Start authentication.';
	if ( 'smtp2go' === $rid ) return 'In SMTP2GO open Sending → Verified Senders, add ' . $dom . ' as a sender domain, and add the CNAME records it shows to your DNS.';
	if ( 'amazon' === $rid ) return 'In Amazon SES open Identities, choose ' . $dom . ', and add its DKIM (CNAME) records to your DNS.';
	if ( 'server' === $rid ) return 'Ask your hosting company to switch on DKIM signing for ' . $dom . ', or send through a service such as SMTP2GO.';
	return 'In ' . $rname . ' add ' . $dom . ' as a sending domain, and add the DNS records it shows.';
}
/** Does the outgoing mail server take encrypted connections with a valid certificate? [ state, title, text ], kept for a day. */
function cbm_health_tls( $fresh = false ) {
	$h = ''; $port = 587; $sec = 'tls';
	try {
		if ( cbm_civi() ) { $mb = (array) \Civi::settings()->get( 'mailing_backend' ); $h = (string) ( $mb['smtpServer'] ?? '' ); $port = (int) ( $mb['smtpPort'] ?? 25 ); }
		elseif ( 'wp' !== cbm_send_mode() ) list( $h, $port, $sec ) = cbm_smtp_cfg();
	} catch ( Throwable $e ) {}
	$h = preg_replace( '#^(ssl|tls)://#i', '', $h, -1, $c ); if ( $c || 465 === (int) $port ) $sec = 'ssl';
	if ( '' === $h ) return array( 'nodata', 'Encryption is not known yet', 'The website’s own email is used here. Send a test copy to see it.' );
	$ip = cbm_host_pin( $h );
	if ( false === $ip || '127.0.0.1' === $ip ) return array( 'nodata', 'Encryption is not known yet', 'Your mail server is on this same machine or network. Send a test copy to see how it goes on from there.' );
	$k = 'cbm_tls_' . md5( "$h:$port" ); $r = $fresh ? false : get_transient( $k ); if ( is_array( $r ) ) return $r;
	$r = array( 'attention', 'The mail server ' . $h . ' did not answer', 'Check its address under Settings → Outgoing mail.' );
	$ctx = stream_context_create( array( 'ssl' => array( 'peer_name' => $h, 'SNI_enabled' => true ) ) );
	$f = $ip ? @stream_socket_client( ( 'ssl' === $sec ? 'ssl://' : 'tcp://' ) . ( false !== strpos( $ip, ':' ) ? "[$ip]" : $ip ) . ':' . (int) $port, $no, $es, 5, STREAM_CLIENT_CONNECT, $ctx ) : false;
	if ( $f ) {
		stream_set_timeout( $f, 5 );
		$get = function () use ( $f ) { $o = ''; while ( false !== ( $l = fgets( $f, 2048 ) ) ) { $o .= $l; if ( '-' !== ( $l[3] ?? '' ) ) break; } return $o; };
		$get(); $good = 'ssl' === $sec;
		if ( ! $good ) { fwrite( $f, "EHLO localhost\r\n" ); if ( false !== stripos( $get(), 'STARTTLS' ) ) { fwrite( $f, "STARTTLS\r\n" ); $get(); $good = true === @stream_socket_enable_crypto( $f, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ? true : null; } }
		$r = $good ? array( 'healthy', 'The mail server is reached encrypted', $h . ' has a valid certificate.' ) : ( null === $good ? array( 'config', 'The mail server’s certificate is not valid', 'The secure connection to ' . $h . ' failed.' ) : array( 'config', 'The mail server has no encryption', $h . ' does not offer a secure connection on port ' . (int) $port . '. Try port 587.' ) );
		@fclose( $f );
	}
	set_transient( $k, $r, DAY_IN_SECONDS );
	return $r;
}
/** One line for "Check before sending": [ pass|note|warn|fix, title, text ]. Uses only what is already known. */
function cbm_health_brief( $email ) {
	$a = cbm_health()['addr'][ strtolower( $email ) ] ?? null;
	if ( ! $a ) return array( 'note', 'This From address was not looked at yet', 'Sender health shows if email from it is set up well.' );
	return array( array( 'healthy' => 'pass', 'nodata' => 'note', 'attention' => 'warn', 'config' => 'fix' )[ $a['state'] ], 'healthy' === $a['state'] ? 'From address: signed and verified (' . $a['route'] . ')' : 'From address: ' . cbm_lc( $a['title'] ), 'nodata' === $a['state'] ? 'No real email has proven the records yet.' : '' );
}
/** Small first letter, but not for SPF, DKIM, DMARC, Google… */
function cbm_lc( $s ) { return preg_match( '/^(\p{Lu}{2}|Google|Gmail)/u', $s ) ? $s : lcfirst( $s ); }

/* ---------- tracking addresses ---------- */
function cbm_health_bases() { $o = array(); foreach ( cbm_health_from() as $e => $f ) $o[ cbm_track_base( $f ) ][] = $e; return $o; }
function cbm_health_base( $base, $for = array() ) {
	$rows = array(); $u = wp_parse_url( $base ); $host = (string) ( $u['host'] ?? '' );
	$add  = function ( $id, $st, $title, $text = '' ) use ( &$rows ) { $rows[] = array( 'id' => $id, 'state' => $st, 'title' => $title, 'text' => $text, 'dns' => null ); };
	$get  = function ( $p ) use ( $base ) { $r = wp_remote_get( $base . $p, array( 'timeout' => 8, 'redirection' => 0, 'user-agent' => 'ChabadMail health check' ) ); return array( is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ), $r ); };
	$hd   = function ( $r, $h ) { $v = wp_remote_retrieve_header( $r, $h ); return (string) ( is_array( $v ) ? implode( ' ', $v ) : $v ); };
	list( $c, $r ) = $get( 'o/' . CBM_TEST_TOKEN );
	if ( 200 === $c && 0 === strpos( $hd( $r, 'content-type' ), 'image/' ) ) {
		if ( preg_match( '/\bHIT\b/i', $hd( $r, 'cf-cache-status' ) . ' ' . $hd( $r, 'x-cache' ) ) || ! preg_match( '/no-store|no-cache|private|max-age=0/i', $hd( $r, 'cache-control' ) ) ) $add( 'open', 'attention', 'The tracking picture is being kept by a cache', 'Opens can be missed. Tell your cache or CDN not to keep addresses that start with ' . $host . '/m/.' );
		else $add( 'open', 'healthy', 'The tracking picture loads' );
	} else $add( 'open', 'config', 'The tracking picture does not load', $c ? 'The answer was ' . $c . '. A firewall, a cache or a moved website can cause this. Opens are not counted until it works.' : $host . ' did not answer. Opens are not counted until it does.' );
	list( $c, $r ) = $get( 'c/' . CBM_TEST_TOKEN . '/0' );
	if ( $c >= 300 && $c < 400 && '' !== $hd( $r, 'location' ) ) $add( 'click', 'healthy', 'Links in emails work', 'One step from the email to the page.' );
	else $add( 'click', 'config', 'Links in emails do not work', 'People who click would not reach the page (' . ( $c ? 'the answer was ' . $c : 'no answer' ) . '). Send without click tracking until this is fixed.' );
	list( $c ) = $get( 'u/' . CBM_TEST_TOKEN );
	$add( 'unsub', 200 === $c ? 'healthy' : 'config', 200 === $c ? 'The unsubscribe page opens' : 'The unsubscribe page does not open', 200 === $c ? '' : ( $c ? 'The answer was ' . $c : 'No answer' ) . '. Don’t send mailings until this is fixed.' );
	if ( 'https' !== ( $u['scheme'] ?? '' ) ) $add( 'https', 'config', 'The tracking address is not secure (http)', 'Mail apps warn about links like that. Switch your website to https.' );
	else {
		$d = cbm_cert_days( $host, (int) ( $u['port'] ?? 443 ) );
		if ( null === $d ) $add( 'https', 'nodata', 'The security certificate could not be checked' );
		elseif ( $d < 1 ) $add( 'https', 'config', 'The security certificate has expired', 'Renew the certificate of ' . $host . ' at your hosting company.' );
		elseif ( $d < 14 ) $add( 'https', 'attention', 'The security certificate ends in ' . $d . ( 1 === $d ? ' day' : ' days' ), 'It is usually renewed by itself. If not, renew it at your hosting company.' );
		else $add( 'https', 'healthy', 'Secure address', 'The certificate is good for ' . $d . ' more days.' );
	}
	$own = array_filter( $for, function ( $e ) use ( $host ) { return cbm_org_domain( substr( (string) strrchr( $e, '@' ), 1 ) ) !== cbm_org_domain( $host ) && ! preg_match( '/@(gmail|googlemail)\.com$/', $e ); } );
	if ( $own ) $add( 'dom', 'healthy', 'Links go through ' . $host, 'That is another domain than ' . implode( ', ', array_slice( $own, 0, 3 ) ) . '. It works, but links on the same domain look better to readers and filters.' );
	return array( 'base' => $base, 'host' => $host, 'for' => $for, 'state' => cbm_health_worst( array_column( $rows, 'state' ) ), 'rows' => $rows, 'at' => time() );
}
/** Days until the certificate ends (negative = over), or null. */
function cbm_cert_days( $host, $port = 443 ) {
	$f = @stream_socket_client( "ssl://$host:$port", $n, $e, 6, STREAM_CLIENT_CONNECT, stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host, 'SNI_enabled' => true ) ) ) );
	if ( ! $f ) return null;
	$c = stream_context_get_params( $f ); fclose( $f );
	$i = openssl_x509_parse( $c['options']['ssl']['peer_certificate'] ?? '' );
	return empty( $i['validTo_time_t'] ) ? null : (int) floor( ( $i['validTo_time_t'] - time() ) / DAY_IN_SECONDS );
}

/* ---------- how sending went (tracking tests are left out) ---------- */
/** Which service sent for the not-Gmail addresses and since when: option cbm_out_log [ [unix time, name], … ] */
function cbm_out_log() {
	$l = (array) get_option( 'cbm_out_log', array() ); $n = cbm_out_name(); $e = end( $l );
	if ( ! $e || $e[1] !== $n ) { $l[] = array( time(), $n ); update_option( 'cbm_out_log', array_slice( $l, -20 ), false ); }
	return $l;
}
function cbm_health_stats( $days = 30 ) {
	global $wpdb;
	$days = 90 === (int) $days ? 90 : 30; $k = 'cbm_hstats_' . $days; $c = get_transient( $k ); if ( is_array( $c ) ) return $c;
	$t = cbm_t(); $log = cbm_out_log(); $nt = cbm_not_test_sql( 'b' );
	$name = function ( $via, $from, $day ) use ( $log ) {
		if ( 'gmail' === $via ) return 'Gmail' === cbm_provider_of( $from ) ? 'Gmail' : 'Google Workspace';
		$n = ''; foreach ( $log as $x ) if ( '' === $n || gmdate( 'Y-m-d', $x[0] ) <= $day ) $n = $x[1]; return $n;
	};
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT b.via, b.from_header f, DATE(m.sent_at) d, SUM(m.status = 'sent') sent, SUM(m.status = 'failed') failed, SUM(m.delivery = 'delivered') ok, SUM(m.delivery IN ('bounced','rejected')) hard, SUM(m.delivery = 'delayed') soft, SUM(m.delivery = 'spam') spam
		FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.sent_at > UTC_TIMESTAMP() - INTERVAL %d DAY AND m.status IN ('sent','failed') AND $nt GROUP BY b.via, b.from_header, DATE(m.sent_at)", $days ), ARRAY_A );
	$zero = array( 'sent' => 0, 'failed' => 0, 'ok' => 0, 'hard' => 0, 'soft' => 0, 'spam' => 0, 'unsub' => 0 ); $all = $zero; $by = array(); $daily = array();
	foreach ( $rows as $r ) {
		$p = $name( $r['via'], cbm_email_of( $r['f'] ), $r['d'] ); if ( ! isset( $by[ $p ] ) ) $by[ $p ] = array( 'name' => $p, 'reports' => 'gmail' !== $r['via'], 'places' => array() ) + $zero;
		foreach ( $zero as $x => $z ) if ( isset( $r[ $x ] ) ) { $by[ $p ][ $x ] += (int) $r[ $x ]; $all[ $x ] += (int) $r[ $x ]; }
		$daily[ $r['d'] ] = ( $daily[ $r['d'] ] ?? 0 ) + (int) $r['sent'];
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT b.via, b.from_header f, DATE(m.sent_at) d, COUNT(*) n FROM ' . cbm_unsub_table() . " u JOIN {$t['m']} m ON m.id = u.msg_id JOIN {$t['b']} b ON b.id = m.batch_id WHERE u.created_at > UTC_TIMESTAMP() - INTERVAL %d DAY AND $nt GROUP BY b.via, b.from_header, DATE(m.sent_at)", $days ), ARRAY_A ) as $r ) {
		$p = $name( $r['via'], cbm_email_of( $r['f'] ), $r['d'] ); if ( isset( $by[ $p ] ) ) $by[ $p ]['unsub'] += (int) $r['n']; }
	foreach ( $by as $p => $x ) $by[ $p ]['reports'] = $x['reports'] && ( preg_match( '/smtp2go|amazon/i', $p ) || $x['ok'] + $x['hard'] + $x['spam'] ); // a plain mail server tells nothing after taking the email
	$all['unsub'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_unsub_table() . ' WHERE created_at > UTC_TIMESTAMP() - INTERVAL %d DAY', $days ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT route, place, COUNT(*) n FROM ' . cbm_place_t() . " WHERE what = 'place' AND place NOT IN ('','unknown') AND created_at > UTC_TIMESTAMP() - INTERVAL %d DAY GROUP BY route, place", $days ), ARRAY_A ) as $r )
		if ( isset( $by[ $r['route'] ] ) ) $by[ $r['route'] ]['places'][ $r['place'] ] = (int) $r['n'];
	// more than usual today?
	$today = gmdate( 'Y-m-d' ); $now = $daily[ $today ] ?? 0; unset( $daily[ $today ] ); $avg = $daily ? array_sum( $daily ) / count( $daily ) : 0;
	// personal Gmail 500 people a day, Workspace 2,000 (Google's published limits)
	$lim = array();
	foreach ( (array) $wpdb->get_results( "SELECT b.from_header f, COUNT(*) n FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE b.via = 'gmail' AND m.status = 'sent' AND m.sent_at > UTC_TIMESTAMP() - INTERVAL 1 DAY GROUP BY b.from_header", ARRAY_A ) as $r ) { $e = cbm_email_of( $r['f'] ); $x = 'Gmail' === cbm_provider_of( $e ) ? 500 : 2000; if ( $r['n'] >= 0.8 * $x ) $lim[] = array( $e, (int) $r['n'], $x ); }
	// the same address "delayed" again and again and never delivered
	$rep = (array) $wpdb->get_results( "SELECT h.rcpt email, COUNT(*) n, MAX(h.created_at) at FROM {$t['h']} h LEFT JOIN (SELECT DISTINCT rcpt FROM {$t['h']} WHERE event = 'delivered' AND created_at > UTC_TIMESTAMP() - INTERVAL 60 DAY) o ON o.rcpt = h.rcpt WHERE h.event = 'bounce' AND h.bounce = 'soft' AND h.rcpt <> '' AND h.created_at > UTC_TIMESTAMP() - INTERVAL 60 DAY AND o.rcpt IS NULL GROUP BY h.rcpt HAVING COUNT(*) > 2 ORDER BY n DESC LIMIT 50", ARRAY_A );
	$out = array( 'days' => $days, 'all' => $all, 'by' => array_values( $by ), 'today' => $now, 'usual' => (int) round( $avg ), 'spike' => $now > 100 && $avg > 0 && $now > 3 * $avg, 'limits' => $lim, 'repeat' => $rep, 'at' => time() );
	set_transient( $k, $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}
/** Delivery reports of the outgoing service: [ state, title, text, last ] or null when it has none to send. */
function cbm_health_hook() {
	global $wpdb; $t = cbm_t(); $n = cbm_out_name();
	if ( ! preg_match( '/smtp2go|amazon/i', $n ) ) return null;
	$last = (string) $wpdb->get_var( "SELECT created_at FROM {$t['h']} WHERE hook_id NOT LIKE 'gm-%' ORDER BY id DESC LIMIT 1" );
	$sent = (array) $wpdb->get_row( "SELECT COUNT(*) n, MIN(m.sent_at) a FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE b.via <> 'gmail' AND m.status = 'sent' AND m.sent_at BETWEEN UTC_TIMESTAMP() - INTERVAL 7 DAY AND UTC_TIMESTAMP() - INTERVAL 1 HOUR", ARRAY_A );
	$at = $last ? $last . 'Z' : '';
	if ( empty( $sent['n'] ) ) return array( $last ? 'healthy' : 'nodata', $last ? 'Delivery reports arrive' : 'No delivery reports yet', $last ? 'Nothing was sent this week.' : 'They start with your next email through ' . $n . '.', $at );
	if ( ! $last ) return array( 'config', 'No delivery reports from ' . $n, 'Without them bounces and complaints are not seen. Connect them on the settings page, under Delivery reports.', '' );
	if ( $last < $sent['a'] ) return array( 'attention', 'Delivery reports from ' . $n . ' stopped', 'The last one came before this week’s ' . (int) $sent['n'] . ' emails. Check the webhook in your ' . $n . ' account.', $at );
	return array( 'healthy', 'Delivery reports arrive', '', $at );
}
/** Is the app itself keeping up? [ [ state, title, text ], … ] */
function cbm_health_jobs() {
	global $wpdb; $t = cbm_t(); $o = array(); $n = (int) wp_next_scheduled( 'cbm_sched_tick' );
	if ( $n && $n < time() - 1800 ) $o[] = array( 'attention', 'Background jobs are late', 'Scheduled emails and checks wait for them. Set up a real cron job (see SETUP).' );
	$w = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['e']} WHERE final = 0 AND created_at < UTC_TIMESTAMP() - INTERVAL 2 HOUR" );
	if ( $w ) $o[] = array( 'attention', $w . ( 1 === $w ? ' open or click waits' : ' opens and clicks wait' ) . ' to be checked', 'They are normally looked at within minutes.' );
	return $o;
}

/* ---------- the whole picture ---------- */
function cbm_health_view( $days = 30 ) {
	$o = cbm_health(); $from = cbm_health_from(); $s = cbm_health_stats( $days ); $a = $s['all']; $act = array(); $cards = array();
	$pc = function ( $n, $d ) { return $d ? round( 100 * $n / $d, $n && $n / $d < 0.01 ? 2 : 1 ) . '%' : '–'; };
	$bad = function ( $st ) { return in_array( $st, array( 'config', 'attention' ), true ); };
	$card = function ( $id, $t, $st, $big, $tx = '' ) use ( &$cards ) { $cards[] = array( 'id' => $id, 'title' => $t, 'state' => $st, 'big' => $big, 'text' => $tx ); };
	$do = function ( $st, $t, $tx, $go = '' ) use ( &$act ) { $act[] = array( 'state' => $st, 'title' => $t, 'text' => $tx, 'go' => $go ); };
	$sup = $s['repeat'] ? cbm_suppressed_many( array_column( $s['repeat'], 'email' ) ) : array(); // the numbers are 10 minutes old, this list is not
	$s['repeat'] = array_values( array_filter( $s['repeat'], function ( $r ) use ( $sup ) { return ! isset( $sup[ strtolower( $r['email'] ) ] ); } ) );

	// addresses
	$addr = array(); foreach ( $from as $e => $f ) $addr[] = $o['addr'][ $e ] ?? array( 'email' => $e, 'domain' => substr( (string) strrchr( $e, '@' ), 1 ), 'route' => cbm_route_name( $e ), 'kind' => '', 'state' => 'nodata', 'title' => 'Not looked at yet', 'rows' => array(), 'proof' => null, 'at' => 0 );
	$good = count( array_filter( $addr, function ( $x ) { return 'healthy' === $x['state']; } ) );
	$card( 'auth', 'Authentication', $addr ? cbm_health_worst( array_column( $addr, 'state' ) ) : 'nodata', $good . ' of ' . count( $addr ), 'From addresses verified' );
	foreach ( $addr as $x ) foreach ( $x['rows'] as $r ) if ( $bad( $r['state'] ) ) $do( $r['state'], $x['email'] . ': ' . cbm_lc( $r['title'] ), $r['text'], 'auth' );
	// Google Postmaster Tools
	$pm = function_exists( 'cbm_pm_view' ) ? cbm_pm_view() : array( 'on' => false, 'domains' => array() ); $pd = $pm['domains'];
	$sp = array_filter( array_column( $pd, 'spam' ), function ( $v ) { return null !== $v; } );
	$card( 'pm', 'Reputation at Gmail', $pd ? cbm_health_worst( array_column( $pd, 'status' ) ) : 'nodata', $sp ? round( 100 * max( $sp ), 2 ) . '% spam reports' : ( $pm['on'] ? 'Not enough data' : 'Not connected' ), $pm['on'] ? 'From Google Postmaster Tools' : 'Optional' );
	foreach ( $pd as $x ) if ( $bad( $x['status'] ) ) $do( $x['status'], 'Google about ' . $x['domain'], $x['text'], 'pm' );
	// delivery
	$n = $a['sent']; $few = $n < 50; $rep = 0; $rok = 0; foreach ( $s['by'] as $x ) if ( $x['reports'] ) { $rep += $x['sent']; $rok += $x['ok'] + $x['spam']; }
	$hk = cbm_health_hook(); $hbad = $hk && $bad( $hk[0] );
	$card( 'sent', 'Delivered', $hbad ? $hk[0] : ( $rep < 50 ? 'nodata' : ( $rok / $rep < 0.9 ? 'attention' : 'healthy' ) ), $rep ? $pc( $rok, $rep ) : '–', $rep ? $rok . ' of ' . $rep . ' confirmed' . ( $rep < $n ? '. The rest went another way, without reports' : '' ) : ( $n ? $n . ' sent. This way of sending reports only bounces' : 'Nothing sent in this time' ) );
	if ( $hbad ) $do( $hk[0], $hk[1], $hk[2], 'track' );
	$br = $n ? $a['hard'] / $n : 0; $card( 'bounce', 'Bounces', $few ? 'nodata' : ( $br >= 0.05 ? 'attention' : 'healthy' ), $pc( $a['hard'], $n ), $a['hard'] . ' for good, ' . $a['soft'] . ' delayed' . ( $a['failed'] ? ', ' . $a['failed'] . ' not sent' : '' ) );
	if ( ! $few && $br >= 0.05 ) $do( 'attention', $pc( $a['hard'], $n ) . ' of your emails bounced', 'That is high, and it hurts delivery to everybody. Clean up old addresses before the next mailing.', 'sup' );
	$cb = $a['spam'] > 1 && $a['spam'] / max( 1, $n ) >= 0.001;
	$card( 'spam', 'Spam complaints', $cb ? 'attention' : ( $few ? 'nodata' : 'healthy' ), (string) $a['spam'], 'Gmail does not report these one by one' );
	if ( $cb ) $do( 'attention', $a['spam'] . ' people reported your email as spam', 'Those addresses no longer get email. Write only to people who asked for it, and keep the unsubscribe link easy to find.', 'sup' );
	$card( 'unsub', 'Unsubscribed', $few ? 'nodata' : 'healthy', (string) $a['unsub'], $n ? $pc( $a['unsub'], $n ) . ' of emails sent' : '' );
	// the service in use
	$ps = $hbad || $s['limits'] || $s['spike'] ? 'attention' : ( $n ? 'healthy' : 'nodata' );
	$card( 'prov', 'Sending service', $ps, $s['by'] ? ( $s['by'][0]['name'] . ( count( $s['by'] ) > 1 ? ' +' . ( count( $s['by'] ) - 1 ) : '' ) ) : cbm_out_name(), $a['failed'] ? $a['failed'] . ' could not be sent' : ( $n ? 'Everything was handed over' : '' ) );
	if ( $s['spike'] ) $do( 'attention', 'Much more email than usual today', $s['today'] . ' today; a usual day has about ' . $s['usual'] . '. Sudden jumps look suspicious to mail systems. Spread large mailings over some days.', 'prov' );
	foreach ( $s['limits'] as $l ) $do( 'attention', $l[0] . ' is close to Google’s daily limit', $l[1] . ' of ' . number_format( $l[2] ) . ' in the last 24 hours. After that Google stops sending for up to a day.', 'prov' );
	// tests
	$last = array(); foreach ( cbm_place_rows( '', 40 ) as $r ) if ( '' !== $r['place'] && 'unknown' !== $r['place'] && ( ! $last || $r['run'] === $last[0]['run'] ) ) $last[] = $r;
	$sp = count( array_filter( $last, function ( $r ) { return 'spam' === $r['place']; } ) ); $in = count( array_filter( $last, function ( $r ) { return ! in_array( $r['place'], array( 'spam', 'notfound' ), true ); } ) );
	$card( 'place', 'Inbox test', $last ? ( $in < count( $last ) ? 'attention' : 'healthy' ) : 'nodata', $last ? $in . ' of ' . count( $last ) . ' arrived' : 'No test yet', $last ? 'Not in spam, in the last test' : '' );
	if ( $sp ) $do( 'attention', 'The last inbox test found spam', $sp . ' of ' . count( $last ) . ' test copies went to spam. Look at authentication first, then at the wording.', 'place' );
	// tracking
	$bases = array(); foreach ( cbm_health_bases() as $b => $for ) $bases[] = isset( $o['base'][ $b ] ) ? array( 'for' => $for ) + $o['base'][ $b ] : array( 'base' => $b, 'host' => (string) wp_parse_url( $b, PHP_URL_HOST ), 'for' => $for, 'state' => 'nodata', 'rows' => array(), 'at' => 0 );
	$bw = $bases ? cbm_health_worst( array_column( $bases, 'state' ) ) : 'nodata'; $jobs = cbm_health_jobs(); if ( $jobs && 'config' !== $bw ) $bw = 'attention';
	$card( 'track', 'Tracking', $bw, 'healthy' === $bw ? 'Working' : ( 'nodata' === $bw ? 'Not checked yet' : 'Look here' ), count( $bases ) > 1 ? count( $bases ) . ' addresses' : ( $bases[0]['host'] ?? '' ) );
	foreach ( $bases as $b ) foreach ( $b['rows'] as $r ) if ( $bad( $r['state'] ) ) $do( $r['state'], $r['title'], $r['text'], 'track' );
	foreach ( $jobs as $j ) $do( $j[0], $j[1], $j[2], 'track' );
	if ( $s['repeat'] ) $do( 'attention', count( $s['repeat'] ) . ( 1 === count( $s['repeat'] ) ? ' address keeps' : ' addresses keep' ) . ' bouncing', 'Email to them was delayed three times or more and never arrived.', 'sup' );
	$a1 = array(); $a2 = array(); foreach ( $act as $x ) if ( 'config' === $x['state'] ) $a1[] = $x; else $a2[] = $x;
	return array( 'cards' => $cards, 'actions' => array_merge( $a1, $a2 ), 'addr' => $addr, 'bases' => $bases, 'hook' => $hk, 'jobs' => $jobs, 'stats' => $s, 'pm' => $pm, 'mail' => (int) $o['mail'], 'at' => max( array_merge( array( 0 ), array_column( $addr, 'at' ) ) ) );
}
add_action( 'rest_api_init', function () {
	$r = function ( $p, $m, $cb ) { register_rest_route( 'cbmail/v1', $p, array( 'methods' => $m, 'callback' => $cb, 'permission_callback' => function () { return cbm_can() && current_user_can( 'manage_options' ); } ) ); };
	$r( '/health', 'GET', function ( $q ) { return cbm_health_view( (int) $q['days'] ); } );
	$r( '/health/mail', 'POST', function ( $q ) { $o = cbm_health(); $o['mail'] = empty( $q['on'] ) ? 0 : 1; cbm_health_put( $o ); return array( 'mail' => $o['mail'] ); } );
	$r( '/health/run', 'POST', function ( $q ) { // one From address or one tracking address, looked at again now
		$e = strtolower( (string) $q['email'] ); $b = (string) $q['base'];
		if ( isset( cbm_health_from()[ $e ] ) ) return cbm_health_one( 'a', $e, true );
		if ( isset( cbm_health_bases()[ $b ] ) ) return cbm_health_one( 'b', $b, true );
		return new WP_Error( 'cbm', 'Not found.', array( 'status' => 404 ) );
	} );
	$r( '/health/test', 'POST', function ( $q ) { // a real copy to a mailbox of your own; read back with /placement/check
		$e = strtolower( (string) $q['email'] ); $f = cbm_health_from()[ $e ] ?? null; $seed = '';
		if ( ! $f ) return new WP_Error( 'cbm', 'Not found.', array( 'status' => 404 ) );
		foreach ( array( 'gmail', 'imap' ) as $k ) foreach ( cbm_seeds() as $id => $s ) if ( '' === $seed && $k === $s['kind'] && ! empty( $s['ok'] ) && $s['email'] !== $e ) $seed = $id;
		if ( '' === $seed ) return new WP_Error( 'cbm', 'A test copy needs another mailbox of yours to arrive in. Connect a second Gmail account, or add a mailbox with an app password under Inbox test.', array( 'status' => 400 ) );
		return cbm_place_start( $f, 'Chabad Mail test ' . wp_date( 'M j, g:i A' ), '<p>This is a test from Chabad Mail. It shows if email from ' . esc_html( $e ) . ' is signed and verified. You can delete it.</p>', array( $seed ), array( 'as-n' ), 'personal', 'health' );
	} );
} );

/* ---------- once a day ---------- */
function cbm_health_one( $k, $id, $fresh = false ) {
	$r = 'a' === $k ? cbm_health_addr( $id, $fresh ) : cbm_health_base( $id, cbm_health_bases()[ $id ] ?? array() );
	$o = cbm_health(); $o[ 'a' === $k ? 'addr' : 'base' ][ $id ] = $r; cbm_health_put( $o );
	return $r;
}
add_action( 'cbm_sched_tick', 'cbm_health_tick', 60 );
/** One small piece per run. */
function cbm_health_tick() {
	$o = cbm_health();
	if ( ! $o['q'] ) {
		if ( $o['next'] > time() ) return;
		foreach ( array_keys( cbm_health_from() ) as $e ) $o['q'][] = array( 'a', $e );
		foreach ( array_keys( cbm_health_bases() ) as $b ) $o['q'][] = array( 'b', $b );
		if ( function_exists( 'cbm_pm_on' ) && cbm_pm_on() && ( cbm_pm()['at'] ?? 0 ) < time() - 20 * HOUR_IN_SECONDS ) $o['q'][] = array( 'pm', '' );
		$o['q'][] = array( 'end', '' );
		$o['addr'] = array_intersect_key( $o['addr'], cbm_health_from() ); $o['base'] = array_intersect_key( $o['base'], cbm_health_bases() );
	}
	list( $k, $id ) = array_shift( $o['q'] ); cbm_health_put( $o );
	try {
		if ( 'pm' === $k ) cbm_pm_refresh();
		elseif ( 'end' === $k ) cbm_health_alert();
		elseif ( 'a' === $k ? isset( cbm_health_from()[ $id ] ) : isset( cbm_health_bases()[ $id ] ) ) cbm_health_one( $k, $id );
	} catch ( Throwable $e ) { error_log( 'Chabad Mail health: ' . $e->getMessage() ); }
}
/** Everything that is broken now: key => [ title, text ]. Only real problems, not advice. */
function cbm_health_problems() {
	$o = cbm_health(); $p = array();
	foreach ( $o['addr'] as $e => $a ) foreach ( $a['rows'] as $r ) if ( 'config' === $r['state'] ) $p[ "a|$e|{$r['id']}" ] = array( $e . ': ' . cbm_lc( $r['title'] ), $r['text'] );
	foreach ( $o['base'] as $b => $a ) foreach ( $a['rows'] as $r ) if ( 'config' === $r['state'] || ( 'https' === $r['id'] && 'attention' === $r['state'] ) ) $p[ "b|$b|{$r['id']}" ] = array( $r['title'] . ' (' . $a['host'] . ')', $r['text'] );
	$h = cbm_health_hook(); if ( $h && in_array( $h[0], array( 'config', 'attention' ), true ) ) $p['hook'] = array( $h[1], $h[2] );
	if ( function_exists( 'cbm_pm_view' ) ) foreach ( cbm_pm_view()['domains'] as $d ) if ( 'attention' === $d['status'] ) $p[ 'pm|' . $d['domain'] ] = array( 'Google about ' . $d['domain'], $d['text'] );
	return $p;
}
function cbm_health_alert() {
	$o = cbm_health(); $now = cbm_health_problems(); $day = time() + DAY_IN_SECONDS - 600;
	if ( ! is_array( $o['known'] ) ) { $o['known'] = array_keys( $now ); $o['next'] = $day; cbm_health_put( $o ); return; } // the first look: nothing "stopped working" yet
	$o['known'] = array_values( array_intersect( $o['known'], array_keys( $now ) ) ); // solved ones may be reported again later
	$new  = array_diff( array_keys( $now ), $o['known'] );
	$sure = array_values( array_intersect( $new, $o['pend'] ) );
	if ( $sure && $o['mail'] ) {
		$hold = function_exists( 'cbm_hold_until' ) ? (int) cbm_hold_until( 'notify' ) : 0;
		if ( $hold > time() ) { $o['q'] = array( array( 'end', '' ) ); cbm_health_put( $o ); return; } // Shabbat, Yom Tov or quiet hours: later
		$h = '<p>Something in Chabad Mail that worked before needs your attention:</p>'; foreach ( $sure as $k ) $h .= '<p><b>' . esc_html( $now[ $k ][0] ) . '</b><br>' . esc_html( $now[ $k ][1] ) . '</p>';
		wp_mail( get_option( 'admin_email' ), 'Chabad Mail: ' . ( count( $sure ) > 1 ? count( $sure ) . ' things need' : 'something needs' ) . ' attention', $h . '<p>Details: <a href="' . esc_url( home_url( '/mail' ) ) . '">Chabad Mail</a> → Settings → Sender health. You can switch these emails off there.</p>', array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
	$o['known'] = array_merge( $o['known'], $sure ); $o['pend'] = array_values( array_diff( $new, $sure ) );
	$o['next']  = $o['pend'] ? time() + HOUR_IN_SECONDS : $day; // look again soon before saying anything
	cbm_health_put( $o );
}
