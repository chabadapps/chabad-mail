<?php
/**
 * Google Postmaster Tools (optional, read only): how Gmail itself sees your domain. Postmaster Tools API v2.
 * Uses the same Google sign-in key as Gmail (gmail.php) with one extra permission that is asked for only when an administrator connects it here.
 * Google's service has: spam rate, authentication, encryption, delivery errors, and whether you meet the sender rules. The current version has
 * no domain or IP reputation, so the app says that instead of inventing one. Few emails to Gmail = no numbers from Google.
 * Setup: verify the domain at postmaster.google.com, and switch on "Gmail Postmaster Tools API" in the Google Cloud project.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'CBM_PM_API' ) ) define( 'CBM_PM_API', 'https://gmailpostmastertools.googleapis.com/v2/' );
define( 'CBM_PM_SCOPE', 'https://www.googleapis.com/auth/postmaster.traffic.readonly' );

function cbm_pm() { $o = get_option( 'cbm_pm', array() ); return is_array( $o ) ? $o : array(); }
function cbm_pm_on() { return ! empty( cbm_pm()['rt'] ); }

/* ---------- connect ---------- */
// from the app's own address there is no website sign-in, so the button is a signed, timed link to the website
function cbm_pm_sig( $uid, $t ) { return hash_hmac( 'sha256', "pmconnect|$uid|$t", wp_salt( 'auth' ) ); }
function cbm_pm_url() {
	$u = get_current_user_id(); $t = time();
	return add_query_arg( array( 'action' => 'cbm_pmconnect', 'u' => $u, 't' => $t, 's' => cbm_pm_sig( $u, $t ) ), admin_url( 'admin-post.php' ) );
}
add_action( 'admin_post_cbm_pmconnect', function () {
	$u = (int) ( $_GET['u'] ?? 0 ); $t = (int) ( $_GET['t'] ?? 0 );
	if ( ! current_user_can( 'manage_options' ) || get_current_user_id() !== $u || abs( time() - $t ) > 6 * HOUR_IN_SECONDS || ! hash_equals( cbm_pm_sig( $u, $t ), (string) wp_unslash( $_GET['s'] ?? '' ) ) ) wp_die( 'This link has expired. Go back and press Connect again.' );
	list( $cid ) = cbm_g_client();
	if ( ! $cid ) wp_die( 'Add your Google sign-in key first: Settings → Chabad Mail.' );
	$state = 'cbmpm_' . wp_generate_password( 24, false );
	set_transient( 'cbm_gstate_' . $state, $u, 15 * MINUTE_IN_SECONDS );
	wp_redirect( 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( array( 'client_id' => $cid, 'redirect_uri' => cbm_g_redirect(), 'response_type' => 'code', 'scope' => CBM_PM_SCOPE, 'access_type' => 'offline', 'prompt' => 'consent select_account', 'include_granted_scopes' => 'false', 'state' => $state ), '', '&', PHP_QUERY_RFC3986 ) );
	exit;
} );
add_action( 'admin_init', function () {
	$state = preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $_GET['state'] ?? '' ) );
	if ( ! in_array( ( $_GET['page'] ?? '' ), array( 'postman', 'cbm-google' ), true ) || 0 !== strpos( $state, 'cbmpm_' ) ) return;
	$u = (int) get_transient( 'cbm_gstate_' . $state ); delete_transient( 'cbm_gstate_' . $state );
	$go = function ( $m ) { wp_safe_redirect( add_query_arg( 'cbm_g', rawurlencode( $m ), home_url( '/mail' ) ) ); exit; };
	if ( ! $u || get_current_user_id() !== $u || ! current_user_can( 'manage_options' ) ) $go( 'The Google sign-in expired. Please try again.' );
	if ( ! empty( $_GET['error'] ) ) $go( 'Google said: ' . sanitize_text_field( wp_unslash( $_GET['error'] ) ) );
	list( $cid, $sec ) = cbm_g_client();
	$r = wp_remote_post( CBM_G_TOKEN_URL, array( 'timeout' => 20, 'body' => array( 'code' => sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) ), 'client_id' => $cid, 'client_secret' => $sec, 'redirect_uri' => cbm_g_redirect(), 'grant_type' => 'authorization_code' ) ) );
	$d = is_wp_error( $r ) ? array() : (array) json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $d['refresh_token'] ) || false === strpos( (string) ( $d['scope'] ?? '' ), 'postmaster' ) ) $go( 'Google did not give access to Postmaster Tools. Please try again and allow it.' );
	update_option( 'cbm_pm', array( 'rt' => cbm_g_enc( $d['refresh_token'] ), 'added' => time(), 'data' => array() ), false );
	delete_transient( 'cbm_pm_at' );
	wp_schedule_single_event( time() + 5, 'cbm_pm_first' );
	$go( 'Google Postmaster Tools is connected. See Settings → Sender health.' );
}, -1 );
add_action( 'cbm_pm_first', 'cbm_pm_refresh' );

/* ---------- reading ---------- */
function cbm_pm_token() {
	$tk = get_transient( 'cbm_pm_at' ); if ( $tk ) return $tk;
	list( $cid, $sec ) = cbm_g_client(); $o = cbm_pm();
	$r = wp_remote_post( CBM_G_TOKEN_URL, array( 'timeout' => 15, 'body' => array( 'client_id' => $cid, 'client_secret' => $sec, 'refresh_token' => cbm_g_dec( $o['rt'] ?? '' ), 'grant_type' => 'refresh_token' ) ) );
	$d = is_wp_error( $r ) ? array() : (array) json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $d['access_token'] ) ) return new WP_Error( 'cbm', 'The Google connection stopped working. Connect Postmaster Tools again.' );
	set_transient( 'cbm_pm_at', $d['access_token'], max( 60, (int) ( $d['expires_in'] ?? 3600 ) - 120 ) );
	return $d['access_token'];
}
function cbm_pm_call( $method, $path, $body = null ) {
	$tk = cbm_pm_token(); if ( is_wp_error( $tk ) ) return $tk;
	$r = wp_remote_request( CBM_PM_API . $path, array( 'method' => $method, 'timeout' => 15, 'headers' => array( 'Authorization' => 'Bearer ' . $tk, 'Content-Type' => 'application/json' ), 'body' => null === $body ? null : wp_json_encode( $body ) ) );
	if ( is_wp_error( $r ) ) return $r;
	$c = (int) wp_remote_retrieve_response_code( $r ); $d = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( $c < 400 ) return is_array( $d ) ? $d : array();
	$m = (string) ( $d['error']['message'] ?? '' );
	if ( 403 === $c && preg_match( '/has not been used|is disabled|SERVICE_DISABLED/i', $m . wp_json_encode( $d ) ) ) return new WP_Error( 'cbm_api', 'Switch on “Gmail Postmaster Tools API” in your Google Cloud project, then try again.' );
	if ( 403 === $c || 404 === $c ) return new WP_Error( 'cbm_domain', 'This domain is not verified in Postmaster Tools for the connected Google account. Add it at postmaster.google.com.' );
	return new WP_Error( 'cbm', 'Google: ' . ( $m ? $m : 'error ' . $c ) );
}
/** Read every sending domain once a day into option cbm_pm['data'][domain]. */
function cbm_pm_refresh() {
	if ( ! cbm_pm_on() ) return;
	$o = cbm_pm(); $data = array();
	$d = function ( $ago ) { $t = time() - $ago * DAY_IN_SECONDS; return array( 'year' => (int) gmdate( 'Y', $t ), 'month' => (int) gmdate( 'n', $t ), 'day' => (int) gmdate( 'j', $t ) ); };
	$def = function ( $n, $m, $f = '' ) { return array( 'name' => $n, 'baseMetric' => array( 'standardMetric' => $m ) ) + ( '' !== $f ? array( 'filter' => $f ) : array() ); };
	foreach ( cbm_health_domains() as $dom ) {
		if ( preg_match( '/^(gmail|googlemail)\.com$/', $dom ) ) continue;
		$x = array( 'at' => time(), 'error' => '', 'days' => array(), 'rules' => array() );
		$c = cbm_pm_call( 'GET', 'domains/' . rawurlencode( $dom ) . '/complianceStatus' );
		if ( is_wp_error( $c ) ) { $x['error'] = $c->get_error_message(); $data[ $dom ] = $x; continue; }
		$k = (array) ( $c['subdomainComplianceData'] ?? ( $c['complianceData'] ?? array() ) );
		foreach ( (array) ( $k['rowData'] ?? array() ) as $r ) $x['rules'][ (string) ( $r['requirement'] ?? '' ) ] = (string) ( $r['status']['status'] ?? '' );
		foreach ( array( 'oneClickUnsubscribeVerdict' => 'ONE_CLICK_UNSUBSCRIBE', 'honorUnsubscribeVerdict' => 'HONOR_UNSUBSCRIBE' ) as $kk => $n ) if ( ! empty( $k[ $kk ]['status']['status'] ) ) $x['rules'][ $n ] = (string) $k[ $kk ]['status']['status'];
		$q = array( 'timeQuery' => array( 'dateRanges' => array( 'dateRanges' => array( array( 'start' => $d( 60 ), 'end' => $d( 1 ) ) ) ) ), 'aggregationGranularity' => 'DAILY', 'pageSize' => 200, 'metricDefinitions' => array(
			$def( 'spam', 'SPAM_RATE' ), $def( 'spf', 'AUTH_SUCCESS_RATE', 'auth_type = "spf"' ), $def( 'dkim', 'AUTH_SUCCESS_RATE', 'auth_type = "dkim"' ), $def( 'dmarc', 'AUTH_SUCCESS_RATE', 'auth_type = "dmarc"' ),
			$def( 'tls', 'TLS_ENCRYPTION_RATE', 'traffic_direction = "inbound"' ), $def( 'reject', 'DELIVERY_ERROR_RATE', 'error_type = "reject"' ), $def( 'temp', 'DELIVERY_ERROR_RATE', 'error_type = "temp_fail"' ) ) );
		for ( $pg = 0; $pg < 5; $pg++ ) {
			$s = cbm_pm_call( 'POST', 'domains/' . rawurlencode( $dom ) . '/domainStats:query', $q );
			if ( is_wp_error( $s ) ) { $x['error'] = $s->get_error_message(); break; }
			foreach ( (array) ( $s['domainStats'] ?? array() ) as $r ) {
				$v = (array) ( $r['value'] ?? array() ); $v = $v['doubleValue'] ?? ( $v['floatValue'] ?? ( $v['intValue'] ?? null ) ); $a = (array) ( $r['date'] ?? array() );
				if ( null === $v || empty( $a['year'] ) || ! in_array( $r['metric'] ?? '', array( 'spam', 'spf', 'dkim', 'dmarc', 'tls', 'reject', 'temp' ), true ) ) continue;
				$x['days'][ sprintf( '%04d-%02d-%02d', $a['year'], $a['month'] ?? 0, $a['day'] ?? 0 ) ][ $r['metric'] ] = round( (float) $v, 6 );
			}
			if ( empty( $s['nextPageToken'] ) ) break;
			$q['pageToken'] = $s['nextPageToken'];
		}
		ksort( $x['days'] ); $data[ $dom ] = $x;
	}
	$o['data'] = $data; $o['at'] = time();
	update_option( 'cbm_pm', $o, false );
}
/** For the screen: per domain [ domain, status, text, spam (latest), spam_day, days, rules ]. Google advises below 0.10% spam, never 0.30%. */
function cbm_pm_view() {
	$o = cbm_pm(); $out = array();
	$w = array( 'SPF' => 'SPF', 'DKIM' => 'DKIM', 'SPF_AND_DKIM' => 'SPF and DKIM', 'DMARC_POLICY' => 'DMARC record', 'DMARC_ALIGNMENT' => 'From address matches', 'MESSAGE_FORMATTING' => 'Message format', 'DNS_RECORDS' => 'Forward and reverse DNS', 'ENCRYPTION' => 'Encryption', 'USER_REPORTED_SPAM_RATE' => 'Spam reports', 'ONE_CLICK_UNSUBSCRIBE' => 'One-click unsubscribe', 'HONOR_UNSUBSCRIBE' => 'Unsubscribes honored' );
	foreach ( (array) ( $o['data'] ?? array() ) as $dom => $x ) {
		$days = array(); foreach ( (array) $x['days'] as $k => $v ) $days[] = array( 'd' => $k ) + $v;
		$sp = array_values( array_filter( $days, function ( $v ) { return isset( $v['spam'] ); } ) ); $last = $sp ? end( $sp ) : null; $max = $sp ? max( array_column( array_slice( $sp, -14 ), 'spam' ) ) : null;
		$rules = array(); $need = array();
		foreach ( (array) $x['rules'] as $k => $v ) if ( isset( $w[ $k ] ) ) { $rules[] = array( $w[ $k ], 'COMPLIANT' === $v ? 'ok' : ( 'NEEDS_WORK' === $v ? 'bad' : '' ) ); if ( 'NEEDS_WORK' === $v ) $need[] = $w[ $k ]; }
		if ( $x['error'] ) { $st = 'config'; $tx = $x['error']; }
		elseif ( null !== $max && $max >= 0.003 ) { $st = 'attention'; $tx = 'Too many Gmail users reported your email as spam: ' . round( $max * 100, 2 ) . '% on the worst recent day. Google says never to reach 0.30%. Pause mailings, and write only to people who want them.'; }
		elseif ( null !== $max && $max >= 0.001 ) { $st = 'attention'; $tx = 'Spam reports reached ' . round( $max * 100, 2 ) . '% on the worst recent day. Google advises staying below 0.10%.'; }
		elseif ( $need ) { $st = 'attention'; $tx = 'Google says this needs work: ' . implode( ', ', $need ) . '.'; }
		elseif ( $last ) { $st = 'healthy'; $tx = 'Spam reports are below Google’s advice of 0.10%.'; }
		else { $st = 'nodata'; $tx = 'Google shows no numbers for this domain. It only does that when enough email goes to Gmail users, so this is normal for a small sender.'; }
		$out[] = array( 'domain' => $dom, 'status' => $st, 'text' => $tx, 'spam' => $last['spam'] ?? null, 'spam_day' => $last['d'] ?? '', 'days' => array_slice( $days, -60 ), 'rules' => $rules, 'at' => (int) $x['at'] );
	}
	return array( 'on' => cbm_pm_on(), 'key' => '' !== cbm_g_client()[0], 'connect' => cbm_pm_url(), 'domains' => $out, 'at' => (int) ( $o['at'] ?? 0 ) );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'cbmail/v1', '/postmaster', array( 'methods' => 'POST', 'permission_callback' => function () { return cbm_can() && current_user_can( 'manage_options' ); }, 'callback' => function ( WP_REST_Request $q ) {
		if ( 'off' === (string) $q['do'] ) {
			$o = cbm_pm(); if ( ! empty( $o['rt'] ) ) wp_remote_post( CBM_G_REVOKE_URL, array( 'timeout' => 10, 'body' => array( 'token' => cbm_g_dec( $o['rt'] ) ) ) );
			delete_option( 'cbm_pm' ); delete_transient( 'cbm_pm_at' );
		} else cbm_pm_refresh();
		return cbm_pm_view();
	} ) );
} );
