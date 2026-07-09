<?php

namespace Evoris\Core\Aggregate;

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
use Evoris\Core\Service\PageService;
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Aggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcing\Attribute\Id;
use Symfony\Component\Serializer\SerializerInterface;

#[Aggregate(name: 'evorisWebspace')]
final class Webspace extends BasicAggregateRoot
{
    #[Id]
    private WebspaceId $id;

    private string $host;

    /** @var array<string, array{slug: string, parent: ?string, title: string, type: string, content: string, deployed: bool}> */
    private array $pages = [];

    public function id(): WebspaceId
    {
        return $this->id;
    }

    public function host(): string
    {
        return $this->host;
    }

    /**
     * @return array<string, array{slug: string, parent: ?string, title: string, type: string, content: string, deployed: bool}> pages keyed by page id
     */
    public function pages(): array
    {
        return $this->pages;
    }

    public static function create(WebspaceId $id, string $host): self
    {
        $self = new self();
        $self->recordThat(new WebspaceCreated($id, $host));

        return $self;
    }

    private function extractPath(string $slug, ?string $parentId): string
    {
        $path = [$slug];

        while($parentId !== null) {
            if(!isset($this->pages[$parentId])) {
                throw PageException::pageNotFoundById($parentId);
            }

            $parent = $this->pages[$parentId];
            $path[] = $parent['slug'];
            $parentId = $parent['parent'];
        }

        return "/".implode('/', array_reverse($path));
    }

    #[Handle]
    public function createWebspace(CreateWebspace $command): void
    {
        $this->recordThat(new WebspaceCreated(
            $command->webspaceId,
            $command->host
        ));
    }

    #[Handle]
    public function addPage(AddPage $command, SerializerInterface $serializer): void
    {
        $page = $command->page;

        $pageName = PageService::getPageName($page);

        $serializedPage = $serializer->serialize($page, 'json');
        $deserializedPage = $serializer->deserialize($serializedPage, $page::class, 'json');

        if(serialize($page) !== serialize($deserializedPage)) {
            throw new \Exception('Page is not valid');
        }

        $this->recordThat(new PageAdded(
            $this->id,
            PageId::generate(),
            $command->parentId,
            $command->host,
            $this->extractPath($command->slug, $command->parentId?->toString()),
            $command->title,
            $command->slug,
            $pageName,
            $serializedPage,
        ));
    }

    #[Handle]
    public function updatePage(UpdatePage $command, SerializerInterface $serializer): void
    {
        $id = $command->pageId->toString();

        if(!isset($this->pages[$id])) {
            throw PageException::pageNotFoundById($id);
        }

        $page = $command->page;

        $serializedPage = $serializer->serialize($page, 'json');
        $deserializedPage = $serializer->deserialize($serializedPage, $page::class, 'json');

        if(serialize($page) !== serialize($deserializedPage)) {
            throw new \Exception('Page is not valid');
        }

        $this->recordThat(new PageUpdated(
            $this->id,
            $command->pageId,
            $command->title,
            $serializedPage,
        ));
    }

    #[Handle]
    public function removePage(RemovePage $command): void
    {
        $id = $command->pageId->toString();

        if(!isset($this->pages[$id])) {
            throw PageException::pageNotFoundById($id);
        }

        foreach ($this->pages as $page) {
            if($page['parent'] === $id) {
                throw PageException::pageHasChildren($id);
            }
        }

        $this->recordThat(new PageRemoved(
            $this->id,
            $command->pageId,
        ));
    }

    #[Handle]
    public function deployPage(DeployPage $command): void
    {
        $id = $command->pageId->toString();

        if(!isset($this->pages[$id])) {
            throw PageException::pageNotFoundById($id);
        }

        $page = $this->pages[$id];

        $this->recordThat(new PagePublish(
            $this->id,
            $command->pageId,
            $this->extractPath($page['slug'], $page['parent']),
            $page['content'],
        ));
    }

    #[Apply]
    protected function applyWebspaceCreated(WebspaceCreated $event): void
    {
        $this->id = $event->webspaceId;
        $this->host = $event->host;
        $this->pages = [];
    }

    #[Apply]
    protected function applyPageAdded(PageAdded $event): void
    {
        $id = $event->pageId->toString();
        if (!array_key_exists($id, $this->pages)) {
            $this->pages[$id] = [
                'slug' => $event->slug,
                'parent' => $event->parentId?->toString(),
                'title' => $event->title,
                'type' => $event->type,
                'content' => $event->serializedPage,
                'deployed' => false,
            ];
        }
    }

    #[Apply]
    protected function applyPageUpdated(PageUpdated $event): void
    {
        $id = $event->pageId->toString();
        if (array_key_exists($id, $this->pages)) {
            $this->pages[$id]['title'] = $event->title;
            $this->pages[$id]['content'] = $event->serializedPage;
        }
    }

    #[Apply]
    protected function applyWebspacePageRemoved(PageRemoved $event): void
    {
        unset($this->pages[$event->pageId->toString()]);
    }

    #[Apply]
    protected function applyPagePublish(PagePublish $event): void
    {
        $id = $event->pageId->toString();
        if (array_key_exists($id, $this->pages)) {
            $this->pages[$id]['deployed'] = true;
        }
    }
}
