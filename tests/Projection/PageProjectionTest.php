<?php

namespace Evoris\Core\Tests\Projection;

use Doctrine\DBAL\Connection;
use Evoris\Core\Event\PageAdded;
use Evoris\Core\Event\PagePublish;
use Evoris\Core\Event\PageRemoved;
use Evoris\Core\Event\PageUpdated;
use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Evoris\Core\Projection\PageProjection;
use PHPUnit\Framework\TestCase;

final class PageProjectionTest extends TestCase
{
    public function testOnPageAddedInsertsARowIntoTheProjectionTable(): void
    {
        $webspaceId = WebspaceId::generate();
        $pageId = PageId::generate();

        $event = new PageAdded(
            $webspaceId,
            $pageId,
            null,
            'example.com',
            '/hello',
            'Hello',
            'hello',
            'page',
            '{"content":"Hello World"}',
        );

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('insert')
            ->with(
                'projection_pages',
                self::callback(static function (array $row) use ($webspaceId, $pageId): bool {
                    self::assertSame($pageId->toString(), $row['id']);
                    self::assertSame($webspaceId->toString(), $row['webspace_id']);
                    self::assertSame('example.com', $row['host']);
                    self::assertSame('/hello', $row['path']);
                    self::assertSame('Hello', $row['title']);
                    self::assertSame('hello', $row['slug']);
                    self::assertSame('page', $row['type']);
                    self::assertSame('{"content":"Hello World"}', $row['content']);
                    self::assertNotEmpty($row['created_at']);
                    self::assertNotEmpty($row['updated_at']);
                    self::assertNull($row['deployed_at']);

                    return true;
                })
            )
            ->willReturn(1);

        (new PageProjection($connection))->onPageAdded($event);
    }

    public function testOnPageUpdatedUpdatesTitleAndContent(): void
    {
        $pageId = PageId::generate();

        $event = new PageUpdated(
            WebspaceId::generate(),
            $pageId,
            'Neuer Titel',
            '{"content":"Neuer Inhalt"}',
        );

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('update')
            ->with(
                'projection_pages',
                self::callback(static function (array $data): bool {
                    self::assertSame('Neuer Titel', $data['title']);
                    self::assertSame('{"content":"Neuer Inhalt"}', $data['content']);
                    self::assertNotEmpty($data['updated_at']);

                    return true;
                }),
                ['id' => $pageId->toString()]
            )
            ->willReturn(1);

        (new PageProjection($connection))->onPageUpdated($event);
    }

    public function testOnPageRemovedDeletesTheRow(): void
    {
        $pageId = PageId::generate();

        $event = new PageRemoved(WebspaceId::generate(), $pageId);

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('delete')
            ->with('projection_pages', ['id' => $pageId->toString()])
            ->willReturn(1);

        (new PageProjection($connection))->onPageRemoved($event);
    }

    public function testOnPagePublishSetsContentAndDeployedAt(): void
    {
        $pageId = PageId::generate();

        $event = new PagePublish(
            WebspaceId::generate(),
            $pageId,
            '/hello',
            '{"content":"Deployed"}',
        );

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('update')
            ->with(
                'projection_pages',
                self::callback(static function (array $data): bool {
                    self::assertSame('{"content":"Deployed"}', $data['content']);
                    self::assertNotEmpty($data['deployed_at']);
                    self::assertNotEmpty($data['updated_at']);

                    return true;
                }),
                ['id' => $pageId->toString()]
            )
            ->willReturn(1);

        (new PageProjection($connection))->onPagePublish($event);
    }

    public function testSetupCreatesTheProjectionTableWithPrimaryKeyAndIndex(): void
    {
        $statements = [];

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly(2))
            ->method('executeStatement')
            ->willReturnCallback(static function (string $sql) use (&$statements): int {
                $statements[] = $sql;

                return 0;
            });

        (new PageProjection($connection))->create();

        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS projection_pages', $statements[0]);
        self::assertStringContainsString('PRIMARY KEY (id)', $statements[0]);
        self::assertStringContainsString('CREATE INDEX IF NOT EXISTS idx_projection_pages_host_path', $statements[1]);
    }

    public function testTeardownDropsTheProjectionTable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('executeStatement')
            ->with(self::stringContains('DROP TABLE IF EXISTS projection_pages'))
            ->willReturn(0);

        (new PageProjection($connection))->drop();
    }
}
