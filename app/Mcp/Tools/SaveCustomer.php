<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

class SaveCustomer extends Change
{
    protected string $description = 'Adds a customer, or changes the one with this id. Fields that are left out stay as they are.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new one.'),
            'name' => $schema->string(),
            'email' => $schema->string()->nullable(),
            'phone' => $schema->string()->nullable(),
            'address' => $schema->string()->nullable(),
            'notes' => $schema->string()->nullable(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['integer', 'exists:customers,id'],
            'name' => [isset($input['id']) ? 'filled' : 'required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function run(array $data): array
    {
        $customer = Customer::query()->findOrNew($data['id'] ?? null);
        $customer->fill(Arr::except($data, 'id'))->save();

        return Present::customer($customer);
    }
}
