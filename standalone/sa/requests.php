<?php
/**
 * The one part of WordPress's Requests library that Chabad Mail uses: several web requests at the same time.
 * Same names and the same kind of answers, so gmail.php runs unchanged in both places.
 */
namespace WpOrg\Requests;
defined( 'CBM_SA_DIR' ) || exit;

class Exception extends \Exception {}
class Response {
	public $body = '', $status_code = 0, $headers = array(), $success = false, $url = '';
}
class Requests {
	/** $reqs = [key => [url, headers, data, type]] → [key => Response|Exception], in the same order. */
	public static function request_multiple( $reqs, $options = array() ) {
		$mh = curl_multi_init(); $hs = array(); $out = array(); $rh = array();
		foreach ( $reqs as $k => $r ) {
			$type = strtoupper( (string) ( $r['type'] ?? 'GET' ) ); $data = $r['data'] ?? null; $url = (string) $r['url']; $h = array( 'Expect:' );
			foreach ( (array) ( $r['headers'] ?? array() ) as $n => $v ) $h[] = $n . ': ' . $v;
			if ( is_array( $data ) ) $data = http_build_query( $data, '', '&' );
			$o = array( CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'ChabadMail',
				CURLOPT_TIMEOUT_MS => (int) ( 1000 * (float) ( $options['timeout'] ?? 10 ) ), CURLOPT_CONNECTTIMEOUT_MS => (int) ( 1000 * (float) ( $options['connect_timeout'] ?? 10 ) ), CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS );
			if ( 'GET' === $type ) { $o[ CURLOPT_HTTPGET ] = true; if ( '' !== (string) $data ) $o[ CURLOPT_URL ] .= ( strpos( $url, '?' ) ? '&' : '?' ) . $data; }
			else { $o[ CURLOPT_CUSTOMREQUEST ] = $type; $o[ CURLOPT_POSTFIELDS ] = (string) $data; }
			$rh[ $k ] = array();
			$o[ CURLOPT_HEADERFUNCTION ] = function ( $c, $l ) use ( &$rh, $k ) {
				if ( 0 === strncmp( $l, 'HTTP/', 5 ) ) $rh[ $k ] = array();
				elseif ( strpos( $l, ':' ) ) { list( $n, $v ) = explode( ':', $l, 2 ); $rh[ $k ][ strtolower( trim( $n ) ) ] = trim( $v ); }
				return strlen( $l );
			};
			$hs[ $k ] = curl_init(); curl_setopt_array( $hs[ $k ], $o ); curl_multi_add_handle( $mh, $hs[ $k ] );
		}
		$err = array();
		do {
			$st = curl_multi_exec( $mh, $on );
			while ( $i = curl_multi_info_read( $mh ) ) if ( CURLE_OK !== $i['result'] ) foreach ( $hs as $k => $c ) if ( $c === $i['handle'] ) $err[ $k ] = curl_strerror( $i['result'] );
			if ( $on && -1 === curl_multi_select( $mh, 1.0 ) ) usleep( 5000 );
		} while ( $on && CURLM_OK === $st );
		foreach ( $hs as $k => $c ) {
			$x = new Response(); $x->status_code = (int) curl_getinfo( $c, CURLINFO_RESPONSE_CODE ); $x->body = (string) curl_multi_getcontent( $c ); $x->headers = $rh[ $k ]; $x->url = $reqs[ $k ]['url'];
			$x->success = $x->status_code >= 200 && $x->status_code < 300;
			$out[ $k ] = isset( $err[ $k ] ) || ! $x->status_code ? new Exception( $err[ $k ] ?? 'The request failed.' ) : $x;
			curl_multi_remove_handle( $mh, $c ); curl_close( $c );
		}
		curl_multi_close( $mh );
		return $out;
	}
}
