<?php

namespace App\Models;

use App\Models\Concerns\HasMenuOrder;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** A table guests sit at. Occupied is never stored: it follows from its open orders. */
class RestaurantTable extends Model
{
    use HasMenuOrder, LogsActivity, SoftDeletes;

    public const NAME_MAX = 30;
    public const SECTION_MAX = 60;

    protected $fillable = ['name', 'section', 'seats', 'is_active', 'reserved_at', 'reserved_for', 'sort_order'];

    protected $hidden = ['qr_token'];

    public function activityName(): ?string
    {
        return $this->label;
    }

    protected $casts = ['seats' => 'integer', 'is_active' => 'boolean', 'reserved_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn (self $table) => $table->qr_token ??= self::newToken());
    }

    /** Unguessable (36^20), and lower case because MySQL compares without case. */
    public static function newToken(): string
    {
        return Str::lower(Str::random(20));
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'table_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The table a typed number means: its exact name, or the same number written
     * differently ("02" for "2").
     */
    public static function findByName(?string $name): ?self
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $names = [$name];
        if (ctype_digit($name)) {
            $names[] = ltrim($name, '0') ?: '0';
        }

        return static::active()->whereIn('name', $names)->ordered()->get()->sortBy(fn ($t) => $t->name !== $name)->first();
    }

    public static function findByToken(?string $token): ?self
    {
        return $token ? static::active()->where('qr_token', $token)->first() : null;
    }

    public function getIsReservedAttribute(): bool
    {
        return $this->reserved_at !== null;
    }

    /** "Table 5", but "Window 2" stays as it is. */
    public static function label(string $name): string
    {
        return preg_match('/^\d/', $name) ? "Table $name" : $name;
    }

    public function getLabelAttribute(): string
    {
        return self::label($this->name);
    }

    /** The link in the QR code; on the host of this cafe, so it can only open this cafe. */
    public function getQrUrlAttribute(): string
    {
        return route('table.scan', $this->qr_token);
    }
}
