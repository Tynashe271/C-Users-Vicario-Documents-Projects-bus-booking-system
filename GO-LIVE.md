# Go-live checklist: WhatsApp, bank transfer and cash launch

This launch takes real bookings without online card or mobile-money payments. Passengers pay the operator over **WhatsApp, bank transfer or cash**, and operator staff confirm each payment under **Finance → Payments to confirm**, which issues the tickets. Tickets and updates reach passengers by **email and WhatsApp**.

Work through the sections in order. `php artisan app:check-go-live-readiness` (step 5) checks most of the configuration for you.

## 1. Accounts to set up first

- [ ] **Server and domain.** A Linux server with Podman, and a domain (for example `book.your-domain.co.zw`) whose DNS points at the server. Ports 80 and 443 must be open.
- [ ] **Outgoing email (SMTP).** Any SMTP provider, such as your domain's mail host, Brevo, Mailgun or Amazon SES. Send from an address on your own domain (for example `tickets@your-domain.co.zw`) and set up SPF and DKIM so tickets don't land in spam.
- [ ] **Off-site backup bucket.** An S3-compatible bucket in a different place from the server. Cloudflare R2 and Backblaze B2 are cheap. Create a key that can read and write **only that bucket**.
- [ ] **Error alert inbox.** An email address someone reads every day.
- [ ] **WhatsApp Cloud API** (for sending tickets and updates):
  1. Create a Meta Business account. Business verification is **optional to start**: unverified, WhatsApp only messages a limited number of different people per day (Meta has allowed 250; WhatsApp Manager shows your current limit). Verification needs registration documents, so do it once the business is registered.
  2. At developers.facebook.com, create an app of type *Business* and add the **WhatsApp** product.
  3. Add a phone number for sending. Use a number that is **not** active in the normal WhatsApp app. Keep it separate from the operators' WhatsApp ordering numbers.
  4. In WhatsApp Manager, create a message template:
     - Name: `mufambi_update`
     - Category: **Utility**
     - Language: English (`en`)
     - Body: `Hello, here is an update about your Mufambi bus booking: {{1}}`
     - Sample for `{{1}}`: `Ticket for booking BK7Q2M: Your booking BK7Q2M is confirmed. Download your ticket(s): | Tendai Moyo: https://book.your-domain.co.zw/...`
     Wait for approval. If you use a different name or language, set `WHATSAPP_CLOUD_TEMPLATE` and `WHATSAPP_CLOUD_TEMPLATE_LANGUAGE` to match.
  5. In Business Settings → System users, create a system user and give it the app and the WhatsApp account. Then generate a **permanent** token with the `whatsapp_business_messaging` permission. The temporary token on the app dashboard expires after 24 hours.
  6. Note the **Phone number ID**. It's shown under WhatsApp → API Setup and is not the phone number itself.
  7. Add a payment method in WhatsApp Manager. Meta charges per utility message after the free allowance.

## 2. Production `.env`

On the server, copy `.env.example` (repository root) to `.env` and fill in:

- [ ] `APP_DOMAIN=<your domain>`, `APP_SCHEME=https`, `PUBLIC_PORT=443`, `SESSION_SECURE_COOKIE=true`
- [ ] `APP_KEY`: generate with `php artisan key:generate --show`. **Store a copy in a password manager away from the server.** Backups are encrypted with this key, so without it they can't be restored.
- [ ] `DB_PASSWORD`, `REDIS_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `PAYMENT_WEBHOOK_SECRET`: long random strings (`openssl rand -hex 32`)
- [ ] `PAYMENTS_DEMO_ENABLED=false`
- [ ] `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`
- [ ] `WHATSAPP_ORDER_NUMBER`: a fallback WhatsApp ordering number for operators who haven't set their own (optional)
- [ ] `BANK_TRANSFER_INSTRUCTIONS`: fallback bank details for operators who haven't entered their own (optional)
- [ ] `WHATSAPP_CLOUD_PHONE_NUMBER_ID`, `WHATSAPP_CLOUD_ACCESS_TOKEN`
- [ ] `BACKUP_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT` (see the comments in `.env.example` for R2 and B2)
- [ ] `ERROR_ALERT_EMAIL`

`APP_ENV=production` and `APP_DEBUG=false` are already set by `compose.yaml`. Never commit `.env`.

## 3. Deploy

- [ ] Allow low ports for rootless Podman: `sudo sysctl -w net.ipv4.ip_unprivileged_port_start=80`, and persist it in `/etc/sysctl.d/`.
- [ ] `podman compose up -d --build`
- [ ] `podman compose exec app php artisan migrate --force`
- [ ] `podman compose exec app php artisan db:seed --force` (roles and Zimbabwe stations only, no demo data)
- [ ] `systemctl --user enable podman-restart` so the stack comes back after a reboot.
- [ ] `podman ps` shows every service as `healthy`, and `https://<your domain>` loads with a valid certificate.

## 4. First-time setup

- [ ] `podman compose exec app php artisan app:create-platform-administrator you@your-domain.co.zw`. Sign in, change the temporary password, and turn on two-factor authentication.
- [ ] **Admin → Stations & bus approvals:** correct the station list and deactivate stations you don't serve.
- [ ] For each operator:
  - [ ] The operator registers, and you approve them under **Admin → Operator approvals**.
  - [ ] **Finance:** WhatsApp ordering number and bank details.
  - [ ] **Fleet:** buses, plus insurance and route permit documents. You approve these under **Stations & bus approvals**.
  - [ ] **Routes, timetables & prices:** routes, timetables and fares. Check that trips appear in search for the coming days.
  - [ ] Staff who confirm payments have accounts and know where **Finance → Payments to confirm** is.

## 5. Automated check

- [ ] `podman compose exec app php artisan app:check-go-live-readiness`

It fails (exit code 1) on any of these: not in production mode, no HTTPS, test payments on, email not configured, backups not going to a bucket or the bucket rejecting a test upload, no error alert address, no administrator, no stations. It warns when WhatsApp notifications, approved operators or a WhatsApp ordering number are missing. Fix every FAIL before launch.

## 6. Dress rehearsal with real money

Use your own phone and a small amount.

- [ ] Search a real route on the website and on the Android app.
- [ ] Book a seat and choose **WhatsApp**. WhatsApp opens with the booking reference and amount prefilled.
- [ ] As operator staff, confirm the payment under **Finance → Payments to confirm**.
- [ ] The ticket arrives **by email and on WhatsApp**, and the PDF link opens and shows the QR code.
- [ ] Repeat with **bank transfer** (the right bank details are shown), and decline one payment: the seat becomes available again.
- [ ] Book, then don't pay. The seat is released after the hold time (`WHATSAPP_ORDER_HOLD_MINUTES`, 60 by default).
- [ ] Trigger an error alert. For example, briefly stop the database with `podman compose stop postgres`, load a page, then start it again. Check that the alert email arrives.

## 7. Backups and restore

- [ ] `podman compose exec app php artisan system:backup-database` and `system:backup-files`, then confirm the files appear in the bucket.
- [ ] `podman compose exec app php artisan system:verify-backup` passes.
- [ ] Practise a restore once on a **separate test machine** (it overwrites data): `php artisan system:restore-database <path> --force`, using the same `APP_KEY`.
- [ ] Backups then run nightly (02:00 to 03:30, Harare time) as long as the `scheduler` container is running.

## 8. Launch day

- [ ] Run `app:check-go-live-readiness` once more.
- [ ] Tell operators which payment methods passengers will see, and that tickets are issued only once they confirm the payment.
- [ ] Have someone watch **Payments to confirm** during operating hours. Unconfirmed bookings release their seats when the hold time runs out.

## After launch

- **Daily:** read the error alert inbox. Check that last night's backup is in the bucket (`system:verify-backup` runs at 03:00).
- **Weekly:** `podman ps` all healthy; disk space on the server; WhatsApp Manager quality rating and spend.
- **Monthly:** apply updates (`git pull`, `podman compose up -d --build`, `migrate --force`).
- **Next step:** connect a real online payment gateway (Paynow, which covers EcoCash, OneMoney and cards). Until then, online payment methods stay hidden from passengers.
