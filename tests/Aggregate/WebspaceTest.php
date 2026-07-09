<?php

namespace Evoris\Core\Tests\Aggregate;

use Evoris\Core\Aggregate\Webspace;
use Evoris\Core\Command\AddPage;
use Evoris\Core\Command\CreateWebspace;
use Evoris\Core\Command\DeployPage;
use Evoris\Core\Command\RemovePage;
use Evoris\Core\Command\UpdatePage;
use Evoris\Core\Event\PageAdded;
use Evoris\Core\Event\PagePublish;
use Evoris\Core\Event\PageRemoved;
use Evoris\Core\Event\PageUpdated;
use Evoris\Core\Event\WebspaceCreated;
use Evoris\Core\Exception\PageException;
use Evoris\Core\Id\PageId;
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

    public function testCreateWebspaceHandlerRecordsWebspaceCreated(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'old.example.com');
        $webspace->releaseEvents();

        $newId = WebspaceId::generate();
        $webspace->createWebspace(new CreateWebspace($newId, 'Neuer Webspace', 'new.example.com'));

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(WebspaceCreated::class, $events[0]);
        self::assertSame($newId, $events[0]->webspaceId);
        self::assertSame('new.example.com', $events[0]->host);

        self::assertSame($newId, $webspace->id());
        self::assertSame('new.example.com', $webspace->host());
    }

    public function testAddPageBuildsPathForThreeLevelsOfNesting(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $serializer = $this->serializer();

        $parentId = $this->addPageAndReturnId($webspace, $serializer, 'parent', null);
        $childId = $this->addPageAndReturnId($webspace, $serializer, 'child', $parentId);

        $page = new Page('Enkel');
        $webspace->addPage(
            new AddPage($webspace->id(), $childId, 'example.com', 'grandchild', 'Enkel', $page),
            $serializer
        );

        $events = $webspace->releaseEvents();
        self::assertInstanceOf(PageAdded::class, $events[0]);
        self::assertSame('/parent/child/grandchild', $events[0]->path);
    }

    public function testAddPageThrowsForUnknownParent(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $unknownParent = PageId::generate();

        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Page with id %s not found', $unknownParent->toString()));

        $webspace->addPage(
            new AddPage($webspace->id(), $unknownParent, 'example.com', 'child', 'Child', new Page('x')),
            $this->serializer()
        );
    }

    public function testUpdatePageRecordsPageUpdatedAndAppliesState(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $serializer = $this->serializer();
        $pageId = $this->addPageAndReturnId($webspace, $serializer, 'hello', null);
        $webspace->releaseEvents();

        $webspace->updatePage(
            new UpdatePage($webspace->id(), $pageId, 'Neuer Titel', new Page('Neuer Inhalt')),
            $serializer
        );

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);

        $event = $events[0];
        self::assertInstanceOf(PageUpdated::class, $event);
        self::assertSame($webspace->id(), $event->webspaceId);
        self::assertSame($pageId->toString(), $event->pageId->toString());
        self::assertSame('Neuer Titel', $event->title);
        self::assertJsonStringEqualsJsonString('{"content":"Neuer Inhalt"}', $event->serializedPage);

        $stored = $webspace->pages()[$pageId->toString()];
        self::assertSame('Neuer Titel', $stored['title']);
        self::assertJsonStringEqualsJsonString('{"content":"Neuer Inhalt"}', $stored['content']);
        self::assertSame('hello', $stored['slug']);
    }

    public function testUpdatePageThrowsForUnknownPage(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $unknownId = PageId::generate();

        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Page with id %s not found', $unknownId->toString()));

        $webspace->updatePage(
            new UpdatePage($webspace->id(), $unknownId, 'Titel', new Page('x')),
            $this->serializer()
        );
    }

    public function testUpdatePageRejectsPagesThatDoNotSurviveSerialization(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $pageId = $this->addPageAndReturnId($webspace, $this->serializer(), 'hello', null);

        $mutated = new Page('mutated');

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('{"content":"original"}');
        $serializer->method('deserialize')->willReturn($mutated);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Page is not valid');

        $webspace->updatePage(
            new UpdatePage($webspace->id(), $pageId, 'Titel', new Page('original')),
            $serializer
        );
    }

    public function testRemovePageRecordsPageRemovedAndUnsetsPage(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $serializer = $this->serializer();
        $firstId = $this->addPageAndReturnId($webspace, $serializer, 'first', null);
        $secondId = $this->addPageAndReturnId($webspace, $serializer, 'second', null);
        $webspace->releaseEvents();

        $webspace->removePage(new RemovePage($webspace->id(), $firstId));

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(PageRemoved::class, $events[0]);
        self::assertSame($firstId->toString(), $events[0]->pageId->toString());

        $pages = $webspace->pages();
        self::assertArrayNotHasKey($firstId->toString(), $pages);
        self::assertArrayHasKey($secondId->toString(), $pages);
    }

    public function testRemovePageThrowsForUnknownPage(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $unknownId = PageId::generate();

        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Page with id %s not found', $unknownId->toString()));

        $webspace->removePage(new RemovePage($webspace->id(), $unknownId));
    }

    public function testRemovePageThrowsWhenPageHasChildren(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $serializer = $this->serializer();
        $parentId = $this->addPageAndReturnId($webspace, $serializer, 'parent', null);
        $this->addPageAndReturnId($webspace, $serializer, 'child', $parentId);

        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Page with id %s still has child pages', $parentId->toString()));

        $webspace->removePage(new RemovePage($webspace->id(), $parentId));
    }

    public function testDeployPageRecordsPagePublishAndMarksPageDeployed(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $pageId = $this->addPageAndReturnId($webspace, $this->serializer(), 'hello', null);
        $webspace->releaseEvents();

        $webspace->deployPage(new DeployPage($webspace->id(), $pageId));

        $events = $webspace->releaseEvents();
        self::assertCount(1, $events);

        $event = $events[0];
        self::assertInstanceOf(PagePublish::class, $event);
        self::assertSame($webspace->id(), $event->webspaceId);
        self::assertSame($pageId->toString(), $event->pageId->toString());
        self::assertSame('/hello', $event->path);
        self::assertJsonStringEqualsJsonString('{"content":"Inhalt hello"}', $event->serializedPage);

        self::assertTrue($webspace->pages()[$pageId->toString()]['deployed']);
    }

    public function testDeployPageThrowsForUnknownPage(): void
    {
        $webspace = Webspace::create(WebspaceId::generate(), 'example.com');
        $unknownId = PageId::generate();

        $this->expectException(PageException::class);
        $this->expectExceptionMessage(sprintf('Page with id %s not found', $unknownId->toString()));

        $webspace->deployPage(new DeployPage($webspace->id(), $unknownId));
    }

    private function addPageAndReturnId(
        Webspace $webspace,
        SerializerInterface $serializer,
        string $slug,
        ?PageId $parentId,
    ): PageId {
        $webspace->addPage(
            new AddPage($webspace->id(), $parentId, 'example.com', $slug, ucfirst($slug), new Page('Inhalt '.$slug)),
            $serializer
        );

        $events = $webspace->releaseEvents();
        $added = $events[array_key_last($events)];
        self::assertInstanceOf(PageAdded::class, $added);

        return $added->pageId;
    }

    private function serializer(): SerializerInterface
    {
        return new Serializer([new PropertyNormalizer()], [new JsonEncoder()]);
    }
}
