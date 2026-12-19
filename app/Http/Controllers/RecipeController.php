<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\Item;
use App\Services\Inventory\RecipeBook;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecipeController extends Controller
{
    public function index()
    {
        $items = Item::with('category', 'ingredients.ingredient')->orderBy('name', 'asc')->get();
        return view('admin.inventory.recipes.index', compact('items'));
    }

    public function edit(Item $item, RecipeBook $recipes)
    {
        $item->load('variants', 'extras', 'ingredients.ingredient');
        // A line of a deleted ingredient or size cannot be saved again (a deleted size would turn into "all sizes").
        $sizes = $item->variants->modelKeys();
        $item->setRelation('ingredients', $item->ingredients->filter(fn ($line) => $line->ingredient && (! $line->variant_id || in_array($line->variant_id, $sizes)))->values());

        return view('admin.inventory.recipes.edit', [
            'item' => $item,
            'ingredients' => Ingredient::orderBy('name', 'asc')->get(),
            'addons' => $recipes->addons($item),
            'addonRecipe' => $recipes->addonRecipe($item)->reject(fn ($line) => ! $line->ingredient || $line->ingredient->trashed())->values(),
        ]);
    }

    public function update(Request $request, Item $item, RecipeBook $recipes)
    {
        $ingredient = ['required', 'integer', Rule::exists('ingredients', 'id')->whereNull('deleted_at')];
        $data = $request->validate([
            'ingredients' => 'nullable|array|max:100',
            'ingredients.*.ingredient_id' => $ingredient,
            'ingredients.*.variant_id' => ['nullable', 'integer', Rule::exists('item_variants', 'id')->where('item_id', $item->id)->whereNull('deleted_at')],
            'ingredients.*.quantity' => 'required|numeric|min:0.001|max:999999',
            'addons' => 'nullable|array|max:200',
            'addons.*.addon' => ['required', Rule::in(array_keys($recipes->addons($item)))],
            'addons.*.ingredient_id' => $ingredient,
            'addons.*.quantity' => 'required|numeric|min:0.001|max:999999',
        ], [], [
            'ingredients.*.ingredient_id' => 'ingredient', 'ingredients.*.variant_id' => 'size', 'ingredients.*.quantity' => 'quantity',
            'addons.*.addon' => 'add-on', 'addons.*.ingredient_id' => 'ingredient', 'addons.*.quantity' => 'quantity',
        ]);

        $recipes->save($item, $data['ingredients'] ?? [], $data['addons'] ?? []);

        return redirect()->route('recipes.index')->with('success', 'Recipe updated successfully.');
    }
}
