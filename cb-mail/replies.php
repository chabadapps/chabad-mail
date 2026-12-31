<?php
/**
 * Answers to tracked emails, seen in the connected Gmail accounts. Every 5 minutes only the mail that came in since the last look is
 * read (headers only, in one batch call per account), matched to the exact copy that was answered, and sorted:
 *   reply     a person answered                       → cbm_reply (cbm_signal_add), the only kind that counts anywhere
 *   vacation  out-of-office answer · confirm  other automatic answer · list  mailing list post · forward  our email passed on · bounce  could not be delivered
 *                                                     → cbm_notice, shown on the email's timeline only
 * How a message is matched, best first: Message-ID in In-Reply-To / References · our older <cbm-TOKEN@…> ids · Gmail conversation of that copy ·
 * Gmail conversation of the whole email · an answer with the same subject, from a person that email went to, in the last 60 days.
 * Position per account: option cbm_reply_pos { account: { after, pt, start, seen } }. Replies are known from option cbm_reply_since on.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_sig_t( 'notice' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  batch_id bigint(20) unsigned NOT NULL,
  msg_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  kind varchar(12) NOT NULL DEFAULT '',
  subject varchar(190) NOT NULL DEFAULT '',
  ext_id varchar(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY one (batch_id, ext_id)
) " . $wpdb->get_charset_collate() . ';' );
} );

/** Can answers be seen at all? (needs a connected Gmail account) */
function cbm_reply_on() { foreach ( function_exists( 'cbm_g_accounts' ) ? cbm_g_accounts() : array() as $a ) if ( empty( $a['error'] ) ) return true; return false; }
/** Emails sent before this moment (UTC) may have answers nobody looked for. '' = never looked. */
function cbm_reply_since() { return (string) get_option( 'cbm_reply_since', '' ); }
/** Our own addresses: mail from them is never an answer. */
function cbm_reply_mine() { return array_map( 'strtolower', array_merge( array_keys( cbm_g_accounts() ), array_map( 'cbm_email_of', cbm_from_list() ) ) ); }
function cbm_reply_subject( $s ) { return mb_strtolower( trim( preg_replace( '/^((re|aw|sv|antw|fwd?|fw|wg|tr)\s*(\[\d+\])?\s*:\s*)+/iu', '', trim( (string) $s ) ) ) ); }

/** What kind of message this is, from its headers. */
function cbm_reply_kind( $m ) {
	$h = function ( $n ) use ( $m ) { return strtolower( trim( cbm_g_hdr( $m, $n ) ) ); };
	$from = cbm_email_of( cbm_g_hdr( $m, 'From' ) ); $subj = (string) cbm_g_hdr( $m, 'Subject' ); $auto = $h( 'Auto-Submitted' ); $prec = $h( 'Precedence' );
	if ( preg_match( '/^(mailer-daemon|postmaster)@/', $from ) || '' !== $h( 'X-Failed-Recipients' ) || false !== strpos( $h( 'Content-Type' ), 'delivery-status' ) ) return 'bounce';
	$away = preg_match( '/^\s*(automatic reply|auto[- ]?(matic )?(reply|response)|autoreply|out of (the )?office|ooo\b|away from (the |my )?(office|desk|email)|on vacation|vacation (reply|response)|automatische antwort|r[ée]ponse automatique|respuesta autom|автоответ)/iu', $subj ) || preg_match( '/(מענה|תשובה) אוטומטי/u', $subj );
	if ( $away || '' !== $h( 'X-Autoreply' ) || '' !== $h( 'X-Autorespond' ) || 0 === strpos( $auto, 'auto-replied' ) || 'auto_reply' === $prec ) return 'vacation';
	if ( ( '' !== $auto && 'no' !== $auto ) || preg_match( '/^(no-?reply|do-?not-?reply|notifications?|automated)([+.@-])/', $from ) ) return 'confirm';
	if ( '' !== $h( 'List-Id' ) || in_array( $prec, array( 'list', 'bulk', 'junk' ), true ) ) return 'list';
	if ( preg_match( '/^\s*(fwd?|fw|wg|tr)\s*:/i', $subj ) ) return 'forward';
	return 'reply';
}

/** The copy a message answers: { batch_id, msg_id, sent_at, how } or null. $acct = the account it arrived in. */
function cbm_reply_match( $m, $acct ) {
	global $wpdb;
	$t    = cbm_t();
	$at   = gmdate( 'Y-m-d H:i:s', (int) ( (int) $m['internalDate'] / 1000 ) );
	$from = cbm_email_of( cbm_g_hdr( $m, 'From' ) );
	$cols = 'm.id, m.batch_id, m.kind, m.email, m.sent_at';
	$pick = function ( $rows, $how ) use ( $from, $wpdb, $t ) { // in an email with several people: the row of the person who wrote
		if ( ! $rows ) return null;
		$b = (int) $rows[0]['batch_id'];
		$all = $wpdb->get_results( $wpdb->prepare( "SELECT id, batch_id, kind, email, sent_at FROM {$t['m']} WHERE batch_id = %d AND email = %s AND kind <> 'all' LIMIT 1", $b, $from ), ARRAY_A );
		$own = array_values( array_filter( $rows, function ( $r ) use ( $from ) { return strtolower( $r['email'] ) === $from; } ) );
		$r   = $own ? $own[0] : ( $all ? $all[0] : null );
		if ( ! $r && 1 === count( $rows ) && 'all' !== $rows[0]['kind'] ) $r = $rows[0]; // sent to one person, answered from another address of theirs
		return array( 'batch_id' => $b, 'msg_id' => $r ? (int) $r['id'] : 0, 'sent_at' => $r ? $r['sent_at'] : $rows[0]['sent_at'], 'how' => $how );
	};
	preg_match_all( '/<([^<>\s]+)>/', cbm_g_hdr( $m, 'In-Reply-To' ) . ' ' . cbm_g_hdr( $m, 'References' ), $x );
	$ids = array_slice( array_values( array_unique( array_filter( $x[1] ) ) ), 0, 40 );
	if ( $ids ) {
		$first = $ids[0]; // In-Reply-To: the very message that was answered
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT $cols, m.mid FROM {$t['m']} m WHERE m.mid IN (" . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ') ORDER BY m.id DESC', $ids ), ARRAY_A );
		if ( $rows ) {
			$hit = array_values( array_filter( $rows, function ( $r ) use ( $first ) { return $r['mid'] === $first; } ) );
			$b   = $hit ? $hit[0]['batch_id'] : $rows[0]['batch_id'];
			return $pick( array_values( array_filter( $hit ? $hit : $rows, function ( $r ) use ( $b ) { return $r['batch_id'] === $b; } ) ), 'message id' );
		}
		$tok = array();
		foreach ( $ids as $i ) if ( preg_match( '/^cbm-([A-Za-z0-9]{20})@/', $i, $k ) ) $tok[] = $k[1];
		if ( $tok ) {
			$r = $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM {$t['m']} m WHERE m.token IN (" . implode( ',', array_fill( 0, count( $tok ), '%s' ) ) . ') ORDER BY m.id DESC LIMIT 1', $tok ), ARRAY_A );
			if ( $r ) return $pick( $r, 'message id' );
		}
	}
	$th = (string) ( $m['threadId'] ?? '' );
	if ( '' !== $th ) { // Gmail conversation ids belong to one account
		$like = '%' . $wpdb->esc_like( $acct ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.gthread = %s AND b.from_header LIKE %s AND m.sent_at <= %s ORDER BY m.batch_id DESC, m.id LIMIT 60", $th, $like, $at ), ARRAY_A );
		if ( ! $rows ) $rows = $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM {$t['b']} b JOIN {$t['m']} m ON m.batch_id = b.id WHERE b.gmail_thread = %s AND b.from_header LIKE %s AND m.sent_at <= %s ORDER BY b.id DESC, m.id LIMIT 60", $th, $like, $at ), ARRAY_A );
		if ( $rows ) { $b = $rows[0]['batch_id']; return $pick( array_values( array_filter( $rows, function ( $r ) use ( $b ) { return $r['batch_id'] === $b; } ) ), 'conversation' ); }
	}
	// some mail services replace our Message-ID, so nothing above fits: a real answer ("Re:" or In-Reply-To) from a person that email went to
	$subj = cbm_reply_subject( cbm_g_hdr( $m, 'Subject' ) );
	if ( mb_strlen( $subj ) >= 4 && ( $ids || preg_match( '/^\s*re\s*:/i', cbm_g_hdr( $m, 'Subject' ) ) ) ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT $cols, b.subject FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.email = %s AND m.kind <> 'all' AND m.status = 'sent' AND m.sent_at <= %s AND m.sent_at > %s ORDER BY m.id DESC LIMIT 30", $from, $at, gmdate( 'Y-m-d H:i:s', strtotime( $at . ' UTC' ) - 60 * DAY_IN_SECONDS ) ), ARRAY_A ) as $r )
			if ( cbm_reply_subject( $r['subject'] ) === $subj ) return $pick( array( $r ), 'same subject and person' );
	}
	return null;
}

/** One incoming message (headers): sort it, match it, save it. Returns the kind that was saved, or ''. */
function cbm_reply_take( $m, $acct, $mine = null ) {
	global $wpdb;
	$t    = cbm_t();
	$mine = null === $mine ? cbm_reply_mine() : $mine;
	$from = cbm_email_of( cbm_g_hdr( $m, 'From' ) );
	if ( array_intersect( array( 'SENT', 'DRAFT', 'CHAT' ), (array) ( $m['labelIds'] ?? array() ) ) || in_array( $from, $mine, true ) ) return '';
	$hit = cbm_reply_match( $m, $acct );
	if ( ! $hit ) return '';
	$kind = cbm_reply_kind( $m );
	$ts   = (int) ( (int) $m['internalDate'] / 1000 );
	$at   = gmdate( 'Y-m-d H:i:s', $ts );
	$mid  = trim( cbm_g_hdr( $m, 'Message-ID' ), '<> ' );
	$ext  = '' !== $mid ? md5( $mid ) : (string) $m['id']; // the same message in two of our accounts is one answer
	if ( 'reply' === $kind ) {
		$live = $ts > time() - DAY_IN_SECONDS; // older ones are only being caught up with: no notifications
		$id   = cbm_signal_add( 'reply', array( 'batch_id' => $hit['batch_id'], 'msg_id' => $hit['msg_id'], 'email' => mb_substr( $from, 0, 190 ), 'acct' => $acct, 'thread' => (string) ( $m['threadId'] ?? '' ), 'ext_id' => $ext, 'secs' => max( 0, $ts - strtotime( $hit['sent_at'] . ' UTC' ) ), 'created_at' => $at ), $live );
		if ( $id && ! $live && $hit['msg_id'] ) cbm_recount( $hit['msg_id'] ); // live ones are counted by the engine, on the action
		return $id ? $kind : '';
	}
	$bad = '';
	if ( 'bounce' === $kind ) {
		$bad = strtolower( trim( cbm_g_hdr( $m, 'X-Failed-Recipients' ) ) );
		if ( $bad ) { $one = array_map( 'trim', explode( ',', $bad ) ); $hit['msg_id'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['m']} WHERE batch_id = %d AND email = %s AND kind <> 'all'", $hit['batch_id'], $one[0] ) ) ?: $hit['msg_id']; $bad = $one[0]; }
	}
	$row = array( 'batch_id' => $hit['batch_id'], 'msg_id' => $hit['msg_id'], 'email' => mb_substr( $bad ? $bad : $from, 0, 190 ), 'kind' => $kind, 'subject' => mb_substr( cbm_g_hdr( $m, 'Subject' ), 0, 190 ), 'ext_id' => $ext, 'created_at' => $at );
	$sup = $wpdb->suppress_errors( true ); $ok = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . cbm_sig_t( 'notice' ) . ' WHERE batch_id = %d AND ext_id = %s', $row['batch_id'], $ext ) ) ? false : $wpdb->insert( cbm_sig_t( 'notice' ), $row ); $wpdb->suppress_errors( $sup );
	if ( ! $ok ) return '';
	if ( 'bounce' === $kind && $hit['msg_id'] && preg_match( '/fail|undeliver|could ?n.t be delivered|returned mail/i', $row['subject'] ) && ! preg_match( '/delay|warning/i', $row['subject'] ) ) { // mail sent through Gmail has no other delivery report
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$t['m']} SET delivery = 'bounced', delivery_at = %s, delivery_note = %s WHERE id = %d AND delivery IN ('', 'processed', 'delayed')", $at, 'The address or its mail server refused it (returned to ' . $acct . ')', $hit['msg_id'] ) );
		if ( $n ) $wpdb->insert( $t['e'], array( 'msg_id' => $hit['msg_id'], 'type' => 'bounce', 'url' => $row['subject'], 'client' => '', 'ua' => '', 'auto' => 0, 'created_at' => $at ) );
	}
	do_action( 'cbm_notice', $row );
	return $kind;
}

/** Look at what came in since last time, a few hundred messages per account at most. */
add_action( 'cbm_sched_tick', 'cbm_reply_tick', 24 ); // before the follow-up reminders
function cbm_reply_tick() {
	global $wpdb;
	if ( ! cbm_reply_on() ) return;
	$t = cbm_t();
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t['m']} WHERE sent_at > %s LIMIT 1", gmdate( 'Y-m-d H:i:s', time() - 120 * DAY_IN_SECONDS ) ) ) ) return; // nothing that could be answered
	if ( get_transient( 'cbm_reply_busy' ) ) return;
	set_transient( 'cbm_reply_busy', 1, 4 * MINUTE_IN_SECONDS );
	$pos  = (array) get_option( 'cbm_reply_pos', array() );
	$mine = cbm_reply_mine();
	if ( '' === cbm_reply_since() ) update_option( 'cbm_reply_since', gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), false );
	$accts = array_keys( array_filter( cbm_g_accounts(), function ( $a ) { return empty( $a['error'] ); } ) );
	$hdrs  = array( 'From', 'Subject', 'Message-ID', 'In-Reply-To', 'References', 'Auto-Submitted', 'Precedence', 'List-Id', 'X-Autoreply', 'X-Autorespond', 'X-Failed-Recipients', 'Content-Type' );
	foreach ( $accts as $a ) {
		$p = (array) ( $pos[ $a ] ?? array() ) + array( 'after' => time() - 30 * DAY_IN_SECONDS, 'pt' => '', 'start' => 0, 'seen' => array() ); // first time: the last 30 days
		if ( '' === $p['pt'] ) $p['start'] = time();
		for ( $page = 0; $page < 3; $page++ ) {
			$q = array( 'q' => 'after:' . (int) $p['after'] . ' -in:sent -in:chats -in:drafts', 'maxResults' => 100, 'fields' => 'messages(id,threadId),nextPageToken' );
			if ( '' !== $p['pt'] ) $q['pageToken'] = $p['pt'];
			$l = cbm_g_call( $a, 'GET', 'messages', $q );
			if ( is_wp_error( $l ) ) { if ( '' !== $p['pt'] ) $p['pt'] = ''; break; } // try again next time from the same place
			$need = array();
			foreach ( (array) ( $l['messages'] ?? array() ) as $m ) if ( ! in_array( $m['id'], $p['seen'], true ) ) $need[ $m['id'] ] = 'messages/' . $m['id'] . cbm_g_qs( array( 'format' => 'metadata', 'metadataHeaders' => $hdrs, 'fields' => 'id,threadId,labelIds,internalDate,payload/headers' ) );
			if ( $need ) {
				$got = cbm_g_batch( array( $a => $need ) );
				if ( ! $got ) break;
				foreach ( $got as $id => $m ) { cbm_reply_take( $m, $a, $mine ); $p['seen'][] = $id; }
			}
			$p['pt'] = (string) ( $l['nextPageToken'] ?? '' );
			if ( '' === $p['pt'] ) { $p['after'] = $p['start'] - 15 * MINUTE_IN_SECONDS; $p['seen'] = array_slice( $p['seen'], -300 ); break; } // all read; look back a little next time, mail can arrive late
		}
		$pos[ $a ] = $p;
		update_option( 'cbm_reply_pos', $pos, false );
	}
	delete_transient( 'cbm_reply_busy' );
}
