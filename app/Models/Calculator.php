<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Calculator extends Model
{
    public const KEYS = ['leadgen', 'closer'];

    protected $fillable = ['title'];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CalculatorVersion::class)->latest('id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Store the current state as a version row so it can be restored later.
     */
    public function snapshot(?User $by, ?string $note = null): CalculatorVersion
    {
        return $this->versions()->create([
            'title' => $this->title,
            'is_active' => $this->is_active,
            'config' => $this->config,
            'note' => $note,
            'changed_by' => $by?->id,
        ]);
    }
}
