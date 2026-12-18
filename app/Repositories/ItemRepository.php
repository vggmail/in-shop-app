<?php
namespace App\Repositories;
use App\Models\Item;
use App\Services\Menu\OptionSync;
use Illuminate\Support\Facades\DB;

class ItemRepository extends BaseRepository {
    public function __construct(Item $model, private OptionSync $options)
    {
        parent::__construct($model);
    }

    /** Every item for the POS, in menu order: by category, then by item. */
    public function getAll() {
        return Item::withSellableOptions()->get()->sortBy(fn (Item $i) => [
            $i->category?->sort_order ?? PHP_INT_MAX, $i->category_id, $i->sort_order, $i->id,
        ])->values();
    }
    
    public function create(array $data): \Illuminate\Database\Eloquent\Model { 
        return DB::transaction(function() use ($data) {
            $item = Item::create($data); 

            if (!empty($data['image'])) {
                \App\Models\ItemImage::create([
                    'item_id' => $item->id,
                    'image_path' => $data['image'],
                    'thumbnail_path' => $data['thumbnail'] ?? null,
                    'is_feature' => true,
                    'sort_order' => 0
                ]);
            }

            $this->options->sync($item->variants(), $data['variants'] ?? []);
            $this->options->sync($item->extras(), $data['extras'] ?? []);
            $item->modifierGroups()->sync($data['modifier_group_ids'] ?? []);

            return $item;
        });
    }

    public function update(int $id, array $data): bool { 
        return \Illuminate\Support\Facades\DB::transaction(function() use ($id, $data) {
            
            $i = $this->find($id);
            if (!$i) {
                \Illuminate\Support\Facades\Log::error("Item ID: $id not found in repository update");
                return false;
            }
            
            $i->update($data); 
        
            if (isset($data['image'])) {
                // For future scope: mark all others as non-feature
                $i->images()->update(['is_feature' => false]);
                
                \App\Models\ItemImage::create([
                    'item_id' => $id,
                    'image_path' => $data['image'],
                    'thumbnail_path' => $data['thumbnail'] ?? null,
                    'is_feature' => true,
                    'sort_order' => 0
                ]);
            }

            // Only touched when sent, so a partial update cannot remove them
            if (isset($data['variants'])) {
                $this->options->sync($i->variants(), $data['variants']);
            }
            if (isset($data['extras'])) {
                $this->options->sync($i->extras(), $data['extras']);
            }
            if (isset($data['modifier_group_ids'])) {
                $i->modifierGroups()->sync($data['modifier_group_ids']);
            }
            return true;
        });
    }

    public function delete(int $id): bool { return $this->find($id)->delete(); }
}
