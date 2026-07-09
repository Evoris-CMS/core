<?php

namespace Evoris\Core\Controller;

use Evoris\Core\Aggregate\Webspace;
use Evoris\Core\Id\WebspaceId;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
#[Route(path: '/webspace', name: 'create_webspace', methods: ['GET', 'POST'])]
final class CreateWebspaceAction
{
    private readonly Repository $evorisWebspaceRepository;
    public function __construct(
        private readonly Environment $twig,
        RepositoryManager $repositoryManager,
    ) {
        $this->evorisWebspaceRepository = $repositoryManager->get(Webspace::class);
    }

    public function __invoke(Request $request): Response
    {
        $hostname = '';
        $errors = [];
        $success = false;
        $webspaceId = null;

        if ($request->isMethod('POST')) {
            $hostname = trim((string) $request->request->get('hostname', ''));
            if ($hostname === '') {
                $errors[] = 'Bitte geben Sie einen Hostname ein.';
            } else {
                $id = WebspaceId::generate();
                $webspace = Webspace::create($id, $hostname);

                $this->evorisWebspaceRepository->save($webspace);

                $success = true;
                $webspaceId = $id->toString();
            }
        }

        $html = $this->twig->render('@evoris/webspace/create.html.twig', [
            'hostname' => $hostname,
            'errors' => $errors,
            'success' => $success,
            'webspaceId' => $webspaceId,
        ]);

        return new Response($html);
    }
}