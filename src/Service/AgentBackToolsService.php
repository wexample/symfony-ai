<?php

namespace Wexample\SymfonyAi\Service;

use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Wexample\SymfonyAi\DependencyInjection\WexampleSymfonyAiExtension;
use Wexample\SymfonyAi\Interface\AgentBackToolInterface;
use Wexample\SymfonyAi\Interface\GuardedAgentBackToolInterface;
use Wexample\SymfonyAi\Interface\NotedAgentBackToolInterface;
use Wexample\SymfonyLoader\Helper\AgentToolNoticeHelper;

/**
 * The tools an agent runs on the server, and what an application does with a
 * call before the page hears of it.
 *
 * An agent's call reaches the application first — a callback, a worker
 * saving it —, then the page through its live topic. Between the two, the
 * application asks `resolve()`: a call to a tool of the server is run here
 * (`answer()`), and goes to the page marked as answered (`markAnsweredHere()`),
 * for the thread to show it and not run it. Every other call is the page's.
 *
 * The agent is given the server's tools beside the page's, declared to its
 * model as functions (AgentToolCatalogService): it calls them by their name
 * — `{name, arguments}` —, some models writing their own namespace before it
 * (`functions.read_knowledge`).
 *
 * What the application lets the agents use is its configuration
 * (`wexample_symfony_ai.agent_tools`): the server's tools off (`back`),
 * the page's off (`front`) — the server then answers every call, the page
 * only showing them —, and tools off by name (`disabled`), whichever side
 * runs them; the page reads its part (`frontSettings()`).
 */
final readonly class AgentBackToolsService
{
    /** What a model may write before a tool's name: the namespace of its own. */
    private const string MODEL_NAMESPACE = '/^functions\./';

    final public const string SCOPE_FRONT = 'front';

    final public const string SCOPE_BACK = 'back';

    /** What a call carries once the server answered it. */
    final public const string KEY_ANSWERED_BY = 'runBy';

    final public const string ANSWERED_BY_BACK = 'back';

    /** What a tool of the server answers in, whatever the user reads: the agent's tongue, as its tools are described in. */
    final public const string LOCALE = 'en';

    /** The firewall name a token made for an agent's call says. */
    private const string FIREWALL_AGENT = 'agent';

    /**
     * @param iterable<AgentBackToolInterface> $tools
     * @param array{front?: bool, back?: bool, disabled?: string[]} $settings
     */
    public function __construct(
        #[AutowireIterator(AgentBackToolInterface::TAG)]
        private iterable $tools,
        private TokenStorageInterface $tokenStorage,
        #[Autowire(param: WexampleSymfonyAiExtension::PARAMETER_AGENT_TOOLS)]
        private array $settings = [],
        private ?LoggerInterface $logger = null,
        #[Autowire(service: 'translator')]
        private ?LocaleAwareInterface $translator = null,
    ) {
    }

    public function isFrontEnabled(): bool
    {
        return $this->settings['front'] ?? true;
    }

    public function isBackEnabled(): bool
    {
        return $this->settings['back'] ?? true;
    }

    /**
     * @return string[]
     */
    public function disabledTools(): array
    {
        return $this->settings['disabled'] ?? [];
    }

    /**
     * What the page is told of the settings, with the layout's render data.
     *
     * @return array{enabled: bool, disabled: string[]}
     */
    public function frontSettings(): array
    {
        return ['enabled' => $this->isFrontEnabled(), 'disabled' => $this->disabledTools()];
    }

    /**
     * Whether the server answers a call: one of its tools — or any call, the
     * page's tools being off.
     *
     * @param array<string, mixed> $call
     */
    public function handles(array $call): bool
    {
        return ! $this->isFrontEnabled() || null !== $this->resolve($call);
    }

    /**
     * @return array<string, AgentBackToolInterface>
     */
    public function all(): array
    {
        if (! $this->isBackEnabled()) {
            return [];
        }

        $tools = [];

        foreach ($this->tools as $tool) {
            // Two of one name: which one a call reaches would be chance.
            if (isset($tools[$tool->getName()])) {
                throw new LogicException(sprintf('Two tools of the server are named "%s": %s and %s.', $tool->getName(), $tools[$tool->getName()]::class, $tool::class));
            }

            if (! in_array($tool->getName(), $this->disabledTools(), true)) {
                $tools[$tool->getName()] = $tool;
            }
        }

        return $tools;
    }

    public function get(string $name): ?AgentBackToolInterface
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * The tools as the page describes its own: name, description,
     * inputSchema, annotations, and where they run — those the user may
     * use, asked as them.
     *
     * @return array<int, array<string, mixed>>
     */
    public function definitions(?string $filter = null): array
    {
        $needle = $filter ? mb_strtolower($filter) : null;
        $definitions = [];

        foreach ($this->all() as $tool) {
            if ($needle && ! str_contains(mb_strtolower($tool->getName().' '.$tool->getDescription()), $needle)) {
                continue;
            }

            // Not the user's to use: never told of. Still the server's when
            // called — a call reaching here without them refused as it runs.
            if ($tool instanceof GuardedAgentBackToolInterface && ! $tool->isAllowed()) {
                continue;
            }

            $definitions[] = [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'inputSchema' => $tool->getInputSchema(),
                'annotations' => $tool->getAnnotations(),
                'scope' => self::SCOPE_BACK,
            ];
        }

        return $definitions;
    }

    /**
     * The tool of the server a call reaches, and its arguments; null when
     * the call is the page's.
     *
     * @param array<string, mixed> $call
     *
     * @return array{tool: AgentBackToolInterface, arguments: array<string, mixed>}|null
     */
    public function resolve(array $call): ?array
    {
        $tool = $this->get($this->toolNameOf($call));

        return $tool ? ['tool' => $tool, 'arguments' => is_array($call['arguments'] ?? null) ? $call['arguments'] : []] : null;
    }

    /**
     * @param array<string, mixed> $call
     */
    public function isAnsweredHere(array $call): bool
    {
        return self::ANSWERED_BY_BACK === ($call[self::KEY_ANSWERED_BY] ?? null);
    }

    /**
     * The call as the page receives it: shown, not run.
     *
     * @param array<string, mixed> $call
     *
     * @return array<string, mixed>
     */
    public function markAnsweredHere(array $call): array
    {
        return $call + [self::KEY_ANSWERED_BY => self::ANSWERED_BY_BACK];
    }

    /**
     * What a call of the server's tools answers, as the page answers its
     * own: `[value]`, or `[{error}]`. Run as the user when one is given — the
     * owner of the conversation, in a request that is not theirs.
     *
     * @param array<string, mixed> $call
     *
     * @return array<int, mixed>
     */
    public function answer(array $call, ?UserInterface $user = null): array
    {
        $resolved = $this->resolve($call);

        if (! $resolved) {
            return [['error' => sprintf('No tool "%s": the tools you are given are the ones there are.', $this->toolNameOf($call))]];
        }

        try {
            return [$this->runAs($user, fn () => $this->inEnglish(fn () => $resolved['tool']->execute($resolved['arguments'])))];
        } catch (Throwable $exception) {
            // The agent reads the message and may well try again; the trace
            // is left here, for whoever has to find out why the tool failed.
            $this->logger?->error('Agent tool "{tool}" failed: {message}', [
                'tool' => $resolved['tool']->getName(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            // An exception saying nothing — an access refused — said by its kind.
            return [['error' => $exception->getMessage() ?: sprintf('%s refused it (%s).', $resolved['tool']->getName(), (new \ReflectionClass($exception))->getShortName())]];
        }
    }

    /**
     * How to use what a call of the server's tools answered: the notices its
     * tool declares that this answer calls for (NotedAgentBackToolInterface)
     * — said beside the answer, as a page tool's are. A tool's error is a
     * sentence of its own already: none is added to it.
     *
     * @param array<string, mixed> $call
     * @param array<int, mixed>    $results
     *
     * @return list<string>
     */
    public function usage(array $call, array $results): array
    {
        $tool = $this->resolve($call)['tool'] ?? null;

        return $tool instanceof NotedAgentBackToolInterface
            ? AgentToolNoticeHelper::matching($results, $tool->getAnswerNotices(), [])
            : [];
    }

    /**
     * The tool a call runs, by its own name: the model's namespace taken off
     * — what its result is told as.
     *
     * @param array<string, mixed> $call
     */
    public function toolNameOf(array $call): string
    {
        $name = $call['name'] ?? '';

        return (string) preg_replace(self::MODEL_NAMESPACE, '', is_string($name) ? $name : '');
    }

    /**
     * Runs a piece of work in english: what a tool says — a form's errors,
     * its notification — is said in the agent's tongue, the one its tools
     * are described in; the agent says it to the user in theirs. The
     * locale there was put back after.
     */
    private function inEnglish(callable $work): mixed
    {
        if (! $this->translator) {
            return $work();
        }

        $previous = $this->translator->getLocale();
        $this->translator->setLocale(self::LOCALE);

        try {
            return $work();
        } finally {
            $this->translator->setLocale($previous);
        }
    }

    /**
     * Runs a piece of work with the user's token in place, the one there was
     * put back after: voters and access rules answer for the user.
     */
    public function runAs(?UserInterface $user, callable $work): mixed
    {
        if (! $user) {
            return $work();
        }

        $previous = $this->tokenStorage->getToken();
        $this->tokenStorage->setToken(new PostAuthenticationToken($user, self::FIREWALL_AGENT, $user->getRoles()));

        try {
            return $work();
        } finally {
            $this->tokenStorage->setToken($previous);
        }
    }
}
