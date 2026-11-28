# Bus Booking Laravel Backend

Implemented foundation: companies, buses/seats, terminals/routes, trips, search, temporary seat holds, transactional bookings, encrypted passenger identity fields, idempotent payment callbacks, and ticket issuance.

## Setup

```powershell
Set-Location backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

## Deploying with compose

1. Copy `.env.example` at the repository root to `.env` and fill in every secret. Compose refuses to start while one is missing.
2. On a server, set `APP_DOMAIN` to your domain, `APP_SCHEME=https`, `PUBLIC_PORT=443` and `SESSION_SECURE_COOKIE=true`, and point the domain's DNS at the machine. Caddy obtains and renews the HTTPS certificate automatically; ports 80 and 443 must be reachable.
3. `podman compose up -d --build`, then `podman compose exec app php artisan migrate --force`.

Rootless Podman refuses ports below 1024 by default; allow them once with `sudo sysctl -w net.ipv4.ip_unprivileged_port_start=80` (persist it in `/etc/sysctl.d/`). Postgres and Redis are published on 127.0.0.1 only. The `scheduler` service must stay running: it releases expired seat holds and unpaid bookings every minute, generates trips from schedules, and runs backups.

### Stability

- Two PHP-FPM replicas (`app`, `app-replica`) sit behind nginx, which fails over between them in 3s, so restarting or losing one does not take the API down. nginx re-resolves container addresses every 10s, so restarted containers are picked up without restarting nginx.
- `storage/app` (uploads, generated documents, backups) is the shared `app_storage` volume, so files survive container recreation and every Laravel container sees the same files. Backups still live on the same machine: set `BACKUP_DISK` to an off-site disk (e.g. S3) for real disaster recovery.
- Every Laravel container runs `php artisan optimize` at start. The queue worker exits every hour (or above 192 MB) and is restarted fresh; PHP workers recycle after 500 requests.
- All long-running services have health checks (`podman ps` shows `healthy`). On a Linux server, enable `podman-restart.service` (`systemctl --user enable podman-restart` for rootless) so the stack comes back after a reboot.

Production must use HTTPS. Card data is never stored.

## Real data and first-time setup

`php artisan db:seed` loads only what a real installation needs: roles, permissions and well-known Zimbabwean bus termini (no coordinates or contacts). It creates no operators, buses, trips or logins.

1. `php artisan app:create-platform-administrator you@example.com` creates the super administrator and prints a temporary password.
2. The administrator adds and corrects stations and approves bus insurance and permits under **Admin → Stations & bus approvals**, and approves operators under **Operator approvals**.
3. Each operator adds buses (seats are generated automatically) and uploads their documents under **Fleet**, then adds routes, timetables and fares under **Routes, timetables & prices**. Timetables create trips for the next 60 days and the scheduler keeps extending them; changing a timetable's fare reprices unsold future departures only.

Sample operators, trips and demo logins for development: `php artisan db:seed --class=DemoDataSeeder` (refuses to run in production).

## Payment methods

`GET /api/v1/payment-methods` lists what passengers can use right now, and the web and mobile apps render exactly that list; the payment endpoints reject anything else.

- **Test payment** (`demo`): only while `PAYMENTS_DEMO_ENABLED=true` in the root `.env`. It confirms instantly and takes no money, so set it to `false` before taking real bookings.
- **EcoCash, OneMoney, InnBucks, Paynow, Visa, Mastercard**: offered only once that gateway's `*_INITIATE_URL` (and API key and webhook secret) are set; the provider confirms through the signed webhook.
- **WhatsApp, bank transfer, cash at an office, agent**: confirmed by operator staff under Finance → Payments to confirm. Bank transfer shows the operator's own bank details (company profile), or `BANK_TRANSFER_INSTRUCTIONS` as a fallback.
- **Wallet top-ups** accept only methods that confirm themselves (test payment and configured gateways).

## Go-live, notifications, backups and error alerts

Follow `GO-LIVE.md` (repository root) for a launch, and run `php artisan app:check-go-live-readiness` on the server: it fails while anything required for real bookings is missing, and test-uploads a file to the backup bucket (`--skip-backup-upload` to skip that).

- **Notifications** go only to channels that have a provider configured. Email and in-app always work; WhatsApp works once `WHATSAPP_CLOUD_PHONE_NUMBER_ID` and `WHATSAPP_CLOUD_ACCESS_TOKEN` are set (Meta WhatsApp Cloud API, sent as the approved `WHATSAPP_CLOUD_TEMPLATE` with the message as its one variable). Tickets go to the booking's email plus WhatsApp, or SMS if only `SMS_GATEWAY_URL` is set. Local numbers such as `0771 234 567` are treated as Zimbabwean.
- **Off-site backups:** `BACKUP_DISK=s3` with the `AWS_*` settings sends database and file backups to any S3-compatible bucket. Backups are encrypted with `APP_KEY`, so keep a copy of it away from the server.
- **Error alerts:** `ERROR_ALERT_EMAIL` receives an email for each unexpected error, at most once per error every `ERROR_ALERT_THROTTLE_MINUTES` (15).

## WhatsApp ordering and staff-confirmed payments

Passengers can choose WhatsApp at checkout. Their seats are held for `WHATSAPP_ORDER_HOLD_MINUTES` and they are sent to the operator's WhatsApp number (company `support_information.whatsapp_number`, set on the operator Finance page, or `WHATSAPP_ORDER_NUMBER` as a fallback) with the booking reference and amount prefilled. The operator takes payment directly and confirms it under **Finance → Payments to confirm**, which issues the tickets. Bank transfer, POS and cash payments are confirmed the same way.

- `GET /api/v1/operator/pending-payments`
- `POST /api/v1/operator/pending-payments/{payment}/confirmation` with `collected_via`, optional `reference` and `note`
- `POST /api/v1/operator/pending-payments/{payment}/decline` with `reason` (releases the seats)

## API (`/api`)

- `GET /trips?origin_terminal_id=1&destination_terminal_id=2&date=2026-09-01`
- `GET /trips/{trip}`
- `POST /trips/{trip}/seat-locks` with `seat_ids`
- `POST /trips/{trip}/bookings` with `lock_token`, contact fields, and passengers
- `GET /bookings/{booking}` (authenticated owner/operator)
- `POST /payments/webhooks/{provider}`

Webhooks use `X-Signature: HMAC-SHA256(raw_body, PAYMENT_WEBHOOK_SECRET)`. A complete successful payment confirms the booking and issues one ticket per passenger.

The database is the double-booking correctness boundary through unique constraints, transactions, and row locks. All future operator endpoints must scope private records to the authenticated user's `company_id`.

Next phases: Sanctum authentication and granular RBAC, operator CRUD policies, payment adapters, QR/PDF rendering, boarding, notifications, settlements, GPS, parcels, GraphQL, and analytics.
