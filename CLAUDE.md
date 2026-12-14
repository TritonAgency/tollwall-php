# tollwall-php: notes for agents

The TollWall server SDK for PHP (Composer `tollwall/tollwall-php`, PHP 8.1+, namespace `Tollwall\`).
Public repo, MIT. It wraps the Server API (`/v1/customers/*` with `tw_sk_…`) and verifies outbound
webhooks. The contract is `TritonAgency/tollwall-api` `docs/SPEC.md` (§4 user signatures and
CustomerInfo, §7 Server API, §8 webhooks). If the SDK and the spec disagree, the spec wins.

## Layout

- `src/Tollwall.php`: the client (requests, retries, error mapping) and `signUserId`.
- `src/Webhook.php`: `verify` / `constructEvent`.
- `src/CustomerInfo.php`, `Entitlement.php`, `Purchase.php`, `ManageSession.php`, `Event.php`: models.
- `src/Exception/`: one class per error family; `ApiException::BY_CODE` maps API error codes.
- `src/Http/`: `Transport` seam; `CurlTransport` (default), `StreamTransport`, `Psr18Transport`.
- `tests/fixtures/webhook-signature.json`: copied verbatim from the API repo (see `fixtures/SOURCE`).

## Rules

- No required dependencies beyond PHP itself. Dev dependencies must allow closed-source commercial use.
- Server side only. Never log or echo keys, signing secrets or webhook secrets.
- PHPStan level 8 and PHPUnit pass on PHP 8.1 to 8.4 (`composer check`). Tests use `FakeTransport` only.
- US English. No AI attribution in commits or PRs. Never push to `main`: branch, PR, squash merge.

## Commands

```sh
docker run --rm -v "$PWD":/app -w /app composer:2 sh -c 'composer install && composer check'
```

Release: bump `Tollwall::VERSION`, update `CHANGELOG.md`, merge, tag `vX.Y.Z` on `main`. Packagist
picks up tags through its GitHub webhook.
