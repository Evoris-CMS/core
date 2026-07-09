<?php
namespace Evoris\Core\Event;

use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Patchlevel\EventSourcing\Attribute\Event;

#[Event('evoris.webspace.page_removed')]
final class PageRemoved
{
    public function __construct(
        public readonly WebspaceId $webspaceId,
        public readonly PageId $pageId,
    ) {
    }
}
