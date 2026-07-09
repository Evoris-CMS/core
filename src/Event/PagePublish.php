<?php
namespace Evoris\Core\Event;

use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Patchlevel\EventSourcing\Attribute\Event;

#[Event('evoris.page.publish')]
final class PagePublish
{
    public function __construct(
        public readonly WebspaceId $webspaceId,
        public readonly PageId $pageId,
        public readonly string $path,
        public readonly string $serializedPage,
    ) {}
}
