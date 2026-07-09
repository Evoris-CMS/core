<?php

namespace Evoris\Core\Tests\Projection;

use Doctrine\DBAL\Connection;
use Evoris\Core\Event\PageAdded;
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

    public function testSetupCreatesTheProjectionTable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('executeStatement')
            ->with(self::stringContains('CREATE TABLE IF NOT EXISTS projection_pages'))
            ->willReturn(0);

        (new PageProjection($connection))->create();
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
