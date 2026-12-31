<?php
/**
 * Tracking accuracy:
 * - /m/o and /m/c answer first, then record (fastcgi_finish_request), with IP, country, reverse-DNS host, method and a few headers.
 * - Your own views (signed in to WordPress as admin, or to yoursite/mail) are not recorded.
 * - Every event is judged by engine.php right away (provisional, final = 0) and once more after the check time (Settings → Reading,
 *   60 seconds by default), when it is clear what else happened around it. Only then the phone is notified (action cbm_human_event, once).
 *   Nothing waits in between: events that are due are finished by the next tracking hit, the next app request, one timed job, or the 5-minute job.
 * - Numbers per person: cbm_recount(). A link click never counts as an open.
 * - Outgoing mail: our old tracking links/pixels in quoted text are turned back into the real links / removed, Outlook
 *   Safe Links are unwrapped, links inside quoted or forwarded text and security-banner links are not tracked,
 *   and data: images are saved as files so they show in every mail app.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/engine.php';

function cbm_track_hosts_rx() {
	$h = array( preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) ) );
	if ( function_exists( 'cbm_app_host' ) && cbm_app_host() ) array_unshift( $h, cbm_app_host() ); // the app's own address (apphost.php): tracking links of new emails use it
	foreach ( array_keys( (array) get_option( 'cbm_track_map', array() ) ) as $d ) $h[] = preg_replace( '/^www\./', '', strtolower( (string) $d ) );
	return implode( '|', array_map( function ( $x ) { return preg_quote( $x, '#' ); }, array_unique( array_filter( $h ) ) ) );
}

/* ---------- the request ---------- */
function cbm_req_ip() {
	$ip = (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}
function cbm_req_country() { $c = strtoupper( (string) ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) ); return preg_match( '/^[A-Z]{2}$/', $c ) && 'XX' !== $c ? $c : ''; }
/** The few request headers that help tell people from programs, short and without anything personal. */
function cbm_req_hdr( $relay = false ) {
	$s = function ( $k ) { return substr( preg_replace( '/[^\x20-\x7e]/', '', (string) wp_unslash( $_SERVER[ $k ] ?? '' ) ), 0, 40 ); };
	$h = array( 'mode' => $s( 'HTTP_SEC_FETCH_MODE' ), 'dest' => $s( 'HTTP_SEC_FETCH_DEST' ), 'user' => $s( 'HTTP_SEC_FETCH_USER' ), 'purpose' => '' );
	foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ' ) as $k ) if ( preg_match( '/prefetch|prerender|preview|instant/i', $s( $k ) ) ) { $h['purpose'] = $s( $k ); break; }
	if ( $relay ) $h = array( 'relay' => 1, 'purpose' => preg_match( '/prefetch|prerender|preview/i', $s( 'HTTP_X_CBM_PURPOSE' ) ) ? $s( 'HTTP_X_CBM_PURPOSE' ) : '' ); // the relay's own headers are not the reader's
	elseif ( 'https' === strtolower( $s( 'HTTP_X_FORWARDED_PROTO' ) ) || in_array( strtolower( $s( 'HTTPS' ) ), array( 'on', '1' ), true ) ) $h['tls'] = 1;
	$h = array_filter( $h );
	return $h ? (string) wp_json_encode( $h ) : '';
}
function cbm_relay_key() {
	$f = CBM_FILES . '/relay.key';
	if ( ! is_file( $f ) ) { if ( ! is_dir( CBM_FILES ) ) wp_mkdir_p( CBM_FILES ); file_put_contents( $f, wp_generate_password( 48, false ) ); @chmod( $f, 0640 ); }
	return trim( (string) file_get_contents( $f ) );
}
/** Signed in to Chabad Mail or WordPress as an admin: this is the sender looking at their own email, not the reader. */
function cbm_own_view() {
	if ( ! empty( $_SERVER['HTTP_X_CBM_RELAY'] ) ) return false; // other sites never carry our cookies
	if ( function_exists( 'cbm_session' ) && cbm_session() ) return true;
	if ( function_exists( 'wp_validate_auth_cookie' ) ) {
		$uid = wp_validate_auth_cookie( '', 'logged_in' );
		if ( $uid && user_can( $uid, 'manage_options' ) ) return true;
	}
	return false;
}

/* ---------- links ---------- */
/** Links people almost never click on purpose: security banners and help pages added by mail systems. Never tracked. */
function cbm_skip_url( $url ) {
	$h = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
	if ( '' === $h ) return true;
	if ( preg_match( '/(^|\.)(aka\.ms|safelinks\.protection\.outlook\.com|protection\.outlook\.com|urldefense\.com|urldefense\.proofpoint\.com|mimecast\.com|mimecastprotect\.com|barracudanetworks\.com|linkprotect\.cudasvc\.com|emailsecurity\.|messagelabs\.com)$/', $h ) ) return true;
	if ( preg_match( '#^(go\.microsoft\.com/fwlink|support\.microsoft\.com|support\.google\.com/mail)#', $h . (string) parse_url( $url, PHP_URL_PATH ) ) ) return true;
	return false;
}
/** Our own tracking link → [token, n] or null. */
function cbm_our_link( $url ) {
	return preg_match( '#^https?://(?:www\.)?(?:' . cbm_track_hosts_rx() . ')/m/c/([A-Za-z0-9]{20})/(\d{1,4})/?(?:[?\#].*)?$#i', trim( $url ), $m ) ? array( $m[1], (int) $m[2] ) : null;
}
/** Where one of our tracking links really goes (following old ones that pointed at older ones), or null. */
function cbm_dest_of( $url, $depth = 0 ) {
	global $wpdb;
	$o = cbm_our_link( $url );
	if ( ! $o || $depth > 4 ) return null;
	$t     = cbm_t();
	$links = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT b.links FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.token = %s", $o[0] ) ), true );
	if ( ! isset( $links[ $o[1] ] ) ) return null;
	$d = cbm_unsafe( $links[ $o[1] ] );
	$n = cbm_dest_of( $d, $depth + 1 );
	return $n ? $n : $d;
}
/** Outlook Safe Links → the real address. */
function cbm_unsafe( $url ) {
	if ( preg_match( '#^https?://[a-z0-9.-]*safelinks\.protection\.outlook\.com/?\?(.*)$#i', $url, $m ) ) {
		parse_str( html_entity_decode( $m[1] ), $q );
		if ( ! empty( $q['url'] ) && preg_match( '#^https?://#i', $q['url'] ) ) return $q['url'];
	}
	return $url;
}
/** Clean HTML coming back into our hands (thread view, quoted replies): no live pixels of ours, real links instead of ours. */
function cbm_clean_ours( $html ) {
	if ( function_exists( 'cbm_acks_unlink' ) ) $html = cbm_acks_unlink( $html ); // somebody else's response links
	$html = preg_replace( '#<img\b[^>]*\bsrc\s*=\s*["\']?https?://(?:www\.)?(?:' . cbm_track_hosts_rx() . ')/m/o/[A-Za-z0-9]{20}[^>]*>#i', '', (string) $html );
	$html = preg_replace_callback( '#(\bhref\s*=\s*)(["\'])(.*?)\2#is', function ( $m ) {
		$u = html_entity_decode( trim( $m[3] ), ENT_QUOTES, 'UTF-8' );
		$v = cbm_unsafe( $u );
		$d = cbm_dest_of( $v );
		if ( $d ) $v = $d;
		return $v === $u ? $m[0] : $m[1] . $m[2] . esc_attr( $v ) . $m[2];
	}, $html );
	// plain-text replies show our tracking addresses as text ("Event information: <https://…/m/c/TOKEN/0>") — show the real address
	// instead, and drop pixel addresses written out as text.
	$H    = '(?:https?://)?(?:www\.)?(?:' . cbm_track_hosts_rx() . ')';
	$html = preg_replace( '#\[?&lt;' . $H . '/m/o/[A-Za-z0-9]{20}/?&gt;\]?|\[' . $H . '/m/o/[A-Za-z0-9]{20}/?\]|' . $H . '/m/o/[A-Za-z0-9]{20}/?#i', '', $html );
	return preg_replace_callback( '#(?<![/\w])' . $H . '/m/c/[A-Za-z0-9]{20}/\d{1,4}/?#i', function ( $m ) {
		$u = preg_match( '#^https?://#i', $m[0] ) ? $m[0] : 'https://' . $m[0];
		$d = cbm_dest_of( $u );
		return $d ? esc_html( $d ) : $m[0];
	}, $html );
}

/** quoted text in replies looks like a normal Gmail reply in every mail app (grey bar on the left, and Gmail
 *  folds it behind "•••"): Gmail's own classes + inline styles, since mail apps don't see our editor's CSS. */
function cbm_quote_style( $html ) {
	$html = preg_replace( '#<div class="cbm-quote">#', '<div class="cbm-quote gmail_quote">', (string) $html );
	$qpos = strpos( $html, '<div class="cbm-quote' ); // only real quotes get Gmail's class (Gmail folds those away)
	return preg_replace_callback( '#<blockquote\b([^>]*)>#i', function ( $m ) use ( $qpos ) {
		$a = $m[1][0];
		if ( preg_match( '/\bstyle\s*=/i', $a ) ) return $m[0][0]; // quoted mail that styled its own quotes: leave it
		if ( false !== $qpos && $m[0][1] > $qpos && ! preg_match( '/\bclass\s*=/i', $a ) ) $a = ' class="gmail_quote"' . $a;
		return '<blockquote' . $a . ' style="margin:0px 0px 0px 0.8ex;border-left:1px solid rgb(204,204,204);padding-left:1ex">';
	}, $html, -1, $cnt, PREG_OFFSET_CAPTURE );
}
/** Where quoted or forwarded text starts (links after this point are not tracked). */
function cbm_quote_pos( $html ) {
	$pos = strlen( $html );
	foreach ( array( '<div class="cbm-quote"', 'class="gmail_quote', '<blockquote', 'id="divRplyFwdMsg"', 'id="appendonsend"', 'id="mail-editor-reference-message-container"', 'class="yahoo_quoted"', '-----Original Message-----', '---------- Forwarded message' ) as $mk ) {
		$p = stripos( $html, $mk );
		if ( false !== $p && $p < $pos ) $pos = $p;
	}
	return $pos;
}
/** data: pictures (e.g. a logo in a quoted reply) → files on the site, so every mail app shows them and the email stays small. */
function cbm_host_images( $html ) {
	return preg_replace_callback( '#(\bsrc\s*=\s*)(["\'])data:image/(png|jpe?g|gif|webp);base64,([A-Za-z0-9+/=\s]+)\2#i', function ( $m ) {
		$bin = base64_decode( preg_replace( '/\s+/', '', $m[4] ), true );
		if ( false === $bin || strlen( $bin ) < 20 || strlen( $bin ) > 8 * 1048576 ) return $m[0];
		$up  = wp_upload_dir();
		$dir = $up['basedir'] . '/cbm-img';
		if ( ! is_dir( $dir ) ) { wp_mkdir_p( $dir ); file_put_contents( $dir . '/index.html', '' ); }
		$ext = 'jpeg' === strtolower( $m[3] ) ? 'jpg' : strtolower( $m[3] );
		$fn  = sha1( $bin ) . '.' . $ext;
		if ( ! is_file( $dir . '/' . $fn ) ) file_put_contents( $dir . '/' . $fn, $bin );
		return $m[1] . $m[2] . esc_url( $up['baseurl'] . '/cbm-img/' . $fn ) . $m[2];
	}, $html );
}
/** Allowed HTML for mail bodies: like posts, plus data: pictures (kept only on <img src>). */
function cbm_kses( $html ) {
	$html = wp_kses( (string) $html, 'post', array_merge( wp_allowed_protocols(), array( 'data' ) ) );
	$html = preg_replace( '/%7B(\w+)%7D/i', '{$1}', $html ); // the standalone cleaner encodes the braces of a field inside a link, such as {unsubscribe}
	return preg_replace( '#(\s(?:href|action|formaction|background|xlink:href)\s*=\s*["\']?)\s*data:[^"\'\s>]*#i', '$1#', $html );
}

/* ---------- /m/o and /m/c ---------- */
add_action( 'plugins_loaded', 'cbm_track', 1 );
function cbm_track() {
	$p = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( ! $p || strncmp( $p, '/m/', 3 ) !== 0 ) return;
	if ( preg_match( '#^/m/h/([A-Za-z0-9]{32})/?$#', $p, $hm ) ) { // SMTP2GO webhook: wait until WordPress and CiviCRM are fully loaded
		add_action( 'wp_loaded', function () use ( $hm ) { cbm_webhook( $hm[1] ); exit; }, 1 );
		return;
	}
	if ( preg_match( '#^/m/p/([A-Za-z0-9]{20})/?$#', $p, $pm ) ) { // RSVP prefill (prefill.php): needs CiviCRM, so wait until everything is loaded
		add_action( 'wp_loaded', function () use ( $pm ) { cbm_prefill( $pm[1] ); }, 1 );
		return;
	}
	if ( preg_match( '#^/m/u/([A-Za-z0-9]{20})/?$#', $p, $um ) ) { cbm_unsub_page( $um[1] ); exit; } // unsubscribe page / one-click (unsub.php)
	if ( preg_match( '#^/m/t/([1-9])/?$#', $p, $tm ) && function_exists( 'cbm_lab_page' ) ) { cbm_lab_page( (int) $tm[1] ); exit; } // where the links of a tracking test go (lab.php)
	if ( ! preg_match( '#^/m/(o|c)/([A-Za-z0-9]{20})(?:/(\d{1,4}))?/?$#', $p, $m ) ) return;
	global $wpdb;
	$t     = cbm_t();
	$msg   = $wpdb->get_row( $wpdb->prepare( "SELECT m.id, m.batch_id, m.sent_at, m.last_open, b.links, b.mailtype FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.token = %s", $m[2] ) );
	$ua    = substr( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 0, 255 );
	$relay = ! empty( $_SERVER['HTTP_X_CBM_RELAY'] ); // came through another site's relay (cbm_track_map)
	if ( $relay && 'CBM-relay' === $ua ) $ua = '';
	$ip = cbm_req_ip(); $cc = cbm_req_country(); $rl = null;
	if ( $relay ) { // the relay tells us the reader's IP and country, signed with the shared key
		$rip = (string) ( $_SERVER['HTTP_X_CBM_IP'] ?? '' ); $rcc = (string) ( $_SERVER['HTTP_X_CBM_COUNTRY'] ?? '' );
		$ok  = hash_equals( hash_hmac( 'sha256', $rip . '|' . $rcc . '|' . $m[2], cbm_relay_key() ), (string) ( $_SERVER['HTTP_X_CBM_SIG'] ?? '' ) );
		$ip  = $ok && filter_var( $rip, FILTER_VALIDATE_IP ) ? $rip : '';
		$cc  = $ok && preg_match( '/^[A-Z]{2}$/', $rcc ) && 'XX' !== $rcc ? $rcc : '';
		$cl  = function ( $k, $n ) { return substr( trim( preg_replace( '/[\x00-\x1f<>]/', '', wp_check_invalid_utf8( (string) ( $_SERVER[ $k ] ?? '' ) ) ) ), 0, $n ); };
		$rl  = array( $ip, $cl( 'HTTP_X_CBM_LANG', 60 ), $cl( 'HTTP_X_CBM_REF', 255 ) ); // the reader's language and where the click came from (where.php)
	}
	$own = ( ! $msg || 'test' !== $msg->mailtype ) && cbm_own_view(); // a tracking test counts in your own browser too
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
	header( 'Pragma: no-cache' );
	header( 'Expires: Thu, 01 Jan 1970 00:00:00 GMT' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	$type = 'o' === $m[1] ? 'open' : 'click';
	$i = null; $url = null;
	if ( 'open' === $type ) {
		$gif = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
		header( 'Content-Type: image/gif' );
		header( 'Content-Length: ' . strlen( $gif ) );
		echo $gif;
	} else {
		$links = $msg ? (array) json_decode( $msg->links, true ) : array();
		$i     = isset( $m[3] ) ? (int) $m[3] : -1;
		if ( $msg && isset( $links[ $i ] ) ) {
			$url = $links[ $i ];
			$to  = cbm_dest_of( $url ) ?: cbm_unsafe( $url ); // an old link quoted from an earlier email: go straight to the page, without recording a click on that earlier email
			if ( function_exists( 'cbm_rsvp_url' ) && ! cbm_dest_of( $url ) ) $to = cbm_rsvp_url( $to, $m[2] ); // RSVP links carry the person's token so the form fills itself in
			if ( ! $own && function_exists( 'cbm_cbo_url' ) ) $to = cbm_cbo_url( $to, (int) $msg->id, $i ); // outcomes.php: what happens after the click (off until turned on)
		} else {
			if ( $relay ) { status_header( 404 ); exit; } // the relay then sends the reader to its own site's home page
			$to = home_url( '/' ); $msg = null;
		}
		header( 'Location: ' . $to, true, 302 );
	}
	if ( ! $msg || $own ) exit;
	if ( function_exists( 'fastcgi_finish_request' ) ) { fastcgi_finish_request(); $GLOBALS['cbm_slow_ok'] = true; $host = cbm_rdns( $ip ); } else $host = ''; // the reader has the answer: from here on time doesn't matter
	if ( get_option( 'cbm_db' ) !== CBM_VER ) cbm_install(); // first request after an update
	$rmeth = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $relay ? ( $_SERVER['HTTP_X_CBM_METHOD'] ?? 'GET' ) : ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) );
	cbm_log( $msg, $type, $i, $url, $ua, $ip, $cc, $host, function_exists( 'cbm_where_now' ) ? cbm_where_now( $ip, $cc, $rl ) : array(), array( 'method' => substr( $rmeth, 0, 8 ), 'hdr' => cbm_req_hdr( $relay ) ) );
	cbm_final_due( 10 ); // finish earlier events whose check time has passed
	exit;
}
function cbm_rdns( $ip ) {
	if ( '' === $ip ) return '';
	$c = wp_cache_get( 'rdns:' . $ip, 'cbm_g' );
	if ( false !== $c ) return $c;
	$h = (string) @gethostbyaddr( $ip );
	$h = ( $h === $ip ) ? '' : substr( strtolower( $h ), 0, 255 );
	wp_cache_set( 'rdns:' . $ip, $h, 'cbm_g', DAY_IN_SECONDS );
	return $h;
}

/* ---------- settings and extra columns ---------- */
/** verify = seconds before an event is final (30–120); keep = months that network details are kept (0 = always). Whole app. */
function cbm_track_set() { $o = get_option( 'cbm_track_set', array() ); $o = array_merge( array( 'verify' => 60, 'keep' => 0 ), is_array( $o ) ? $o : array() ); $o['verify'] = max( 30, min( 120, (int) $o['verify'] ) ); $o['keep'] = max( 0, (int) $o['keep'] ); return $o; }
add_filter( 'cbm_settings', function ( $s ) { foreach ( cbm_track_set() as $k => $v ) $s[ 'track_' . $k ] = $v; return $s; } );
add_action( 'cbm_settings_save', function ( $in ) {
	if ( ! isset( $in['track_verify'] ) && ! isset( $in['track_keep'] ) || ! current_user_can( 'manage_options' ) ) return;
	$o = cbm_track_set();
	if ( isset( $in['track_verify'] ) ) $o['verify'] = max( 30, min( 120, (int) $in['track_verify'] ) );
	if ( isset( $in['track_keep'] ) ) { $o['keep'] = in_array( (int) $in['track_keep'], array( 0, 1, 3, 6, 12, 24 ), true ) ? (int) $in['track_keep'] : 0; delete_transient( 'cbm_keep_day' ); }
	update_option( 'cbm_track_set', $o, true );
} );
add_action( 'cbm_install', function () {
	global $wpdb;
	$t = cbm_t(); $c = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$t['e']} (
  method varchar(8) NOT NULL DEFAULT '',
  hdr varchar(255) NOT NULL DEFAULT '',
  why text NULL
) $c;" ); // why = every sign the engine weighed, as JSON [[kind, points, text], …]
	dbDelta( "CREATE TABLE {$wpdb->prefix}cbm_rejudge (
  run int(10) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  msg_id bigint(20) unsigned NOT NULL,
  class varchar(12) NOT NULL DEFAULT '',
  verdict varchar(6) NOT NULL DEFAULT '',
  reason varchar(255) NOT NULL DEFAULT '',
  why text NULL,
  engine varchar(16) NOT NULL DEFAULT '',
  judged_at datetime NULL,
  PRIMARY KEY  (run,event_id),
  KEY msg_id (msg_id)
) $c;" ); // what events were before the last reprocessing, to compare and to undo
} );

/* ---------- judging, recording ---------- */
/** May this request ask DNS (slow)? Only after the reader has the answer, or in a background job. */
function cbm_slow_ok() { return ! empty( $GLOBALS['cbm_slow_ok'] ) || defined( 'DOING_CRON' ) || defined( 'CBM_SA_CRON' ); }
/** One event with what the engine needs about the email: sent_ref = when this person's own copy went out. */
function cbm_event_full( $id ) {
	global $wpdb;
	$t  = cbm_t();
	$ev = $wpdb->get_row( $wpdb->prepare( "SELECT e.*, IFNULL(m.accepted_at, IFNULL(m.submitted_at, m.sent_at)) sent_ref, m.email, m.kind, m.batch_id, b.mailtype, b.links FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id WHERE e.id = %d", $id ), ARRAY_A );
	if ( $ev ) { $ev['nlinks'] = count( (array) json_decode( (string) $ev['links'], true ) ); unset( $ev['links'] ); }
	return $ev;
}
/** Judge an event row (from cbm_event_full) with today's rules; nothing is written. → [ verdict, reason, class, signs ] */
function cbm_judge( $ev ) {
	$j = cbm_engine_judge( $ev, cbm_engine_ctx( $ev, cbm_slow_ok() ) );
	return array( cbm_verdict_of( $j['class'] ), mb_substr( $j['reason'], 0, 255 ), $j['class'], $j['signs'] );
}
function cbm_judged_cols( $j ) {
	return array( 'verdict' => $j[0], 'reason' => $j[1], 'class' => $j[2], 'why' => $j[3] ? (string) wp_json_encode( $j[3], JSON_UNESCAPED_UNICODE ) : null, 'auto' => 'auto' === $j[0] ? 1 : 0, 'engine' => cbm_engine_ver(), 'judged_at' => gmdate( 'Y-m-d H:i:s' ) );
}

/** Record one open/click with a first judgement and update the numbers. The final one follows after the check time. */
function cbm_log( $msg, $type, $i, $url, $ua, $ip = '', $cc = '', $host = '', $w = array(), $rq = array() ) {
	global $wpdb;
	$t   = cbm_t();
	$now = current_time( 'mysql', true );
	// Mail apps often load the picture several times in a row: one open per minute from the same place is enough.
	if ( 'open' === $type && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['e']} WHERE msg_id = %d AND type = 'open' AND ua = %s AND ip = %s AND created_at > %s", $msg->id, $ua, $ip, gmdate( 'Y-m-d H:i:s', time() - 60 ) ) ) ) return 0;
	$row = array( 'msg_id' => $msg->id, 'type' => $type, 'link_index' => $i, 'url' => $url, 'client' => cbm_client( $ua ), 'ua' => $ua, 'ip' => $ip, 'country' => $cc, 'host' => $host, 'auto' => 0, 'verdict' => '', 'final' => 0,
		'method' => (string) ( $rq['method'] ?? '' ), 'hdr' => (string) ( $rq['hdr'] ?? '' ), 'created_at' => $now );
	if ( $w ) { // city, zip, time zone, provider, language (where.php)
		foreach ( array( 'city', 'region', 'postal', 'tz', 'isp', 'lang', 'ref' ) as $k ) $row[ $k ] = (string) ( $w[ $k ] ?? '' );
		$row['asn'] = (int) ( $w['asn'] ?? 0 );
		if ( isset( $w['lat'], $w['lon'] ) ) { $row['lat'] = $w['lat']; $row['lon'] = $w['lon']; }
		if ( '' === $row['country'] && ! empty( $w['country'] ) ) $row['country'] = $w['country'];
	}
	if ( 'open' === $type && ( $app = cbm_observed( $row )['app'] ) ) $row['client'] = $app;
	if ( ! $wpdb->insert( $t['e'], $row ) ) return 0;
	$id = (int) $wpdb->insert_id;
	cbm_judge_one( $id );
	$v = cbm_track_set()['verify'];
	if ( ! wp_next_scheduled( 'cbm_final_tick' ) ) wp_schedule_single_event( time() + $v + 2, 'cbm_final_tick' );
	return $id;
}
/** Judge again and save (no notification, "final" stays as it is). */
function cbm_judge_one( $id ) {
	global $wpdb;
	$ev = cbm_event_full( $id );
	if ( ! $ev || ! in_array( $ev['type'], array( 'open', 'click' ), true ) ) return;
	$wpdb->update( cbm_t()['e'], cbm_judged_cols( cbm_judge( $ev ) ), array( 'id' => $id ) );
	cbm_recount( (int) $ev['msg_id'] );
}

/** Finish events whose check time has passed: final judgement, numbers, then one notification. Returns how many. */
function cbm_final_due( $max = 40 ) {
	global $wpdb;
	$t    = cbm_t(); $n = 0;
	$due  = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['e']} WHERE final = 0 AND created_at <= %s ORDER BY id LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - cbm_track_set()['verify'] ), $max ) );
	$tell = array();
	foreach ( $due as $id ) {
		$ev = cbm_event_full( (int) $id );
		if ( ! $ev ) { $wpdb->update( $t['e'], array( 'final' => 1 ), array( 'id' => (int) $id ) ); continue; } // its email was deleted
		if ( '' === $ev['host'] && '' !== $ev['ip'] && cbm_slow_ok() ) $ev['host'] = cbm_rdns( $ev['ip'] );
		$j = cbm_judge( $ev );
		// whoever sets final = 1 finishes it: two requests at once never tell twice
		if ( ! $wpdb->update( $t['e'], cbm_judged_cols( $j ) + array( 'host' => $ev['host'], 'final' => 1 ), array( 'id' => (int) $id, 'final' => 0 ) ) ) continue;
		$n++; cbm_recount( (int) $ev['msg_id'] );
		if ( in_array( $j[2], array( 'human', 'confirmed', 'proxy' ), true ) && strtotime( $ev['created_at'] . ' UTC' ) > time() - DAY_IN_SECONDS ) $tell[] = $id;
	}
	foreach ( $tell as $id ) {
		$ev = $wpdb->get_row( $wpdb->prepare( "SELECT e.*, b.mailtype FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id WHERE e.id = %d", $id ), ARRAY_A );
		if ( $ev && 'test' !== $ev['mailtype'] ) do_action( 'cbm_human_event', $ev ); // class human | confirmed | proxy ("Possible open")
	}
	return $n;
}
function cbm_final_job() {
	global $wpdb;
	$GLOBALS['cbm_slow_ok'] = true; $s = time();
	while ( cbm_final_due() >= 40 && time() - $s < 20 );
	$t = cbm_t(); $next = $wpdb->get_var( "SELECT MIN(created_at) FROM {$t['e']} WHERE final = 0" );
	if ( $next && ! wp_next_scheduled( 'cbm_final_tick' ) ) wp_schedule_single_event( max( time() + 5, strtotime( $next . ' UTC' ) + cbm_track_set()['verify'] + 2 ), 'cbm_final_tick' );
}
add_action( 'cbm_final_tick', 'cbm_final_job' );
add_action( 'cbm_sched_tick', 'cbm_final_job', 5 );
/* the app asks for news every minute: finish what is due after that answer went out */
add_action( 'rest_api_init', function () {
	if ( false === strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 'cbmail' ) ) return;
	add_action( 'shutdown', function () {
		global $wpdb;
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . cbm_t()['e'] . ' WHERE final = 0 AND created_at <= %s LIMIT 1', gmdate( 'Y-m-d H:i:s', time() - cbm_track_set()['verify'] ) ) ) ) return;
		if ( function_exists( 'fastcgi_finish_request' ) ) { @fastcgi_finish_request(); $GLOBALS['cbm_slow_ok'] = true; }
		cbm_final_due( 20 );
	}, 5 );
} );

/* ---------- numbers ---------- */
/**
 * Numbers for one recipient, from its events and signals:
 *   images = pictures loaded, not counting automatic checks · opens = likely human opens · popens = mail company's image proxy ·
 *   prefetch = Apple privacy protection · uopens = everything uncertain (popens + prefetch + possible) ·
 *   clicks / links = likely human link requests / different links · uclicks = uncertain ones.
 *   first_image, first_open (likely human), first_act (first open, click, reply, response or outcome), first_reply.
 * A click never makes an open. Only events from before version 4.0 that were never reprocessed keep the older rule
 * (a click also counted as one open), so old numbers don't change until somebody chooses "Use the new rules on old activity".
 */
function cbm_recount( $mid ) {
	global $wpdb;
	$t = cbm_t(); $k = cbm_class_sql(); $mid = (int) $mid;
	$m = $wpdb->get_row( $wpdb->prepare( "SELECT id, batch_id, email, kind FROM {$t['m']} WHERE id = %d", $mid ), ARRAY_A );
	if ( ! $m ) return;
	$O = "type = 'open' AND k"; $C = "type = 'click' AND k"; $H = "IN ('human','confirmed')"; $U = "IN ('proxy','prefetch','possible')";
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT
		SUM($O $H) o, SUM($C $H) c, SUM($O $U) uo, SUM($C $U) uc, SUM($O = 'proxy') po, SUM($O = 'prefetch') pre, SUM($C $H AND class = '') oldc,
		COUNT(DISTINCT IF($C $H, link_index, NULL)) links,
		MIN(IF($O $H OR $O $U, created_at, NULL)) fi, MIN(IF($O $H, created_at, NULL)) fo, MAX(IF($O $H, created_at, NULL)) lo,
		MIN(IF($C $H, created_at, NULL)) fc, MAX(IF($C $H, created_at, NULL)) lc, MIN(IF($C $H AND class = '', created_at, NULL)) ofc
		FROM (SELECT type, link_index, class, created_at, $k k FROM {$t['e']} e WHERE msg_id = %d AND type IN ('open','click')) x", $mid ), ARRAY_A );
	$o = (int) $r['o']; $fo = $r['fo']; $lo = $r['lo'];
	if ( (int) $r['oldc'] ) { // the older rule, see above
		$o  = max( 1, $o );
		$fo = $fo ? min( $fo, $r['ofc'] ) : $r['ofc'];
		$lo = $lo ? $lo : $r['ofc'];
	}
	$first = array_filter( array( $fo, $r['fc'] ) ); $rep = null;
	if ( function_exists( 'cbm_sig_t' ) ) {
		$mine = 'all' === $m['kind'] ? 'msg_id = ' . $mid : $wpdb->prepare( '(msg_id = %d OR (msg_id = 0 AND email = %s))', $mid, $m['email'] );
		foreach ( array( 'reply' => '', 'response' => '', 'outcome' => " AND status = 'confirmed'" ) as $kind => $and ) {
			$x = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(created_at) FROM ' . cbm_sig_t( $kind ) . " WHERE batch_id = %d AND ", $m['batch_id'] ) . $mine . $and . apply_filters( 'cbm_recount_signal_sql', '', $kind ) );
			if ( $x ) { $first[] = $x; if ( 'reply' === $kind ) $rep = $x; }
		}
	}
	$wpdb->update( $t['m'], array(
		'images' => (int) $r['o'] + (int) $r['uo'], 'opens' => $o, 'popens' => (int) $r['po'], 'prefetch' => (int) $r['pre'], 'uopens' => (int) $r['uo'],
		'clicks' => (int) $r['c'], 'links' => (int) $r['links'], 'uclicks' => (int) $r['uc'],
		'first_image' => $r['fi'], 'first_open' => $fo, 'last_open' => $lo, 'last_click' => $r['lc'], 'first_act' => $first ? min( $first ) : null, 'first_reply' => $rep,
	), array( 'id' => $mid ) );
}
/** Count one email again: everyone on it, or only some addresses. */
function cbm_recount_batch( $bid, $emails = null ) {
	global $wpdb;
	$t = cbm_t(); $and = '';
	if ( $emails ) { $emails = array_values( (array) $emails ); $and = $wpdb->prepare( ' AND email IN (' . implode( ',', array_fill( 0, count( $emails ), '%s' ) ) . ')', $emails ); }
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['m']} WHERE batch_id = %d", $bid ) . $and ) as $mid ) cbm_recount( (int) $mid );
}
/** A reply, button response or confirmed result came in: update first_act / first_reply, and the link that led to it becomes "confirmed". */
function cbm_signal_counted( $row, $kind ) {
	global $wpdb;
	$t = cbm_t(); $mid = (int) ( $row['msg_id'] ?? 0 ); $bid = (int) ( $row['batch_id'] ?? 0 );
	if ( $mid && 'reply' !== $kind ) {
		$at = strtotime( ( $row['created_at'] ?? gmdate( 'Y-m-d H:i:s' ) ) . ' UTC' );
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['e']} WHERE msg_id = %d AND type = 'click' AND class <> '' AND class <> 'confirmed' AND created_at BETWEEN %s AND %s", $mid, gmdate( 'Y-m-d H:i:s', $at - 7200 ), gmdate( 'Y-m-d H:i:s', $at + 5 ) ) ) as $id ) cbm_judge_one( (int) $id );
	}
	if ( $mid ) cbm_recount( $mid ); elseif ( $bid && ! empty( $row['email'] ) ) cbm_recount_batch( $bid, array( $row['email'] ) );
}
foreach ( array( 'reply', 'response', 'outcome' ) as $cbm_k ) add_action( 'cbm_' . $cbm_k, function ( $row ) use ( $cbm_k ) { cbm_signal_counted( (array) $row, $cbm_k ); }, 5 );
unset( $cbm_k );

/* ---------- small steps in the 5-minute job ---------- */
/** After the update: fill the new number columns for older emails, 400 at a time. Opens and clicks keep their values (see cbm_recount). */
add_action( 'cbm_sched_tick', function () {
	global $wpdb;
	if ( 'done' === ( $at = get_option( 'cbm_recount_at', '' ) ) ) return;
	$t = cbm_t(); $s = time();
	if ( '' === $at ) $at = 1 + (int) $wpdb->get_var( "SELECT MAX(id) FROM {$t['m']}" ); // newest first
	do {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT msg_id FROM {$t['e']} WHERE msg_id < %d AND type IN ('open','click') ORDER BY msg_id DESC LIMIT 100", $at ) );
		foreach ( $ids as $id ) { cbm_recount( (int) $id ); $at = (int) $id; }
	} while ( count( $ids ) === 100 && time() - $s < 10 );
	update_option( 'cbm_recount_at', count( $ids ) < 100 ? 'done' : $at, false );
}, 60 );
/** Settings: remove network details (address, host name, exact place, page, language) of opens and clicks after some months. Country, state and results stay. */
function cbm_keep_run() {
	global $wpdb;
	$k = cbm_track_set()['keep'];
	if ( ! $k || get_transient( 'cbm_keep_day' ) ) return 0;
	$t = cbm_t(); $cut = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $k . ' months' ) );
	$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t['e']} SET ip = '', host = '', city = '', postal = '', tz = '', lat = NULL, lon = NULL, ref = '', lang = '' WHERE created_at < %s AND type IN ('open','click') AND (ip <> '' OR host <> '' OR city <> '' OR postal <> '' OR lat IS NOT NULL OR ref <> '' OR lang <> '') LIMIT 1000", $cut ) );
	if ( $n < 1000 ) set_transient( 'cbm_keep_day', 1, DAY_IN_SECONDS ); // nothing left for today
	return $n;
}
add_action( 'cbm_sched_tick', 'cbm_keep_run', 70 );

/* ---------- judging old activity again (Settings → Tracking tests → Tracking rules; lab.php) ---------- */
/** Judge an event from the past. Older events miss some details (no headers, sometimes no address): that never turns an automatic one into a person. */
function cbm_rejudge_ev( $ev ) {
	$j = cbm_judge( $ev );
	if ( 'auto' === $ev['verdict'] && 'auto' !== $j[0] && 'confirmed' !== $j[2] && '' === $ev['ip'] && '' === $ev['host'] ) return array( 'auto', $ev['reason'], cbm_class_of( $ev ), (array) json_decode( (string) $ev['why'], true ) );
	return $j;
}
/** One step over the emails with activity, after message $after. Writes only when $run > 0. → numbers of this step */
function cbm_rejudge_step( $after, $run = 0, $max = 40, $secs = 6 ) {
	global $wpdb;
	$t = cbm_t(); $s = microtime( true ); $J = $wpdb->prefix . 'cbm_rejudge';
	$out = array( 'after' => (int) $after, 'events' => 0, 'changed' => 0, 'move' => array(), 'people' => array( 'opened0' => 0, 'opened1' => 0, 'clicked0' => 0, 'clicked1' => 0, 'clickopen' => 0 ), 'done' => false );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT msg_id FROM {$t['e']} WHERE msg_id > %d AND type IN ('open','click') AND final = 1 ORDER BY msg_id LIMIT %d", $after, $max ) );
	$n = 0;
	foreach ( $ids as $mid ) {
		if ( microtime( true ) - $s > $secs ) break;
		$n++; $h = array( 'open' => 0, 'click' => 0 ); $test = false;
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['e']} WHERE msg_id = %d AND type IN ('open','click') AND final = 1 ORDER BY id", $mid ) ) as $id ) {
			$ev = cbm_event_full( (int) $id ); if ( ! $ev ) continue;
			$old = cbm_class_of( $ev ); $j = cbm_rejudge_ev( $ev ); $test = 'test' === $ev['mailtype'];
			if ( 'human' === $j[0] ) $h[ $ev['type'] ]++;
			if ( ! $test ) { $out['events']++; if ( $old !== $j[2] ) $out['changed']++; $key = $ev['type'] . '|' . $old . '|' . $j[2]; $out['move'][ $key ] = ( $out['move'][ $key ] ?? 0 ) + 1; }
			if ( ! $run ) continue;
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $J (run, event_id, msg_id, class, verdict, reason, why, engine, judged_at) SELECT %d, id, msg_id, class, verdict, reason, why, engine, judged_at FROM {$t['e']} WHERE id = %d", $run, $id ) ) ) return new WP_Error( 'cbm', 'The earlier results could not be saved, so nothing more was changed.', array( 'status' => 500 ) );
			$wpdb->update( $t['e'], cbm_judged_cols( $j ), array( 'id' => (int) $id ) );
		}
		if ( ! $test ) {
			$m = $wpdb->get_row( $wpdb->prepare( "SELECT opens, clicks, kind FROM {$t['m']} WHERE id = %d", $mid ), ARRAY_A );
			if ( $m && 'all' !== $m['kind'] ) {
				$P = &$out['people'];
				if ( $m['opens'] > 0 ) $P['opened0']++; if ( $h['open'] ) $P['opened1']++; if ( $m['clicks'] > 0 ) $P['clicked0']++; if ( $h['click'] ) $P['clicked1']++;
				if ( $m['opens'] > 0 && ! $h['open'] && $h['click'] ) $P['clickopen']++;
				unset( $P );
			}
		}
		if ( $run ) cbm_recount( (int) $mid );
		$out['after'] = (int) $mid;
	}
	$out['done'] = $n === count( $ids ) && $n < $max;
	return $out;
}
/** One step back: events of a run get their earlier result again. */
function cbm_rejudge_undo_step( $run, $max = 300 ) {
	global $wpdb;
	$t = cbm_t(); $J = $wpdb->prefix . 'cbm_rejudge';
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $J WHERE run = %d ORDER BY event_id LIMIT %d", $run, $max ), ARRAY_A ); $mids = array();
	foreach ( $rows as $r ) {
		$wpdb->update( $t['e'], array( 'class' => $r['class'], 'verdict' => $r['verdict'], 'reason' => $r['reason'], 'why' => $r['why'], 'engine' => $r['engine'], 'judged_at' => $r['judged_at'], 'auto' => 'auto' === $r['verdict'] ? 1 : 0 ), array( 'id' => (int) $r['event_id'] ) );
		$mids[ (int) $r['msg_id'] ] = 1;
	}
	foreach ( array_keys( $mids ) as $mid ) cbm_recount( $mid );
	if ( $rows ) $wpdb->query( $wpdb->prepare( "DELETE FROM $J WHERE run = %d AND event_id <= %d", $run, end( $rows )['event_id'] ) );
	return array( 'n' => count( $rows ), 'done' => count( $rows ) < $max );
}
/** Scores and averages kept for a while are worked out again. */
function cbm_scores_refresh() { foreach ( array( 'cbm_eng_all', 'cbm_eng_avg', 'cbm_besttime', 'cbm_tw_stats', 'cbm_tw_count' ) as $k ) delete_transient( $k ); do_action( 'cbm_tracking_reprocessed' ); }

/** Outgoing body → [clean html, html with tracked links (%%CBM_TOKEN%%), tracked link list]. */
function cbm_wrap_links( $html, $base ) {
	// our old pixels/links in quoted text are removed / turned back into the real links; data: pictures saved as files
	$html  = cbm_quote_style( cbm_host_images( cbm_clean_ours( $html ) ) );
	$html  = str_replace( array( 'href="http://www.', '>http://www.' ), array( 'href="https://www.', '>www.' ), make_clickable( $html ) ); // bare "www.x.org" text → https link, text unchanged
	$links = array();
	$qpos  = cbm_quote_pos( $html ); // links in quoted or forwarded text are left alone
	$tpl   = preg_replace_callback( '#(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2#is', function ( $m ) use ( &$links, $base, $qpos ) {
		if ( $m[0][1] >= $qpos ) return $m[0][0];
		$url = html_entity_decode( trim( $m[3][0] ), ENT_QUOTES, 'UTF-8' );
		if ( ! preg_match( '#^https?://#i', $url ) || cbm_skip_url( $url ) ) return $m[0][0];
		$i = array_search( $url, $links, true );
		if ( false === $i ) { $i = count( $links ); $links[] = $url; }
		return $m[1][0] . $m[2][0] . $base . 'c/%%CBM_TOKEN%%/' . $i . $m[2][0];
	}, $html, -1, $cnt, PREG_OFFSET_CAPTURE );
	return array( $html, $tpl, $links );
}
