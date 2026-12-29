<?php

namespace App\Mcp;

use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/** Something Claude can do. Its input is checked against the rules, and what it returns is sent as JSON. */
abstract class Action extends Tool
{
    /**
     * @param  array<string, mixed>  $input  To ask for other fields when something is changed than when it is added.
     * @return array<string, mixed>
     */
    protected function rules(array $input): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data  Only the fields that were given.
     * @return array<string, mixed>
     */
    abstract protected function run(array $data): array;

    public function handle(Request $request): Response
    {
        $input = $this->tidy($request->all());
        $rules = $this->rules($input);
        // Otherwise Claude would think that a field it made up was saved.
        $unknown = array_diff($this->fields($input), array_keys($rules));

        if ($unknown !== []) {
            return Response::error('Unknown: '.implode(', ', $unknown).'.');
        }

        $data = (new Request($input))->validate($rules, [
            'exists' => 'Nothing has this :attribute. Look it up first.',
            'before_or_equal' => 'The :attribute can\'t be in the future.',
        ]);

        return $this->respond($data);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string> Written as in the rules, such as "items.*.cost".
     */
    private function fields(array $input): array
    {
        $fields = array_map(fn (string $field) => (string) preg_replace('/\.\d+(?=\.|$)/', '.*', $field), array_keys(Arr::dot($input)));

        $fields = array_filter($fields, fn (string $field) => ! str_ends_with($field, '.*'));

        return array_values(array_unique([...array_keys($input), ...$fields]));
    }

    /** @param  array<string, mixed>  $data */
    protected function respond(array $data): Response
    {
        try {
            return Response::json($this->run($data));
        } catch (Refused $exception) {
            return Response::error($exception->getMessage());
        }
    }

    /** The same as what happens to the fields of a form: no spaces around a text, and an empty one is null. */
    private function tidy(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map($this->tidy(...), $value),
            is_string($value) => trim($value) === '' ? null : trim($value),
            default => $value,
        };
    }
}
