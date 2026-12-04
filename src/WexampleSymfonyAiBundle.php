<?php

namespace Wexample\SymfonyAi;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyAi\DependencyInjection\Compiler\FormAgentToolPass;
use Wexample\SymfonyHelpers\Class\AbstractBundle;

/**
 * What an application offers to an agent: the tools it runs for it on the
 * server (AgentBackToolInterface), the pages it opens to it (AgentRoute), and
 * what it lets it use (the `agent_tools` configuration); the forms it lets
 * it submit (AgentTool). Nothing of the
 * conversations themselves, which an engine or `symfony-ai-conversation`
 * keeps.
 */
class WexampleSymfonyAiBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new FormAgentToolPass());
    }
}
