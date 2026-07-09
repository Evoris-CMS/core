<?php

namespace Evoris\Core\Tests\Controller;

use Evoris\Core\Aggregate\Webspace;
use Evoris\Core\Controller\CreateWebspaceAction;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

final class CreateWebspaceActionTest extends TestCase
{
    public function testPostCreatesAndSavesWebspace(): void
    {
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (Webspace $webspace): bool {
                self::assertSame('example.com', $webspace->host());

                return true;
            }));

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/webspace/create.html.twig',
                self::callback(static function (array $context): bool {
                    self::assertTrue($context['success']);
                    self::assertSame([], $context['errors']);
                    self::assertNotEmpty($context['webspaceId']);

                    return true;
                })
            )
            ->willReturn('');

        $action = $this->action($twig, $repository);

        $action(Request::create('/evoris/webspace', 'POST', ['hostname' => 'example.com']));
    }

    public function testPostWithEmptyHostnameShowsGermanError(): void
    {
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::never())->method('save');

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@evoris/webspace/create.html.twig',
                self::callback(static function (array $context): bool {
                    self::assertContains('Bitte geben Sie einen Hostname ein.', $context['errors']);
                    self::assertFalse($context['success']);
                    self::assertNull($context['webspaceId']);

                    return true;
                })
            )
            ->willReturn('');

        $action = $this->action($twig, $repository);

        $action(Request::create('/evoris/webspace', 'POST', ['hostname' => '']));
    }

    public function testGetRendersEmptyForm(): void
    {
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::never())->method('save');

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with('@evoris/webspace/create.html.twig', self::isArray())
            ->willReturn('<form>');

        $action = $this->action($twig, $repository);

        $response = $action(Request::create('/evoris/webspace', 'GET'));

        self::assertSame('<form>', $response->getContent());
    }

    private function action(Environment $twig, Repository $repository): CreateWebspaceAction
    {
        $repositoryManager = $this->createStub(RepositoryManager::class);
        $repositoryManager->method('get')->willReturn($repository);

        return new CreateWebspaceAction($twig, $repositoryManager);
    }
}
