<?php

namespace App\Services\Menu;

use App\Http\Requests\SaveItemRequest;
use App\Models\Category;
use App\Models\Item;
use App\Repositories\ItemRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The menu as a CSV file. A row with an id updates that item, a row without
 * one adds a new item, so a file can be exported, edited and sent back.
 * Only columns that are in the file are changed.
 */
class ItemCsv
{
    public const COLUMNS = [
        'id', 'category_name', 'name', 'description', 'default_size', 'price', 'mrp', 'stock_quantity',
        'low_stock_limit', 'is_available', 'food_type', 'tags', 'prep_minutes', 'station',
        'available_from', 'available_until', 'happy_hour', 'gst_rate', 'variants', 'extras',
    ];

    /** Columns whose empty cell means "leave as it is" (they cannot be empty). */
    private const KEEP_WHEN_EMPTY = ['price', 'stock_quantity', 'low_stock_limit', 'is_available', 'station', 'happy_hour'];

    public function __construct(private ItemRepository $items)
    {
    }

    /** @param resource $out */
    public function write($out, iterable $items): void
    {
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ and Hindi names correctly
        fputcsv($out, self::COLUMNS);
        foreach ($items as $item) {
            fputcsv($out, array_map([$this, 'safeCell'], [
                $item->id, $item->category?->name, $item->name, $item->description, $item->default_size,
                $item->price, $item->mrp, $item->stock_quantity, $item->low_stock_limit, (int) $item->is_available,
                $item->food_type, implode('|', $item->tags ?? []), $item->prep_minutes, $item->station,
                substr((string) $item->available_from, 0, 5), substr((string) $item->available_until, 0, 5),
                (int) $item->happy_hour, $item->gst_rate,
                $this->joinOptions($item->variants), $this->joinOptions($item->extras),
            ]));
        }
    }

    /**
     * @return array{created:int, updated:int, errors:string[]} a wrong row is reported and skipped
     */
    public function import(string $path): array
    {
        $result = ['created' => 0, 'updated' => 0, 'errors' => []];
        $file = fopen($path, 'r');

        try {
            $header = array_map(
                fn ($h) => Str::lower(trim(preg_replace('/[\x00-\x1F\x80-\xFF]/', '', (string) $h))),
                fgetcsv($file) ?: []
            );
            if (! in_array('name', $header, true) && ! in_array('id', $header, true)) {
                $result['errors'][] = 'The first line must hold the column names (see the sample file).';

                return $result;
            }

            for ($line = 2; ($cells = fgetcsv($file)) !== false; $line++) {
                if (trim(implode('', $cells)) === '') {
                    continue;
                }
                if (count($cells) !== count($header)) {
                    $result['errors'][] = "Line $line: ".count($cells).' columns instead of '.count($header).'.';

                    continue;
                }
                $error = $this->importRow(array_combine($header, array_map([$this, 'cleanCell'], $cells)), $result);
                if ($error) {
                    $result['errors'][] = "Line $line: $error";
                }
            }
        } finally {
            fclose($file);
        }

        return $result;
    }

    private function importRow(array $row, array &$result): ?string
    {
        $item = null;
        if (($row['id'] ?? '') !== '') {
            $item = ctype_digit($row['id']) ? Item::find((int) $row['id']) : null;
            if (! $item) {
                return "no item with id {$row['id']}.";
            }
        }

        $data = $this->parse($row);
        if ($item) {
            $data += ['name' => $item->name, 'price' => $item->price];
        } elseif (! isset($data['food_type'])) {
            $data['food_type'] = FoodTypeGuess::for($row['name'] ?? '', $row['category_name'] ?? null);
        }
        $check = Validator::make($data, SaveItemRequest::fieldRules());
        if ($check->fails()) {
            return implode(' ', $check->errors()->all());
        }

        $category = $row['category_name'] ?? '';
        if (! $item && $category === '') {
            return 'category_name is missing.';
        }

        DB::transaction(function () use ($item, $data, $category, &$result) {
            // Names can repeat under different parents: an unchanged name keeps the category
            if ($category !== '' && $category !== $item?->category?->name) {
                $data['category_id'] = (Category::where('name', $category)->ordered()->first()
                    ?? Category::create(['name' => $category, 'is_active' => 1]))->id;
            }
            if ($item) {
                $this->items->update($item->id, $data);
                $result['updated']++;
            } else {
                $this->items->create($data);
                $result['created']++;
            }
        });

        return null;
    }

    /** CSV text => the same data the item form sends. */
    private function parse(array $row): array
    {
        $data = [];
        foreach (array_diff(self::COLUMNS, ['id', 'category_name']) as $column) {
            if (! array_key_exists($column, $row)) {
                continue;
            }
            $value = $row[$column];
            if ($value === '' && in_array($column, self::KEEP_WHEN_EMPTY, true)) {
                continue;
            }
            $data[$column] = match ($column) {
                'variants', 'extras' => $this->splitOptions($value),
                'tags' => array_values(array_filter(array_map(fn ($t) => Str::snake(Str::lower(trim($t))), explode('|', $value)))),
                'is_available', 'happy_hour' => match (Str::lower($value)) {
                    'yes', 'true', 'y' => 1,
                    'no', 'false', 'n' => 0,
                    default => $value,
                },
                'food_type' => $value === '' ? null : str_replace(['-', ' '], '_', Str::lower($value)),
                'station' => Str::lower($value),
                // Excel turns 08:00 into 8:00
                'available_from', 'available_until' => $value === '' ? null : preg_replace('/^(\d):/', '0$1:', $value),
                default => $value === '' ? null : $value,
            };
        }

        return $data;
    }

    private function joinOptions(iterable $options): string
    {
        return collect($options)->map(fn ($o) => str_replace('|', '/', $o->name).':'.$o->price)->join('|');
    }

    /** "Large:150|Half : Half:80" - the price is what follows the last colon. */
    private function splitOptions(string $text): array
    {
        $options = [];
        foreach (array_filter(array_map('trim', explode('|', $text))) as $part) {
            $colon = strrpos($part, ':');
            $price = $colon === false ? '' : trim(substr($part, $colon + 1));
            $options[] = [
                'name' => $colon === false ? $part : trim(substr($part, 0, $colon)),
                'price' => $price === '' ? 0 : $price,
            ];
        }

        return $options;
    }

    /** A cell starting with = + - @ would run as a formula in Excel. */
    private function safeCell(mixed $value): string
    {
        $value = (string) $value;

        return ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function cleanCell(?string $value): string
    {
        return preg_replace("/^'(?=[=+\-@])/", '', trim((string) $value));
    }
}
