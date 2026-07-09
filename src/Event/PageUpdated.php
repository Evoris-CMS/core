<?php

namespace Evoris\Core\Event;

use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Patchlevel\EventSourcing\Attribute\Event;

#[Event('evoris.page.updated')]
final class PageUpdated
{
    public function __construct(
        public readonly WebspaceId $webspaceId,
        public readonly PageId $pageId,
        public readonly string $title,
        public readonly string $serializedPage,
    )
    {
    }
}
