# Travel.pk Booking API — Assessment Submission

A small HTTP service that takes a flight fare from hold through payment to issued ticket.
Built with Laravel 11, SQLite, and a queue worker for async webhooks.

---

## Stack

| Layer | Choice |
|---|---|
| Framework | Laravel 12 |
| Language | PHP 8.3 |
| Database | mysql (single file, zero setup) |
| Queue | Laravel database queue (no Redis needed) |
| Auth | Custom middleware — hashed partner keys + opaque customer tokens |
| HTTP Client | Laravel `Http` facade (Guzzle) |
| Tests | PHPUnit via `php artisan test` |

---

## Install

```bash
git clone <repo>
cd travel-booking-api

cp .env.example .env

composer install

php artisan key:generate
```

`.env` values you must set (`.env.example` ships with safe defaults for local):

```env
DB_CONNECTION=sqlite
DB_DATABASE=/absolute/path/to/database/database.sqlite

PSP_WEBHOOK_SECRET=any-random-string-you-choose
PSP_URL=http://127.0.0.1:8000
AIRLINE_URL=http://127.0.0.1:8000
AIRLINE_TIMEOUT=3
AIRLINE_RETRY_TIMES=1
AIRLINE_MODE=normal   # normal | slow | flaky
API_PARTNER_KEY=tpk_test_localdevkey
```

```bash

php artisan migrate

php artisan db:seed --class=FareSeeder
php artisan db:seed --class=PartnerApiKeySeeder
```

The seeder prints the partner API key to the terminal. Copy it — it is the only time it is shown in plain text.

---

## Run

You need three terminals.

**Terminal 1 — API server**
```bash
php artisan serve
```


**Terminal 3 — Hold expiry scheduler** (runs every minute)
```bash
php artisan schedule:work
```

Or run expiry manually at any time:
```bash
php artisan bookings:expire
```

---

## Run Tests

```bash
php artisan test
```

All tests run in a single command. The database is refreshed between each test using `RefreshDatabase`.

---

## API Endpoints

All routes are prefixed `/api`. Money is integer paisa throughout — no floats.

### Authentication

Two mechanisms:

**Partner key** — used by the booking platform / travel agent
```
Authorization: Bearer <partner-key>
```
Keys are stored as bcrypt hashes. Never stored in plain text.

**Customer token** — issued at hold creation, valid 24 hours, scoped to one booking
```
Authorization: Bearer cust_tok_<random>
```
Using a customer token on the wrong booking reference returns `404`, not `403`.

---

### GET /api/fares

Returns all seeded fare offers.

**Auth:** Partner key — scope `fare:read`

**Response 200**
```json
{
  "data": [
    {
      "id": 1,
      "origin": "LHE",
      "destination": "KHI",
      "flight_number": "TP101",
      "base_price": 700000,
      "taxes": 80000,
      "total": 780000,
      "seats_left": 5,
      "refundable": true,
      "fare_rules": "Refundable with applicable cancellation charges."
    }
  ]
}
```

`700000 paisa = PKR 7,000.00`

---

### POST /api/holds

Creates a booking hold. Decrements `seats_left` atomically using `SELECT ... FOR UPDATE`. Snapshots the price at this moment. Returns a 20-minute expiry and an opaque customer token.

**Auth:** Partner key — scope `booking:create`

**Request**
```json
{
  "fare_id": 1,
  "customer_name": "Hammad Khan",
  "customer_email": "hammad@example.com",
  "customer_phone": "03001234567"
}
```

**Response 201**
```json
{
  "data": {
    "reference": "TPK-A1B2C3",
    "status": "HELD",
    "base_price": 700000,
    "taxes": 80000,
    "total": 780000,
    "expires_at": "2026-08-25T16:20:00.000000Z",
    "customer_token": "xK9mQ2..."
  }
}
```

**Response 409** — no seats available
```json
{ "message": "No seats available." }
```

---

### POST /api/bookings/{reference}/payment

Starts a payment. Calls the PSP stub, which returns 202 immediately and sends a webhook asynchronously within 0–2 seconds. Requires an `Idempotency-Key` header. Replaying the same key and body returns the original payment record. Replaying with a different body returns 409.

**Auth:** Customer token

**Headers**
```
Idempotency-Key: <client-generated-uuid>
```

**Request**
```json
{
  "payment_method": "card"
}
```

**Response 202** — payment created
```json
{
  "data": {
    "payment_id": 1,
    "status": "PENDING",
    "amount": 780000,
    "psp_reference": "PSP-XYZ123"
  }
}
```

**Response 200** — idempotency replay (same key + same body)
```json
{
  "data": {
    "payment_id": 1,
    "status": "PENDING",
    "amount": 780000,
    "psp_reference": "PSP-XYZ123"
  }
}
```

**Response 409** — same key, different body
```json
{ "message": "Idempotency-Key was already used with a different request." }
```

**Response 409** — hold expired
```json
{ "message": "Booking hold has expired." }
```

---

### POST /api/webhooks/psp

Receives the PSP payment result. Verified with HMAC-SHA256 + timestamp (rejects payloads older than 5 minutes). Idempotent — replayed webhooks for an already-processed payment return 200 without side effects.

**Auth:** HMAC-SHA256 signature in `X-PSP-Signature` header

**Request**
```json
{
  "payment_id": 1,
  "psp_reference": "PSP-XYZ123",
  "status": "succeeded",
  "timestamp": 1756120000
}
```

Signature payload: `payment_id|psp_reference|status|timestamp` — HMAC-SHA256 with shared secret.

**Response 200** — processed
```json
{ "message": "Webhook processed." }
```

After a successful webhook the service:
1. Updates payment → `SUCCEEDED`
2. Checks booking is still `HELD` and not expired
3. Updates booking → `CONFIRMED`
4. Calls airline stub with a 3-second timeout and 1 retry (same `Idempotency-Key` on retry)
5. Updates booking → `ISSUED` with PNR if airline succeeds

---

### GET /api/bookings/{reference}

Returns booking details.

**Auth:** Customer token (scoped to this booking — wrong booking returns 404)

**Response 200**
```json
{
  "data": {
    "reference": "TPK-A1B2C3",
    "status": "ISSUED",
    "fare_id": 1,
    "base_price": 700000,
    "taxes": 80000,
    "total": 780000,
    "customer_name": "Hammad Khan",
    "customer_email": "hammad@example.com",
    "customer_phone": "03001234567",
    "expires_at": "2026-08-25T16:20:00.000000Z"
  }
}
```

---

### POST /api/bookings/{reference}/cancel

Cancels a booking. Refund is calculated per fare rules: refundable fares refund the full `booking.total`; non-refundable fares refund zero. If the payment is still `PENDING` when cancel is called, the booking is marked `CANCELLED` immediately and the refund is deferred — when the PSP webhook later reports success it will mark the payment `REFUND_REQUIRED` instead of issuing a ticket.

**Auth:** Customer token (scoped to this booking)

**Response 200**
```json
{
  "data": {
    "reference": "TPK-A1B2C3",
    "status": "CANCELLED",
    "refund_amount": 780000
  }
}
```

`refund_amount` is 0 for non-refundable fares.

---

### POST /api/psp/payments *(PSP Stub)*

Fake PSP endpoint. Returns 202 immediately and dispatches a queue job to call `/api/webhooks/psp` after 0–2 seconds.

**Request**
```json
{ "payment_id": 1, "amount": 780000 }
```

**Response 202**
```json
{
  "status": "accepted",
  "psp_reference": "PSP-XXXXXX",
  "payment_id": 1
}
```

---

### POST /api/airline/bookings *(Airline Stub)*

Fake airline endpoint. Requires `Idempotency-Key` header. Returns the same PNR for repeated requests with the same key (duplicate-safe via `SELECT ... FOR UPDATE` on the idempotency key).

**Modes** — set via `AIRLINE_MODE` env var:
- `normal` — responds immediately
- `slow` — sleeps 6 seconds (triggers the 3-second timeout in the main service)
- `flaky` — returns 503

**Request**
```json
{
  "booking_reference": "TPK-A1B2C3",
  "passenger_name": "Hammad Khan"
}
```

**Response 201**
```json
{
  "status": "confirmed",
  "booking_reference": "TPK-A1B2C3",
  "pnr": "ABCXYZ"
}
```

---

## Architecture Decisions

**Why SQLite?**
Zero setup for an assessment. The locking behaviour (`SELECT ... FOR UPDATE`) works correctly with SQLite in WAL mode for the test scenarios here.

**Why database queue instead of Redis?**
Same reason — zero external dependencies. The PSP webhook job is dispatched to the `jobs` table. A queue worker processes it asynchronously, which correctly models the real PSP behaviour of returning 202 then calling back later.

**Why is the airline stub in the same app?**
The brief allows it. In production it would be a separate service. The `AIRLINE_URL` and `PSP_URL` env vars can point to a different host if needed.

**Idempotency key scope**
Payment idempotency keys are scoped per booking (`WHERE booking_id = ? AND idempotency_key = ?`). This means the same string key used for two different bookings does not collide. The body hash catches same-key-different-body attempts.

**Customer token is opaque**
A random 64-character string stored in plain text in `customer_tokens`. Not a JWT — a JWT would encode the booking ID in its payload, which leaks information. The token is mapped to `booking_id` in the database.

**Hold expiry**
The `bookings:expire` command runs every minute via the scheduler. It chunks through expired HELD bookings and releases seats inside individual transactions with `lockForUpdate`, so concurrent workers do not double-release seats.

**Refund calculation**
The assessment provides a binary `refundable` flag per fare. Refundable = full `booking.total` refunded. Non-refundable = zero. `booking.total` is the snapshotted amount at hold creation — never recalculated from the current fare price.

---

## Tradeoffs

**Partner key lookup is O(n)**
The `PartnerAuthentication` middleware loads all partner keys and runs `Hash::check()` on each one. With bcrypt this is slow even for small numbers of keys. For production: store a fast non-secret prefix alongside the hash and use `WHERE key_prefix = ?` first, then hash-check only the matching row.

**No queue retry on airline failure**
When the airline times out, the booking stays in `CONFIRMED` and the webhook returns 202. There is no automatic background retry to attempt ticketing again. In production this would be a separate reconciliation job. For this assessment the state is preserved and the retry can be triggered by re-sending the webhook or a manual process.

**Scheduler requires a running process**
`php artisan schedule:work` or a cron entry is needed for hold expiry to fire. If the process dies, holds do not expire until it restarts. Expiry is also checked inline when a payment is attempted on an expired hold, so the seat is not double-sold — expiry is purely about releasing it back to inventory.

**No rate limiting**
Partner key endpoints have no rate limiting. Easy to add with Laravel's `throttle` middleware.

---

