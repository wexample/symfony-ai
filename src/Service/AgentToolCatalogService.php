<?php

namespace Wexample\SymfonyAi\Service;

use Wexample\SymfonyHelpers\Attribute\WorkerSafe;
use Wexample\SymfonyLoader\Service\AgentPageToolsService;

/**
 * The tools an agent is given, declared to its model as functions: the
 * page's — those it names, with each message and each answer
 * (AgentToolsService.list()) — and the server's (AgentBackToolsService),
 * each by its name, what it does and the schema of its arguments. The model
 * calls them by name; the page runs its own, the server its.
 *
 * What a model is told of a tool is never the page's word: the page names
 * its tools, and what each is — its description, its schema — is read on
 * the server (the loader's AgentPageToolsService). A name declared nowhere
 * is refused: a text a browser sends is a text anyone may have written.
 *
 * The application's settings apply (`wexample_symfony_ai.agent_tools`): the
 * page's tools off, the server's off, tools off by name. A name both sides
 * have is the server's: the server answers it before the page hears of it.
 */
#[WorkerSafe('Holds nothing: composes what it is given at each call.')]
final readonly class AgentToolCatalogService
{
    /** Where a tool runs, as a model is told: on the user's screen, or on the server. */
    final public const string SIDE_PAGE = 'page';

    final public const string SIDE_SERVER = 'server';

    public function __construct(
        private AgentBackToolsService $backTools,
        private AgentPageToolsService $pageTools,
    ) {
    }

    /**
     * The names a page sent, checked as they come in: each a tool the server
     * declares, or a failure naming the one that is not
     * (AgentPageToolUnknownException).
     *
     * @param array<int, mixed> $names
     *
     * @return list<string>
     */
    public function pageToolNames(array $names): array
    {
        return $this->pageTools->known($names);
    }

    /**
     * @param array<int, mixed> $pageTools The names of the page's tools.
     *
     * @return list<array{name: string, description: string, parameters: array<string, mixed>, side: string}>
     */
    public function forModel(array $pageTools): array
    {
        $tools = [];

        if ($this->backTools->isFrontEnabled()) {
            foreach ($this->pageTools->known($pageTools) as $name) {
                if (! in_array($name, $this->backTools->disabledTools(), true)) {
                    $definition = $this->pageTools->get($name);
                    $tools[$name] = self::declared($name, $definition['description'], $definition['inputSchema'], AgentBackToolsService::SCOPE_FRONT);
                }
            }
        }

        foreach ($this->backTools->definitions() as $definition) {
            $tools[$definition['name']] = self::declared($definition['name'], $definition['description'], $definition['inputSchema'], AgentBackToolsService::SCOPE_BACK);
        }

        return array_values($tools);
    }

    /**
     * A tool as a model takes it — its name, description and arguments, a
     * JSON schema of an object, an empty one when it takes none —, and where
     * it runs beside it (`side`): `page`, on the user's screen, before their
     * eyes; `server`, here, unseen. What an agent's scenario gives or withholds
     * by (its toolboxes); never handed to the model, which is given a
     * function's fields only. Its annotations stay the code's.
     *
     * @return array{name: string, description: string, parameters: array<string, mixed>, side: string}
     */
    private static function declared(string $name, mixed $description, mixed $schema, string $scope): array
    {
        $parameters = is_array($schema) ? $schema : [];
        $parameters['type'] = 'object';
        // Empty, an object all the same: `[]` is a list to a model, not properties.
        $parameters['properties'] = ($parameters['properties'] ?? []) ?: new \stdClass();

        return [
            'name' => $name,
            'description' => is_string($description) ? $description : '',
            'parameters' => $parameters,
            'side' => AgentBackToolsService::SCOPE_FRONT === $scope ? self::SIDE_PAGE : self::SIDE_SERVER,
        ];
    }
}
