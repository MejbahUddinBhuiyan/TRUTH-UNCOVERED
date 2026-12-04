<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * Trust Score administrators. Set only via `php artisan trust:make-admin`.
     */
    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function offlineDrafts(): HasMany
    {
        return $this->hasMany(OfflineDraft::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }
}
