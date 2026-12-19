<?php

namespace App\Services\Menu;

use App\Models\Item;
use App\Models\ItemIngredient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ItemDuplicator
{
    /**
     * Copy an item with its sizes, extras, recipe and photos. The copy starts
     * switched off, so it is not sold before it has been checked.
     */
    public function duplicate(Item $item): Item
    {
        return DB::transaction(function () use ($item) {
            $copy = $item->replicate(['slug']);
            $copy->name = mb_substr($item->name, 0, 240).' (Copy)';
            $copy->is_available = 0;
            $copy->image = $this->copyFile($item->image);
            $copy->thumbnail = $this->copyFile($item->thumbnail);
            $copy->save();

            $variantIds = [];
            foreach ($item->variants as $variant) {
                $variantIds[$variant->id] = $copy->variants()->save($variant->replicate())->id;
            }
            foreach ($item->extras as $extra) {
                $copy->extras()->save($extra->replicate());
            }
            $copy->modifierGroups()->sync($item->modifierGroups->modelKeys());
            foreach (ItemIngredient::where('item_id', $item->id)->get() as $ingredient) {
                if ($ingredient->variant_id && ! isset($variantIds[$ingredient->variant_id])) {
                    continue; // recipe of a size that was removed
                }
                $line = $ingredient->replicate();
                $line->item_id = $copy->id;
                $line->variant_id = $variantIds[$ingredient->variant_id] ?? null;
                $line->save();
            }
            foreach ($item->images as $image) {
                // The main photo is already copied; point to the same new file
                $isMain = $image->image_path === $item->image;
                $new = $image->replicate();
                $new->image_path = $isMain ? $copy->image : $this->copyFile($image->image_path);
                $new->thumbnail_path = $isMain ? $copy->thumbnail : $this->copyFile($image->thumbnail_path);
                if ($new->image_path) {
                    $copy->images()->save($new);
                }
            }

            return $copy;
        });
    }

    /** Own file per item: replacing one item's photo deletes the old file. */
    private function copyFile(?string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path)) {
            return null;
        }
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $new = trim(dirname($path), './').'/'.uniqid('copy_', true).($extension ? '.'.$extension : '');

        return $disk->copy($path, $new) ? $new : null;
    }
}
