# Hazforge Studio

An image generation app built on the [Pixelforge API](https://pixelforge.promptedit.dev/docs). Users see what an image will cost before they submit, watch it being made, and pay Pixelforge's cost plus 25%. Failed generations are free.

Built with Laravel 13, Inertia, Vue 3, and Pest.

Deployed to Hetzner using [Guppi](https://github.com/haztakki-yritys/guppi), and running at [pixelforge.haztakki.fi](https://pixelforge.haztakki.fi).

## Features

- Generate images from a prompt, size, quality, and up to 4 reference image URLs, with a price range shown before submitting
- History with live status, estimated and actual cost, and the image, with "Try again" on anything that failed
- Signed webhooks from Pixelforge, safe against repeats and late arrivals
- Per-user credit, with a fake "Buy credits" button
- An admin report of spend, Pixelforge cost, and profit per day and per user, checked against Pixelforge's own usage figures
- Finished images copied to our own bucket, since Pixelforge's links expire after 24 hours

## How money works

Money is stored as whole numbers of nanodollars, so one dollar is 1,000,000,000. Pixelforge bills to 9 decimal places, and this holds every amount exactly.

The user pays Pixelforge's cost times 1.25, rounded up to the next nanodollar. The cost comes from the token counts and prices Pixelforge returns with the finished generation. Pixelforge locks the prices when a generation is created, so a price change while it runs doesn't affect it. A test reproduces the example from Pixelforge's docs ($0.373875000) to the last digit.

Every amount is shown exactly, such as $0.02199375, never rounded to the cent. Rounding would show "never more than $0.02" for a generation that can cost $0.022.

### Estimates

Some of the cost isn't known until the image is done. The prompt's token count is only known to within 15%, and the reasoning tokens only as a range. So the form shows a price range, from the same code that works out the final charge.

On submit, the top of that range is set aside from the user's balance. When the generation succeeds, we charge the exact cost and free the rest. When it fails, we free all of it. If the exact cost ever comes in above what was set aside, we charge only what was set aside and absorb the difference. Money set aside can't be spent twice, so a user can't start more than they can pay for, even with several generations running at once. See [`Wallet`](app/Services/Billing/Wallet.php).

### Never charged twice

Pixelforge can send the same webhook more than once, and out of order. Three checks stop a double charge:

1. We store the ID of every webhook we handle, and skip any we've seen before.
2. A generation's status only moves forward, from queued to processing to succeeded or failed. A late "processing" after "succeeded" is ignored. Money moves only once, when the generation reaches its final status. The one exception is a generation we gave up on: if Pixelforge finishes it after all, its outcome is recorded.
3. The database allows only one charge per generation, so even a bug elsewhere can't add a second.

Storing a webhook's ID and acting on it happen in one database transaction. If acting on it fails, neither is saved, and Pixelforge's retry is handled as new rather than skipped. See [`HandlePixelforgeWebhook`](app/Actions/HandlePixelforgeWebhook.php).

## When things go wrong

| What happens                                               | What the app does                                                                                                                                                                                                                                                                                                                                                              |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Pixelforge is busy, limits our requests, or times out      | Submitting runs in a background job. It waits at least as long as Pixelforge asks, and longer after each attempt, up to a minute. After 8 attempts or 15 minutes it gives up and frees the money it set aside. The history page shows why it's waiting. Every attempt sends the same `Idempotency-Key` header, so a timed-out request that did go through isn't created twice. |
| Pixelforge is already running 3 generations for us         | Normal under load, so it waits for a free slot for up to 15 minutes, without using up its 8 attempts.                                                                                                                                                                                                                                                                          |
| Pixelforge refuses the prompt                              | Shown as "Not accepted" with the reason, and nothing is charged.                                                                                                                                                                                                                                                                                                               |
| A generation fails after Pixelforge accepted it            | Nothing is charged, and the error is shown.                                                                                                                                                                                                                                                                                                                                    |
| A webhook never arrives                                    | Every minute, `generations:reconcile` asks Pixelforge about generations it hasn't heard about for over a minute. If Pixelforge has no record of one, it's cancelled and its money freed.                                                                                                                                                                                       |
| Pixelforge keeps a generation in progress for over an hour | The same command stops waiting and frees the money. If Pixelforge finishes it later, the outcome is still recorded.                                                                                                                                                                                                                                                            |
| A generation succeeds after we gave up on it               | Its cost to us is recorded for the admin report, but the user isn't charged, since we told them they wouldn't be.                                                                                                                                                                                                                                                              |
| An image isn't copied to the bucket                        | The same command tries again while Pixelforge's link still works, until the copy job gives up on it.                                                                                                                                                                                                                                                                           |
| The background job is lost, such as when a worker crashes  | The same command restarts the submission after 5 minutes, or cancels it and frees the money after 15.                                                                                                                                                                                                                                                                          |
| We near Pixelforge's limit of 500 generations a day        | The app stops taking new generations at 400 a UTC day, leaving room for local testing on the same account.                                                                                                                                                                                                                                                                     |
| A webhook's signature is wrong or more than 5 minutes old  | Rejected, so nobody can fake a webhook or replay an old one.                                                                                                                                                                                                                                                                                                                   |

## Running locally

You need PHP 8.5, Composer, Node, and Postgres.

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
# set DB_*, PIXELFORGE_API_KEY, PIXELFORGE_WEBHOOK_SIGNING_SECRET (and optionally the AWS_* bucket)
php artisan migrate --seed            # locally, creates test@example.com / password, an admin with $10
npm run build
php artisan queue:work                # submits generations, copies images
php artisan schedule:work             # runs generations:reconcile every minute
```

Webhooks need a public address, such as a tunnel from Expose, ngrok, or Cloudflare Tunnel, pointed at `/webhooks/pixelforge`. Without one, the app still picks up finished generations every minute.

To make an existing user an admin, run `php artisan users:make-admin someone@example.com`.

### Tests

Tests run on Postgres, in their own `pixelforge_testing` database, using the host and password from `.env`. GitHub Actions runs them on PHP 8.5 with its own Postgres.

```bash
createdb pixelforge_testing
php artisan test
```

### Settings

| Key                                 | What it's for                                                                                                                                       |
| ----------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `PIXELFORGE_API_KEY`                | Your Pixelforge API key. Use a separate key for each environment, so the admin report matches Pixelforge's figures exactly.                         |
| `PIXELFORGE_WEBHOOK_SIGNING_SECRET` | The signing secret of that key's webhook.                                                                                                           |
| `GENERATION_IMAGE_STORAGE_DISK`     | Where to copy finished images, such as `s3`. Leave it empty to use Pixelforge's links.                                                              |
| `AWS_ENDPOINT`, `AWS_*`             | The bucket, such as Hetzner Object Storage at `https://hel1.your-objectstorage.com`.                                                                |
| `SESSION_SECURE_COOKIE`             | Sends the session cookie over HTTPS only. On unless set to `false`, which local development over plain HTTP needs.                                  |
| `TRUSTED_PROXIES`                   | The reverse proxies in front of the app, comma separated, so links, HTTPS, and rate limits use the visitor's details. Cloudflare is always trusted. |
| `PIXELFORGE_DAILY_GENERATION_LIMIT` | How many generations the app takes per UTC day. Defaults to 400, below Pixelforge's 500.                                                            |

## Decisions

The price is a range rather than a single number, because part of the cost can't be known up front. We set aside the top of the range, so nobody pays more than they were shown.

The admin report groups by UTC day of completion, the same days Pixelforge's usage figures use, so the two line up.

Email verification is set up but not required, so reviewers can sign up on the demo without needing email.

New accounts get $2.00 of credit to try the app straight away. "Buy credits" adds $5, $10, or $25 without taking payment, up to $50 a day. Each network can create 3 accounts an hour. Submitting, estimating, and buying are also rate-limited per user, and the app-wide daily limit keeps us under Pixelforge's.

A failed generation has a "Try again" button that opens the form filled in with the same prompt and options, so the user sees the price again before resubmitting.

Deleting an account keeps its generations, without the user, so the admin report still matches Pixelforge's figures. Generations not yet sent to Pixelforge are cancelled. Any that finish afterwards record Pixelforge's cost but no spend, since nobody paid for them.

## What I'd improve later

- **A history of holds.** The ledger records every purchase, sign-up credit, and charge, and the Credits page lists them. Holds aren't recorded there: `held_in_nanodollars` is only a running total. Writing each hold and release to the ledger would explain every change to what a user can spend.
- **Checking balances against the ledger.** `balance_in_nanodollars` should always equal the sum of the user's ledger entries. A scheduled check could flag any user where it doesn't.
- **Recovering generations we gave up on.** If Pixelforge creates a generation after we gave up, and every webhook for it fails, we never learn its cost. Listing our recent generations from Pixelforge would find them.
- **A shared Pixelforge request budget.** Each job backs off on its own. Reading `X-RateLimit-Remaining` and sharing one limit across jobs and the reconcile command would waste fewer requests.
- **Waiting for a free slot locally.** Submissions could wait in our own queue while 3 generations are running, instead of asking Pixelforge and getting a 429.
- **Tighter estimates.** Each generation keeps its estimated range and its actual cost. Comparing the two over many generations would show how much narrower the range on the form could be.
- **Live updates.** The history page asks the server for updates every few seconds while a generation is running. Websockets would push each change as it happens.
