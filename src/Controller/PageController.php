<?php

namespace Evoris\Core\Controller;

use Evoris\Core\Aggregate\Webspace;
use Evoris\Core\Command\AddPage;
use Evoris\Core\Command\DeployPage;
use Evoris\Core\Command\RemovePage;
use Evoris\Core\Command\UpdatePage;
use Evoris\Core\Exception\PageException;
use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Evoris\Core\Page\Page;
use Evoris\Core\Service\PageRegistry;
use Patchlevel\EventSourcing\CommandBus\CommandBus;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Twig\Environment;

#[AsController]
final class PageController
{
    private readonly Repository $evorisWebspaceRepository;
    public function __construct(
        private readonly Environment $twig,
        RepositoryManager $repositoryManager,
        private readonly CommandBus $commandBus,
        private readonly SerializerInterface $serializer,
        private readonly PageRegistry $pageRegistry,
        private readonly UrlGeneratorInterface $urlGenerator,
    )
    {
        $this->evorisWebspaceRepository = $repositoryManager->get(Webspace::class);
    }

    #[Route(path: '/webspace/{webspaceId}/pages', name: 'list_pages', methods: ['GET'] )]
    public function listAction(Request $request): Response
    {
        $webspaceId = WebspaceId::fromString($request->attributes->get('webspaceId'));
        $webspace = $this->evorisWebspaceRepository->load($webspaceId);

        return $this->renderList($webspaceId, $webspace);
    }

    #[Route(path: '/webspace/{webspaceId}/pages/create', name: 'create_page', methods: ['GET', 'POST'] )]
    public function createAction(Request $request): Response
    {
        $webspaceId = WebspaceId::fromString($request->attributes->get('webspaceId'));
        $webspace = $this->evorisWebspaceRepository->load($webspaceId);

        $title = trim((string) $request->request->get('title', ''));
        $slug = trim((string) $request->request->get('slug', ''));
        $content = (string) $request->request->get('content', '');

        $errors = [];
        $success = false;

        if ($request->isMethod('POST')) {
            if ($title === '') {
                $errors[] = 'Bitte geben Sie einen Titel ein.';
            }
            if ($slug === '') {
                $errors[] = 'Bitte geben Sie einen Slug ein.';
            }
            if ($content === '') {
                $errors[] = 'Bitte geben Sie einen Inhalt ein.';
            }

            if (empty($errors)) {
                $page = new Page($content);

                $this->commandBus->dispatch(
                    new AddPage(
                    $webspaceId,
                    null,
                    $webspace->host(),
                    $slug,
                    $title,
                    $page)
                );

                $success = true;
                // clear form on success
                $title = '';
                $slug = '';
                $content = '';
            }
        }

        $html = $this->twig->render('@evoris/page/create.html.twig', [
            'webspaceId' => $webspaceId->toString(),
            'host' => $webspace->host(),
            'title' => $title,
            'slug' => $slug,
            'content' => $content,
            'errors' => $errors,
            'success' => $success,
        ]);

        return new Response($html);
    }

    #[Route(path: '/webspace/{webspaceId}/pages/{pageId}/edit', name: 'edit_page', methods: ['GET', 'POST'] )]
    public function editAction(Request $request): Response
    {
        $webspaceId = WebspaceId::fromString($request->attributes->get('webspaceId'));
        $webspace = $this->evorisWebspaceRepository->load($webspaceId);

        $pageId = (string) $request->attributes->get('pageId');
        $pages = $webspace->pages();

        if (!isset($pages[$pageId])) {
            throw new NotFoundHttpException('Seite nicht gefunden.');
        }

        $stored = $pages[$pageId];
        $pageClass = $this->pageRegistry->get($stored['type'])['class'];
        $page = $this->serializer->deserialize($stored['content'], $pageClass, 'json');

        $title = $stored['title'];
        $content = property_exists($page, 'content') ? (string) $page->content : '';

        $errors = [];
        $success = false;

        if ($request->isMethod('POST')) {
            $title = trim((string) $request->request->get('title', ''));
            $content = (string) $request->request->get('content', '');

            if ($title === '') {
                $errors[] = 'Bitte geben Sie einen Titel ein.';
            }
            if ($content === '') {
                $errors[] = 'Bitte geben Sie einen Inhalt ein.';
            }

            if (empty($errors)) {
                if (property_exists($page, 'content')) {
                    $page->content = $content;
                }

                $this->commandBus->dispatch(
                    new UpdatePage(
                        $webspaceId,
                        PageId::fromString($pageId),
                        $title,
                        $page
                    )
                );

                $success = true;
            }
        }

        $html = $this->twig->render('@evoris/page/edit.html.twig', [
            'webspaceId' => $webspaceId->toString(),
            'pageId' => $pageId,
            'host' => $webspace->host(),
            'title' => $title,
            'slug' => $stored['slug'],
            'content' => $content,
            'errors' => $errors,
            'success' => $success,
        ]);

        return new Response($html);
    }

    #[Route(path: '/webspace/{webspaceId}/pages/{pageId}/delete', name: 'remove_page', methods: ['POST'] )]
    public function deleteAction(Request $request): Response
    {
        $webspaceId = WebspaceId::fromString($request->attributes->get('webspaceId'));
        $pageId = (string) $request->attributes->get('pageId');

        try {
            $this->commandBus->dispatch(
                new RemovePage($webspaceId, PageId::fromString($pageId))
            );
        } catch (PageException $exception) {
            $webspace = $this->evorisWebspaceRepository->load($webspaceId);

            return $this->renderList($webspaceId, $webspace, [
                'Die Seite konnte nicht gelöscht werden: ' . $exception->getMessage(),
            ]);
        }

        return new RedirectResponse(
            $this->urlGenerator->generate('evoris_list_pages', ['webspaceId' => $webspaceId->toString()])
        );
    }

    #[Route(path: '/webspace/{webspaceId}/pages/{pageId}/deploy', name: 'deploy_page', methods: ['POST'] )]
    public function deployAction(Request $request): Response
    {
        $webspaceId = WebspaceId::fromString($request->attributes->get('webspaceId'));
        $pageId = (string) $request->attributes->get('pageId');

        try {
            $this->commandBus->dispatch(
                new DeployPage($webspaceId, PageId::fromString($pageId))
            );
        } catch (PageException $exception) {
            $webspace = $this->evorisWebspaceRepository->load($webspaceId);

            return $this->renderList($webspaceId, $webspace, [
                'Die Seite konnte nicht veröffentlicht werden: ' . $exception->getMessage(),
            ]);
        }

        return new RedirectResponse(
            $this->urlGenerator->generate('evoris_list_pages', ['webspaceId' => $webspaceId->toString()])
        );
    }

    /**
     * @param list<string> $errors
     */
    private function renderList(WebspaceId $webspaceId, Webspace $webspace, array $errors = []): Response
    {
        // Currently listing only root-level pages as provided by existing logic
        $pages = array_filter($webspace->pages(), fn (array $page) => $page['parent'] === null);

        $html = $this->twig->render('@evoris/page/list.html.twig', [
            'webspaceId' => $webspaceId->toString(),
            'host' => $webspace->host(),
            'pages' => $pages,
            'errors' => $errors,
        ]);

        return new Response($html);
    }
}
