<?php
/**
 * Shabbat and Yom Tov times, worked out on the server.
 *   cbm_hold_until( 'send' | 'notify' | 'followup', $ts )   0 = fine at that moment, else the unix time when it is allowed again
 * It puts together:
 *   - the hours set by hand: no scheduled emails on Shabbat (schedule.php), quiet on Shabbat + quiet hours (extras.php), reminders never on Shabbat
 *   - the automatic mode (option cbm_jcal, off until a place is chosen): Jewish calendar + sunset at that place. From candle lighting before
 *     Shabbat or Yom Tov until after dark; days that follow each other (Yom Tov next to Shabbat) are one stretch.
 * The browser only shows what the server worked out: start-up data "hold" and GET /holds. The server checks again when it matters.
 * No PHP calendar extension needed.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- Jewish calendar. A day = days since 1970-01-01. ---------- */
/** Days from the start of the count to the new moon day of Tishrei, with the first postponements. */
function cbm_jc_elapsed( $y ) {
	$m = intdiv( 235 * $y - 234, 19 );
	$p = 12084 + 13753 * $m;
	$d = 29 * $m + intdiv( $p, 25920 );
	return ( 3 * ( $d + 1 ) ) % 7 < 3 ? $d + 1 : $d;
}
/** Rosh Hashana (1 Tishrei) of a Jewish year. */
function cbm_jc_rh( $y ) {
	static $c = array();
	if ( isset( $c[ $y ] ) ) return $c[ $y ];
	$a = cbm_jc_elapsed( $y - 1 ); $b = cbm_jc_elapsed( $y ); $n = cbm_jc_elapsed( $y + 1 );
	$fix = 356 === $n - $b ? 2 : ( 382 === $b - $a ? 1 : 0 );
	return $c[ $y ] = -2092590 + $b + $fix;
}
/** Yom Tov days without work in the Jewish years that touch one civil year: [ day => name ]. $il = one day, as in Israel. */
function cbm_jc_yomtov( $year, $il = false ) {
	$out = array();
	foreach ( array( $year + 3760, $year + 3761 ) as $y ) {
		$r = cbm_jc_rh( $y ); $p = cbm_jc_rh( $y + 1 ) - 163; // 15 Nissan is always 163 days before the next Rosh Hashana
		$out[ $r ] = $out[ $r + 1 ] = 'Rosh Hashana';
		$out[ $r + 9 ]  = 'Yom Kippur';
		$out[ $r + 14 ] = 'Sukkot'; if ( ! $il ) $out[ $r + 15 ] = 'Sukkot';
		$out[ $r + 21 ] = $il ? 'Simchat Torah' : 'Shemini Atzeret'; if ( ! $il ) $out[ $r + 22 ] = 'Simchat Torah';
		$out[ $p ] = 'Passover'; if ( ! $il ) $out[ $p + 1 ] = 'Passover';
		$out[ $p + 6 ] = 'Passover (last days)'; if ( ! $il ) $out[ $p + 7 ] = 'Passover (last days)';
		$out[ $p + 50 ] = 'Shavuot'; if ( ! $il ) $out[ $p + 51 ] = 'Shavuot';
	}
	ksort( $out );
	return $out;
}

/* ---------- the sun ---------- */
/** Sun at a moment: [ declination in radians, equation of time in minutes ] (NOAA formulas). */
function cbm_sun_at( $ts ) {
	$t = ( $ts / 86400 + 2440587.5 - 2451545 ) / 36525;
	$l = fmod( 280.46646 + $t * ( 36000.76983 + $t * 0.0003032 ), 360 );
	$m = deg2rad( 357.52911 + $t * ( 35999.05029 - 0.0001537 * $t ) );
	$e = 0.016708634 - $t * ( 0.000042037 + 0.0000001267 * $t );
	$c = sin( $m ) * ( 1.914602 - $t * ( 0.004817 + 0.000014 * $t ) ) + sin( 2 * $m ) * ( 0.019993 - 0.000101 * $t ) + sin( 3 * $m ) * 0.000289;
	$o = deg2rad( 125.04 - 1934.136 * $t );
	$lam = deg2rad( $l + $c - 0.00569 - 0.00478 * sin( $o ) );
	$eps = deg2rad( 23 + ( 26 + ( 21.448 - $t * ( 46.815 + $t * ( 0.00059 - $t * 0.001813 ) ) ) / 60 ) / 60 + 0.00256 * cos( $o ) );
	$dec = asin( sin( $eps ) * sin( $lam ) );
	$y = pow( tan( $eps / 2 ), 2 ); $L = deg2rad( $l );
	$q = 4 * rad2deg( $y * sin( 2 * $L ) - 2 * $e * sin( $m ) + 4 * $e * $y * sin( $m ) * cos( 2 * $L ) - 0.5 * $y * $y * sin( 4 * $L ) - 1.25 * $e * $e * sin( 2 * $m ) );
	return array( $dec, $q );
}
/** Sunset on a civil day at a place: [ ts, 'ok' ]; where the sun does not set or rise that day: [ ts of solar noon, 'up' | 'down' ].
 *  $below = degrees under the horizon (0.833 = sunset). */
function cbm_sunset( $day, $lat, $lon, DateTimeZone $tz, $below = 0.833 ) {
	$civil = ( new DateTime( gmdate( 'Y-m-d', $day * 86400 ) . ' 12:00:00', $tz ) )->getTimestamp();
	$noon  = function ( $q ) use ( $day, $lon, $civil ) { $n = $day * 86400 + 43200 - ( $lon * 4 + $q ) * 60; return $n + 86400 * round( ( $civil - $n ) / 86400 ); }; // the solar noon closest to noon on the clock (also next to the date line)
	$ts = $civil + 21600; $la = deg2rad( $lat );
	for ( $i = 0; $i < 4; $i++ ) {
		list( $dec, $q ) = cbm_sun_at( $ts );
		$cos = ( cos( deg2rad( 90 + $below ) ) - sin( $la ) * sin( $dec ) ) / ( cos( $la ) * cos( $dec ) );
		if ( $cos < -1 ) return array( (int) $noon( $q ), 'up' );
		if ( $cos > 1 ) return array( (int) $noon( $q ), 'down' );
		$ts = $noon( $q ) + rad2deg( acos( $cos ) ) * 240;
	}
	return array( (int) round( $ts ), 'ok' );
}

/* ---------- settings of the automatic mode (option cbm_jcal, for the whole app) ---------- */
function cbm_jcal_defs() {
	$bit = function ( $v ) { return $v ? 1 : 0; };
	$min = function ( $max ) { return function ( $v ) use ( $max ) { return max( 0, min( $max, (int) $v ) ); }; };
	$num = function ( $max ) { return function ( $v ) use ( $max ) { return is_numeric( $v ) && abs( (float) $v ) <= $max ? round( (float) $v, 4 ) : ''; }; };
	return array(
		'place'    => array( '', function ( $v ) { return mb_substr( trim( sanitize_text_field( (string) $v ) ), 0, 80 ); } ),
		'lat'      => array( '', $num( 89 ) ), 'lon' => array( '', $num( 180 ) ),
		'tz'       => array( '', function ( $v ) { return in_array( (string) $v, timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ? (string) $v : ''; } ),
		'il'       => array( 0, $bit ),
		'candle'   => array( 18, $min( 90 ) ), 'end' => array( 50, $min( 120 ) ),
		'dark'     => array( 1, $bit ), // and not before the sun is 8.5 degrees down (later than 50 minutes in summer and far north)
		'late'     => array( '', function ( $v ) { return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : ''; } ), // never over before this time on the clock
		'before'   => array( 0, $min( 240 ) ), 'after' => array( 0, $min( 720 ) ),
		'send'     => array( 0, $bit ), 'notify' => array( 0, $bit ), 'followup' => array( 0, $bit ),
	);
}
function cbm_jcal() {
	$o = get_option( 'cbm_jcal', array() );
	return array_merge( array_map( function ( $d ) { return $d[0]; }, cbm_jcal_defs() ), is_array( $o ) ? $o : array() );
}
function cbm_jcal_clean( $in, $o ) {
	foreach ( cbm_jcal_defs() as $k => $d ) if ( isset( $in[ $k ] ) ) $o[ $k ] = call_user_func( $d[1], $in[ $k ] );
	return $o;
}
function cbm_jcal_ready( $o ) { return '' !== $o['lat'] && '' !== $o['lon']; }
function cbm_jcal_tz( $o ) { try { return '' !== (string) $o['tz'] ? new DateTimeZone( $o['tz'] ) : wp_timezone(); } catch ( Exception $e ) { return wp_timezone(); } }

add_filter( 'cbm_settings', function ( $s ) { foreach ( cbm_jcal() as $k => $v ) $s[ 'jcal_' . $k ] = $v; return $s; } );
add_action( 'cbm_settings_save', function ( $in ) {
	$x = array();
	foreach ( cbm_jcal_defs() as $k => $d ) if ( isset( $in[ 'jcal_' . $k ] ) ) $x[ $k ] = $in[ 'jcal_' . $k ];
	if ( $x ) update_option( 'cbm_jcal', cbm_jcal_clean( $x, cbm_jcal() ), true );
} );

/* ---------- the stretches of Shabbat and Yom Tov ---------- */
/** Every stretch that ends after $from and starts before $to: [ [ start, end, name ], … ]. $o = settings (default: the saved ones). */
function cbm_jcal_windows( $from, $to, $o = null ) {
	$o = $o ? $o : cbm_jcal();
	if ( ! cbm_jcal_ready( $o ) ) return array();
	static $memo = array();
	$key = md5( wp_json_encode( $o ) . "$from|$to" . wp_timezone_string() );
	if ( isset( $memo[ $key ] ) ) return $memo[ $key ];
	$tz = cbm_jcal_tz( $o ); $lat = (float) $o['lat']; $lon = (float) $o['lon'];
	$a  = (int) floor( $from / 86400 ) - 6; $b = (int) floor( $to / 86400 ) + 3; // a stretch is at most three days
	$holy = array();
	for ( $y = (int) gmdate( 'Y', $a * 86400 ); $y <= (int) gmdate( 'Y', ( $b + 5 ) * 86400 ); $y++ ) $holy += cbm_jc_yomtov( $y, ! empty( $o['il'] ) );
	$sat = function ( $d ) { return 2 === $d % 7; }; // day 2 = Saturday, January 3, 1970
	while ( $sat( $a ) || isset( $holy[ $a ] ) ) $a--; // never start in the middle of one
	$out = array();
	for ( $d = $a; $d <= $b; $d++ ) {
		if ( ! $sat( $d ) && ! isset( $holy[ $d ] ) ) continue;
		$s = $d; $names = array();
		while ( $sat( $d ) || isset( $holy[ $d ] ) ) { if ( $sat( $d ) ) $names['Shabbat'] = 1; if ( isset( $holy[ $d ] ) ) $names[ $holy[ $d ] ] = 1; $d++; }
		list( $t1, $k1 ) = cbm_sunset( $s - 1, $lat, $lon, $tz );
		list( $t2, $k2 ) = cbm_sunset( $d - 1, $lat, $lon, $tz );
		// far north or south, when the sun does not set (or rise): on the safe side, from 6 hours after midday (midday in winter) until midnight
		if ( 'up' === $k1 ) $t1 += 21600;
		if ( 'ok' !== $k2 ) $t2 += 43200;
		$start = $t1 - 60 * ( (int) $o['candle'] + (int) $o['before'] );
		$end   = $t2 + 60 * (int) $o['end'];
		if ( ! empty( $o['dark'] ) && 'ok' === $k2 ) { list( $t3, $k3 ) = cbm_sunset( $d - 1, $lat, $lon, $tz, 8.5 ); $end = max( $end, 'ok' === $k3 ? $t3 : $t3 + 43200 ); }
		if ( '' !== (string) $o['late'] ) $end = max( $end, ( new DateTime( gmdate( 'Y-m-d', ( $d - 1 ) * 86400 ) . ' ' . $o['late'], $tz ) )->getTimestamp() );
		$end  += 60 * (int) $o['after'];
		$start = (int) ( floor( $start / 60 ) * 60 ); $end = (int) ( ceil( $end / 60 ) * 60 );
		if ( $end > $from && $start < $to ) $out[] = array( $start, $end, cbm_and( array_keys( $names ) ) );
	}
	return $memo[ $key ] = $out;
}
function cbm_and( $l ) { $z = array_pop( $l ); return $l ? implode( ', ', $l ) . ' and ' . $z : (string) $z; }

/* ---------- may it go now? ---------- */
/** The stretch set by hand (or the quiet hours) that this moment is in: [ start, end, name ], or null. */
function cbm_hold_hand( $kind, $ts ) {
	$d  = ( new DateTime( '@' . $ts ) )->setTimezone( wp_timezone() ); $w = (int) $d->format( 'w' ); $h = $d->format( 'H:i' );
	$at = function ( $days, $time ) use ( $d ) { $x = clone $d; $p = explode( ':', $time ); $x->modify( sprintf( '%+d day', $days ) )->setTime( (int) $p[0], (int) $p[1] ); return $x->getTimestamp(); };
	if ( 'send' === $kind ) {
		$o = cbm_shab();
		return $o['on'] && ( ( 5 === $w && $h >= $o['from'] ) || ( 6 === $w && $h < $o['to'] ) ) ? array( $at( 5 - $w, $o['from'] ), $at( 6 - $w, $o['to'] ), 'Shabbat' ) : null;
	}
	$shab = 6 === $w || ( 5 === $w && $h >= '15:00' );
	if ( 'followup' === $kind ) { // reminders: Friday 3 PM until Sunday 9 AM
		if ( 0 === $w && $h < '09:00' ) return array( $at( -2, '15:00' ), $at( 0, '09:00' ), 'Shabbat' );
		return $shab ? array( $at( 5 - $w, '15:00' ), $at( 7 - $w, '09:00' ), 'Shabbat' ) : null;
	}
	$q = cbm_quiet();
	if ( ! empty( $q['shabbat'] ) && $shab ) return array( $at( 5 - $w, '15:00' ), $at( 7 - $w, '00:00' ), 'Shabbat' );
	if ( empty( $q['on'] ) || $q['from'] === $q['to'] ) return null;
	if ( $q['from'] < $q['to'] ) return $h >= $q['from'] && $h < $q['to'] ? array( $at( 0, $q['from'] ), $at( 0, $q['to'] ), 'Quiet hours' ) : null;
	if ( $h >= $q['from'] ) return array( $at( 0, $q['from'] ), $at( 1, $q['to'] ), 'Quiet hours' );
	return $h < $q['to'] ? array( $at( -1, $q['from'] ), $at( 0, $q['to'] ), 'Quiet hours' ) : null;
}
/** What holds this moment: [ start, end, name ] of one stretch, or null. The automatic one first (it knows the name of the day). */
function cbm_hold_at( $kind, $ts ) {
	$o = cbm_jcal();
	if ( ! empty( $o[ $kind ] ) ) foreach ( cbm_jcal_windows( $ts, $ts + 1, $o ) as $x ) if ( $ts >= $x[0] && $ts < $x[1] ) return $x;
	return cbm_hold_hand( $kind, $ts );
}
/** 0 = allowed at that moment (default now), else the unix time when it is allowed again. $kind: send | notify | followup. */
function cbm_hold_until( $kind, $ts = null ) {
	$t0 = $t = null === $ts ? time() : (int) $ts;
	for ( $i = 0; $i < 30; $i++ ) { $x = cbm_hold_at( $kind, $t ); if ( ! $x || $x[1] <= $t ) break; $t = $x[1]; } // one stretch can run into the next
	return $t === $t0 ? 0 : $t;
}
/** "Shabbat, until Sat, Jan 2, 5:40 PM EST" for a moment that is held, '' when it is fine. */
function cbm_hold_words( $kind, $ts ) {
	$x = cbm_hold_at( $kind, $ts );
	return $x ? $x[2] . ', until ' . wp_date( 'D, M j, g:i A T', cbm_hold_until( $kind, $ts ) ) : '';
}
/** Everything held for one kind between two moments, for the browser: [ [ start, end, name ], … ] in order, overlaps joined. */
function cbm_holds( $kind, $from, $to ) {
	$o = cbm_jcal(); $l = ! empty( $o[ $kind ] ) ? cbm_jcal_windows( $from, $to, $o ) : array();
	$d = ( new DateTime( '@' . ( $from - 2 * DAY_IN_SECONDS ) ) )->setTimezone( wp_timezone() )->setTime( 23, 59 );
	for ( ; $d->getTimestamp() < $to + 2 * DAY_IN_SECONDS; $d->modify( '+1 day' ) ) { // by hand: Shabbat (quiet hours are every day, not listed here)
		if ( 5 !== (int) $d->format( 'w' ) ) continue;
		$x = cbm_hold_hand( $kind, $d->getTimestamp() );
		if ( $x && 'Shabbat' === $x[2] && $x[1] > $from && $x[0] < $to ) $l[] = $x;
	}
	usort( $l, function ( $a, $b ) { return $a[0] - $b[0]; } );
	$out = array();
	foreach ( $l as $x ) {
		$n = count( $out ) - 1;
		if ( $n >= 0 && $x[0] <= $out[ $n ][1] ) { $out[ $n ][1] = max( $out[ $n ][1], $x[1] ); if ( strlen( $x[2] ) > strlen( $out[ $n ][2] ) ) $out[ $n ][2] = $x[2]; }
		else $out[] = $x;
	}
	return $out;
}

/* ---------- for the browser ---------- */
function cbm_hold_boot( $weeks = 10 ) {
	$n = time(); $e = $n + $weeks * WEEK_IN_SECONDS;
	return array( 'tz' => wp_timezone_string(), 'to' => $e, 'send' => cbm_holds( 'send', $n, $e ), 'followup' => cbm_holds( 'followup', $n, $e ) );
}
add_filter( 'cbm_boot', function ( $b ) { $b['hold'] = cbm_hold_boot(); return $b; } );

add_action( 'rest_api_init', function () {
	$r = function ( $route, $cb ) { register_rest_route( 'cbmail/v1', $route, array( 'methods' => 'GET', 'callback' => $cb, 'permission_callback' => 'cbm_can' ) ); };
	$r( '/holds', 'cbm_jcal_r_holds' );
	$r( '/holds/check', function ( WP_REST_Request $req ) { // one moment: may it go, and if not, when
		$k  = in_array( $req['kind'], array( 'send', 'notify', 'followup' ), true ) ? (string) $req['kind'] : 'send';
		$ts = is_numeric( $req['at'] ) ? (int) $req['at'] : (int) strtotime( (string) $req['at'] );
		$u  = cbm_hold_until( $k, $ts ); $x = $u ? cbm_hold_at( $k, $ts ) : null;
		return array( 'until' => $u ? gmdate( 'c', $u ) : null, 'name' => $x ? $x[2] : '', 'words' => $u ? cbm_hold_words( $k, $ts ) : '' );
	} );
	$r( '/holds/places', 'cbm_jcal_places' );
} );
/** The next stretches of the automatic mode (with ?lat=…&lon=…: before saving) + what the app should show now. */
function cbm_jcal_r_holds( WP_REST_Request $req ) {
	$in = array(); foreach ( cbm_jcal_defs() as $k => $d ) if ( null !== $req[ $k ] ) $in[ $k ] = $req[ $k ];
	$o  = cbm_jcal_clean( $in, cbm_jcal() ); $tz = cbm_jcal_tz( $o ); $n = time();
	$f  = function ( $t ) use ( $tz ) { return wp_date( 'D, M j, g:i A', $t, $tz ); };
	$w  = (int) $req['weeks'];
	return array( 'ready' => cbm_jcal_ready( $o ), 'tz' => $tz->getName(), 'abbr' => wp_date( 'T', $n, $tz ), 'hold' => cbm_hold_boot(),
		'next' => array_map( function ( $x ) use ( $f ) { return array( 'name' => $x[2], 'start' => gmdate( 'c', $x[0] ), 'end' => gmdate( 'c', $x[1] ), 'from' => $f( $x[0] ), 'until' => $f( $x[1] ) ); },
			cbm_jcal_windows( $n, $n + max( 1, min( 54, $w ? $w : 6 ) ) * WEEK_IN_SECONDS, $o ) ) );
}

/** Cities for the picker: [ [ name, lat, lon, time zone, candle lighting minutes (0 = 18), Israel ], … ]. Any other place: by its coordinates. */
function cbm_jcal_places() {
	$z = array( 'E' => 'America/New_York', 'C' => 'America/Chicago', 'M' => 'America/Denver', 'P' => 'America/Los_Angeles', 'T' => 'America/Toronto', 'I' => 'Asia/Jerusalem' );
	$out = array();
	foreach ( explode( ';', 'New York, NY|40.71|-74.01|E;Brooklyn, NY|40.67|-73.94|E;Buffalo, NY|42.89|-78.88|E;Rochester, NY|43.16|-77.61|E;Syracuse, NY|43.05|-76.15|E;Ithaca, NY|42.44|-76.50|E;Binghamton, NY|42.10|-75.91|E;Albany, NY|42.65|-73.75|E;Monsey, NY|41.11|-74.07|E;Great Neck, NY|40.80|-73.73|E;Stony Brook, NY|40.92|-73.14|E;Newark, NJ|40.74|-74.17|E;Morristown, NJ|40.80|-74.48|E;Lakewood, NJ|40.10|-74.22|E;Cherry Hill, NJ|39.93|-75.03|E;Philadelphia, PA|39.95|-75.17|E;Pittsburgh, PA|40.44|-80.00|E;Harrisburg, PA|40.27|-76.88|E;State College, PA|40.79|-77.86|E;Erie, PA|42.13|-80.09|E;Boston, MA|42.36|-71.06|E;Worcester, MA|42.26|-71.80|E;Providence, RI|41.82|-71.41|E;Hartford, CT|41.77|-72.68|E;New Haven, CT|41.31|-72.92|E;Stamford, CT|41.05|-73.54|E;Burlington, VT|44.48|-73.21|E;Manchester, NH|42.99|-71.46|E;Portland, ME|43.66|-70.26|E;Wilmington, DE|39.75|-75.55|E;Baltimore, MD|39.29|-76.61|E;Rockville, MD|39.08|-77.15|E;Washington, DC|38.91|-77.04|E;Richmond, VA|37.54|-77.44|E;Norfolk, VA|36.85|-76.29|E;Morgantown, WV|39.63|-79.96|E;Raleigh, NC|35.78|-78.64|E;Charlotte, NC|35.23|-80.84|E;Charleston, SC|32.78|-79.93|E;Atlanta, GA|33.75|-84.39|E;Savannah, GA|32.08|-81.09|E;Jacksonville, FL|30.33|-81.66|E;Orlando, FL|28.54|-81.38|E;Tampa, FL|27.95|-82.46|E;Sarasota, FL|27.34|-82.53|E;Naples, FL|26.14|-81.79|E;Boca Raton, FL|26.37|-80.10|E;Fort Lauderdale, FL|26.12|-80.14|E;Miami, FL|25.76|-80.19|E;Cleveland, OH|41.50|-81.69|E;Columbus, OH|39.96|-83.00|E;Cincinnati, OH|39.10|-84.51|E;Toledo, OH|41.65|-83.54|E;Detroit, MI|42.33|-83.05|America/Detroit;Ann Arbor, MI|42.28|-83.74|America/Detroit;Grand Rapids, MI|42.96|-85.67|America/Detroit;Indianapolis, IN|39.77|-86.16|America/Indiana/Indianapolis;Louisville, KY|38.25|-85.76|America/Kentucky/Louisville;Lexington, KY|38.04|-84.50|E;Nashville, TN|36.16|-86.78|C;Memphis, TN|35.15|-90.05|C;Knoxville, TN|35.96|-83.92|E;Birmingham, AL|33.52|-86.80|C;New Orleans, LA|29.95|-90.07|C;Little Rock, AR|34.75|-92.29|C;Jackson, MS|32.30|-90.18|C;Chicago, IL|41.88|-87.63|C;Champaign, IL|40.12|-88.24|C;Milwaukee, WI|43.04|-87.91|C;Madison, WI|43.07|-89.40|C;Minneapolis, MN|44.98|-93.27|C;Saint Paul, MN|44.95|-93.09|C;Des Moines, IA|41.59|-93.62|C;Iowa City, IA|41.66|-91.53|C;St. Louis, MO|38.63|-90.20|C;Kansas City, MO|39.10|-94.58|C;Overland Park, KS|38.98|-94.67|C;Omaha, NE|41.26|-95.93|C;Oklahoma City, OK|35.47|-97.52|C;Tulsa, OK|36.15|-95.99|C;Fargo, ND|46.88|-96.79|C;Sioux Falls, SD|43.54|-96.73|C;Houston, TX|29.76|-95.37|C;Dallas, TX|32.78|-96.80|C;Austin, TX|30.27|-97.74|C;San Antonio, TX|29.42|-98.49|C;El Paso, TX|31.76|-106.49|M;Denver, CO|39.74|-104.99|M;Boulder, CO|40.01|-105.27|M;Aspen, CO|39.19|-106.82|M;Albuquerque, NM|35.08|-106.65|M;Santa Fe, NM|35.69|-105.94|M;Phoenix, AZ|33.45|-112.07|America/Phoenix;Tucson, AZ|32.22|-110.97|America/Phoenix;Salt Lake City, UT|40.76|-111.89|M;Boise, ID|43.62|-116.20|America/Boise;Bozeman, MT|45.68|-111.04|M;Jackson, WY|43.48|-110.76|M;Las Vegas, NV|36.17|-115.14|P;Reno, NV|39.53|-119.81|P;Los Angeles, CA|34.05|-118.24|P;San Diego, CA|32.72|-117.16|P;Irvine, CA|33.68|-117.83|P;Palm Springs, CA|33.83|-116.55|P;Santa Barbara, CA|34.42|-119.70|P;San Francisco, CA|37.77|-122.42|P;Oakland, CA|37.80|-122.27|P;Palo Alto, CA|37.44|-122.14|P;San Jose, CA|37.34|-121.89|P;Sacramento, CA|38.58|-121.49|P;Fresno, CA|36.74|-119.79|P;Portland, OR|45.52|-122.68|P;Eugene, OR|44.05|-123.09|P;Seattle, WA|47.61|-122.33|P;Spokane, WA|47.66|-117.43|P;Anchorage, AK|61.22|-149.90|America/Anchorage;Honolulu, HI|21.31|-157.86|Pacific/Honolulu;San Juan, Puerto Rico|18.47|-66.11|America/Puerto_Rico;Toronto, Canada|43.65|-79.38|T;Hamilton, Canada|43.26|-79.87|T;Niagara Falls, Canada|43.09|-79.08|T;Ottawa, Canada|45.42|-75.70|T;Montreal, Canada|45.50|-73.57|T;Halifax, Canada|44.65|-63.58|America/Halifax;Winnipeg, Canada|49.90|-97.14|America/Winnipeg;Calgary, Canada|51.05|-114.07|America/Edmonton;Edmonton, Canada|53.55|-113.49|America/Edmonton;Vancouver, Canada|49.28|-123.12|America/Vancouver;Jerusalem, Israel|31.77|35.21|I|40|1;Tel Aviv, Israel|32.08|34.78|I||1;Kfar Chabad, Israel|31.99|34.85|I||1;Haifa, Israel|32.79|34.99|I||1;Beersheba, Israel|31.25|34.79|I||1;Tzfat, Israel|32.96|35.50|I||1;Netanya, Israel|32.33|34.86|I||1;Eilat, Israel|29.56|34.95|I||1;London, England|51.51|-0.13|Europe/London;Manchester, England|53.48|-2.24|Europe/London;Leeds, England|53.80|-1.55|Europe/London;Edinburgh, Scotland|55.95|-3.19|Europe/London;Glasgow, Scotland|55.86|-4.25|Europe/London;Dublin, Ireland|53.35|-6.26|Europe/Dublin;Paris, France|48.86|2.35|Europe/Paris;Lyon, France|45.76|4.84|Europe/Paris;Marseille, France|43.30|5.37|Europe/Paris;Nice, France|43.70|7.27|Europe/Paris;Strasbourg, France|48.57|7.75|Europe/Paris;Brussels, Belgium|50.85|4.35|Europe/Brussels;Antwerp, Belgium|51.22|4.40|Europe/Brussels;Amsterdam, Netherlands|52.37|4.90|Europe/Amsterdam;Berlin, Germany|52.52|13.41|Europe/Berlin;Frankfurt, Germany|50.11|8.68|Europe/Berlin;Munich, Germany|48.14|11.58|Europe/Berlin;Zurich, Switzerland|47.37|8.54|Europe/Zurich;Geneva, Switzerland|46.20|6.14|Europe/Zurich;Vienna, Austria|48.21|16.37|Europe/Vienna;Prague, Czech Republic|50.08|14.44|Europe/Prague;Budapest, Hungary|47.50|19.04|Europe/Budapest;Warsaw, Poland|52.23|21.01|Europe/Warsaw;Krakow, Poland|50.06|19.94|Europe/Warsaw;Rome, Italy|41.90|12.50|Europe/Rome;Milan, Italy|45.46|9.19|Europe/Rome;Venice, Italy|45.44|12.32|Europe/Rome;Madrid, Spain|40.42|-3.70|Europe/Madrid;Barcelona, Spain|41.39|2.17|Europe/Madrid;Lisbon, Portugal|38.72|-9.14|Europe/Lisbon;Athens, Greece|37.98|23.73|Europe/Athens;Copenhagen, Denmark|55.68|12.57|Europe/Copenhagen;Stockholm, Sweden|59.33|18.07|Europe/Stockholm;Oslo, Norway|59.91|10.75|Europe/Oslo;Helsinki, Finland|60.17|24.94|Europe/Helsinki;Tromso, Norway|69.65|18.96|Europe/Oslo;Reykjavik, Iceland|64.15|-21.94|Atlantic/Reykjavik;Riga, Latvia|56.95|24.11|Europe/Riga;Vilnius, Lithuania|54.69|25.28|Europe/Vilnius;Kyiv, Ukraine|50.45|30.52|Europe/Kiev;Odesa, Ukraine|46.48|30.72|Europe/Kiev;Dnipro, Ukraine|48.46|35.05|Europe/Kiev;Moscow, Russia|55.76|37.62|Europe/Moscow;Saint Petersburg, Russia|59.93|30.34|Europe/Moscow;Istanbul, Turkey|41.01|28.98|Europe/Istanbul;Dubai, UAE|25.20|55.27|Asia/Dubai;Mumbai, India|19.08|72.88|Asia/Kolkata;Bangkok, Thailand|13.76|100.50|Asia/Bangkok;Singapore|1.35|103.82|Asia/Singapore;Hong Kong|22.32|114.17|Asia/Hong_Kong;Shanghai, China|31.23|121.47|Asia/Shanghai;Beijing, China|39.90|116.41|Asia/Shanghai;Tokyo, Japan|35.68|139.69|Asia/Tokyo;Seoul, South Korea|37.57|126.98|Asia/Seoul;Sydney, Australia|-33.87|151.21|Australia/Sydney;Melbourne, Australia|-37.81|144.96|Australia/Melbourne;Brisbane, Australia|-27.47|153.03|Australia/Brisbane;Perth, Australia|-31.95|115.86|Australia/Perth;Adelaide, Australia|-34.93|138.60|Australia/Adelaide;Auckland, New Zealand|-36.85|174.76|Pacific/Auckland;Johannesburg, South Africa|-26.20|28.05|Africa/Johannesburg;Cape Town, South Africa|-33.92|18.42|Africa/Johannesburg;Mexico City, Mexico|19.43|-99.13|America/Mexico_City;Cancun, Mexico|21.16|-86.85|America/Cancun;Panama City, Panama|8.98|-79.52|America/Panama;San Jose, Costa Rica|9.93|-84.08|America/Costa_Rica;Bogota, Colombia|4.71|-74.07|America/Bogota;Lima, Peru|-12.05|-77.04|America/Lima;Santiago, Chile|-33.45|-70.67|America/Santiago;Buenos Aires, Argentina|-34.60|-58.38|America/Argentina/Buenos_Aires;Montevideo, Uruguay|-34.90|-56.16|America/Montevideo;Sao Paulo, Brazil|-23.55|-46.63|America/Sao_Paulo;Rio de Janeiro, Brazil|-22.91|-43.17|America/Sao_Paulo' ) as $l ) {
		$p = explode( '|', $l );
		$out[] = array( $p[0], (float) $p[1], (float) $p[2], $z[ $p[3] ] ?? $p[3], (int) ( $p[4] ?? 0 ), (int) ( $p[5] ?? 0 ) );
	}
	return $out;
}
