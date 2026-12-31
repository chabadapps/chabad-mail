# What happens after a click

Chabad Mail can show which emails led to a donation, a registration, an RSVP or another confirmed step. It is off until an administrator turns it on in **Settings → Chabad Mail → What happens after a click**.

Only something that really finished counts: a completed payment, or a registration that was saved. Opening a page or clicking a link never does.

## How it works

1. Someone clicks a link in your email. If the link goes to your own website, or to a site on your list, one code is added to the address: `?cbo=…`. The code is encrypted and signed. It holds no name and no email address. Links to files and to other sites are never changed.
2. On your own WordPress website the code is kept in a cookie (`cbm_cbo`, HttpOnly, SameSite=Lax) for the time you chose: 24 hours, 7 days or 30 days.
3. When the person finishes, the donation form, shop or registration system reports it together with the code.

| Shown as | Means |
|---|---|
| Confirmed | It came with the code from your email. |
| Likely | No code, but the same email address clicked a link in one of your emails within the chosen time. Always counted apart. Can be turned off. |
| Not stored | Neither of these. Names are never compared. |

A refund or cancellation changes the entry, and it no longer counts. The same payment reported by two systems, for example GiveWP and CiviCRM, counts once.

Donation amounts are shown to administrators only. A setting lets the shared team login see them too.

## Ready to use on WordPress

| System | What counts |
|---|---|
| GiveWP | A completed donation. Renewals and test donations don't count. |
| WooCommerce | A paid order. |
| CiviCRM | A completed contribution, or a registered event participant. |
| Gravity Forms | Only forms you list under **Your own events**. A form with a payment counts when it is paid. |

## Your own events

Give a form, event, product or key a name and a label. For example: name `Pesach Registration`, confirmed by `Gravity Forms form`, number `12`, label `Registered for Pesach`, counts as `Registration`.

## Stripe

You only need this for payments that don't go through GiveWP or WooCommerce on the same site.

1. In Stripe: **Developers → Webhooks → Add endpoint**. The address is on the settings page: `https://yoursite.org/wp-json/cbmail/v1/conversions/stripe`.
2. Events: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `payment_intent.succeeded`, `charge.refunded`.
3. Copy the signing secret (`whsec_…`) into the settings page. It is stored encrypted.

For **payment links**, add `buy.stripe.com` to the list of sites. Nothing else is needed.

For **your own checkout code**, pass the code along as `client_reference_id` or as `metadata[cbo]`. `metadata[cbm_type]` sets another type, and `metadata[cbm_event]` the key of one of your own events. A PaymentIntent without a Checkout session counts only when it has `metadata[cbo]`.

Stripe test mode shows that the connection works and stores nothing.

## PHP on the same website

```php
do_action( 'cbm_conversion', array(
	'id'    => 'reg-1042',        // your own number: the same id is never counted twice
	'type'  => 'registration',
	'email' => $email,
	'label' => 'Registered for the Shabbos dinner',
) );
```

Run it when the registration is saved, during the visitor's own request. The code from the cookie is added by itself. If you confirm later, for example after a payment, keep the code first with `cbm_cbo_now()` and pass it as `'cbo'`.

## Any other system: the web address (webhook)

Make a key on the settings page. It is shown once.

```
curl -X POST https://yoursite.org/wp-json/cbmail/v1/conversions \
  -H "Authorization: Bearer YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"id":"don-88","type":"donation","cbo":"CODE_FROM_THE_LINK","email":"person@example.org","amount":180,"currency":"USD"}'
```

Send it from your server, never from the visitor's browser: the key would be visible there.

| Field | |
|---|---|
| `id` | Needed. Your own number for it. An `Idempotency-Key` header can take its place. |
| `cbo` | The code from the link. |
| `email` | Send `cbo` or `email`, or better, both. |
| `type` | One of the types below. |
| `event` | The key of one of your own events, instead of `type`. |
| `label`, `amount`, `currency` | Optional. Currency is USD when left out. |
| `transaction` | The payment number, so the same payment from two systems counts once. |
| `time` | When the person did it, as Unix time or ISO date. Now, when left out. |
| `source` | A short name for your system. An `id` has to be different from the others within one source. |
| `status` | `refunded` or `cancelled`, later, with the same `id` and `source`. |
| `test` | `true` checks the key and stores nothing. |

Types: `donation`, `registration`, `rsvp`, `volunteer`, `appointment`, `school`, `camp`, `purchase`, `form`, `download`, `newsletter`, `custom`.

Answers: `{"ok":true,"recorded":true,"id":12,"direct":true}`. `"duplicate":true` means it was already there, so sending again is safe. `"recorded":false` with a `why` means no click was found and nothing was stored. Errors: 400 (something is missing), 401 (wrong key), 403 (turned off), 429 (too many tries with a wrong key).

**Signing instead of sending the key.** Leave out `Authorization` and send:

```
X-CBM-Signature: t=UNIX_TIME,v1=HMAC
```

`HMAC` is the SHA-256 HMAC, in hex, of `UNIX_TIME + "." + body`, with your key. The time may be 5 minutes off at most.

### Catching the code on another website

Add the site to the list, then keep the code when the visitor arrives and put it in your form:

```html
<input type="hidden" name="cbo" id="cbo">
<script>
(function () {
	var c = new URLSearchParams(location.search).get('cbo');
	try { if (c) sessionStorage.setItem('cbo', c); else c = sessionStorage.getItem('cbo'); } catch (e) {}
	if (c) document.getElementById('cbo').value = c;
})();
</script>
```

Your server then sends the value as `cbo`.

## Privacy

- The settings page has a text for your privacy policy. Add it when you turn this on.
- The code is not added when the reader's browser sends Do Not Track or Global Privacy Control (a setting, on by default).
- If a cookie-consent plugin that supports the WP Consent API says no to statistics, the cookie is not set.
- What was confirmed is kept on your own server.

## Adding another system

Write a file `outcomes-yours.php`, load it, and:

```php
add_filter( 'cbm_outcome_providers', function ( $p ) {
	$p['yours'] = array( 'Your system', class_exists( 'Your_System' ), 'Completed bookings' ); // name, is it here, what counts
	return $p;
} );
add_action( 'your_system_booking_paid', function ( $b ) {
	if ( ! cbm_oc_on( 'yours' ) ) return;
	cbm_outcome_record( array( 'source' => 'yours', 'ext_id' => $b->id, 'type' => 'appointment', 'email' => $b->email, 'cbo' => cbm_cbo_now() ) );
} );
// later: cbm_outcome_status( 'yours', $id, 'cancelled' );
```

Other code can listen to `cbm_outcome` (a new one) and `cbm_outcome_changed`.
