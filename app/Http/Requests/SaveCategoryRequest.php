<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route needs the menu.manage permission
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'parent_id' => [
                'nullable',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($this->wouldLoop((int) $value)) {
                        $fail('A category cannot be placed inside itself or its own subcategory.');
                    }
                },
            ],
            'image_file' => 'nullable|image|max:2048',
            'is_active' => 'boolean',
            'available_from' => 'nullable|date_format:H:i,H:i:s',
            'available_until' => 'nullable|date_format:H:i,H:i:s',
        ];
    }

    private function wouldLoop(int $parentId): bool
    {
        $id = (int) $this->route('category');
        $seen = [];
        while ($id && $parentId && ! isset($seen[$parentId])) {
            if ($parentId === $id) {
                return true;
            }
            $seen[$parentId] = true;
            $parentId = (int) Category::whereKey($parentId)->value('parent_id');
        }

        return false;
    }
}
