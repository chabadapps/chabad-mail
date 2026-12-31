<?php
/**
 * What the tracking engine knows about mail systems, kept apart from the code that uses it (engine.php).
 * Every group has its own version number 'v': raise it when you change that group. The version is stored with every
 * event the engine judges, so results before and after a change can be compared (Settings → Tracking tests → Tracking rules).
 * To add your own without editing this file: filter cbm_engine_rules.
 *
 * Where the facts come from:
 *  - Gmail shows pictures through Google's proxy ("GoogleImageProxy"): support.google.com/a/answer/3299041. Gmail also loads some
 *    pictures BEFORE anybody opens the email, with an old Edge browser string and mail.google.com as the page it came from;
 *    Outlook.com does the same from Microsoft's network with a "HeadlessChrome" browser: usenix.org/system/files/usenixsecurity25-chand.pdf
 *  - Apple Mail Privacy Protection loads pictures in the background whether or not the email is read:
 *    apple.com/legal/privacy/data/en/mail-privacy-protection. Apple publishes the addresses its relay uses:
 *    developer.apple.com/icloud/prepare-your-network-for-icloud-private-relay (the full list is refreshed weekly, see cbm_relay_refresh).
 *  - Sec-Purpose: prefetch = a browser loading something in advance: developer.mozilla.org (Sec-Purpose)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

return array(

	/* Email-security services that open links and pictures by themselves. */
	'scanners' => array(
		'v'    => 1,
		'ua'   => '/barracuda|mimecast|proofpoint|safelinks|urldefense|trendmicro|sophos|forcepoint|fireeye|symantec|messagelabs|ironport|virustotal|checkpoint|cloudmark|vade ?secure|urlscan|Gmail-content-sampling/i',
		'host' => '/protection\.outlook\.com$|outbound\.protection|mimecast|pphosted|ppe-hosted|proofpoint|barracuda|cudasvc|messagelabs|ironport|iphmx|fireeye|trellix|trendmicro|sophos|forcepoint|mailcontrol|spamtitan|appriver|zixcorp|hornetsecurity|vadesecure|spamhaus|urlscan/i',
		'isp'  => '/proofpoint|mimecast|barracuda|ironport|messagelabs|fireeye|trellix|trend ?micro|sophos|forcepoint|hornetsecurity|vade ?secure|virustotal/i', // name of the network's owner
		// Barracuda Email Gateway Defense, documentation.campus.barracuda.com "Email Gateway Defense IP Ranges"
		'nets' => array( '209.222.82.0/24', '3.24.133.128/25', '15.222.16.128/25', '35.157.190.224/27', '18.185.115.192/26', '18.184.203.224/27', '13.200.136.128/25', '35.176.92.96/27', '18.133.136.128/26', '18.133.136.96/27' ),
	),

	/* Programs that say what they are: search robots, scripts, link previews in chat apps. */
	'bots' => array(
		'v'  => 1,
		'ua' => '/bot\b|bot\/|crawl|spider|scanner|python|curl|wget|java\/|go-http|headless|phantom|puppeteer|playwright|selenium|okhttp|axios|node-fetch|libwww|httpclient|libcurl|apache-http|monitoring|validator|linkcheck/i',
		'preview' => '/facebookexternalhit|slack-?img|slackbot|whatsapp|telegrambot|discordbot|twitterbot|linkedinbot|skypeuripreview|teams.*preview|preview/i',
	),

	/* Mail companies that show pictures through their own servers. */
	'proxies' => array(
		'v'     => 1,
		'gmail' => '/GoogleImageProxy/i',
		'yahoo' => '/YahooMailProxy/i',
		'other' => '/image[ _-]?proxy|mail[ _-]?proxy|\bcamo\b/i',
		'google_net' => '/(^|[.-])(google-proxy|rate-limited-proxy)-[\d-]+\.google\.com$|\.google\.com$|\.googlebot\.com$/',
		'google_asn' => array( 15169, 396982 ),
		'gmail_pre'     => '/Chrome\/42\.0\.2311\.135 Safari\/537\.36 Edge\/12\.246( Mozilla\/5\.0)?$/', // Gmail loading pictures ahead of time
		'gmail_pre_ref' => '#^https?://mail\.google\.com/?$#',
		'proton_isp'    => '/\bproton/i', // Proton's proxy also loads pictures in advance and looks the same either way
	),

	/* Apple: Mail Privacy Protection and iCloud Private Relay. */
	'apple' => array(
		'v'     => 1,
		'bare'  => '/^Mozilla\/5\.0$/',                                   // all that Apple's privacy protection says about itself; other programs say this too
		'mail'  => '/(iPhone|iPad|Macintosh)[^)]*\) AppleWebKit\/[\d.]+ \(KHTML, like Gecko\)( Mobile\/\w+)?$/', // Apple Mail without the protection
		'asn'   => array( 36183, 714, 6185 ),                             // networks used only by Apple or its relay
		'host'  => '/akaquill\.net$|icloud-private|apple-relay/',
		// The networks that hold most relay addresses, used until Apple's own list has been downloaded. Other services use them too.
		'broad' => array( '172.224.0.0/14', '104.28.0.0/16', '146.75.0.0/16', '140.248.0.0/16', '2a02:26f7::/32', '2a04:4e41::/32', '2606:54c0::/30', '2a09:bac2::/31' ),
	),

	/* Data centers: servers, VPNs and some company networks. A person CAN be behind one of these. */
	'cloud' => array(
		'v'    => 1,
		'host' => '/amazonaws\.com|googleusercontent\.com|cloudapp\.(azure|net)|azure|msedge\.net|linode|akamaitechnologies|digitalocean|ovh\.|hetzner|vultr|leaseweb|contabo|choopa|oraclecloud|scaleway|upcloud/',
		'asn'  => array( 16509, 14618, 8075, 396982, 15169, 14061, 63949, 24940, 16276, 40021, 13335, 54113, 31898, 20473, 9009, 60068, 212238, 7203, 30633, 396362, 19148 ),
		'ms'   => array( 8075 ),
		'mobile' => array( 21928, 46690, 22394, 6167, 20057, 10507, 3651 ), // phone networks (only roughly placed on a map)
	),

	/* Who receives mail for a domain (its MX records). 'gate' = a security service in front that tests links. */
	'mx' => array(
		'v'    => 1,
		'list' => array(
			array( '/pphosted\.com$|ppe-hosted\.com$/', '', 'Proofpoint' ), array( '/mimecast/', '', 'Mimecast' ), array( '/barracudanetworks\.com$|cudamail\.com$/', '', 'Barracuda' ),
			array( '/messagelabs\.com$/', '', 'Symantec' ), array( '/iphmx\.com$/', '', 'Cisco' ), array( '/trendmicro/', '', 'Trend Micro' ), array( '/sophos/', '', 'Sophos' ), array( '/hornetsecurity|antispameurope/', '', 'Hornetsecurity' ),
			array( '/(^|\.)google\.com$|googlemail\.com$/', 'workspace', '' ), array( '/protection\.outlook\.com$|mx\.microsoft$/', 'm365', '' ), array( '/icloud\.com$|apple\.com$/', 'icloud', '' ),
			array( '/yahoodns\.net$/', 'yahoo', '' ), array( '/proton(mail)?\.ch$/', 'proton', '' ),
		),
		'domains' => array(
			'gmail' => array( 'gmail.com', 'googlemail.com' ), 'icloud' => array( 'icloud.com', 'me.com', 'mac.com' ),
			'outlook' => array( 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'hotmail.co.uk', 'hotmail.ca', 'live.ca', 'live.co.uk' ),
			'yahoo' => array( 'yahoo.com', 'ymail.com', 'rocketmail.com', 'aol.com', 'aim.com', 'verizon.net', 'yahoo.ca', 'yahoo.co.uk', 'yahoo.fr', 'yahoo.co.il' ),
			'proton' => array( 'proton.me', 'protonmail.com', 'pm.me' ),
		),
	),

	/* How much each sign counts. Below zero points to a program, above zero to a person. No sign of timing, network or
	 * number of links decides anything alone: "likely automated" needs signs of at least two different kinds. */
	'points' => array(
		'v' => 1,
		'human' => 25, 'auto' => -25,       // at or above = likely a person; at or below = likely automated; between = not sure
		'browser' => 20, 'oldbrowser' => -15, 'noua' => -40,
		'net_real' => 20, 'net_unknown' => 10, 'net_cloud' => -35, 'net_ms' => -45,
		'lang' => 5, 'user_nav' => 15, 'image_dest' => 5, 'no_nav' => -10,
		'later' => 10,                      // more than ten minutes after sending
		'shown' => 10, 'back' => 10,        // pictures loaded earlier; came back later from the same place
		'click_3' => -40, 'click_20' => -25, 'click_60' => -10, 'open_2' => -30, 'open_5' => -20, 'gate_fast' => -15,
		'burst_2' => -15, 'burst_3' => -30, 'burst_5' => -45, 'burst_second' => -20,
		'banner' => -45, 'companion' => -40,
		'shared_1' => -5, 'shared_3' => -25, 'same_reader' => -25,
	),
);
