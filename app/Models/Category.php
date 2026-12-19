<?php
namespace App\Models;
use App\Models\Concerns\HasMenuOrder;
use App\Models\Concerns\HasServingHours;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Category extends Model {
    use LogsActivity, SoftDeletes, HasServingHours, HasMenuOrder;
    protected $fillable = ["name", "slug", "parent_id", "image", "is_active", "sort_order", "available_from", "available_until"];

    protected static function boot() {
        parent::boot();
        static::saving(function($category) {
            if (empty($category->slug) || ($category->isDirty('name') && !$category->isDirty('slug'))) {
                $category->slug = \Illuminate\Support\Str::slug($category->name);
            }
            
            $slug = $category->slug;
            $originalSlug = $slug;
            $count = 1;
            while (static::withTrashed()->where('slug', $slug)->where('id', '!=', $category->id)->exists()) {
                $slug = $originalSlug . '-' . $count++;
            }
            $category->slug = $slug;
        });
    }

    public function parent() {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children() {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function items() {
        return $this->hasMany(Item::class);
    }

    /** Switched on and within serving hours, and so is its parent category. */
    public function scopeOnMenu(Builder $query, ?CarbonInterface $at = null): void {
        $query->where($this->qualifyColumn('is_active'), 1)->servedAt($at)->where(function ($q) use ($at) {
            $q->whereNull($this->qualifyColumn('parent_id'))
              ->orWhereHas('parent', fn ($p) => $p->where('is_active', 1)->servedAt($at));
        });
    }

    public function isOnMenu(?CarbonInterface $at = null): bool {
        if (! $this->is_active || ! $this->isServedAt($at)) {
            return false;
        }

        return $this->parent_id === null
            || ($this->parent && $this->parent->is_active && $this->parent->isServedAt($at));
    }

    public function getFullNameAttribute() {
        return $this->parent ? $this->parent->name . ' > ' . $this->name : $this->name;
    }
}
