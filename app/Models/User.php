<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use App\Notifications\ResetPasswordNotification;
use App\Models\Customer;


class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable,HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'address',
        'telephone',
        'password',
        'user_type',
        'hr_employee_id',
        'hr_preferred_email',
        'position',
        'process',
        'regional',
        'is_active',
        'synced_from_hr_at',
        'theme_mode',
        'two_factor_enabled',
    ];
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordNotification($token));
    }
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
        'is_active' => 'boolean',
        'synced_from_hr_at' => 'datetime',
        'two_factor_enabled' => 'boolean',
    ];

    public function isWarehouseOnly(): bool
    {
        return $this->hasRole('BODEGA') && $this->getRoleNames()->count() === 1;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasAnyRole(['SUPERADMIN', 'SUPER_ADMIN']);
    }

    public function requiresTwoFactorAuthentication(): bool
    {
        return (bool) config('auth.two_factor_enabled', true)
            && (bool) $this->two_factor_enabled;
    }

    public function isSupplyAdmin(): bool
    {
        return $this->hasRole('PROVEEDURIA_ADMIN') || $this->can('supplies.admin');
    }

    public function isSupplyAdminOnly(): bool
    {
        return $this->hasRole('PROVEEDURIA_ADMIN')
            && !$this->isSuperAdmin()
            && $this->hasOnlySupplyRoles();
    }

    public function isSupplyRequesterOnly(): bool
    {
        return $this->hasRole('PROVEEDURIA_USUARIO')
            && !$this->isSupplyAdmin()
            && !$this->isSuperAdmin()
            && $this->hasOnlySupplyRoles();
    }

    public function isPrecintoRegionalOnly(): bool
    {
        return !$this->isSuperAdmin()
            && $this->can('precintos.salida_regional')
            && !$this->can('precintos.registrar')
            && !$this->can('precintos.administrar');
    }

    /**
     * Precintos administrators are scoped to that module and do not use a
     * customer context because their work is regional, not customer-based.
     */
    public function isPrecintoAdminOnly(): bool
    {
        if ($this->isSuperAdmin()) {
            return false;
        }

        return $this->getRoleNames()
            ->map(fn (string $role): string => strtoupper((string) preg_replace('/[^A-Z0-9]+/', '_', $role)))
            ->contains('PRECINTOS_ADMIN');
    }

    /**
     * A user with one or more Proveeduria roles must not inherit navigation
     * to unrelated modules merely because the operational roles are combined.
     */
    public function hasOnlySupplyRoles(): bool
    {
        $roles = $this->getRoleNames();

        return $roles->isNotEmpty()
            && $roles->every(fn (string $role): bool => str_starts_with($role, 'PROVEEDURIA_'));
    }

    public function customerAccesses()
    {
        return $this->belongsToMany(
            Customer::class,
            'customer_user_accesses',
            'user_id',
            'customer_id',
            'id',
            'customer_id'
        )->withTimestamps();
    }
    
}
