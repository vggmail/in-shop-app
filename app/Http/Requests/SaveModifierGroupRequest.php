<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveModifierGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route needs the menu.manage permission
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'min_select' => 'required|integer|min:0|max:50',
            'max_select' => 'nullable|integer|min:1|max:50|gte:min_select',
            'options' => 'required|array|min:1|max:50',
            'options.*.id' => 'nullable|integer',
            'options.*.name' => 'required|string|max:255|distinct:ignore_case',
            'options.*.price' => 'nullable|numeric|min:0|max:9999999',
            'options.*.is_available' => 'sometimes|boolean',
            'item_ids' => 'array|max:5000',
            'item_ids.*' => ['integer', Rule::exists('items', 'id')->whereNull('deleted_at')],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $options = is_array($this->options) ? count($this->options) : 0;
            if ($options && is_numeric($this->min_select) && $this->min_select > $options) {
                $validator->errors()->add('min_select', "Customers must choose {$this->min_select}, but there are only $options options.");
            }
        }];
    }

    public function messages(): array
    {
        return [
            'options.required' => 'Add at least one option.',
            'options.*.name.required' => 'Every option needs a name.',
            'options.*.name.distinct' => 'Two options have the same name.',
            'max_select.gte' => 'The maximum cannot be lower than the minimum.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Rows left completely empty are not options; no ticked item means "no items"
        $rows = is_array($this->options) ? $this->options : [];
        $this->merge([
            'options' => array_values(array_filter($rows, fn ($r) => is_array($r)
                && trim(($r['name'] ?? '').($r['price'] ?? '').($r['id'] ?? '')) !== '')),
            'item_ids' => $this->item_ids ?? [],
        ]);
    }
}
