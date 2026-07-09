<?php

namespace Evoris\Core\Controller;

use Evoris\Core\Service\PageRegistry;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route(path: '/templates', name: 'get_templates', methods: ['GET'])]
final class GetTemplatesAction
{
    public function __construct(
        private readonly PageRegistry $pageRegistry,
    )
    {
    }

    public function __invoke(): Response
    {
        return new JsonResponse($this->pageRegistry->all());
    }
}
