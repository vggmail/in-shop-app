<?php

namespace App\Http\Requests;

use App\Models\RestaurantTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route needs the tables.manage permission
    }

    public function rules(): array
    {
        return [
            // Orders find their table by this name, so it must be unique in the cafe
            'name' => ['required', 'string', 'max:'.RestaurantTable::NAME_MAX,
                Rule::unique('restaurant_tables', 'name')->whereNull('deleted_at')->ignore($this->route('table'))],
        ] + self::commonRules();
    }

    public static function commonRules(): array
    {
        return [
            'section' => 'required|string|max:'.RestaurantTable::SECTION_MAX,
            'seats' => 'required|integer|min:1|max:100',
            'is_active' => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'There is already a table with this name.'];
    }
}
