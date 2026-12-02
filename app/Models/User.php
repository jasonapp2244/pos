<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_USER = 'user';

    /**
     * Only profile fields are mass assignable. role, is_active, is_demo and access_slug
     * are always set explicitly so a request can never escalate privileges.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'designation_key',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'access_slug',
    ];

    protected $attributes = [
        'role' => self::ROLE_USER,
        'is_active' => true,
        'is_demo' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->access_slug)) {
                $user->access_slug = self::newAccessSlug();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    public static function newAccessSlug(): string
    {
        do {
            $slug = Str::random(40);
        } while (self::where('access_slug', $slug)->exists());

        return $slug;
    }

    public function regenerateAccessSlug(): void
    {
        $this->access_slug = self::newAccessSlug();
        $this->save();
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Up to two initials for avatar badges, e.g. "Jordan Miller" → "JM". */
    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $letters = array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(array_filter($parts), 0, 2));

        return implode('', $letters) ?: '?';
    }

    /** Stable avatar colour class (c1–c5) so each person keeps the same colour. */
    public function avatarTone(): string
    {
        return 'c'.((crc32((string) $this->email) % 5) + 1);
    }

    public function calculators(): BelongsToMany
    {
        return $this->belongsToMany(Calculator::class);
    }

    public function accessUrl(): string
    {
        return route('portal.home', $this->access_slug);
    }

    public function scopeActiveAdmins(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_ADMIN)->where('is_active', true);
    }
}
