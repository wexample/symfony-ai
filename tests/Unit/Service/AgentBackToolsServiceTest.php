<?php

namespace Wexample\SymfonyAi\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Wexample\SymfonyAi\Interface\AgentBackToolInterface;
use Wexample\SymfonyAi\Interface\NotedAgentBackToolInterface;
use Wexample\SymfonyAi\Service\AgentBackToolsService;

/**
 * What an application asks of an agent's call before the page hears of it:
 * whether the server answers it, and what it answers.
 */
class AgentBackToolsServiceTest extends TestCase
{
    private TokenStorage $tokenStorage;

    private AgentBackToolsService $service;

    protected function setUp(): void
    {
        $this->tokenStorage = new TokenStorage();
        $this->service = new AgentBackToolsService([$this->tool('echo'), $this->tool('fail')], $this->tokenStorage);
    }

    public function testACallIsTheServersByItsName(): void
    {
        self::assertSame(['said' => 'hi'], $this->service->resolve(['name' => 'echo', 'arguments' => ['said' => 'hi']])['arguments']);
        self::assertNull($this->service->resolve(['name' => 'find_components']));
    }

    public function testAToolNamedInAModelsOwnNamespaceIsTheToolItNames(): void
    {
        self::assertSame(['said' => 'hi'], $this->service->resolve(['name' => 'functions.echo', 'arguments' => ['said' => 'hi']])['arguments']);
        self::assertSame('echo', $this->service->toolNameOf(['name' => 'functions.echo']));
        self::assertNull($this->service->resolve(['name' => 'functions.find_components']));
    }

    public function testACallAnsweredHereIsMarkedForThePage(): void
    {
        $marked = $this->service->markAnsweredHere(['name' => 'echo']);

        self::assertTrue($this->service->isAnsweredHere($marked));
        self::assertFalse($this->service->isAnsweredHere(['name' => 'echo']));
    }

    public function testTheAnswerIsTheValueOrTheErrorAsThePageAnswers(): void
    {
        self::assertSame([['said' => 'hi', 'as' => null]], $this->service->answer(['name' => 'echo', 'arguments' => ['said' => 'hi']]));
        self::assertSame([['error' => 'fail went wrong']], $this->service->answer(['name' => 'fail']));
    }

    public function testItRunsAsTheOwnerAndPutsTheTokenBack(): void
    {
        $results = $this->service->answer(['name' => 'echo'], new InMemoryUser('owner@example.org', null, ['ROLE_USER']));

        self::assertSame('owner@example.org', $results[0]['as']);
        self::assertNull($this->tokenStorage->getToken());
    }

    public function testAToolTurnedOffByNameIsNeitherListedNorRun(): void
    {
        $service = new AgentBackToolsService([$this->tool('echo'), $this->tool('fail')], $this->tokenStorage, ['disabled' => ['fail']]);

        self::assertSame(['echo'], array_column($service->definitions(), 'name'));
        self::assertNull($service->resolve(['name' => 'fail']));
        self::assertSame(['enabled' => true, 'disabled' => ['fail']], $service->frontSettings());
    }

    public function testTheServersToolsOffLeaveEveryCallToThePage(): void
    {
        $service = new AgentBackToolsService([$this->tool('echo')], $this->tokenStorage, ['back' => false]);

        self::assertFalse($service->handles(['name' => 'echo']));
        self::assertSame([], $service->definitions());
    }

    public function testThePagesToolsOffLeaveEveryCallToTheServer(): void
    {
        $service = new AgentBackToolsService([$this->tool('echo')], $this->tokenStorage, ['front' => false]);

        self::assertTrue($service->handles(['name' => 'find_components']));
        self::assertSame([['error' => 'No tool "find_components": the tools you are given are the ones there are.']], $service->answer(['name' => 'find_components']));
    }

    public function testAFailingToolIsLoggedAndItsMessageHandedToTheAgent(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with(
                $this->stringContains('{tool}'),
                $this->callback(static fn (array $context): bool => 'fail' === $context['tool']
                    && $context['exception'] instanceof RuntimeException)
            );

        $service = new AgentBackToolsService([$this->tool('fail')], $this->tokenStorage, logger: $logger);

        self::assertSame([['error' => 'fail went wrong']], $service->answer(['name' => 'fail']));
    }

    // A tool saying how to read what it answers: said with the answers that
    // call for it, a tool saying nothing adding nothing.
    public function testAToolsNoticesAreSaidWithTheAnswersCallingForThem(): void
    {
        $noted = new class () implements NotedAgentBackToolInterface {
            public function getName(): string
            {
                return 'list';
            }

            public function getDescription(): string
            {
                return 'Lists.';
            }

            public function getInputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function getAnnotations(): array
            {
                return [];
            }

            public function getAnswerNotices(): array
            {
                return ['entries' => 'entries said', 'entries=[]' => 'none said'];
            }

            public function execute(array $arguments): mixed
            {
                return ['entries' => $arguments['entries'] ?? []];
            }
        };
        $service = new AgentBackToolsService([$noted, $this->tool('echo')], $this->tokenStorage);

        self::assertSame(['entries said'], $service->usage(['name' => 'list'], [['entries' => [['key' => 'a']]]]));
        self::assertSame(['entries said', 'none said'], $service->usage(['name' => 'list'], [['entries' => []]]));
        self::assertSame([], $service->usage(['name' => 'list'], [['error' => 'No entry.']]));
        self::assertSame([], $service->usage(['name' => 'echo'], [['entries' => []]]));
    }

    private function tool(string $name): AgentBackToolInterface
    {
        $tokenStorage = &$this->tokenStorage;

        return new class ($name, $tokenStorage) implements AgentBackToolInterface {
            public function __construct(private string $name, private TokenStorage $tokenStorage)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getDescription(): string
            {
                return $this->name.' tool';
            }

            public function getInputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function getAnnotations(): array
            {
                return [];
            }

            public function execute(array $arguments): mixed
            {
                if ('fail' === $this->name) {
                    throw new RuntimeException('fail went wrong');
                }

                return $arguments + ['as' => $this->tokenStorage->getToken()?->getUserIdentifier()];
            }
        };
    }
}
