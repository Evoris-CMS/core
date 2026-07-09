<?php

namespace Evoris\Core\Tests\Atrribute;

use Evoris\Core\Atrribute\Page as PageAttribute;
use Evoris\Core\Page\Page;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testAttributeStoresNameAndTemplate(): void
    {
        $attribute = new PageAttribute(name: 'landing', template: '@evoris/landing.html.twig');

        self::assertSame('landing', $attribute->name);
        self::assertSame('@evoris/landing.html.twig', $attribute->template);
    }

    public function testTemplateDefaultsToNull(): void
    {
        $attribute = new PageAttribute(name: 'landing');

        self::assertNull($attribute->template);
    }

    public function testAttributeTargetsClassesOnly(): void
    {
        $reflection = new \ReflectionClass(PageAttribute::class);
        $attributes = $reflection->getAttributes(\Attribute::class);

        self::assertCount(1, $attributes);
        self::assertSame(\Attribute::TARGET_CLASS, $attributes[0]->newInstance()->flags);
    }

    public function testDefaultPageClassCarriesTheAttribute(): void
    {
        $reflection = new \ReflectionClass(Page::class);
        $attributes = $reflection->getAttributes(PageAttribute::class);

        self::assertCount(1, $attributes);

        $attribute = $attributes[0]->newInstance();
        self::assertSame('page', $attribute->name);
        self::assertSame('@evoris/page.html.twig', $attribute->template);
    }
}
