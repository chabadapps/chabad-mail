<?php
/** Settings → Chabad Mail → What happens after a click (outcomes.php). */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbm_oc_sources() { // where an own event can come from: key => [ name, what to type ]
	return array( 'gf' => array( 'Gravity Forms form', 'form number' ), 'give' => array( 'GiveWP donation form', 'form number' ), 'woo' => array( 'WooCommerce product', 'product number' ),
		'civi' => array( 'CiviCRM event', 'event number' ), 'civi_page' => array( 'CiviCRM contribution page', 'page number' ), 'code' => array( 'Your own code, webhook or Stripe', 'short key, like pesach' ) );
}
add_action( 'admin_post_cbm_outcomes', function () {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
	check_admin_referer( 'cbm_outcomes' );
	$in = wp_unslash( $_POST ); $do = (string) ( $in['do'] ?? '' );
	$back = function ( $m ) { wp_safe_redirect( admin_url( 'options-general.php?page=cbm-setup&msg=' . $m . '#outcomes' ) ); exit; };
	if ( 'key' === $do ) { $k = 'cbmk_' . wp_generate_password( 40, false ); update_option( 'cbm_oc_key', cbm_g_enc( $k ), false ); set_transient( 'cbm_oc_show_' . get_current_user_id(), cbm_g_enc( $k ), 10 * MINUTE_IN_SECONDS ); $back( 'ockey' ); }
	if ( 'keyoff' === $do ) { delete_option( 'cbm_oc_key' ); $back( 'ockeyoff' ); }
	$o = cbm_oc_opts(); $bad = '';
	$o['on']     = empty( $in['oc_on'] ) ? 0 : 1;
	$o['window'] = in_array( (int) ( $in['oc_window'] ?? 7 ), array( 1, 7, 30 ), true ) ? (int) $in['oc_window'] : 7;
	foreach ( array( 'likely', 'gpc', 'team' ) as $k ) $o[ $k ] = empty( $in[ 'oc_' . $k ] ) ? 0 : 1;
	$o['sites'] = array();
	foreach ( preg_split( '/[\s,]+/', (string) ( $in['oc_sites'] ?? '' ) ) as $h ) {
		$h = preg_replace( '/^www\./', '', preg_replace( '#[/?\#:].*$#', '', preg_replace( '#^[a-z]+://#', '', strtolower( trim( $h ) ) ) ) );
		if ( preg_match( '/^([a-z0-9-]+\.)+[a-z]{2,}$/', $h ) && $h !== cbm_oc_home() ) $o['sites'][ $h ] = $h; // a whole name, so "com" can't allow everything
	}
	$o['sites'] = array_slice( array_values( $o['sites'] ), 0, 40 );
	$o['off'] = array_values( array_diff( array_keys( cbm_oc_providers() ), array_map( 'sanitize_key', (array) ( $in['oc_prov'] ?? array() ) ) ) );
	$types = cbm_oc_types(); $src = cbm_oc_sources();
	$o['stripe_type'] = isset( $types[ $in['oc_stripe_type'] ?? '' ] ) ? $in['oc_stripe_type'] : 'donation';
	$o['events'] = array();
	foreach ( (array) ( $in['ev'] ?? array() ) as $e ) {
		$name = mb_substr( sanitize_text_field( (string) ( $e['name'] ?? '' ) ), 0, 80 ); $ref = trim( sanitize_text_field( (string) ( $e['ref'] ?? '' ) ) ); $s = (string) ( $e['source'] ?? '' );
		if ( '' === $name && '' === $ref ) continue;
		$ref = 'code' === $s ? sanitize_key( $ref ) : preg_replace( '/\D/', '', $ref );
		if ( '' === $name || '' === $ref || ! isset( $src[ $s ] ) || ! isset( $types[ $e['cat'] ?? '' ] ) ) { $bad = 'ocevent'; continue; }
		$lab = mb_substr( sanitize_text_field( (string) ( $e['label'] ?? '' ) ), 0, 120 );
		$o['events'][] = array( 'key' => $s . '-' . $ref, 'name' => $name, 'source' => $s, 'ref' => $ref, 'label' => '' !== $lab ? $lab : $name, 'cat' => $e['cat'] );
	}
	$o['events'] = array_slice( $o['events'], 0, 60 );
	$sec = trim( (string) ( $in['oc_stripe'] ?? '' ) );
	if ( ! empty( $in['oc_stripe_clear'] ) ) delete_option( 'cbm_oc_stripe' );
	elseif ( '' !== $sec ) { if ( preg_match( '/^whsec_[A-Za-z0-9+\/=_-]{16,}$/', $sec ) ) update_option( 'cbm_oc_stripe', cbm_g_enc( $sec ), false ); else $bad = 'ocstripe'; }
	update_option( 'cbm_outcomes', $o, true ); // read on every click and page view
	$back( $bad ? $bad : 'ocsaved' );
} );

function cbm_oc_privacy_text() {
	$d = (int) cbm_oc_opts()['window']; $n = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	return 'When you click a link in an email from ' . $n . ', the link may include a random-looking code. It does not contain your name or email address. We use it to learn whether our emails lead to registrations, donations and similar actions on our website. '
		. 'The code is kept in a cookie on our own website for up to ' . ( 1 === $d ? '24 hours' : $d . ' days' ) . '. If you complete a form or a donation in that time, we record that it followed our email. We may also match a completed form or donation to an email we sent to the same address. '
		. 'We do not sell this information or share it with advertisers. If your browser sends a “Do Not Track” or “Global Privacy Control” signal, the code is not added. You can also delete the cookie in your browser, or type our website’s address yourself instead of using the link.';
}
add_action( 'cbm_setup_sections', function ( $msg ) {
	$o = cbm_oc_opts(); $types = cbm_oc_types(); $src = cbm_oc_sources(); $prov = cbm_oc_providers(); $last = (array) get_option( 'cbm_oc_last', array() );
	$notes = array( 'ocsaved' => array( 'success', 'Saved.' ), 'ocevent' => array( 'error', 'Saved, but an event without a name, a number or a key was left out.' ), 'ocstripe' => array( 'error', 'Saved, but the Stripe signing secret was not: it starts with whsec_.' ), 'ockeyoff' => array( 'success', 'The key no longer works.' ) );
	$ago = function ( $t ) { return human_time_diff_cbm( $t ) . ' ago'; };
	$api = rest_url( 'cbmail/v1/conversions' ); $muted = 'color:#6b5f62';
	$row = function ( $i, $e = array() ) use ( $types, $src ) {
		$n = 'ev[' . $i . ']'; $so = ''; $co = '';
		foreach ( $src as $k => $s ) $so .= '<option value="' . $k . '"' . selected( $e['source'] ?? 'gf', $k, false ) . '>' . esc_html( $s[0] ) . '</option>';
		foreach ( $types as $k => $t ) $co .= '<option value="' . $k . '"' . selected( $e['cat'] ?? 'registration', $k, false ) . '>' . esc_html( $t[0] ) . '</option>';
		return '<tr><td><input type="text" name="' . $n . '[name]" value="' . esc_attr( $e['name'] ?? '' ) . '" placeholder="Pesach Registration" aria-label="Event name" style="width:100%"></td><td><select name="' . $n . '[source]" aria-label="Confirmed by" style="width:100%">' . $so . '</select></td>'
			. '<td><input type="text" name="' . $n . '[ref]" value="' . esc_attr( $e['ref'] ?? '' ) . '" placeholder="12" aria-label="Number or key" style="width:100%"></td><td><input type="text" name="' . $n . '[label]" value="' . esc_attr( $e['label'] ?? '' ) . '" placeholder="Registered for Pesach" aria-label="Label shown" style="width:100%"></td><td><select name="' . $n . '[cat]" aria-label="Counts as" style="width:100%">' . $co . '</select></td></tr>';
	};
	?>
	<h2 id="outcomes">What happens after a click (optional)</h2>
	<?php if ( isset( $notes[ $msg ] ) ) echo '<div class="notice notice-' . $notes[ $msg ][0] . ' inline"><p>' . esc_html( $notes[ $msg ][1] ) . '</p></div>'; ?>
	<p>See which emails led to a donation, a registration or an RSVP. Only something confirmed counts, such as a completed payment or a registration that was saved. Opening a page or clicking a link never does.</p>
	<p style="<?php echo $muted; ?>">How it works: links in your emails to the sites below get a code, like <code>?cbo=Xy3…</code>. It has no name or address in it. When the person finishes, that site hands the code back. Without a code, a match by the same email address is shown as “likely” and counted apart.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'cbm_outcomes' ); ?><input type="hidden" name="action" value="cbm_outcomes">
	<table class="form-table" role="presentation">
	<tr><th scope="row">Use it</th><td><label><input type="checkbox" name="oc_on" value="1"<?php checked( $o['on'] ); ?>> Count confirmed outcomes of emails</label></td></tr>
	<tr><th scope="row"><label for="oc_window">Count for</label></th><td><select id="oc_window" name="oc_window"><?php foreach ( array( 1 => '24 hours after the click', 7 => '7 days after the click', 30 => '30 days after the click' ) as $k => $l ) echo '<option value="' . $k . '"' . selected( (int) $o['window'], $k, false ) . '>' . $l . '</option>'; ?></select></td></tr>
	<tr><th scope="row"><label for="oc_sites">Sites that may get the code</label></th><td><p style="margin-top:0"><code><?php echo esc_html( cbm_oc_home() ); ?></code> (this site) and:</p><textarea id="oc_sites" name="oc_sites" rows="3" class="regular-text code" placeholder="register.example.org&#10;buy.stripe.com"><?php echo esc_textarea( implode( "\n", (array) $o['sites'] ) ); ?></textarea><p class="description">One per line. No other site ever gets it, and it is never added to links to files. Add <code>buy.stripe.com</code> if you email Stripe payment links.</p></td></tr>
	<tr><th scope="row">Counted from</th><td><fieldset style="display:grid;gap:6px"><?php foreach ( $prov as $k => $p ) echo '<label><input type="checkbox" name="oc_prov[]" value="' . esc_attr( $k ) . '"' . checked( ! in_array( $k, (array) $o['off'], true ), true, false ) . '> <strong>' . esc_html( $p[0] ) . '</strong>: ' . esc_html( $p[2] ) . ' <span style="' . $muted . '">(' . ( $p[1] ? 'ready' : ( in_array( $k, array( 'stripe', 'api' ), true ) ? 'not set up yet' : 'not on this site' ) ) . ( ! empty( $last[ $k ] ) ? ', last one ' . esc_html( $ago( (int) $last[ $k ] ) ) : '' ) . ')</span></label>'; ?></fieldset></td></tr>
	<tr><th scope="row">Privacy</th><td><fieldset style="display:grid;gap:6px">
		<label><input type="checkbox" name="oc_gpc" value="1"<?php checked( $o['gpc'] ); ?>> Don’t add the code when the reader’s browser asks not to be tracked</label>
		<label><input type="checkbox" name="oc_likely" value="1"<?php checked( $o['likely'] ); ?>> Also show likely matches (same email address, no code)</label>
		<label><input type="checkbox" name="oc_team" value="1"<?php checked( $o['team'] ); ?>> The shared team login may see donation amounts</label></fieldset></td></tr>
	</table>

	<h3>Your own events</h3>
	<p>Give a form, an event or a product its own name. Gravity Forms are counted only when they are listed here.</p>
	<div style="overflow-x:auto"><table class="widefat" id="cbm-oc-ev" style="min-width:760px"><thead><tr><th>Event name</th><th>Confirmed by</th><th style="width:110px">Number or key</th><th>Label shown</th><th>Counts as</th></tr></thead><tbody>
	<?php $i = 0; foreach ( (array) $o['events'] as $e ) echo $row( $i++, $e ); echo $row( $i++ ); ?>
	</tbody></table></div>
	<p><button type="button" class="button" id="cbm-oc-add">Add another</button> <span class="description">Clear the name and number to remove one.</span></p>
	<script>(function(){var t=document.querySelector('#cbm-oc-ev tbody'),n=<?php echo (int) $i; ?>;document.getElementById('cbm-oc-add').onclick=function(){var r=t.rows[t.rows.length-1].cloneNode(true);r.querySelectorAll('[name]').forEach(function(x){x.name=x.name.replace(/^ev\[\d+\]/,'ev['+n+']');if(x.tagName==='INPUT')x.value='';});n++;t.appendChild(r);};})();</script>

	<h3>Stripe</h3>
	<p>Only for payments that don’t go through GiveWP or WooCommerce on this site. In Stripe: Developers → Webhooks → Add endpoint, with the address below and the events <code>checkout.session.completed</code>, <code>checkout.session.async_payment_succeeded</code>, <code>payment_intent.succeeded</code> and <code>charge.refunded</code>.</p>
	<p><input type="text" readonly class="large-text code" value="<?php echo esc_attr( $api . '/stripe' ); ?>" onclick="this.select()" aria-label="Stripe webhook address"></p>
	<table class="form-table" role="presentation"><tr><th scope="row"><label for="oc_stripe">Signing secret</label></th><td><input type="password" id="oc_stripe" name="oc_stripe" class="regular-text code" value="" placeholder="<?php echo get_option( 'cbm_oc_stripe' ) ? 'Saved (leave empty to keep it)' : 'whsec_…'; ?>" autocomplete="off"><?php if ( get_option( 'cbm_oc_stripe' ) ) echo ' <label><input type="checkbox" name="oc_stripe_clear" value="1"> Remove it</label>'; ?>
		<p class="description">Stored encrypted.<?php $ss = (array) get_option( 'cbm_oc_stripe_seen', array() ); if ( ! empty( $ss['t'] ) ) echo ' Last event: ' . esc_html( $ss['type'] . ', ' . $ago( (int) $ss['t'] ) . ( empty( $ss['live'] ) ? ' (test mode, not counted)' : '' ) ) . '.'; ?></p></td></tr>
	<tr><th scope="row"><label for="oc_stripe_type">Count payments as</label></th><td><select id="oc_stripe_type" name="oc_stripe_type"><?php foreach ( $types as $k => $t ) echo '<option value="' . $k . '"' . selected( $o['stripe_type'], $k, false ) . '>' . esc_html( $t[0] ) . '</option>'; ?></select></td></tr></table>
	<?php submit_button( 'Save' ); ?>
	</form>

	<h3>Webhook and API</h3>
	<?php $show = get_transient( 'cbm_oc_show_' . get_current_user_id() ); if ( $show ) { delete_transient( 'cbm_oc_show_' . get_current_user_id() ); echo '<div class="notice notice-warning inline" style="padding:12px 14px"><p><strong>Your key. Copy it now: it is shown only once.</strong></p><p><input type="text" readonly class="large-text code" value="' . esc_attr( cbm_g_dec( $show ) ) . '" onclick="this.select()"></p></div>'; } ?>
	<p>Any other system can report a confirmed registration, booking or donation. <?php echo get_option( 'cbm_oc_key' ) ? 'A key is set.' : 'Make a key first.'; ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'cbm_outcomes' ); ?><input type="hidden" name="action" value="cbm_outcomes">
		<button type="submit" class="button" name="do" value="key"<?php echo get_option( 'cbm_oc_key' ) ? ' onclick="return confirm(\'The old key will stop working. Continue?\')"' : ''; ?>><?php echo get_option( 'cbm_oc_key' ) ? 'Make a new key' : 'Make a key'; ?></button>
		<?php if ( get_option( 'cbm_oc_key' ) ) echo '<button type="submit" class="button" name="do" value="keyoff">Turn the key off</button>'; ?></form>
	<details style="margin:12px 0"><summary><strong>How to use it</strong></summary>
<pre style="background:#f6f7f7;padding:12px;overflow:auto;white-space:pre-wrap">curl -X POST <?php echo esc_html( $api ); ?> \
  -H "Authorization: Bearer YOUR_KEY" -H "Content-Type: application/json" \
  -d '{ "id": "reg-1042", "type": "registration", "cbo": "the code from the link", "email": "person@example.org" }'</pre>
	<p><code>id</code> is your own number for it. The same id is never counted twice, so sending it again is safe. Send <code>cbo</code>, or <code>email</code>, or both. Also possible: <code>event</code> (the key of an own event above, instead of type), <code>label</code>, <code>amount</code>, <code>currency</code>, <code>transaction</code>, <code>time</code>, <code>source</code>, and <code>status</code> (<code>refunded</code> or <code>cancelled</code>, later, with the same id).</p>
	<p>Types: <code><?php echo implode( '</code> <code>', array_keys( $types ) ); ?></code></p>
	<p>Instead of sending the key you can sign the request: <code>X-CBM-Signature: t=UNIX_TIME,v1=HMAC_SHA256(key, UNIX_TIME + "." + body)</code>.</p>
	<?php if ( ! defined( 'CBM_STANDALONE' ) ) : ?><p>In PHP on this website: <code>do_action( 'cbm_conversion', array( 'id' =&gt; 'reg-1042', 'type' =&gt; 'registration', 'email' =&gt; $email ) );</code> The code from the visitor’s cookie is added by itself.</p><?php endif; ?>
	<p>Everything, with examples: docs/OUTCOMES.md in the download.</p></details>

	<h3>For your privacy policy</h3>
	<p>Text you can add to your website’s privacy policy when this is on. Please read it over and change what doesn’t fit.</p>
	<textarea readonly rows="7" class="large-text" onclick="this.select()" aria-label="Privacy policy text"><?php echo esc_textarea( cbm_oc_privacy_text() ); ?></textarea>
	<?php
}, 20 );
add_action( 'admin_init', function () { // WordPress → Settings → Privacy → policy guide
	if ( cbm_oc_on() && function_exists( 'wp_add_privacy_policy_content' ) ) wp_add_privacy_policy_content( 'Chabad Mail', '<p>' . esc_html( cbm_oc_privacy_text() ) . '</p>' );
} );
