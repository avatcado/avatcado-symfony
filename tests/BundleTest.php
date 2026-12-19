<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Tests;

use Avatcado\Client;
use Avatcado\Example\CheckoutKernel;
use Avatcado\Exception\AuthenticationException;
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Http\Transport;
use Avatcado\RegistrationStatus;
use Avatcado\Symfony\Constraints\EoriFormat;
use Avatcado\Symfony\Constraints\RegisteredEori;
use Avatcado\Symfony\Constraints\RegisteredVat;
use Avatcado\Symfony\Constraints\TaxNumber;
use Avatcado\Symfony\Constraints\VatFormat;
use Avatcado\Symfony\Testing\Fake;
use Avatcado\Symfony\UnconfirmedRegistration;
use Avatcado\Testing\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Validator\Constraints\NotBlank;

final class BundleTest extends TestCase
{
    private CheckoutKernel $kernel;

    private function boot(array $config = [], ?\Closure $customize = null): CheckoutKernel
    {
        $this->kernel = new CheckoutKernel($config, $customize);
        $this->kernel->boot();
        return $this->kernel;
    }

    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->kernel->close();
        }
    }

    private function primary(CheckoutKernel $kernel): FakeTransport
    {
        $http = new FakeTransport();
        $kernel->getContainer()->set(Client::class, new Client('avat_live_fixture', $http));
        return $http;
    }

    private static function answer(string $number = 'DE111111111', bool $valid = true, array $meta = []): array
    {
        return [
            'data' => [
                'vat_number' => $number, 'valid' => $valid, 'country_code' => 'DE', 'requested_at' => '2026',
            ],
            'meta' => $meta + [
                'request_id' => 'offline', 'source' => 'vies', 'source_status' => 'live',
                'cached' => false, 'stale' => false,
            ],
        ];
    }

    public function testOfflineChecksNeedNoKeyAndDoNotResolveTheClient(): void
    {
        $kernel = $this->boot();
        $validator = $kernel->validator();
        self::assertCount(0, $validator->validate('DE000000000', new VatFormat()));
        self::assertCount(0, $validator->validate('ABN 51 824 753 556', new VatFormat()));
        self::assertCount(0, $validator->validate('NL111111111', new EoriFormat()));
        self::assertCount(0, $validator->validate(null, new VatFormat()));
        self::assertCount(0, $validator->validate('', new EoriFormat()));
        self::assertCount(1, $validator->validate('', [new NotBlank(), new VatFormat()]));
        self::assertSame(TaxNumber::FORMAT_ERROR, $validator->validate('GB123', new EoriFormat())[0]->getCode());
        self::assertSame(TaxNumber::UNSUPPORTED_ERROR, $validator->validate('ZZ123', new VatFormat())[0]->getCode());
        self::assertFalse($kernel->getContainer()->initialized(Client::class));
    }

    public function testAttributesAndGroups(): void
    {
        $kernel = $this->boot();
        $fields = new class {
            #[VatFormat(message: 'Please check the format.')]
            #[RegisteredVat(groups: ['checkout'])]
            public string $number = 'DE123';
        };
        $errors = $kernel->validator()->validate($fields);
        self::assertCount(1, $errors);
        self::assertSame('Please check the format.', $errors[0]->getMessage());
        self::assertSame('number', $errors[0]->getPropertyPath());
        $fields->number = 'DE000000000';
        $http = $this->primary($kernel)->respond(200, self::answer('DE000000000', false));
        self::assertCount(0, $kernel->validator()->validate($fields));
        self::assertCount(0, $http->requests());
        $errors = $kernel->validator()->validate($fields, groups: ['checkout']);
        self::assertSame(TaxNumber::UNREGISTERED_ERROR, $errors[0]->getCode());
        $http->assertDone();
    }

    public function testConfiguredTransportAndTypedClient(): void
    {
        $kernel = $this->boot([
            'api_key' => 'avat_test_local',
            'base_url' => 'https://proxy.example.test',
            'timeout' => 3,
            'total_timeout' => 4,
            'max_retries' => 1,
            'max_retry_delay' => 0,
        ], static function (ContainerBuilder $container): void {
            $container->register(Transport::class, FakeTransport::class)->setPublic(true);
        });
        $container = $kernel->getContainer();
        $http = $container->get(Transport::class)->vat('DE111111111');
        $client = $container->get(Client::class);
        self::assertSame($client, $container->get(Client::class));
        self::assertTrue($client->vat->validate('DE111111111')->data->valid);
        self::assertSame(3.0, $http->requests()[0]->timeout);
        self::assertSame('https://proxy.example.test/v1/validate?vat_number=DE111111111', $http->requests()[0]->url);
    }

    public function testMalformedInputSkipsRemoteCallAndFlagsArePreserved(): void
    {
        $kernel = $this->boot();
        $http = $this->primary($kernel)->respond(200, self::answer());
        $constraint = new RegisteredVat(requesterVatNumber: 'NL111111111B01', cache: false);
        $validator = $kernel->validator();
        self::assertCount(1, $validator->validate('DE123', $constraint));
        self::assertCount(0, $http->requests());
        self::assertCount(0, $validator->validate('DE111111111', $constraint));
        self::assertStringEndsWith(
            '?vat_number=DE111111111&requester_vat_number=NL111111111B01&cache=false',
            $http->requests()[0]->url,
        );
        $http->assertDone();
    }

    public function testEoriRegistration(): void
    {
        $kernel = $this->boot();
        $http = $this->primary($kernel)->respond(200, [
            'data' => [
                'eori_number' => 'NL111111111',
                'country_code' => 'NL',
                'requested_at' => '2026',
                'valid' => true,
            ],
            'meta' => self::answer(meta: ['source' => 'ec_eos'])['meta'],
        ]);
        self::assertCount(0, $kernel->validator()->validate('NL111111111', new RegisteredEori(cache: false)));
        self::assertStringEndsWith('eori_number=NL111111111&cache=false', $http->requests()[0]->url);
    }

    public function testApplicationClientOverrideWins(): void
    {
        $kernel = $this->boot([], static function (ContainerBuilder $container): void {
            $container->register(Client::class)->setSynthetic(true)->setPublic(true);
        });
        $http = (new FakeTransport())->respond(200, self::answer());
        $client = new Client('avat_live_fixture', $http);
        $kernel->getContainer()->set(Client::class, $client);
        self::assertSame($client, $kernel->getContainer()->get(Client::class));
        self::assertCount(0, $kernel->validator()->validate('DE111111111', new RegisteredVat()));
        $http->assertDone();
    }

    public function testDataAndConfigurationErrorsAreDifferent(): void
    {
        $kernel = $this->boot();
        Fake::install($kernel->getContainer())->error(422, 'invalid_vat_format')->error(400, 'invalid_requester');
        $errors = $kernel->validator()->validate('DE111111111', new RegisteredVat());
        self::assertSame(TaxNumber::FORMAT_ERROR, $errors[0]->getCode());
        $this->expectException(\Avatcado\Exception\ValidationException::class);
        $kernel->validator()->validate('DE111111111', new RegisteredVat());
    }

    public function testLocalConstraintsAreIndependentOfTheBundle(): void
    {
        $validator = \Symfony\Component\Validator\Validation::createValidator();
        self::assertCount(0, $validator->validate('DE000000000', new VatFormat()));
        self::assertCount(1, $validator->validate(['DE123'], new VatFormat()));
        $this->expectException(\LogicException::class);
        $validator->validate('DE111111111', new RegisteredVat());
    }

    public static function outages(): iterable
    {
        yield [503, UpstreamException::class];
        yield [429, RateLimitException::class];
        yield [401, AuthenticationException::class];
        yield [0, NetworkException::class];
    }

    #[DataProvider('outages')]
    public function testAnOutageNeverBecomesAViolation(int $status, string $type): void
    {
        $kernel = $this->boot();
        $http = Fake::install($kernel->getContainer());
        $status === 0 ? $http->fail() : $http->error($status, 'unavailable');
        try {
            $kernel->validator()->validate('DE111111111', new RegisteredVat());
            self::fail('Expected an exception.');
        } catch (\Avatcado\Exception\AvatcadoException $error) {
            self::assertInstanceOf($type, $error);
            self::assertStringNotContainsString('DE111111111', (string) $error);
        }
    }

    public function testTestKeyCannotConfirmOrDenyRegistration(): void
    {
        $kernel = $this->boot();
        $http = Fake::install($kernel->getContainer());
        foreach ([true, false] as $valid) {
            $http->vat('DE111111111', $valid);
            try {
                $kernel->validator()->validate('DE111111111', new RegisteredVat());
                self::fail('A test key cannot approve or reject a real registration.');
            } catch (UnconfirmedRegistration $error) {
                self::assertSame(RegistrationStatus::Simulated, $error->status);
                self::assertStringNotContainsString('DE111111111', (string) $error);
            }
        }
        $http->assertDone();
    }

    public static function uncertain(): iterable
    {
        yield 'stale negative' => [self::answer(valid: false, meta: ['stale' => true])];
        yield 'fallback' => [self::answer(meta: ['source_status' => 'fallback'])];
        yield 'wrong registry' => [self::answer(meta: ['source' => 'ec_eos'])];
        yield 'wrong number' => [self::answer('DE222222222')];
        $cached = ['source_status' => 'cached', 'cached' => true, 'cached_at' => '2026-01-15T12:00:00Z'];
        yield 'requester disables default cache' => [self::answer(meta: $cached)];
        yield 'EORI number mismatch' => [[
            'data' => [
                'eori_number' => 'DE222222222', 'country_code' => 'DE', 'valid' => true, 'requested_at' => '2026',
            ],
            'meta' => self::answer(meta: ['source' => 'ec_eos'])['meta'],
        ], true];
    }

    #[DataProvider('uncertain')]
    public function testUncertainEvidenceRequiresReview(array $answer, bool $eori = false): void
    {
        $kernel = $this->boot();
        $this->primary($kernel)->respond(200, $answer);
        $constraint = $eori ? new RegisteredEori() : new RegisteredVat(requesterVatNumber: 'NL111111111B01');
        try {
            $kernel->validator()->validate('DE111111111', $constraint);
            self::fail('A mismatched or uncertain response cannot prove registration.');
        } catch (UnconfirmedRegistration $error) {
            self::assertSame(RegistrationStatus::Review, $error->status);
        }
    }

    public static function ambiguousErrors(): iterable
    {
        yield 'requester also supplied' => [422, 'invalid_vat_format', 'bad'];
        yield 'different operation' => [422, 'invalid_eori_format', null];
        yield 'unrelated status' => [400, 'invalid_vat_format', null];
    }

    #[DataProvider('ambiguousErrors')]
    public function testAmbiguousErrorsCannotRejectACustomer(int $status, string $code, ?string $requester): void
    {
        $kernel = $this->boot();
        Fake::install($kernel->getContainer())->error($status, $code);
        $this->expectException(\Avatcado\Exception\ValidationException::class);
        $kernel->validator()->validate('DE111111111', new RegisteredVat(requesterVatNumber: $requester));
    }

    public function testInvalidConfiguration(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->boot(['max_retries' => -1]);
    }
}
