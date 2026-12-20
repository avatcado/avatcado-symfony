<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Tests;

use PHPUnit\Framework\TestCase;

final class CheckoutTest extends TestCase
{
    public function testMalformedArrayInputDoesNotStartRemoteWork(): void
    {
        require_once dirname(__DIR__) . '/examples/CheckoutController.php';
        $kernel = new \Avatcado\Example\CheckoutKernel();
        try {
            $kernel->boot();
            $controller = new \Avatcado\Example\CheckoutController($kernel->validator());
            $input = ['vat' => ['DE111111111']];
            $response = $controller(\Symfony\Component\HttpFoundation\Request::create('/checkout', 'POST', $input));
            self::assertSame(422, $response->getStatusCode());
            self::assertFalse($kernel->getContainer()->initialized(\Avatcado\Client::class));
        } finally {
            $kernel->close();
        }
    }

    public function testTheStandaloneApplication(): void
    {
        $this->expectOutputString(
            "200 registered\n422 unregistered\n422 format\n503 pending\n409 review\n409 simulated\n",
        );
        require dirname(__DIR__) . '/examples/demo.php';
    }
}
