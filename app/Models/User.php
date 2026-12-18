<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, HasRoles;

    /**
     * Spatie guard. Users always authenticate through the "web" guard.
     */
    protected $guard_name = 'web';

    protected static function booted(): void
    {
        // role_id stays the single source of truth (one role per user, as in the
        // Users screen); keep Spatie's model_has_roles in step with it.
        static::saved(function (User $user) {
            if (! $user->wasRecentlyCreated && ! $user->wasChanged('role_id')) {
                return;
            }

            // Spatie looks roles up on the *default* connection. When a user is
            // saved on another one (e.g. User::on('tenant') while provisioning a
            // new cafe from the central app), resolve roles in the user's own DB.
            $previous = DB::getDefaultConnection();
            $connection = $user->getConnectionName() ?: $previous;
            DB::setDefaultConnection($connection);

            try {
                $user->syncRoles($user->role_id ? [(int) $user->role_id] : []);
            } finally {
                DB::setDefaultConnection($previous);
            }
        });
    }

    public function role() { return $this->belongsTo(Role::class); }
    public function isSuperAdmin() { return $this->role && $this->role->name === 'Super Admin'; }
    public function isAdmin() { 
        return $this->role && ($this->role->name === 'Admin' || $this->role->name === 'Super Admin'); 
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'role_id',
        'phone',
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];
}
