<?php
/**
 * Person popup.
 *
 * GET /person-full?email=  → everything person-info has (extras.php), plus:
 *   mail.emails   every Chabad Mail email sent to them (opened / clicked / bounced …)
 *   mail.events   every open and click by them (scanners left out), newest first
 *   civimail      CiviCRM mass mailings they got, with opens/clicks (CiviCRM counts every open, also automatic ones)
 *   gmail         conversations with them in the connected Gmail accounts + how often they wrote / you wrote
 *   civi.*_all    all CiviCRM activities, events, gifts, relationships
 *   eng           email activity score 0–100 (only about emails, never about the person), label, the numbers behind it, and the last 24 emails as a dot strip
 * Read only. Nothing here is cached except the "everyone's average" numbers (6 h).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/person-full', array( 'methods' => 'GET', 'callback' => 'cbm_r_person_full', 'permission_callback' => 'cbm_can' ) );
} );

/** Open rates of everyone, so one person's rate can be compared ("your average is 41%"). */
function cbm_eng_avg() {
	$c = get_transient( 'cbm_eng_avg' );
	if ( is_array( $c ) ) return $c;
	global $wpdb;
	$t = cbm_t();
	$r = $wpdb->get_row( "SELECT COUNT(*) n, SUM(opens + popens > 0) o, SUM(clicks > 0) c FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE b.track_open = 1" . cbm_nt() . " AND m.kind <> 'all' AND m.status = 'sent'
		AND delivery NOT IN ('bounced','rejected') AND sent_at > UTC_TIMESTAMP() - INTERVAL 365 DAY", ARRAY_A );
	$n = (int) $r['n']; $o = (int) $r['o']; $k = (int) $r['c'];
	if ( cbm_civi() ) {
		try {
			$x = CRM_Core_DAO::executeQuery( "SELECT COUNT(DISTINCT d.event_queue_id) n,
				COUNT(DISTINCT o.event_queue_id) o, COUNT(DISTINCT u.event_queue_id) c
				FROM civicrm_mailing_event_delivered d JOIN civicrm_mailing_event_queue q ON q.id = d.event_queue_id
				JOIN civicrm_mailing_job j ON j.id = q.job_id AND j.is_test = 0
				LEFT JOIN civicrm_mailing_event_opened o ON o.event_queue_id = d.event_queue_id
				LEFT JOIN civicrm_mailing_event_trackable_url_open u ON u.event_queue_id = d.event_queue_id
				WHERE d.time_stamp > NOW() - INTERVAL 365 DAY" );
			if ( $x->fetch() ) { $n += (int) $x->n; $o += (int) $x->o; $k += (int) $x->c; }
		} catch ( Throwable $e ) {}
	}
	$c = array( 'open' => $n ? $o / $n : 0.35, 'click' => $n ? $k / $n : 0.05, 'n' => $n );
	set_transient( 'cbm_eng_avg', $c, 6 * HOUR_IN_SECONDS );
	return $c;
}

function cbm_r_person_full( WP_REST_Request $req ) {
	global $wpdb;
	$out = cbm_r_person_info( $req );
	if ( is_wp_error( $out ) ) return $out;
	$email = $out['email'];
	$t     = cbm_t();
	$z     = function ( $d ) { return $d ? str_replace( ' ', 'T', $d ) . 'Z' : null; };
	$dec   = function ( $v ) { return html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ); };

	/* ---- Chabad Mail: every email, every open/click ---- */
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT EXISTS (SELECT 1 FROM {$t['m']} g WHERE g.batch_id = b.id AND g.kind = 'all') shared, m.id mid, b.id, b.subject, b.from_header, b.separate, m.kind, m.status, m.error, m.delivery, m.opens, m.popens, m.prefetch, m.clicks, m.uopens, m.uclicks, m.first_reply, b.track_open, b.track_click, b.mailtype,
		m.first_open, m.last_open, m.last_click, m.sent_at, (SELECT COUNT(*) FROM {$t['m']} x WHERE x.batch_id = b.id AND x.kind <> 'all') n
		FROM {$t['m']} m JOIN {$t['b']} b ON b.id = m.batch_id WHERE m.email = %s ORDER BY m.sent_at DESC, m.id DESC LIMIT 400", $email ), ARRAY_A );
	$emails = array();
	foreach ( $rows as $r ) {
		$st  = cbm_msg_state( $r, (bool) (int) $r['track_open'] );
		$emails[] = array( 'id' => (int) $r['id'], 'mid' => (int) $r['mid'], 'subject' => $dec( $r['subject'] ), 'date' => $z( $r['sent_at'] ), 'from' => cbm_email_of( $r['from_header'] ),
			'n' => (int) $r['n'], 'kind' => $r['kind'], 'st' => $st, 'replied' => $z( $r['first_reply'] ), 'noopen' => ! (int) $r['track_open'], 'noclick' => ! (int) $r['track_click'], 'test' => 'test' === $r['mailtype'], 'opens' => (int) $r['opens'] + (int) $r['popens'], 'clicks' => (int) $r['clicks'], 'first_open' => $z( $r['first_open'] ) );
	}
	$ev = $wpdb->get_results( $wpdb->prepare( "SELECT e.type, e.url, e.client, e.verdict, " . cbm_class_sql() . " class, e.final, e.created_at, b.id, b.subject, m.id mid FROM {$t['e']} e
		JOIN {$t['m']} m ON m.id = e.msg_id JOIN {$t['b']} b ON b.id = m.batch_id
		WHERE m.email = %s AND e.verdict <> 'auto' AND e.type IN ('open','click') AND " . cbm_not_test_sql( 'b' ) . " ORDER BY e.created_at DESC LIMIT 400", $email ), ARRAY_A );
	$events = array_map( function ( $x ) use ( $z, $dec ) {
		return array( 'type' => $x['type'], 'url' => (string) $x['url'], 'client' => (string) $x['client'], 'maybe' => ! in_array( $x['class'], array( 'human', 'proxy', 'confirmed' ), true ), 'class' => $x['class'], 'final' => (int) $x['final'], 'at' => $z( $x['created_at'] ), 'id' => (int) $x['id'], 'mid' => (int) $x['mid'], 'subject' => $dec( $x['subject'] ) );
	}, $ev );
	$out['mail']['emails'] = $emails;
	$out['mail']['events'] = $events;
	$out['unsubs'] = array_map( function ( $x ) use ( $z ) { return array( 'list' => $x['list'], 'at' => $z( $x['created_at'] ), 'how' => $x['how'] ); },
		$wpdb->get_results( $wpdb->prepare( "SELECT list, created_at, how FROM {$wpdb->prefix}cbm_unsub WHERE email = %s ORDER BY created_at DESC", $email ), ARRAY_A ) );

	/* ---- CiviCRM: mass mailings + full history ---- */
	$out['civimail'] = array();
	$cid = ! empty( $out['civi']['id'] ) ? (int) $out['civi']['id'] : 0;
	if ( $cid && cbm_civi() ) {
		try {
			$q = CRM_Core_DAO::executeQuery( "SELECT ml.id, ml.subject, ml.name, COALESCE(MIN(d.time_stamp), j.start_date, j.scheduled_date) sent,
				(SELECT COUNT(*) FROM civicrm_mailing_event_opened o WHERE o.event_queue_id = q.id) opens,
				(SELECT MIN(o.time_stamp) FROM civicrm_mailing_event_opened o WHERE o.event_queue_id = q.id) first_open,
				(SELECT COUNT(*) FROM civicrm_mailing_event_trackable_url_open u WHERE u.event_queue_id = q.id) clicks,
				(SELECT COUNT(*) FROM civicrm_mailing_event_bounce bo WHERE bo.event_queue_id = q.id) bounced
				FROM civicrm_mailing_event_queue q JOIN civicrm_mailing_job j ON j.id = q.job_id AND j.is_test = 0
				JOIN civicrm_mailing ml ON ml.id = j.mailing_id LEFT JOIN civicrm_mailing_event_delivered d ON d.event_queue_id = q.id
				WHERE q.contact_id = %1 GROUP BY q.id ORDER BY sent DESC LIMIT 150", array( 1 => array( $cid, 'Integer' ) ) );
			$tz = wp_timezone();
			$iso = function ( $s ) use ( $tz ) { if ( ! $s ) return null; try { $d = new DateTime( $s, $tz ); $d->setTimezone( new DateTimeZone( 'UTC' ) ); return $d->format( 'Y-m-d\TH:i:s\Z' ); } catch ( Exception $e ) { return null; } };
			while ( $q->fetch() ) {
				$out['civimail'][] = array( 'id' => (int) $q->id, 'subject' => $dec( $q->subject ?: $q->name ), 'date' => $iso( $q->sent ), 'opens' => (int) $q->opens, 'clicks' => (int) $q->clicks,
					'first_open' => $iso( $q->first_open ), 'st' => $q->bounced ? 'bounced' : ( $q->clicks ? 'clicked' : ( $q->opens ? 'opened' : 'not' ) ),
					'url' => admin_url( 'admin.php?page=CiviCRM&q=civicrm/mailing/report&mid=' . (int) $q->id . '&reset=1' ) );
			}
			$skip = array( 'Email', 'Bulk Email', 'Contribution', 'Receipt', 'Event Registration' ); // already shown from their own source
			$acts = \Civi\Api4\Activity::get( false )->addSelect( 'id', 'subject', 'activity_date_time', 'activity_type_id:label', 'activity_type_id:name', 'status_id:label' )
				->addJoin( 'ActivityContact AS ac', 'INNER', array( 'ac.activity_id', '=', 'id' ) )->addWhere( 'ac.contact_id', '=', $cid )
				->addWhere( 'activity_type_id:name', 'NOT IN', $skip )->addWhere( 'is_deleted', '=', false )->addWhere( 'is_test', '=', false )
				->addGroupBy( 'id' )->addOrderBy( 'activity_date_time', 'DESC' )->setLimit( 80 )->execute();
			$out['civi']['acts_all'] = array();
			foreach ( $acts as $a ) $out['civi']['acts_all'][] = array( 'type' => $a['activity_type_id:label'], 'subject' => $dec( $a['subject'] ), 'at' => $iso( $a['activity_date_time'] ), 'status' => (string) $a['status_id:label'] );
			$out['civi']['events_all'] = array();
			foreach ( \Civi\Api4\Participant::get( false )->addSelect( 'event_id.title', 'event_id.start_date', 'status_id:label', 'register_date' )->addWhere( 'contact_id', '=', $cid )
				->addWhere( 'is_test', '=', false )->addOrderBy( 'event_id.start_date', 'DESC' )->setLimit( 60 )->execute() as $p )
				$out['civi']['events_all'][] = array( 'title' => $dec( $p['event_id.title'] ), 'at' => $iso( $p['event_id.start_date'] ), 'reg' => $iso( $p['register_date'] ), 'status' => (string) $p['status_id:label'] );
			$out['civi']['gifts_all'] = array();
			foreach ( \Civi\Api4\Contribution::get( false )->addSelect( 'total_amount', 'receive_date', 'financial_type_id:label', 'contribution_status_id:label', 'source' )
				->addWhere( 'contact_id', '=', $cid )->addWhere( 'is_test', '=', false )->addOrderBy( 'receive_date', 'DESC' )->setLimit( 60 )->execute() as $g )
				$out['civi']['gifts_all'][] = array( 'amount' => (float) $g['total_amount'], 'at' => $iso( $g['receive_date'] ), 'type' => (string) $g['financial_type_id:label'], 'status' => (string) $g['contribution_status_id:label'], 'source' => $dec( $g['source'] ) );
			$out['civi']['rels'] = array();
			try {
				foreach ( \Civi\Api4\RelationshipCache::get( false )->addSelect( 'near_relation', 'near_relation:label', 'far_contact_id', 'far_contact_id.display_name', 'far_contact_id.email_primary.email' )
					->addWhere( 'near_contact_id', '=', $cid )->addWhere( 'is_active', '=', true )->addWhere( 'far_contact_id.is_deleted', '=', false )->setLimit( 20 )->execute() as $r )
					$out['civi']['rels'][] = array( 'rel' => (string) $r['near_relation:label'], 'name' => $dec( $r['far_contact_id.display_name'] ), 'email' => strtolower( (string) ( $r['far_contact_id.email_primary.email'] ?? '' ) ),
						'fam' => in_array( (string) $r['near_relation'], array( 'Child of', 'Parent of', 'Spouse of', 'Partner of', 'Sibling of', 'Head of Household for', 'Head of Household is', 'Household Member of', 'Household Member is' ), true ) );
			} catch ( Throwable $e ) {}
		} catch ( Throwable $e ) { $out['error'] = trim( ( $out['error'] ?? '' ) . ' CiviCRM history: ' . $e->getMessage() ); }
	}

	/* ---- Gmail: conversations with them + how often each side wrote ---- */
	$out['gmail'] = array( 'items' => array(), 'from_them' => 0, 'to_them' => 0, 'last_from' => null );
	if ( function_exists( 'cbm_g_r_list' ) && function_exists( 'cbm_g_accounts' ) ) {
		$accts = array_keys( array_filter( cbm_g_accounts(), function ( $a ) { return empty( $a['error'] ); } ) );
		if ( $accts ) {
			$r = new WP_REST_Request( 'GET' );
			$r->set_param( 'box', 'inbox' );
			$r->set_param( 'q', 'from:' . $email . ' OR to:' . $email . ' OR cc:' . $email );
			$g = cbm_g_r_list( $r );
			if ( ! is_wp_error( $g ) ) $out['gmail']['items'] = $g['items'];
			$calls = array();
			foreach ( $accts as $a ) {
				$calls[ 'f|' . $a ] = array( $a, 'GET', 'messages', array( 'q' => 'from:' . $email, 'maxResults' => 500, 'fields' => 'messages(id),nextPageToken' ), null );
				$calls[ 't|' . $a ] = array( $a, 'GET', 'messages', array( 'q' => 'in:sent (to:' . $email . ' OR cc:' . $email . ')', 'maxResults' => 500, 'fields' => 'messages(id),nextPageToken' ), null );
			}
			$newest = array();
			foreach ( cbm_g_par( $calls ) as $k => $x ) {
				if ( is_wp_error( $x ) ) continue;
				list( $side, $a ) = explode( '|', $k, 2 );
				$n = count( (array) ( $x['messages'] ?? array() ) );
				// the same email often reaches two of our accounts (forwarding), so take the biggest count, not the sum
				if ( 'f' === $side ) { $out['gmail']['from_them'] = max( $out['gmail']['from_them'], $n ); if ( $n ) $newest[ $a ] = array( $a, 'GET', 'messages/' . $x['messages'][0]['id'], array( 'format' => 'minimal', 'fields' => 'internalDate' ), null ); }
				else $out['gmail']['to_them'] = max( $out['gmail']['to_them'], $n );
			}
			foreach ( $newest ? cbm_g_par( $newest ) : array() as $x ) {
				if ( is_wp_error( $x ) || empty( $x['internalDate'] ) ) continue;
				$d = gmdate( 'Y-m-d\TH:i:s\Z', (int) ( $x['internalDate'] / 1000 ) );
				if ( ! $out['gmail']['last_from'] || $d > $out['gmail']['last_from'] ) $out['gmail']['last_from'] = $d;
			}
		}
	}

	$out['eng'] = cbm_engagement( $out );
	// notes + each family member's email activity score (family view)
	if ( function_exists( 'cbm_person_notes' ) ) $out['notes'] = cbm_person_notes( $email, $cid );
	if ( function_exists( 'cbm_eng_all' ) ) {
		$ea = cbm_eng_all();
		$out['mail_score'] = cbm_eng_brief( $ea[ $email ] ?? null );
		foreach ( (array) ( $out['civi']['rels'] ?? array() ) as $i => $r ) $out['civi']['rels'][ $i ]['eng'] = $r['email'] ? cbm_eng_brief( $ea[ $r['email'] ] ?? null ) : null;
	}
	return $out;
}

/** Email activity score 0–100, from emails only: open rate (50), click rate (17), writing to you (16), how recently (17). It says how much
 *  email activity was detected, nothing about a person's interest or connection. Events and gifts are listed next to it, they don't count. */
function cbm_engagement( $p ) {
	$avg = cbm_eng_avg();
	$got = 0; $op = 0; $cl = 0; $last = array(); $strip = array(); $split = array( 'cm' => array( 0, 0 ), 'cv' => array( 0, 0 ) );
	foreach ( (array) ( $p['mail']['emails'] ?? array() ) as $e ) {
		if ( 'all' === $e['kind'] || ! empty( $e['test'] ) || in_array( $e['st'], array( 'off', 'sending', 'shared' ), true ) ) continue;
		if ( in_array( $e['st'], array( 'failed', 'unsure', 'bounced', 'rejected', 'spam' ), true ) ) { $strip[] = array( $e['date'], 'b' ); continue; }
		$got++; $split['cm'][0]++;
		if ( in_array( $e['st'], array( 'opened', 'proxy', 'clicked', 'replied' ), true ) ) { $op++; $split['cm'][1]++; }
		if ( $e['clicks'] ) $cl++;
		$strip[] = array( $e['date'], $e['clicks'] || 'replied' === $e['st'] ? 'c' : ( in_array( $e['st'], array( 'opened', 'proxy' ), true ) ? 'o' : ( in_array( $e['st'], array( 'maybe', 'prefetch' ), true ) ? 'm' : 'n' ) ) );
	}
	foreach ( (array) ( $p['mail']['events'] ?? array() ) as $x ) if ( empty( $x['maybe'] ) ) { $last[] = $x['at']; break; }
	foreach ( (array) ( $p['civimail'] ?? array() ) as $e ) {
		if ( 'bounced' === $e['st'] ) { $strip[] = array( $e['date'], 'b' ); continue; }
		$got++; $split['cv'][0]++;
		if ( $e['opens'] ) { $op++; $split['cv'][1]++; if ( $e['first_open'] ) $last[] = $e['first_open']; }
		if ( $e['clicks'] ) $cl++;
		$strip[] = array( $e['date'], $e['clicks'] ? 'c' : ( $e['opens'] ? 'o' : 'n' ) );
	}
	$wrote = (int) ( $p['gmail']['from_them'] ?? 0 );
	if ( ! empty( $p['gmail']['last_from'] ) ) $last[] = $p['gmail']['last_from'];
	$c = $p['civi'] ?? null;
	$evn = $c ? count( array_filter( (array) ( $c['events_all'] ?? array() ), function ( $x ) { return ! in_array( $x['status'], array( 'Cancelled', 'No-show', 'Rejected' ), true ); } ) ) : 0;
	$rsvp = $c ? count( array_filter( (array) ( $c['acts_all'] ?? array() ), function ( $x ) { return 'Website RSVP' === $x['type']; } ) ) : 0;
	$gifts = $c && ! empty( $c['gifts']['n'] ) ? (int) $c['gifts']['n'] : 0;
	rsort( $last );
	$lastAt = $last ? $last[0] : null;
	$days = $lastAt ? max( 0, ( time() - strtotime( $lastAt ) ) / DAY_IN_SECONDS ) : null;

	// small numbers are pulled toward everyone's average, so 1 of 1 doesn't read as "100%"
	$rate  = $got ? ( $op + 4 * $avg['open'] ) / ( $got + 4 ) : 0;
	$crate = $got ? ( $cl + 4 * $avg['click'] ) / ( $got + 4 ) : 0;
	$s  = $got ? min( 1, $rate / max( 0.85, $avg['open'] * 2 ) ) * 50 : 0;
	$s += $got ? min( 1, $crate / max( 0.12, $avg['click'] * 3 ) ) * 17 : 0;
	$s += min( 1, $wrote / 4 ) * 16;
	$s += null === $days ? 0 : ( $days <= 14 ? 17 : ( $days <= 45 ? 12 : ( $days <= 120 ? 7 : ( $days <= 365 ? 3 : 0 ) ) ) );
	$s = (int) round( $s );
	if ( ! $got && ! $wrote ) $label = array( 'new', 'Not enough yet' );
	elseif ( $s >= 70 ) $label = array( 'hi', 'Very active by email' );
	elseif ( $s >= 45 ) $label = array( 'ok', 'Active by email' );
	elseif ( $s >= 25 ) $label = array( 'mid', 'Some email activity' );
	elseif ( $s > 0 && ( $op || $wrote ) ) $label = array( 'lo', 'Little email activity' );
	else $label = array( 'no', 'No detected email activity' );
	usort( $strip, function ( $a, $b ) { return strcmp( (string) $b[0], (string) $a[0] ); } );
	return array( 'score' => $s, 'level' => $label[0], 'label' => $label[1], 'got' => $got, 'opened' => $op, 'clicked' => $cl,
		'rate' => $got ? round( $op / $got, 3 ) : null, 'avg' => round( $avg['open'], 3 ), 'wrote' => $wrote, 'you_wrote' => (int) ( $p['gmail']['to_them'] ?? 0 ),
		'split' => $split, 'events' => $evn, 'rsvps' => $rsvp, 'gifts' => $gifts, 'last' => $lastAt, 'strip' => array_reverse( array_slice( array_column( $strip, 1 ), 0, 24 ) ) );
}
