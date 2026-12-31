<?php
/**
 * "Send test".
 * Sends ONE copy of what's in the compose window to the From address itself, filled in as the first person
 * on the To line (so "Hi {first_name}," shows a real name). Nothing is recorded: no batch, no tracking links,
 * no open pixel, no CiviCRM contact or activity, recipients untouched. Subject starts with "[Test] ".
 * The {unsubscribe} link points to a harmless test page.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'CBM_TEST_TOKEN', 'cbmtestcbmtestcbmtes' ); // 20 chars, like a real token; /m/u/ shows "this is a test"

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/test', array( 'methods' => 'POST', 'callback' => 'cbm_r_test', 'permission_callback' => 'cbm_can' ) );
} );

/** Who the test is "addressed as": the same names a real send would use, without creating anyone. */
function cbm_test_person( $email, $typed ) {
	$p = cbm_persona( $email, $typed );
	return array( 'email' => strtolower( trim( (string) $email ) ), 'typed' => trim( (string) $typed ), 'first' => $p['first'], 'last' => $p['last'], 'title' => $p['title'], 'name' => $p['name'] );
}

function cbm_r_test( WP_REST_Request $req ) {
	$from = (string) $req['from'];
	foreach ( cbm_from_list() as $f ) if ( cbm_email_of( $f ) === cbm_email_of( $from ) ) { $ok_from = $f; break; }
	if ( empty( $ok_from ) ) return new WP_Error( 'cbm', 'Choose a From address.', array( 'status' => 400 ) );
	$from       = $ok_from;
	$from_email = cbm_email_of( $from );
	$subject    = trim( sanitize_text_field( (string) $req['subject'] ) );
	$html       = trim( cbm_kses( (string) $req['html'] ) );
	if ( '' === wp_strip_all_tags( $html ) && '' === $subject ) return new WP_Error( 'cbm', 'The message is empty.', array( 'status' => 400 ) );

	// filled in as the first person on the To line (then Cc, Bcc); nobody → "friend"
	$who = array( 'first' => '', 'last' => '', 'title' => '', 'name' => '' );
	foreach ( array( 'to', 'cc', 'bcc' ) as $k ) {
		foreach ( (array) json_decode( (string) $req[ $k ], true ) as $r ) {
			$e = sanitize_email( $r['email'] ?? '' );
			if ( $e && is_email( $e ) ) { $who = cbm_test_person( $e, sanitize_text_field( $r['name'] ?? '' ) ); break 2; }
		}
	}

	if ( ! empty( $req['shared'] ) ) $who = array( 'first' => 'everyone', 'name' => 'everyone' ); // preview of one shared Gmail email: no names

	// attachments: the draft's saved ones + any just added (kept only for this send, then deleted)
	$atts = array(); $tmp = array(); $total = 0;
	if ( (int) $req['draft_id'] && function_exists( 'cbm_draft_atts' ) ) {
		$atts  = cbm_draft_atts( (int) $req['draft_id'], (array) json_decode( (string) $req['keep_atts'], true ) );
		$total = array_sum( array_column( $atts, 'size' ) );
	}
	$files = $req->get_file_params();
	if ( ! empty( $files['files']['name'] ) ) {
		$dir = CBM_FILES . '/tests/' . wp_generate_password( 12, false );
		wp_mkdir_p( $dir );
		foreach ( (array) $files['files']['name'] as $k => $name ) {
			if ( UPLOAD_ERR_OK !== $files['files']['error'][ $k ] ) continue;
			$total += (int) $files['files']['size'][ $k ];
			if ( $total > CBM_MAX_BYTES ) return new WP_Error( 'cbm', 'Attachments can be up to 20 MB in total.', array( 'status' => 400 ) );
			$clean = sanitize_file_name( $name );
			$path  = $dir . '/' . $clean;
			if ( ! move_uploaded_file( $files['files']['tmp_name'][ $k ], $path ) ) continue;
			$type   = wp_check_filetype( $clean );
			$atts[] = array( 'path' => $path, 'name' => $clean, 'size' => (int) $files['files']['size'][ $k ], 'mime' => $type['type'] ? $type['type'] : 'application/octet-stream' );
			$tmp[]  = $path;
		}
	}
	$opts = cbm_opts( $req['opts'] ); $all = cbm_people_of( $req );
	$list = cbm_pv_list( $html, $opts, count( $all ) );
	list( $html ) = cbm_wrap_links( $html, cbm_track_base( $from ) ); // same clean-up as a real send (pictures hosted), but links stay as they are: no tracking
	if ( function_exists( 'cbm_rsvp_html' ) && ! empty( $who['email'] ) ) { // RSVP links in the test fill the form in as the first person, for 7 days
		$pt = wp_generate_password( 20, false );
		set_transient( 'cbm_pt_' . $pt, array( 'email' => $who['email'] ), 7 * DAY_IN_SECONDS );
		$html = cbm_rsvp_html( $html, $pt );
	}
	list( $params ) = cbm_pv_copy( $from, $subject, $html, $who, $opts, $list, ! empty( $req['separate'] ), $atts );
	$params['subject'] = '[Test] ' . $params['subject'];
	$params['toName']  = ''; $params['toEmail'] = '<' . $from_email . '>';

	$err = null;
	if ( function_exists( 'cbm_g_has' ) && cbm_g_has( $from_email ) ) {
		$res = cbm_g_send( $from_email, $params, '' );
		$ok  = ! is_wp_error( $res );
		if ( ! $ok ) $err = $res->get_error_message();
	} else {
		$ok = cbm_mail_one( $from_email, '<' . $from_email . '>', '', $params, $err );
	}
	foreach ( $tmp as $p ) @unlink( $p );
	if ( $tmp ) @rmdir( dirname( $tmp[0] ) );
	if ( ! $ok ) return new WP_Error( 'cbm', 'The test was not sent: ' . ( $err ? $err : 'the mail server did not accept it.' ), array( 'status' => 502 ) );
	return array( 'ok' => true, 'to' => $from_email, 'as' => '' !== (string) $who['name'] ? $who['name'] : ( $who['email'] ?? '' ) );
}
