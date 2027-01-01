# Setting up Chabad Mail

This guide is written for **Claude** (or a web person) to follow on the Chabad institution's own server. The shliach only needs to do the Google steps in a browser (step 4, and only if the email is on Gmail) and say yes when asked. Everything else Claude can do.

Chabad Mail runs two ways. Pick one:

- **On a WordPress site** (steps 1–10 below): a plugin. It starts at `yoursite.org/mail`; we recommend moving it to its own address, `mail.yoursite.org` ([step 10](#10-optional-extras)). CiviCRM is optional.
- **Without WordPress** ([jump there](#without-wordpress)): on its own address like `mail.yoursite.org`, with PHP and one MySQL database.

Nothing else is required: Chabad Mail brings its own contacts and sends through whatever email you have. If the Chabad institution already uses a CRM or an email service Chabad Mail doesn't know, see [Adapting it to your CRM or email](#adapting-it-to-your-crm-or-email).

> **Claude:** work through the steps in order. Before each step that changes the live site, say in one line what you are about to do. Take a backup first (step 1). Never put passwords or keys in files, chat messages or memory; they go only into Settings → Chabad Mail. Report what passed and what didn't at the end.

---

## What it needs (WordPress)

| Needed | Check |
|---|---|
| WordPress 6.0+ | `wp core version` |
| *Optional:* **CiviCRM in the same WordPress site** (5.60+ or 6.x) | `wp plugin list` shows `civicrm`. Without it Chabad Mail keeps its own **Contacts**. CiviCRM on Drupal or standalone isn't used. |
| PHP 8.0+ with `openssl` and `curl` | `php -v`, `php -m` |
| Pretty permalinks (anything but "Plain") | `wp option get permalink_structure` is not empty |
| HTTPS | the site loads on `https://` |
| *Optional:* Google Workspace for the Gmail addresses (rabbi@, info@ …) | for the Inbox and sending from Gmail. Without it Chabad Mail sends through your outgoing mail and has no Inbox. |
| *Optional:* **SMTP2GO**, **Amazon SES** or any mail server (SMTP) | for addresses that are not Gmail. SMTP2GO / SES also give delivered/bounced status. Or use the website's own email. |

Shell access with WP-CLI makes this easy. Without it, the plugin can be uploaded as a zip in wp-admin → Plugins → Add New → Upload.

---

## 1. Back up

```bash
cd /path/to/wordpress            # the folder with wp-config.php
wp db export ~/backup-before-chabad-mail-$(date +%F).sql
```

## 2. Install the plugin

The plugin folder is `cb-mail/` in this package.

```bash
cp -r cb-mail /path/to/wordpress/wp-content/plugins/cb-mail
wp plugin activate cb-mail
```

Activating it creates Chabad Mail's database tables, a private files folder (outside the web root when the host allows it, else `wp-content/cb-mail-files` with access blocked), and a 5-minute timer.

Then open **wp-admin → Settings → Chabad Mail**. The checklist at the top shows what is still missing.

## 3. Make sure WordPress's timer runs

Scheduled emails, snooze, follow-up reminders and phone notifications run every 5 minutes on WP-Cron. On a quiet site WP-Cron only runs when someone visits, so add a real cron job:

```bash
# crontab -e   (as the site's user)
*/5 * * * * cd /path/to/wordpress && wp cron event run --due-now >/dev/null 2>&1
```

On Plesk or cPanel, add the same command as a scheduled task.

## 4. Make the Google sign-in key (only for Gmail; about 10 minutes, in a browser)

This lets Chabad Mail open the Gmail inboxes. Do it **signed in as a Google Workspace admin of the Chabad institution's domain**.

1. Go to **console.cloud.google.com** → top bar → **New project** → name it `Chabad Mail` → Create.
2. **APIs & Services → Library** → search **Gmail API** → **Enable**.
3. **APIs & Services → OAuth consent screen** (also called "Google Auth Platform" → Branding):
   - App name: `Chabad Mail`, support email: your address.
   - **Audience / User type: Internal.** Internal means only your own Workspace accounts can use it, and Google does not need to review it.
   - Data access / Scopes: add `https://www.googleapis.com/auth/gmail.modify`.
4. **APIs & Services → Credentials → Create credentials → OAuth client ID**:
   - Application type: **Web application**, name `Chabad Mail`.
   - **Authorized redirect URIs → Add URI:** paste the **Return address** shown in Settings → Chabad Mail. It looks like `https://yoursite.org/wp-admin/admin.php?page=cbm-google`.
   - Create. Copy the **Client ID** and **Client secret**.
5. In **Settings → Chabad Mail**, paste the Client ID and Client secret → **Save**.

If an address is on a *different* Workspace domain (for example a youth website on its own domain), it can still be connected as long as it is in the same Google Workspace organization. Otherwise make the consent screen **External** and add those addresses as test users.

## 5. Connect the Gmail accounts

Open **yoursite.org/mail** → **Accounts** → **Connect Gmail**, once for each address (rabbi@, info@, the youth address …). Each time, sign in to Google *as that address* and allow access.

## 6. Contacts, From addresses and outgoing mail

All in **Settings → Chabad Mail**.

- **Contacts.** Without CiviCRM, Chabad Mail keeps its own Contacts (you'll see *Contacts* in the app's menu). Add people there, or **Import**: a CSV spreadsheet (Email column needed; First name, Last name, Title, Organization, Phone, Street, City, State, Zip, Birthday, Hebrew name, Notes and Groups are read if there), or with one click from what the site has: WordPress users, GiveWP donors, WooCommerce customers. Nobody gets an email when you import. People you email are added by themselves.
  If the site **has CiviCRM**, Settings asks which to use: CiviCRM (people looked up and added there, each email recorded as a CiviCRM activity) or Chabad Mail's own Contacts.
- **From addresses.**
  - Every connected **Gmail** address is in the From list, and mail from it goes out through Gmail (it shows in that account's Sent folder).
  - Without CiviCRM: type the other addresses you send from under **Contacts → From addresses**, one per line, like `Rabbi Levi Cohen <rabbi@yourchabadhouse.org>`.
  - With CiviCRM: the From list also has CiviCRM's From addresses (**CiviCRM → Administer → Communications → Site Email Addresses**; in CiviCRM 5.x "FROM Email Addresses"). Add each with the name people should see.
- **Outgoing mail** (for addresses that are not Gmail). **Settings → Chabad Mail → Outgoing mail**, pick one, Save, then **Send me a test email**:
  - **The website's own email**: whatever WordPress already uses (an SMTP plugin like WP Mail SMTP or FluentSMTP if the site has one).
  - **SMTP2GO:** SMTP2GO → Sending → SMTP Users gives the username and password. Server `mail.smtp2go.com`, port 2525 are filled in.
  - **Amazon SES:** the sending domain must be a **verified identity** in SES and the account **out of the sandbox** (SES → Account dashboard → Request production access). SES → **SMTP settings → Create SMTP credentials** gives the SMTP username and password (not your AWS access keys). Enter your region (e.g. `us-east-1`).
  - **Another mail server:** your email provider's SMTP server, port, encryption, username and password.
  - With CiviCRM, this setting fills in CiviCRM's **Outbound Email** for you instead (or pick *Keep CiviCRM's own setting*).
  - Passwords are stored encrypted. Send only from addresses on your own domain, and set that domain up in the mail service (SPF/DKIM), or emails may land in spam.

## 7. Signing in at yoursite.org/mail

- **WordPress admins sign in with their normal WordPress username (or email) and password.** You don't need anything else. (Without WordPress: each person has their own email and password; see [below](#without-wordpress).)
- *Optional:* for staff without a WordPress account, set a **team username and password** in Settings → Chabad Mail (at least 10 characters). Changing it signs everyone out.
- Five wrong tries from one place pause sign-in for 15 minutes.
- **Settings → Signed-in devices** lists every phone and computer that opened Chabad Mail and can sign one out. A device that came in through WordPress is then signed out of WordPress too.

## 8. Caching and security plugins (important)

These addresses must **never be cached** and must not be blocked:

- `/mail` (and everything under it)
- `/m/` (open and click tracking, unsubscribe, prefill: `/m/o/`, `/m/c/`, `/m/u/`, `/m/p/`, `/m/n/`, `/m/h/`)
- `/wp-json/cbmail/`
- the app's own address, if you use one (all of it)

Chabad Mail already sends `no-store` headers, so most caches respect it. If the site uses a page cache plugin (WP Rocket, LiteSpeed, W3TC …) or Cloudflare cache rules, add these as exclusions. If Cloudflare's bot protection is strict, allow `/m/` (email apps fetch it).

## 9. Test

1. Open yoursite.org/mail. The Inbox shows mail from the connected accounts.
2. **Compose** → To: any name → write something → **Send test**. A copy marked [Test] arrives in the inbox of the From address, not at the person in To.
3. Send a real email to yourself and open it on your phone. Within a minute **Activity** shows the open. Opens from your own computer while signed in to Chabad Mail are deliberately not counted.
4. Click a link in that email. Activity shows the click.
5. Click your own name anywhere. The person popup opens with everything about you (from Contacts or CiviCRM).
6. Without CiviCRM: open **Contacts**, check you're there, and try **Import** with a small CSV.
7. **Check that cities show, and tell the shliach the result.** About 10 minutes after installing, open **Settings → Location of opens and clicks**: it should say **✓ Ready**. Then click the link in your test email from a phone on cell data: Activity should show a city. If it doesn't, see [If cities are missing](#if-cities-are-missing).

## 10. Optional extras

- **Delivered / bounced status:** shown in Settings → Chabad Mail → *Delivered and bounced status*. Hard bounces are then put on hold in Contacts (or CiviCRM) and spam complaints opted out.
  - **SMTP2GO:** SMTP2GO → Settings → Webhooks → add the webhook address shown there (JSON; events delivered, bounce, spam, reject, unsubscribe).
  - **Amazon SES:** AWS → **SNS → Topics → Create topic** (Standard, `chabad-mail`) → **Create subscription**, protocol **HTTPS**, endpoint = the Amazon SES address shown in Settings (Chabad Mail confirms the subscription by itself and checks Amazon's signature on every message). Then **SES → Identities →** your domain → **Notifications → Edit**: that topic for **Bounce, Complaint and Delivery**, and tick **Include original email headers**. Settings shows the connected topic and the last event.
- **SMTP2GO login errors with CiviCRM** (`SCRAM Server verification … not successful` in CiviCRM's log): copy `extras/civicrm-smtp2go-login-fix.php` into `wp-content/mu-plugins/`.
- **Speed:** `extras/chabad-mail-lean.php` makes WordPress load only the plugins Chabad Mail needs for its own requests. Copy it into `wp-content/mu-plugins/` and **edit the `$keep` list** to the plugins this site really uses (Chabad Mail, CiviCRM, the site's mail plugin, its security plugin). Leave it out if unsure.
- **Hebrew birthdays and yahrzeits** in *This week* (CiviCRM only) appear when CiviCRM has the custom fields `Hebrew_Birth_Dates.Next_Hebrew_Birthday` / `Yahrzeit_Dates.Next_Hebrew_Yahrzeit` (as made by the common Jewish CiviCRM extensions). Without them, birthdays from the normal birth date still work.
- **Website forms fill themselves in:** when someone clicks a link in a Chabad Mail email to this site, Gravity Forms fields (name, email, phone, address) fill in automatically. Nothing to set up.
- **Own address for the app (recommended):** `mail.yoursite.org` instead of `yoursite.org/mail`. Best done before anyone installs the phone app.
  1. In the hosting panel, add the subdomain with its **document root set to the same folder as the WordPress site** (Plesk: Websites & Domains → Add Subdomain; cPanel: Domains → Create A New Domain). Settings → Chabad Mail shows the folder.
     If the host insists on a separate folder for the subdomain, put two files in that folder instead:
     `index.php` → `<?php define( 'WP_USE_THEMES', true ); require '/full/path/to/wordpress/wp-blog-header.php';`
     `.htaccess` (Apache/LiteSpeed) → `RewriteEngine On` / `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` / `RewriteRule ^index\.php$ - [L]` / `RewriteRule . /index.php [L]` (on nginx: `try_files $uri /index.php?$args;`).
  2. Turn on **HTTPS** for it (Let's Encrypt). If DNS is at Cloudflare or the registrar, add a record for `mail` the same as the website's. With Cloudflare, don't cache anything on that address.
  3. **Settings → Chabad Mail → Own address**: type it, press **Check**, then **Use this address**. From then on `yoursite.org/mail` and wp-admin → Mail send everyone there, still signed in; tracking links in new emails use it; older links keep working. Anyone who installed the phone app reinstalls it from the new address.
  - **Switch back** at any time with the button in the same place (or `wp option update cbm_app_live 0`). Nothing else is needed on the main site: only Chabad Mail answers on the own address, every other path there goes to the website.
- **Location of opens and clicks:** on by default. Chabad Mail downloads two free databases from DB-IP (city, about 125 MB, and internet provider, about 10 MB) into the private files folder within minutes of installing, and refreshes them monthly. If the site also runs the Chabad Stats plugin, its provider table is used instead. Switch it off in **Settings → Chabad Mail → Location of opens and clicks** (the files are then deleted). Sites behind Cloudflare can turn on *Add visitor location headers* (Rules → Managed Transforms) for city data straight from Cloudflare.
- **Automatic Shabbat and Yom Tov times:** in the app, **Settings → Sending → Automatic Shabbat and Yom Tov times**. Choose the city, then what should wait: scheduled emails, notifications, reminders. It works out candle lighting and nightfall there for every week and every Yom Tov. Off until a city is chosen.
- **Writing help with Claude:** **Settings → Chabad Mail → Writing help**. Needs the Chabad institution's own key from console.anthropic.com, which is paid by use. Set the monthly limit there. Nothing is ever sent by itself.
- **Donations, registrations and RSVPs after a click:** see [docs/OUTCOMES.md](docs/OUTCOMES.md). Off until it is turned on.
- **Sender health:** in the app, **Settings → Sender health**. Run the first check after setup and fix what it marks. Google Postmaster Tools can be connected there (optional).
- **Phone app:** on Android, open yoursite.org/mail (or the own address) in Chrome → ⋮ → **Install app** (or ☰ → **Install app** inside Chabad Mail). If Chrome only shows **Add to home screen**, tap it and pick **Install**, not "Create shortcut" — a shortcut just opens a browser tab. On iPhone, Safari → Share → **Add to Home Screen**. Notifications: in the app, ☰ → Notifications.
- **Send from ChatGPT:** in **Settings → Chabad Mail → ChatGPT** click **Make my ChatGPT address** and copy it (shown once). On chatgpt.com: **Plugins** (chatgpt.com/plugins) → **+** → **Add custom MCP server** → Name `Chabad Mail`, Server URL = that address, Authentication **No authentication** (the secret is in the address) → **Create as a plugin** → install it. Then in any chat type `@`, pick Chabad Mail and ask (“email the volunteers a reminder about Sunday”). ChatGPT finds people in your Contacts (or CiviCRM), shows the email and asks before every send; emails are tracked and saved like any other. ChatGPT reaches the site at `/m/a/…` with the user agent `openai-mcp`: if a firewall or Cloudflare’s “Block AI bots” setting blocks it, allow that path. **Make a new address** turns the old one off; **Turn off** disconnects it.

## Adapting it to your CRM or email

Out of the box Chabad Mail keeps its own Contacts and sends through Gmail, the website's email, SMTP2GO, Amazon SES or any SMTP server. CiviCRM is built in as an option. Anything else, the shliach can ask for: *“Install Chabad Mail and adapt it to our CRM and our email.”*

> **Claude:** first ask which CRM / donor database and which email they use, and whether they want Chabad Mail to **read** from it (names, titles, groups), **write** to it (new people, each email as an activity) or both. Prefer the system's official API with a key the shliach creates (stored encrypted, like the other keys: `cbm_g_enc()` / `cbm_g_dec()`). Keep changes in new files (e.g. `cb-mail/crm-<name>.php`, loaded from `cb-mail/local.php`) so an update does not lose them, and tell the shliach that file must be kept when updating. Test with a copy or a test record first; never import or send to real people while testing.

Where things connect (all in `cb-mail/`):

- **Contacts:** `crm.php`. `cbm_crm_mode()` picks `civi` or `own`; the own contact book is `cbm_book_get()` / `cbm_book_save()` (table `{prefix}cbm_people`). The simplest adapter keeps own mode and **syncs** the other CRM into it: add a source to the import list (`cbm_book_sources()` / `cbm_book_source_rows()`) and, if wanted, a daily job that re-imports. A deeper one adds a third mode next to the `cbm_civi()` branches in `crm.php`, `person.php` and `people.php` (look-up as you type, the person popup, saving new people).
- **Outgoing mail:** `mailer.php`. `cbm_send_mode()` / `cbm_smtp_cfg()` choose the server. Any service with SMTP works with *Another mail server* and needs no code. For an HTTP-only sending API, add a mode there.
- **Inbox:** `gmail.php` reads Gmail through Google's API. Another provider (Microsoft 365 / Outlook, IMAP) means a reader with the same shape (list, read, send, labels); without one, Chabad Mail still sends and tracks, it just has no Inbox.
- **Delivered / bounced status:** `webhook.php` (SMTP2GO) and `ses.php` (Amazon SES) map a provider's events into `cbm_hook_event`. Another provider = another small mapper.

## Without WordPress

The same Chabad Mail, on its own. It answers at its own address (like `mail.yoursite.org`); everything is the same as above except sign-in, settings and the background timer, which it brings along.

**What it needs:** PHP 8.0+ with `mysqli`, `openssl`, `curl`, `mbstring` and `dom` (the installer checks); one **empty MySQL or MariaDB database** and a user with all rights on it; an address of its own (a subdomain is easiest) with **HTTPS**. Apache or LiteSpeed work as they are (the zip has an `.htaccess`); for nginx use `nginx.conf.example`. It can't live in a folder like `yoursite.org/mail/`. On a free Oracle server there are [two things to do first](#on-a-free-oracle-server).

1. **Make the address.** In the hosting panel add a subdomain, e.g. `mail.yoursite.org`, with its own empty document root folder (Plesk: Websites & Domains → Add Subdomain; cPanel: Domains → Create A New Domain). Turn on HTTPS (Let's Encrypt). If DNS is at Cloudflare or the registrar, add a record for `mail` like the website's.
2. **Make the database.** Plesk: Databases → Add Database; cPanel: MySQL Databases. Note the database name, user and password.
3. **Put the files there.** Unzip `chabad-mail-standalone.zip` and upload what is inside its `chabad-mail/` folder into the subdomain's document root (so `index.php`, `.htaccess`, `cron.php`, `sa/` and `cb-mail/` are directly in it). From a shell: `unzip chabad-mail-standalone.zip && cp -r chabad-mail/. /path/to/docroot/`.
4. **Open the address** (`https://mail.yoursite.org`). The installer checks the server, then asks for the Chabad institution's name, time zone, your name, email and password, and the database. It writes `config.php` (keep it private; it has the database password and the secret key) and opens **Settings**.
5. **Settings** is the same page as in WordPress (steps 4–10 above apply, with `yoursite.org/mail` meaning `mail.yoursite.org/mail`). Pick **Outgoing mail** first: *This server's own mail* works for a test, but SMTP2GO, Amazon SES or your email provider's server reach inboxes much more reliably. Then **Send me a test email**.
6. **Who can sign in** (top bar): add each person with their email and a password. Everyone signs in at `mail.yoursite.org/mail` with their email; *Forgot your password?* sends a reset link. A shared team login is also in Settings.
7. **Background timer.** Scheduled emails, snooze, reminders and Gmail checks run by themselves after visits. For exact timing, add a server cron job (Plesk: Scheduled Tasks; cPanel: Cron Jobs):
   ```bash
   * * * * * php /path/to/docroot/cron.php >/dev/null 2>&1
   ```
   then change `CBM_SA_HTTP_CRON` from `true` to `false` in `config.php`. (No shell? Settings → Checklist shows a web address with a key that an online cron service can open every few minutes.)

From the command line in that folder: `php cron.php status` (when jobs last ran), `php cron.php now` (run everything waiting), `php cron.php password you@example.org` (set a new password).

**Updating:** replace every file except `config.php` (and `data/` if present) with the new version. New tables are added by themselves on the next visit.
**Moving to another address:** change `CBM_SA_URL` in `config.php`, then update the Google *Return address* (shown in Settings) and any webhook addresses.
**Removing:** delete the folder and the database. The private files folder `cb-mail-files` sits next to the document root (or in `data/` when the host doesn't allow that).

## If cities are missing

**Fixed in 2.4.5.** Before that, without WordPress, the city list (a large download) failed when the server gave PHP less than about 128 MB of memory. If you have an older version, update first. It can still be missing when the server can't reach the download or the disk is full. Everything else in Chabad Mail still works; opens and clicks then show only the country, or no place at all.

> **Claude:** always check this on an install without WordPress, and don't skip it silently. If cities don't work after the steps below, **say so plainly to the shliach you are installing it for**: that cities are not showing, why, what you tried, and what they can do (update to the newest version, or ask the host to allow the download). Put it in your report at the end too.

1. Wait 10 minutes and reload **Settings → Location of opens and clicks**. *✓ Ready* means the city list is there. *Downloading…* for longer than that means it failed.
2. Without WordPress, run this in Chabad Mail's folder, as the site's own user. It downloads the list again with more memory and changes nothing else:
   ```bash
   php -d memory_limit=512M -r 'define("CBM_SA_DIR",getcwd()); define("CBM_SA_CRON",true); $_SERVER["REQUEST_URI"]="/cron.php"; require "sa/boot.php"; print_r(cbm_geo_refresh(true));'
   ```
   `[city] => updated` means it worked. `failed` means the server could not reach `download.db-ip.com` or the disk is full (it needs about 200 MB free).
3. The list is refreshed every month. If you stay on a version before 2.4.5, also set `memory_limit` to 256M for this site in the hosting panel, or it will fail again next month and keep the old list.
4. Test again with a **click from a phone on cell data**. Don't judge by an open in Gmail, Yahoo or Apple Mail: those never show the reader's own city, and that is not a fault.

## Updating

WordPress: replace the `wp-content/plugins/cb-mail` folder with the new one (settings, connected accounts and history are kept in the database). New tables are added by themselves the first time a page opens.

Your own additions: put them in `cb-mail/local.php`. Chabad Mail loads that file when it is there, and no version ever contains one, so only copy it over when you replace the folder. It can hook `cbm_loaded` to load more files of your own.

## Removing

Deactivate and delete the plugin in wp-admin. Its tables (`*_cbm_*`), options (`cbm_*`) and the `cb-mail-files` folder stay unless you remove them. CiviCRM activities it recorded stay in CiviCRM.

## Privacy

Contacts, tracking and settings are kept on the Chabad institution's own server. Emails pass through the mail service you use (Gmail, SMTP2GO, Amazon SES or another), like any email does, and that service sees them. Gmail keys are encrypted. The location of an open or click is looked up on the server itself, from downloaded databases; readers' IP addresses are not sent out for the lookup. Phone notifications pass through the browser's push service encrypted for that phone; if one arrives empty, the phone asks the site for the text. Opens and clicks are recorded per person for the Chabad institution's own use. If you turn on writing help, the text you ask about goes to Anthropic (Claude), with your own key. If you connect ChatGPT, what you ask it to look up or send (names, addresses, the email itself, open and click results) goes to ChatGPT; nothing is shared until you connect it.

## Easy addresses, and Cloudflare

Recommended addresses, because they are easy to remember: `mail.yoursite.org` for Chabad Mail, `stats.yoursite.org` for Chabad Stats and `line.yoursite.org` for Chabad Line. If one is already used, for example `mail.` for your webmail, leave it alone and pick another, like `email.`.

If your domain is at Cloudflare (the free account is enough), Claude can do that part for you:

1. **Make a token with full access** (recommended, so Claude doesn't get stuck halfway). On dash.cloudflare.com: **My Profile → API Tokens → Create Token → Create Custom Token**. Under *Permissions* add the **Account** and **Zone** permissions Claude needs, each with **Edit**. At least these Zone ones: DNS, Zone, Zone Settings, SSL and Certificates, Cache Rules, Cache Purge, Zone WAF. Under *Account Resources* choose your account, and under *Zone Resources* choose **All zones**. Leave out *Billing*, which none of this needs. Use a token and not the *Global API Key*: a token can be deleted by itself at any time. If you want to give less, choose **Specific zone → your domain**; that is enough for these apps.
2. **Keep it on the server**, in a file only you can read. It is shown once. Put it there yourself instead of pasting it into a chat:
   ```bash
   mkdir -p ~/.cloudflare && chmod 700 ~/.cloudflare
   read -rsp "Token: " T && printf %s "$T" > ~/.cloudflare/token && chmod 600 ~/.cloudflare/token; unset T
   ```
   Then tell Claude the token is in `~/.cloudflare/token`.
3. **Ask for a wildcard.** One DNS record, type A, name `*`, pointing at the server's IP address, with the proxy (orange cloud) on. Every address you didn't set up separately then reaches your server, so a new app needs no DNS change. Addresses that already have their own record stay as they are.
4. **The server still has to know each address:** add the subdomain there, with its own folder and HTTPS. A free Cloudflare *Origin Certificate* for `yoursite.org` and `*.yoursite.org` covers all of them, as long as the proxy stays on.

Whoever has this token controls your domain, so never put it in a file that visitors can open, in GitHub or in an email. To take the access back, delete the token on the same Cloudflare page.

## On a free Oracle server

A new Oracle Cloud server needs two things that other hosting usually has already. It also has no hosting panel, and you don't need one: Claude can set up the web server, PHP, the database and HTTPS directly.

**1. Open it to visitors.** A new server is closed to the internet, except for signing in to it (SSH). So the app can be installed correctly and its address still doesn't open. There are two locks, and both have to be opened for ports 80 and 443:

- **At Oracle:** Networking → Virtual cloud networks → your network → your subnet → its **security list** → **Add ingress rules**. Source `0.0.0.0/0`, protocol TCP, destination ports `80,443`.
- **On the server itself.** Ubuntu from Oracle blocks these ports too:
  ```bash
  sudo iptables -I INPUT 1 -p tcp -m multiport --dports 80,443 -j ACCEPT
  sudo netfilter-persistent save
  ```
  On Oracle Linux:
  ```bash
  sudo firewall-cmd --permanent --add-service=http --add-service=https
  sudo firewall-cmd --reload
  ```

Don't remove the rule for port 22, or you lock yourself out, and never open the database port (3306). Then point `mail.yoursite.org` at the server's public IP address with an A record where your DNS is, turn on HTTPS, and open the address from a phone that is not on your Wi-Fi.

If the DNS is at Cloudflare, set **SSL/TLS** there to **Full (strict)** once the server has its own certificate. "Flexible" can make the page reload forever.

**2. Email can't go out the usual way.** Oracle blocks port 25, which servers use to send email by themselves ([Oracle's notice](https://docs.oracle.com/en-us/iaas/releasenotes/changes/f7e95770-9844-43db-916c-6ccbaf2cfe24/index.htm)). So *This server's own mail* and a website without a mail service won't work there. Send from a connected **Gmail** address, or under **Outgoing mail** pick **SMTP2GO** (port 2525) or **Amazon SES** (port 587). Then press **Send me a test email**.

## Tips for Claude (or another AI)

Learned while building and changing this app. Read the steps above first.

**How to work**

- **Go one step at a time, in plain words.** Many people have never opened Google Cloud or a DNS page: tell them which button to press, then wait until they say what they see.
- **Keep a CHANGES.md outside the app's folder** listing every file you changed and why, because an update replaces the app's files.
- **Look at the mail records the domain already has before adding any.** A domain may have only one SPF record: add the new service to the existing one, because a second one breaks both.
- **Don't touch the MX records.** Chabad Mail does not receive mail by itself, and a wrong MX record stops the whole office's email.

**Testing without bothering anyone**

- **Never send a test to a real list.** Use one or two addresses of the owner's, and made-up people in Contacts.
- **"Send test" goes to the From address itself**, not to the people on the To line, and it is not tracked. To test opens and clicks, send a real email to yourself.
- **Test opens from a phone or browser that is not signed in to the app.** Your own signed-in views are left out, so it can look as if tracking is broken.
- **Before sending again, check Sent and Activity.** If a send seems stuck, find out whether it reached the server first, or people get it twice.
- **Test with a photo attached, from the computer they really use.** Small emails can work while a large upload stalls.

**What the numbers mean**

- **An open is a hint, not proof.** Gmail, Yahoo and Apple load pictures through their own servers, and security scanners open links by themselves. Never tell the owner "this person read it" from an open alone.
- **The place of a Gmail open is Google's, not the reader's.** There is no way around it. Only a click shows the reader's own connection, so keep the app's careful wording if you change those screens.

- **Check that cities work before you say the install is done.** Without WordPress they may not show on a small server. Follow [If cities are missing](#if-cities-are-missing), and if they still don't, tell the shliach.

**Shabbat**

- **"No scheduled emails on Shabbat" is off until someone turns it on** (Settings, new in 3.0; before that it was always on). Ask the owner, and set the hours together: Friday should start before the earliest candle lighting of the year, and Saturday should end after the latest nightfall. Set the right time zone too. Better, new in 4.0: **Automatic Shabbat and Yom Tov times** in the same place, which knows Yom Tov too. **Not covered:** pressing Send right then.

**Phones**

- **On an iPhone, notifications work only from the Home Screen app.** Add it there first, then switch them on.
- **If a notification arrives without details, open the app once** on that phone. It then gives the server the keys needed to put the text inside.
- **Notification badges on Android must be a white shape on a transparent background.** A full-color picture shows as a white square.
- **If Android will not reinstall right after an uninstall, restart the phone** before looking for a fault on the server.

**Changing the app**

- **Ask before connecting a CRM whether new people should be added to it.** Some want every address saved, others don't want their donor database filled with one-time contacts.
- **Keep it close to Gmail.** People already know where things are there, and it is the design that needed the least explaining.
