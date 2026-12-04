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
 *     #[AgentTool('Changes a slot: its title, its description, its colour.')]
 *     class SlotForm extends AbstractType
 *
 * Named as the form is everywhere — its submit address, the page's
 * component (`form:slot-form`) —: `slot_form`. No name to choose, none to
 * keep in step: two tools of one name stop the container from building
 * (FormAgentToolPass). Its description, in english, says what it changes
 * and on what.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AgentTool
{
    public const string TAG = 'wexample_symfony_ai.agent_form';

    /**
     * @param string|null $id For a form editing an entity: where the agent reads the entity's id —
     *                        said on the argument, and again when an id finds nothing.
     */
    public function __construct(
        public string $description,
        public bool $destructive = false,
        public ?string $id = null,
    ) {
    }
}
