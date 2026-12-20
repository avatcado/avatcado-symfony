<?php

declare(strict_types=1);

namespace Avatcado\Symfony;

use Avatcado\Client;
use Avatcado\Http\Transport;
use Avatcado\Symfony\Constraints\TaxNumberValidator;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class AvatcadoBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $this->configureRoot($definition->rootNode());
    }

    private function configureRoot(NodeDefinition $root): void
    {
        if (!$root instanceof ArrayNodeDefinition) {
            throw new \LogicException('Expected an Avatcado configuration mapping.');
        }
        $nodes = $root->children();
        $nodes->scalarNode('api_key')->defaultValue('%env(AVATCADO_API_KEY)%')->cannotBeEmpty();
        $nodes->scalarNode('base_url')->defaultValue('https://api.avatcado.com')->cannotBeEmpty();
        $nodes->floatNode('timeout')->min(0.001)->max(86400)->defaultValue(30.0);
        $nodes->floatNode('total_timeout')->min(0.001)->defaultNull();
        $nodes->integerNode('max_retries')->min(0)->max(10)->defaultValue(0);
        $nodes->floatNode('max_retry_delay')->min(0)->max(86400)->defaultValue(60.0);
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(
        array $config,
        ContainerConfigurator $configurator,
        ContainerBuilder $container,
    ): void {
        $container->register(Client::class)
            ->setPublic(true)
            ->setArguments([
                '$apiKey' => $config['api_key'],
                '$transport' => new Reference(Transport::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$baseUrl' => $config['base_url'],
                '$timeout' => $config['timeout'],
                '$totalTimeout' => $config['total_timeout'],
                '$maxRetries' => $config['max_retries'],
                '$maxRetryDelay' => $config['max_retry_delay'],
            ]);
        $container->register(TaxNumberValidator::class)
            ->setArguments([new ServiceClosureArgument(new Reference(Client::class))])
            ->addTag('validator.constraint_validator');
    }
}
