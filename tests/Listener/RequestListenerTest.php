<?php

namespace Evoris\Core\Tests\Listener;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Evoris\Core\Event\PageAdded;
use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Evoris\Core\Listener\RequestListener;
use Evoris\Core\Page\Page;
use Evoris\Core\Projection\PageProjection;
use Evoris\Core\Service\PageRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;
use Twig\Environment;

final class RequestListenerTest extends TestCase
{
    public function testRendersPageForMainRequest(): void
    {
        $projection = $this->projectionWithPage('example.com', '/hello', '{"content":"Hallo Welt"}');

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/page.html.twig',
                self::callback(static function (array $context): bool {
                    self::assertInstanceOf(Page::class, $context['page']);
                    self::assertSame('Hallo Welt', $context['page']->content);

                    return true;
                })
            )
            ->willReturn('<h1>Hallo Welt</h1>');

        $event = $this->requestEvent('http://example.com/hello', HttpKernelInterface::MAIN_REQUEST);

        $this->listener($projection, $twig)->onKernelRequest($event);

        self::assertNotNull($event->getResponse());
        self::assertSame('<h1>Hallo Welt</h1>', $event->getResponse()->getContent());
        self::assertSame(200, $event->getResponse()->getStatusCode());
    }

    public function testIgnoresSubRequests(): void
    {
        $projection = $this->projectionWithPage('example.com', '/hello', '{"content":"Hallo Welt"}');

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');

        $event = $this->requestEvent('http://example.com/hello', HttpKernelInterface::SUB_REQUEST);

        $this->listener($projection, $twig)->onKernelRequest($event);

        self::assertNull($event->getResponse());
    }

    public function testLeavesRequestAloneWhenNoPageMatches(): void
    {
        $projection = new PageProjection($this->connection());
        $projection->create();

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');

        $event = $this->requestEvent('http://example.com/unknown', HttpKernelInterface::MAIN_REQUEST);

        $this->listener($projection, $twig)->onKernelRequest($event);

        self::assertNull($event->getResponse());
    }

    private function listener(PageProjection $projection, Environment $twig): RequestListener
    {
        return new RequestListener(
            $projection,
            new PageRegistry(['page' => ['class' => Page::class, 'template' => '@evoris/page.html.twig']]),
            new Serializer([new PropertyNormalizer()], [new JsonEncoder()]),
            $twig
        );
    }

    private function requestEvent(string $uri, int $requestType): RequestEvent
    {
        return new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create($uri),
            $requestType
        );
    }

    private function projectionWithPage(string $host, string $path, string $content): PageProjection
    {
        $projection = new PageProjection($this->connection());
        $projection->create();

        $projection->onPageAdded(new PageAdded(
            WebspaceId::generate(),
            PageId::generate(),
            null,
            $host,
            $path,
            'Hallo',
            ltrim($path, '/'),
            'page',
            $content,
        ));

        return $projection;
    }

    private function connection(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }
}
