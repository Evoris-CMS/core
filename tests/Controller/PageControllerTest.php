<?php

namespace Evoris\Core\Tests\Controller;

use Evoris\Core\Aggregate\Webspace;
use Evoris\Core\Command\AddPage;
use Evoris\Core\Command\DeployPage;
use Evoris\Core\Command\RemovePage;
use Evoris\Core\Command\UpdatePage;
use Evoris\Core\Controller\PageController;
use Evoris\Core\Event\PageAdded;
use Evoris\Core\Exception\PageException;
use Evoris\Core\Id\PageId;
use Evoris\Core\Id\WebspaceId;
use Evoris\Core\Page\Page;
use Evoris\Core\Service\PageRegistry;
use Patchlevel\EventSourcing\CommandBus\CommandBus;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\PropertyNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;
use Twig\Environment;

final class PageControllerTest extends TestCase
{
    public function testListActionRendersOnlyRootPages(): void
    {
        $webspace = $this->webspace();
        $rootId = $this->addPage($webspace, 'root', null);
        $childId = $this->addPage($webspace, 'child', $rootId);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/page/list.html.twig',
                self::callback(static function (array $context) use ($rootId, $childId): bool {
                    self::assertArrayHasKey($rootId->toString(), $context['pages']);
                    self::assertArrayNotHasKey($childId->toString(), $context['pages']);
                    self::assertSame('example.com', $context['host']);
                    self::assertSame([], $context['errors']);

                    return true;
                })
            )
            ->willReturn('<html>');

        $controller = $this->controller($twig, $this->repository($webspace), $this->createStub(CommandBus::class));

        $response = $controller->listAction($this->request($webspace, 'GET'));

        self::assertSame('<html>', $response->getContent());
    }

    public function testCreateActionDispatchesAddPageWithContent(): void
    {
        $webspace = $this->webspace();

        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('');

        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static function (object $command): bool {
                self::assertInstanceOf(AddPage::class, $command);
                self::assertSame('hallo', $command->slug);
                self::assertSame('Hallo', $command->title);
                self::assertInstanceOf(Page::class, $command->page);
                self::assertSame('Hallo Welt', $command->page->content);

                return true;
            }));

        $controller = $this->controller($twig, $this->repository($webspace), $commandBus);

        $controller->createAction($this->request($webspace, 'POST', [
            'title' => 'Hallo',
            'slug' => 'hallo',
            'content' => 'Hallo Welt',
        ]));
    }

    public function testCreateActionDoesNotDispatchOnValidationErrors(): void
    {
        $webspace = $this->webspace();

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/page/create.html.twig',
                self::callback(static function (array $context): bool {
                    self::assertContains('Bitte geben Sie einen Titel ein.', $context['errors']);
                    self::assertFalse($context['success']);

                    return true;
                })
            )
            ->willReturn('');

        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('dispatch');

        $controller = $this->controller($twig, $this->repository($webspace), $commandBus);

        $controller->createAction($this->request($webspace, 'POST', [
            'title' => '',
            'slug' => 'hallo',
            'content' => 'Hallo Welt',
        ]));
    }

    public function testEditActionPrefillsFormFromStoredPage(): void
    {
        $webspace = $this->webspace();
        $pageId = $this->addPage($webspace, 'hello', null);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/page/edit.html.twig',
                self::callback(static function (array $context): bool {
                    self::assertSame('Hello', $context['title']);
                    self::assertSame('hello', $context['slug']);
                    self::assertSame('Inhalt hello', $context['content']);
                    self::assertSame([], $context['errors']);

                    return true;
                })
            )
            ->willReturn('');

        $controller = $this->controller($twig, $this->repository($webspace), $this->createStub(CommandBus::class));

        $request = $this->request($webspace, 'GET');
        $request->attributes->set('pageId', $pageId->toString());

        $controller->editAction($request);
    }

    public function testEditActionDispatchesUpdatePage(): void
    {
        $webspace = $this->webspace();
        $pageId = $this->addPage($webspace, 'hello', null);

        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('');

        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static function (object $command) use ($pageId): bool {
                self::assertInstanceOf(UpdatePage::class, $command);
                self::assertSame($pageId->toString(), $command->pageId->toString());
                self::assertSame('Neuer Titel', $command->title);
                self::assertInstanceOf(Page::class, $command->page);
                self::assertSame('Neuer Inhalt', $command->page->content);

                return true;
            }));

        $controller = $this->controller($twig, $this->repository($webspace), $commandBus);

        $request = $this->request($webspace, 'POST', [
            'title' => 'Neuer Titel',
            'content' => 'Neuer Inhalt',
        ]);
        $request->attributes->set('pageId', $pageId->toString());

        $controller->editAction($request);
    }

    public function testEditActionThrowsNotFoundForUnknownPage(): void
    {
        $webspace = $this->webspace();

        $controller = $this->controller(
            $this->createStub(Environment::class),
            $this->repository($webspace),
            $this->createStub(CommandBus::class)
        );

        $request = $this->request($webspace, 'GET');
        $request->attributes->set('pageId', PageId::generate()->toString());

        $this->expectException(NotFoundHttpException::class);

        $controller->editAction($request);
    }

    public function testDeleteActionDispatchesRemovePageAndRedirects(): void
    {
        $webspace = $this->webspace();
        $pageId = $this->addPage($webspace, 'hello', null);

        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())
            ->method('dispatch')
            ->with(self::isInstanceOf(RemovePage::class));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/evoris/webspace/x/pages');

        $controller = $this->controller(
            $this->createStub(Environment::class),
            $this->repository($webspace),
            $commandBus,
            $urlGenerator
        );

        $request = $this->request($webspace, 'POST');
        $request->attributes->set('pageId', $pageId->toString());

        $response = $controller->deleteAction($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/evoris/webspace/x/pages', $response->getTargetUrl());
    }

    public function testDeleteActionRendersListWithErrorWhenRemovalFails(): void
    {
        $webspace = $this->webspace();
        $pageId = $this->addPage($webspace, 'hello', null);

        $commandBus = $this->createStub(CommandBus::class);
        $commandBus->method('dispatch')
            ->willThrowException(PageException::pageHasChildren($pageId->toString()));

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/page/list.html.twig',
                self::callback(static function (array $context): bool {
                    self::assertCount(1, $context['errors']);
                    self::assertStringContainsString('Die Seite konnte nicht gelöscht werden', $context['errors'][0]);

                    return true;
                })
            )
            ->willReturn('');

        $controller = $this->controller($twig, $this->repository($webspace), $commandBus);

        $request = $this->request($webspace, 'POST');
        $request->attributes->set('pageId', $pageId->toString());

        $controller->deleteAction($request);
    }

    public function testDeployActionDispatchesDeployPageAndRedirects(): void
    {
        $webspace = $this->webspace();
        $pageId = $this->addPage($webspace, 'hello', null);

        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static function (object $command) use ($pageId): bool {
                self::assertInstanceOf(DeployPage::class, $command);
                self::assertSame($pageId->toString(), $command->pageId->toString());

                return true;
            }));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/evoris/webspace/x/pages');

        $controller = $this->controller(
            $this->createStub(Environment::class),
            $this->repository($webspace),
            $commandBus,
            $urlGenerator
        );

        $request = $this->request($webspace, 'POST');
        $request->attributes->set('pageId', $pageId->toString());

        $response = $controller->deployAction($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    private function webspace(): Webspace
    {
        return Webspace::create(WebspaceId::generate(), 'example.com');
    }

    private function addPage(Webspace $webspace, string $slug, ?PageId $parentId): PageId
    {
        $webspace->addPage(
            new AddPage($webspace->id(), $parentId, 'example.com', $slug, ucfirst($slug), new Page('Inhalt '.$slug)),
            $this->serializer()
        );

        $events = $webspace->releaseEvents();
        $added = $events[array_key_last($events)];
        self::assertInstanceOf(PageAdded::class, $added);

        return $added->pageId;
    }

    private function repository(Webspace $webspace): Repository
    {
        $repository = $this->createStub(Repository::class);
        $repository->method('load')->willReturn($webspace);

        return $repository;
    }

    private function controller(
        Environment $twig,
        Repository $repository,
        CommandBus $commandBus,
        ?UrlGeneratorInterface $urlGenerator = null,
    ): PageController {
        $repositoryManager = $this->createStub(RepositoryManager::class);
        $repositoryManager->method('get')->willReturn($repository);

        return new PageController(
            $twig,
            $repositoryManager,
            $commandBus,
            $this->serializer(),
            new PageRegistry(['page' => ['class' => Page::class, 'template' => '@evoris/page.html.twig']]),
            $urlGenerator ?? $this->createStub(UrlGeneratorInterface::class),
        );
    }

    private function request(Webspace $webspace, string $method, array $parameters = []): Request
    {
        $request = Request::create('/evoris', $method, $parameters);
        $request->attributes->set('webspaceId', $webspace->id()->toString());

        return $request;
    }

    private function serializer(): SerializerInterface
    {
        return new Serializer([new PropertyNormalizer()], [new JsonEncoder()]);
    }
}
