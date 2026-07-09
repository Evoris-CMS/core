<?php

namespace Evoris\Core\Tests\DependecyInjection;

use Evoris\Core\DependecyInjection\PagePass;
use Evoris\Core\Service\PageRegistry;
use Evoris\Core\Tests\Fixtures\DummyPage;
use Evoris\Core\Tests\Fixtures\NotAPage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class PagePassTest extends TestCase
{
    public function testCollectsAttributedPageClassesIntoTheRegistry(): void
    {
        $container = new ContainerBuilder();
        $container->register(DummyPage::class, DummyPage::class);
        $container->register(NotAPage::class, NotAPage::class);
        $container->register(PageRegistry::class, PageRegistry::class);

        (new PagePass())->process($container);

        $pages = $container->getDefinition(PageRegistry::class)->getArgument('$pages');

        self::assertSame(
            ['dummy' => ['class' => DummyPage::class, 'template' => '@evoris/dummy.html.twig']],
            $pages
        );
    }

    public function testResolvesClassNameFromParameters(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('dummy.class', DummyPage::class);
        $container->register('dummy_page', '%dummy.class%');
        $container->register(PageRegistry::class, PageRegistry::class);

        (new PagePass())->process($container);

        $pages = $container->getDefinition(PageRegistry::class)->getArgument('$pages');

        self::assertArrayHasKey('dummy', $pages);
    }

    public function testSkipsAbstractDefinitionsAndUnknownClasses(): void
    {
        $container = new ContainerBuilder();
        $container->register('abstract_page', DummyPage::class)->setAbstract(true);
        $container->register('missing_class', 'App\Does\Not\Exist');
        $container->register(PageRegistry::class, PageRegistry::class);

        (new PagePass())->process($container);

        self::assertSame([], $container->getDefinition(PageRegistry::class)->getArgument('$pages'));
    }

    public function testDoesNothingWithoutRegistryDefinition(): void
    {
        $container = new ContainerBuilder();
        $container->register(DummyPage::class, DummyPage::class);

        (new PagePass())->process($container);

        self::assertFalse($container->hasDefinition(PageRegistry::class));
    }
}
