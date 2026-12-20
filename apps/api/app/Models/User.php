<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property list<array{key: string, hidden: bool, size: 'small'|'large'}>|null $today_layout
 * @property array<string, array{level: string, approvals: array<string, bool>}>|null $mcp_module_permissions
 */
#[Fillable(['name', 'email', 'password', 'language', 'number_locale', 'default_currency', 'currency_display', 'monthly_digest_enabled'])]
#[Hidden(['password', 'remember_token', 'today_layout'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::lower(trim($value)),
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'ai_context_enabled' => 'boolean',
            'reminder_email_enabled' => 'boolean',
            'monthly_digest_enabled' => 'boolean',
            'reminder_lead_days' => 'integer',
            'reminder_sources' => 'array',
            'notification_preferences' => 'array',
            'mcp_module_permissions' => 'array',
            'today_layout' => 'array',
            'onboarding_dismissed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return HasMany<ModuleUserPermission, $this> */
    public function modulePermissions(): HasMany
    {
        return $this->hasMany(ModuleUserPermission::class);
    }
}
