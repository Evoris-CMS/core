<?php

namespace Evoris\Core\Tests\Page;

use Evoris\Core\Page\Page;
use Evoris\Core\Page\PageInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;

final class PageTest extends TestCase
{
    public function testConstructorSetsContent(): void
    {
        $page = new Page('Hallo Welt');

        self::assertSame('Hallo Welt', $page->content);
        self::assertSame('Hallo Welt', $page->content());
    }

    public function testContentDefaultsToEmptyString(): void
    {
        self::assertSame('', (new Page())->content);
    }

    public function testImplementsPageInterface(): void
    {
        self::assertInstanceOf(PageInterface::class, new Page());
    }

    public function testSurvivesSerializerRoundTrip(): void
    {
        $serializer = new Serializer([new PropertyNormalizer()], [new JsonEncoder()]);

        $page = new Page('Hallo Welt');

        $json = $serializer->serialize($page, 'json');
        $deserialized = $serializer->deserialize($json, Page::class, 'json');

        self::assertSame(serialize($page), serialize($deserialized));
    }
}
