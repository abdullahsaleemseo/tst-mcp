# TST MCP website (mcp.trickysofttech.com)

Plain HTML/CSS with a little PHP, made for Hostinger shared hosting. No database and no Composer.

| Page | What it does |
|------|--------------|
| `index.php` | Landing page: what TST MCP does, benefits, screenshots, how it works, plans, FAQ |
| `pricing.php` | 4 plans in PKR (Basic, Standard, Premium, Custom), feature comparison |
| `order.php` | Order form (name, email, plan, country + optional WhatsApp, website, notes) |
| `payment.php` | Payment instructions: JazzCash / Easypaisa for Pakistan, Payoneer for everyone else; WhatsApp link; screenshot upload |
| `contact.php` | Contact form; `contact.php?plan=custom` is the Custom plan form |
| `thank-you.php` | Thank-you page after payment proof or a contact message |

Every order, payment screenshot (attached) and contact message is emailed to `admin_email`.
The customer also gets their order and the link to their payment page.

## Deploy on Hostinger

1. Upload the **contents** of `website/` to `public_html/` of the `mcp.trickysofttech.com` subdomain (File Manager or FTP). Upload the `.htaccess` files too.
2. Copy `inc/config.sample.php` to `inc/config.php` **on the server** and fill in the real values:
   - `secret`: a long random string. Generate one: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.
     The forms refuse orders until a real secret is set.
   - `admin_email`, `from_email` (a mailbox on your domain: hPanel > Emails).
   - `smtp`: host `smtp.hostinger.com`, port `465`, encryption `ssl`, username = the mailbox address, password = the mailbox password.
     Leave `host` empty to use PHP `mail()` instead (less reliable).
   - `plans`: the real prices (text, shown as written, e.g. `Rs. 9,999`), optional `usd`.
   - `payments`: JazzCash and Easypaisa numbers and account names, the Payoneer email and name, `activation_time`.
   - `whatsapp`: your number in international format, digits only (e.g. `923001234567`).
   - Optional: Cloudflare Turnstile keys; `trusted_ip_header` = `HTTP_CF_CONNECTING_IP` if the site is behind Cloudflare.
3. Make sure `storage/` is writable by PHP (755 usually works on Hostinger). Orders are saved as `storage/orders/<ORDER-ID>.json`, screenshots in `storage/uploads/`, mail errors in `storage/logs/mail.log`.
4. hPanel > Advanced > PHP Configuration: PHP 8.1 or newer, with `upload_max_filesize` of at least 6M.
5. Once SSL is active, uncomment the "Force HTTPS" lines in `.htaccess`.
6. Test: place an order, upload a screenshot, and send a contact message. Check your inbox (and spam folder).

**Never commit `inc/config.php`**: it is git-ignored, and holds the secret, SMTP password and payment details.

## Screenshots and logo

Screenshot frames show a placeholder until you add the image. Put these files in `assets/img/screenshots/` (`.png`, `.jpg` or `.webp`; about 1600 px wide):

- `hero-chat`: an AI chat building an Elementor page
- `elementor-result`: the finished page in Elementor
- `history-undo`: the History screen with undo
- `seo-panel`: Rank Math / Yoast fields filled in by the AI

The TST MCP logo is in `assets/img/`: `tst-mcp-logo-light.png` (shown in light mode), `tst-mcp-logo-dark.png` (shown in dark mode) and `tst-mcp-icon.png` (the atom mark, used as the favicon). Replace these three files to change the logo.
The parent logos are `assets/img/tricky-soft-tech-on-light.png` / `-on-dark.png`.

## Spam protection

Always on: CSRF token, hidden honeypot field, a signed time token (the form must be open at least 3 seconds and at most 2 hours), and a per-IP rate limit (5 submissions per 10 minutes per form). Optional: Cloudflare Turnstile.
Uploads are checked by their real content type (JPG, PNG, WebP, PDF only), size-limited, renamed randomly and stored outside the public folders (`storage/` is denied by `.htaccess`).

Order links are signed (`payment.php?order=…&key=…`), so nobody can open someone else's order by guessing IDs.

## Plan features

The feature lists in `inc/bootstrap.php` (`plan_details()`) and the table in `pricing.php` mirror the plugin's plan gating in
`rankorbit-mcp/includes/license/class-plan-gate.php`. Change both together.

## Local test

```bash
cp inc/config.sample.php /tmp/site-config.php   # set a real secret in it
TST_SITE_CONFIG=/tmp/site-config.php php -S 127.0.0.1:8090 -t .
```
