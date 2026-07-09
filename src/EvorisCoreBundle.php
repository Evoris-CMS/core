<?php

namespace Evoris\Core;

use Evoris\Core\DependecyInjection\PagePass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class EvorisCoreBundle extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import(__DIR__ . '/Resources/config/services.xml');
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new PagePass());
    }

    public function configureRoutes(RoutingConfigurator $routes, array $config = []): void
    {
        $routes
            ->import(__DIR__ . '/Controller', 'attribute')
            ->prefix('/evoris')
            ->namePrefix('evoris_');
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('patchlevel_event_sourcing', [
            'aggregates' => [__DIR__ . '/Aggregate'],
            'events' => [__DIR__ . '/Event'],
        ]);

        $builder->prependExtensionConfig('twig', [
            'paths' => [
                __DIR__.'/Resources/templates' => 'evoris',
            ]
        ]);
    }
}
