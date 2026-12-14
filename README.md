# Pixelforge image studio

A Laravel 13 + Vue 3 + Inertia app where signed-in users generate images through the Pixelforge API. Each user pays Pixelforge's cost plus 25%. They see the price before submitting and watch the generation progress live. The exact cost is recorded once the image is done.

## Running it locally

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
composer dev        # web server, queue worker, logs and Vite
php artisan schedule:work   # in another terminal: runs the reconciler every minute
```

Fill in `.env`:

| Variable                    | What                                                                                                       |
| --------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `PIXELFORGE_API_KEY`        | An API key for **this environment**. Use one key per environment, because `/v1/usage` is reported per key. |
| `PIXELFORGE_WEBHOOK_SECRET` | The `whsec_…` signing secret of that key.                                                                  |

Point the key's webhook URL at `https://<your tunnel or host>/api/webhooks/pixelforge`.

Other commands:

- `php artisan app:make-admin you@example.com` unlocks the admin report.
- `composer test` runs Pint, then the test suite.
- `vendor/bin/phpstan` runs static analysis.
- `npm test` checks that the browser cost estimate matches the server one.

## How it works

### Money

- **Units.** Money is stored as **integer nanodollars** (`bigint`, 1 USD = 10⁹). That is the precision Pixelforge reports costs in (`/v1/usage` has 9 decimals). Rate strings are parsed with `brick/math`, so no floats are involved anywhere.
- **Provider cost.** `Σ tokens × rate per 1M`, computed from the `usage` and `rates` on the generation itself (rates are fixed when it's created).
- **User charge.** `provider cost × 1.25`, rounded _up_ to the nanodollar. With the published rates it is always exact.
- **Display.** Amounts show to 4 decimals (`$0.0785`); hover for the exact value. The admin report shows all 9 decimals.

### Estimate vs actual

Image tokens and output tokens are known up front. Text tokens (±15%) and reasoning tokens (a min–max range per quality) are only known after the generation runs. So the form shows a **range**, and the **maximum is reserved** from the user's balance. When the generation finishes:

- **It succeeded:** the exact cost is charged (always ≤ the reserve) and the reserve is released.
- **It failed:** the reserve is released and nothing is charged.

The user sees one rule: "you never pay more than the estimate".

### Lifecycle and robustness

`submitting → queued → processing → succeeded | failed`

1. **Creating.** `GenerationService` creates the local record and reserves credits in one transaction, then queues `SubmitGeneration`.
2. **Submitting.** The job POSTs to Pixelforge with the local UUID as `Idempotency-Key` and in `metadata.local_id`. Re-sending after a timeout or crash can never create (or bill) a second generation.
    - **Concurrency limit (3):** the job holds the generation locally while 3 are already running, and otherwise waits as Pixelforge's `Retry-After` asks. The UI shows "Waiting for a free Pixelforge slot". It gives up after 15 minutes, free of charge.
    - **Rate limit:** the job waits as long as `Retry-After` says.
    - **Overloaded / 5xx / network errors:** exponential backoff, up to 5 times.
    - **Content policy, validation, daily limit:** the generation fails immediately and the user is not charged.
3. **Updates.** Webhooks, POST responses and polling all go through **one state machine** (`GenerationStateMachine::apply`). It runs under a row lock, and a status only ever moves _forward_, so a late `processing` can't undo a `succeeded`. Money moves only on the transition into a final state.
4. **Webhooks.**
    - The HMAC-SHA256 signature is checked over the raw body, timestamps older than 5 minutes are rejected, and the comparison is constant-time.
    - Each `evt_…` id is stored under a unique index in the same transaction as its effect. A duplicate delivery is skipped; a failed one is rolled back so Pixelforge's retry works.
    - A webhook that arrives before our POST returned is matched via `metadata.local_id`.
5. **Never twice.** Besides the forward-only state machine, `credit_transactions` has a unique `(generation_id, type)` index, so the database itself refuses a second charge.
6. **Safety net.** `pixelforge:reconcile` runs every minute. It polls generations that have gone quiet for more than 2 minutes (in case webhooks never arrive), and re-queues submissions whose job was lost.

### Balances

`users.balance_nano` is the sum of an append-only ledger (`credit_transactions`: bonus, purchase, charge). `users.reserved_nano` is the sum of open reserves. Available = balance − reserved. New accounts get $2.00 of welcome credits, and "Buy credits" adds fake $5/$10/$25 packs.

### Admin report

`/admin/report` (admins only) shows credit spend, provider cost and profit per **UTC day of completion** (the way Pixelforge bills them) and per user. Each day is checked against `GET /v1/usage` for the same key: generations, all four token totals, and the cost to the nanodollar.

## Trying the failure modes

The generate form has a "Test keywords" helper that appends Pixelforge's keywords to the prompt:

| Keyword        | Expected in the app                                                          |
| -------------- | ---------------------------------------------------------------------------- |
| `[fail]`       | Fails after being accepted; shows "Not charged" and the reserve is released. |
| `[duplicate]`  | Every webhook arrives twice; still charged once.                             |
| `[slow]`       | Stays in Processing for 60–90 s.                                             |
| `[blocked]`    | Rejected at submission (content policy), free.                               |
| `[overloaded]` | Retried with backoff, then fails free of charge.                             |

Submit more than 3 at once to see "Waiting for a free Pixelforge slot".

## Code map

| Path                                            | Purpose                                                                                                                                                          |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Billing/`                                  | `Money`, `PricingCalculator`, `CreditLedger`                                                                                                                     |
| `app/Pixelforge/`                               | API client, errors, webhook signature                                                                                                                            |
| `app/Generations/`                              | `GenerationService`, `GenerationStateMachine`, `WebhookProcessor`                                                                                                |
| `app/Jobs/SubmitGeneration.php`                 | Submission with retries                                                                                                                                          |
| `app/Console/Commands/ReconcileGenerations.php` | Polling fallback                                                                                                                                                 |
| `app/Reports/SpendReport.php`                   | Admin report and reconciliation                                                                                                                                  |
| `resources/js/pages/Generate.vue`               | Composer + live history                                                                                                                                          |
| `resources/js/lib/pricing.ts`                   | Client-side mirror of the estimate (display only; the server is authoritative)                                                                                   |
| `tests/`                                        | Unit tests for the money maths and signatures; feature tests for webhooks (duplicates, out of order, early arrival), submission retries, balances and the report |
