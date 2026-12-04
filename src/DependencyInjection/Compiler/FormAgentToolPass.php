<?php

namespace Wexample\SymfonyAi\DependencyInjection\Compiler;

use LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Wexample\SymfonyAi\Attribute\AgentTool;
use Wexample\SymfonyAi\Class\FormAgentTool;
use Wexample\SymfonyAi\Interface\AgentBackToolInterface;
use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonyForms\Service\FormDefinitionBuilder;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorAccessGuard;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorRegistry;
use Wexample\SymfonyForms\Service\FormProcessor\FormResponsePayloadBuilder;

/**
 * Each form marked `#[AgentTool]` made a tool of the server (FormAgentTool),
 * tagged as the others are: the attribute is the one thing an application
 * writes. Named as the form is — its submit address' name, `slot_form` —:
 * two of one name are refused here, the container not built.
 */
final class FormAgentToolPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $named = [];

        foreach ($container->findTaggedServiceIds(AgentTool::TAG) as $serviceId => $tags) {
            $formClass = $container->getDefinition($serviceId)->getClass() ?? $serviceId;
            $name = ClassHelper::longTableized($formClass);

            if (isset($named[$name])) {
                throw new LogicException(sprintf('Two forms make the agent tool "%s": %s and %s.', $name, $named[$name], $formClass));
            }
            $named[$name] = $formClass;

            foreach ($tags as $tag) {
                $container->setDefinition(
                    'wexample_symfony_ai.form_tool.'.$name,
                    (new Definition(FormAgentTool::class, [
                        '$formClass' => $formClass,
                        '$name' => $name,
                        '$description' => $tag['description'],
                        '$destructive' => $tag['destructive'],
                        '$idSource' => $tag['id'],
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
