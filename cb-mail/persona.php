<?php
/**
 * Personalization beyond the first name.
 *   cbm_persona( $email, $name )   everything we can fill in for one person; cbm_personas( $people ) the same for a whole list
 *   Fields: {greeting} {preferred_name} {hebrew_name} {spouse_name} {family_name} {organization} {birthday} {donation_date} {donation_amount}
 *           (and the older {first_name} {last_name} {full_name} {title}). {spouse_name|your family} = the words to use when it is empty.
 *   From CiviCRM (nickname, spouse and household relationships, contributions) or from our own Contacts. What is typed in Chabad Mail for
 *   someone who is not in our own Contacts (CiviCRM people, kept lists) is in the table {prefix}cbm_persona and wins over CiviCRM.
 *   cbm_check_fill()               what would look wrong, per person, before sending
 * GET /persona?email=&name=   POST /fill-check
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const CBM_FIELDS_NEW     = array( 'greeting', 'preferred_name', 'hebrew_name', 'spouse_name', 'family_name', 'organization', 'birthday', 'donation_date', 'donation_amount' );
const CBM_FIELDS_OLD     = array( 'first_name', 'last_name', 'full_name', 'title' );
const CBM_FIELDS_PRIVATE = array( 'hebrew_name', 'spouse_name', 'birthday', 'donation_date', 'donation_amount' ); // never in an email several people share
const CBM_PERSONA_EDIT   = array( 'preferred', 'hebrew', 'spouse', 'family', 'greeting' );
const CBM_BLANKS         = array( 'date', 'time', 'place', 'address', 'phone number', 'event name', 'holiday', 'day', 'amount', 'program', 'name of the person', 'their relative', 'details', 'reply date', 'link', 'topic', 'task' ); // [blanks] in the starter templates
const CBM_HONORIFIC      = 'rabbi|rebbetzin|cantor|chazz?an|dr|doctor|prof|professor|judge|justice|mayor|senator|governor|congressman|congresswoman|representative|rep|assembly ?(?:man|woman|member)|council ?(?:man|woman|member)|legislator|commissioner|sheriff|captain|colonel|ambassador|county executive|chancellor|hon|honorable|reverend|rev|mr|mrs|ms|miss|mx';

function cbm_persona_t() { global $wpdb; return $wpdb->prefix . 'cbm_persona'; }
add_action( 'cbm_install', function () {
	global $wpdb;
	dbDelta( 'CREATE TABLE ' . cbm_persona_t() . " (
  email varchar(190) NOT NULL,
  preferred varchar(100) NOT NULL DEFAULT '',
  hebrew varchar(190) NOT NULL DEFAULT '',
  spouse varchar(100) NOT NULL DEFAULT '',
  family varchar(190) NOT NULL DEFAULT '',
  greeting varchar(190) NOT NULL DEFAULT '',
  updated datetime NOT NULL,
  PRIMARY KEY  (email)
) " . $wpdb->get_charset_collate() . ';' );
} );

add_action( 'rest_api_init', function () {
	$r = function ( $route, $method, $cb ) { register_rest_route( 'cbmail/v1', $route, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => 'cbm_can' ) ); };
	$r( '/persona', 'GET', 'cbm_r_persona' );
	$r( '/fill-check', 'POST', 'cbm_r_fill_check' );
} );

/* ---------- who a person is ---------- */
function cbm_honorific( $t ) { return (bool) preg_match( '/^(?:deputy |state |county |city )?(?:' . CBM_HONORIFIC . ')\.?$/i', trim( (string) $t ) ); }
/** One person. first/last/title/name are exactly what a send would use (nobody is created by asking). */
function cbm_persona( $email, $name = '' ) {
	$k = strtolower( trim( (string) $email ) );
	return cbm_personas( array( array( 'email' => $k, 'name' => $name ) ) )[ $k ] ?? cbm_persona_blank( $k, $name );
}
function cbm_persona_blank( $email, $name = '' ) {
	return array( 'email' => $email, 'cid' => 0, 'first' => '', 'last' => '', 'name' => trim( (string) $name ), 'title' => '', 'preferred' => '', 'hebrew' => '', 'spouse' => '', 'family' => '', 'org' => '',
		'birth' => '', 'birthday' => '', 'donation_date' => '', 'donation_amount' => '', 'currency' => '', 'greeting' => '', 'known' => false, 'status' => '', 'kind' => 'person' );
}
function cbm_persona_forget( $email = null ) {
	if ( null === $email ) { $GLOBALS['cbm_pcache'] = array(); return; }
	foreach ( array_keys( (array) ( $GLOBALS['cbm_pcache'] ?? array() ) ) as $k ) if ( 0 === strpos( $k, strtolower( $email ) . '|' ) ) unset( $GLOBALS['cbm_pcache'][ $k ] );
}
/** Many people at once with a handful of queries. $people: [ [email, name], … ] → [ lowercase email => fields ]. Remembered for this request. */
function cbm_personas( array $people ) {
	$c    = &$GLOBALS['cbm_pcache'];
	$c    = (array) $c;
	$out  = array(); $need = array();
	foreach ( $people as $p ) {
		$e = strtolower( trim( (string) ( $p['email'] ?? '' ) ) ); $n = trim( (string) ( $p['name'] ?? '' ) );
		if ( '' === $e || ! is_email( $e ) ) continue;
		$key = $e . '|' . strtolower( $n );
		if ( isset( $c[ $key ] ) ) $out[ $e ] = $c[ $key ]; elseif ( ! isset( $out[ $e ] ) ) { $need[ $e ] = $n; $out[ $e ] = null; }
	}
	foreach ( array_chunk( $need, 300, true ) as $chunk ) {
		foreach ( cbm_personas_load( $chunk ) as $e => $p ) { $out[ $e ] = $p; $c[ $e . '|' . strtolower( $chunk[ $e ] ) ] = $p; if ( '' === $chunk[ $e ] ) $c[ $e . '|' . strtolower( (string) $p['name'] ) ] = $p; } // the send asks again with the full name
	}
	return array_filter( $out );
}
function cbm_personas_load( $need ) { // email => typed name
	global $wpdb;
	$out = array(); $ask = array();
	foreach ( $need as $e => $typed ) {
		$p  = cbm_persona_blank( $e, $typed );
		$lp = function_exists( 'cbm_list_person' ) ? cbm_list_person( $e ) : null;
		if ( $lp && empty( $lp['soft'] ) ) $p = array_merge( $p, cbm_persona_from_list( $lp, $typed ), array( 'kept' => true ) ); else $ask[] = $e;
		$out[ $e ] = $p;
	}
	if ( $ask ) {
		if ( cbm_civi() ) { try { cbm_personas_civi( $out, $ask, $need ); } catch ( Throwable $x ) {} } else cbm_personas_own( $out, $ask, $need );
	}
	foreach ( $ask as $e ) if ( ! $out[ $e ]['known'] ) { // not saved anywhere: the name typed in To
		$lp = function_exists( 'cbm_list_person' ) ? cbm_list_person( $e ) : null;
		if ( $lp ) { $out[ $e ] = array_merge( $out[ $e ], cbm_persona_from_list( $lp, $need[ $e ] ) ); continue; }
		if ( cbm_civi() ) {
			$n = $need[ $e ]; $t = preg_match( '/^(rabbi|rebbetzin)\s+/i', $n, $m ) ? ucfirst( strtolower( $m[1] ) ) : '';
			$w = preg_split( '/\s+/', trim( $t ? substr( $n, strlen( $m[0] ) ) : $n ), 2 );
			$out[ $e ] = array_merge( $out[ $e ], array( 'first' => (string) ( $w[0] ?? '' ), 'last' => (string) ( $w[1] ?? '' ), 'title' => $t ) );
		} else list( $out[ $e ]['first'], $out[ $e ]['last'], $out[ $e ]['title'] ) = cbm_split_name( $need[ $e ] );
	}
	// typed in Chabad Mail for people who are not in our own Contacts
	$em = array_keys( $need ); $ph = implode( ',', array_fill( 0, count( $em ), '%s' ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . cbm_persona_t() . " WHERE email IN ($ph)", $em ), ARRAY_A ) as $r ) {
		$e = strtolower( $r['email'] ); if ( ! isset( $out[ $e ] ) || ( ! cbm_civi() && empty( $out[ $e ]['kept'] ) ) ) continue;
		foreach ( CBM_PERSONA_EDIT as $k ) { if ( '' === (string) $r[ $k ] ) continue; $out[ $e ][ 'src_' . $k ] = $out[ $e ][ $k ]; $out[ $e ][ $k ] = $r[ $k ]; }
	}
	cbm_personas_gifts( $out, $em );
	foreach ( $out as $e => $p ) $out[ $e ]['birthday'] = cbm_next_birthday( $p['birth'] );
	return $out;
}
function cbm_persona_from_list( $lp, $typed ) {
	return array( 'first' => (string) ( $lp['first'] ?? '' ), 'last' => (string) ( $lp['last'] ?? '' ), 'title' => (string) ( $lp['title'] ?? '' ), 'org' => (string) ( $lp['org'] ?? '' ), 'known' => true, 'kind' => 'org' === ( $lp['kind'] ?? '' ) ? 'org' : 'person',
		'name' => '' !== trim( (string) $typed ) ? trim( $typed ) : ( '' !== (string) ( $lp['name'] ?? '' ) ? $lp['name'] : (string) ( $lp['org'] ?? '' ) ) );
}
function cbm_personas_own( &$out, $ask, $need ) {
	global $wpdb;
	$ph = implode( ',', array_fill( 0, count( $ask ), '%s' ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . cbm_book_t() . " WHERE email IN ($ph)", $ask ), ARRAY_A ) as $r ) {
		$e = strtolower( $r['email'] ); if ( ! isset( $out[ $e ] ) ) continue;
		if ( '' === cbm_book_name( $r ) && '' !== $need[ $e ] ) list( $r['first'], $r['last'], $r['title'] ) = array_map( function ( $new, $old ) { return '' !== (string) $old ? $old : $new; }, cbm_split_name( $need[ $e ] ), array( $r['first'], $r['last'], $r['title'] ) ); // sending fills an empty contact with the typed name
		$out[ $e ] = array_merge( $out[ $e ], array( 'known' => true, 'cid' => (int) $r['id'], 'first' => $r['first'], 'last' => $r['last'], 'title' => $r['title'], 'org' => $r['org'], 'name' => '' !== $need[ $e ] ? $need[ $e ] : cbm_book_name( $r ), 'status' => $r['status'],
			'birth' => (string) $r['birth'], 'hebrew' => $r['hebrew'], 'preferred' => (string) ( $r['preferred'] ?? '' ), 'spouse' => (string) ( $r['spouse'] ?? '' ), 'family' => (string) ( $r['family'] ?? '' ), 'greeting' => (string) ( $r['greeting'] ?? '' ),
			'donation_date' => (string) ( $r['gift_date'] ?? '' ), 'donation_amount' => null === ( $r['gift_amount'] ?? null ) ? '' : (float) $r['gift_amount'] ) );
	}
}
function cbm_personas_civi( &$out, $ask, $need ) {
	$d    = function ( $v ) { return trim( html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ) ); };
	$bare = function ( $n ) { return strtolower( trim( preg_replace( '/^(rabbi|rebbetzin|dr\.?|mr\.?|mrs\.?|ms\.?)\s+/i', '', trim( (string) $n ) ) ) ); };
	$ids  = array(); $hold = array();
	foreach ( \Civi\Api4\Email::get( false )->addSelect( 'email', 'contact_id', 'contact_id.first_name', 'contact_id.last_name', 'on_hold' )->addWhere( 'email', 'IN', $ask )->addWhere( 'contact_id.is_deleted', '=', false )
		->addOrderBy( 'is_primary', 'DESC' )->execute() as $x ) { // a shared address: the contact whose name is on the chip, as when sending
		$e = strtolower( $x['email'] ); if ( ! isset( $out[ $e ] ) ) continue;
		$hit = '' !== $bare( $need[ $e ] ) && strtolower( trim( $d( $x['contact_id.first_name'] ) . ' ' . $d( $x['contact_id.last_name'] ) ) ) === $bare( $need[ $e ] );
		if ( ! isset( $ids[ $e ] ) || ( $hit && ! $ids[ $e ][1] ) ) { $ids[ $e ] = array( (int) $x['contact_id'], $hit ); $hold[ $e ] = ! empty( $x['on_hold'] ); }
	}
	if ( ! $ids ) return;
	$cids = array_values( array_unique( array_column( $ids, 0 ) ) );
	$sel  = array( 'id', 'first_name', 'last_name', 'nick_name', 'display_name', 'job_title', 'prefix_id:label', 'birth_date', 'contact_type', 'organization_name', 'employer_id.display_name', 'email_greeting_custom', 'email_greeting_display', 'is_opt_out', 'do_not_email' );
	if ( function_exists( 'cbm_civi_field' ) && cbm_civi_field( 'Religious.Hebrew_Name' ) ) $sel[] = 'Religious.Hebrew_Name';
	$c = array();
	foreach ( \Civi\Api4\Contact::get( false )->setSelect( $sel )->addWhere( 'id', 'IN', $cids )->execute() as $x ) $c[ (int) $x['id'] ] = $x;
	$sp = array(); $fam = array(); $gift = array();
	try {
		foreach ( \Civi\Api4\RelationshipCache::get( false )->addSelect( 'near_contact_id', 'near_relation', 'far_contact_id.first_name', 'far_contact_id.nick_name', 'far_contact_id.last_name', 'far_contact_id.household_name' )
			->addWhere( 'near_contact_id', 'IN', $cids )->addWhere( 'is_active', '=', true )->addWhere( 'far_contact_id.is_deleted', '=', false )->addWhere( 'far_contact_id.is_deceased', '=', false )
			->addWhere( 'near_relation', 'IN', array( 'Spouse of', 'Partner of', 'Household Member of', 'Head of Household for' ) )->execute() as $r ) {
			$i = (int) $r['near_contact_id'];
			if ( in_array( $r['near_relation'], array( 'Spouse of', 'Partner of' ), true ) ) { $n = $d( $r['far_contact_id.nick_name'] ) ?: $d( $r['far_contact_id.first_name'] ); if ( '' !== $n && empty( $sp[ $i ] ) ) $sp[ $i ] = $n; }
			elseif ( '' !== $d( $r['far_contact_id.household_name'] ) ) $fam[ $i ] = $d( $r['far_contact_id.household_name'] );
		}
	} catch ( Throwable $x ) {}
	try {
		foreach ( \Civi\Api4\Contribution::get( false )->addSelect( 'contact_id', 'total_amount', 'receive_date', 'currency' )->addWhere( 'contact_id', 'IN', $cids )->addWhere( 'contribution_status_id:name', '=', 'Completed' )->addWhere( 'is_test', '=', false )
			->addOrderBy( 'receive_date', 'DESC' )->setLimit( 20000 )->execute() as $g ) if ( ! isset( $gift[ (int) $g['contact_id'] ] ) ) $gift[ (int) $g['contact_id'] ] = $g;
	} catch ( Throwable $x ) {}
	foreach ( $ids as $e => $v ) {
		$i = $v[0]; $x = $c[ $i ] ?? null; if ( ! $x ) continue;
		$title = $d( $x['job_title'] ); $disp = $d( $x['display_name'] ); $isorg = 'Organization' === $x['contact_type'];
		$cust  = '' !== $d( $x['email_greeting_custom'] ?? '' ) ? $d( $x['email_greeting_display'] ?? '' ) : ''; // a greeting somebody wrote for this contact in CiviCRM
		$out[ $e ] = array_merge( $out[ $e ], array( 'known' => true, 'cid' => $i, 'first' => $d( $x['first_name'] ), 'last' => $d( $x['last_name'] ), 'title' => $title, 'prefix' => $d( $x['prefix_id:label'] ?? '' ),
			'name' => '' !== $need[ $e ] ? $need[ $e ] : ( strtolower( $disp ) !== $e ? $disp : '' ), 'preferred' => $d( $x['nick_name'] ?? '' ), 'org' => $isorg ? $d( $x['organization_name'] ?? '' ) : ( $d( $x['employer_id.display_name'] ?? '' ) ?: $d( $x['organization_name'] ?? '' ) ),
			'kind' => $isorg ? 'org' : 'person', 'hebrew' => $d( $x['Religious.Hebrew_Name'] ?? '' ), 'birth' => $x['birth_date'] ? substr( $x['birth_date'], 0, 10 ) : '', 'greeting' => $cust, 'spouse' => $sp[ $i ] ?? '', 'family' => $fam[ $i ] ?? '',
			'donation_date' => isset( $gift[ $i ] ) ? substr( (string) $gift[ $i ]['receive_date'], 0, 10 ) : '', 'donation_amount' => isset( $gift[ $i ] ) ? (float) $gift[ $i ]['total_amount'] : '', 'currency' => (string) ( $gift[ $i ]['currency'] ?? '' ),
			'status' => ! empty( $x['is_opt_out'] ) || ! empty( $x['do_not_email'] ) ? 'optout' : ( $hold[ $e ] ? 'hold' : '' ) ) );
	}
}
/** Latest gift from what this site knows (GiveWP, confirmed donations after an email), when it is newer than the one we have. */
function cbm_personas_gifts( &$out, $emails ) {
	global $wpdb;
	static $give = null;
	$ph  = implode( ',', array_fill( 0, count( $emails ), '%s' ) );
	$put = function ( $e, $date, $amt, $cur ) use ( &$out ) { $e = strtolower( $e ); if ( isset( $out[ $e ] ) && $date > (string) $out[ $e ]['donation_date'] ) { $out[ $e ]['donation_date'] = $date; $out[ $e ]['donation_amount'] = (float) $amt; $out[ $e ]['currency'] = (string) $cur; } };
	if ( ! cbm_civi() ) {
		$m = $wpdb->prefix . 'give_donationmeta';
		if ( null === $give ) $give = cbm_book_table_ok( $m );
		if ( $give ) foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.meta_value em, p.post_date d, a.meta_value amt FROM $m e JOIN {$wpdb->posts} p ON p.ID = e.donation_id
			JOIN $m a ON a.donation_id = p.ID AND a.meta_key = '_give_payment_total' LEFT JOIN $m md ON md.donation_id = p.ID AND md.meta_key = '_give_payment_mode'
			WHERE e.meta_key = '_give_payment_donor_email' AND e.meta_value IN ($ph) AND p.post_type = 'give_payment' AND p.post_status IN ('publish', 'give_subscription') AND IFNULL(md.meta_value, 'live') = 'live'
			ORDER BY p.post_date LIMIT 20000", $emails ), ARRAY_A ) as $r ) $put( $r['em'], substr( $r['d'], 0, 10 ), $r['amt'], '' );
	}
	if ( function_exists( 'cbm_sig_t' ) ) foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT email, created_at, amount, currency FROM ' . cbm_sig_t( 'outcome' ) . " WHERE email IN ($ph) AND type LIKE 'donat%%' AND amount > 0 AND status = 'confirmed' ORDER BY created_at", $emails ), ARRAY_A ) as $r )
		$put( $r['email'], substr( get_date_from_gmt( $r['created_at'] ), 0, 10 ), $r['amount'], $r['currency'] );
}
function cbm_next_birthday( $birth ) {
	if ( ! preg_match( '/^\d{4}-(\d\d)-(\d\d)/', (string) $birth, $m ) ) return '';
	$y  = (int) wp_date( 'Y' );
	$on = function ( $y ) use ( $m ) { return sprintf( '%04d-%s-%s', $y, $m[1], '0229' === $m[1] . $m[2] && ! checkdate( 2, 29, $y ) ? '28' : $m[2] ); };
	return $on( $y ) >= wp_date( 'Y-m-d' ) ? $on( $y ) : $on( $y + 1 );
}

/** Keep what was typed for a person (preferred, hebrew, spouse, family, greeting). In our own Contacts when that is where they are. */
function cbm_persona_save( $email, $vals ) {
	global $wpdb;
	$email = strtolower( trim( (string) $email ) );
	$set   = array();
	foreach ( CBM_PERSONA_EDIT as $k ) if ( array_key_exists( $k, $vals ) && null !== $vals[ $k ] ) $set[ $k ] = cbm_book_clean( $k, $vals[ $k ] );
	if ( ! is_email( $email ) || ! $set ) return;
	$lp = function_exists( 'cbm_list_person' ) ? cbm_list_person( $email ) : null;
	if ( ! cbm_civi() && ! ( $lp && empty( $lp['soft'] ) ) ) cbm_book_save( $email, $set );
	else {
		cbm_persona_forget( $email );
		$p = cbm_persona( $email );
		foreach ( $set as $k => $v ) if ( $v === (string) ( $p[ 'src_' . $k ] ?? '' ) || ( ! isset( $p[ 'src_' . $k ] ) && $v === (string) $p[ $k ] ) ) $set[ $k ] = ''; // the same as in CiviCRM: nothing of our own to keep
		$old = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cbm_persona_t() . ' WHERE email = %s', $email ), ARRAY_A );
		$row = array_merge( array_fill_keys( CBM_PERSONA_EDIT, '' ), array_intersect_key( $old, array_flip( CBM_PERSONA_EDIT ) ), $set );
		if ( '' === implode( '', $row ) ) $wpdb->delete( cbm_persona_t(), array( 'email' => $email ) );
		else $wpdb->replace( cbm_persona_t(), $row + array( 'email' => $email, 'updated' => current_time( 'mysql', true ) ) );
	}
	cbm_persona_forget( $email );
}

/* ---------- the words that go into the email ---------- */
/** "Dear Rabbi Levi", "Dear Dr. Cohen", "Dear David": the person's own greeting first, then one made from title and name, then the default greeting. */
function cbm_greeting( $p ) {
	if ( '' !== (string) ( $p['greeting'] ?? '' ) ) return $p['greeting'];
	if ( 'org' === ( $p['kind'] ?? '' ) ) return 'Hello';
	$first = '' !== (string) ( $p['preferred'] ?? '' ) ? $p['preferred'] : (string) ( $p['first'] ?? '' );
	$last  = (string) ( $p['last'] ?? '' );
	if ( 'everyone' === $first ) return 'Hello everyone';
	$t = trim( (string) ( $p['title'] ?? '' ) );
	if ( ! cbm_honorific( $t ) ) $t = cbm_honorific( $p['prefix'] ?? '' ) ? trim( $p['prefix'] ) : '';
	if ( preg_match( '/^(rabbi|rebbetzin)\b/i', $t ) ) { $n = '' !== $first ? $first : $last; if ( '' !== $n ) return 'Dear ' . ( 0 === stripos( $n, $t . ' ' ) ? '' : $t . ' ' ) . $n; }
	elseif ( '' !== $t && '' !== $last && 0 !== strcasecmp( $t, 'miss' ) ) return 'Dear ' . $t . ' ' . $last;
	return 'Dear ' . ( '' !== $first ? $first : cbm_fallback_name() );
}
function cbm_family_words( $p ) { // "Cohen family" ("the {family_name}")
	$f = trim( preg_replace( '/^the\s+/i', '', (string) ( $p['family'] ?? '' ) ) );
	if ( '' === $f ) return '' !== (string) ( $p['last'] ?? '' ) ? $p['last'] . ' family' : '';
	$f = preg_replace( '/\s+household$/i', ' family', $f );
	return preg_match( '/\b(family|mishpacha|home)\b/iu', $f ) ? $f : $f . ' family';
}
function cbm_persona_day( $iso, $year = true ) { return preg_match( '/^\d{4}-\d\d-\d\d/', (string) $iso ) ? gmdate( $year ? 'F j, Y' : 'F j', strtotime( substr( $iso, 0, 10 ) . ' UTC' ) ) : ''; }
function cbm_persona_money( $n, $cur = '' ) {
	if ( '' === (string) $n || (float) $n <= 0 ) return '';
	$s = number_format( (float) $n, floor( (float) $n ) == (float) $n ? 0 : 2 );
	$sign = array( '' => '$', 'USD' => '$', 'CAD' => 'C$', 'AUD' => 'A$', 'GBP' => '£', 'EUR' => '€', 'ILS' => '₪' );
	return isset( $sign[ $cur ] ) ? $sign[ $cur ] . $s : $s . ' ' . $cur;
}
/** Field name => words for this person ('' = we don't know it). */
function cbm_persona_vals( $p ) {
	$rb = function ( $n ) use ( $p ) { return '' !== $n && preg_match( '/^rabbi\b/i', trim( (string) $p['title'] ) ) && ! preg_match( '/^rabbi\b/i', $n ) ? 'Rabbi ' . $n : $n; };
	return array(
		'first_name' => $rb( (string) $p['first'] ), 'last_name' => (string) $p['last'], 'full_name' => $rb( trim( (string) $p['name'] ) ), 'title' => (string) $p['title'],
		'greeting' => cbm_greeting( $p ), 'preferred_name' => $rb( '' !== (string) $p['preferred'] ? $p['preferred'] : (string) $p['first'] ), 'hebrew_name' => (string) $p['hebrew'], 'spouse_name' => (string) $p['spouse'],
		'family_name' => cbm_family_words( $p ), 'organization' => (string) $p['org'], 'birthday' => cbm_persona_day( $p['birthday'], false ),
		'donation_date' => cbm_persona_day( $p['donation_date'] ), 'donation_amount' => cbm_persona_money( $p['donation_amount'], $p['currency'] ),
	);
}
/** For cbm_fill(): the newer fields and {field|words when empty}. Looks the person up by address only when one of them is used. */
function cbm_persona_fill( $s, $r, &$map ) {
	if ( ! preg_match( '/\{(?:' . implode( '|', CBM_FIELDS_NEW ) . ')[|}]|\{(?:' . implode( '|', CBM_FIELDS_OLD ) . ')\|/', $s ) ) return $s;
	$p = empty( $r['email'] ) ? cbm_persona_blank( '' ) : cbm_persona( $r['email'], $r['typed'] ?? ( $r['name'] ?? '' ) );
	$given = $p['first'];
	foreach ( array( 'first', 'last', 'title', 'name' ) as $k ) if ( isset( $r[ $k ] ) && '' !== (string) $r[ $k ] ) $p[ $k ] = $r[ $k ];
	if ( '' === $given && 0 === strcasecmp( (string) $p['first'], cbm_fallback_name() ) ) $p['first'] = ''; // the default greeting put there by the send
	$v = cbm_persona_vals( $p );
	$s = preg_replace_callback( '/\{(\w+)\|([^{}<>]*)\}/', function ( $m ) use ( $v ) { return ! isset( $v[ $m[1] ] ) ? $m[0] : ( '' !== $v[ $m[1] ] ? '{' . $m[1] . '}' : $m[2] ); }, $s );
	if ( '' === $v['preferred_name'] ) $v['preferred_name'] = cbm_fallback_name();
	foreach ( CBM_FIELDS_NEW as $k ) $map[ '{' . $k . '}' ] = $v[ $k ];
	return preg_replace( '/\b(?:Dear|Hi|Hello|Hey|Shalom)\s+\{greeting\}/i', '{greeting}', $s ); // "Dear {greeting}" would say "Dear Dear David"
}

/* ---------- what would look wrong ---------- */
/**
 * Before sending: what would look wrong, per person. $people: [ [email, name, …], … ]. Returns [ [email ('' = for everyone), level block|warn, code, text], … ].
 * block = the email would go out broken or would show private details to others.
 */
function cbm_check_fill( $from, $people, $subject, $html, $separate ) {
	$people = array_values( array_filter( (array) $people, function ( $p ) { return ! empty( $p['email'] ); } ) );
	$out    = array();
	$add    = function ( $email, $level, $code, $text ) use ( &$out ) { $out[ $email . '|' . $code . '|' . $text ] = array( 'email' => $email, 'level' => $level, 'code' => $code, 'text' => $text ); };
	$html   = (string) $html; $subject = (string) $subject;
	$main   = substr( $html, 0, cbm_quote_pos( $html ) );      // not the text quoted from an earlier email
	$nosig  = preg_replace( '#<div class="cbm-sig.*$#s', '', $main );
	$plain  = function ( $h ) { return trim( str_replace( "\xC2\xA0", ' ', cbm_text( $h ) ) ); };
	$text   = $plain( $main ); $body = $plain( $nosig );
	$all    = array_merge( CBM_FIELDS_NEW, CBM_FIELDS_OLD, array( 'unsubscribe' ), (array) apply_filters( 'cbm_fill_known', array() ) ); // add-ons with fields of their own name them here
	$used   = array(); $safe = array(); // safe = always written with |words for when it is empty

	/* fields that are not fields */
	preg_match_all( '/\{([^{}<>|]{2,40})(\|[^{}<>]*)?\}/u', $subject . "\n" . $main, $mm, PREG_SET_ORDER );
	$n_html = array();
	foreach ( $mm as $m ) {
		$k = $m[1]; $n_html[ $k ] = ( $n_html[ $k ] ?? 0 ) + 1;
		if ( in_array( $k, $all, true ) ) { $used[ $k ] = 1; $safe[ $k ] = ( $safe[ $k ] ?? true ) && isset( $m[2] ); continue; }
		if ( ! preg_match( '/^[\s\w-]+$/', html_entity_decode( $k ) ) ) continue;
		$sg = cbm_field_guess( $k, $all );
		if ( $sg ) $add( '', 'block', 'unknown_field', '“{' . $k . '}” will not be filled in. Did you mean {' . $sg . '}?' );
		else $add( '', 'warn', 'unknown_field', '“{' . $k . '}” is not a field, so it will be sent just like that.' );
	}
	foreach ( $all as $k ) if ( substr_count( $subject . "\n" . $text, '{' . $k . '}' ) > ( $n_html[ $k ] ?? 0 ) ) $add( '', 'block', 'split_field', '{' . $k . '} has formatting in the middle, so it will not be filled in. Delete it and insert it again.' );
	if ( preg_match( '/\{\{\s*\w+[^{}]*\}\}/', $subject . ' ' . $text, $m ) ) $add( '', 'block', 'unknown_field', 'Use single brackets: “' . $m[0] . '” should be “' . substr( $m[0], 1, -1 ) . '”.' );
	if ( preg_match( '/\[(?:first|last|full)?[ _]?name\]|\*\|\w+\|\*|%(?:first|last|full)_?name%/i', $subject . ' ' . $text, $m ) ) $add( '', 'block', 'unknown_field', '“' . $m[0] . '” will not be filled in. Use a field from the name menu, such as {first_name}.' );
	preg_match_all( '/\[([a-z][a-z ’\'-]{1,40})\]/u', $subject . ' ' . $body, $mm );
	$left = array( 'block' => array(), 'warn' => array() ); // our own [blanks] stop the send; other words in brackets are only pointed out
	foreach ( array_unique( $mm[1] ) as $b ) if ( in_array( $b, CBM_BLANKS, true ) ) $left['block'][] = '[' . $b . ']'; elseif ( ! preg_match( '/^(sic|name|\w+ name)$/', $b ) ) $left['warn'][] = '[' . $b . ']';
	foreach ( $left as $lv => $bs ) if ( $bs ) $add( '', $lv, 'blank', implode( ', ', $bs ) . ' still ' . ( count( $bs ) > 1 ? 'have' : 'has' ) . ' to be filled in.' );

	$shared = ! $separate && count( $people ) > 1;
	$gmail  = $shared && function_exists( 'cbm_g_has' ) && cbm_g_has( cbm_email_of( $from ) ); // one email for all of them: names are not filled in
	$label  = cbm_field_labels();
	if ( $shared && ( $priv = array_intersect( CBM_FIELDS_PRIVATE, array_keys( $used ) ) ) )
		$add( '', 'block', 'private_shared', 'Private details (' . implode( ', ', array_map( function ( $k ) use ( $label ) { return strtolower( $label[ $k ] ); }, $priv ) ) . ') can’t be used in one shared email. Turn on “Send separately”.' );
	$personal = array_diff( array_keys( $used ), array( 'unsubscribe' ) );
	if ( $gmail && $personal ) $add( '', 'warn', 'shared_names', 'This is one shared email, so names are not filled in (it will say “' . ( isset( $used['greeting'] ) ? 'Hello everyone' : 'everyone' ) . '”). Turn on “Send separately” to use them.' );

	/* a name typed by hand in the greeting */
	if ( preg_match( '/^\s*(?:Dear|Hi|Hello|Hey|Shalom)\s+([^\n,!:{}]{2,50}?)\s*[,!:]/u', $body, $m ) ) $typed = trim( $m[1] );
	$generic = '/\b(all|everyone|everybody|friends?|folks|there|team|neighbou?rs?|community|families|family|members?|parents?|students?|volunteers?|supporters?|ladies|gentlemen|guests?|again|chaverim|sir|madam|colleagues?)\b/i';
	if ( isset( $typed ) && ( preg_match( $generic, $typed ) || ! preg_match( '/\p{Lu}|\p{Hebrew}/u', $typed ) ) ) unset( $typed );
	if ( isset( $typed ) && count( $people ) > 2 ) { $add( '', 'warn', 'fixed_name', 'The greeting says “' . $typed . '”, but this goes to ' . count( $people ) . ' people.' ); unset( $typed ); }
	if ( $gmail ) return array_values( $out );

	/* person by person */
	$ps   = cbm_personas( $people );
	$fb   = cbm_fallback_name();
	$head = mb_substr( $body, 0, 400 );
	$run  = preg_match( '/\b(Dear|Hi|Hello|Hey|Shalom)[ \t]+((?:\{\w+(?:\|[^{}]*)?\}\s*)+)/', $head, $gm ) ? $gm : null; // the fields in the greeting
	$hon  = '(?:' . CBM_HONORIFIC . ')';
	$lets = array( 'hebrew_name' => 'Hebrew name', 'spouse_name' => 'spouse’s name', 'family_name' => 'family name', 'organization' => 'organization', 'birthday' => 'birthday', 'donation_date' => 'previous donation', 'donation_amount' => 'previous donation' );
	foreach ( $people as $r ) {
		$e = $r['email']; $p = $ps[ strtolower( trim( $e ) ) ] ?? cbm_persona_blank( strtolower( $e ), $r['name'] ?? '' );
		$who = array( 'email' => $e, 'typed' => (string) ( $r['typed'] ?? ( $r['name'] ?? '' ) ), 'first' => '' !== $p['first'] ? $p['first'] : $fb, 'last' => $p['last'], 'title' => $p['title'], 'name' => $p['name'] );
		$v   = cbm_persona_vals( $p );
		if ( 'optout' === $p['status'] ) $add( $e, 'warn', 'no_email', 'Asked not to get email.' );
		$miss = array();
		foreach ( $lets as $k => $w ) if ( isset( $used[ $k ] ) && ! $safe[ $k ] && '' === $v[ $k ] ) $miss[ $w ] = 1;
		foreach ( array_keys( $miss ) as $w ) $add( $e, 'block', 'empty_field', 'No ' . $w . ' on file, so there would be a gap.' );
		$named = '' !== $p['first'] || '' !== $p['preferred'];
		$org   = 'org' === $p['kind'];
		if ( ! $org && ! $named && ( ( isset( $used['first_name'] ) && ! $safe['first_name'] ) || ( isset( $used['preferred_name'] ) && ! $safe['preferred_name'] ) || ( isset( $used['greeting'] ) && 'Dear ' . $fb === $v['greeting'] ) || ( isset( $used['full_name'] ) && '' === $v['full_name'] ) ) ) $add( $e, 'warn', 'no_name', 'No first name on file: it will say “' . $fb . '”.' );
		if ( isset( $used['last_name'] ) && ! $safe['last_name'] && '' === $p['last'] ) $add( $e, 'warn', 'no_last', 'No last name on file.' );
		$first = trim( (string) $p['first'] );
		if ( '' !== $first && $personal ) {
			if ( cbm_honorific( $first ) ) $add( $e, 'warn', 'odd_name', 'The first name on file is “' . $first . '”, which is a title.' );
			elseif ( false !== strpos( $first, '@' ) || preg_match( '/\d/', $first ) ) $add( $e, 'warn', 'odd_name', 'The first name on file is “' . $first . '”.' );
			elseif ( mb_strlen( $first ) > 2 && preg_match( '/^[\p{Latin}\s-]+$/u', $first ) && ( mb_strtolower( $first ) === $first || mb_strtoupper( $first ) === $first ) ) $add( $e, 'warn', 'odd_name', 'The first name is written “' . $first . '”.' );
		}
		if ( isset( $used['title'] ) && '' !== $p['title'] && ! cbm_honorific( $p['title'] ) && preg_match( '/\{title\}\s*\{(last|first|full)_name\}/', $subject . ' ' . $text ) ) $add( $e, 'warn', 'odd_title', '“' . trim( $p['title'] . ' ' . $p['last'] ) . '”: this title is a job, not a way to address someone.' );
		$fs = cbm_fill( $subject, $who, false ); $fh = cbm_fill( $head, $who, false );
		if ( $run && ! $org && '' === trim( cbm_fill( preg_replace( '/\|[^{}]*\}/', '}', $run[2] ), $who, false ) ) && ! preg_match( '/\|[^{}]+\}/', $run[2] ) ) $add( $e, 'block', 'empty_greeting', 'The greeting would say only “' . $run[1] . ',”.' );
		elseif ( preg_match( '/^\s*Dear\s*[,:]/m', $fh ) ) $add( $e, 'block', 'empty_greeting', 'The greeting would say only “Dear,”.' );
		foreach ( array( $fs, $fh ) as $f ) {
			if ( preg_match( '/\b(' . $hon . ')\.?\s+\1\b\.?(?:\s+\p{L}+)?/iu', $f, $m ) || preg_match( '/\b(?:mr|mrs|ms|miss)\.?\s+' . $hon . '\b\.?(?:\s+\p{L}+)?/iu', $f, $m ) ) $add( $e, 'warn', 'double_title', 'Two titles in a row: “' . trim( $m[0] ) . '”.' );
			if ( preg_match( '/\b(?:Dear|Hi|Hello|Hey|Shalom)\s+(?:Dear|Hi|Hello|Hey|Shalom)\b(?:\s+\p{L}+)?/u', $f, $m ) ) $add( $e, 'warn', 'double_greeting', 'Two greetings in a row: “' . $m[0] . '”.' );
			if ( '' === $first && '' !== $p['last'] && preg_match( '/\b(?:' . $hon . '\.?\s+)?' . preg_quote( $fb, '/' ) . '\s+' . preg_quote( $p['last'], '/' ) . '\b/iu', $f, $m ) ) $add( $e, 'warn', 'friend_name', 'It would say “' . $m[0] . '”.' );
			elseif ( '' === $first && preg_match( '/\b' . $hon . '\.?\s+' . preg_quote( $fb, '/' ) . '\b/iu', $f, $m ) ) $add( $e, 'warn', 'friend_name', 'It would say “' . $m[0] . '”.' );
		}
		if ( isset( $typed ) && ( $named || '' !== $p['last'] ) ) {
			$mine = mb_strtolower( implode( ' ', array( $p['first'], $p['preferred'], $p['last'], $p['name'], $p['spouse'], $p['org'], $p['hebrew'], $p['greeting'] ) ) );
			$hit  = false;
			foreach ( preg_split( '/[^\p{L}’\']+/u', mb_strtolower( $typed ) ) as $w ) if ( mb_strlen( $w ) > 1 && ! cbm_honorific( $w ) && 'and' !== $w && ( false !== strpos( $mine, $w ) || ( mb_strlen( $w ) > 2 && preg_match( '/\b' . preg_quote( mb_substr( $w, 0, 3 ), '/' ) . '/u', $mine ) ) ) ) $hit = true;
			if ( ! $hit ) $add( $e, 'warn', 'wrong_name', 'The greeting says “' . $typed . '”, but this goes to ' . ( '' !== $p['name'] ? $p['name'] : $e ) . '.' );
		}
	}
	return array_values( $out );
}
/** {Frist Name} → first_name; '' when it is not close to any field. */
function cbm_field_guess( $k, $all ) {
	$n  = trim( preg_replace( '/[\s_-]+/', '_', strtolower( trim( html_entity_decode( $k ) ) ) ), '_' );
	$al = array( 'name' => 'full_name', 'fname' => 'first_name', 'first' => 'first_name', 'lname' => 'last_name', 'last' => 'last_name', 'surname' => 'last_name', 'nickname' => 'preferred_name', 'spouse' => 'spouse_name', 'wife' => 'spouse_name', 'husband' => 'spouse_name', 'family' => 'family_name', 'hebrew' => 'hebrew_name',
		'org' => 'organization', 'organisation' => 'organization', 'company' => 'organization', 'donation' => 'donation_amount', 'amount' => 'donation_amount', 'prefix' => 'title', 'unsub' => 'unsubscribe', 'contact_first_name' => 'first_name' );
	if ( in_array( $n, $all, true ) ) return $n;
	if ( isset( $al[ $n ] ) ) return $al[ $n ];
	$best = ''; $bd = 99;
	foreach ( $all as $f ) { $d = levenshtein( str_replace( '_', '', $n ), str_replace( '_', '', $f ) ); if ( $d < $bd ) { $bd = $d; $best = $f; } }
	return $bd <= ( strlen( $n ) > 6 ? 3 : 1 ) ? $best : '';
}
function cbm_field_labels() {
	return array( 'greeting' => 'Greeting', 'first_name' => 'First name', 'preferred_name' => 'Preferred name', 'last_name' => 'Last name', 'full_name' => 'Full name', 'title' => 'Title', 'hebrew_name' => 'Hebrew name', 'spouse_name' => 'Spouse’s name', 'family_name' => 'Family name',
		'organization' => 'Organization', 'birthday' => 'Birthday', 'donation_date' => 'Previous donation date', 'donation_amount' => 'Previous donation amount' );
}
/** One short line about a list of issues, for the compose window. */
function cbm_check_line( $issues ) {
	if ( ! $issues ) return '';
	$g = array(); $who = array();
	foreach ( $issues as $i ) { $k = $i['level'] . '|' . $i['code'] . ( '' === $i['email'] ? '|' . $i['text'] : '' ); $g[ $k ][] = $i; if ( '' !== $i['email'] ) $who[ strtolower( $i['email'] ) ] = 1; }
	uksort( $g, 'strcmp' ); // block before warn
	$say = array( 'no_name' => 'no first name on file', 'no_last' => 'no last name on file', 'empty_field' => 'a missing detail this email uses', 'empty_greeting' => 'an empty greeting', 'odd_name' => 'a name that looks wrong', 'odd_title' => 'a job title in the greeting', 'double_title' => 'two titles in a row', 'double_greeting' => 'two greetings in a row',
		'friend_name' => 'an awkward greeting', 'wrong_name' => 'a different name in the greeting', 'no_email' => 'asked not to get email' );
	$k = array_key_first( $g ); $f = $g[ $k ]; $n = count( $f );
	if ( '' === $f[0]['email'] ) $t = $f[0]['text'];
	else { $w = $say[ $f[0]['code'] ] ?? 'something to check'; $t = 'no_email' === $f[0]['code'] ? ( 1 === $n ? '1 person ' : $n . ' people ' ) . $w . '.' : ( 1 === $n ? '1 person has ' : $n . ' people have ' ) . $w . '.'; }
	return $t . ( count( $g ) > 1 ? ' ' . ( count( $g ) - 1 ) . ' more to check.' : '' );
}

/* ---------- REST ---------- */
function cbm_r_persona( WP_REST_Request $req ) {
	$e = strtolower( sanitize_email( (string) $req['email'] ) );
	if ( ! is_email( $e ) ) return new WP_Error( 'cbm', 'No address.', array( 'status' => 400 ) );
	return cbm_persona_public( cbm_persona( $e, sanitize_text_field( (string) $req['name'] ) ) );
}
function cbm_persona_public( $p ) {
	$auto = $p; $auto['greeting'] = '';
	return array( 'email' => $p['email'], 'known' => $p['known'], 'first' => $p['first'], 'last' => $p['last'], 'title' => $p['title'], 'name' => $p['name'], 'preferred' => $p['preferred'], 'hebrew' => $p['hebrew'], 'spouse' => $p['spouse'], 'family' => $p['family'], 'greeting' => $p['greeting'],
		'auto' => cbm_greeting( $auto ), 'vals' => cbm_persona_vals( $p ) );
}
/** The people in a request (To, Cc, Bcc as JSON, or one list), each address once. */
function cbm_people_of( WP_REST_Request $req ) {
	$to = array();
	foreach ( array( 'to', 'cc', 'bcc' ) as $kind ) foreach ( (array) ( is_array( $req[ $kind ] ) ? $req[ $kind ] : json_decode( (string) $req[ $kind ], true ) ) as $r ) {
		$e = sanitize_email( is_array( $r ) ? ( $r['email'] ?? '' ) : '' ); $k = strtolower( $e );
		if ( $e && is_email( $e ) && ! isset( $to[ $k ] ) && count( $to ) < CBM_MAX_SEP ) $to[ $k ] = array( 'email' => $e, 'name' => sanitize_text_field( $r['name'] ?? '' ), 'kind' => $kind );
	}
	return $to;
}
function cbm_r_fill_check( WP_REST_Request $req ) {
	$people = cbm_people_of( $req );
	if ( ! $people ) return array( 'line' => '', 'block' => 0, 'n' => 0 );
	$is = cbm_check_fill( (string) $req['from'], $people, sanitize_text_field( (string) $req['subject'] ), cbm_kses( (string) $req['html'] ), ! empty( $req['separate'] ) );
	return array( 'line' => cbm_check_line( $is ), 'block' => count( array_filter( $is, function ( $i ) { return 'block' === $i['level']; } ) ), 'n' => count( $is ) );
}
