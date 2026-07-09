<?php

namespace Evoris\Core\Tests\Normalizer;

use Evoris\Core\Normalizer\PageNormalizer;
use Evoris\Core\Page\Page;
use Evoris\Core\Page\PageInterface;
use Patchlevel\Hydrator\Normalizer\InvalidArgument;
use PHPUnit\Framework\TestCase;

final class PageNormalizerTest extends TestCase
{
    public function testNormalizeAndDenormalizeRoundTrip(): void
    {
        $normalizer = new PageNormalizer();

        $normalized = $normalizer->normalize(new Page('Hallo Welt'));

        $decoded = json_decode($normalized, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('page', $decoded['class']);
        self::assertJsonStringEqualsJsonString('{"content":"Hallo Welt"}', $decoded['data']);

        $page = $normalizer->denormalize($normalized);

        self::assertInstanceOf(Page::class, $page);
        self::assertSame('Hallo Welt', $page->content);
    }

    public function testNormalizeThrowsForObjectsNotImplementingPageInterface(): void
    {
        $this->expectException(InvalidArgument::class);

        (new PageNormalizer())->normalize(new \stdClass());
    }

    public function testNormalizeThrowsForPagesWithoutPageAttribute(): void
    {
        $page = new class implements PageInterface {
        };

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('must have a attribute');

        (new PageNormalizer())->normalize($page);
    }

    public function testDenormalizeNullReturnsNull(): void
    {
        self::assertNull((new PageNormalizer())->denormalize(null));
    }

    public function testDenormalizeThrowsForUnknownPageName(): void
    {
        $value = json_encode(['class' => 'does-not-exist', 'data' => '{}'], JSON_THROW_ON_ERROR);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Class does-not-exist is not a page');

        (new PageNormalizer())->denormalize($value);
    }
}
