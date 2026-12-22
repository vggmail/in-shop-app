<?php
namespace App\Models;
use App\Models\Concerns\HasMenuOrder;
use App\Models\Concerns\HasServingHours;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Item extends Model {
    use LogsActivity, SoftDeletes, HasServingHours, HasMenuOrder;

    public const FOOD_TYPES = ['veg' => 'Veg', 'non_veg' => 'Non-Veg', 'egg' => 'Egg'];
    public const TAGS = ['bestseller' => 'Bestseller', 'new' => 'New', 'spicy' => 'Spicy', 'chef_special' => "Chef's Special"];
    public const STATIONS = ['kitchen' => 'Kitchen', 'bar' => 'Bar'];
    protected $fillable = ["category_id", "name", "slug", "description", "default_size", "image", "thumbnail", "price", "mrp", "is_available", "stock_quantity", "low_stock_limit",
        "food_type", "tags", "prep_minutes", "station", "sort_order", "available_from", "available_until", "gst_rate", "happy_hour"];

    protected $casts = ["tags" => "array", "happy_hour" => "boolean"];

    /** A new item is veg unless it says otherwise. */
    protected $attributes = ["food_type" => "veg"];

    protected static function boot() {
        parent::boot();
        static::saving(function($item) {
            if (empty($item->slug) || ($item->isDirty('name') && !$item->isDirty('slug'))) {
                $item->slug = \Illuminate\Support\Str::slug($item->name);
            }
            
            $slug = $item->slug;
            $originalSlug = $slug;
            $count = 1;
            while (static::withTrashed()->where('slug', $slug)->where('id', '!=', $item->id)->exists()) {
                $slug = $originalSlug . '-' . $count++;
            }
            $item->slug = $slug;
        });
    }

    public function isReallyAvailable() {
        return $this->is_available && $this->stock_quantity > 0;
    }

    /** Load category, sizes and extras for an order screen, without the sold-out options. */
    public function scopeWithSellableOptions(Builder $query): void {
        $query->with([
            'category', 'modifierGroups.options',
            'variants' => fn ($q) => $q->where('is_available', 1),
            'extras' => fn ($q) => $q->where('is_available', 1),
        ]);
    }

    /**
     * What a customer may see: switched on, within serving hours and in a
     * category that is itself on the menu. Stock is a separate question.
     */
    public function scopeOnMenu(Builder $query, ?CarbonInterface $at = null): void {
        $query->where($this->qualifyColumn('is_available'), 1)->servedAt($at)
            ->whereHas('category', fn ($c) => $c->onMenu($at));
    }

    public function isOnMenu(?CarbonInterface $at = null): bool {
        return $this->is_available && $this->isServedAt($at) && $this->category && $this->category->isOnMenu($at);
    }

    public function category() { return $this->belongsTo(Category::class); }
    public function variants() { return $this->hasMany(ItemVariant::class)->orderBy("sort_order")->orderBy("id"); }
    public function extras()
    {
        return $this->hasMany(ItemExtra::class)->orderBy("sort_order")->orderBy("id");
    }

    /** Shared add-on groups, in the order of the groups themselves. */
    public function modifierGroups()
    {
        return $this->belongsToMany(ModifierGroup::class)->ordered();
    }

    /** The groups as the order screens need them, without sold-out options. */
    public function modifierMenu(): array
    {
        return $this->modifierGroups->map(function (ModifierGroup $group) {
            $options = $group->options->where('is_available', true);

            return [
                'id' => $group->id, 'name' => $group->name, 'rule' => $group->rule_text,
                'min' => \App\Services\Menu\ModifierRules::minimum($group, $options->count()), 'max' => $group->max_select,
                'options' => $options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'price' => (float) $o->price])->values()->all(),
            ];
        })->filter(fn ($group) => $group['options'] !== [])->values()->all();
    }

    public function ingredients()
    {
        return $this->hasMany(ItemIngredient::class);
    }

    public function images() { return $this->hasMany(ItemImage::class)->orderBy('is_feature', 'desc')->orderBy('sort_order', 'asc'); }
    
    public function featureImage() {
        return $this->images()->where('is_feature', true)->first() ?: $this->images()->first();
    }

    public function getFeatureImageAttribute() {
        $feature = $this->featureImage();
        return $feature ? $feature->image_path : $this->image;
    }

    public function getFeatureThumbAttribute() {
        $feature = $this->featureImage();
        return $feature ? ($feature->thumbnail_path ?: $feature->image_path) : ($this->thumbnail ?: $this->image);
    }
}