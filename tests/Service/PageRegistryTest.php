<?php

namespace Evoris\Core\Tests\Service;

use Evoris\Core\Exception\PageException;
use Evoris\Core\Service\PageRegistry;
use Evoris\Core\Tests\Fixtures\DummyPage;
use PHPUnit\Framework\TestCase;

final class PageRegistryTest extends TestCase
{
    private const PAGES = [
        'dummy' => ['class' => DummyPage::class, 'template' => '@evoris/dummy.html.twig'],
    ];

    public function testAllReturnsConfiguredPages(): void
    {
        $registry = new PageRegistry(self::PAGES);

        self::assertSame(self::PAGES, $registry->all());
    }

    public function testGetReturnsPageByName(): void
    {
        $registry = new PageRegistry(self::PAGES);

        self::assertSame(self::PAGES['dummy'], $registry->get('dummy'));
    }

    public function testAcceptsTraversablePages(): void
    {
        $registry = new PageRegistry(new \ArrayIterator(self::PAGES));

        self::assertSame(self::PAGES, $registry->all());
    }

    public function testGetThrowsForUnknownName(): void
    {
        $registry = new PageRegistry([]);

        $this->expectException(PageException::class);
        $this->expectExceptionMessage('Page with name unknown not found');

        $registry->get('unknown');
    }
}
