<?php

namespace App\Services;

use App\Models\Field;

/**
 * What a program needs to know to answer a field, the same a person reads on the form: the question and the
 * instructions, the type, the parts or options, and which flags it takes.
 */
class FieldDescription
{
    public function __construct(private DialogTextRepository $texts)
    {
    }

    public function of(Field $field, string $language): array
    {
        [$plain] = $this->texts->forLanguage($language);
        $text = function (string $key) use ($plain, $field) {
            $value = trim((string) ($plain[$key . '_' . $field->id] ?? ''));

            return $value === '' ? null : $value;
        };

        return [
            'id' => $field->id,
            'name' => $field->name,
            'label' => $text('fields_name'),
            'question' => $text('fields_question'),
            'instructions' => $text('fields_text'),
            'help' => $text('fields_helper'),
            'help_image' => $field->helper_image ? url('images/' . $field->helper_image) : null,
            'type' => $field->type,
            'several_lines' => $this->takesSeveralLines($field),
            'parts' => $this->parts($field) ?: null,
            'options' => $field->isChoice() ? $field->choices($language) : null,
            'several_options_per_line' => $field->joinsChoices(),
            'suggestions' => $field->isChoice() ? null : (Field::linesToValues($field->option_values) ?: null),
            'format' => $field->type === 'date' && count($this->parts($field)) < 2 ? 'YYYY-MM-DD' : null,
            'allows_doubt' => (bool) $field->have_doubts,
            'allows_deducted' => (bool) $field->deducted,
        ];
    }

    /** The named parts of a value that is typed in several boxes (e.g. Year, Month, Day), in the order they are saved. */
    public function parts(Field $field): array
    {
        if (! in_array($field->type, ['text', 'date'], true)) {
            return [];
        }

        return array_values(array_filter(
            explode($field->explode_char ?: '|', (string) $field->explode_fields),
            fn ($part) => trim($part) !== ''
        ));
    }

    /** A field with several values; checkboxes without a separator save a line per ticked box. */
    public function takesSeveralLines(Field $field): bool
    {
        return (int) $field->multiple === 1 || ($field->type === 'checkboxes' && ! $field->joinsChoices());
    }
}
