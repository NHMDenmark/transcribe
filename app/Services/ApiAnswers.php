<?php

namespace App\Services;

use App\Models\Field;
use Illuminate\Validation\ValidationException;

/**
 * Reads the answers a program sends into the lines Submissions stores. The form constrains what a person can send
 * (a list, a date mask, separate boxes); a request does not, so the same limits are checked here. All or nothing:
 * one wrong line refuses the whole request, with every problem named.
 */
class ApiAnswers
{
    /** The two answers every field takes, as the form's boxes "No information" and "Indecipherable" send them. */
    public const NOT_THERE = ['n.a.', 'indecipherable'];

    private const MAX_LENGTH = 5000;

    private array $errors = [];

    public function __construct(private FieldDescription $descriptions)
    {
    }

    /**
     * @param  mixed  $fields  [{id, lines: [{value | parts | values, doubt?, deducted?}]}]
     * @param  array<int>  $allowed  ids of the fields this person may answer in this project
     * @return array<int, array<int, array{value: string, doubt: int, deducted: int}>>
     */
    public function read(mixed $fields, array $allowed): array
    {
        $this->errors = [];
        $answers = [];

        if (! is_array($fields) || $fields === [] || ! array_is_list($fields)) {
            throw ValidationException::withMessages(['fields' => 'Send "fields": a list of {"id": …, "lines": [ … ]}.']);
        }

        foreach ($fields as $i => $entry) {
            $at = "fields.$i";
            $id = is_array($entry) ? ($entry['id'] ?? null) : null;
            if (! is_numeric($id) || ! in_array((int) $id, array_map('intval', $allowed), true)) {
                $this->errors["$at.id"][] = 'Not a field of this project that this user may answer.';
                continue;
            }
            if (isset($answers[(int) $id])) {
                $this->errors["$at.id"][] = 'This field is in the request twice.';
                continue;
            }

            $field = Field::find((int) $id);
            $lines = $entry['lines'] ?? null;
            if (! is_array($lines) || $lines === [] || ! array_is_list($lines)) {
                $this->errors["$at.lines"][] = 'At least one line, as a list.';
                continue;
            }
            if (count($lines) > 1 && ! $this->descriptions->takesSeveralLines($field)) {
                $this->errors["$at.lines"][] = 'This field takes one line.';
                continue;
            }

            $answers[(int) $id] = [];
            foreach ($lines as $j => $line) {
                $value = $this->value($field, is_array($line) ? $line : [], "$at.lines.$j");
                if ($value === null) {
                    continue;
                }
                $answers[(int) $id][] = [
                    'value' => $value,
                    'doubt' => $field->have_doubts && filter_var($line['doubt'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
                    'deducted' => $field->deducted && filter_var($line['deducted'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
                ];
            }
        }

        if ($this->errors) {
            throw ValidationException::withMessages($this->errors);
        }

        return $answers;
    }

    /** The text to save for one line, or null (with the reason noted) if it cannot be accepted. */
    private function value(Field $field, array $line, string $at): ?string
    {
        $value = $line['value'] ?? null;
        $value = is_int($value) || is_float($value) ? (string) $value : $value;
        $value = is_string($value) ? trim($value) : null;

        if (in_array($value, self::NOT_THERE, true)) {
            return $value;
        }

        if ($field->joinsChoices()) {
            return $this->joined($field, $line['values'] ?? ($value === null ? null : [$value]), $at);
        }

        $parts = $this->descriptions->parts($field);
        if (count($parts) > 1 || (isset($line['parts']) && $parts)) {
            return $this->fromParts($field, $parts, $line['parts'] ?? null, $at);
        }

        if ($value === null || $value === '') {
            return $this->refuse("$at.value", 'A value is needed. If the label has none, send "n.a."; if it cannot be read, "indecipherable"; to leave the field, use skip.');
        }
        if (mb_strlen($value) > self::MAX_LENGTH) {
            return $this->refuse("$at.value", 'Too long.');
        }
        if ($field->isChoice() && ! in_array($value, array_column($field->choices('en'), 'value'), true)) {
            return $this->refuse("$at.value", 'Not one of the options of this field.');
        }
        if ($field->type === 'date' && ! preg_match('/^[12]\d{3}-[01]\d-[0-3]\d$/', $value)) {
            return $this->refuse("$at.value", 'A date as YYYY-MM-DD.');
        }

        return $value;
    }

    private function joined(Field $field, mixed $values, string $at): ?string
    {
        $options = array_column($field->choices('en'), 'value');
        if (! is_array($values) || $values === []) {
            return $this->refuse("$at.values", 'Send "values": the chosen options.');
        }
        foreach ($values as $value) {
            if (! is_string($value) || ! in_array($value, $options, true)) {
                return $this->refuse("$at.values", 'Not one of the options of this field.');
            }
        }

        return $field->joinChoices($values);
    }

    private function fromParts(Field $field, array $names, mixed $given, string $at): ?string
    {
        $separator = $field->explode_char ?: '|';
        if (! is_array($given) || array_diff(array_keys($given), $names) !== []) {
            return $this->refuse("$at.parts", 'Send "parts" with these names: ' . implode(', ', $names) . '.');
        }

        $ordered = [];
        foreach ($names as $name) {
            $part = $given[$name] ?? '';
            if (! is_scalar($part) && $part !== null) {
                return $this->refuse("$at.parts", 'Each part is a text.');
            }
            $part = trim((string) $part);
            if (str_contains($part, $separator)) {
                return $this->refuse("$at.parts", "A part cannot contain \"$separator\".");
            }
            $ordered[] = $part;
        }

        // joined and trimmed as the form does it, so equal answers are equal texts
        $value = trim(implode($separator, $ordered), $separator);
        if ($value === '') {
            return $this->refuse("$at.parts", 'All parts are empty.');
        }

        return mb_strlen($value) > self::MAX_LENGTH ? $this->refuse("$at.parts", 'Too long.') : $value;
    }

    private function refuse(string $key, string $message): ?string
    {
        $this->errors[$key][] = $message;

        return null;
    }
}
