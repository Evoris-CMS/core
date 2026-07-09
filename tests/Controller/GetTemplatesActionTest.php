<?php

namespace Evoris\Core\Tests\Controller;

use Evoris\Core\Controller\GetTemplatesAction;
use Evoris\Core\Page\Page;
use Evoris\Core\Service\PageRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;

final class GetTemplatesActionTest extends TestCase
{
    public function testReturnsRegisteredPageTypesAsJson(): void
    {
        $pages = [
            'page' => ['class' => Page::class, 'template' => '@evoris/page.html.twig'],
        ];

        $action = new GetTemplatesAction(new PageRegistry($pages));

        $response = $action();

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame($pages, json_decode($response->getContent(), true));
    }

    public function testReturnsEmptyJsonObjectWithoutPageTypes(): void
    {
        $action = new GetTemplatesAction(new PageRegistry([]));

        $response = $action();

        self::assertSame([], json_decode($response->getContent(), true));
    }
}
