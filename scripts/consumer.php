<?php

declare(strict_types=1);

use Avatcado\Client;
use Avatcado\Http\Transport;
use Avatcado\Testing\FakeTransport;
use Avatcado\Example\CheckoutKernel;
use Avatcado\Symfony\AvatcadoBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;

require_once getcwd() . '/vendor/autoload.php';
require_once getcwd() . '/vendor/avatcado/symfony-bundle/examples/CheckoutKernel.php';

$factory = static function (Transport $transport, string $origin): Client {
    if (
        !preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z~', $origin, $parts)
        || (int) $parts[1] > 65535
    ) {
        throw new InvalidArgumentException('Use a numeric loopback URL and port for this consumer.');
    }
    $settings = [
        'api_key' => 'avat_test_sdk_fixture',
        'base_url' => $origin,
        'timeout' => 300,
        'max_retries' => 0,
    ];
    $kernel = new CheckoutKernel($settings, static function (ContainerBuilder $container): void {
        $container->register(Transport::class)->setSynthetic(true)->setPublic(true);
    });
    try {
        $kernel->boot();
        $kernel->getContainer()->set(Transport::class, $transport);
        return $kernel->getContainer()->get(Client::class);
    } finally {
        $kernel->close();
    }
};

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    return $factory;
}

foreach (['', 'https://api.avatcado.com', 'http://127.0.0.1:8800@host.invalid', 'http://127.0.0.1:65536'] as $bad) {
    try {
        $factory(new FakeTransport(), $bad);
        throw new RuntimeException('The consumer accepted an unsafe address.');
    } catch (InvalidArgumentException) {
        continue;
    }
}

$http = (new FakeTransport())->vat('DE000000000', valid: false);
$client = $factory($http, 'http://127.0.0.1:8800');
$answer = $client->vat->validate('DE000000000', requestId: 'offline');
$http->assertDone();
$request = $http->requests()[0];
$provider = (new ReflectionClass(AvatcadoBundle::class))->getFileName();
if (
    $provider !== realpath('vendor/avatcado/symfony-bundle/src/AvatcadoBundle.php') || $answer->data->valid
    || $request->headers['Authorization'] !== 'Bearer avat_test_sdk_fixture'
    || $request->headers['X-Request-Id'] !== 'offline' || $request->timeout !== 300.0
    || $request->url !== 'http://127.0.0.1:8800/v1/validate?vat_number=DE000000000'
) {
    throw new RuntimeException('Unexpected installed integration behavior.');
}
echo "Verified the installed integration and transport override.\n";
