<?php

namespace Wexample\SymfonyAi\Service\AgentTool;

use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\RouterInterface;
use Wexample\SymfonyAi\Interface\NotedAgentBackToolInterface;
use Wexample\SymfonyHelpers\Attribute\WorkerSafe;
use Wexample\SymfonyKnowledge\Class\KnowledgeEntry;
use Wexample\SymfonyKnowledge\Service\KnowledgeService;

/**
 * What the application knows of itself (symfony-knowledge), read by the
 * agent as the person reads it in the dock: an entry whole by its key, the
 * entries explaining a page, a search, or the table of contents. Lists give
 * each entry's key, title and summary — the agent reads the one it needs.
 * Run as the person (AgentBackToolsService): what they may not open is not
 * told.
 */
#[WorkerSafe('Holds nothing: reads the knowledge at each call.')]
final readonly class ReadKnowledgeAgentTool implements NotedAgentBackToolInterface
{
    private const int SEARCH_LIMIT = 20;

    public function __construct(
        private KnowledgeService $knowledge,
        private RouterInterface $router,
    ) {
    }

    public function getName(): string
    {
        return 'read_knowledge';
    }

    public function getDescription(): string
    {
        return 'What the application knows of itself, in English: how its screens work, what its words mean, how to do things in it. `key` reads one entry whole. `page` — an address, as the current page gives it — lists the entries explaining that page. `queries` searches them all: the user\'s words and their English at once. With nothing, the table of contents by group.';
    }

    public function getAnswerNotices(): array
    {
        return [
            'entries' => '`entries`: a list — each entry\'s key, title and summary, not its text. Read the one you need by its `key` before acting on what it explains.',
        ];
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'key' => ['type' => 'string', 'description' => 'An entry\'s key, as a list gave it: the entry whole.'],
                'page' => ['type' => 'string', 'description' => 'The address of a page, "/projects/12/scenarios/3/": the entries explaining it.'],
                'queries' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Texts looked for in the titles, summaries and texts: the same thing in the user\'s words and in English.',
                ],
            ],
        ];
    }

    public function getAnnotations(): array
    {
        return ['readOnlyHint' => true];
    }

    public function execute(array $arguments): mixed
    {
        if (is_string($arguments['key'] ?? null) && '' !== trim($arguments['key'])) {
            $entry = $this->knowledge->get(trim($arguments['key']));

            return $entry?->toArray() ?? ['error' => sprintf('No entry "%s": list them with no argument, or search with `queries`.', $arguments['key'])];
        }

        if (is_string($arguments['page'] ?? null) && '' !== trim($arguments['page'])) {
            $route = $this->routeOf($arguments['page']);

            return [
                'route' => $route,
                'entries' => null === $route ? [] : self::listed($this->knowledge->forRoute($route)),
            ];
        }

        $queries = array_values(array_filter(is_array($arguments['queries'] ?? null) ? $arguments['queries'] : [], is_string(...)));

        if ($queries) {
            return ['entries' => self::listed($this->knowledge->search($queries, self::SEARCH_LIMIT))];
        }

        return array_map(
            static fn (array $entries): array => array_map(static fn (KnowledgeEntry $entry): array => ['key' => $entry->key, 'title' => $entry->title], $entries),
            $this->knowledge->byGroup(),
        );
    }

    /** The route an address leads to, its host and query left aside; null for none. */
    private function routeOf(string $address): ?string
    {
        $path = parse_url(trim($address), PHP_URL_PATH);

        if (! is_string($path) || '' === $path) {
            return null;
        }

        // Matched as the browser opens it, by GET: the tool runs while
        // Syrtis' callback is posted, the router's context a POST.
        $context = $this->router->getContext();
        $method = $context->getMethod();
        $context->setMethod('GET');

        try {
            $route = $this->router->match($path)['_route'] ?? null;
        } catch (RoutingException) {
            return null;
        } finally {
            $context->setMethod($method);
        }

        return is_string($route) ? $route : null;
    }

    /**
     * @param list<KnowledgeEntry> $entries
     *
     * @return list<array<string, mixed>>
     */
    private static function listed(array $entries): array
    {
        return array_map(static fn (KnowledgeEntry $entry): array => $entry->toArray(false), $entries);
    }
}
