<?php
/**
 * Where does it land? Sends a real copy, through the real route, to test mailboxes of your own and looks where it arrived.
 *   gmail  a connected Gmail or Google Workspace account (Gmail's labels say Primary, Promotions, Updates, Spam…)
 *   imap   Yahoo, iCloud or another mailbox opened with an app password (read only; the password is stored encrypted)
 *   hand   any other mailbox (Outlook.com takes no app passwords): you look and press where it is
 * Only confirmed mailboxes can be used: connected, signed in, or confirmed with a code (the same list as the tracking tests, lab.php).
 * The same copy shows whether SPF, DKIM and DMARC really passed (health.php), read from the headers the receiving side added.
 * A test says where THIS copy went in THIS mailbox. It promises nothing about other people's mailboxes, and nothing here opens, clicks
 * or answers a test to influence anyone's filters.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const CBM_PLACE_DAY = 60; // test copies a day
function cbm_place_t() { global $wpdb; return $wpdb->prefix . 'cbm_place'; }
add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_place_t() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  run varchar(16) NOT NULL,
  what varchar(10) NOT NULL DEFAULT 'place',
  seed varchar(20) NOT NULL,
  email varchar(190) NOT NULL,
  provider varchar(20) NOT NULL DEFAULT '',
  from_email varchar(190) NOT NULL,
  route varchar(60) NOT NULL DEFAULT '',
  variant varchar(20) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  mid varchar(190) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'waiting',
  place varchar(12) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  auth text NULL,
  created_at datetime NOT NULL,
  checked_at datetime NULL,
  PRIMARY KEY  (id),
  KEY run (run),
  KEY status (status),
  KEY from_email (from_email, created_at),
  KEY created_at (created_at)
) " . $wpdb->get_charset_collate() . ';' );
} );

function cbm_place_words() {
	return array( 'primary' => 'Primary', 'promotions' => 'Promotions', 'updates' => 'Updates', 'social' => 'Social', 'forums' => 'Forums', 'inbox' => 'Inbox', 'spam' => 'Spam', 'other' => 'Another folder', 'notfound' => 'Not found', 'unknown' => 'Unknown' );
}

/* ---------- test mailboxes ---------- */
function cbm_provider_of( $email ) {
	$d = substr( (string) strrchr( strtolower( $email ), '@' ), 1 );
	if ( preg_match( '/^(gmail|googlemail)\.com$/', $d ) ) return 'Gmail';
	if ( preg_match( '/^(outlook|hotmail|live|msn)\./', $d ) ) return 'Outlook';
	if ( preg_match( '/^(yahoo\.|ymail\.com|rocketmail\.com|aol\.com)/', $d ) ) return 'aol.com' === $d ? 'AOL' : 'Yahoo';
	if ( preg_match( '/^(icloud|me|mac)\.com$/', $d ) ) return 'iCloud';
	return function_exists( 'cbm_g_has' ) && cbm_g_has( $email ) ? 'Google Workspace' : 'Other';
}
/** Test mailboxes: [ id => { email, kind, provider, on, ok, … } ]. Option cbm_seeds keeps the choice (on) and the IMAP sign-ins; connected Gmail
 *  accounts and the confirmed addresses of the tracking tests are always offered, Gmail off until chosen. */
function cbm_seeds( $only_ready = false ) {
	$all = get_option( 'cbm_seeds', array() ); $all = is_array( $all ) ? $all : array(); $out = array();
	foreach ( function_exists( 'cbm_g_accounts' ) ? cbm_g_accounts() : array() as $e => $a ) {
		if ( ! empty( $a['error'] ) ) continue;
		$id = 'g' . substr( md5( $e ), 0, 10 );
		$out[ $id ] = array( 'email' => $e, 'kind' => 'gmail', 'provider' => cbm_provider_of( $e ), 'on' => empty( $all[ $id ]['on'] ) ? 0 : 1, 'ok' => 1 );
	}
	foreach ( $all as $id => $s ) if ( 'imap' === ( $s['kind'] ?? '' ) ) $out[ $id ] = $s;
	$have = array_column( $out, 'email' );
	foreach ( function_exists( 'cbm_lab_addresses' ) ? cbm_lab_addresses() : array() as $e => $a ) {
		if ( in_array( $e, $have, true ) ) continue;
		$id = 'h' . substr( md5( $e ), 0, 10 );
		$out[ $id ] = array( 'email' => $e, 'kind' => 'hand', 'provider' => cbm_provider_of( $e ), 'on' => (int) ( $all[ $id ]['on'] ?? 1 ), 'ok' => empty( $a['ok'] ) ? 0 : 1 );
	}
	return $only_ready ? array_filter( $out, function ( $s ) { return ! empty( $s['on'] ) && ! empty( $s['ok'] ); } ) : $out;
}
function cbm_seeds_save( $id, $row ) {
	$all = get_option( 'cbm_seeds', array() ); $all = is_array( $all ) ? $all : array();
	if ( null === $row ) unset( $all[ $id ] ); else $all[ $id ] = $row;
	update_option( 'cbm_seeds', $all, false );
}
function cbm_seeds_public() {
	$o = array();
	foreach ( cbm_seeds() as $id => $s ) $o[] = array( 'id' => $id, 'email' => $s['email'], 'kind' => $s['kind'], 'provider' => $s['provider'], 'on' => (int) ! empty( $s['on'] ), 'ok' => (int) ! empty( $s['ok'] ) );
	return $o;
}
/** Mail server to read a mailbox from, or null when only a look by hand works. */
function cbm_imap_host( $email ) {
	return array( 'Yahoo' => 'imap.mail.yahoo.com', 'AOL' => 'imap.aol.com', 'iCloud' => 'imap.mail.me.com' )[ cbm_provider_of( $email ) ] ?? null;
}

/* ---------- a very small IMAP reader (TLS, read only) ---------- */
class CBM_Imap {
	private $f; private $n = 0; public $err = '';
	public function __construct( $host, $port = 993 ) {
		$loc = defined( 'CBM_TEST_LOCAL' ) && CBM_TEST_LOCAL && in_array( $host, array( '127.0.0.1', 'localhost' ), true );
		$ip  = cbm_host_pin( $host );
		if ( ! $ip ) { $this->err = false === $ip ? 'That server address can’t be used.' : 'The mail server ' . $host . ' was not found.'; return; }
		$ctx = stream_context_create( array( 'ssl' => array( 'peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => true, 'verify_peer_name' => true ) ) );
		$this->f = @stream_socket_client( ( $loc ? 'tcp://' : 'ssl://' ) . ( false !== strpos( $ip, ':' ) ? "[$ip]" : $ip ) . ':' . (int) $port, $no, $es, 8, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $this->f ) { $this->err = 'Could not reach ' . $host . ' securely.'; return; }
		stream_set_timeout( $this->f, 10 );
		if ( 0 !== strpos( (string) fgets( $this->f, 4096 ), '* OK' ) ) { $this->err = 'The mail server did not answer.'; $this->f = null; }
	}
	public static function q( $s ) { return '"' . addcslashes( preg_replace( '/[\r\n\0]/', '', (string) $s ), '"\\' ) . '"'; }
	/** One command → [ok, lines]. Text sent as a literal ({123}) is put in the line it belongs to. */
	public function cmd( $c ) {
		if ( ! $this->f ) return array( false, array() );
		$tag = 'c' . ( ++$this->n ); $out = array(); $size = 0;
		fwrite( $this->f, "$tag $c\r\n" );
		while ( ! feof( $this->f ) && $size < 2000000 ) {
			$l = fgets( $this->f, 65536 ); if ( false === $l ) break;
			while ( preg_match( '/\{(\d+)\}\r?\n$/', $l, $m ) ) {
				$need = min( 1000000, (int) $m[1] ); $b = '';
				while ( strlen( $b ) < $need && ! feof( $this->f ) ) { $x = fread( $this->f, min( 8192, $need - strlen( $b ) ) ); if ( false === $x || '' === $x ) break; $b .= $x; }
				$l .= $b . (string) fgets( $this->f, 65536 );
			}
			$size += strlen( $l );
			if ( 0 === strpos( $l, "$tag " ) ) { $ok = 0 === stripos( $l, "$tag OK" ); if ( ! $ok ) $this->err = trim( substr( $l, strlen( $tag ) + 1 ) ); return array( $ok, $out ); }
			$out[] = $l;
		}
		$this->err = 'The mail server stopped answering.'; $this->f = null;
		return array( false, $out );
	}
	public function login( $u, $p ) { list( $ok ) = $this->cmd( 'LOGIN ' . self::q( $u ) . ' ' . self::q( $p ) ); if ( ! $ok && '' === $this->err ) $this->err = 'Sign-in refused.'; return $ok; }
	/** [ name => is it a spam folder? ], Inbox and spam first, a few others after. */
	public function folders() {
		list( , $L ) = $this->cmd( 'LIST "" "*"' ); $a = array( 'INBOX' => false ); $o = array();
		foreach ( $L as $l ) if ( preg_match( '/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (?:"((?:[^"\\\\]|\\\\.)*)"|\{\d+\}\r?\n([^\r\n]*)|(\S+))/i', $l, $m ) && false === stripos( $m[1], '\\Noselect' ) ) {
			$n = '' !== ( $m[2] ?? '' ) ? stripslashes( $m[2] ) : ( '' !== ( $m[3] ?? '' ) ? $m[3] : (string) ( $m[4] ?? '' ) );
			if ( preg_match( '/\\\\Junk/i', $m[1] ) || preg_match( '#(^|[/.])(junk|spam|bulk)( ?e?-?mail)?$#i', $n ) ) $a[ $n ] = true;
			elseif ( 'INBOX' !== strtoupper( $n ) && ! preg_match( '/\\\\(Sent|Drafts|Trash|All)/i', $m[1] ) ) $o[ $n ] = false;
		}
		return $a + array_slice( $o, 0, 12, true );
	}
	/** Look for one Message-ID → [ folder, spam?, headers ] or null. */
	public function find( $mid ) {
		foreach ( $this->folders() as $n => $spam ) {
			if ( ! $this->cmd( 'EXAMINE ' . self::q( $n ) )[0] ) { if ( $this->f ) $this->err = ''; continue; }
			list( $ok, $L ) = $this->cmd( 'UID SEARCH HEADER Message-ID ' . self::q( $mid ) );
			if ( ! $ok || ! preg_match( '/^\* SEARCH ([\d ]*\d)/im', implode( '', $L ), $m ) ) continue;
			$u = explode( ' ', trim( $m[1] ) );
			list( , $h ) = $this->cmd( 'UID FETCH ' . (int) end( $u ) . ' (BODY.PEEK[HEADER])' ); // PEEK: stays unread
			return array( $n, $spam, implode( '', $h ) );
		}
		return null;
	}
	public function bye() { if ( $this->f ) { @fwrite( $this->f, "z LOGOUT\r\n" ); @fclose( $this->f ); $this->f = null; } }
}

/* ---------- what the receiving side wrote in the headers ---------- */
/**
 * Authentication-Results and Received → what really passed. $headers: [ [name, value], … ] in order, newest first.
 * → [ spf, dkim, dmarc (pass|fail|softfail|none|…|''), spf_domain, dkim_domain, selector, aligned_spf, aligned_dkim, ip, tls ]
 */
function cbm_auth_parse( $headers, $from_email, $trust = '' ) {
	$fd  = cbm_org_domain( substr( (string) strrchr( $from_email, '@' ), 1 ) );
	$r   = array( 'spf' => '', 'dkim' => '', 'dmarc' => '', 'spf_domain' => '', 'dkim_domain' => '', 'selector' => '', 'aligned_spf' => 0, 'aligned_dkim' => 0, 'ip' => '', 'tls' => '' );
	$id0 = null;
	foreach ( $headers as $h ) {
		$n = strtolower( $h[0] ); $v = preg_replace( '/\s+/', ' ', (string) $h[1] );
		if ( 'received' === $n && '' === $r['tls'] && preg_match( '/version=(TLS[\w.]+)|using (TLSv?[\d.]+)|\bESMTPS\b/i', $v, $m ) ) $r['tls'] = ! empty( $m[1] ) ? $m[1] : ( ! empty( $m[2] ) ? $m[2] : 'yes' );
		if ( 'authentication-results' !== $n ) continue;
		$id = cbm_org_domain( strtolower( trim( strtok( $v, '; ' ) ) ) );
		if ( '' !== $trust && $id !== $trust ) continue; // someone else's claim, written before it reached this mailbox
		if ( null === $id0 ) $id0 = $id; elseif ( $id !== $id0 ) continue;
		if ( preg_match( '/designates ([0-9a-f.:]+) as/i', $v, $m ) ) $r['ip'] = $m[1];
		$plain = $v; do { $plain = preg_replace( '/\([^()]*\)/', '', $plain, -1, $c ); } while ( $c );
		foreach ( explode( ';', $plain ) as $p ) {
			if ( ! preg_match( '/^\s*(spf|dkim|dmarc)\s*=\s*([a-z]+)/i', $p, $m ) ) continue;
			$k = strtolower( $m[1] ); $s = strtolower( $m[2] );
			$dom = function ( $rx ) use ( $p ) { return preg_match( '/' . $rx . '=(?:[^\s;@]*@)?([a-z0-9.-]+\.[a-z]{2,})/i', $p, $x ) ? strtolower( $x[1] ) : ''; };
			if ( 'dmarc' === $k && '' === $r['dmarc'] ) $r['dmarc'] = $s;
			if ( 'spf' === $k && '' === $r['spf'] ) { $r['spf'] = $s; $r['spf_domain'] = $dom( 'smtp\.(?:mailfrom|helo)' ); $r['aligned_spf'] = 'pass' === $s && cbm_org_domain( $r['spf_domain'] ) === $fd ? 1 : 0; }
			if ( 'dkim' === $k && ! $r['aligned_dkim'] ) {
				$d  = $dom( 'header\.(?:i|d)' ); $al = 'pass' === $s && cbm_org_domain( $d ) === $fd;
				if ( '' === $r['dkim'] || $al || ( 'pass' === $s && 'pass' !== $r['dkim'] ) ) { $r['dkim'] = $s; $r['dkim_domain'] = $d; $r['selector'] = preg_match( '/header\.s=([\w.-]+)/i', $p, $x ) ? $x[1] : ''; }
				if ( $al ) $r['aligned_dkim'] = 1;
			}
		}
	}
	return $r;
}
function cbm_headers_list( $raw ) {
	$o = array();
	foreach ( explode( "\n", preg_replace( '/\r?\n[ \t]+/', ' ', (string) $raw ) ) as $l ) if ( preg_match( '/^([A-Za-z0-9-]+):\s?(.*)$/', rtrim( $l ), $m ) ) $o[] = array( $m[1], $m[2] );
	return $o;
}

/* ---------- sending a test ---------- */
/** One email to one address through the route this From address really uses. → Message-ID (without <>) or WP_Error */
function cbm_route_send( $from, $to, $subject, $doc, $text, $extra = array(), $atts = array() ) {
	$fe  = cbm_email_of( $from );
	$mid = 'cbm-test-' . strtolower( wp_generate_password( 16, false ) ) . '@' . preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) );
	$p   = array( 'from' => $from, 'subject' => $subject, 'html' => $doc, 'text' => $text, 'attachments' => $atts, 'toName' => '', 'toEmail' => '<' . $to . '>', 'cbm_mid' => '<' . $mid . '>', 'cbm_extra' => $extra );
	if ( function_exists( 'cbm_g_has' ) && cbm_g_has( $fe ) ) {
		$p['cbm_extra']['Message-ID'] = $p['cbm_mid']; $p['cbm_fast'] = 1;
		$r = cbm_g_send( $fe, $p, '' );
		if ( is_wp_error( $r ) ) return $r;
		$g = empty( $r['id'] ) ? $r : cbm_g_call( $fe, 'GET', 'messages/' . $r['id'], array( 'format' => 'metadata', 'metadataHeaders' => array( 'Message-ID' ) ) ); // Google may give it its own id
		$m = is_wp_error( $g ) ? '' : trim( cbm_g_hdr( $g, 'Message-ID' ), " <>\t" );
		return '' !== $m ? substr( $m, 0, 190 ) : $mid;
	}
	$err = null;
	return cbm_mail_one( $to, '<' . $to . '>', '', $p, $err ) ? $mid : new WP_Error( 'cbm', $err ? $err : 'The mail server did not accept it.' );
}
function cbm_route_name( $from ) {
	$e = cbm_email_of( $from );
	return function_exists( 'cbm_g_has' ) && cbm_g_has( $e ) ? ( 'Gmail' === cbm_provider_of( $e ) ? 'Gmail' : 'Google Workspace' ) : cbm_out_name();
}
/** The versions that can be compared: [ html, tracked? ]. "as" = as written, "light" = no layout and pictures, "plain" = words only. */
function cbm_place_variant( $html, $v ) {
	list( $k, $track ) = array_pad( explode( '-', $v ), 2, 't' );
	if ( 'light' === $k ) $html = str_replace( 'https://unsubscribe.invalid/', '{unsubscribe}', wp_kses( preg_replace( '#</(td|tr|h[1-6])>#i', '<br>', str_replace( '{unsubscribe}', 'https://unsubscribe.invalid/', $html ) ), array( 'p' => array(), 'br' => array(), 'div' => array(), 'b' => array(), 'strong' => array(), 'i' => array(), 'em' => array(), 'a' => array( 'href' => array() ), 'ul' => array(), 'ol' => array(), 'li' => array() ), array( 'http', 'https', 'mailto', 'tel' ) ) );
	if ( 'plain' === $k ) $html = nl2br( esc_html( cbm_text( $html ) ) );
	return array( $html, 'n' !== $track );
}
function cbm_place_variants() { return array( 'as-t' => 'As written, with tracking', 'as-n' => 'As written, no tracking', 'light-t' => 'Lightly formatted, with tracking', 'light-n' => 'Lightly formatted, no tracking', 'plain-n' => 'Words only, no tracking' ); }

/** @return array|WP_Error [ run, rows ] */
function cbm_place_start( $from, $subject, $html, $seeds, $variants = array( 'as-t' ), $mailtype = '', $what = 'place', $atts = array() ) {
	global $wpdb;
	$ready = 'health' === $what ? array_filter( cbm_seeds(), function ( $s ) { return ! empty( $s['ok'] ); } ) : cbm_seeds( true ); $seeds = array_values( array_intersect( array_keys( $ready ), (array) $seeds ) );
	$from_email = cbm_email_of( $from ); $variants = array_values( array_intersect( array_keys( cbm_place_variants() ), (array) $variants ) );
	if ( ! $seeds ) return new WP_Error( 'cbm', 'Choose at least one test mailbox.', array( 'status' => 400 ) );
	$seeds = array_values( array_filter( $seeds, function ( $id ) use ( $ready, $from_email ) { return $ready[ $id ]['email'] !== $from_email; } ) );
	if ( ! $seeds ) return new WP_Error( 'cbm', 'A mailbox can’t test email from itself. Choose another test mailbox, or another From address.', array( 'status' => 400 ) );
	if ( ! $variants ) $variants = array( 'as-t' );
	$day = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . cbm_place_t() . ' WHERE created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY' );
	if ( $day + count( $seeds ) * count( $variants ) > CBM_PLACE_DAY ) return new WP_Error( 'cbm', 'That is a lot of tests for one day (up to ' . CBM_PLACE_DAY . '). Try again tomorrow, or choose fewer.', array( 'status' => 429 ) );
	$run  = strtolower( wp_generate_password( 12, false ) ); $base = cbm_track_base( $from ); $route = cbm_route_name( $from );
	$who  = array( 'first' => '', 'last' => '', 'title' => '', 'name' => '' );
	if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 120 );
	foreach ( $variants as $v ) {
		list( $h, $track ) = cbm_place_variant( $html, $v );
		if ( 'list' === $mailtype && ! cbm_unsub_has( $h ) ) $h .= '<div style="margin-top:24px;font-size:12px;color:#777777">You’re receiving this because you’re on our email list. <a href="{unsubscribe}" style="color:#777777">Unsubscribe</a></div>'; // like a real mailing (sendq.php)
		list( $h, $tpl )   = cbm_wrap_links( $h, $base );
		$body = $track ? str_replace( '%%CBM_TOKEN%%', CBM_TEST_TOKEN, $tpl ) : $h; // the test token counts nothing
		$uns  = cbm_unsub_has( $body );
		$body = cbm_unsub_apply( cbm_fill( $body, $who, true ), $base, CBM_TEST_TOKEN );
		$doc  = cbm_doc_wrap( $body, $mailtype, $track ? '<img src="' . esc_url( $base . 'o/' . CBM_TEST_TOKEN ) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">' : '' );
		$p    = array(); if ( $uns ) cbm_unsub_headers( $p, $base, CBM_TEST_TOKEN );
		foreach ( $seeds as $id ) {
			$to  = $ready[ $id ]['email']; $sub = cbm_fill( $subject, $who, false );
			$mid = cbm_route_send( $from, $to, $sub, $doc, cbm_text( $body ), $p['cbm_extra'] ?? array(), $atts );
			$bad = is_wp_error( $mid );
			$wpdb->insert( cbm_place_t(), array( 'run' => $run, 'what' => $what, 'seed' => $id, 'email' => $to, 'provider' => $ready[ $id ]['provider'], 'from_email' => $from_email, 'route' => mb_substr( $route, 0, 60 ), 'variant' => $v, 'subject' => mb_substr( $sub, 0, 255 ),
				'mid' => $bad ? '' : $mid, 'status' => $bad ? 'failed' : ( 'hand' === $ready[ $id ]['kind'] ? 'hand' : 'waiting' ), 'note' => $bad ? mb_substr( $mid->get_error_message(), 0, 255 ) : '', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		}
	}
	return array( 'run' => $run, 'rows' => cbm_place_rows( $run ) );
}
function cbm_place_rows( $run = '', $limit = 200 ) {
	global $wpdb;
	$w = cbm_place_words(); $vs = cbm_place_variants();
	$rows = (array) $wpdb->get_results( 'SELECT * FROM ' . cbm_place_t() . ( $run ? $wpdb->prepare( ' WHERE run = %s ORDER BY id', $run ) : " WHERE what = 'place' ORDER BY id DESC LIMIT " . (int) $limit ), ARRAY_A );
	return array_map( function ( $r ) use ( $w, $vs ) {
		return array( 'id' => (int) $r['id'], 'run' => $r['run'], 'email' => $r['email'], 'provider' => $r['provider'], 'from' => $r['from_email'], 'route' => $r['route'], 'variant' => $vs[ $r['variant'] ] ?? '', 'subject' => $r['subject'], 'status' => $r['status'], 'place' => $r['place'],
			'word' => $w[ $r['place'] ] ?? '', 'note' => $r['note'], 'auth' => $r['auth'] ? json_decode( $r['auth'], true ) : null, 'at' => $r['created_at'] . 'Z' );
	}, $rows );
}
/** Look for test copies that have not been found yet. */
function cbm_place_check( $run = '' ) {
	global $wpdb;
	$rows = (array) $wpdb->get_results( 'SELECT * FROM ' . cbm_place_t() . " WHERE status = 'waiting'" . ( $run ? $wpdb->prepare( ' AND run = %s', $run ) : '' ) . ' ORDER BY id LIMIT 40', ARRAY_A );
	if ( ! $rows ) return 0;
	$seeds = cbm_seeds(); $box = array(); $end = microtime( true ) + 25;
	$set   = function ( $id, $v ) use ( $wpdb ) { if ( isset( $v['note'] ) ) $v['note'] = mb_substr( $v['note'], 0, 255 ); $wpdb->update( cbm_place_t(), $v + array( 'checked_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) ); };
	foreach ( $rows as $r ) {
		if ( microtime( true ) > $end ) break;
		$s = $seeds[ $r['seed'] ] ?? null; $age = time() - strtotime( $r['created_at'] . ' UTC' ); $v = null; $why = '';
		if ( ! $s ) $why = 'This test mailbox was removed.';
		elseif ( 'gmail' === $s['kind'] ) {
			$l = cbm_g_call( $s['email'], 'GET', 'messages', array( 'q' => 'in:anywhere rfc822msgid:' . $r['mid'], 'includeSpamTrash' => 'true', 'maxResults' => 1 ) );
			if ( is_wp_error( $l ) ) $why = $l->get_error_message();
			elseif ( ! empty( $l['messages'][0]['id'] ) ) {
				$m = cbm_g_call( $s['email'], 'GET', 'messages/' . rawurlencode( $l['messages'][0]['id'] ), array( 'format' => 'metadata', 'metadataHeaders' => array( 'Authentication-Results', 'Received' ) ) );
				if ( ! is_wp_error( $m ) ) $v = array( 'place' => cbm_place_of_labels( (array) ( $m['labelIds'] ?? array() ) ), 'auth' => cbm_auth_parse( array_map( function ( $h ) { return array( $h['name'], $h['value'] ); }, (array) ( $m['payload']['headers'] ?? array() ) ), $r['from_email'], 'google.com' ), 'note' => '' );
			}
		} elseif ( 'imap' === $s['kind'] ) {
			if ( ! isset( $box[ $r['seed'] ] ) ) { $i = new CBM_Imap( $s['host'], (int) $s['port'] ); if ( '' === $i->err ) $i->login( $s['user'], cbm_g_dec( $s['pass'] ) ); $box[ $r['seed'] ] = $i; }
			$i = $box[ $r['seed'] ];
			$f = '' === $i->err ? $i->find( $r['mid'] ) : null;
			if ( $f ) { $in = 'INBOX' === strtoupper( $f[0] ); $v = array( 'place' => $f[1] ? 'spam' : ( $in ? 'inbox' : 'other' ), 'auth' => cbm_auth_parse( cbm_headers_list( preg_replace( '/^\* \d+ FETCH[^\n]*\n/', '', $f[2] ) ), $r['from_email'] ), 'note' => $f[1] || $in ? '' : 'In the folder “' . $f[0] . '”' ); }
			else $why = $i->err;
		}
		if ( $v ) $set( $r['id'], array( 'status' => 'found', 'place' => $v['place'], 'auth' => wp_json_encode( $v['auth'] ), 'note' => $v['note'] ) );
		elseif ( $why && $age > 600 ) $set( $r['id'], array( 'status' => 'done', 'place' => 'unknown', 'note' => 'Could not look: ' . $why ) );
		elseif ( $why ) $set( $r['id'], array( 'note' => $why ) );
		elseif ( $age > 3600 ) $set( $r['id'], array( 'status' => 'done', 'place' => 'notfound', 'note' => 'It did not arrive within an hour.' ) );
	}
	foreach ( $box as $i ) $i->bye();
	return count( $rows );
}
/** Gmail labels → where it is. Without a tab label (tabs switched off, or Workspace) it is just "Inbox". */
function cbm_place_of_labels( $l ) {
	if ( in_array( 'SPAM', $l, true ) ) return 'spam';
	if ( ! in_array( 'INBOX', $l, true ) ) return 'other';
	foreach ( array( 'CATEGORY_PROMOTIONS' => 'promotions', 'CATEGORY_UPDATES' => 'updates', 'CATEGORY_SOCIAL' => 'social', 'CATEGORY_FORUMS' => 'forums', 'CATEGORY_PERSONAL' => 'primary' ) as $k => $v ) if ( in_array( $k, $l, true ) ) return $v;
	return 'inbox';
}
add_action( 'cbm_sched_tick', function () { cbm_place_check(); }, 45 );

/* ---------- REST (administrators) ---------- */
add_action( 'rest_api_init', function () {
	$adm = function () { return cbm_can() && current_user_can( 'manage_options' ); };
	$r   = function ( $p, $m, $cb ) use ( $adm ) { register_rest_route( 'cbmail/v1', $p, array( 'methods' => $m, 'callback' => $cb, 'permission_callback' => $adm ) ); };
	$bad = function ( $t, $c = 400 ) { return new WP_Error( 'cbm', $t, array( 'status' => $c ) ); };
	$lab = function ( $p ) { $r = new WP_REST_Request( 'POST', '/cbmail/v1/lab/address' ); foreach ( $p as $k => $v ) $r->set_param( $k, $v ); return cbm_lab_r_address( $r ); };
	$rid = function ( $q ) { return preg_replace( '/[^a-z0-9]/', '', (string) $q['run'] ); };
	$r( '/placement', 'GET', function ( $q ) use ( $rid ) { return array( 'seeds' => cbm_seeds_public(), 'rows' => cbm_place_rows( $rid( $q ) ), 'variants' => cbm_place_variants(), 'places' => cbm_place_words() ); } );
	$r( '/placement/check', 'POST', function ( $q ) use ( $rid ) { cbm_place_check( $rid( $q ) ); return array( 'rows' => cbm_place_rows( $rid( $q ) ) ); } );
	$r( '/placement/start', 'POST', function ( $q ) use ( $bad ) {
		$s = cbm_check_state( $q );
		if ( ! $s['from'] ) return $bad( 'Choose a From address.' );
		if ( '' === $s['subject'] || '' === trim( wp_strip_all_tags( $s['html'] ) ) ) return $bad( 'Write a subject and a message first.' );
		$atts = array();
		if ( (int) $q['draft_id'] && function_exists( 'cbm_draft_atts' ) ) foreach ( cbm_draft_atts( (int) $q['draft_id'], (array) json_decode( (string) $q['keep_atts'], true ) ) as $a ) $atts[] = array( 'fullPath' => $a['path'], 'mime_type' => $a['mime'], 'cleanName' => $a['name'] );
		$list = 'list' === $s['opts']['mailtype'] || ( cbm_unsub_has( $s['html'] ) && 'personal' !== $s['opts']['mailtype'] );
		return cbm_place_start( $s['from'], $s['subject'], $s['html'], (array) json_decode( (string) $q['seeds'], true ), (array) json_decode( (string) $q['variants'], true ), $list ? 'list' : 'personal', 'place', $atts );
	} );
	$r( '/placement/mark', 'POST', function ( $q ) use ( $bad ) { // you looked in the mailbox yourself
		global $wpdb;
		$p = (string) $q['place']; if ( ! isset( cbm_place_words()[ $p ] ) ) return $bad( 'Choose where it was.' );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . cbm_place_t() . " SET status = 'done', place = %s, note = 'Checked by hand', checked_at = UTC_TIMESTAMP() WHERE id = %d AND status IN ('hand','done')", $p, (int) $q['id'] ) );
		return array( 'ok' => true );
	} );
	$r( '/placement/seed', 'POST', function ( $q ) use ( $bad, $lab ) {
		$do = (string) $q['do']; $id = preg_replace( '/[^a-z0-9]/', '', (string) $q['id'] ); $all = cbm_seeds();
		if ( 'on' === $do && isset( $all[ $id ] ) ) { $row = $all[ $id ]; if ( empty( $row['ok'] ) ) return $bad( 'Confirm this mailbox first.' ); $row['on'] = empty( $q['on'] ) ? 0 : 1; cbm_seeds_save( $id, $row ); }
		elseif ( 'remove' === $do && isset( $all[ $id ] ) ) {
			cbm_seeds_save( $id, null );
			if ( 'hand' === $all[ $id ]['kind'] ) { $L = cbm_lab_addresses(); unset( $L[ $all[ $id ]['email'] ] ); update_option( 'cbm_lab_addr', $L, false ); }
		} elseif ( 'code' === $do && isset( $all[ $id ] ) && 'hand' === $all[ $id ]['kind'] ) {
			$x = $lab( array( 'do' => 'confirm', 'email' => $all[ $id ]['email'], 'code' => (string) $q['code'] ) ); if ( is_wp_error( $x ) ) return $x;
		} elseif ( 'add' === $do ) {
			$e = strtolower( sanitize_email( (string) $q['email'] ) );
			if ( ! is_email( $e ) ) return $bad( 'That email address is not valid.' );
			if ( empty( $q['mine'] ) ) return $bad( 'Tick that this is your own mailbox.' );
			foreach ( $all as $s ) if ( $s['email'] === $e && ( 'hand' !== $s['kind'] || ( $s['ok'] && '' === trim( (string) $q['pass'] ) ) ) ) return $bad( 'That mailbox is already on the list.' );
			if ( count( $all ) > 20 ) return $bad( 'That is enough test mailboxes. Remove one first.' );
			$id  = 's' . strtolower( wp_generate_password( 10, false ) ); $row = array( 'email' => $e, 'provider' => cbm_provider_of( $e ), 'added' => time(), 'on' => 1 );
			$pass = trim( (string) $q['pass'] );
			if ( '' !== $pass ) {
				$host = trim( (string) $q['host'] ); if ( '' === $host ) $host = (string) cbm_imap_host( $e );
				if ( '' === $host ) return $bad( 'Type the incoming mail server (IMAP), or leave the password empty and look by hand.' );
				$port = (int) $q['port'] ? (int) $q['port'] : 993; if ( 993 !== $port && ! defined( 'CBM_TEST_LOCAL' ) ) return $bad( 'Only the secure mail port (993) can be used.' );
				$user = trim( (string) $q['user'] ); if ( '' === $user ) $user = $e;
				$i = new CBM_Imap( $host, $port ); if ( '' === $i->err ) $i->login( $user, $pass );
				$err = $i->err; $i->bye();
				if ( '' !== $err ) return $bad( 'Could not sign in: ' . rtrim( $err, '.' ) . '. Most services want an app password here, not the usual one.' );
				$row += array( 'kind' => 'imap', 'host' => $host, 'port' => $port, 'user' => $user, 'pass' => cbm_g_enc( $pass ), 'ok' => 1 );
				cbm_seeds_save( $id, $row );
			} else { // a code goes to it (lab.php)
				if ( ! function_exists( 'cbm_lab_r_address' ) ) return $bad( 'Type the app password of this mailbox.' );
				$x = $lab( array( 'do' => 'add', 'email' => $e, 'agree' => 1, 'from' => cbm_default_from() ) ); if ( is_wp_error( $x ) ) return $x;
			}
		} else return $bad( 'Not found.', 404 );
		return array( 'seeds' => cbm_seeds_public() );
	} );
} );
