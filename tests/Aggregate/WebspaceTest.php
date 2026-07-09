<?php

namespace Evoris\Core\Tests\Aggregate;

use Evoris\Core\Aggregate\Webspace;
use Evoris\Core\Command\AddPage;
use Evoris\Core\Event\PageAdded;
use Evoris\Core\Event\WebspaceCreated;
use Evoris\Core\Id\WebspaceId;
use Evoris\Core\Page\Page;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;

final class WebspaceTest extends TestCase
{
    public function testCreateRecordsWebspaceCreatedAndAppliesState(): void
    {
        $id = WebspaceId::generate();

        $webspace = Webspace::create($id, 'example.com');

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(WebspaceCreated::class, $events[0]);
        self::assertSame($id, $events[0]->webspaceId);
        self::assertSame('example.com', $events[0]->host);

        self::assertSame($id, $webspace->id());
        self::assertSame('example.com', $webspace->host());
        self::assertSame([], $webspace->pages());
    }

    public function testAddPageRecordsPageAddedWithSerializedPayload(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $webspace->releaseEvents();

        $page = new Page();
        $page->content = 'Hello World';

        $webspace->addPage(
            new AddPage($webspace->id(), null, 'example.com', 'hello', 'Hello', $page),
            $this->serializer()
        );

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);

        $event = $events[0];
        self::assertInstanceOf(PageAdded::class, $event);
        self::assertSame($webspace->id(), $event->webspaceId);
        self::assertNull($event->parentId);
        self::assertSame('example.com', $event->host);
        self::assertSame('/hello', $event->path);
        self::assertSame('Hello', $event->title);
        self::assertSame('hello', $event->slug);
        self::assertSame('page', $event->type);
        self::assertJsonStringEqualsJsonString('{"content":"Hello World"}', $event->serializedPage);

        self::assertArrayHasKey($event->pageId->toString(), $webspace->pages());
    }

    public function testAddPageBuildsNestedPathFromParent(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $serializer = $this->serializer();

        $parentPage = new Page();
        $parentPage->content = 'Parent';
        $webspace->addPage(
            new AddPage($webspace->id(), null, 'example.com', 'parent', 'Parent', $parentPage),
            $serializer
        );

        $events = $webspace->releaseEvents();
        $parentAdded = $events[array_key_last($events)];
        self::assertInstanceOf(PageAdded::class, $parentAdded);

        $childPage = new Page();
        $childPage->content = 'Child';
        $webspace->addPage(
            new AddPage($webspace->id(), $parentAdded->pageId, 'example.com', 'child', 'Child', $childPage),
            $serializer
        );

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(PageAdded::class, $events[0]);
        self::assertSame('/parent/child', $events[0]->path);
    }

    public function testAddPageRejectsPagesThatDoNotSurviveSerialization(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');

        $page = new Page();
        $page->content = 'original';

        $mutated = new Page();
        $mutated->content = 'mutated';

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('{"content":"original"}');
        $serializer->method('deserialize')->willReturn($mutated);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Page is not valid');

        $webspace->addPage(
            new AddPage($webspace->id(), null, 'example.com', 'hello', 'Hello', $page),
            $serializer
        );
    }

    private function serializer(): SerializerInterface
    {
        return new Serializer([new PropertyNormalizer()], [new JsonEncoder()]);
    }
}
