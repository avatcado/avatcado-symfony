<?php

declare(strict_types=1);

namespace Avatcado\Example;

use Avatcado\Symfony\AvatcadoBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** A disposable Symfony application with a real compiled container. */
final class CheckoutKernel extends Kernel
{
    private string $directory;

    public function __construct(private array $settings = [], private ?\Closure $customize = null)
    {
        $id = bin2hex(random_bytes(6));
        parent::__construct('example' . $id, false);
        $this->directory = sys_get_temp_dir() . '/avatcado-example-' . $id;
        if (!mkdir($this->directory, 0700)) {
            throw new \RuntimeException('Could not create the example cache directory.');
        }
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new AvatcadoBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', [
                'secret' => 'offline-checkout-example',
                'validation' => ['enabled' => true],
            ]);
            $container->loadFromExtension('avatcado', $this->settings);
            $container->setAlias('example.validator', ValidatorInterface::class)->setPublic(true);
            if ($this->customize !== null) {
                ($this->customize)($container);
            }
        });
    }

    public function getCacheDir(): string
    {
        return $this->directory;
    }

    public function getLogDir(): string
    {
        return $this->directory . '/log';
    }

    public function validator(): ValidatorInterface
    {
        return $this->getContainer()->get('example.validator');
    }

    public function close(): void
    {
        $this->shutdown();
        (new \Symfony\Component\Filesystem\Filesystem())->remove($this->directory);
    }
}
