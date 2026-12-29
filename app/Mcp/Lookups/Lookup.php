<?php

namespace App\Mcp\Lookups;

use App\Mcp\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Something that Claude can look up. It never changes anything. */
abstract class Lookup extends Action
{
    private const PER_PAGE = 100;

    /** @return array<string, mixed> */
    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'openWorldHint' => false];
    }

    /**
     * Finds each word of what was searched for, in any order and in any of the columns.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $columns
     */
    protected function search(Builder $query, ?string $text, array $columns): void
    {
        foreach (preg_split('/\s+/', $text ?? '', flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->whereAny($columns, 'like', "%{$word}%");
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $present
     * @return array<string, mixed>
     */
    protected function page(Builder $query, ?int $page, callable $present): array
    {
        $results = $query->paginate(self::PER_PAGE, page: $page ?? 1);

        return [
            'total' => $results->total(),
            'page' => $results->currentPage(),
            'pages' => $results->lastPage(),
            'results' => array_map($present, $results->items()),
        ];
    }
}
