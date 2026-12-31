<?php
/**
 * Response buttons inside an email ("Count me in", "Maybe", "Can't make it"…).
 *
 * - The whole definition (labels, question, options) sits in the button block itself, in a class name cbmj-<base64url JSON>. So it survives
 *   cleaning, drafts, templates, schedules and resend. When an email goes out, cbm_acks_apply() draws the block again from that definition,
 *   with each person's own links, and the definition itself is not in the email that arrives.
 * - Links: <app address>/m/r/<token>/<n>. Always this app's own address, because a relay on another site only passes opens and clicks.
 * - Opening the page records nothing: mail scanners open links. Only the Confirm button (POST, with a signature made for the page) does.
 * - Answers are rows of cbm_response. A changed answer is a new row; the earlier one stays with current = 0.
 * - data (JSON): n = chosen buttons, comment, att(endees), call(back time), name / who = person who typed their own name (then unv = 1: not checked),
 *   by = 'staff' when it was entered by someone signed in to Chabad Mail, act = CiviCRM activity.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- the definition ---------- */
function cbm_acks_clean_def( $d ) {
	if ( ! is_array( $d ) ) return null;
	$t = function ( $v, $n ) { return mb_substr( trim( str_replace( array( '{', '}' ), '', sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ) ) ), 0, $n ); };
	$b = array();
	foreach ( array_slice( (array) ( $d['b'] ?? array() ), 0, 10 ) as $x ) { $x = $t( $x, 60 ); if ( '' !== $x && ! in_array( $x, $b, true ) ) $b[] = $x; }
	if ( ! $b ) return null;
	$bit = function ( $k ) use ( $d ) { return empty( $d[ $k ] ) ? 0 : 1; };
	return array( 'q' => $t( $d['q'] ?? '', 160 ), 'b' => $b, 'm' => $bit( 'm' ), 'd' => is_string( $d['d'] ?? null ) && preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $d['d'] ) ? $d['d'] : '',
		'c' => $bit( 'c' ), 'a' => $bit( 'a' ), 't' => $bit( 't' ), 'f' => max( 0, min( 60, (int) ( $d['f'] ?? 0 ) ) ), 'v' => $bit( 'v' ), 'n' => $bit( 'n' ) );
}
const CBM_ACKS_RX = '#<table\b[^>]*\bcbmj-([A-Za-z0-9_-]{8,6000})[^>]*>.*?</table>#is';
function cbm_acks_dec( $s ) { return cbm_acks_clean_def( json_decode( (string) base64_decode( strtr( $s, '-_', '+/' ) ), true ) ); }
/** The live buttons of an email body (not ones in quoted text), or null. */
function cbm_acks_def( $html ) {
	if ( false === strpos( (string) $html, 'cbmj-' ) || ! preg_match( CBM_ACKS_RX, $html, $m, PREG_OFFSET_CAPTURE ) || $m[0][1] >= cbm_quote_pos( $html ) ) return null;
	return cbm_acks_dec( $m[1][0] );
}
/** Deadline as a unix time (typed in the site's time zone), 0 = none. */
function cbm_acks_due( $def ) {
	if ( '' === $def['d'] ) return 0;
	try { return ( new DateTime( $def['d'], wp_timezone() ) )->getTimestamp(); } catch ( Throwable $e ) { return 0; }
}
/** These links always use this app's own address. */
function cbm_acks_base( $base ) {
	$own = function_exists( 'cbm_app_live' ) && cbm_app_live() ? 'https://' . cbm_app_host() . '/m/' : home_url( '/m/' );
	return in_array( $base, array( $own, home_url( '/m/' ) ), true ) ? $base : $own;
}

/* ---------- into the email ---------- */
/** Draw the buttons for one copy. Call it wherever cbm_unsub_apply() is called, on the body and on the clean body (used for the plain text). */
function cbm_acks_apply( $html, $base, $token ) {
	$html = (string) $html;
	if ( false === strpos( $html, 'cbmj-' ) ) return $html;
	$qpos = cbm_quote_pos( $html ); $done = false;
	return preg_replace_callback( CBM_ACKS_RX, function ( $m ) use ( $base, $token, $qpos, &$done ) {
		$def = cbm_acks_dec( $m[1][0] );
		if ( ! $def ) return '';
		if ( $done || $m[0][1] >= $qpos ) return '<p>' . esc_html( ( '' !== $def['q'] ? $def['q'] . ' ' : '' ) . '[' . implode( '] [', $def['b'] ) . ']' ) . '</p>'; // one set per email; quoted ones are only text
		$done = true;
		return cbm_acks_html( $def, cbm_acks_base( $base ) . 'r/' . $token . '/' );
	}, $html, -1, $n, PREG_OFFSET_CAPTURE );
}
/** One button under the other: the one layout that is right in Outlook, Gmail and on phones. */
function cbm_acks_html( $def, $url ) {
	$f = 'font-family:Arial,Helvetica,sans-serif;';
	$h = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;margin:14px 0">';
	if ( '' !== $def['q'] ) $h .= '<tr><td style="padding:0 0 10px;' . $f . 'font-size:15px;line-height:1.4;font-weight:bold"><div>' . esc_html( $def['q'] ) . '</div></td></tr>';
	foreach ( $def['b'] as $i => $l )
		$h .= '<tr><td align="center" bgcolor="#1f6f78" style="background-color:#1f6f78;border-radius:8px;mso-padding-alt:11px 24px"><div><a href="' . esc_url( $url . $i ) . '" target="_blank" style="display:block;padding:11px 24px;' . $f . 'font-size:15px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px">' . esc_html( $l ) . '</a></div></td></tr>'
			. '<tr><td height="8" style="height:8px;font-size:0;line-height:0"></td></tr>';
	$due = cbm_acks_due( $def );
	return $h . '<tr><td style="' . $f . 'font-size:12px;line-height:1.4;color:#6b7280"><div>' . ( $due ? 'Please answer by ' . esc_html( wp_date( 'l, F j, g:i A', $due ) ) . '. ' : '' ) . 'The next page asks you to confirm your answer.</div></td></tr></table>';
}
/** Our response links in text that is quoted or forwarded belong to somebody else's copy: keep the words, drop the link. */
function cbm_acks_unlink( $html ) {
	if ( false === strpos( (string) $html, '/m/r/' ) ) return $html;
	$u    = 'https?://(?:www\.)?(?:' . cbm_track_hosts_rx() . ')(?::\d+)?/m/r/[A-Za-z0-9]{20}/\d{1,2}';
	$html = preg_replace( '#<a\b[^>]*\bhref\s*=\s*["\']?' . $u . '["\']?[^>]*>(.*?)</a>#is', '$1', $html );
	return preg_replace( '#\s*\(?(?:&lt;)?' . $u . '(?:&gt;)?\)?#i', '', $html );
}

/* ---------- the page ---------- */
add_action( 'wp_loaded', function () {
	$p = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( 0 === strncmp( $p, '/m/r/', 5 ) && preg_match( '#^/m/r/([A-Za-z0-9]{20})(?:/(\d{1,2}))?/?$#', $p, $m ) ) { cbm_acks_page( $m[1], isset( $m[2] ) ? (int) $m[2] : -1 ); exit; }
}, 1 );

function cbm_acks_sig( $token, $t ) { return $t . '.' . substr( hash_hmac( 'sha256', 'acks|' . $token . '|' . $t, wp_salt( 'nonce' ) ), 0, 24 ); }
function cbm_acks_sig_ok( $token, $sig ) {
	$t = (int) $sig;
	return $t > time() - 2 * DAY_IN_SECONDS && $t <= time() + 60 && hash_equals( cbm_acks_sig( $token, $t ), (string) $sig );
}
/** Too many tries from one address? $max per 10 minutes. */
function cbm_acks_flood( $what, $max ) {
	$k = 'cbm_ackf_' . $what . '_' . substr( md5( cbm_req_ip() ), 0, 16 );
	$x = get_transient( $k ); $x = is_array( $x ) && $x[1] > time() ? $x : array( 0, time() + 600 );
	$x[0]++; set_transient( $k, $x, max( 1, $x[1] - time() ) );
	return $x[0] > $max;
}
function cbm_acks_page( $token, $n ) {
	global $wpdb;
	nocache_headers();
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Frame-Options: DENY' );
	if ( defined( 'CBM_TEST_TOKEN' ) && CBM_TEST_TOKEN === $token ) { cbm_acks_out( 'This is a test email', '<p>The buttons work. In the real email, each person confirms their answer on this page, and nothing is recorded before that.</p>' ); return; }
	$t   = cbm_t();
	$msg = $wpdb->get_row( $wpdb->prepare( "SELECT m.id, m.email, m.name, m.kind, m.contact_id, m.batch_id, b.from_header, b.subject, b.body_html, b.sent_by, b.created_at sent FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.token = %s", $token ), ARRAY_A );
	$def = $msg ? cbm_acks_def( $msg['body_html'] ) : null;
	if ( ! $def ) {
		if ( cbm_acks_flood( 'miss', 30 ) ) { cbm_acks_out( 'Please try again later', '<p>Too many tries from this connection.</p>', '', 429 ); return; }
		cbm_acks_out( 'Link not found', '<p>This link isn’t valid anymore. Please answer by replying to the email.</p>', '', 404 ); return;
	}
	list( $org ) = cbm_hdr_split( $msg['from_header'] );
	$org   = '' !== $org ? $org : cbm_email_of( $msg['from_header'] );
	$group = 'all' === $msg['kind'] || '' === (string) $msg['email']; // one shared email: the link says nothing about who is answering
	$other = $group || ! empty( $_GET['o'] ) || ! empty( $_POST['o'] );
	$due   = cbm_acks_due( $def );
	if ( $due && time() > $due ) { cbm_acks_out( 'Answers are closed', '<p>The time to answer was ' . esc_html( wp_date( 'l, F j, g:i A', $due ) ) . '. You can still reply to the email.</p>', $org ); return; }

	$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
	$in   = $post ? wp_unslash( $_POST ) : array();
	$pick = $post ? array_map( 'intval', (array) ( $in['c'] ?? array() ) ) : array( $n );
	$pick = array_values( array_unique( array_filter( $pick, function ( $i ) use ( $def ) { return isset( $def['b'][ $i ] ); } ) ) ); sort( $pick );
	if ( ! $def['m'] ) $pick = array_slice( $pick, 0, 1 );
	$one  = function ( $k, $n ) use ( $in ) { return mb_substr( trim( sanitize_text_field( is_scalar( $in[ $k ] ?? '' ) ? (string) ( $in[ $k ] ?? '' ) : '' ) ), 0, $n ); };
	$err  = '';
	if ( $post ) {
		if ( cbm_acks_flood( 'post', 30 ) ) { cbm_acks_out( 'Please try again later', '<p>Too many answers came from this connection. Your answer was not recorded. Try again in a few minutes, or reply to the email.</p>', $org, 429 ); return; }
		$name = $one( 'name', 120 ); $mail = strtolower( sanitize_email( $one( 'email', 190 ) ) );
		if ( ! cbm_acks_sig_ok( $token, $one( 'k', 80 ) ) ) $err = 'This page was open for a long time. Please confirm once more.';
		elseif ( ! $pick ) $err = 'Please choose an answer.';
		elseif ( $other && ( '' === $name || ! is_email( $mail ) ) ) $err = 'Please enter your name and email address.';
		else {
			$x = array( 'n' => $pick );
			if ( $def['c'] && ( $v = mb_substr( trim( sanitize_textarea_field( is_scalar( $in['comment'] ?? '' ) ? (string) ( $in['comment'] ?? '' ) : '' ) ), 0, 1000 ) ) ) $x['comment'] = $v;
			if ( $def['a'] && (int) ( $in['att'] ?? 0 ) > 0 ) $x['att'] = min( 999, (int) $in['att'] );
			if ( $def['t'] && ( $v = $one( 'call', 120 ) ) ) $x['call'] = $v;
			if ( $other ) { $x['name'] = $name; $x['who'] = $mail; $x['unv'] = 1; }
			if ( cbm_own_view() ) $x['by'] = 'staff';
			$row = cbm_acks_record( $msg, $def, $x );
			if ( $row ) {
				$what = implode( ', ', array_map( function ( $i ) use ( $def ) { return $def['b'][ $i ]; }, $pick ) );
				cbm_acks_out( 'Thank you', '<p>Your answer was recorded:</p><p class="a">' . esc_html( $what ) . '</p>'
					. ( ! empty( $x['att'] ) ? '<p>' . $x['att'] . ( 1 === $x['att'] ? ' person' : ' people' ) . '</p>' : '' ) . ( ! empty( $x['call'] ) ? '<p>Best time to call: ' . esc_html( $x['call'] ) . '</p>' : '' )
					. '<p class="s">' . ( $due ? 'You can change it until ' . esc_html( wp_date( 'l, F j, g:i A', $due ) ) . '.' : 'Plans change? You can change your answer any time.' ) . '</p><p><a class="alt" href="' . esc_attr( cbm_acks_self( $token, $pick[0], $other && ! $group ) ) . '">Change my answer</a></p>', $org );
				if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request();
				if ( is_array( $row ) ) cbm_acks_after( $row, $msg, $def, $x );
				return;
			}
			$err = 'Your answer could not be saved. Please try again, or reply to the email.';
		}
	}
	// the question: nothing is recorded by showing it
	$first = $group ? '' : trim( (string) $msg['name'] );
	$to    = '' !== $first ? $first : cbm_unsub_mask( (string) $msg['email'] );
	$before = $other ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cbm_sig_t( 'response' ) . " WHERE msg_id = %d AND current = 1 AND email = %s", $msg['id'], strtolower( $msg['email'] ) ) );
	$h  = $err ? '<p class="e" role="alert">' . esc_html( $err ) . '</p>' : '';
	if ( $before ) $h .= '<p class="s">An answer was already recorded with this link. Confirming here replaces it.</p>';
	$h .= '<form method="post" action="' . esc_attr( cbm_acks_self( $token, max( 0, $n ), $other && ! $group ) ) . '"><input type="hidden" name="k" value="' . esc_attr( cbm_acks_sig( $token, time() ) ) . '">' . ( $other && ! $group ? '<input type="hidden" name="o" value="1">' : '' );
	$h .= '<fieldset><legend>' . ( $def['m'] ? 'Choose one or more' : 'Your answer' ) . '</legend>';
	foreach ( $def['b'] as $i => $l ) $h .= '<label class="r"><input type="' . ( $def['m'] ? 'checkbox' : 'radio' ) . '" name="c[]" value="' . $i . '"' . ( in_array( $i, $pick, true ) ? ' checked' : '' ) . '><span>' . esc_html( $l ) . '</span></label>';
	$h .= '</fieldset>';
	$val = function ( $k ) use ( $in ) { return esc_attr( is_scalar( $in[ $k ] ?? '' ) ? (string) ( $in[ $k ] ?? '' ) : '' ); };
	if ( $other ) $h .= '<label class="f">Your name<input type="text" name="name" required maxlength="120" autocomplete="name" value="' . $val( 'name' ) . '"></label><label class="f">Your email<input type="email" name="email" required maxlength="190" autocomplete="email" value="' . $val( 'email' ) . '"></label>';
	if ( $def['a'] ) $h .= '<label class="f">How many people, with you? <small>(optional)</small><input type="number" name="att" min="1" max="999" inputmode="numeric" value="' . $val( 'att' ) . '"></label>';
	if ( $def['t'] ) $h .= '<label class="f">Best time to call you <small>(optional)</small><input type="text" name="call" maxlength="120" placeholder="For example: Tuesday after 4 PM" value="' . $val( 'call' ) . '"></label>';
	if ( $def['c'] ) $h .= '<label class="f">Anything to add? <small>(optional)</small><textarea name="comment" rows="3" maxlength="1000">' . esc_textarea( is_scalar( $in['comment'] ?? '' ) ? (string) ( $in['comment'] ?? '' ) : '' ) . '</textarea></label>';
	$h .= '<button type="submit">Confirm my answer</button></form>';
	if ( ! $group ) $h .= $other ? '<p class="s"><a href="' . esc_attr( cbm_acks_self( $token, max( 0, $n ), false ) ) . '">Answer as ' . esc_html( $to ) . '</a></p>' : '<p class="s">This link was sent to ' . esc_html( $to ) . '. <a href="' . esc_attr( cbm_acks_self( $token, max( 0, $n ), true ) ) . '">Not you?</a></p>';
	$h .= '<p class="s">Nothing is recorded until you press Confirm. Your answer is only a message to ' . esc_html( $org ) . '. It never authorizes a payment or changes your details.' . ( $due ? ' Please answer by ' . esc_html( wp_date( 'l, F j, g:i A', $due ) ) . '.' : '' ) . '</p>';
	if ( cbm_own_view() ) $h .= '<p class="n">You are signed in to Chabad Mail. If you confirm here, the answer is marked as entered by your office.</p>';
	cbm_acks_out( '' !== $def['q'] ? $def['q'] : 'Please confirm your answer', $h, $org, $err ? 400 : 200, (string) $msg['subject'], cbm_email_of( $msg['from_header'] ) );
}
function cbm_acks_self( $token, $n, $o ) { return '/m/r/' . $token . '/' . (int) $n . ( $o ? '?o=1' : '' ); }

/** The institution's logo, only for emails from this website's own domain. */
function cbm_acks_logo( $from ) {
	if ( defined( 'CBM_STANDALONE' ) || ! function_exists( 'get_theme_mod' ) ) return '';
	$h = preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) );
	if ( '' !== $from && substr( strrchr( $from, '@' ), 1 ) !== $h ) return '';
	$u = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' );
	return $u ? $u : ( function_exists( 'has_site_icon' ) && has_site_icon() ? (string) get_site_icon_url( 192 ) : '' );
}
function cbm_acks_out( $title, $inner, $org = '', $code = 200, $subject = '', $from = '' ) {
	status_header( $code );
	header( 'Content-Type: text/html; charset=utf-8' );
	$logo = $org ? cbm_acks_logo( $from ) : '';
	echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $title ) . '</title><style>'
		. '*{box-sizing:border-box}body{margin:0;background:#eef2f5;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;color:#1d2530}'
		. '.c{max-width:460px;margin:7vh auto 32px;background:#fff;border-radius:16px;padding:32px 30px;box-shadow:0 6px 30px rgba(16,47,67,.08);text-align:center;overflow-wrap:anywhere}'
		. '.l{max-width:200px;max-height:72px;margin:0 auto 12px;display:block}.o{font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#1f6f78;font-weight:700}h1{font-size:23px;line-height:1.3;margin:10px 0 12px;color:#102f43}p{margin:0 0 14px}'
		. '.s{color:#5d6b78;font-size:14px;margin:16px 0 0}.a{font-size:19px;font-weight:700;color:#1f6f78}.e{background:#fdecea;color:#8c1d18;border-radius:10px;padding:10px 14px}.n{background:#fef7e0;color:#6b4700;border-radius:10px;padding:10px 14px;font-size:14px;margin:16px 0 0}'
		. 'fieldset{border:0;padding:0;margin:14px 0}legend{width:100%;font-size:14px;color:#5d6b78;margin-bottom:8px}.r{display:flex;align-items:center;gap:12px;text-align:left;border:1px solid #c9d3db;border-radius:12px;padding:13px 16px;margin:0 0 8px;cursor:pointer}.r input{width:20px;height:20px;flex:0 0 auto;margin:0;accent-color:#1f6f78}.r:has(input:checked){border-color:#1f6f78;background:#eef7f7;font-weight:600}'
		. '.f{display:block;text-align:left;font-size:14px;font-weight:600;margin:0 0 12px}.f small{font-weight:400;color:#5d6b78}.f input,.f textarea{display:block;width:100%;font:inherit;font-size:16px;font-weight:400;padding:11px 13px;border:1px solid #c9d3db;border-radius:10px;margin:5px 0 0;background:#fff;color:inherit}'
		. 'button{width:100%;font:inherit;font-weight:700;background:#1f6f78;color:#fff;border:0;border-radius:999px;padding:14px 28px;cursor:pointer;margin-top:4px}button:focus-visible,a:focus-visible{outline:3px solid #8cc5cb;outline-offset:2px}a{color:#1f6f78}a.alt{display:inline-block;font-weight:700;border:2px solid #1f6f78;border-radius:999px;padding:9px 24px;text-decoration:none;margin-top:4px}'
		. '@media(max-width:500px){.c{margin:16px 12px 24px;padding:24px 18px}}</style></head><body><main class="c">'
		. ( $logo ? '<img class="l" src="' . esc_url( $logo ) . '" alt="">' : '' ) . ( $org ? '<div class="o">' . esc_html( $org ) . '</div>' : '' ) . '<h1>' . esc_html( $title ) . '</h1>' . ( $subject ? '<p class="s" style="margin:0 0 14px">About the email “' . esc_html( cbm_fill( $subject, array( 'first' => 'friend' ), false ) ) . '”</p>' : '' ) . $inner . '</main></body></html>';
}

/* ---------- keeping the answer ---------- */
/** @return array|true|false the new row, true when the same answer was already there, false when it could not be saved */
function cbm_acks_record( $msg, $def, $x ) {
	global $wpdb;
	$T = cbm_sig_t( 'response' ); $lock = 'cbm_ack_' . (int) $msg['id'];
	$email = strtolower( (string) $msg['email'] );
	if ( ! empty( $x['unv'] ) ) { // typed by hand: count it for a recipient only when the shared email went to that address; never for the person a forwarded link belongs to
		$t = cbm_t();
		$email = '' === $email || 'all' === $msg['kind'] ? strtolower( (string) $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' AND email = %s LIMIT 1", $msg['batch_id'], $x['who'] ) ) ) : '';
	}
	$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
	$old = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, email, data, current, changed FROM $T WHERE msg_id = %d ORDER BY id", $msg['id'] ), ARRAY_A ) as $r ) {
		$d = (array) json_decode( (string) $r['data'], true );
		if ( (string) ( $d['who'] ?? '' ) === (string) ( $x['who'] ?? '' ) ) $old[] = $r + array( 'd' => $d );
	}
	$last = $old ? end( $old ) : null; $res = false;
	$cmp  = function ( $d ) { unset( $d['act'] ); ksort( $d ); return wp_json_encode( $d ); };
	if ( $last && $last['current'] && $cmp( $last['d'] ) === $cmp( $x ) ) $res = true; // pressed twice
	else {
		if ( ! empty( $last['d']['act'] ) ) $x['act'] = (int) $last['d']['act'];
		$row = array( 'batch_id' => (int) $msg['batch_id'], 'msg_id' => (int) $msg['id'], 'email' => $email, 'choice' => mb_substr( implode( ' · ', array_map( function ( $i ) use ( $def ) { return $def['b'][ $i ]; }, $x['n'] ) ), 0, 190 ),
			'data' => wp_json_encode( $x, JSON_UNESCAPED_UNICODE ), 'changed' => count( $old ), 'current' => 1, 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
		foreach ( $old as $r ) if ( $r['current'] ) $wpdb->update( $T, array( 'current' => 0 ), array( 'id' => (int) $r['id'] ) );
		$id = cbm_signal_add( 'response', $row );
		if ( $id ) $res = $row + array( 'id' => $id );
		elseif ( $last ) $wpdb->update( $T, array( 'current' => 1 ), array( 'id' => (int) $last['id'] ) );
	}
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	return $res;
}
/** After the thank-you page went out: tell the sender, CiviCRM. */
function cbm_acks_after( $row, $msg, $def, $x ) {
	$who = ! empty( $x['name'] ) ? $x['name'] : ( '' !== trim( (string) $msg['name'] ) ? $msg['name'] : $msg['email'] );
	if ( $def['n'] && empty( $x['by'] ) ) {
		try {
			$title = $who . ( $row['changed'] ? ' changed their answer: ' : ' answered: ' ) . $row['choice'];
			$text  = $msg['subject'] . ( ! empty( $x['att'] ) ? ' · ' . $x['att'] . ( 1 === $x['att'] ? ' person' : ' people' ) : '' ) . ( ! empty( $x['call'] ) ? ' · call ' . $x['call'] : '' ) . ( ! empty( $x['comment'] ) ? ' · “' . mb_substr( $x['comment'], 0, 120 ) . '”' : '' );
			$url   = cbm_app_rel( '#m' . (int) $msg['batch_id'] );
			if ( has_filter( 'cbm_acks_notify' ) ) apply_filters( 'cbm_acks_notify', false, compact( 'title', 'text', 'url', 'who', 'row', 'msg' ) ); // notify.php can take it over
			elseif ( function_exists( 'cbm_push_notify' ) ) cbm_push_notify( 'clicks', $title, $text, $url, 'a' . (int) $row['msg_id'] );
		} catch ( Throwable $e ) { error_log( 'Chabad Mail response notice: ' . $e->getMessage() ); }
	}
	if ( $def['v'] && empty( $x['unv'] ) && cbm_civi() && (int) $msg['contact_id'] ) cbm_acks_civi( $row, $msg, $x );
}
/** An "Inbound Email" activity from the person; a changed answer updates the same one. */
function cbm_acks_civi( $row, $msg, $x ) {
	global $wpdb;
	try {
		$cid = (int) $msg['contact_id']; $us = 0;
		if ( (int) $msg['sent_by'] ) { $r = civicrm_api3( 'UFMatch', 'get', array( 'uf_id' => (int) $msg['sent_by'], 'sequential' => 1 ) ); $us = (int) ( $r['values'][0]['contact_id'] ?? 0 ); }
		if ( ! $us ) $us = cbm_sender_contact();
		$det = '<p>Answered with a response button in the email “' . esc_html( $msg['subject'] ) . '”: <strong>' . esc_html( $row['choice'] ) . '</strong></p>';
		foreach ( array( 'att' => 'People', 'call' => 'Best time to call', 'comment' => 'Comment' ) as $k => $l ) if ( ! empty( $x[ $k ] ) ) $det .= '<p>' . $l . ': ' . nl2br( esc_html( (string) $x[ $k ] ) ) . '</p>';
		if ( $row['changed'] ) $det .= '<p>Changed ' . (int) $row['changed'] . ' time(s).</p>';
		$p = array( 'subject' => mb_substr( 'Answered “' . $row['choice'] . '”: ' . $msg['subject'], 0, 250 ), 'details' => $det, 'activity_date_time' => current_time( 'YmdHis' ) );
		$old = (int) ( ( (array) json_decode( $row['data'], true ) )['act'] ?? 0 );
		if ( $old && ! (int) civicrm_api3( 'Activity', 'getcount', array( 'id' => $old ) ) ) $old = 0;
		$a = civicrm_api3( 'Activity', 'create', $p + ( $old ? array( 'id' => $old ) : array( 'activity_type_id' => 'Inbound Email', 'status_id' => 'Completed', 'source_contact_id' => $cid, 'target_contact_id' => $us ? $us : $cid ) ) );
		$x['act'] = (int) $a['id'];
		$wpdb->update( cbm_sig_t( 'response' ), array( 'data' => wp_json_encode( $x, JSON_UNESCAPED_UNICODE ) ), array( 'id' => (int) $row['id'] ) );
	} catch ( Throwable $e ) { error_log( 'Chabad Mail response to CiviCRM: ' . $e->getMessage() ); }
}

/* ---------- "remind me about people who have not answered" ---------- */
/** An email with buttons went out: set one reminder for all of it. */
add_action( 'cbm_sent', function ( $batch ) {
	global $wpdb;
	$b   = $wpdb->get_row( $wpdb->prepare( "SELECT body_html, opts FROM " . cbm_t()['b'] . " WHERE id = %d AND mailtype <> 'test'", $batch ), ARRAY_A );
	$def = $b ? cbm_acks_def( $b['body_html'] ) : null;
	if ( ! $def || ! $def['f'] ) return;
	if ( function_exists( 'cbm_followup_add' ) ) { // the follow-ups list does it; a reminder chosen for this email in the compose window goes first
		$o = json_decode( (string) $b['opts'], true );
		if ( empty( $o['followup'] ) ) cbm_followup_add( array( 'type' => 'noreply', 'batch_id' => (int) $batch, 'days' => $def['f'], 'note' => 'Response buttons' ) );
		return;
	}
	$rem = (array) get_option( 'cbm_acks_rem', array() );
	$rem[ (int) $batch ] = array( 'due' => time() + $def['f'] * DAY_IN_SECONDS, 'done' => 0 );
	update_option( 'cbm_acks_rem', $rem, false );
}, 20 );
add_action( 'cbm_sched_tick', 'cbm_acks_tick', 26 );
function cbm_acks_tick() {
	global $wpdb;
	$t = cbm_t(); $rem = (array) get_option( 'cbm_acks_rem', array() ); $was = $rem;
	foreach ( $rem as $id => $x ) {
		if ( $x['done'] ) { if ( $x['due'] < time() - 90 * DAY_IN_SECONDS ) unset( $rem[ $id ] ); continue; }
		if ( time() < $x['due'] ) continue;
		$hold = function_exists( 'cbm_hold_until' ) ? (int) cbm_hold_until( 'followup' ) : ( cbm_is_shabbat_ts( time() ) ? 1 : 0 );
		if ( $hold ) continue;
		$rem[ $id ]['done'] = 1;
		$miss = cbm_acks_missing( $id );
		if ( ! $miss ) continue; // everybody answered
		$subj = (string) $wpdb->get_var( $wpdb->prepare( "SELECT subject FROM {$t['b']} WHERE id = %d", $id ) );
		$n    = count( $miss ); $names = implode( ', ', array_map( function ( $m ) { return $m['name'] ? $m['name'] : $m['email']; }, array_slice( $miss, 0, 3 ) ) ) . ( $n > 3 ? ' and ' . ( $n - 3 ) . ' more' : '' );
		if ( has_action( 'cbm_acks_due' ) ) do_action( 'cbm_acks_due', $id, $subj, $miss ); // the follow-ups list can take it over
		elseif ( function_exists( 'cbm_push_notify' ) ) cbm_push_notify( 'mail', 'No answer yet: ' . $names, $subj, cbm_app_rel( '#m' . $id ), 'an' . $id );
	}
	if ( $rem !== $was ) update_option( 'cbm_acks_rem', $rem, false );
}
/** People who got the email and have no current answer: [ [ email, name ] ]. */
function cbm_acks_missing( $batch ) {
	global $wpdb;
	$t = cbm_t();
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.email, m.name FROM {$t['m']} m WHERE m.batch_id = %d AND m.kind <> 'all' AND m.status <> 'failed' AND m.delivery NOT IN ('bounced', 'rejected')
		AND NOT EXISTS (SELECT 1 FROM " . cbm_sig_t( 'response' ) . ' r WHERE r.batch_id = m.batch_id AND r.current = 1 AND r.email = m.email) ORDER BY m.id', $batch ), ARRAY_A );
}

/* ---------- the tracked email page ---------- */
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/acks/(?P<id>\d+)', array( 'methods' => 'GET', 'callback' => 'cbm_acks_r_get', 'permission_callback' => 'cbm_can' ) );
} );
function cbm_acks_r_get( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $id = (int) $req['id'];
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT body_html, separate FROM {$t['b']} WHERE id = %d", $id ), ARRAY_A );
	$def = $b ? cbm_acks_def( $b['body_html'] ) : null;
	if ( ! $def ) return new WP_Error( 'cbm', 'This email has no response buttons.', array( 'status' => 404 ) );
	$names = array(); $n = 0;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT email, name FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all'", $id ), ARRAY_A ) as $r ) { $names[ strtolower( $r['email'] ) ] = $r['name']; $n++; }
	$tot = array_fill( 0, count( $def['b'] ), 0 ); $att = $tot; $rows = array();
	foreach ( cbm_signals( 'response', $id ) as $r ) {
		$d = (array) json_decode( (string) $r['data'], true );
		if ( $r['current'] ) foreach ( (array) ( $d['n'] ?? array() ) as $i ) if ( isset( $tot[ $i ] ) ) { $tot[ $i ]++; $att[ $i ] += (int) ( $d['att'] ?? 0 ); }
		$rows[] = array( 'id' => (int) $r['id'], 'email' => (string) ( $d['who'] ?? $r['email'] ), 'name' => (string) ( $d['name'] ?? ( $names[ strtolower( $r['email'] ) ] ?? '' ) ), 'known' => '' !== $r['email'] ? 1 : 0, 'choice' => $r['choice'], 'at' => $r['created_at'] . 'Z',
			'current' => (int) $r['current'], 'changed' => (int) $r['changed'], 'comment' => (string) ( $d['comment'] ?? '' ), 'att' => (int) ( $d['att'] ?? 0 ), 'call' => (string) ( $d['call'] ?? '' ), 'unv' => empty( $d['unv'] ) ? 0 : 1, 'staff' => empty( $d['by'] ) ? 0 : 1, 'key' => (int) $r['msg_id'] . '|' . ( $d['who'] ?? '' ) );
	}
	$due = cbm_acks_due( $def );
	return array( 'def' => $def, 'due' => $due ? gmdate( 'c', $due ) : null, 'closed' => $due && time() > $due, 'totals' => $tot, 'att' => $att, 'rows' => array_reverse( $rows ), 'missing' => cbm_acks_missing( $id ), 'n' => $n );
}
