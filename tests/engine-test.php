<?php
/**
 * Tests for the tracking engine with made-up requests. Only for a TEST copy (standalone), never a live one: it adds and
 * removes emails and events. Nothing is sent and no outside address is asked.
 *   php tests/engine-test.php /path/to/test-copy            (the folder with config.php; its database name must start with t_)
 */
if ( 'cli' !== PHP_SAPI ) exit;
$run = realpath( $argv[1] ?? '.' );
if ( ! $run || ! preg_match( "/define\('DB_NAME','t_/", (string) @file_get_contents( "$run/config.php" ) ) ) exit( "Give the folder of a test copy (database name t_…).\n" );
$_SERVER['REQUEST_URI'] = '/cron.php'; $_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
define( 'CBM_SA_DIR', $run ); define( 'CBM_SA_CRON', true ); define( 'CBM_SA_PLUGIN', "$run/cb-mail" );
require "$run/sa/boot.php";
global $wpdb; $t = cbm_t(); $bad = 0; $n = 0;
$ok = function ( $what, $is, $want ) use ( &$bad, &$n ) { $n++; $good = is_array( $want ) ? in_array( $is, $want, true ) : $is === $want; if ( ! $good ) $bad++; echo $good ? '  ok   ' : '  FAIL ', $what, $good ? '' : '   got ' . var_export( $is, true ) . ', wanted ' . json_encode( $want ), "\n"; };
$batches = array();
$batch = function ( $o = array() ) use ( $t, &$batches ) { global $wpdb; $wpdb->insert( $t['b'], $o + array( 'from_header' => 'x@example.org', 'subject' => 'Engine test', 'body_html' => '', 'attachments' => '[]', 'links' => json_encode( array( 'https://a.example/1', 'https://a.example/2', 'https://a.example/3', 'https://a.example/4', 'https://a.example/5', 'https://a.example/6', 'https://a.example/7', 'https://aka.ms/LearnAboutSenderIdentification' ) ), 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 7200 ) ) ); return $batches[] = (int) $wpdb->insert_id; };
// $acc = seconds ago the provider accepted this person's copy; the batch itself is always older
$msg = function ( $email = 'david@example.org', $acc = 3600, $b = 0 ) use ( $t, $batch ) { global $wpdb; $b = $b ?: $batch(); $wpdb->insert( $t['m'], array( 'batch_id' => $b, 'token' => wp_generate_password( 20, false ), 'email' => $email, 'name' => 'Test', 'sent_at' => gmdate( 'Y-m-d H:i:s', time() - $acc - 1 ), 'submitted_at' => gmdate( 'Y-m-d H:i:s', time() - $acc - 1 ), 'accepted_at' => gmdate( 'Y-m-d H:i:s', time() - $acc ) ) ); return array( (int) $wpdb->insert_id, $acc, $b ); };
$CH = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
$IP = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Mobile/15E148 Safari/604.1';
$MAIL = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';
$GP = 'Mozilla/5.0 (Windows NT 5.1; rv:11.0) Gecko Firefox/11.0 (via ggpht.com GoogleImageProxy)';
$GPRE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/42.0.2311.135 Safari/537.36 Edge/12.246 Mozilla/5.0';
$HOME = array( 'ip' => '67.20.1.2', 'host' => 'cpe-67-20-1-2.buffalo.res.rr.com', 'asn' => 20115, 'isp' => 'Spectrum', 'lang' => 'en-US' );
$HOME2 = array( 'ip' => '67.20.9.9' ) + $HOME;
$GOOG = array( 'ip' => '66.249.84.1', 'host' => 'google-proxy-66-249-84-1.google.com', 'asn' => 15169, 'isp' => 'Google' );
$APPLE = array( 'ip' => '172.225.10.4', 'host' => '', 'asn' => 36183, 'isp' => 'iCloud Private Relay (Akamai)' );
$AZ = array( 'ip' => '40.94.1.2', 'host' => '', 'asn' => 8075, 'isp' => 'Microsoft' );
$AWS = array( 'ip' => '3.80.1.2', 'host' => 'ec2-3-80-1-2.compute-1.amazonaws.com', 'asn' => 14618, 'isp' => 'Amazon AWS' );
$NAV = array( 'hdr' => '{"mode":"navigate","dest":"document","user":"?1","tls":1}' );
$ev = function ( $m, $type, $sec, $ua, $net = array(), $x = array() ) use ( $t ) { global $wpdb; // $sec = seconds after acceptance
	$wpdb->insert( $t['e'], $x + $net + array( 'msg_id' => $m[0], 'type' => $type, 'link_index' => 'click' === $type ? 0 : null, 'url' => 'click' === $type ? 'https://a.example/1' : null, 'ua' => $ua, 'method' => 'GET', 'final' => 0, 'created_at' => gmdate( 'Y-m-d H:i:s', time() - $m[1] + $sec ) ) ); return (int) $wpdb->insert_id; };
$cls = function ( $id ) { return cbm_judge( cbm_event_full( $id ) )[2]; };
$row = function ( $m ) use ( $t ) { global $wpdb; return $wpdb->get_row( "SELECT * FROM {$t['m']} WHERE id = {$m[0]}", ARRAY_A ); };
$link = function ( $i ) { return array( 'link_index' => $i, 'url' => 'https://a.example/' . ( $i + 1 ) ); };

echo "Mail systems\n";
$ok( 'Gmail image proxy is a proxy open, not a person', $cls( $ev( $msg( 'a@gmail.com' ), 'open', 900, $GP, $GOOG ) ), 'proxy' );
$ok( 'Gmail proxy without a known network', $cls( $ev( $msg( 'a@gmail.com' ), 'open', 900, $GP ) ), 'proxy' );
$ok( 'Somebody else using Gmail’s proxy name', $cls( $ev( $msg( 'a@gmail.com' ), 'open', 900, $GP, $HOME ) ), 'possible' );
$ok( 'Gmail loading pictures ahead of time', $cls( $ev( $msg( 'a@gmail.com' ), 'open', 3, $GPRE, $GOOG, array( 'ref' => 'http://mail.google.com/' ) ) ), 'likelyauto' );
$ok( 'Yahoo image proxy', $cls( $ev( $msg( 'a@yahoo.com' ), 'open', 900, 'YahooMailProxy; https://help.yahoo.com/kb/yahoo-mail-proxy-SLN28749.html' ) ), 'proxy' );
$ok( 'Apple relay + bare browser name', $cls( $ev( $msg( 'a@icloud.com' ), 'open', 30, 'Mozilla/5.0', $APPLE ) ), 'prefetch' );
$ok( 'Bare Mozilla/5.0 from elsewhere is not surely Apple', $cls( $ev( $msg( 'a@icloud.com' ), 'open', 300, 'Mozilla/5.0', $HOME ) ), 'possible' );
$ok( 'Apple Mail engine through the relay', $cls( $ev( $msg(), 'open', 300, $MAIL, $APPLE ) ), 'possible' );
$ok( 'Gmail address read in Apple Mail with protection off', $cls( $ev( $msg( 'a@gmail.com' ), 'open', 300, $MAIL, $HOME ) ), 'human' );
$ok( 'Safari over Private Relay reading webmail', $cls( $ev( $msg( 'a@icloud.com' ), 'open', 900, $IP, $APPLE, array( 'lang' => 'en-US' ) ) ), 'human' );
$ok( 'Outlook on the web shows pictures directly', $cls( $ev( $msg( 'a@outlook.com' ), 'open', 900, $CH, $HOME, array( 'ref' => 'https://outlook.live.com/' ) ) ), 'human' );
$ok( 'Outlook’s advance check (headless browser)', $cls( $ev( $msg( 'a@outlook.com' ), 'open', 4, 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/128.0.6613.18 Safari/537.36', $AZ ) ), 'auto' );
$ok( 'Provider and app are separate', array( cbm_provider( 'a@gmail.com' )['id'], cbm_observed( array( 'type' => 'open', 'ua' => $MAIL, 'ip' => '' ) )['app'] ), array( array( 'gmail', 'Apple Mail' ) ) );

echo "Fast people\n";
$m = $msg( 'a@example.org' ); $ok( 'Opened 4 seconds after a notification is not called automatic', cbm_verdict_of( $cls( $ev( $m, 'open', 4, $IP, $HOME ) ) ), array( 'human', 'unsure' ) );
$m = $msg(); $ok( 'Clicked after 12 seconds, browser says a person started it', $cls( $ev( $m, 'click', 12, $CH, $HOME, $NAV ) ), 'human' );
$m = $msg(); $ok( 'Clicked after 1 second: not sure, never automatic from time alone', $cls( $ev( $m, 'click', 1, $CH, $HOME ) ), 'possible' );
$m = $msg(); $ok( 'Request before the provider’s confirmation', $cls( $ev( $m, 'click', -1, $CH, $HOME, $NAV ) ), array( 'possible', 'human' ) );
$m = $msg(); $a = $ev( $m, 'click', 1500, $CH, $HOME, $NAV ); $b = $ev( $m, 'click', 1506, $CH, $HOME, $link( 1 ) + $NAV ); $ok( 'Two links in 6 seconds', array( $cls( $a ), $cls( $b ) ), array( array( 'human', 'human' ) ) );
$m = $msg(); $a = array(); foreach ( array( 0, 3, 7 ) as $i => $s ) $a[] = $ev( $m, 'click', 1500 + $s, $CH, $HOME2, $link( $i ) + $NAV ); $ok( 'Three links in 7 seconds by one person', array_map( $cls, $a ), array( array( 'human', 'human', 'human' ) ) );

echo "Shared connections\n";
$b = $batch(); $id = array(); foreach ( array( 'x1@example.org', 'x2@example.org', 'x3@example.org', 'x4@example.org', 'x5@example.org' ) as $i => $e ) { $m = $msg( $e, 3600, $b ); $id[] = $ev( $m, 'click', 900 + $i * 2, array( $CH, $IP, $MAIL, $CH . ' Edg/143.0', $CH . ' OPR/120' )[ $i ], array( 'ip' => '67.20.5.5' ) + $HOME, $NAV ); }
$ok( 'Five people in one office with different devices', array_unique( array_map( $cls, $id ) ), array( array( 'human' ) ) );
$b = $batch(); $id = array(); foreach ( range( 1, 6 ) as $i ) { $m = $msg( "y$i@example.org", 3600, $b ); $id[] = $ev( $m, 'click', 5, $CH, $AWS, array() ); }
$ok( 'One program clicking for six people', array_unique( array_map( $cls, $id ) ), array( array( 'likelyauto' ) ) );

echo "Scanners\n";
$m = $msg(); $ok( 'HEAD request', $cls( $ev( $m, 'click', 900, $CH, $HOME, array( 'method' => 'HEAD' ) ) ), 'auto' );
$m = $msg(); $ok( 'Prefetch header', $cls( $ev( $m, 'click', 900, $CH, $HOME, array( 'hdr' => '{"purpose":"prefetch;prerender"}' ) ) ), 'auto' );
$m = $msg(); $ok( 'Proofpoint network', $cls( $ev( $m, 'click', 900, $CH, array( 'ip' => '148.163.1.1', 'host' => 'x.pphosted.com' ) ) ), 'auto' );
$m = $msg(); $ok( 'Barracuda published addresses', $cls( $ev( $m, 'click', 900, $CH, array( 'ip' => '209.222.82.9' ) ) ), 'auto' );
$m = $msg(); $ok( 'WhatsApp link preview', $cls( $ev( $m, 'click', 900, 'WhatsApp/2.23.20.0', $HOME ) ), 'auto' );
$m = $msg( 'a@outlook.com' ); $a = array(); foreach ( range( 0, 5 ) as $i ) $a[] = $ev( $m, 'click', 8 + intdiv( $i, 3 ), $CH, $AZ, $link( $i ) ); $ok( 'Safe Links style: every link from Microsoft', array_unique( array_map( $cls, $a ) ), array( array( 'likelyauto' ) ) );
$m = $msg(); $ok( 'One late click through a VPN stays open', $cls( $ev( $m, 'click', 4000, $CH, $AWS, $NAV + array( 'lang' => 'en' ) ) ), array( 'possible', 'human' ) );
$m = $msg(); $a = $ev( $m, 'click', 12, $CH, $HOME, array( 'link_index' => 7, 'url' => 'https://aka.ms/LearnAboutSenderIdentification' ) ); $b = $ev( $m, 'click', 13, $CH, $HOME, $link( 1 ) ); $ok( 'Clicked together with the security-banner link', cbm_verdict_of( $cls( $b ) ), array( 'auto', 'unsure' ) );
$j = cbm_judge( cbm_event_full( $b ) ); $ok( 'Reasons are kept', count( $j[3] ) > 2 && '' !== $j[1], true );
echo '         e.g. ', $j[1], "\n";

echo "Later facts change the result; one notification\n";
$heard = array(); add_action( 'cbm_human_event', function ( $e ) use ( &$heard ) { $heard[ $e['id'] ][] = $e['class']; } );
while ( cbm_final_due( 100 ) ); $heard = array(); // the events made above
$W = array( 'asn' => 14618, 'isp' => 'Amazon AWS' );
$m = $msg( 'z1@example.org', 5 ); $mo = (object) array( 'id' => $m[0] );
$first = cbm_log( $mo, 'click', 0, 'https://a.example/1', $CH, '3.80.1.9', 'US', '', $W );
$prov = $wpdb->get_row( "SELECT class, final FROM {$t['e']} WHERE id = $first", ARRAY_A );
foreach ( range( 1, 5 ) as $i ) cbm_log( $mo, 'click', $i, 'https://a.example/' . ( $i + 1 ), $CH, '3.80.1.9', 'US', '', $W );
$ok( 'Shown right away, not final', $prov['final'], '0' ); $ok( 'Nobody was told yet', $heard, array( array() ) );
$ok( 'Not finished before the check time', cbm_final_due(), 0 );
$wpdb->query( "UPDATE {$t['e']} SET created_at = created_at - INTERVAL 200 SECOND WHERE msg_id = {$m[0]}" ); $wpdb->query( "UPDATE {$t['m']} SET accepted_at = accepted_at - INTERVAL 200 SECOND WHERE id = {$m[0]}" );
$fin = cbm_final_due( 100 ); $ok( 'All finished', $fin >= 6, true );
$ok( 'First click at the end (' . $prov['class'] . ' at first)', $wpdb->get_var( "SELECT class FROM {$t['e']} WHERE id = $first" ), 'likelyauto' ); $ok( 'No notification for a scanner', array_intersect_key( $heard, array( $first => 1 ) ), array( array() ) ); $ok( 'Numbers follow', $row( $m )['clicks'], '0' );
$heard = array(); $m = $msg( 'z2@example.org', 3000 ); $id = $ev( $m, 'open', 600, $IP, $HOME2 ); $gm = $ev( $m, 'open', 700, $GP, $GOOG ); $ap = $ev( $m, 'open', 710, 'Mozilla/5.0', $APPLE );
cbm_final_due( 100 ); cbm_final_due( 100 ); cbm_judge_one( $id ); cbm_final_due( 100 );
$ok( 'Person: told exactly once', $heard[ $id ] ?? null, array( array( 'human' ) ) ); $ok( 'Gmail proxy: told once, with its class', $heard[ $gm ] ?? null, array( array( 'proxy' ) ) ); $ok( 'Apple prefetch: not told', isset( $heard[ $ap ] ), false );
$heard = array(); $m = $msg( 'z3@example.org', 3000, $batch( array( 'mailtype' => 'test' ) ) ); $id = $ev( $m, 'open', 600, $IP, $HOME2 ); cbm_final_due( 100 ); $ok( 'Tracking tests never notify', $heard, array( array() ) );
$heard = array(); $m = $msg( 'z4@example.org', 9 * 86400 ); $id = $ev( $m, 'open', 600, $IP, $HOME2 ); cbm_final_due( 100 ); $ok( 'Nothing from days ago notifies', $heard, array( array() ) );

echo "Numbers\n";
$m = $msg( 'n1@example.org', 7000 ); $ev( $m, 'click', 900, $CH, $HOME, $NAV ); $ev( $m, 'click', 1900, $CH, $HOME, $NAV ); $ev( $m, 'open', 60, 'Mozilla/5.0', $APPLE ); cbm_final_due( 200 ); $r = $row( $m );
$ok( 'Clicks never raise opens', array( $r['opens'], $r['clicks'], $r['links'], $r['images'], $r['prefetch'], $r['uopens'], $r['popens'] ), array( array( '0', '2', '1', '1', '1', '1', '0' ) ) );
$ok( 'First open unknown, first interaction known', array( $r['first_open'], $r['first_act'] > $r['first_image'] ), array( array( null, true ) ) );
cbm_signal_add( 'reply', array( 'batch_id' => $m[2], 'msg_id' => 0, 'email' => 'n1@example.org', 'ext_id' => 'r' . $m[0], 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 6500 ) ) ); $r = $row( $m );
$ok( 'A reply sets first_reply and the first interaction', array( null !== $r['first_reply'], $r['first_act'] === $r['first_reply'], $r['opens'] ), array( array( true, true, '0' ) ) );
$m = $msg( 'n2@example.org', 3000 ); $id = $ev( $m, 'click', 900, $CH, $AWS ); cbm_final_due( 200 ); $was = $wpdb->get_var( "SELECT class FROM {$t['e']} WHERE id = $id" );
cbm_signal_add( 'response', array( 'batch_id' => $m[2], 'msg_id' => $m[0], 'email' => 'n2@example.org', 'choice' => 'Yes', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 2000 ) ) );
$ok( "A confirmed answer confirms its link ($was before)", $wpdb->get_var( "SELECT class FROM {$t['e']} WHERE id = $id" ), 'confirmed' );

echo "History: nothing changes by itself; reprocess and undo\n";
$old = function ( $m, $type, $sec, $ua, $verdict, $net = array() ) use ( $ev, $t ) { global $wpdb; $id = $ev( $m, $type, $sec, $ua, $net, array( 'final' => 1, 'method' => '' ) ); $wpdb->update( $t['e'], array( 'verdict' => $verdict, 'reason' => 'old', 'auto' => 'auto' === $verdict ? 1 : 0 ), array( 'id' => $id ) ); return $id; };
$h1 = $msg( 'h1@gmail.com', 90000 ); $old( $h1, 'open', 900, $GP, 'human' ); $h2 = $msg( 'h2@example.org', 90000 ); $old( $h2, 'click', 900, $CH, 'human', $HOME );
$h3 = $msg( 'h3@example.org', 90000 ); $old( $h3, 'click', 9, $CH, 'auto' ); foreach ( array( $h1, $h2, $h3 ) as $x ) cbm_recount( $x[0] );
$ok( 'Old Gmail open still counts', $row( $h1 )['opens'], '1' ); $ok( 'Old click still counts as an open', $row( $h2 )['opens'], '1' );
$heard = array(); $go = function ( $run ) use ( $h1 ) { $a = $h1[0] - 1; $T = array(); do { $s = cbm_rejudge_step( $a, $run ); foreach ( $s['move'] as $k => $c ) $T[ $k ] = ( $T[ $k ] ?? 0 ) + $c; $a = $s['after']; } while ( ! $s['done'] ); ksort( $T ); return $T; };
$p = $go( 0 ); $ok( 'Preview writes nothing', $row( $h1 )['opens'], '1' ); $r1 = $go( 990001 ); $ok( 'The run does what the preview said', $r1, array( $p ) );
echo '         ', json_encode( $r1 ), "\n";
$ok( 'Gmail open is now a proxy open', array( $row( $h1 )['opens'], $row( $h1 )['popens'] ), array( array( '0', '1' ) ) ); $ok( 'The click no longer makes an open', array( $row( $h2 )['opens'], $row( $h2 )['clicks'] ), array( array( '0', '1' ) ) );
$ok( 'An automatic one without details is not turned into a person', cbm_class_of( $wpdb->get_row( "SELECT * FROM {$t['e']} WHERE msg_id = {$h3[0]}", ARRAY_A ) ), 'auto' ); $ok( 'No notifications', $heard, array( array() ) );
while ( ! cbm_rejudge_undo_step( 990001 )['done'] ); $ok( 'Undo brings the old numbers back', array( $row( $h1 )['opens'], $row( $h2 )['opens'] ), array( array( '1', '1' ) ) );

echo "Keeping less\n";
$m = $msg( 'k@example.org', 400 * 86400 ); $id = $ev( $m, 'open', 900, $IP, $HOME, array( 'final' => 1, 'class' => 'human', 'verdict' => 'human', 'city' => 'Buffalo', 'lat' => 42.9, 'lon' => -78.8, 'country' => 'US' ) );
$keep = get_option( 'cbm_track_set' ); update_option( 'cbm_track_set', array( 'verify' => 60, 'keep' => 0 ) ); delete_transient( 'cbm_keep_day' ); $ok( 'Off by default', cbm_keep_run(), 0 );
update_option( 'cbm_track_set', array( 'verify' => 60, 'keep' => 12 ) ); cbm_keep_run(); $r = $wpdb->get_row( "SELECT ip, host, city, lat, country, class FROM {$t['e']} WHERE id = $id", ARRAY_A );
$ok( 'Old addresses removed, result kept', array_values( $r ), array( array( '', '', '', null, 'US', 'human' ) ) ); if ( false === $keep ) delete_option( 'cbm_track_set' ); else update_option( 'cbm_track_set', $keep ); delete_transient( 'cbm_keep_day' );

echo "Networks\n";
$ok( 'Address ranges', array( cbm_in_nets( '209.222.82.255', array( '209.222.82.0/24' ) ), cbm_in_nets( '209.222.83.0', array( '209.222.82.0/24' ) ), cbm_in_nets( '2a02:26f7:c::1', array( '2a02:26f7::/32' ) ) ), array( array( true, false, true ) ) );
if ( isset( $argv[2] ) ) { // Apple's list, saved beforehand
	$f = sys_get_temp_dir() . '/relay-' . getmypid() . '.bin'; $s = microtime( true ); $ok( 'Apple’s list is read', cbm_relay_build( $argv[2], $f ), true );
	echo '         ', filesize( $f ) / 32, ' ranges, ', round( microtime( true ) - $s, 1 ), ' s, ', round( memory_get_peak_usage() / 1048576 ), " MB\n"; unlink( $f );
}

$in = implode( ',', $batches ); $wpdb->query( "DELETE e FROM {$t['e']} e JOIN {$t['m']} m ON m.id = e.msg_id WHERE m.batch_id IN ($in)" ); $wpdb->query( "DELETE FROM {$t['m']} WHERE batch_id IN ($in)" ); $wpdb->query( "DELETE FROM {$t['b']} WHERE id IN ($in)" );
foreach ( array( 'reply', 'response' ) as $k ) $wpdb->query( 'DELETE FROM ' . cbm_sig_t( $k ) . " WHERE batch_id IN ($in)" );
echo "\n$n checks, $bad failed. Rules ", cbm_engine_ver(), "\n";
exit( $bad ? 1 : 0 );
