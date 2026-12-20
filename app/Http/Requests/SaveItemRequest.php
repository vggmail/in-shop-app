<?php

namespace App\Http\Requests;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route needs the menu.manage permission
    }

    /** Rules of the item's own fields; the CSV import checks its rows with them too. */
    public static function fieldRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0|max:9999999',
            'mrp' => 'nullable|numeric|min:0|max:9999999',
            'description' => 'nullable|string|max:5000',
            'default_size' => 'nullable|string|max:255',
            'stock_quantity' => 'sometimes|required|integer',
            'low_stock_limit' => 'sometimes|required|integer',
            'is_available' => 'sometimes|required|boolean',
            'food_type' => ['nullable', Rule::in(array_keys(Item::FOOD_TYPES))],
            'tags' => 'nullable|array',
            'tags.*' => [Rule::in(array_keys(Item::TAGS))],
            'prep_minutes' => 'nullable|integer|min:0|max:600',
            'station' => ['sometimes', 'required', Rule::in(array_keys(Item::STATIONS))],
            'happy_hour' => 'sometimes|required|boolean',
            'gst_rate' => 'nullable|numeric|min:0|max:40',
            'available_from' => 'nullable|date_format:H:i,H:i:s',
            'available_until' => 'nullable|date_format:H:i,H:i:s',
        ] + self::optionRules('variants') + self::optionRules('extras');
    }

    private static function optionRules(string $list): array
    {
        return [
            $list => 'sometimes|array|max:50',
            "$list.*.id" => 'nullable|integer',
            "$list.*.name" => "nullable|string|max:255|required_with:$list.*.price",
            "$list.*.price" => 'nullable|numeric|min:0|max:9999999',
            "$list.*.is_available" => 'sometimes|boolean',
        ];
    }

    public function rules(): array
    {
        return self::fieldRules() + [
            'category_id' => ['required', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'image' => 'nullable|image|max:2048',
            'modifier_group_ids' => 'sometimes|array|max:50',
            'modifier_group_ids.*' => ['integer', 'distinct', Rule::exists('modifier_groups', 'id')->whereNull('deleted_at')],
        ];
    }

    public function attributes(): array
    {
        return [
            'category_id' => 'category', 'mrp' => 'MRP', 'gst_rate' => 'GST rate',
            'variants.*.name' => 'size name', 'variants.*.price' => 'size price',
            'extras.*.name' => 'extra name', 'extras.*.price' => 'extra price',
        ];
    }

    public function messages(): array
    {
        return ['required_with' => 'Every size and extra needs a name.'];
    }

    /** Browsers send nothing for an emptied list or unticked boxes: here that means "none". */
    protected function prepareForValidation(): void
    {
        if ($this->boolean('options_submitted')) {
            foreach (['variants', 'extras', 'tags', 'modifier_group_ids'] as $list) {
                if (! $this->has($list)) {
                    $this->merge([$list => []]);
                }
            }
        }
    }
}
