# Booking State Machine

This document describes the booking states used by the Travel Booking API,
the events that cause transitions, and the side effects of each transition.

The implementation intentionally keeps the state machine small:

- HELD
- CONFIRMED
- ISSUED
- EXPIRED
- CANCELLED

Payment has its own state:

- PENDING
- SUCCEEDED
- FAILED
- REFUND_REQUIRED

The airline stub is idempotent using an `Idempotency-Key`.

---

## 1. Booking State Table

| From | Event | To | Side Effects |
|---|---|---|---|
| — | Customer creates hold | `HELD` | Decrease `fare.seats_left`; snapshot fare price; create customer token; set 20-minute expiry |
| `HELD` | Payment succeeds while hold is valid | `CONFIRMED` | Payment becomes `SUCCEEDED`; airline booking request is attempted |
| `CONFIRMED` | Airline booking succeeds | `ISSUED` | Store airline PNR |
| `HELD` | Hold expires | `EXPIRED` | Release one seat |
| `HELD` | Customer cancels | `CANCELLED` | Release one seat; pending payment remains pending |
| `HELD` | Customer cancels after payment succeeded | `CANCELLED` | Release one seat; payment becomes `REFUND_REQUIRED` |
| `CONFIRMED` | Customer cancels | `CANCELLED` | Payment becomes `REFUND_REQUIRED` when applicable |
| `ISSUED` | Customer cancels | `CANCELLED` | Payment becomes `REFUND_REQUIRED` when applicable |
| `CANCELLED` | Customer attempts cancellation again | — | Return `409`; no side effects |
| `EXPIRED` | Customer attempts cancellation | — | Return `409`; no side effects |

---

# 2. Normal Booking Flow

```text
                    create hold
                        │
                        ▼
                      HELD
                        │
                payment succeeds
                        │
                        ▼
                   CONFIRMED
                        │
               airline succeeds
                        │
                        ▼
                     ISSUED