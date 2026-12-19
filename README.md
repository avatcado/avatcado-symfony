# Avatcado for Symfony

<img src="https://www.avatcado.com/logo-512.png" width="64" height="64" alt="" />

[![CI](https://github.com/avatcado/avatcado-symfony/actions/workflows/ci.yml/badge.svg)](https://github.com/avatcado/avatcado-symfony/actions/workflows/ci.yml)
![Symfony](https://img.shields.io/badge/Symfony-6.4%20to%208.2-24292f)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

Use Symfony Validator attributes for local VAT, GST and EORI checks. Add explicit registration checks to a checkout group and inject the [PHP SDK](https://github.com/avatcado/avatcado-php) client into application services.

**Release status** · The first Packagist release is in preparation. Use [the development instructions](CONTRIBUTING.md) for a checkout with a verified PHP SDK archive. After publication install with `composer require avatcado/symfony-bundle:^0.1`.

| Symfony | Tested PHP versions | PHP SDK |
| --- | --- | --- |
| 6.4 LTS, 7.4 LTS | 8.3, 8.4, 8.5, 8.6 | ^0.1.0 |
| 8.1, 8.2 | 8.4, 8.5, 8.6 | ^0.1.0 |

Use Composer 2, cURL, JSON and hash. Register the bundle in `config/bundles.php` if your application has not already enabled it.

```php
return [
    // Other application bundles
    Avatcado\Symfony\AvatcadoBundle::class => ['all' => true],
];
```

## Validate locally, then choose when to contact the registry

```php
use Avatcado\Symfony\Constraints\EoriFormat;
use Avatcado\Symfony\Constraints\RegisteredVat;
use Avatcado\Symfony\Constraints\VatFormat;
use Symfony\Component\Validator\Constraints\NotBlank;

final class Checkout
{
    #[NotBlank]
    #[VatFormat]
    #[RegisteredVat(cache: false, fallback: false, groups: ['checkout'])]
    public string $vat = '';

    #[EoriFormat]
    public ?string $eori = null;
}
```

Inject `Symfony\Component\Validator\Validator\ValidatorInterface`. A normal call applies the default group without any key or network request. Select the checkout group only after local errors have been corrected.

```php
$errors = $validator->validate($checkout);
if (count($errors) === 0) {
    $errors = $validator->validate($checkout, groups: ['checkout']);
}
```

`VatFormat` recognizes supported VAT and Australian GST formats. `EoriFormat` uses independent customs rules. Both skip null and empty strings, so pair them with `NotBlank` when the field is required. They also work with the standalone Validator component.

`RegisteredVat` and `RegisteredEori` need the bundle's validator service. Each checks local syntax before making a request. An explicit registration check can consume a request. Rate-limit the route. A requester number normally disables cache and fallback. Omitting a flag preserves the API default. Explicit true and false values pass through unchanged.

## Configure the account

Keep `AVATCADO_API_KEY` in the server environment or Symfony secrets. Reference it by name in `config/packages/avatcado.yaml`. All other settings are optional.

```yaml
avatcado:
    api_key: '%env(AVATCADO_API_KEY)%'
    base_url: 'https://api.avatcado.com'
    timeout: 5
    total_timeout: 8
    max_retries: 1
    max_retry_delay: 2
```

The client loads only when requested. Default per-attempt timeout is 30 seconds. The total budget defaults to unset, retries to zero and the maximum delay to 60 seconds. Choose a trusted base URL. Retrying is opt-in. The SDK avoids repeating ambiguous write outcomes.

## Distinguish invalidity from an outage

Violation codes on `Avatcado\Symfony\Constraints\TaxNumber` distinguish `FORMAT_ERROR`, `UNSUPPORTED_ERROR` and `UNREGISTERED_ERROR`. Use the `message`, `unsupportedMessage` and `unregisteredMessage` options for translated messages. A completed negative result adds a violation. Missing company details do not imply an invalid number.

`Avatcado\Symfony\UnconfirmedRegistration` signals that no registration decision was made. Its `status` is `Avatcado\RegistrationStatus::Simulated` for test keys and simulated responses, or `Review` for missing or inconsistent evidence, mismatched numbers, stale answers, national fallback and disallowed cache hits. Keep both out of the approval path. The example below groups them for review.

Upstream, network and quota failures remain exceptions. When you supply a requester VAT number, an API format error may also refer to the requester. The constraint propagates that exception for investigation. Keep configuration and authorization failures visible to the operator.

```php
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Symfony\Constraints\RegisteredEori;
use Avatcado\Symfony\UnconfirmedRegistration;
use Symfony\Component\HttpFoundation\JsonResponse;

try {
    $errors = $validator->validate($number, new RegisteredEori(cache: false));
} catch (UnconfirmedRegistration) {
    return new JsonResponse(['status' => 'review'], 409);
} catch (NetworkException | RateLimitException | UpstreamException) {
    return new JsonResponse(['status' => 'pending'], 503);
}
```

## Inject the client or replace its transport

Type-hint `Avatcado\Client` on a service constructor or controller. The client exposes `vat`, `eori`, `rates`, `asyncVat` and `webhooks`. Read `data->valid`, `meta->sourceStatus`, `meta->requestId` and `rateLimit` together. Use a test key for synthetic individual validations. Async submissions require a live key and an eligible configured account. Webhook administration can send real callbacks.

To customize HTTP behavior register your implementation in `config/services.yaml`.

```yaml
services:
    App\Http\RegistryTransport: ~
    Avatcado\Http\Transport: '@App\Http\RegistryTransport'
```

The implementation must satisfy `Avatcado\Http\Transport`. A custom client service under `Avatcado\Client` can also replace the default. Use `Avatcado\Webhook\Verifier::verify($request->getContent(), $request->headers->all(), $secret)` on the original body before decoding callbacks. Deduplicate on signed job or batch IDs.

## Test without HTTP

In a fresh kernel install an offline queue before resolving the client.

```php
use Avatcado\Symfony\Constraints\RegisteredVat;
use Avatcado\Symfony\Testing\Fake;
use Avatcado\Symfony\UnconfirmedRegistration;
use Avatcado\RegistrationStatus;

$fake = Fake::install(static::getContainer())->vat('DE000000000', valid: false);
try {
    $validator->validate('DE000000000', new RegisteredVat());
    self::fail('A simulated check cannot establish registration.');
} catch (UnconfirmedRegistration $error) {
    self::assertSame(RegistrationStatus::Simulated, $error->status);
}
$fake->assertDone();
```

`Fake::install()` uses a synthetic test credential and returns the SDK's strict `FakeTransport`. Queue an outage with `$fake->error(503, 'upstream_unavailable')`. Unexpected calls fail locally. To exercise a positive or negative decision offline, install a fake transport with an explicit primary-source fixture as in [the demo](examples/demo.php).

## Run the reference checkout

After installing development dependencies, run `php examples/demo.php`. The [example kernel](examples/CheckoutKernel.php) compiles a real Symfony container. The [controller](examples/CheckoutController.php) maps synthetic registration successes, failures, format problems, outages, stale answers and test-mode replies to HTTP responses. The example uses a private temporary cache and removes it when finished.

See [tests](tests), [contribution and compatibility policy](CONTRIBUTING.md) and [security policy](SECURITY.md).
