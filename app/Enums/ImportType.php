<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What is in an Excel file that is imported. Its columns say which one it is. */
enum ImportType: string implements HasLabel
{
    case Inventory = 'inventory';
    case Receipts = 'receipts';

    public function getLabel(): string
    {
        return match ($this) {
            self::Inventory => 'Inventory',
            self::Receipts => 'Receipts',
        };
    }

    /**
     * The columns it can have, and what they can be called in the file. Capitals, spaces and signs don't matter.
     *
     * @return array<string, list<string>>
     */
    public function columns(): array
    {
        $item = [
            'item' => ['item', 'name'],
            'quantity' => ['qty', 'quantity'],
            'category' => ['category'],
            'unit' => ['unit'],
            'image_url' => ['imageurl', 'image'],
            'purchase_url' => ['purchaseurl', 'purchaseurls', 'purchaselink', 'purchaselinks'],
            'links' => ['links', 'link'],
        ];

        return match ($this) {
            self::Inventory => $item + [
                'location' => ['location'],
            ],
            self::Receipts => $item + [
                'store' => ['store'],
                'order_number' => ['ordernumber', 'order'],
                'date' => ['date', 'orderdate'],
                'cost' => ['cost', 'costeach', 'price'],
                'shipping' => ['shipping'],
                'tax' => ['tax'],
                'expected' => ['expected'],
                'tracking' => ['tracking', 'trackingnumber', 'trackingnumberorlink'],
                'package_type' => ['packagetype'],
                'size' => ['size', 'packagesize'],
                'type' => ['type'],
            ],
        };
    }

    /**
     * The columns a file can't do without.
     *
     * @return list<string>
     */
    public function requiredColumns(): array
    {
        return match ($this) {
            self::Inventory => ['item', 'location', 'quantity'],
            self::Receipts => ['store', 'date', 'item', 'quantity'],
        };
    }
}
