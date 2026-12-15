# Changelog

## 0.2.0 (2026-12-15)

- `importSubscribers()`, `getImport()`, `undoImport()`: move existing subscribers into TollWall through
  `POST /v1/imports/subscribers` (SPEC §6.3), with an optional idempotency key.

## 0.1.0 (2026-12-14)

First release.

- `Tollwall` client for the Server API: `getCustomerInfo`, `hasEntitlement`, `grantEntitlement`,
  `revokeEntitlement`, `createManageSession`, `getCustomerEvents`.
- `Tollwall::signUserId()` for signed user ids.
- `Webhook::verify()` and `Webhook::constructEvent()` for `Tollwall-Signature`, tested against the
  shared test vector.
- Typed exceptions per error code; bounded retries on 429 and 5xx that honor `Retry-After`.
- No required dependencies: cURL by default, PHP streams without ext-curl, or any PSR-18 client.
