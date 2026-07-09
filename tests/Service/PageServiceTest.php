<?php

namespace Evoris\Core\Tests\Service;

use Evoris\Core\Exception\PageException;
use Evoris\Core\Id\PageId;
use Evoris\Core\Service\PageService;
use Evoris\Core\Tests\Fixtures\DummyPage;
use Evoris\Core\Tests\Fixtures\NotAPage;
use PHPUnit\Framework\TestCase;

final class PageServiceTest extends TestCase
{
    public function testGetPageNameReadsTheAttribute(): void
    {
        self::assertSame('dummy', PageService::getPageName(new DummyPage()));
    }

    public function testGetPageNameThrowsWithoutAttribute(): void
    {
        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Object of type %s is not of type Page', NotAPage::class));

        PageService::getPageName(new NotAPage());
    }

    public function testGetSlugFromPublicProperty(): void
    {
        $page = new class {
            public string $slug = 'my-page';
        };

        self::assertSame('my-page', PageService::getSlug($page));
    }

    public function testGetSlugFromAccessorMethod(): void
    {
        $page = new class {
            public function slug(): string
            {
                return 'from-method';
            }
        };

        self::assertSame('from-method', PageService::getSlug($page));
    }

    public function testGetSlugThrowsForEmptySlugProperty(): void
    {
        $page = new class {
            public string $slug = '';
        };

        $this->expectException(PageException::class);
        $this->expectExceptionMessage('invalid Slug property');

        PageService::getSlug($page);
    }

    public function testGetSlugThrowsForNonStringSlugProperty(): void
    {
        $page = new class {
            public int $slug = 5;
        };

        $this->expectException(PageException::class);
        $this->expectExceptionMessage('invalid Slug property');

        PageService::getSlug($page);
    }

    public function testGetSlugThrowsWhenSlugIsMissing(): void
    {
        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Object of type %s is missing the Slug property', NotAPage::class));

        PageService::getSlug(new NotAPage());
    }

    public function testGetIdFromPageIdProperty(): void
    {
        $id = PageId::generate();
        $page = new class($id) {
            public function __construct(public PageId $id)
            {
            }
        };

        self::assertSame($id, PageService::getId($page));
    }

    public function testGetIdFromStringProperty(): void
    {
        $id = PageId::generate();
        $page = new class($id->toString()) {
            public function __construct(public string $id)
            {
            }
        };

        self::assertSame($id->toString(), PageService::getId($page)->toString());
    }

    public function testGetIdFromAccessorMethod(): void
    {
        $id = PageId::generate();
        $page = new class($id) {
            public function __construct(private readonly PageId $pageId)
            {
            }

            public function id(): PageId
            {
                return $this->pageId;
            }
        };

        self::assertSame($id, PageService::getId($page));
    }

    public function testGetIdThrowsWhenIdIsMissing(): void
    {
        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Object of type %s is missing the Id property', NotAPage::class));

        PageService::getId(new NotAPage());
    }
}
