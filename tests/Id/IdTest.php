<?php

namespace Evoris\Core\Tests\Id;

use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use PHPUnit\Framework\TestCase;

final class IdTest extends TestCase
{
    private const UUID_V7_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    public function testWebspaceIdGenerateProducesUuidV7(): void
    {
        $id = WebspaceId::generate();

        self::assertMatchesRegularExpression(self::UUID_V7_PATTERN, $id->toString());
    }

    public function testPageIdGenerateProducesUuidV7(): void
    {
        $id = PageId::generate();

        self::assertMatchesRegularExpression(self::UUID_V7_PATTERN, $id->toString());
    }

    public function testGenerateProducesUniqueIds(): void
    {
        self::assertNotSame(WebspaceId::generate()->toString(), WebspaceId::generate()->toString());
        self::assertNotSame(PageId::generate()->toString(), PageId::generate()->toString());
    }

    public function testFromStringRoundTrip(): void
    {
        $original = WebspaceId::generate();

        $restored = WebspaceId::fromString($original->toString());

        self::assertSame($original->toString(), $restored->toString());
    }
}
