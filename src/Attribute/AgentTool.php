<?php

namespace Wexample\SymfonyAi\Attribute;

use Attribute;

/**
 * A form an agent may submit, as a tool of the server: its fields its
 * arguments, read from the form itself, and — for a form editing an entity
 * — the entity's `id`. Submitted through the form's own processor, as the
 * user's post would be: its access, its checks, its validation and its
 * saving the same; only the fields given change (FormAgentTool). Offered only
 * to whom may submit it.
 *
 *     #[AgentTool(
 *         name: 'edit_slot',
 *         description: 'Changes a slot: its title, its description, its colour.',
 *     )]
 *     class SlotForm extends AbstractType
 *
 * Its name is unique among the page's tools and the server's; its
 * description, in english, says what it changes and on what.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AgentTool
{
    public const string TAG = 'wexample_symfony_ai.agent_form';

    public function __construct(
        public string $name,
        public string $description,
        public bool $destructive = false,
    ) {
    }
}
