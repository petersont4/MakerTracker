<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListInvoices extends Lookup
{
    protected string $description = 'Lists invoices with what was paid and what is due. Show the project to see the lines.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function run(array $data): array
    {
        return $this->page(
            Invoice::query()->with(['lines', 'project.payments', 'project.customer'])->orderByDesc('number'),
            $data['page'] ?? null,
            Present::invoice(...),
        );
    }
}
