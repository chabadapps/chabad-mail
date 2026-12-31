<?php
/**
 * Preview: exactly what each person will get, before anything is sent. Each copy is made by cbm_build_copy(), like a real send,
 * but with the plain links, no pixel and the harmless test unsubscribe link. Nothing is sent, recorded or created.
 *   POST /preview       the compose window as it is now → the list of people with what looks wrong + the first one filled in
 *   GET  /preview/one   ?id=&i=   another person from the same preview (kept 30 minutes)
 *   GET  /drafts/<id>/file?att=   one saved attachment, to look at it
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	$r = function ( $route, $method, $cb ) { register_rest_route( 'cbmail/v1', $route, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => 'cbm_can' ) ); };
	$r( '/preview', 'POST', 'cbm_r_preview' );
	$r( '/preview/one', 'GET', 'cbm_r_preview_one' );
	$r( '/drafts/(?P<id>\d+)/file', 'GET', 'cbm_r_draft_file' );
} );

/** The mailing list line, decided as in cbm_r_send(). $n = how many people. */
function cbm_pv_list( &$html, $opts, $n ) { // is this a mailing list email? Then the unsubscribe line is added when it is missing
	$has  = cbm_unsub_has( $html ); $type = (string) ( $opts['mailtype'] ?? '' );
	$list = 'list' === $type || ( $has && ( 'personal' !== $type || $n > 1 ) );
	if ( $list && ! $has ) $html .= '<div style="margin-top:24px;font-size:12px;color:#777777">You’re receiving this because you’re on our email list. <a href="{unsubscribe}" style="color:#777777">Unsubscribe</a></div>';
	return $list;
}
/** One copy that nobody is counted on: the preview and "Send test". → [mail params, subject, clean html] */
function cbm_pv_copy( $from, $subject, $html, $who, $opts, $list, $sep, $atts = array() ) {
	$opts = array( 'track_open' => 0, 'track_click' => 0, 'mailtype' => $list ? 'list' : ( $sep && '' === (string) ( $opts['mailtype'] ?? '' ) ? '' : 'personal' ) ) + $opts;
	return cbm_build_copy( array( 'id' => 0, 'from_header' => $from, 'subject' => $subject, 'body_html' => $html, 'attachments' => wp_json_encode( $atts ), 'opts' => wp_json_encode( $opts ) ), array( 'base' => cbm_track_base( $from ), 'tpl' => $html ), $who, CBM_TEST_TOKEN, $opts );
}

function cbm_pv_key() { return 'cbm_pv_' . get_current_user_id(); }

function cbm_r_preview( WP_REST_Request $req ) {
	$from = '';
	foreach ( cbm_from_list() as $f ) if ( cbm_email_of( $f ) === cbm_email_of( (string) $req['from'] ) ) { $from = $f; break; }
	if ( '' === $from ) return new WP_Error( 'cbm', 'Choose a From address.', array( 'status' => 400 ) );
	$people = cbm_people_of( $req );
	if ( ! $people ) return new WP_Error( 'cbm', 'Add at least one recipient first.', array( 'status' => 400 ) );
	$subject = trim( sanitize_text_field( (string) $req['subject'] ) );
	$raw     = trim( cbm_kses( (string) $req['html'] ) );
	$sep     = ! empty( $req['separate'] ) && count( $people ) > 1;
	$gmail   = function_exists( 'cbm_g_has' ) && cbm_g_has( cbm_email_of( $from ) );
	$issues  = cbm_check_fill( $from, $people, $subject, $raw, $sep || 1 === count( $people ) );
	$opts    = cbm_opts( $req['opts'] );
	$list_mail = cbm_pv_list( $raw, $opts, count( $people ) );
	list( $html ) = cbm_wrap_links( $raw, cbm_track_base( $from ) ); // same clean-up as a real send
	$html    = (string) apply_filters( 'cbm_preview_html', $html, $opts, $req ); // add-ons that put something into the email when it is sent

	$skip = array(); // people a real send leaves out
	try { if ( $list_mail ) { $keep = $people; foreach ( (array) cbm_unsub_filter( $keep, $from, (string) ( $opts['category'] ?? '' ) ) as $e ) $skip[ strtolower( $e ) ] = 'Unsubscribed, so this email is not sent to them.'; } } catch ( Throwable $x ) {}
	if ( function_exists( 'cbm_suppressed' ) ) foreach ( $people as $k => $p ) if ( ! isset( $skip[ $k ] ) && ( $why = (string) cbm_suppressed( $p['email'], $from ) ) ) $skip[ $k ] = 'Not sent to this address: ' . $why . '.';

	$ps = cbm_personas( $people ); $by = array(); $list = array(); $all = array();
	foreach ( $issues as $i ) { $x = array( 'level' => $i['level'], 'code' => $i['code'], 'text' => $i['text'] ); if ( '' === $i['email'] ) $all[] = $x; else $by[ strtolower( $i['email'] ) ][] = $x; }
	foreach ( $people as $k => $p ) $list[] = array( 'email' => $p['email'], 'typed' => $p['name'], 'name' => (string) ( $ps[ $k ]['name'] ?? $p['name'] ), 'kind' => $sep ? 'to' : $p['kind'], 'issues' => $by[ $k ] ?? array(), 'skip' => $skip[ $k ] ?? '' );
	$st = array( 'id' => wp_generate_password( 12, false ), 'from' => $from, 'subject' => $subject, 'html' => $html, 'list' => $list, 'separate' => $sep, 'one' => ! $sep && $gmail && count( $people ) > 1, 'opts' => $opts, 'mail' => $list_mail );
	set_transient( cbm_pv_key(), $st, 30 * MINUTE_IN_SECONDS );
	$i = 0; $want = strtolower( (string) $req['at'] );
	foreach ( $list as $n => $p ) if ( strtolower( $p['email'] ) === $want ) $i = $n;
	return array( 'id' => $st['id'], 'list' => $list, 'issues' => $all, 'one' => $st['one'], 'separate' => $sep, 'i' => $i, 'view' => cbm_pv_render( $st, $i ) );
}
function cbm_r_preview_one( WP_REST_Request $req ) {
	$st = get_transient( cbm_pv_key() );
	if ( ! is_array( $st ) || $st['id'] !== (string) $req['id'] || ! isset( $st['list'][ (int) $req['i'] ] ) ) return new WP_Error( 'cbm_gone', 'This preview is no longer up to date.', array( 'status' => 409 ) );
	return cbm_pv_render( $st, (int) $req['i'] );
}
function cbm_pv_render( $st, $i ) {
	$p    = $st['list'][ $i ];
	$per  = cbm_persona( $p['email'], $p['typed'] );
	$who  = $st['one'] ? array( 'first' => 'everyone', 'name' => 'everyone' )
		: array( 'email' => $p['email'], 'typed' => $p['typed'], 'first' => '' !== $per['first'] ? $per['first'] : cbm_fallback_name(), 'last' => $per['last'], 'title' => $per['title'], 'name' => $per['name'] );
	$base = cbm_track_base( $st['from'] );
	$uns  = cbm_unsub_has( $st['html'] );
	list( $copy, $subj, $body ) = cbm_pv_copy( $st['from'], $st['subject'], $st['html'], $who, $st['opts'], $st['mail'], $st['separate'] );
	$line = array( 'to' => array(), 'cc' => array(), 'bcc' => array() );
	if ( $st['separate'] || 1 === count( $st['list'] ) && 'bcc' !== $p['kind'] ) $line['to'][] = array( 'name' => $p['name'], 'email' => $p['email'] );
	else foreach ( $st['list'] as $x ) $line[ $x['kind'] ][] = array( 'name' => $x['name'], 'email' => $x['email'] );
	// the fields this email uses, with this person's words
	$used = array(); $v = $st['one'] ? array() : cbm_persona_vals( $per );
	preg_match_all( '/\{(\w+)(?:\|([^{}<>]*))?\}/', $st['subject'] . ' ' . substr( $st['html'], 0, cbm_quote_pos( $st['html'] ) ), $m, PREG_SET_ORDER );
	foreach ( $m as $x ) if ( isset( cbm_field_labels()[ $x[1] ] ) && ! $st['one'] ) $used[ $x[1] ] = array( 'field' => $x[1], 'label' => cbm_field_labels()[ $x[1] ], 'value' => $v[ $x[1] ], 'else' => '' !== $v[ $x[1] ] ? '' : ( isset( $x[2] ) ? html_entity_decode( $x[2], ENT_QUOTES, 'UTF-8' ) : ( in_array( $x[1], array( 'first_name', 'preferred_name', 'full_name' ), true ) ? cbm_fallback_name() : '' ) ) );
	$greet = '';
	foreach ( explode( "\n", cbm_text( substr( $body, 0, 6000 ) ) ) as $l ) if ( '' !== ( $l = trim( str_replace( "\xC2\xA0", ' ', $l ) ) ) ) { $greet = mb_strlen( $l ) <= 60 && preg_match( '/^[^.!?]*[,:!]?$/u', $l ) ? $l : ''; break; }
	return array( 'i' => $i, 'email' => $p['email'], 'name' => $p['name'], 'from' => $st['from'], 'line' => $line, 'subject' => $subj, 'html' => $copy['html'], 'greeting' => $greet, 'fields' => array_values( $used ),
		'unsub' => $uns ? cbm_unsub_url( $base, CBM_TEST_TOKEN ) : '', 'own_greeting' => $st['one'] || isset( $used['greeting'] ) ? '' : $per['greeting'] );
}

/** One attachment saved with a draft. The file comes from the draft's own list, never from a path in the request. */
function cbm_r_draft_file( WP_REST_Request $req ) {
	$a = cbm_draft_atts( (int) $req['id'], array( (string) $req['att'] ) );
	if ( ! $a ) return new WP_Error( 'cbm', 'That attachment is not in this draft any more.', array( 'status' => 404 ) );
	return array( 'name' => $a[0]['name'], 'mime' => (string) ( $a[0]['mime'] ?? 'application/octet-stream' ), 'data' => base64_encode( (string) file_get_contents( $a[0]['path'] ) ) );
}
