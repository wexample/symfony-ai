<?php

namespace Wexample\SymfonyAi\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Wexample\SymfonyAi\Attribute\AgentTool;
use Wexample\SymfonyAi\Class\FormAgentTool;
use Wexample\SymfonyAi\Interface\AgentBackToolInterface;
use Wexample\SymfonyForms\Service\FormDefinitionBuilder;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorAccessGuard;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorRegistry;
use Wexample\SymfonyForms\Service\FormProcessor\FormResponsePayloadBuilder;

/**
 * Each form marked `#[AgentTool]` made a tool of the server (FormAgentTool),
 * tagged as the others are: the attribute is the one thing an application
 * writes.
 */
final class FormAgentToolPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->findTaggedServiceIds(AgentTool::TAG) as $serviceId => $tags) {
            $formClass = $container->getDefinition($serviceId)->getClass() ?? $serviceId;

            foreach ($tags as $tag) {
                $container->setDefinition(
                    'wexample_symfony_ai.form_tool.'.$tag['name'],
                    (new Definition(FormAgentTool::class, [
                        '$formClass' => $formClass,
                        '$name' => $tag['name'],
                        '$description' => $tag['description'],
                        '$destructive' => $tag['destructive'],
                        '$processors' => new Reference(FormProcessorRegistry::class),
                        '$definitions' => new Reference(FormDefinitionBuilder::class),
                        '$accessGuard' => new Reference(FormProcessorAccessGuard::class),
                        '$payloads' => new Reference(FormResponsePayloadBuilder::class),
                    ]))->addTag(AgentBackToolInterface::TAG),
                );
            }
        }
    }
}
