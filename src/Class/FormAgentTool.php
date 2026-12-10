<?php

namespace Wexample\SymfonyAi\Class;

use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Wexample\SymfonyAi\Attribute\AgentTool;
use Wexample\SymfonyAi\Interface\GuardedAgentBackToolInterface;
use Wexample\SymfonyForms\Service\FormDefinitionBuilder;
use Wexample\SymfonyForms\Service\FormProcessor\AbstractEntityFormProcessor;
use Wexample\SymfonyForms\Service\FormProcessor\AbstractFormProcessor;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorAccessGuard;
use Wexample\SymfonyForms\Service\FormProcessor\FormProcessorRegistry;
use Wexample\SymfonyForms\Service\FormProcessor\FormResponsePayloadBuilder;

/**
 * A form an agent submits (`#[AgentTool]`), as a tool of the server: one per
 * form so marked, made when the container is compiled (FormAgentToolPass).
 *
 * Its arguments are the form's fields, read from the form as the design
 * system draws it (FormDefinitionBuilder) — a text, a number, a yes or no, a
 * choice among its values —, and, for a form editing an entity, the
 * entity's `id`: only the fields given change. A name the form does not have
 * is refused, its fields named.
 *
 * Submitted through the form's processor, as the user's post would be
 * (`submitValues()`): the roles it requires, its own checks — a voter, a
 * draft only —, its validation and its saving, the same. What the agent is
 * told is what the page is told (FormResponsePayloadBuilder), in words:
 * saved, with the notification the user would read; or the form's errors —
 * the whole form's, then field by field —, each translated as the page
 * shows it. A check refusing it, its words (AgentBackToolsService::answer()).
 */
final readonly class FormAgentTool implements GuardedAgentBackToolInterface
{
    /** The argument naming the entity a form edits. */
    public const string ARGUMENT_ID = 'id';

    /** The kinds of field an agent cannot fill: a hidden one, a list of records. */
    private const array KINDS_LEFT_OUT = ['hidden', 'collection'];

    public function __construct(
        private string $formClass,
        private string $name,
        private string $description,
        private bool $destructive,
        private ?string $idSource,
        private FormProcessorRegistry $processors,
        private FormDefinitionBuilder $definitions,
        private FormProcessorAccessGuard $accessGuard,
        private FormResponsePayloadBuilder $payloads,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getInputSchema(): array
    {
        $properties = $this->editsEntity()
            ? [self::ARGUMENT_ID => ['type' => 'string', 'description' => trim('The id of what is changed, read — never a title, nor a component\'s name. '.$this->idSource)]]
            : [];

        foreach ($this->fields() as $field) {
            $properties[$field['name']] = self::propertyOf($field);
        }

        return [
            'type' => 'object',
            'properties' => $properties ?: new \stdClass(),
            'required' => $this->editsEntity() ? [self::ARGUMENT_ID] : [],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => $this->destructive, 'idempotentHint' => true];
    }

    public function isAllowed(): bool
    {
        return $this->accessGuard->mayProcess($this->processor());
    }

    public function execute(array $arguments): mixed
    {
        if (! $this->isAllowed()) {
            throw new InvalidArgumentException(sprintf('The user may not use %s.', $this->name));
        }

        $fields = array_column($this->fields(), null, 'name');
        $values = $arguments;
        unset($values[self::ARGUMENT_ID]);

        if ($unknown = array_diff(array_keys($values), array_keys($fields))) {
            throw new InvalidArgumentException(sprintf('%s has no %s: its fields are %s.', $this->name, implode(', ', $unknown), implode(', ', array_keys($fields))));
        }

        $processor = $this->processor();
        $processor->reset();
        $submitted = array_map(self::submittedValueOf(...), $values);

        if ($processor instanceof AbstractEntityFormProcessor) {
            $id = $arguments[self::ARGUMENT_ID] ?? null;
            if (! is_string($id) || '' === $id) {
                throw new InvalidArgumentException(sprintf('%s needs the id of what it changes.', $this->name));
            }

            try {
                $form = $processor->submitValuesFor($id, $submitted);
            } catch (NotFoundHttpException) {
                // Said as what to do next: an id is read, never made up from a title or a component's name.
                throw new InvalidArgumentException(trim(sprintf('%s finds nothing of the id "%s": an id is read — never a title, nor a component\'s name. %s', $this->name, $id, $this->idSource)));
            }
        } else {
            $form = $processor->submitValues(null, $submitted);
        }

        $payload = $this->payloads->build($processor, $form);

        return $form->isValid()
            ? array_filter(['saved' => true, 'changed' => array_keys($values), 'notification' => $payload['notification']['message'] ?? null])
            : ['saved' => false, 'errors' => self::errorsOf($payload)];
    }

    private function processor(): AbstractFormProcessor
    {
        return $this->processors->findByFormClass($this->formClass)
            ?? throw new InvalidArgumentException(sprintf('No processor submits %s.', $this->formClass));
    }

    private function editsEntity(): bool
    {
        return $this->processor() instanceof AbstractEntityFormProcessor;
    }

    /**
     * The form's fields an agent fills, as the design system draws them.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(): array
    {
        $definition = $this->definitions->build($this->processor()->createForm(null, ['csrf_protection' => false]));

        return array_values(array_filter(
            $definition['fields'],
            static fn (array $field): bool => ! in_array($field['type'], self::KINDS_LEFT_OUT, true),
        ));
    }

    /**
     * A field as an argument of the tool: its type, its values when it is a
     * choice, its label and help as what it is.
     *
     * @param array<string, mixed> $field
     *
     * @return array<string, mixed>
     */
    private static function propertyOf(array $field): array
    {
        $description = trim(implode('. ', array_filter([$field['label'] ?? null, $field['help'] ?? null])));
        $values = array_values(array_filter(array_column($field['choices'] ?? [], 'value'), static fn (?string $value): bool => null !== $value));

        $property = match (true) {
            [] !== $values && ! empty($field['multiple']) => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $values]],
            [] !== $values => ['type' => 'string', 'enum' => $values],
            'number' === $field['type'] => ['type' => 'number'],
            in_array($field['type'], ['switch', 'checkbox'], true) => ['type' => 'boolean'],
            'tags' === $field['type'] => ['type' => 'array', 'items' => ['type' => 'string']],
            default => array_filter(['type' => 'string', 'maxLength' => $field['max_length'] ?? null]),
        };

        return $property + ('' !== $description ? ['description' => $description] : []);
    }

    /** A value as a post carries it: a yes a `1`, a no nothing, a number a text. */
    private static function submittedValueOf(mixed $value): mixed
    {
        return match (true) {
            true === $value => '1',
            false === $value => null,
            is_int($value), is_float($value) => (string) $value,
            default => $value,
        };
    }

    /**
     * The payload's errors in the words the page shows: the whole form's,
     * then each field's by its name — `title`, `slot_form[title]` on the page.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{form?: list<string>, fields?: array<string, list<string>>}
     */
    private static function errorsOf(array $payload): array
    {
        $translations = $payload['translations'] ?? [];
        $words = static fn (array $messages): array => array_map(static fn (string $message): string => $translations[$message] ?? $message, $messages);
        $errors = [];

        $said = $payload['form']['errors'];

        if ($said['form']) {
            $errors['form'] = $words($said['form']);
        }

        foreach ((array) $said['fields'] as $name => $messages) {
            // `slot_form[title]`, `form[config][size]`: its path under the form.
            $path = preg_match_all('/\[([^\]]+)\]/', (string) $name, $parts) ? implode('.', $parts[1]) : (string) $name;
            $errors['fields'][$path] = $words($messages);
        }

        return $errors;
    }
}
