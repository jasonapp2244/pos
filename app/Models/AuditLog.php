<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject', 'meta', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Friendly label, icon and colour tone for each action, used by the dashboard and audit log. */
    public const ACTIONS = [
        'login' => ['Signed in', 'ti-login', 'success'],
        'logout' => ['Signed out', 'ti-logout', 'dark'],
        'login.failed' => ['Failed sign-in', 'ti-lock-x', 'danger'],
        'login.throttled' => ['Sign-in blocked (too many tries)', 'ti-shield-x', 'danger'],
        'account.password_changed' => ['Changed own password', 'ti-key', 'info'],
        'user.created' => ['Created user', 'ti-user-plus', 'brand'],
        'user.updated' => ['Updated user', 'ti-user-edit', 'info'],
        'user.activated' => ['Enabled user', 'ti-user-check', 'success'],
        'user.deactivated' => ['Disabled user', 'ti-user-off', 'warning'],
        'user.deleted' => ['Deleted user', 'ti-user-x', 'danger'],
        'user.link_regenerated' => ['New private link', 'ti-link', 'purple'],
        'calculator.updated' => ['Calculator saved', 'ti-calculator', 'brand'],
        'calculator.restored' => ['Version restored', 'ti-history', 'purple'],
        'calculator.reset' => ['Reset to original', 'ti-rotate', 'warning'],
        'branding.updated' => ['Branding changed', 'ti-palette', 'info'],
        'demo.created' => ['Demo account ready', 'ti-flask', 'warning'],
        'demo.removed' => ['Demo accounts removed', 'ti-trash', 'danger'],
        'record.saved' => ['Saved a month', 'ti-device-floppy', 'success'],
        'record.deleted' => ['Deleted a saved month', 'ti-file-x', 'danger'],
        'records.exported' => ['Exported records', 'ti-file-download', 'info'],
    ];

    /** @return array{0:string,1:string,2:string} [label, icon, tone] */
    public function presentation(): array
    {
        return self::ACTIONS[$this->action] ?? [ucfirst(str_replace(['.', '_'], ' ', $this->action)), 'ti-point', 'dark'];
    }

    public static function record(string $action, ?string $subject = null, array $meta = [], ?User $user = null): self
    {
        $request = request();

        return self::create([
            'user_id' => ($user ?? $request->user())?->id,
            'action' => $action,
            'subject' => $subject,
            'meta' => $meta ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
    }
}
