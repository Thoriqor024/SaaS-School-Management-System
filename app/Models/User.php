<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasUuids;

    protected $fillable = [
        'school_id',
        'branch_id',
        'employee_id',
        'name',
        'email',
        'phone',
        'job_title',
        'avatar_color',
        'password',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles->contains('slug', $slug);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Staff (every role except super admin and school admin) can send reports.
     */
    public function canSubmitReports(): bool
    {
        return ! $this->isSuperAdmin() && ! $this->hasRole('school_admin');
    }

    /**
     * Super admins and school admins open the report management page.
     * Only super admins can write the response.
     */
    public function canManageReports(): bool
    {
        return $this->isSuperAdmin() || $this->hasRole('school_admin');
    }

    /**
     * Roles that work across the whole group instead of a single school.
     */
    public const GROUP_SCOPE_ROLES = ['super_admin', 'asset_manager', 'librarian', 'tu'];

    /**
     * Accounts that do not clock in: system admins, teachers, and students
     * (students never have a login account in this app).
     */
    public const ATTENDANCE_EXCLUDED_ROLES = ['super_admin', 'teacher'];

    /**
     * Whether the account may read and write records in every school.
     * Super admins always can; asset managers, librarians and TU staff are
     * group-wide so inventories, library and administrative records can be
     * maintained for any branch.
     */
    public function hasGroupScope(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->roles->contains(fn (Role $role) => in_array($role->slug, self::GROUP_SCOPE_ROLES, true));
    }

    /**
     * Whether this account is left out of the attendance module.
     */
    public function isExcludedFromAttendance(): bool
    {
        $excluded = $this->roles->contains(
            fn (Role $role) => in_array($role->slug, self::ATTENDANCE_EXCLUDED_ROLES, true)
        );

        return $excluded || $this->employee?->type === 'teacher';
    }

    public function roleNames(): Collection
    {
        return $this->roles->pluck('name');
    }

    /**
     * Flattened list of permission slugs granted through the user's roles.
     */
    public function permissionSlugs(): array
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles
                ->flatMap(fn (Role $role) => $role->relationLoaded('permissions')
                    ? $role->permissions->pluck('slug')
                    : $role->permissions()->pluck('slug'))
                ->unique()
                ->values()
                ->all();
        }

        return $this->roles()->with('permissions')->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->values()
            ->all();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->permissionSlugs(), true);
    }

    public function canAccessModule(string $module): bool
    {
        return $this->hasPermission($module.'.view') || $this->hasPermission($module.'.manage');
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));

        return strtoupper(substr($parts[0] ?? 'U', 0, 1).substr(end($parts) ?: '', 0, 1));
    }
}
