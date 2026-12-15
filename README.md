# tollwall-php

The PHP server SDK for [TollWall](https://tollwall.com): check what a customer has paid for, grant and
revoke entitlements, send customers to their billing page, sign user ids and verify webhooks.

- PHP 8.1 or newer. No required dependencies (cURL, PHP streams, or any PSR-18 client).
- **Server side only.** It uses a secret key (`tw_sk_…`). Never put that key in an app or a web page;
  apps and pages use the [client SDKs](https://tollwall.com/docs) with a public key.
- Docs: [tollwall.com/docs/php](https://tollwall.com/docs/php). MIT license.

## Install

```sh
composer require tollwall/tollwall-php
```

Until the package is listed on Packagist, install it from GitHub:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/TritonAgency/tollwall-php" }
    ],
    "require": {
        "tollwall/tollwall-php": "^0.1"
    }
}
```

## Plain PHP

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Tollwall\Tollwall;

$tollwall = new Tollwall(getenv('TOLLWALL_SECRET_KEY')); // tw_sk_test_… or tw_sk_live_…

// Has this customer paid for "pro"?
if ($tollwall->hasEntitlement('user_123', 'pro')) {
    // show the paid feature
}

// Everything about the customer
$info = $tollwall->getCustomerInfo('user_123');
$info->activeEntitlements;                    // ['pro']
$info->entitlements['pro']->expiresAt;        // '2027-01-12T08:00:00.000Z'
$info->purchases[0]->store;                   // 'stripe'

// Give access without a purchase (support, promotions, beta testers)
$tollwall->grantEntitlement('user_123', 'pro', new DateTimeImmutable('+30 days'), 'Support ticket 42');
$tollwall->revokeEntitlement('user_123', 'pro');   // removes grants; purchases stay

// Send the customer to their billing page (cancel, change card, invoices)
$session = $tollwall->createManageSession('user_123');
header('Location: ' . $session->url, true, 303);   // valid for 10 minutes, open it right away

// Their history, newest first
foreach ($tollwall->getCustomerEvents('user_123', 20) as $event) {
    echo $event->at, ' ', $event->type, "\n";
}
```

The key's environment decides which data you read: `tw_sk_test_…` sees test customers, `tw_sk_live_…`
live ones. A customer is created the first time you use their id.

### Signed user ids

When your app uses your own user ids (not anonymous ones), sign them on your server after sign-in and
hand the signature to the app. The client SDKs send it with every call.

```php
$signature = Tollwall::signUserId(getenv('TOLLWALL_SIGNING_SECRET'), $userId); // tw_us_test_… / tw_us_live_…
```

It is `hex(HMAC-SHA256(signing secret, app_user_id))`. Get the signing secret in the dashboard
(Developers, API keys). It never goes into an app.

### Webhooks

Verify the raw body exactly as received, before parsing it.

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Tollwall\Webhook;

$raw = file_get_contents('php://input');            // $_POST is empty for JSON
$header = $_SERVER['HTTP_TOLLWALL_SIGNATURE'] ?? null;

if (!Webhook::verify($raw, $header, getenv('TOLLWALL_WEBHOOK_SECRET'))) {
    http_response_code(400);
    exit;
}
$event = json_decode($raw, true);
// Deduplicate on $event['id'] (also the Tollwall-Event-Id header): delivery is at least once.
// $event['type'], $event['app_user_id'], $event['entitlements'] ...
http_response_code(200);
```

`Webhook::verify($rawBody, $header, $secret, $tolerance = 300)` refuses signatures older than
`$tolerance` seconds. `Webhook::constructEvent()` does the same and returns the decoded event, or throws
`SignatureVerificationException`.

### Moving existing subscribers in

Already billing customers yourself? Push your user ↔ subscription mapping once; nobody is charged again and
no webhooks fire. Stripe subscriptions are read from your connected Stripe account and kept in sync from then on.

```php
$result = $tollwall->importSubscribers([
    ['app_user_id' => 'account_42', 'purchases' => [['store' => 'stripe', 'store_transaction_id' => 'sub_1Abc…']]],
    ['app_user_id' => 'account_43', 'entitlements' => [['entitlement' => 'pro', 'expires_at' => null, 'note' => 'lifetime']]],
], idempotencyKey: 'migration-batch-1', dryRun: true);   // look first, then run with dryRun: false

foreach ($result['items'] as $row) {
    echo $row['app_user_id'], ': ', $row['action'], ' ', $row['message'] ?? '', PHP_EOL;
}
// $tollwall->undoImport($result['batch_id']) takes a run back out of TollWall.
```

Up to 100 subscribers per call. See https://tollwall.com/docs/migrate.

## Laravel

`config/services.php`:

```php
'tollwall' => [
    'secret_key' => env('TOLLWALL_SECRET_KEY'),
    'webhook_secret' => env('TOLLWALL_WEBHOOK_SECRET'),
    'signing_secret' => env('TOLLWALL_SIGNING_SECRET'),
],
```

`app/Providers/AppServiceProvider.php`:

```php
use Tollwall\Tollwall;

public function register(): void
{
    $this->app->singleton(Tollwall::class, fn () => new Tollwall(config('services.tollwall.secret_key')));
}
```

A route that checks access, and the webhook route (exclude it from CSRF in `bootstrap/app.php` with
`$middleware->validateCsrfTokens(except: ['tollwall/webhook'])`):

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tollwall\Tollwall;
use Tollwall\Webhook;

Route::get('/reports', function (Request $request, Tollwall $tollwall) {
    abort_unless($tollwall->hasEntitlement((string) $request->user()->id, 'pro'), 402);
    return view('reports');
})->middleware('auth');

Route::get('/billing', function (Request $request, Tollwall $tollwall) {
    return redirect()->away($tollwall->createManageSession((string) $request->user()->id)->url);
})->middleware('auth');

Route::post('/tollwall/webhook', function (Request $request) {
    $raw = $request->getContent();
    if (!Webhook::verify($raw, $request->header('Tollwall-Signature'), config('services.tollwall.webhook_secret'))) {
        abort(400);
    }
    $event = json_decode($raw, true);
    // dispatch a job; deduplicate on $event['id']
    return response()->noContent();
});
```

To use Laravel's HTTP stack (Guzzle) instead of cURL, pass a PSR-18 client:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Tollwall\Http\Psr18Transport;

new Tollwall($key, ['transport' => new Psr18Transport(new Client(['timeout' => 15]), new HttpFactory(), new HttpFactory())]);
```

## Errors and retries

Every error is a `Tollwall\Exception\TollwallException`. API errors are `ApiException` subclasses with
`getErrorCode()` (the API's code, such as `invalid_app_user_id`) and `getStatus()`:

| Exception | When |
|---|---|
| `AuthenticationException` | 401: wrong, revoked or public key |
| `PermissionException`, `PlanLimitException` | 403; plan limits (`plan_limit`, `plan_feature`, …) |
| `NotFoundException` | 404 |
| `InvalidRequestException` | 400 validation errors (`invalid_request`, `invalid_app_user_id`, …) |
| `ConflictException` | 409 |
| `RateLimitException` | 429 after retries; `getRetryAfter()` in seconds |
| `ServerException` | 5xx after retries |
| `ConnectionException` | no response (DNS, TLS, timeout) after retries |

The client retries 429, 5xx and connection errors up to `max_retries` times (default 2, at most 5),
waiting for `Retry-After` when the API sends it (up to 30 seconds; a longer wait is thrown right away)
and with exponential backoff otherwise.

```php
new Tollwall($key, [
    'max_retries' => 2,      // 0 turns retries off
    'timeout' => 15.0,       // seconds per attempt
    'base_url' => 'https://api.tollwall.com',
]);
```

## Development

```sh
docker run --rm -v "$PWD":/app -w /app composer:2 sh -c 'composer install && composer check'
```

`composer check` runs PHPStan (level 8) and PHPUnit. Tests use a scripted fake transport; none call the
live API.

## License

MIT. See [LICENSE](LICENSE).
