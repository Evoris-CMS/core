<?php

namespace Evoris\Core\Command;

use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Patchlevel\EventSourcing\Attribute\Id;

final readonly class UpdatePage
{
    public function __construct(
        #[Id]
        public WebspaceId $webspaceId,
        public PageId $pageId,
        public string $title,
        public object $page,
    )
    {
    }
}
