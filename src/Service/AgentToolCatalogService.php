<?php

namespace Wexample\SymfonyAi\Service;

use Wexample\SymfonyHelpers\Attribute\WorkerSafe;

/**
 * The tools an agent is given, declared to its model as functions: the
 * page's — as the page lists them, sent with each message and each answer
 * (AgentToolsService.list()) — and the server's (AgentBackToolsService),
 * each by its name, what it does and the schema of its arguments. The model
 * calls them by name; the page runs its own, the server its.
 *
 * The application's settings apply (`wexample_symfony_ai.agent_tools`): the
 * page's tools off, the server's off, tools off by name. A name both sides
 * have is the server's: the server answers it before the page hears of it.
 */
#[WorkerSafe('Holds nothing: composes what it is given at each call.')]
final readonly class AgentToolCatalogService
{
    public function __construct(
        private AgentBackToolsService $backTools,
    ) {
    }

    /**
     * @param array<int, mixed> $pageTools The page's tools, `{name, description, inputSchema, annotations}` each.
     *
     * @return list<array{name: string, description: string, parameters: array<string, mixed>}>
     */
    public function forModel(array $pageTools): array
    {
        $tools = [];

        if ($this->backTools->isFrontEnabled()) {
            foreach ($pageTools as $tool) {
                $name = is_array($tool) && is_string($tool['name'] ?? null) ? $tool['name'] : null;

                if (null !== $name && '' !== $name && ! in_array($name, $this->backTools->disabledTools(), true)) {
                    $tools[$name] = self::declared($name, $tool['description'] ?? '', $tool['inputSchema'] ?? null);
                }
            }
        }

        foreach ($this->backTools->definitions() as $definition) {
            $tools[$definition['name']] = self::declared($definition['name'], $definition['description'], $definition['inputSchema']);
        }

        return array_values($tools);
    }

    /**
     * A tool as a model takes it: its arguments a JSON schema of an object,
     * an empty one when it takes none.
     *
     * @return array{name: string, description: string, parameters: array<string, mixed>}
     */
    private static function declared(string $name, mixed $description, mixed $schema): array
    {
        $parameters = is_array($schema) ? $schema : [];
        $parameters['type'] = 'object';
        // Empty, an object all the same: `[]` is a list to a model, not properties.
        $parameters['properties'] = ($parameters['properties'] ?? []) ?: new \stdClass();

        return [
            'name' => $name,
            'description' => is_string($description) ? $description : '',
            'parameters' => $parameters,
        ];
    }
}
