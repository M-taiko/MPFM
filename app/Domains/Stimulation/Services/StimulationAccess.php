<?php

namespace App\Domains\Stimulation\Services;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Models\PackageAssignment;
use App\Models\Department;
use App\Models\User;

/**
 * Who may do what in the Stimulation module.
 *
 * The four crew jobs reuse the package system's existing jobs (department appointment and/or active package
 * assignment): supervisor, operator, assistant_operator, helper — plus the department admin and super admin above them.
 */
class StimulationAccess
{
    public const CODE = 'STIMULATION';

    /** Higher number = more authority. "viewer" = office roles that may look but not touch. */
    public const RANK = ['viewer' => 0, 'helper' => 1, 'assistant_operator' => 2, 'operator' => 3, 'supervisor' => 4, 'admin' => 5];

    public const LABELS = [
        'admin' => 'Department admin',
        'supervisor' => 'Supervisor',
        'operator' => 'Operator',
        'assistant_operator' => 'Assistant',
        'helper' => 'Helper',
        'viewer' => 'Viewer',
    ];

    /** ability => minimum rank */
    private const ABILITIES = [
        'view' => 0,
        'record' => 2,           // enter readings / data (assistant and above)
        'operate' => 3,          // run an operation
        'manage_equipment' => 4, // equipment register, package equipment
        'approve' => 4,
        'manage_stock' => 4,     // chemicals catalogue, stock adjustments
        'administer' => 5,       // create packages, delete equipment
    ];

    public function department(): ?Department
    {
        return Department::active()->where('code', self::CODE)->first();
    }

    /** The user's authority from admin status, department appointment or office role. */
    public function departmentLevel(User $u): ?string
    {
        // Super admins and "full access" accounts act as department admins everywhere in the module.
        if ($u->isStrictAdmin() || $u->isFullAccess()) {
            return 'admin';
        }
        $dept = $this->department();
        if (! $dept) {
            return null;
        }
        $level = null;
        $job = $u->appointments()->where('department_id', $dept->id)->value('job');
        if ($job) {
            $level = match ($job) {
                'department_admin' => 'admin',
                'supervisor', 'operator', 'assistant_operator', 'helper' => $job,
                default => 'helper', // coordinator: may follow the work, nothing more
            };
        }
        if ($level === null && $u->hasAnyRole(config('operations.office_roles', []))) {
            $level = 'viewer';
        }

        return $level;
    }

    /** The user's job on a package right now (null when not on its crew). */
    public function packageLevel(User $u, EquipmentPackage $p): ?string
    {
        return PackageAssignment::where('equipment_package_id', $p->id)->where('user_id', $u->id)
            ->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->get()->sortByDesc(fn ($a) => self::RANK[$a->job] ?? 0)->first()?->job;
    }

    /** Highest job among the user's active crew assignments on stimulation packages. */
    private function anyAssignmentLevel(User $u): ?string
    {
        return PackageAssignment::where('user_id', $u->id)
            ->whereHas('package.department', fn ($q) => $q->where('code', self::CODE)->where('is_active', true))
            ->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->get()->sortByDesc(fn ($a) => self::RANK[$a->job] ?? 0)->first()?->job;
    }

    /** Effective level; with a package, only crew duty on that package counts besides department-wide authority. */
    public function level(User $u, ?EquipmentPackage $package = null): ?string
    {
        $levels = [$this->departmentLevel($u), $package ? $this->packageLevel($u, $package) : $this->anyAssignmentLevel($u)];
        $levels = array_values(array_filter($levels, fn ($l) => $l !== null && isset(self::RANK[$l])));
        if (! $levels) {
            return null;
        }
        usort($levels, fn ($a, $b) => self::RANK[$b] <=> self::RANK[$a]);

        return $levels[0];
    }

    public function can(User $u, string $ability, ?EquipmentPackage $package = null): bool
    {
        $need = self::ABILITIES[$ability] ?? null;
        $level = $this->level($u, $package);

        return $need !== null && $level !== null && self::RANK[$level] >= $need;
    }

    public function label(?string $level): string
    {
        return self::LABELS[$level] ?? '—';
    }

    public function isStimulationPackage(EquipmentPackage $p): bool
    {
        return $p->department?->code === self::CODE;
    }
}
