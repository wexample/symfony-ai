<?php

namespace Wexample\SymfonyAi\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Wexample\SymfonyAi\Interface\AgentBackToolInterface;
use Wexample\SymfonyAi\Service\AgentBackToolsService;
use Wexample\SymfonyAi\Service\AgentToolCatalogService;

/**
 * The tools a model is given: the page's as it lists them and the server's,
 * as functions — a name, what it does, the schema of its arguments —, the
 * application's settings applied.
 */
class AgentToolCatalogServiceTest extends TestCase
{
    private const array PAGE = [
        ['name' => 'inspect_page', 'description' => 'Describes the page.', 'inputSchema' => ['type' => 'object', 'properties' => ['depth' => ['type' => 'integer']]], 'annotations' => ['readOnlyHint' => true]],
        ['name' => 'navigate', 'description' => 'Opens a page.'],
        ['description' => 'No name: left out.'],
    ];

    public function testThePagesToolsAndTheServersAreDeclaredAsFunctions(): void
    {
        $tools = $this->catalog([])->forModel(self::PAGE);

        self::assertSame(['inspect_page', 'navigate', 'echo'], array_column($tools, 'name'));
        self::assertSame(['depth' => ['type' => 'integer']], $tools[0]['parameters']['properties']);
        self::assertSame('object', $tools[1]['parameters']['type']);
        self::assertSame('{}', json_encode($tools[1]['parameters']['properties']));
    }

    public function testSettingsApplyToBothSides(): void
    {
        self::assertSame(['inspect_page', 'echo'], array_column($this->catalog(['disabled' => ['navigate']])->forModel(self::PAGE), 'name'));
        self::assertSame(['echo'], array_column($this->catalog(['front' => false])->forModel(self::PAGE), 'name'));
        self::assertSame(['inspect_page', 'navigate'], array_column($this->catalog(['back' => false])->forModel(self::PAGE), 'name'));
    }

    /** @param array<string, mixed> $settings */
    private function catalog(array $settings): AgentToolCatalogService
    {
        $echo = new class () implements AgentBackToolInterface {
            public function getName(): string
            {
                return 'echo';
            }

            public function getDescription(): string
            {
                return 'Says it back.';
            }

            public function getInputSchema(): array
            {
                return ['type' => 'object', 'properties' => ['said' => ['type' => 'string']]];
            }

            public function getAnnotations(): array
            {
                return [];
            }

            public function execute(array $arguments): mixed
            {
                return $arguments;
            }
        };

        return new AgentToolCatalogService(new AgentBackToolsService([$echo], new TokenStorage(), $settings));
    }
}
