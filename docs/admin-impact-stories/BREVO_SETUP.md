# Brevo email setup (manual, optional)

Automated tests never contact Brevo. Every test uses mocked HTTP responses, and
`Http::preventStrayRequests()` blocks any unexpected call. This guide is only for
a **manual** check with your **own** email address.

## What was verified against the official documentation (December 2026)

| Item | Source |
|---|---|
| Endpoint `POST https://api.brevo.com/v3/smtp/email` | developers.brevo.com/reference/sendtransacemail |
| Auth header `api-key: <key>` | same page and the "Key concepts" page |
| Body: `sender {email,name}`, `to [{email,name}]`, `subject`, `htmlContent`, optional `textContent`, `tags` | same page |
| Success: **HTTP 201** with `messageId` | same page |
| Errors: 400 (bad request), 401 (invalid/missing key), 402, 403, 429 (rate limit); JSON body has a short `code` | "Key concepts" page |
| Rate-limit headers `x-sib-ratelimit-limit`, `-remaining`, `-reset` (seconds) | developers.brevo.com/docs/limit-headers |

The documentation shows an example `IdempotencyKey` header but does not describe
how it behaves, so this project does **not** rely on it. Duplicate prevention is
done locally (unique `dedupe_key` + row locking in the job).

Sender verification: Brevo only sends from a sender address or domain verified in
your Brevo account. Check "Senders, Domains & Dedicated IPs" in the Brevo
dashboard for the current procedure. It may change.

## Steps (Windows PowerShell, inside the project folder)

1. **Create a Brevo account** at https://www.brevo.com (free plan is enough for testing).
2. **Verify a sender.** In Brevo, open *Senders, Domains & Dedicated IPs* → *Senders* → *Add a sender*.
   Use an email address you own, then click the confirmation link Brevo sends you.
3. **Create an API key.** Go to *SMTP & API* → *API Keys* → *Generate a new API key*.
   Copy it once, and never paste it into chat, code, screenshots or Git.
4. **Update your local `.env`.** Do not edit `.env.example` with real values.
   Open `.env` in VS Code and set:
   ```
   BREVO_API_KEY=paste-your-key-here
   BREVO_SENDER_EMAIL=the-verified-sender@your-domain
   BREVO_SENDER_NAME="Truth Uncovered"
   BREVO_ENABLED=true
   QUEUE_CONNECTION=database
   ```
5. **Clear the configuration cache:**
   ```powershell
   php artisan config:clear
   ```
6. **Start the queue worker** in a second terminal and leave it running:
   ```powershell
   php artisan queue:work --tries=5
   ```
7. **Test with your own address.** Register (or use) a citizen account whose email
   is *your* inbox. Submit a report, then, as an administrator, start review or
   verify it. Open **Admin → Email Notifications**:
   * `Accepted by provider` means Brevo returned 201. It is **not** proof the email reached the inbox.
     Check your inbox/spam folder to confirm delivery.
   * `Failed` with HTTP 401 means the key is wrong; 400 usually means the sender is not verified.
   * `Skipped` means `BREVO_ENABLED=false` or the key/sender is missing.

When you finish, set `BREVO_ENABLED=false` again and run `php artisan config:clear`.
Never send test emails to real citizens or third parties.
