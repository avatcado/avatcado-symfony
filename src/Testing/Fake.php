<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Testing;

use Avatcado\Client;
use Avatcado\Testing\FakeTransport;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Install before the first remote operation in a fresh test kernel. */
final class Fake
{
    public static function install(ContainerInterface $services): FakeTransport
    {
        $transport = new FakeTransport();
        $services->set(Client::class, new Client('avat_test_local', $transport));
        return $transport;
    }
}
