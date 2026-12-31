<?php
/**
 * Extras:
 *  - Templates            GET/POST /templates, POST /templates/<id>/delete   (option cbm_templates, shared by everyone); categories, starters
 *                         (starters.php), POST /templates/from: a template made from an email that was sent (returned to look over, not saved)
 *  - Person panel         GET /person-info?email=   (CiviCRM + Chabad Mail history for the person you are reading)
 *  - Resend to non-openers POST /resend {id}  → a new Draft with the same email (and attachments) to the people who didn't open
 *  - Best time to send    cbm_best_times() (when real opens happen, by hour and weekday, last 180 days) → Reports + Send later
 *  - This week            GET /thisweek  birthdays, Hebrew birthdays and yahrzeits from CiviCRM for the next 7 days
 *  - Quiet hours          cbm_push_quiet_now(): notifications wait during quiet hours / Shabbat, then arrive together
 *  - Per-address signatures POST /signature with "for" (pref cbm_sigs {email: html})
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	$r = function ( $route, $method, $cb ) { register_rest_route( 'cbmail/v1', $route, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => 'cbm_can' ) ); };
	$r( '/templates', 'GET', 'cbm_tpl_r_list' );
	$r( '/templates', 'POST', 'cbm_tpl_r_save' );
	$r( '/templates/from', 'POST', 'cbm_tpl_r_from' );
	$r( '/templates/(?P<id>[a-z0-9]+)/delete', 'POST', 'cbm_tpl_r_delete' );
	$r( '/person-info', 'GET', 'cbm_r_person_info' );
	$r( '/resend', 'POST', 'cbm_r_resend' );
	$r( '/thisweek', 'GET', 'cbm_r_thisweek' );
	$r( '/besttime', 'GET', function () { return cbm_best_times( true ); } );
} );

/* ---------- signatures per From address ---------- */
function cbm_sigs() { $s = cbm_pref( 'cbm_sigs' ); return is_array( $s ) ? $s : array(); }

/* ---------- templates ---------- */
function cbm_tpls() { $t = get_option( 'cbm_templates', array() ); return is_array( $t ) ? $t : array(); }
function cbm_tpl_cats() {
	return array( 'general' => 'General correspondence', 'shabbat' => 'Shabbat invitations', 'yomtov' => 'Yom Tov greetings', 'events' => 'Event invitations', 'donations' => 'Donations', 'thanks' => 'Thank-you emails', 'birthday' => 'Birthdays', 'yahrzeit' => 'Yahrzeits', 'volunteers' => 'Volunteer requests', 'welcome' => 'New community members' );
}
/** Saved templates by name; ones saved before there were categories are General correspondence. */
function cbm_tpl_items( $t ) {
	$c = cbm_tpl_cats();
	$t = array_map( function ( $x ) use ( $c ) { $x['cat'] = isset( $c[ $x['cat'] ?? '' ] ) ? $x['cat'] : 'general'; return $x; }, array_values( $t ) );
	usort( $t, function ( $a, $b ) { return strnatcasecmp( $a['name'], $b['name'] ); } );
	return $t;
}
function cbm_tpl_starters() {
	$out = array();
	foreach ( (array) require __DIR__ . '/starters.php' as $cat => $list ) foreach ( $list as $i => $x )
		$out[] = array( 'id' => 's_' . $cat . $i, 'name' => $x[0], 'cat' => $cat, 'subject' => $x[1], 'html' => '<div>' . implode( '</div><div><br></div><div>', $x[2] ) . '</div>', 'starter' => true );
	return $out;
}
function cbm_tpl_r_list() { return array( 'items' => cbm_tpl_items( cbm_tpls() ), 'cats' => cbm_tpl_cats(), 'starters' => cbm_tpl_starters() ); }
function cbm_tpl_r_save( WP_REST_Request $req ) {
	$name = mb_substr( trim( sanitize_text_field( (string) $req['name'] ) ), 0, 80 );
	if ( '' === $name ) return new WP_Error( 'cbm', 'Give the template a name.', array( 'status' => 400 ) );
	$t  = cbm_tpls();
	$id = preg_replace( '/[^a-z0-9]/', '', (string) $req['id'] );
	if ( ! $id ) foreach ( $t as $k => $x ) if ( strtolower( $x['name'] ) === strtolower( $name ) ) $id = $k; // same name = replace it
	if ( ! $id ) $id = strtolower( wp_generate_password( 10, false ) );
	$html = function_exists( 'cbm_kses' ) ? cbm_kses( (string) $req['html'] ) : wp_kses_post( (string) $req['html'] );
	$html = preg_replace( '#<div class="cbm-sig">.*$#s', '', $html ); // the signature is added by compose, not kept in the template
	$cat = isset( cbm_tpl_cats()[ (string) $req['cat'] ] ) ? (string) $req['cat'] : ( $t[ $id ]['cat'] ?? 'general' );
	$t[ $id ] = array( 'id' => $id, 'name' => $name, 'cat' => $cat, 'subject' => mb_substr( sanitize_text_field( (string) $req['subject'] ), 0, 250 ), 'html' => $html, 'updated' => gmdate( 'c' ) );
	if ( strlen( wp_json_encode( $t ) ) > 3000000 ) return new WP_Error( 'cbm', 'Templates are full (too many pictures). Delete an old one first.', array( 'status' => 400 ) );
	update_option( 'cbm_templates', $t, false );
	return array( 'ok' => true, 'id' => $id, 'items' => cbm_tpl_items( $t ) );
}
function cbm_tpl_r_delete( WP_REST_Request $req ) {
	$t = cbm_tpls(); unset( $t[ (string) $req['id'] ] ); update_option( 'cbm_templates', $t, false );
	return array( 'ok' => true, 'items' => cbm_tpl_items( $t ) );
}
/** A template made from an email that was sent: {batch} (a tracked email, which still has its fields) or {subject, html, to} from a Gmail
 *  conversation. Signature, quoted text, tracking and the person's own name come out. Returned for the person to look over and save. */
function cbm_tpl_r_from( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t(); $people = array(); $b = null;
	if ( (int) $req['batch'] ) $b = $wpdb->get_row( $wpdb->prepare( "SELECT id, subject, body_html FROM {$t['b']} WHERE id = %d", (int) $req['batch'] ), ARRAY_A );
	elseif ( preg_match( '/^[0-9a-f]{6,40}$/i', (string) $req['thread'] ) ) { // sent from Chabad Mail through Gmail: our own copy still has the fields
		$x = $wpdb->get_results( $wpdb->prepare( "SELECT id, subject, body_html FROM {$t['b']} WHERE gmail_thread = %s ORDER BY id DESC LIMIT 5", (string) $req['thread'] ), ARRAY_A );
		$first = mb_substr( trim( cbm_text( cbm_tpl_body( (string) $req['html'] ) ) ), -60 );
		foreach ( (array) $x as $y ) if ( '' !== $first && false !== mb_strpos( cbm_text( $y['body_html'] ), $first ) ) { $b = $y; break; }
	}
	if ( (int) $req['batch'] && ! $b ) return new WP_Error( 'cbm', 'That email was not found.', array( 'status' => 404 ) );
	if ( $b ) $people = (array) $wpdb->get_results( $wpdb->prepare( "SELECT email, name FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' LIMIT 2", (int) $b['id'] ), ARRAY_A );
	else foreach ( array_slice( (array) $req['to'], 0, 2 ) as $p ) if ( is_array( $p ) && is_email( $p['email'] ?? '' ) ) $people[] = array( 'email' => sanitize_email( $p['email'] ), 'name' => sanitize_text_field( $p['name'] ?? '' ) );
	$subject = sanitize_text_field( $b ? $b['subject'] : (string) $req['subject'] );
	$html    = cbm_tpl_body( $b ? $b['body_html'] : (string) $req['html'] );
	$subject = trim( preg_replace( '/^(?:\s*(?:re|fwd?)\s*:|\s*\[Test\])+/i', '', $subject ) );
	$notes   = array();
	$has     = (bool) preg_match( '/\{(?:' . implode( '|', array_merge( CBM_FIELDS_NEW, CBM_FIELDS_OLD ) ) . ')[|}]/', $subject . $html );
	if ( $has ) $notes[] = 'The fields that fill in each person’s name were kept.';
	if ( 1 === count( $people ) ) {
		$p = cbm_persona( $people[0]['email'], $people[0]['name'] );
		if ( ! $has ) { $n = 0; $subject = cbm_tpl_unname( $subject, $p, $n, false ); $html = cbm_tpl_unname( $html, $p, $n, true ); if ( $n ) $notes[] = ( '' !== $p['name'] ? $p['name'] . '’s name' : 'The name' ) . ' was replaced with fields.'; }
		$txt = $subject . ' ' . cbm_text( $html );
		foreach ( array_unique( array_filter( array( $p['first'], $p['last'], $p['preferred'], $p['spouse'], $p['hebrew'], $p['email'] ) ) ) as $w ) if ( mb_strlen( $w ) > 2 && preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $w, '/' ) . '(?![\p{L}\p{N}])/u', $txt ) ) $notes[] = 'It still says “' . $w . '”. Change it if it is about one person.';
	}
	if ( preg_match( '/[$€£₪]\s?\d/u', $html ) ) $notes[] = 'It mentions an amount. Check that it fits everyone.';
	$cat = 'general';
	foreach ( array( 'yahrzeit' => '/yahr?t?zeit|kaddish/i', 'birthday' => '/birthday/i', 'thanks' => '/thank/i', 'volunteers' => '/volunteer|lend a hand/i', 'welcome' => '/welcome/i', 'donations' => '/donat|gift|support|campaign/i', 'yomtov' => '/rosh hashanah|yom kippur|sukk|chanuk|hanuk|purim|pesach|passover|shavu|yom tov|holiday|shanah/i', 'shabbat' => '/shabb|friday night/i', 'events' => '/invit|event|join us|rsvp/i' ) as $k => $re ) if ( preg_match( $re, $subject ) ) { $cat = $k; break; }
	return array( 'name' => mb_substr( $subject, 0, 80 ), 'subject' => $subject, 'html' => $html, 'cat' => $cat, 'notes' => $notes );
}
/** The email itself: no signature, no quoted text, no tracking, unsubscribe links back to {unsubscribe}. */
function cbm_tpl_body( $html ) {
	$html = cbm_kses( cbm_clean_ours( (string) $html ) );
	$html = preg_replace( '#(<a\b[^>]*\bhref\s*=\s*)(["\'])https?://[^"\']+/m/u/[A-Za-z0-9]{20}/?\2#i', '$1$2{unsubscribe}$2', $html );
	$html = preg_replace( '/<[^<>]*$/', '', substr( $html, 0, cbm_quote_pos( $html ) ) ); // the cut can fall inside a tag
	foreach ( array( '#<div class="(?:gmail_attr|cbm-attr)".*$#s', '#<div[^>]*class="[^"]*\b(?:cbm-sig|gmail_signature)\b.*$#s', '#<span[^>]*class="gmail_signature_prefix".*$#s' ) as $re ) $html = preg_replace( $re, '', $html );
	$html = preg_replace( '#(?:<br\s*/?>|<div[^>]*>\s*(?:<br\s*/?>)?\s*(?:</div>|$)|<p[^>]*>\s*(?:<br\s*/?>)?\s*(?:</p>|$)|<(?:div|p|span)[^>]*>\s*$|\s|&nbsp;)+$#i', '', $html );
	return trim( $html );
}
/** One person's name → fields. The full name anywhere; the greeting; other mentions of the first name unless it is also an everyday word. */
function cbm_tpl_unname( $s, $p, &$n, $is_html ) {
	$q = function ( $w ) use ( $is_html ) { return preg_quote( $is_html ? esc_html( $w ) : $w, '/' ); };
	$L = '(?<![\p{L}\p{N}@.])'; $R = '(?![\p{L}\p{N}@])';
	$first = $p['first']; $last = $p['last']; $c = 0;
	$t = '(?:(?:' . CBM_HONORIFIC . ')\.?\s+)';
	if ( '' !== $last ) { $s = preg_replace( '/' . $L . '(Dear|Hi|Hello|Hey|Shalom)\s+' . $t . '(?:' . ( '' !== $first ? $q( $first ) . '\s+' : '(?!)' ) . ')?' . $q( $last ) . $R . '/iu', '{greeting}', $s, -1, $c ); $n += $c; }
	if ( '' !== $first ) {
		$s = preg_replace( '/' . $L . '(Dear|Hi|Hello|Hey|Shalom)\s+rabbi\s+' . $q( $first ) . $R . '/iu', '$1 {first_name}', $s, -1, $c ); $n += $c;
		if ( '' !== $last ) { $s = preg_replace( '/' . $L . $t . '?' . $q( $first ) . '\s+' . $q( $last ) . $R . '/iu', '{full_name}', $s, -1, $c ); $n += $c; }
	}
	foreach ( array_unique( array_filter( array( $first, $p['preferred'] ) ) ) as $w ) {
		$to = $w === $first ? '{first_name}' : '{preferred_name}';
		$s = preg_replace( '/' . $L . '(Dear|Hi|Hello|Hey|Shalom)\s+' . $q( $w ) . $R . '/iu', '$1 ' . $to, $s, -1, $c ); $n += $c;
		if ( mb_strlen( $w ) < 3 || preg_match( '/^(will|mark|may|grace|joy|hope|art|bill|rose|dawn|faith|pat|rich|guy|june|april|august|summer|chase|grant|drew|max|gene|dean|jean|rob|sue|frank|earl|sunny|melody|penny|ruby|pearl|star|sky|simcha|chaim|bracha|mazal|tova|shalom|torah)$/i', $w ) ) continue;
		$s = preg_replace( '/' . $L . $q( $w ) . $R . '(?![^<>]*>)/u', $to, $s, -1, $c ); $n += $c;
	}
	return $s;
}

/* ---------- person panel ---------- */
/** Does this CiviCRM have the custom field "Group.Field"? (Hebrew name/birthday fields exist only on some sites.) Cached a day. */
function cbm_civi_field( $f ) {
	static $have = null;
	if ( null === $have ) {
		$have = get_transient( 'cbm_civi_fields' );
		if ( ! is_array( $have ) ) {
			$have = array();
			try { foreach ( \Civi\Api4\CustomField::get( false )->addSelect( 'name', 'custom_group_id.name' )->setLimit( 2000 )->execute() as $x ) $have[] = $x['custom_group_id.name'] . '.' . $x['name']; } catch ( Throwable $e ) {}
			set_transient( 'cbm_civi_fields', $have, DAY_IN_SECONDS );
		}
	}
	return in_array( $f, $have, true );
}
function cbm_r_person_info( WP_REST_Request $req ) {
	global $wpdb;
	$email = strtolower( sanitize_email( (string) $req['email'] ) );
	if ( ! is_email( $email ) ) return new WP_Error( 'cbm', 'No address.', array( 'status' => 400 ) );
	$out = array( 'email' => $email, 'name' => '', 'civi' => null, 'list' => null );
	$d   = function ( $v ) { return html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ); };

	// Chabad Mail history with this person
	$t = cbm_t();
	$h = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(m.opens + m.popens > 0) opened, SUM(m.clicks > 0) clicked, MAX(m.last_open) last_open, MAX(b.created_at) last_sent
		FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.email = %s AND m.kind <> 'all' AND m.status = 'sent' AND " . cbm_not_test_sql( 'b' ), $email ), ARRAY_A );
	$recent = $wpdb->get_results( $wpdb->prepare( "SELECT b.id, b.subject, b.created_at, b.track_open, EXISTS (SELECT 1 FROM {$t['m']} g WHERE g.batch_id = b.id AND g.kind = 'all') shared, m.status, m.error, m.delivery, m.first_reply, m.opens, m.popens, m.prefetch, m.uopens, m.uclicks, m.clicks FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id
		WHERE m.email = %s AND " . cbm_not_test_sql( 'b' ) . " ORDER BY b.id DESC LIMIT 4", $email ), ARRAY_A );
	$out['mail'] = array( 'n' => (int) $h['n'], 'opened' => (int) $h['opened'], 'clicked' => (int) $h['clicked'], 'last_open' => $h['last_open'] ? $h['last_open'] . 'Z' : null,
		'recent' => array_map( function ( $r ) { return array( 'id' => (int) $r['id'], 'subject' => $r['subject'], 'date' => $r['created_at'] . 'Z', 'opened' => (int) $r['opens'] + (int) $r['popens'] > 0, 'clicked' => (int) $r['clicks'] > 0, 'st' => cbm_msg_state( $r, (bool) (int) $r['track_open'] ) ); }, $recent ) );
	$out['unsub'] = $wpdb->get_col( $wpdb->prepare( "SELECT list FROM {$wpdb->prefix}cbm_unsub WHERE email = %s", $email ) );

	$lp = function_exists( 'cbm_list_person' ) ? cbm_list_person( $email ) : null;
	if ( $lp ) { $out['list'] = array( 'name' => (string) ( $lp['name'] ?? '' ), 'org' => (string) ( $lp['org'] ?? '' ), 'label' => (string) ( $lp['label'] ?? '' ) ); $out['name'] = (string) ( $lp['name'] ?? '' ); }
	if ( ! cbm_civi() ) { // 2.4.0: Chabad Mail's own Contacts, in the same shape the panel reads
		if ( ! ( $lp && empty( $lp['soft'] ) ) && ( $bp = cbm_book_person( $email ) ) ) { $out['civi'] = $bp; $out['name'] = $bp['name']; $out['list'] = null; }
		return $out;
	}
	if ( $lp && empty( $lp['soft'] ) ) return $out; // kept lists never look in CiviCRM

	try {
		$e = \Civi\Api4\Email::get( false )->addSelect( 'contact_id' )->addWhere( 'email', '=', $email )->addWhere( 'contact_id.is_deleted', '=', false )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		if ( ! $e ) return $out;
		$cid = (int) $e['contact_id'];
		$sel = array( 'display_name', 'first_name', 'last_name', 'job_title', 'contact_type', 'organization_name', 'birth_date', 'is_opt_out', 'do_not_email', 'employer_id.display_name' );
		foreach ( array( 'Religious.Hebrew_Name', 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', 'Hebrew_Birth_Dates.Hebrew_Date_of_Birth' ) as $f ) if ( cbm_civi_field( $f ) ) $sel[] = $f;
		$c   = \Civi\Api4\Contact::get( false )->setSelect( $sel )
			->addWhere( 'id', '=', $cid )->execute()->first();
		$civi = array( 'id' => $cid, 'url' => admin_url( 'admin.php?page=CiviCRM&q=civicrm/contact/view&reset=1&cid=' . $cid ), 'name' => $d( $c['display_name'] ), 'title' => $d( $c['job_title'] ),
			'employer' => $d( $c['employer_id.display_name'] ?? '' ), 'hebrew' => $d( $c['Religious.Hebrew_Name'] ?? '' ), 'birth' => $c['birth_date'] ? substr( $c['birth_date'], 0, 10 ) : '',
			'hbirth' => $d( $c['Hebrew_Birth_Dates.Hebrew_Date_of_Birth'] ?? '' ), 'no_email' => ! empty( $c['do_not_email'] ) || ! empty( $c['is_opt_out'] ) );
		$p = \Civi\Api4\Phone::get( false )->addSelect( 'phone' )->addWhere( 'contact_id', '=', $cid )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		$civi['phone'] = $p ? $p['phone'] : '';
		$a = \Civi\Api4\Address::get( false )->addSelect( 'street_address', 'city', 'state_province_id:abbr' )->addWhere( 'contact_id', '=', $cid )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		$civi['address'] = $a ? trim( implode( ', ', array_filter( array( $a['street_address'], $a['city'], $a['state_province_id:abbr'] ) ) ) ) : '';
		// giving
		$g = \Civi\Api4\Contribution::get( false )->addSelect( 'total_amount', 'receive_date' )->addWhere( 'contact_id', '=', $cid )->addWhere( 'contribution_status_id:name', '=', 'Completed' )->addWhere( 'is_test', '=', false )
			->addOrderBy( 'receive_date', 'DESC' )->setLimit( 500 )->execute()->getArrayCopy();
		$civi['gifts'] = array( 'n' => count( $g ), 'total' => round( array_sum( array_column( $g, 'total_amount' ) ), 2 ),
			'last' => $g ? array( 'amount' => (float) $g[0]['total_amount'], 'date' => substr( $g[0]['receive_date'], 0, 10 ) ) : null,
			'year' => round( array_sum( array_map( function ( $x ) { return substr( $x['receive_date'], 0, 4 ) === gmdate( 'Y' ) ? $x['total_amount'] : 0; }, $g ) ), 2 ) );
		// events
		$ev = \Civi\Api4\Participant::get( false )->addSelect( 'event_id.title', 'event_id.start_date', 'status_id:label' )->addWhere( 'contact_id', '=', $cid )->addOrderBy( 'event_id.start_date', 'DESC' )->setLimit( 3 )->execute();
		$civi['events'] = array();
		foreach ( $ev as $x ) $civi['events'][] = array( 'title' => $d( $x['event_id.title'] ), 'date' => substr( (string) $x['event_id.start_date'], 0, 10 ), 'status' => $x['status_id:label'] );
		// website RSVPs and other recent activity
		$act = \Civi\Api4\Activity::get( false )->addSelect( 'subject', 'activity_date_time', 'activity_type_id:label' )->addJoin( 'ActivityContact AS ac', 'INNER', array( 'ac.activity_id', '=', 'id' ) )
			->addWhere( 'ac.contact_id', '=', $cid )->addWhere( 'activity_type_id:name', 'IN', array( 'Website RSVP', 'Meeting', 'Phone Call' ) )->addWhere( 'is_deleted', '=', false )
			->addOrderBy( 'activity_date_time', 'DESC' )->setLimit( 3 )->execute();
		$civi['acts'] = array();
		foreach ( $act as $x ) $civi['acts'][] = array( 'type' => $x['activity_type_id:label'], 'subject' => $d( $x['subject'] ), 'date' => substr( (string) $x['activity_date_time'], 0, 10 ) );
		// tags + groups
		$civi['tags'] = array_values( array_unique( array_map( $d, \Civi\Api4\EntityTag::get( false )->addSelect( 'tag_id.label' )->addWhere( 'entity_table', '=', 'civicrm_contact' )->addWhere( 'entity_id', '=', $cid )->execute()->column( 'tag_id.label' ) ) ) );
		$civi['groups'] = array_values( array_map( $d, \Civi\Api4\GroupContact::get( false )->addSelect( 'group_id.title' )->addWhere( 'contact_id', '=', $cid )->addWhere( 'status', '=', 'Added' )->setLimit( 8 )->execute()->column( 'group_id.title' ) ) );
		$out['civi'] = $civi;
		$out['name'] = $civi['name'];
	} catch ( Throwable $e ) { $out['error'] = 'CiviCRM: ' . $e->getMessage(); }
	return $out;
}

/* ---------- resend to the people who didn't open ---------- */
function cbm_r_resend( WP_REST_Request $req ) {
	global $wpdb;
	$t = cbm_t();
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['b']} WHERE id = %d", (int) $req['id'] ), ARRAY_A );
	if ( ! $b ) return new WP_Error( 'cbm', 'That email was not found.', array( 'status' => 404 ) );
	if ( isset( $b['track_open'] ) && ( ! (int) $b['track_open'] || 'test' === $b['mailtype'] ) ) return $req['dry'] ? array( 'n' => 0 ) : new WP_Error( 'cbm', 'Opens were not tracked for this email, so there is no way to know who has not opened it.', array( 'status' => 400 ) );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT email, name, kind FROM {$t['m']} WHERE batch_id = %d AND kind <> 'all' AND opens = 0 AND uopens = 0 AND clicks = 0 AND first_reply IS NULL AND status = 'sent'
		AND (delivery IS NULL OR delivery NOT IN ('bounced','rejected','spam'))", (int) $b['id'] ), ARRAY_A );
	$list = cbm_unsub_list_safe( $b['from_header'] );
	$to = array();
	foreach ( $rows as $r ) {
		if ( $list && $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}cbm_unsub WHERE email = %s AND list = %s LIMIT 1", $r['email'], $list ) ) ) continue;
		$to[] = array( 'email' => $r['email'], 'name' => (string) $r['name'] );
	}
	$regulars = 'regulars' === (string) $req['mode'];
	if ( $regulars && function_exists( 'cbm_eng_all' ) ) {
		$ea = cbm_eng_all();
		$to = array_values( array_filter( $to, function ( $x ) use ( $ea ) { $p = $ea[ strtolower( $x['email'] ) ] ?? null; if ( ! $p ) return false; $prior = $p['got'] - 1; return $prior >= 2 && $p['op'] / $prior >= 0.5; } ) );
	}
	if ( $req['dry'] ) return array( 'n' => count( $to ) );
	if ( ! $to ) return new WP_Error( 'cbm', $regulars ? 'None of the people who missed it usually open your emails.' : 'Everyone on this email has opened it (or can’t get it).', array( 'status' => 400 ) );
	// attachments: the sent email's files, copied into the new draft's list (the files themselves are shared, never deleted by the draft)
	$atts = array();
	foreach ( (array) json_decode( $b['attachments'], true ) as $i => $a ) {
		if ( empty( $a['path'] ) || ! is_file( $a['path'] ) ) return new WP_Error( 'cbm', 'The attachment “' . ( $a['name'] ?? 'file' ) . '” of this email is gone, so it can’t be resent as it was.', array( 'status' => 400 ) );
		$a['id'] = isset( $a['id'] ) ? $a['id'] : 'r' . $b['id'] . '_' . $i;
		$atts[] = $a;
	}
	$payload = array( 'from' => $b['from_header'], 'to' => wp_json_encode( $to ), 'cc' => '[]', 'bcc' => '[]', 'subject' => (string) $b['subject'], 'html' => (string) $b['body_html'], 'reply' => '', 'separate' => '1', 'opts' => (string) ( $b['opts'] ?? '' ) );
	$now = current_time( 'mysql', true );
	$wpdb->insert( cbm_draft_table(), array( 'user_id' => get_current_user_id(), 'payload' => wp_json_encode( $payload ), 'atts' => wp_json_encode( $atts ), 'created_at' => $now, 'updated_at' => $now ) );
	return array( 'ok' => true, 'draft' => (int) $wpdb->insert_id, 'n' => count( $to ), 'drafts' => cbm_draft_count() );
}
/** the unsubscribe list (sending domain) for a From header, '' if unknown */
function cbm_unsub_list_safe( $from ) {
	if ( function_exists( 'cbm_unsub_list' ) ) { try { return (string) cbm_unsub_list( $from ); } catch ( Throwable $e ) {} }
	$e = cbm_email_of( $from );
	return (string) substr( strrchr( $e, '@' ), 1 );
}

/* ---------- follow-up reminders: followups.php ---------- */
/** Reminders never come back on Shabbat (or on Yom Tov, with the automatic times): the first moment after it, not before 9 AM. */
function cbm_after_shabbat( $ts ) {
	$tz = wp_timezone();
	for ( $i = 0; $i < 10 && ( $u = cbm_hold_until( 'followup', $ts ) ); $i++ ) {
		$dt = ( new DateTime( '@' . $u ) )->setTimezone( $tz );
		if ( (int) $dt->format( 'G' ) >= 18 ) $dt->modify( '+1 day' )->setTime( 9, 0 ); elseif ( (int) $dt->format( 'G' ) < 9 ) $dt->setTime( 9, 0 );
		$ts = $dt->getTimestamp();
	}
	return $ts;
}

/* ---------- best time to send ---------- */
function cbm_best_times( $fresh = false ) {
	$c = get_transient( 'cbm_besttime' );
	if ( $c && ! $fresh ) return $c;
	global $wpdb;
	$t   = cbm_t();
	$off = (int) round( (float) get_option( 'gmt_offset' ) * 3600 );
	// first real open of each copy, in site time, last 180 days
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DAYOFWEEK(x.f + INTERVAL %d SECOND) - 1 w, HOUR(x.f + INTERVAL %d SECOND) h, COUNT(*) c
		FROM (SELECT MIN(e.created_at) f FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id AND " . cbm_not_test_sql( 'b' ) . " WHERE e.type = 'open' AND e.verdict = 'human' AND e.created_at > UTC_TIMESTAMP() - INTERVAL 180 DAY GROUP BY e.msg_id) x
		GROUP BY w, h", $off, $off ), ARRAY_A );
	$hours = array_fill( 0, 24, 0 ); $days = array_fill( 0, 7, 0 ); $n = 0; $grid = array();
	foreach ( $rows as $r ) { $hours[ (int) $r['h'] ] += (int) $r['c']; $days[ (int) $r['w'] ] += (int) $r['c']; $n += (int) $r['c']; $grid[] = array( (int) $r['w'], (int) $r['h'], (int) $r['c'] ); }
	// best hour to SEND = the hour (6 AM–9 PM) with the most first opens in it and the next hour (people open soon after an email arrives)
	$best = -1; $bv = -1;
	for ( $h = 6; $h <= 21; $h++ ) { $v = $hours[ $h ] + $hours[ $h + 1 ] * 0.6; if ( $v > $bv ) { $bv = $v; $best = $h; } }
	$out = array( 'n' => $n, 'hours' => $hours, 'days' => $days, 'grid' => $grid, 'best_hour' => $n >= 15 ? $best : null );
	set_transient( 'cbm_besttime', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}

/* ---------- this week: birthdays, Hebrew birthdays, yahrzeits ---------- */
function cbm_r_thisweek() {
	if ( ! cbm_civi() ) return cbm_book_thisweek(); // 2.4.0: birthdays from Contacts
	$tz = wp_timezone(); $today = new DateTime( 'today', $tz ); $end = ( clone $today )->modify( '+7 days' );
	$d  = function ( $v ) { return html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ); };
	$items = array();
	$email = function ( $cid ) {
		$e = \Civi\Api4\Email::get( false )->addSelect( 'email' )->addWhere( 'contact_id', '=', $cid )->addWhere( 'on_hold', '=', 0 )->addOrderBy( 'is_primary', 'DESC' )->setLimit( 1 )->execute()->first();
		return $e ? $e['email'] : '';
	};
	try {
		// English birthdays (month/day in the next 7 days)
		$all = \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'first_name', 'job_title', 'birth_date' )->addWhere( 'birth_date', 'IS NOT NULL' )->addWhere( 'is_deleted', '=', false )->addWhere( 'is_deceased', '=', false )->setLimit( 5000 )->execute();
		foreach ( $all as $c ) {
			$b = new DateTime( $c['birth_date'], $tz );
			$next = new DateTime( $today->format( 'Y' ) . '-' . $b->format( 'm-d' ), $tz );
			if ( $next < $today ) $next->modify( '+1 year' );
			if ( $next > $end ) continue;
			$age = (int) $next->format( 'Y' ) - (int) $b->format( 'Y' );
			$items[] = array( 'kind' => 'birthday', 'date' => $next->format( 'Y-m-d' ), 'cid' => (int) $c['id'], 'name' => $d( $c['display_name'] ), 'first' => $d( $c['first_name'] ), 'title' => $d( $c['job_title'] ),
				'email' => $email( (int) $c['id'] ), 'note' => $age > 0 && $age < 120 ? 'turns ' . $age : '' );
		}
		try { // Hebrew birthdays: only on CiviCRM sites with the Hebrew_Birth_Dates custom fields
		// Hebrew birthdays (CiviCRM's Hebrew calendar helper keeps "Next Hebrew Birthday")
		$hb = \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'first_name', 'job_title', 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', 'Hebrew_Birth_Dates.Hebrew_Date_of_Birth' )
			->addWhere( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', '>=', $today->format( 'Y-m-d' ) )->addWhere( 'Hebrew_Birth_Dates.Next_Hebrew_Birthday', '<=', $end->format( 'Y-m-d' ) )
			->addWhere( 'is_deleted', '=', false )->addWhere( 'is_deceased', '=', false )->setLimit( 500 )->execute();
		foreach ( $hb as $c ) $items[] = array( 'kind' => 'hbirthday', 'date' => substr( $c['Hebrew_Birth_Dates.Next_Hebrew_Birthday'], 0, 10 ), 'cid' => (int) $c['id'], 'name' => $d( $c['display_name'] ), 'first' => $d( $c['first_name'] ),
			'title' => $d( $c['job_title'] ), 'email' => $email( (int) $c['id'] ), 'note' => $d( $c['Hebrew_Birth_Dates.Hebrew_Date_of_Birth'] ) );
		} catch ( Throwable $e ) {}
		try { // yahrzeits: only with the Yahrzeit_Dates fields and the Yahrzeit_observed_by relationship
		// yahrzeits: the person who passed away (contact A of "Yahrzeit observed by") and the family who observe it (contact B)
		$yz = \Civi\Api4\Contact::get( false )->addSelect( 'id', 'display_name', 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit', 'Yahrzeit_Dates.Next_English_Yahrzeit', 'Yahrzeit_Dates.Hebrew_Date_of_Death' )
			->addClause( 'OR', array( 'AND', array( array( 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit', '>=', $today->format( 'Y-m-d' ) ), array( 'Yahrzeit_Dates.Next_Hebrew_Yahrzeit', '<=', $end->format( 'Y-m-d' ) ) ) ),
				array( 'AND', array( array( 'Yahrzeit_Dates.Next_English_Yahrzeit', '>=', $today->format( 'Y-m-d' ) ), array( 'Yahrzeit_Dates.Next_English_Yahrzeit', '<=', $end->format( 'Y-m-d' ) ) ) ) )
			->addWhere( 'is_deleted', '=', false )->setLimit( 500 )->execute();
		foreach ( $yz as $c ) {
			$date = $c['Yahrzeit_Dates.Next_Hebrew_Yahrzeit'] ? $c['Yahrzeit_Dates.Next_Hebrew_Yahrzeit'] : $c['Yahrzeit_Dates.Next_English_Yahrzeit'];
			$rel = \Civi\Api4\Relationship::get( false )->addSelect( 'contact_id_b', 'contact_id_b.display_name', 'contact_id_b.first_name', 'contact_id_b.job_title' )
				->addWhere( 'contact_id_a', '=', (int) $c['id'] )->addWhere( 'relationship_type_id:name', '=', 'Yahrzeit_observed_by' )->addWhere( 'is_active', '=', true )->execute();
			$fam = array();
			foreach ( $rel as $r ) $fam[] = array( 'cid' => (int) $r['contact_id_b'], 'name' => $d( $r['contact_id_b.display_name'] ), 'first' => $d( $r['contact_id_b.first_name'] ), 'title' => $d( $r['contact_id_b.job_title'] ), 'email' => $email( (int) $r['contact_id_b'] ) );
			$items[] = array( 'kind' => 'yahrzeit', 'date' => substr( $date, 0, 10 ), 'cid' => (int) $c['id'], 'name' => $d( $c['display_name'] ), 'note' => $d( $c['Yahrzeit_Dates.Hebrew_Date_of_Death'] ), 'family' => $fam );
		}
		} catch ( Throwable $e ) {}
	} catch ( Throwable $e ) { return array( 'items' => $items, 'error' => $e->getMessage() ); }
	usort( $items, function ( $a, $b ) { return strcmp( $a['date'], $b['date'] ); } );
	$stats = get_transient( 'cbm_tw_stats' );
	if ( ! $stats ) {
		try {
			$stats = array( 'dob' => \Civi\Api4\Contact::get( false )->selectRowCount()->addWhere( 'birth_date', 'IS NOT NULL' )->addWhere( 'is_deleted', '=', false )->execute()->count(),
				'yz' => \Civi\Api4\Relationship::get( false )->selectRowCount()->addWhere( 'relationship_type_id:name', '=', 'Yahrzeit_observed_by' )->execute()->count() );
			set_transient( 'cbm_tw_stats', $stats, HOUR_IN_SECONDS );
		} catch ( Throwable $e ) { $stats = array(); }
	}
	return array( 'items' => $items, 'stats' => $stats, 'civi_new' => admin_url( 'admin.php?page=CiviCRM&q=civicrm/contact/search&reset=1' ) );
}
function cbm_thisweek_count() {
	$c = get_transient( 'cbm_tw_count' );
	if ( false !== $c ) return (int) $c;
	$r = cbm_r_thisweek(); $c = count( $r['items'] );
	set_transient( 'cbm_tw_count', $c, 3 * HOUR_IN_SECONDS );
	return $c;
}

/* ---------- quiet hours for notifications ---------- */
/** Settings → Notifications quiet hours (option cbm_quiet {on, from 'HH:MM', to 'HH:MM', shabbat}). */
function cbm_quiet() { $q = get_option( 'cbm_quiet', array() ); return array_merge( array( 'on' => 0, 'from' => '22:00', 'to' => '07:00', 'shabbat' => 1 ), is_array( $q ) ? $q : array() ); }
function cbm_push_quiet_now( $ts = null ) { return cbm_hold_until( 'notify', $ts ? $ts : time() ) > 0; } // + the automatic Shabbat and Yom Tov times (jcal.php)
/** after quiet hours: wake every device that has notifications waiting (5-minute job) */
add_action( 'cbm_sched_tick', function () {
	if ( ! get_option( 'cbm_push_held' ) || ( function_exists( 'cbm_nt_held' ) ? cbm_nt_held() : cbm_push_quiet_now() ) || ! function_exists( 'cbm_push_wake' ) ) return;
	global $wpdb;
	delete_option( 'cbm_push_held' );
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT sub_id FROM ' . cbm_push_table() . ' WHERE created_at > %s', gmdate( 'Y-m-d H:i:s', time() - 4 * DAY_IN_SECONDS ) ) );
	foreach ( $ids as $id ) cbm_push_wake( $id );
}, 40 );
