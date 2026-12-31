<?php
/**
 * Gmail extras: labels, actions on many conversations at once, search words in every list, the attachments page,
 * people you wrote to lately, and the settings for them (shortcuts, swipes, split view).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	foreach ( array(
		array( '/g/labels', 'GET', 'cbm_gx_r_labels' ),
		array( '/g/labels', 'POST', 'cbm_gx_r_label_new' ),
		array( '/g/bulk', 'POST', 'cbm_gx_r_bulk' ),
		array( '/g/files', 'GET', 'cbm_gx_r_files' ),
		array( '/g/thumb', 'GET', 'cbm_gx_r_thumb' ),
		array( '/recent-people', 'GET', 'cbm_gx_r_recent' ),
	) as $r ) register_rest_route( 'cbmail/v1', $r[0], array( 'methods' => $r[1], 'callback' => $r[2], 'permission_callback' => 'cbm_can' ) );
} );

/* ---------- settings (per person); the defaults are how the app always worked ---------- */
add_filter( 'cbm_settings_defs', function ( $d ) {
	$sw = function ( $def ) { return function ( $v ) use ( $def ) { return in_array( $v, array( 'read', 'snooze', 'archive', 'trash', 'star', 'none' ), true ) ? $v : $def; }; };
	$yn = function ( $v ) { return $v ? 1 : 0; };
	return $d + array( 'keys' => array( 1, $yn ), 'split' => array( 0, $yn ), 'swipe_r' => array( 'read', $sw( 'read' ) ), 'swipe_l' => array( 'snooze', $sw( 'snooze' ) ) );
} );

function cbm_gx_accts( $only = '' ) {
	$a = array_keys( array_filter( cbm_g_accounts(), function ( $a ) { return empty( $a['error'] ); } ) );
	return '' !== (string) $only ? array_values( array_intersect( $a, array( strtolower( (string) $only ) ) ) ) : $a;
}

/* ---------- labels ---------- */
/** Labels you made in Gmail: [ email => [ id => [ name, bg, fg, unread ] ] ]. Kept in an option; $age = how old the copy may be (seconds). */
function cbm_gx_labels( $age = 600 ) {
	$c = get_option( 'cbm_glabels' ); $c = is_array( $c ) ? $c : array();
	$accts = cbm_gx_accts();
	$old = array_values( array_filter( $accts, function ( $e ) use ( $c, $age ) { return empty( $c[ $e ] ) || $c[ $e ]['t'] < time() - $age; } ) );
	if ( $old ) {
		$need = array(); $new = array();
		foreach ( cbm_g_par( array_combine( $old, array_map( function ( $e ) { return array( $e, 'GET', 'labels', array(), null ); }, $old ) ) ) as $e => $r ) {
			if ( is_wp_error( $r ) ) continue; // keep the old copy
			$new[ $e ] = array();
			foreach ( (array) ( $r['labels'] ?? array() ) as $l ) if ( 'user' === ( $l['type'] ?? '' ) ) { $new[ $e ][ $l['id'] ] = array( 'name' => (string) $l['name'], 'bg' => '', 'fg' => '', 'unread' => 0 ); $need[ $e ][ $e . '|' . $l['id'] ] = 'labels/' . rawurlencode( $l['id'] ); }
		}
		if ( $need ) foreach ( cbm_g_batch( $need ) as $k => $l ) { // Gmail gives colors and counts one label at a time: ask for all of them in one call
			list( $e, $id ) = explode( '|', $k, 2 );
			foreach ( array( 'bg' => 'backgroundColor', 'fg' => 'textColor' ) as $to => $from ) if ( preg_match( '/^#[0-9a-f]{6}$/i', (string) ( $l['color'][ $from ] ?? '' ) ) ) $new[ $e ][ $id ][ $to ] = $l['color'][ $from ];
			$new[ $e ][ $id ]['unread'] = (int) ( $l['threadsUnread'] ?? 0 );
		}
		foreach ( $new as $e => $list ) $c[ $e ] = array( 't' => time(), 'l' => $list );
		if ( $new ) update_option( 'cbm_glabels', array_intersect_key( $c, cbm_g_accounts() ), false );
	}
	$out = array();
	foreach ( $accts as $e ) $out[ $e ] = (array) ( $c[ $e ]['l'] ?? array() );
	return $out;
}
/** The id of a label by its name in one account ('' = that account does not have it). $new = make it when missing. */
function cbm_gx_label_id( $e, $name, $new = false, $color = null ) {
	$name = trim( $name );
	foreach ( array( WEEK_IN_SECONDS, $new ? 60 : 600 ) as $age ) { // a label made in Gmail a moment ago: look again
		foreach ( cbm_gx_labels( $age )[ $e ] ?? array() as $id => $l ) if ( 0 === strcasecmp( $l['name'], $name ) ) return $id;
	}
	if ( ! $new || '' === $name ) return $new ? new WP_Error( 'cbm', 'Type a name for the label.', array( 'status' => 400 ) ) : '';
	$b = array( 'name' => $name, 'labelListVisibility' => 'labelShow', 'messageListVisibility' => 'show' );
	if ( $color ) $b['color'] = array( 'backgroundColor' => $color, 'textColor' => '#ffffff' );
	$r = cbm_g_call( $e, 'POST', 'labels', array(), $b );
	if ( is_wp_error( $r ) ) return $r;
	$c = (array) get_option( 'cbm_glabels' );
	$c[ $e ]['l'][ $r['id'] ] = array( 'name' => $name, 'bg' => (string) $color, 'fg' => $color ? '#ffffff' : '', 'unread' => 0 );
	$c[ $e ]['t'] = $c[ $e ]['t'] ?? time();
	update_option( 'cbm_glabels', $c, false );
	return $r['id'];
}
/** For the browser: one list, [ acct, id, name, bg, fg, unread ]. */
function cbm_gx_label_list( $age ) {
	$out = array();
	foreach ( cbm_gx_labels( $age ) as $e => $ls ) foreach ( $ls as $id => $l ) $out[] = array( 'acct' => $e, 'id' => (string) $id ) + $l;
	usort( $out, function ( $a, $b ) { return strcasecmp( $a['name'], $b['name'] ); } );
	return $out;
}
function cbm_gx_r_labels( WP_REST_Request $req ) { return array( 'labels' => cbm_gx_label_list( $req['fresh'] ? 0 : 120 ) ); }
/** The colors offered for a new label; Gmail accepts only colors from its own palette. */
function cbm_gx_colors() { return array( '#4a86e8', '#16a766', '#fb4c2f', '#ffad47', '#a479e2', '#f691b3', '#666666' ); }
function cbm_gx_r_label_new( WP_REST_Request $req ) {
	$name  = mb_substr( trim( sanitize_text_field( (string) $req['name'] ) ), 0, 200 );
	$color = in_array( $req['color'], cbm_gx_colors(), true ) ? (string) $req['color'] : null;
	$accts = cbm_gx_accts( (string) $req['acct'] );
	if ( '' === $name ) return new WP_Error( 'cbm', 'Type a name for the label.', array( 'status' => 400 ) );
	if ( ! $accts ) return new WP_Error( 'cbm', 'That account is not connected.', array( 'status' => 404 ) );
	foreach ( $accts as $e ) { $r = cbm_gx_label_id( $e, $name, true, $color ); if ( is_wp_error( $r ) ) return $r; }
	return array( 'ok' => true, 'labels' => cbm_gx_label_list( WEEK_IN_SECONDS ) );
}

/* ---------- many conversations at once ---------- */
/**
 * items = [ { acct, id, mids: [message ids], subject, from, snippet } ], action = archive | inbox | read | unread | star | unstar | trash | untrash | label | snooze | unsnooze.
 * One Gmail call per account (messages/batchModify) when the message ids are known. label: add / remove = label names (made when missing).
 */
function cbm_gx_r_bulk( WP_REST_Request $req ) {
	global $wpdb;
	$act = (string) $req['action'];
	$map = array( 'archive' => array( array(), array( 'INBOX' ) ), 'inbox' => array( array( 'INBOX' ), array() ), 'read' => array( array(), array( 'UNREAD' ) ), 'unread' => array( array( 'UNREAD' ), array() ),
		'star' => array( array( 'STARRED' ), array() ), 'unstar' => array( array(), array( 'STARRED' ) ), 'trash' => array( array( 'TRASH' ), array( 'INBOX' ) ), 'untrash' => array( array(), array( 'TRASH' ) ),
		'snooze' => array( array(), array( 'INBOX' ) ), 'unsnooze' => array( array( 'INBOX' ), array() ), 'label' => array( array(), array() ) );
	if ( ! isset( $map[ $act ] ) ) return new WP_Error( 'cbm', 'Unknown action.', array( 'status' => 400 ) );
	$items = array(); $by = array();
	foreach ( array_slice( (array) $req['items'], 0, 400 ) as $x ) {
		$e = strtolower( (string) ( $x['acct'] ?? '' ) ); $id = preg_replace( '/[^0-9a-f]/i', '', (string) ( $x['id'] ?? '' ) );
		if ( '' === $id || ! cbm_g_has( $e ) ) continue;
		$mids = array_values( array_filter( array_map( function ( $m ) { return preg_replace( '/[^0-9a-f]/i', '', (string) $m ); }, (array) ( $x['mids'] ?? array() ) ) ) );
		$items[ $e . '/' . $id ] = array( 'acct' => $e, 'id' => $id, 'mids' => $mids ) + (array) $x;
		$by[ $e ][] = $e . '/' . $id;
	}
	if ( ! $items ) return new WP_Error( 'cbm', 'Those conversations were not found.', array( 'status' => 404 ) );
	$until = 'snooze' === $act ? strtotime( (string) $req['until'] ) : 0;
	if ( 'snooze' === $act && ( ! $until || $until < time() + 60 ) ) return new WP_Error( 'cbm', 'Please pick a time in the future.', array( 'status' => 400 ) );
	$calls = array(); $post = array(); $bad = array(); $err = '';
	foreach ( $by as $e => $keys ) {
		list( $add, $rm ) = $map[ $act ];
		if ( 'label' === $act ) {
			foreach ( array_slice( (array) $req['add'], 0, 20 ) as $n ) { $l = cbm_gx_label_id( $e, sanitize_text_field( (string) $n ), true ); if ( is_wp_error( $l ) ) { $err = $l->get_error_message(); $bad = array_merge( $bad, $keys ); continue 2; } $add[] = $l; }
			foreach ( array_slice( (array) $req['remove'], 0, 20 ) as $n ) { $l = cbm_gx_label_id( $e, sanitize_text_field( (string) $n ) ); if ( $l ) $rm[] = $l; }
			if ( ! $add && ! $rm ) continue;
		}
		$b = array_filter( array( 'addLabelIds' => $add, 'removeLabelIds' => $rm ) ); $ids = array();
		foreach ( $keys as $k ) if ( $items[ $k ]['mids'] ) $ids = array_merge( $ids, $items[ $k ]['mids'] ); else $post[ $e ][ $k ] = array( 'POST', 'threads/' . $items[ $k ]['id'] . '/modify', $b );
		foreach ( array_chunk( $ids, 1000 ) as $i => $c ) $calls[ $e . '#' . $i ] = array( $e, 'POST', 'messages/batchModify', array(), array( 'ids' => $c ) + $b );
	}
	if ( $calls ) foreach ( cbm_g_par( $calls ) as $k => $r ) if ( is_wp_error( $r ) ) { $err = $r->get_error_message(); foreach ( $by[ strtok( $k, '#' ) ] as $x ) if ( $items[ $x ]['mids'] ) $bad[] = $x; }
	if ( $post ) { $got = cbm_g_batch( $post ); foreach ( $post as $e => $l ) foreach ( $l as $k => $x ) if ( ! isset( $got[ $k ] ) ) { $bad[] = $k; $err = $err ?: 'Gmail did not answer for some conversations. Try those again.'; } }
	$bad = array_values( array_unique( $bad ) ); $ok = array_diff( array_keys( $items ), $bad );
	if ( ! $ok ) return new WP_Error( 'cbm', $err ?: 'Gmail did not accept that.', array( 'status' => 502 ) );
	$sids = array();
	foreach ( $ok as $k ) {
		$x = $items[ $k ];
		wp_cache_delete( 'gt2:' . $x['acct'] . '|' . $x['id'], 'cbm_g' );
		if ( 'snooze' === $act ) $sids[] = cbm_snooze_add( $x['acct'], $x['id'], $until, $x );
		if ( 'unsnooze' === $act ) $wpdb->update( cbm_snooze_table(), array( 'status' => 'cancelled' ), array( 'acct' => $x['acct'], 'thread' => $x['id'], 'status' => 'snoozed' ) );
	}
	if ( function_exists( 'cbm_log_add' ) && 'read' !== $act && ! $req['undo'] ) {
		$n = count( $ok ); $x = $items[ reset( $ok ) ];
		cbm_log_add( array( 'kind' => in_array( $act, array( 'snooze', 'unsnooze' ), true ) ? $act : 'g_' . $act, 'subject' => $n > 1 ? '' : sanitize_text_field( (string) ( $x['subject'] ?? '' ) ), 'who' => $n > 1 ? '' : sanitize_text_field( (string) ( $x['from'] ?? '' ) ),
			'detail' => 'snooze' === $act ? gmdate( 'Y-m-d H:i:s', $until ) : (string) $n, 'acct' => $x['acct'], 'thread' => $n > 1 ? '' : $x['id'], 'ok' => $bad ? 0 : 1, 'error' => $err ?: null ) );
	}
	delete_transient( 'cbm_gunread' );
	return array( 'ok' => ! $bad, 'done' => count( $ok ), 'failed' => $bad, 'error' => $err, 'count' => cbm_snooze_count(), 'unread' => array_sum( cbm_g_unread( cbm_gx_accts(), true ) ), 'labels' => 'label' === $act ? cbm_gx_label_list( WEEK_IN_SECONDS ) : null );
}

/* ---------- search ---------- */
/** after:2026/12/01 → the start of that day here (Gmail would take midnight in California). */
function cbm_gx_day( $v ) {
	if ( preg_match( '/^\d{9,}$/', $v ) ) return (int) $v;
	if ( ! preg_match( '#^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$#', $v, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) return 0;
	return ( new DateTime( sprintf( '%04d-%02d-%02d 00:00', $m[1], $m[2], $m[3] ), wp_timezone() ) )->getTimestamp();
}
function cbm_gx_q( $q ) {
	return preg_replace_callback( '#(?<![\w"])(after|before|newer|older):(\d{4}[/-]\d{1,2}[/-]\d{1,2})\b#i', function ( $m ) { $t = cbm_gx_day( $m[2] ); return $t ? $m[1] . ':' . $t : $m[0]; }, $q );
}
/** The same search words for emails you sent from here (tracked). Words Gmail knows but we can't check (label:, in:, is:) are left out. */
function cbm_gx_track_where( $q ) {
	global $wpdb;
	$t = cbm_t(); $w = array();
	$q = preg_replace_callback( '/(?<!\S)(-?)([a-z_]+):("[^"]*"|\([^)]*\)|\S+)/i', function ( $m ) use ( &$w, $wpdb, $t ) {
		$v = trim( $m[3], '"() ' ); $l = '%' . $wpdb->esc_like( $v ) . '%'; $s = '';
		if ( '' === $v ) return '';
		$u = array( 'd' => 1, 'w' => 7, 'm' => 30, 'y' => 365 );
		switch ( strtolower( $m[2] ) ) {
			case 'from': if ( 'me' !== strtolower( $v ) ) $s = $wpdb->prepare( 'b.from_header LIKE %s', $l ); break;
			case 'to': case 'cc': case 'bcc': $s = $wpdb->prepare( "b.id IN (SELECT batch_id FROM {$t['m']} WHERE email LIKE %s OR name LIKE %s)", $l, $l ); break;
			case 'subject': $s = $wpdb->prepare( 'b.subject LIKE %s', $l ); break;
			case 'filename': $s = $wpdb->prepare( 'b.attachments LIKE %s', '%"name":"%' . $wpdb->esc_like( $v ) . '%' ); break;
			case 'has': if ( 'attachment' === strtolower( $v ) ) $s = "(b.attachments IS NOT NULL AND b.attachments NOT IN ('', '[]'))"; break;
			case 'after': case 'newer': if ( $x = cbm_gx_day( $v ) ) $s = $wpdb->prepare( 'b.created_at >= %s', gmdate( 'Y-m-d H:i:s', $x ) ); break;
			case 'before': case 'older': if ( $x = cbm_gx_day( $v ) ) $s = $wpdb->prepare( 'b.created_at < %s', gmdate( 'Y-m-d H:i:s', $x ) ); break;
			case 'newer_than': case 'older_than': if ( preg_match( '/^(\d{1,4})([dwmy])$/i', $v, $x ) ) $s = $wpdb->prepare( 'b.created_at ' . ( 'newer_than' === strtolower( $m[2] ) ? '>=' : '<' ) . ' %s', gmdate( 'Y-m-d H:i:s', time() - $x[1] * $u[ strtolower( $x[2] ) ] * DAY_IN_SECONDS ) ); break;
			case 'in': case 'is': case 'label': break;
			default: return $m[0]; // not one of ours (http://…, 10:30): ordinary words
		}
		if ( '' !== $s ) $w[] = '-' === $m[1] ? "NOT ($s)" : $s;
		return '';
	}, $q );
	$q = trim( preg_replace( '/\s+/', ' ', str_replace( '"', '', $q ) ) );
	if ( '' !== $q ) { $l = '%' . $wpdb->esc_like( $q ) . '%'; $w[] = $wpdb->prepare( '(b.subject LIKE %s OR b.body_html LIKE %s OR m.email LIKE %s OR m.name LIKE %s)', $l, $l, $l, $l ); }
	return $w ? implode( ' AND ', $w ) : '1=1';
}

/* ---------- attachments page ---------- */
function cbm_gx_types() {
	return array( 'image' => 'jpg jpeg png gif webp heic bmp', 'pdf' => 'pdf', 'doc' => 'doc docx odt rtf txt pages ppt pptx key', 'sheet' => 'xls xlsx csv ods numbers' );
}
function cbm_gx_type( $name, $mime ) {
	$x = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	foreach ( cbm_gx_types() as $t => $l ) if ( in_array( $x, explode( ' ', $l ), true ) ) return $t;
	return 0 === strpos( $mime, 'image/' ) ? 'image' : ( 'application/pdf' === $mime ? 'pdf' : 'other' );
}
function cbm_gx_r_files( WP_REST_Request $req ) {
	$accts = cbm_gx_accts( (string) $req['acct'] ); $type = (string) $req['type']; $pt = (array) json_decode( (string) $req['pt'], true ); $T = cbm_gx_types();
	$or = function ( $l ) { return implode( ' OR ', array_map( function ( $x ) { return 'filename:' . $x; }, explode( ' ', $l ) ) ); };
	$q  = 'has:attachment' . ( isset( $T[ $type ] ) ? ' (' . $or( $T[ $type ] ) . ')' : ( 'other' === $type ? ' -{' . str_replace( ' OR ', ' ', $or( implode( ' ', $T ) ) ) . '}' : '' ) );
	if ( '' !== trim( (string) $req['q'] ) ) $q .= ' ' . cbm_gx_q( trim( (string) $req['q'] ) );
	$calls = array(); $need = array(); $next = array(); $errors = array(); $items = array();
	foreach ( $accts as $e ) {
		if ( $pt && empty( $pt[ $e ] ) ) continue;
		$calls[ $e ] = array( $e, 'GET', 'messages', array( 'q' => $q, 'maxResults' => 24, 'fields' => 'messages(id,threadId),nextPageToken' ) + ( ! empty( $pt[ $e ] ) ? array( 'pageToken' => $pt[ $e ] ) : array() ), null );
	}
	$leaf = 'filename,mimeType,headers,body(attachmentId,size)'; $have = array();
	$f = "id,threadId,internalDate,labelIds,payload($leaf,parts($leaf,parts($leaf,parts($leaf,parts($leaf)))))";
	foreach ( cbm_g_par( $calls ) as $e => $r ) {
		if ( is_wp_error( $r ) ) { $errors[] = $r->get_error_message(); continue; }
		foreach ( (array) ( $r['messages'] ?? array() ) as $m ) {
			$k = $e . '|' . $m['id']; $c = wp_cache_get( 'gf1:' . $k, 'cbm_g' ); // a message's files never change
			if ( is_array( $c ) ) $have[ $k ] = $c; else $need[ $e ][ $k ] = 'messages/' . $m['id'] . cbm_g_qs( array( 'format' => 'full', 'fields' => $f ) );
		}
		if ( ! empty( $r['nextPageToken'] ) ) $next[ $e ] = $r['nextPageToken'];
	}
	if ( $need ) foreach ( cbm_g_batch( $need ) as $k => $m ) {
		$p = array( 'html' => '', 'text' => '', 'atts' => array(), 'cid' => array() ); cbm_g_walk( $m['payload'] ?? array(), $p );
		$from = cbm_g_hdr( $m, 'From' );
		$have[ $k ] = array( 'id' => $m['id'], 'thread' => $m['threadId'], 'date' => gmdate( 'c', (int) ( (int) $m['internalDate'] / 1000 ) ), 'sent' => in_array( 'SENT', (array) ( $m['labelIds'] ?? array() ), true ), 'from' => $from, 'mid' => cbm_g_hdr( $m, 'Message-ID' ),
			'subject' => html_entity_decode( cbm_g_hdr( $m, 'Subject' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'atts' => $p['atts'] );
		wp_cache_set( 'gf1:' . $k, $have[ $k ], 'cbm_g', DAY_IN_SECONDS );
	}
	$seen = array();
	foreach ( $have as $k => $m ) foreach ( $m['atts'] as $a ) {
		if ( $a['inline'] && 0 === strpos( $a['mime'], 'image/' ) && $a['size'] < 25000 ) continue; // logos and icons in signatures
		$t = cbm_gx_type( $a['name'], $a['mime'] ); if ( '' !== $type && $t !== $type ) continue;
		$u = $m['mid'] . '|' . $a['name'] . '|' . $a['size']; if ( isset( $seen[ $u ] ) ) continue; $seen[ $u ] = 1; // the same email in two of our accounts
		$items[] = array( 'acct' => strtok( $k, '|' ), 'msg' => $m['id'], 'thread' => $m['thread'], 'id' => $a['id'], 'name' => $a['name'], 'mime' => $a['mime'], 'size' => $a['size'], 'type' => $t, 'from' => $m['from'], 'sent' => $m['sent'], 'subject' => $m['subject'], 'date' => $m['date'] );
	}
	usort( $items, function ( $a, $b ) { return strcmp( $b['date'], $a['date'] ); } );
	return array( 'items' => $items, 'next' => $next ? $next : null, 'errors' => $errors );
}
/** A small copy of a picture. Without GD, or for a type GD can't read: the picture itself when it is not big. */
function cbm_gx_r_thumb( WP_REST_Request $req ) {
	$e = strtolower( (string) $req['acct'] );
	if ( ! cbm_g_has( $e ) ) return new WP_Error( 'cbm', 'That account is not connected.', array( 'status' => 404 ) );
	$d = cbm_g_call( $e, 'GET', 'messages/' . rawurlencode( (string) $req['msg'] ) . '/attachments/' . rawurlencode( (string) $req['id'] ) );
	if ( is_wp_error( $d ) ) return $d;
	$raw = cbm_g_b64d( $d['data'] ?? '' ); $i = @getimagesizefromstring( $raw );
	if ( ! $i || ! in_array( $i[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP ), true ) ) return array( 'data' => '' );
	if ( function_exists( 'imagecreatefromstring' ) && $i[0] * $i[1] <= 30000000 ) {
		$s = @imagecreatefromstring( $raw );
		if ( $s ) {
			$k = min( 1, 400 / max( 1, min( $i[0], $i[1] ) ) ); $w = max( 1, (int) round( $i[0] * $k ) ); $h = max( 1, (int) round( $i[1] * $k ) );
			$o = imagecreatetruecolor( $w, $h ); imagefilledrectangle( $o, 0, 0, $w, $h, imagecolorallocate( $o, 255, 255, 255 ) );
			imagecopyresampled( $o, $s, 0, 0, 0, 0, $w, $h, $i[0], $i[1] );
			ob_start(); imagejpeg( $o, null, 78 ); return array( 'mime' => 'image/jpeg', 'data' => base64_encode( ob_get_clean() ) );
		}
	}
	return strlen( $raw ) < 1500000 ? array( 'mime' => $i['mime'], 'data' => base64_encode( $raw ) ) : array( 'data' => '' );
}

/* ---------- people you wrote to lately ---------- */
function cbm_gx_r_recent() {
	global $wpdb;
	$t = cbm_t(); $own = array_merge( array_keys( cbm_g_accounts() ), array_map( 'cbm_email_of', cbm_from_list() ) ); $out = array();
	foreach ( (array) $wpdb->get_results( "SELECT m.email, m.name, m.sent_at FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.email <> '' AND m.status = 'sent' AND " . cbm_not_test_sql( 'b' ) . " ORDER BY m.id DESC LIMIT 400", ARRAY_A ) as $r ) {
		$e = strtolower( $r['email'] );
		if ( isset( $out[ $e ] ) || in_array( $e, $own, true ) ) continue;
		$out[ $e ] = array( 'email' => $r['email'], 'name' => $r['name'], 'at' => $r['sent_at'] . 'Z' );
		if ( count( $out ) >= 8 ) break;
	}
	return array( 'people' => array_values( $out ) );
}
