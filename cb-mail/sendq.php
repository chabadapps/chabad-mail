<?php
/**
 * Sending. Every email is written down first (one cbm_batch row, one cbm_msg row per person, status "queued") and then sent by a worker.
 *   - The browser gives each Send a request id (req_id): the same request arriving twice is the same email, never a second one.
 *   - Undo lives here, not in the browser: the email waits until release_at, and goes out even when the browser is closed.
 *   - Only one worker can work on an email at a time (a database lock). It takes people one by one, so a stop in the middle never
 *     sends anybody a second copy, and "Retry" only touches the people whose copy failed.
 *   - A copy whose fate is unknown (the provider stopped answering after getting it) is marked "Unconfirmed" and never retried by itself.
 *   - Temporary refusals are tried again after a growing pause. Many failures in a row pause the email and say why.
 * Worker is driven by: the request that sent it (after the answer went out), the open app (POST /send/run), and the 5-minute job.
 *   POST /send            new email (or schedule)       GET  /send/status?id=   progress      GET /send/active   emails still going out
 *   POST /send/undo {id}  back to Drafts                POST /send/pause {id, on}             POST /send/retry {id, unsure}
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const CBM_UNSURE = 'Unconfirmed: ';

add_action( 'rest_api_init', function () {
	$r = function ( $route, $method, $cb ) { register_rest_route( 'cbmail/v1', $route, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => 'cbm_can' ) ); };
	$r( '/send', 'POST', 'cbm_r_send_draft' );
	$r( '/send/status', 'GET', function ( $q ) { return cbm_q_status( (int) $q['id'] ); } );
	$r( '/send/active', 'GET', function () { return array( 'items' => cbm_q_active() ); } );
	$r( '/send/run', 'POST', function ( $q ) { ignore_user_abort( true ); cbm_q_run( (int) $q['id'], 4 ); return cbm_q_status( (int) $q['id'] ); } );
	$r( '/send/undo', 'POST', 'cbm_q_r_undo' );
	$r( '/send/pause', 'POST', 'cbm_q_r_pause' );
	$r( '/send/retry', 'POST', 'cbm_q_r_retry' );
	$r( '/send/find', 'GET', function ( $q ) { $b = cbm_q_by_req( (string) $q['req_id'] ); return $b ? $b : array( 'none' => true ); } );
} );
add_filter( 'cbm_boot', function ( $b ) { $b['sending'] = cbm_q_active(); return $b; } );

/* ---------- request ids ---------- */
function cbm_req_id( $v ) { return preg_match( '/^[A-Za-z0-9-]{8,40}$/', (string) $v ) ? (string) $v : ''; }
/** What an earlier copy of this request became: a status array, or null. */
function cbm_q_by_req( $rid ) {
	global $wpdb;
	$rid = cbm_req_id( $rid ); if ( '' === $rid ) return null;
	$t  = cbm_t();
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['b']} WHERE req_id = %s ORDER BY id DESC LIMIT 1", $rid ) );
	if ( $id ) return cbm_q_status( $id ) + array( 'again' => true );
	$s = $wpdb->get_row( $wpdb->prepare( 'SELECT id, send_at FROM ' . cbm_sched_table() . ' WHERE req_id = %s ORDER BY id DESC LIMIT 1', $rid ), ARRAY_A );
	return $s ? array( 'scheduled' => (int) $s['id'], 'send_at' => str_replace( ' ', 'T', $s['send_at'] ) . 'Z', 'again' => true ) : null;
}
function cbm_lock( $name, $wait = 0 ) { global $wpdb; return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', substr( md5( DB_NAME . $wpdb->prefix ), 0, 10 ) . $name, $wait ) ); }
function cbm_unlock( $name ) { global $wpdb; $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', substr( md5( DB_NAME . $wpdb->prefix ), 0, 10 ) . $name ) ); }

/* ---------- a new email ---------- */
/** /send from the app: same as cbm_r_send(), and the saved draft it came from is removed (its files stay with the email). */
function cbm_r_send_draft( WP_REST_Request $req ) {
	$rid = cbm_req_id( $req['req_id'] );
	if ( '' !== $rid && ! cbm_lock( 'r' . $rid, 25 ) ) return new WP_Error( 'cbm', 'This email is already being sent.', array( 'status' => 409 ) );
	$old = cbm_q_by_req( $rid );
	$res = $old ? $old : cbm_r_send( $req );
	if ( '' !== $rid ) cbm_unlock( 'r' . $rid );
	if ( ! is_wp_error( $res ) && (int) $req['draft_id'] && function_exists( 'cbm_draft_delete' ) ) cbm_draft_delete( (int) $req['draft_id'], false );
	return $res;
}

/** Files of this request: kept draft files, new uploads, or the ones saved with a scheduled email. Any that is missing stops the send. */
function cbm_send_files( WP_REST_Request $req ) {
	$inside = function ( $a ) { return ! empty( $a['path'] ) && is_file( $a['path'] ) && 0 === strpos( (string) realpath( $a['path'] ), (string) realpath( CBM_FILES ) ) && ( empty( $a['size'] ) || filesize( $a['path'] ) === (int) $a['size'] ); };
	if ( isset( $GLOBALS['cbm_cron_atts'] ) ) { // a scheduled send (set only by cbm_sched_run, never by a request)
		$all = (array) $GLOBALS['cbm_cron_atts'];
		foreach ( $all as $a ) if ( ! $inside( $a ) ) return new WP_Error( 'cbm_att', 'Not sent: the attachment “' . ( $a['name'] ?? 'file' ) . '” is missing or damaged. Edit the email, attach it again, and schedule or send it.', array( 'status' => 400 ) );
		return array_values( $all );
	}
	$atts = array(); $total = 0; $files = $req->get_file_params();
	if ( (int) $req['draft_id'] ) {
		$keep = array_values( array_filter( array_map( 'strval', (array) json_decode( (string) $req['keep_atts'], true ) ) ) );
		$atts = cbm_draft_atts( (int) $req['draft_id'], $keep );
		if ( count( $atts ) < count( array_unique( $keep ) ) ) return new WP_Error( 'cbm_att', 'Not sent: an attachment saved with this draft is missing. Remove it and attach it again.', array( 'status' => 400 ) );
		foreach ( $atts as $a ) if ( ! $inside( $a ) ) return new WP_Error( 'cbm_att', 'Not sent: the attachment “' . $a['name'] . '” is damaged. Remove it and attach it again.', array( 'status' => 400 ) );
		$total = array_sum( array_column( $atts, 'size' ) );
	}
	if ( ! empty( $files['files']['name'] ) ) {
		$dir = CBM_FILES . '/' . gmdate( 'Y/m' ) . '/' . wp_generate_password( 12, false );
		wp_mkdir_p( $dir );
		foreach ( (array) $files['files']['name'] as $k => $name ) {
			if ( UPLOAD_ERR_OK !== $files['files']['error'][ $k ] ) return new WP_Error( 'cbm', 'An attachment did not upload. Try again.', array( 'status' => 400 ) );
			$total += (int) $files['files']['size'][ $k ];
			if ( $total > CBM_MAX_BYTES ) return new WP_Error( 'cbm', 'Attachments can be up to 20 MB in total.', array( 'status' => 400 ) );
			$aid   = wp_generate_password( 10, false );
			$clean = sanitize_file_name( $name );
			$path  = $dir . '/' . $aid . '-' . $clean;
			$tmpf  = $files['files']['tmp_name'][ $k ];
			$moved = ! empty( $GLOBALS['cbm_json_tmp'][ $tmpf ] ) ? rename( $tmpf, $path ) : move_uploaded_file( $tmpf, $path ); // JSON sends (sendjson.php)
			if ( ! $moved ) return new WP_Error( 'cbm', 'Could not save an attachment.', array( 'status' => 500 ) );
			$type   = wp_check_filetype( $clean );
			$atts[] = array( 'id' => $aid, 'path' => $path, 'name' => $clean, 'size' => (int) $files['files']['size'][ $k ], 'mime' => $type['type'] ? $type['type'] : 'application/octet-stream' );
		}
	}
	return $atts;
}

/**
 * Check, write down and send one email. With async=1 (the app) it answers as soon as the email is safely written down; without it
 * (scheduled emails, ChatGPT) it comes back when everybody's copy was tried. → status array (cbm_q_status) or WP_Error.
 */
function cbm_r_send( WP_REST_Request $req ) {
	global $wpdb;
	ignore_user_abort( true );
	$t    = cbm_t();
	$from = '';
	foreach ( cbm_from_list() as $f ) if ( cbm_email_of( $f ) === cbm_email_of( (string) $req['from'] ) ) { $from = $f; break; } // match by address, so drafts saved before a name change still send with the current name
	if ( '' === $from ) return new WP_Error( 'cbm', 'Choose a From address.', array( 'status' => 400 ) );
	$to = array(); // email (lowercase) => person; the same address in To and Cc/Bcc is sent once (To wins, then Cc)
	foreach ( array( 'to', 'cc', 'bcc' ) as $kind ) foreach ( (array) json_decode( (string) $req[ $kind ], true ) as $r ) {
		$e = sanitize_email( $r['email'] ?? '' );
		if ( $e && is_email( $e ) && ! isset( $to[ strtolower( $e ) ] ) ) $to[ strtolower( $e ) ] = array( 'email' => $e, 'name' => sanitize_text_field( $r['name'] ?? '' ), 'kind' => $kind );
	}
	if ( ! $to ) return new WP_Error( 'cbm', 'Add at least one recipient.', array( 'status' => 400 ) );
	$separate = ! empty( $req['separate'] ) && count( $to ) > 1;
	$max      = $separate ? CBM_MAX_SEP : CBM_MAX_TO;
	if ( count( $to ) > $max ) return new WP_Error( 'cbm', 'Up to ' . $max . ' recipients at a time' . ( $separate ? '' : ' (up to ' . CBM_MAX_SEP . ' with “Send separately”)' ) . '.' . ( cbm_civi() ? ' For more, use a CiviMail mailing.' : '' ), array( 'status' => 400 ) );
	$subject = trim( sanitize_text_field( (string) $req['subject'] ) );
	$raw     = trim( cbm_kses( (string) $req['html'] ) );
	$opts    = cbm_opts( $req['opts'] );
	$atts    = cbm_send_files( $req );
	if ( is_wp_error( $atts ) ) return $atts;
	if ( '' === trim( wp_strip_all_tags( $raw ) ) && false === stripos( $raw, '<img' ) && '' === $subject && ! $atts ) return new WP_Error( 'cbm', 'The message is empty.', array( 'status' => 400 ) );

	// Personal email or mailing list. A list email always has an unsubscribe link and always skips people who unsubscribed.
	$list = 'list' === $opts['mailtype'] || ( cbm_unsub_has( $raw ) && 'personal' !== $opts['mailtype'] ) || ( cbm_unsub_has( $raw ) && count( $to ) > 1 );
	if ( 'list' === $opts['mailtype'] && ! $separate && count( $to ) > 1 ) return new WP_Error( 'cbm_list', 'A mailing list email has to go to each person separately, so the unsubscribe link is their own. Turn on “Send separately”.', array( 'status' => 400 ) );
	if ( $list && ! cbm_unsub_has( $raw ) ) $raw .= '<div style="margin-top:24px;font-size:12px;color:#777777">You’re receiving this because you’re on our email list. <a href="{unsubscribe}" style="color:#777777">Unsubscribe</a></div>';
	$opts['mailtype'] = $list ? 'list' : ( count( $to ) > 1 && $separate && '' === $opts['mailtype'] ? '' : 'personal' );
	$skipped = $list ? cbm_unsub_filter( $to, $from, (string) ( $opts['category'] ?? '' ) ) : array();
	if ( ! $to ) return new WP_Error( 'cbm', 'Not sent: everyone on this email unsubscribed from ' . cbm_unsub_list( $from ) . ' emails.', array( 'status' => 400 ) );
	// addresses that bounced for good or complained
	$held = array();
	if ( function_exists( 'cbm_suppressed' ) && empty( $req['force'] ) ) {
		foreach ( $to as $k => $r ) if ( '' !== (string) ( $why = cbm_suppressed( $k, $from ) ) ) { $held[ $r['email'] ] = $why; unset( $to[ $k ] ); }
		if ( ! $to ) return new WP_Error( 'cbm_suppressed', count( $held ) > 1 ? 'Not sent: none of these addresses can get email right now (they bounced or complained before).' : 'Not sent: ' . key( $held ) . ' can’t get email right now. ' . reset( $held ), array( 'status' => 409, 'held' => $held ) );
		if ( $held && ! $separate ) return new WP_Error( 'cbm_suppressed', 'Not sent: ' . key( $held ) . ' can’t get email right now. ' . reset( $held ) . ' Remove this address and send again.', array( 'status' => 409, 'held' => $held ) );
	}
	if ( function_exists( 'cbm_check_fill' ) ) foreach ( (array) cbm_check_fill( $from, array_values( $to ), $subject, $raw, $separate || 1 === count( $to ) ) as $i ) {
		if ( 'block' === ( $i['level'] ?? '' ) ) return new WP_Error( 'cbm_fill', 'Not sent: ' . $i['text'], array( 'status' => 400 ) );
	}

	if ( '' !== (string) $req['send_at'] && ! isset( $GLOBALS['cbm_cron_atts'] ) ) { $r = cbm_sched_store( $req, $atts ); return is_wp_error( $r ) ? $r : $r + array( 'skipped' => $skipped ); }

	// tracked links: every http(s) link becomes /m/c/<token>/<n>
	$base = cbm_track_base( $from );
	list( $html, $tpl, $links ) = cbm_wrap_links( $raw, $base );
	if ( ! $opts['track_click'] ) { $tpl = $html; $links = array(); }
	$gmail = function_exists( 'cbm_g_has' ) && cbm_g_has( cbm_email_of( $from ) );
	$undo  = ! empty( $req['async'] ) ? max( 0, min( 60, (int) $req['undo'] ) ) : 0;
	$now   = time(); $sql = gmdate( 'Y-m-d H:i:s', $now );
	$job   = array( 'tpl' => $tpl, 'base' => $base, 'list' => $list, 'reply' => $separate ? null : json_decode( (string) $req['reply'], true ), 'save' => function_exists( 'cbm_save_mode' ) ? cbm_save_mode( $req['save'] ) : 'civi',
		'tag' => trim( sanitize_text_field( (string) $req['tag'] ) ), 'skipped' => $skipped, 'held' => $held, 'people' => array(), 'ready' => 0,
		'back' => array( 'html' => $raw, 'reply' => (string) $req['reply'], 'save' => (string) $req['save'], 'tag' => (string) $req['tag'] ) ); // to put it back into Drafts
	$ok = $wpdb->insert( $t['b'], array(
		'sent_by' => get_current_user_id(), 'from_header' => $from, 'subject' => $subject, 'body_html' => $html, 'links' => wp_json_encode( $links ), 'attachments' => wp_json_encode( $atts ),
		'via' => $gmail ? 'gmail' : 'smtp2go', 'separate' => $separate ? 1 : 0, 'req_id' => cbm_req_id( $req['req_id'] ), 'state' => 'queued', 'mailtype' => $opts['mailtype'],
		'track_open' => $opts['track_open'], 'track_click' => $opts['track_click'], 'opts' => wp_json_encode( $opts ), 'job' => wp_json_encode( $job ), 'release_at' => gmdate( 'Y-m-d H:i:s', $now + $undo ), 'created_at' => $sql,
	) );
	if ( ! $ok ) return new WP_Error( 'cbm', 'The email could not be saved, so nothing was sent. Try again.', array( 'status' => 500 ) );
	$batch = (int) $wpdb->insert_id;
	$host  = preg_replace( '/^www\./', '', (string) parse_url( home_url(), PHP_URL_HOST ) );
	$rows  = array_values( $to );
	if ( $gmail && ! $separate && count( $to ) > 1 ) array_unshift( $rows, array( 'email' => '', 'name' => 'Everyone', 'kind' => 'all' ) ); // one shared Gmail email: opens and clicks count for everybody together
	foreach ( $rows as $r ) {
		$tok = wp_generate_password( 20, false );
		$wpdb->insert( $t['m'], array( 'batch_id' => $batch, 'kind' => $separate ? 'to' : $r['kind'], 'token' => $tok, 'email' => $r['email'], 'name' => $r['name'], 'status' => 'queued', 'mid' => 'cbm-' . $tok . '@' . $host, 'sent_at' => $sql, 'queued_at' => $sql ) );
	}
	cbm_pref( 'cbm_from', $from );

	if ( empty( $req['async'] ) ) { // come back when done
		$end = time() + 240;
		do { $more = cbm_q_run( $batch, $end - time() ); if ( $more > 0 && time() + $more < $end ) sleep( $more ); } while ( $more > 0 && time() + $more < $end );
		$st = cbm_q_status( $batch );
		if ( ! $st['sent'] && 'done' === $st['state'] ) return new WP_Error( 'cbm', $st['note'] ? $st['note'] : 'The email was not sent.', array( 'status' => 502, 'id' => $batch ) );
		return $st;
	}
	if ( ! $undo && count( $to ) < 4 ) cbm_q_run( $batch, 12 ); // a normal email with Undo off: the answer already says it was sent
	else $GLOBALS['cbm_q_after'][] = array( $batch, $undo );
	return cbm_q_status( $batch );
}
// after the answer went out: wait for Undo, then send. Where PHP can't answer first, the open app or the 5-minute job starts it.
add_action( 'shutdown', function () {
	if ( empty( $GLOBALS['cbm_q_after'] ) || ! function_exists( 'fastcgi_finish_request' ) ) return;
	$L = $GLOBALS['cbm_q_after']; unset( $GLOBALS['cbm_q_after'] );
	if ( function_exists( 'session_write_close' ) ) @session_write_close();
	@fastcgi_finish_request();
	foreach ( $L as $x ) {
		if ( $x[1] ) sleep( $x[1] );
		$end = time() + 280;
		do { @set_time_limit( 320 ); $more = cbm_q_run( $x[0], $end - time() ); if ( $more > 0 && time() + $more < $end ) sleep( $more ); } while ( $more > 0 && time() + $more < $end );
	}
}, 5 );

/* ---------- the worker ---------- */
/** What an error means: temp = try again soon, stop = nothing will work now (limit reached, sign-in expired), unsure = it may have gone out, perm = this address or email is refused. */
function cbm_send_err( $m ) {
	if ( 0 === strpos( $m, CBM_UNSURE ) ) return 'unsure';
	if ( preg_match( '/daily (user )?sending|sending limit|limit exceeded.*mail sending|quota.*(day|daily)|invalid_grant|reconnect|not accept the username|credentials|no mail server is set up/i', $m ) ) return 'stop';
	if ( preg_match( '/cURL error (6|7)\b|connection timed out|could not reach|could not resolve|couldn.t resolve|could not start a secure|did not answer|failed to connect|quota|rate.?limit|too many|try again|temporar|backend error|error 5\d\d|\(4[25]\d\b|\b4\.\d\.\d\b/i', $m ) ) return 'temp';
	if ( preg_match( '/cURL error (18|28|52|55|56|92)|operation timed out|transfer closed|empty reply|connection (was )?(lost|reset)/i', $m ) ) return 'unsure';
	return 'perm';
}

/** Work on one email for up to $secs seconds. → 0 finished (or not ours to do), else seconds until it makes sense to come back. */
function cbm_q_run( $id, $secs ) {
	global $wpdb;
	$t = cbm_t(); $id = (int) $id; $end = microtime( true ) + max( 1, $secs );
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT state, release_at, next_at FROM {$t['b']} WHERE id = %d", $id ), ARRAY_A );
	if ( ! $b || ! in_array( $b['state'], array( 'queued', 'sending' ), true ) ) return 0;
	$due = max( strtotime( $b['release_at'] . ' UTC' ), $b['next_at'] ? strtotime( $b['next_at'] . ' UTC' ) : 0 );
	if ( $due > time() ) return $due - time();
	if ( ! cbm_lock( 'b' . $id ) ) return 0; // somebody else is sending it
	$wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'sending', next_at = NULL WHERE id = %d AND state IN ('queued','sending')", $id ) ); // from here Undo is over
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['b']} WHERE id = %d", $id ), ARRAY_A );
	if ( ! $b || 'sending' !== $b['state'] ) { cbm_unlock( 'b' . $id ); return 0; }
	$prev = get_current_user_id();
	if ( $prev !== (int) $b['sent_by'] ) wp_set_current_user( (int) $b['sent_by'] ); // same settings and CiviCRM sender as the person who sent it
	// a copy left "sending" by a worker that died: nobody knows whether it went out
	$wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'failed', error = %s WHERE batch_id = %d AND status = 'sending'", CBM_UNSURE . 'sending was interrupted, so this copy may or may not have gone out. Check before sending it again.', $id ) );
	$job   = (array) json_decode( (string) $b['job'], true );
	$again = 0; $streak = 0; $n = 0;
	try {
		if ( empty( $job['ready'] ) ) $job = cbm_q_prepare( $b, $job );
		$shared = 'gmail' === $b['via'] && ! $b['separate'];
		while ( true ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['m']} WHERE batch_id = %d AND status = 'queued' ORDER BY id LIMIT 1", $id ), ARRAY_A );
			if ( ! $row ) break;
			if ( microtime( true ) > $end ) { $again = 1; break; }
			if ( $n ) {
				if ( 'sending' !== $wpdb->get_var( $wpdb->prepare( "SELECT state FROM {$t['b']} WHERE id = %d", $id ) ) ) break; // paused from the app
				usleep( 'gmail' === $b['via'] ? 700000 : 60000 ); // Gmail stops at about 99 a minute
			}
			$n++;
			if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 300 );
			$cond = $shared ? $wpdb->prepare( 'batch_id = %d', $id ) : $wpdb->prepare( 'id = %d', $row['id'] );
			if ( ! $wpdb->query( "UPDATE {$t['m']} SET status = 'sending', submitted_at = UTC_TIMESTAMP(), sent_at = UTC_TIMESTAMP(), tries = tries + 1, error = NULL WHERE $cond AND status = 'queued'" ) ) continue;
			$rows = $shared ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['m']} WHERE batch_id = %d AND status = 'sending' ORDER BY id", $id ), ARRAY_A ) : array( array_merge( $row, array( 'tries' => $row['tries'] + 1 ) ) );
			$err  = cbm_q_one( $b, $job, $rows );
			if ( null === $err ) { $streak = 0; $wpdb->query( "UPDATE {$t['m']} SET status = 'sent', accepted_at = UTC_TIMESTAMP(), error = NULL WHERE $cond AND status = 'sending'" ); continue; }
			$what = cbm_send_err( $err ); $tries = (int) $rows[0]['tries'];
			if ( 'temp' === $what && $tries < 4 ) { // back in line, everybody waits a little
				$wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'queued', error = %s WHERE $cond", $err ) );
				$again = array( 1 => 20, 2 => 45, 3 => 90 )[ $tries ];
				$wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET next_at = %s, note = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() + $again ), 'Waiting to try again: ' . $err, $id ) );
				break;
			}
			if ( 'unsure' === $what && 0 !== strpos( $err, CBM_UNSURE ) ) $err = CBM_UNSURE . 'the mail service stopped answering, so this copy may or may not have gone out. Check your Sent folder before sending it again. (' . $err . ')';
			$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['m']} WHERE batch_id = %d AND status = 'queued'", $id ) );
			if ( 'stop' === $what && $left && ! $shared ) { // no point trying the others: keep them waiting instead of failing
				$wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'queued', tries = 0, error = %s WHERE $cond", $err ) );
				$wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'paused', note = %s WHERE id = %d", 'Paused: ' . $err, $id ) );
				break;
			}
			$wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'failed', error = %s WHERE $cond", $err ) );
			$streak++;
			$c = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'failed') f, SUM(status = 'sent') s FROM {$t['m']} WHERE batch_id = %d", $id ), ARRAY_A );
			if ( $left && ( $streak >= 5 || ( $c['f'] + $c['s'] >= 20 && $c['f'] > ( $c['f'] + $c['s'] ) * 0.3 ) ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'paused', note = %s WHERE id = %d", 'Paused: ' . (int) $c['f'] . ' copies could not be sent. Last reason: ' . $err, $id ) );
				break;
			}
		}
	} catch ( Throwable $e ) {
		error_log( 'Chabad Mail: sending stopped: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'failed', error = %s WHERE batch_id = %d AND status = 'sending'", CBM_UNSURE . 'sending was interrupted (' . $e->getMessage() . ').', $id ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'paused', note = %s WHERE id = %d", 'Paused: something went wrong while sending (' . $e->getMessage() . ').', $id ) );
		$again = 0;
	}
	$c = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status IN ('queued','sending')) q, SUM(status = 'sent') s, SUM(status = 'failed') f, MIN(IF(status = 'failed', error, NULL)) e FROM {$t['m']} WHERE batch_id = %d", $id ), ARRAY_A );
	$done = ! (int) $c['q'];
	if ( $done ) {
		$first = empty( $job['told'] ) && (int) $c['s'] > 0;
		if ( $first ) $job['told'] = 1;
		if ( ! (int) $c['f'] ) $job = array( 'told' => 1, 'skipped' => $job['skipped'] ?? array(), 'held' => $job['held'] ?? array() ); // nothing left to retry
		$wpdb->update( $t['b'], array( 'state' => 'done', 'next_at' => null, 'job' => wp_json_encode( $job ), 'note' => (int) $c['s'] ? '' : (string) $c['e'] ), array( 'id' => $id ) );
	}
	cbm_unlock( 'b' . $id );
	if ( $done ) {
		if ( ! empty( $first ) ) { $r = new WP_REST_Request( 'POST', '/cbmail/v1/send' ); $r->set_body_params( array( 'opts' => $b['opts'], 'from' => $b['from_header'], 'subject' => $b['subject'] ) ); do_action( 'cbm_sent', $id, $r ); }
		do_action( 'cbm_batch_done', $id, (int) $c['s'], (int) $c['f'] );
	}
	if ( $prev !== (int) $b['sent_by'] ) wp_set_current_user( $prev );
	return $done ? 0 : $again;
}

/** Once per email, when it is really going out: who is everybody (and save new people / the group tag). */
function cbm_q_prepare( $b, $job ) {
	global $wpdb;
	$t = cbm_t(); $to = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, email, name, kind FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' ORDER BY id", $b['id'] ), ARRAY_A ) as $r ) {
		list( $cid, $first, $display, $last, $title ) = cbm_contact_for( $r['email'], $r['name'], $job['save'] ?? 'civi' );
		$r['last'] = $last; $r['title'] = $title; $r['cid'] = $cid;
		$r['first'] = $first ? $first : cbm_fallback_name();
		$r['name']  = $r['name'] ? $r['name'] : ( $display !== $r['email'] ? $display : '' );
		$wpdb->update( $t['m'], array( 'contact_id' => (int) $cid, 'name' => $r['name'] ), array( 'id' => $r['id'] ) );
		$to[ strtolower( $r['email'] ) ] = $r;
		$job['people'][ $r['id'] ] = array( 'first' => $r['first'], 'last' => $last, 'title' => $title, 'cid' => (int) $cid );
	}
	if ( '' !== ( $job['tag'] ?? '' ) && function_exists( 'cbm_tag_apply' ) ) cbm_tag_apply( $job['tag'], $to ); // save this group under the tag
	$hdr = array( 'to' => array(), 'cc' => array() );
	foreach ( $to as $r ) if ( 'bcc' !== $r['kind'] ) $hdr[ 'cc' === $r['kind'] ? 'cc' : 'to' ][] = cbm_addr( $r['name'], $r['email'] );
	$job['to_hdr'] = implode( ', ', $hdr['to'] ); $job['cc_hdr'] = implode( ', ', $hdr['cc'] );
	$job['sender'] = cbm_sender_contact(); $job['ready'] = 1;
	$wpdb->update( $t['b'], array( 'job' => wp_json_encode( $job ) ), array( 'id' => $b['id'] ) );
	return $job;
}

/** Build one copy: [params for the mailer, finished subject, finished body without tracking]. Everything a person gets is made here. */
function cbm_build_copy( $b, $job, $who, $token, $opts ) {
	$base  = $job['base'];
	$subj  = cbm_fill( $b['subject'], $who, false );
	$clean = cbm_fill( $b['body_html'], $who, true );
	$body  = str_replace( '%%CBM_TOKEN%%', $token, cbm_fill( $job['tpl'], $who, true ) );
	$unsub = cbm_unsub_has( $job['tpl'] );
	if ( $unsub ) { $body = cbm_unsub_apply( $body, $base, $token ); $clean = cbm_unsub_apply( $clean, $base, $token ); }
	if ( function_exists( 'cbm_acks_apply' ) ) { $body = cbm_acks_apply( $body, $base, $token ); $clean = cbm_acks_apply( $clean, $base, $token ); }
	$pixel = ! empty( $opts['track_open'] ) ? '<img src="' . esc_url( $base . 'o/' . $token ) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">' : '';
	$doc   = function_exists( 'cbm_doc_wrap' ) ? cbm_doc_wrap( $body, (string) ( $opts['mailtype'] ?? '' ), $pixel )
		: '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0"><div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222222">' . $body . '</div>' . $pixel . '</body></html>';
	$p = array( 'from' => $b['from_header'], 'subject' => $subj, 'html' => $doc, 'text' => cbm_text( $clean ), 'attachments' => array_map( function ( $a ) { return array( 'fullPath' => $a['path'], 'mime_type' => $a['mime'], 'cleanName' => $a['name'] ); }, (array) json_decode( $b['attachments'], true ) ), 'cbm_extra' => array() );
	if ( $unsub ) cbm_unsub_headers( $p, $base, $token );
	$p['cbm_extra'] = (array) apply_filters( 'cbm_mail_headers', $p['cbm_extra'], (int) $b['id'], $opts );
	return array( $p, $subj, $clean );
}

/** Send one copy (or, for a shared Gmail email, the one email for everybody: $rows). → null when accepted, else the reason. */
function cbm_q_one( $b, $job, $rows ) {
	global $wpdb;
	$t = cbm_t(); $err = null; $opts = cbm_opts( $b['opts'] );
	$who = array(); foreach ( $rows as $k => $r ) $rows[ $k ] += (array) ( $job['people'][ $r['id'] ] ?? array( 'first' => '', 'last' => '', 'title' => '', 'cid' => 0 ) );
	$real   = array_values( array_filter( $rows, function ( $r ) { return 'all' !== $r['kind']; } ) );
	$single = 1 === count( $real );
	$track  = $rows[0]; // the row opens and clicks are counted on ("all" for a shared email)
	$atts   = (array) json_decode( $b['attachments'], true );
	foreach ( $atts as $a ) if ( empty( $a['path'] ) || ! is_file( $a['path'] ) ) return 'The attachment “' . ( $a['name'] ?? 'file' ) . '” is missing, so nothing was sent.';
	list( $p, $subj, $clean ) = cbm_build_copy( $b, $job, $single ? $real[0] : array( 'first' => 'everyone', 'name' => 'everyone' ), $track['token'], $opts );
	$p['cbm_mid'] = '<' . $track['mid'] . '>';
	$reply = (array) ( $job['reply'] ?? array() ); $thread = '';
	if ( ! empty( $reply['mid'] ) && preg_match( '/^<[^<>\s]+>$/', $reply['mid'] ) ) { // a real answer in a real conversation
		$p['cbm_extra']['In-Reply-To'] = $reply['mid'];
		$p['cbm_extra']['References']  = trim( preg_replace( '/[^\x21-\x7e ]/', '', (string) ( $reply['refs'] ?? '' ) ) . ' ' . $reply['mid'] );
		if ( ( $reply['acct'] ?? '' ) === cbm_email_of( $b['from_header'] ) && preg_match( '/^[0-9a-f]{6,40}$/i', (string) ( $reply['thread'] ?? '' ) ) ) $thread = $reply['thread'];
	}
	if ( 'gmail' === $b['via'] ) {
		$to_hdr = $b['separate'] ? cbm_addr( $real[0]['name'], $real[0]['email'] ) : $job['to_hdr'];
		$p['toName'] = ''; $p['toEmail'] = $to_hdr ? $to_hdr : 'undisclosed-recipients:;';
		if ( ! $b['separate'] && $job['cc_hdr'] ) $p['cc'] = $job['cc_hdr'];
		$bcc = array(); if ( ! $b['separate'] ) foreach ( $real as $r ) if ( 'bcc' === $r['kind'] ) $bcc[] = cbm_addr( $r['name'], $r['email'] );
		if ( $bcc ) $p['bcc'] = implode( ', ', $bcc );
		if ( ! $to_hdr ) $p['cbm_extra']['To'] = 'undisclosed-recipients:;';
		$p['cbm_extra']['Message-ID'] = $p['cbm_mid'];
		$p['cbm_fast'] = 1; // waiting for a quota is done here, not inside the call
		$acct = cbm_email_of( $b['from_header'] );
		$res  = cbm_g_send( $acct, $p, $thread );
		if ( is_wp_error( $res ) && 'perm' === cbm_send_err( $m = $res->get_error_message() ) && 'http_request_failed' === $res->get_error_code() ) $res = new WP_Error( 'cbm', CBM_UNSURE . 'the connection to Gmail broke, so this copy may or may not have gone out. Check your Sent folder before sending it again. (' . $m . ')' ); // no clear answer from Google
		if ( is_wp_error( $res ) && 'unsure' === cbm_send_err( $res->get_error_message() ) ) { // the answer got lost: ask Gmail whether the email is there
			for ( $i = 0; $i < 3; $i++ ) {
				sleep( 2 );
				$f = cbm_g_call( $acct, 'GET', 'messages', array( 'q' => 'rfc822msgid:' . $track['mid'], 'includeSpamTrash' => 'true' ) );
				if ( ! is_wp_error( $f ) && ! empty( $f['messages'][0]['id'] ) ) { $res = $f['messages'][0]; break; }
			}
		}
		if ( is_wp_error( $res ) ) return $res->get_error_message();
		$ids = array( 'gid' => (string) ( $res['id'] ?? '' ), 'gthread' => (string) ( $res['threadId'] ?? '' ) );
		if ( $ids['gid'] ) { // Google may give the email its own Message-ID; replies point at that one
			$g = cbm_g_call( $acct, 'GET', 'messages/' . $ids['gid'], array( 'format' => 'metadata', 'metadataHeaders' => array( 'Message-ID' ) ) );
			if ( ! is_wp_error( $g ) ) { $m = trim( (string) cbm_g_hdr( $g, 'Message-ID' ), " <>\t" ); if ( '' !== $m ) $ids['mid'] = substr( $m, 0, 190 ); }
		}
		foreach ( $rows as $r ) $wpdb->update( $t['m'], $ids, array( 'id' => $r['id'] ) );
		if ( $ids['gthread'] && ( ! $b['separate'] || '' === (string) $b['gmail_thread'] ) ) $wpdb->update( $t['b'], array( 'gmail_thread' => $ids['gthread'] ), array( 'id' => $b['id'] ) );
	} else {
		$r  = $real[0];
		$ok = $b['separate'] ? cbm_mail_one( $r['email'], cbm_addr( $r['name'], $r['email'] ), '', $p, $err ) : cbm_mail_one( $r['email'], $job['to_hdr'], $job['cc_hdr'], $p, $err );
		if ( ! $ok ) return $err ? $err : 'The mail server did not accept the message.';
	}
	if ( cbm_civi() ) foreach ( $real as $r ) if ( $r['cid'] ) {
		try {
			$a = civicrm_api3( 'Activity', 'create', array( 'activity_type_id' => 'Email', 'status_id' => 'Completed', 'subject' => $subj, 'details' => $clean, 'source_contact_id' => ! empty( $job['sender'] ) ? $job['sender'] : $r['cid'], 'target_contact_id' => $r['cid'], 'activity_date_time' => current_time( 'YmdHis' ) ) );
			$wpdb->update( $t['m'], array( 'activity_id' => (int) $a['id'] ), array( 'id' => $r['id'] ) );
		} catch ( Throwable $e ) {}
	}
	return null;
}

// emails whose worker stopped (browser and server both gone) go on here
add_action( 'cbm_sched_tick', function () {
	global $wpdb;
	$t = cbm_t();
	foreach ( $wpdb->get_col( "SELECT id FROM {$t['b']} WHERE state IN ('queued','sending') AND release_at <= UTC_TIMESTAMP() AND (next_at IS NULL OR next_at <= UTC_TIMESTAMP()) ORDER BY id LIMIT 5" ) as $id ) cbm_q_run( $id, 120 );
}, 5 );

/* ---------- progress, undo, pause, retry ---------- */
function cbm_q_status( $id ) {
	global $wpdb;
	$t = cbm_t();
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT id, subject, state, via, separate, release_at, next_at, note, job, req_id FROM {$t['b']} WHERE id = %d", $id ), ARRAY_A );
	if ( ! $b ) return array( 'id' => (int) $id, 'state' => 'gone', 'sent' => 0, 'failed' => array(), 'total' => 0, 'left' => 0, 'skipped' => array(), 'note' => '' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, email, name, status, error FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' ORDER BY id", $id ), ARRAY_A );
	$c = array( 'queued' => 0, 'sending' => 0, 'sent' => 0, 'failed' => 0 ); $fail = array(); $why = array();
	foreach ( $rows as $r ) { $s = isset( $c[ $r['status'] ] ) ? $r['status'] : 'sent'; $c[ $s ]++; if ( 'failed' === $s ) { $fail[] = $r['email']; $why[] = array( 'id' => (int) $r['id'], 'email' => $r['email'], 'name' => $r['name'], 'error' => (string) $r['error'], 'unsure' => 0 === strpos( (string) $r['error'], CBM_UNSURE ) ); } }
	$job = (array) json_decode( (string) $b['job'], true );
	return array( 'id' => (int) $b['id'], 'req_id' => $b['req_id'], 'subject' => $b['subject'], 'state' => $b['state'], 'via' => $b['via'], 'separate' => (bool) $b['separate'], 'total' => count( $rows ), 'sent' => $c['sent'], 'left' => $c['queued'] + $c['sending'],
		'failed' => $fail, 'why' => array_slice( $why, 0, 300 ), 'skipped' => array_values( (array) ( $job['skipped'] ?? array() ) ), 'held' => (object) ( $job['held'] ?? array() ), 'note' => (string) $b['note'],
		'undo' => 'queued' === $b['state'] ? max( 0, strtotime( $b['release_at'] . ' UTC' ) - time() ) : 0, 'wait' => $b['next_at'] ? max( 0, strtotime( $b['next_at'] . ' UTC' ) - time() ) : 0, 'can_retry' => ! empty( $job['tpl'] ) );
}
function cbm_q_active() {
	global $wpdb;
	$t = cbm_t();
	return array_map( 'cbm_q_status', array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$t['b']} WHERE state IN ('queued','sending','paused') ORDER BY id DESC LIMIT 10" ) ) );
}

/** Put an email that nobody got back into Drafts. → draft id */
function cbm_q_to_draft( $id ) {
	global $wpdb;
	$t = cbm_t();
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['b']} WHERE id = %d", $id ), ARRAY_A );
	$back = (array) ( json_decode( (string) $b['job'], true )['back'] ?? array() );
	$p = array( 'from' => $b['from_header'], 'subject' => $b['subject'], 'html' => (string) ( $back['html'] ?? $b['body_html'] ), 'reply' => (string) ( $back['reply'] ?? '' ), 'save' => (string) ( $back['save'] ?? '' ), 'tag' => (string) ( $back['tag'] ?? '' ), 'separate' => $b['separate'] ? '1' : '', 'opts' => (string) $b['opts'] );
	foreach ( array( 'to', 'cc', 'bcc' ) as $k ) $p[ $k ] = wp_json_encode( $wpdb->get_results( $wpdb->prepare( "SELECT email, name FROM {$t['m']} WHERE batch_id = %d AND kind = %s ORDER BY id", $id, $k ), ARRAY_A ) );
	$now = gmdate( 'Y-m-d H:i:s' );
	$atts = array(); foreach ( (array) json_decode( $b['attachments'], true ) as $a ) { if ( empty( $a['id'] ) ) $a['id'] = wp_generate_password( 10, false ); $atts[] = $a; }
	$wpdb->insert( cbm_draft_table(), array( 'user_id' => get_current_user_id(), 'payload' => wp_json_encode( $p ), 'atts' => wp_json_encode( $atts ), 'created_at' => $now, 'updated_at' => $now ) );
	$draft = (int) $wpdb->insert_id;
	if ( ! $draft ) return 0;
	$wpdb->delete( $t['m'], array( 'batch_id' => $id ) ); $wpdb->delete( $t['b'], array( 'id' => $id ) );
	return $draft;
}
function cbm_q_r_undo( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $id = (int) $req['id'];
	$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'undone' WHERE id = %d AND state = 'queued'", $id ) ); // nothing went out yet
	if ( ! $ok ) { // everything failed, for sure: it may go back too
		$c  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(status = 'failed' AND error NOT LIKE %s) f FROM {$t['m']} WHERE batch_id = %d", CBM_UNSURE . '%', $id ), ARRAY_A );
		$ok = (int) $c['n'] && (int) $c['n'] === (int) $c['f'] && $wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'undone' WHERE id = %d AND state = 'done'", $id ) );
		if ( $ok && function_exists( 'cbm_log_add' ) ) cbm_log_add( array( 'kind' => 'send', 'ok' => 0, 'subject' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT subject FROM {$t['b']} WHERE id = %d", $id ) ), 'who' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT GROUP_CONCAT(email ORDER BY id SEPARATOR ', ') FROM (SELECT id, email FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' ORDER BY id LIMIT 3) x", $id ) ), 'error' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(error) FROM {$t['m']} WHERE batch_id = %d", $id ) ) ) );
	}
	if ( ! $ok ) return new WP_Error( 'cbm_gone', 'Too late to undo: it is already on its way.', array( 'status' => 409 ) );
	$d = cbm_q_to_draft( $id );
	if ( ! $d ) return new WP_Error( 'cbm', 'It was stopped, but could not be put back into Drafts.', array( 'status' => 500 ) );
	return array( 'ok' => true, 'draft' => $d, 'drafts' => cbm_draft_count() );
}
function cbm_q_r_pause( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $id = (int) $req['id'];
	if ( ! empty( $req['on'] ) ) $wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'paused', note = 'Paused by you.' WHERE id = %d AND state = 'sending'", $id ) );
	else { $wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'sending', note = '', next_at = NULL WHERE id = %d AND state = 'paused'", $id ) ); $GLOBALS['cbm_q_after'][] = array( $id, 0 ); }
	return cbm_q_status( $id );
}
/** Try again, only for the people whose copy failed. Unconfirmed copies only when asked for (unsure=1). Stopping a paused email = cancel=1: the rest are marked as not sent. */
function cbm_q_r_retry( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $id = (int) $req['id'];
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT state, job FROM {$t['b']} WHERE id = %d", $id ), ARRAY_A );
	if ( ! $b ) return new WP_Error( 'cbm', 'Not found', array( 'status' => 404 ) );
	if ( ! empty( $req['cancel'] ) ) {
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'done', next_at = NULL WHERE id = %d AND state = 'paused'", $id ) ) ) return new WP_Error( 'cbm', 'Pause it first.', array( 'status' => 409 ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'failed', error = 'Not sent: you stopped this email.' WHERE batch_id = %d AND status = 'queued'", $id ) );
		do_action( 'cbm_batch_done', $id, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['m']} WHERE batch_id = %d AND status = 'sent' AND kind <> 'all'", $id ) ), 1 );
		return cbm_q_status( $id );
	}
	if ( 'done' !== $b['state'] ) return new WP_Error( 'cbm', 'This email is still being sent.', array( 'status' => 409 ) );
	if ( empty( json_decode( (string) $b['job'], true )['tpl'] ) ) return new WP_Error( 'cbm', 'This email was sent before Retry existed. Use “Resend” to make a new copy.', array( 'status' => 400 ) );
	$cond = empty( $req['unsure'] ) ? $wpdb->prepare( ' AND (error IS NULL OR error NOT LIKE %s)', CBM_UNSURE . '%' ) : '';
	$n = $wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET status = 'queued', tries = 0, error = NULL WHERE batch_id = %d AND status = 'failed'", $id ) . $cond );
	if ( ! $n ) return new WP_Error( 'cbm', 'There is nobody to retry.', array( 'status' => 400 ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$t['b']} SET state = 'sending', note = '', next_at = NULL WHERE id = %d", $id ) );
	$GLOBALS['cbm_q_after'][] = array( $id, 0 );
	return cbm_q_status( $id );
}
