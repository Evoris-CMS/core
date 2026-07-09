<?php

namespace Evoris\Core\Tests\Exception;

use Evoris\Core\Exception\NovaExceptionInterface;
use Evoris\Core\Exception\PageException;
use Evoris\Core\Tests\Fixtures\NotAPage;
use PHPUnit\Framework\TestCase;

final class PageExceptionTest extends TestCase
{
    public function testImplementsNovaExceptionInterface(): void
    {
        self::assertInstanceOf(NovaExceptionInterface::class, PageException::pageNotFoundByName('foo'));
    }

    public function testObjectNotTypeOfPage(): void
    {
        $exception = PageException::objectNotTypeOfPage(new NotAPage());

        self::assertSame(
            sprintf('Object of type %s is not of type Page', NotAPage::class),
            $exception->getMessage()
        );
    }

    public function testPageNotFoundByName(): void
    {
        $exception = PageException::pageNotFoundByName('landing');

        self::assertSame('Page with name landing not found', $exception->getMessage());
    }

    public function testSlugPropertyMissing(): void
    {
        $exception = PageException::slugPropertyMissing(new NotAPage());

        self::assertSame(
            sprintf('Object of type %s is missing the Slug property', NotAPage::class),
            $exception->getMessage()
        );
    }

    public function testIdPropertyMissing(): void
    {
        $exception = PageException::idPropertyMissing(new NotAPage());

        self::assertSame(
            sprintf('Object of type %s is missing the Id property', NotAPage::class),
            $exception->getMessage()
        );
    }
}
