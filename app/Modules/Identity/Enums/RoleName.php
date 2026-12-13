<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Company-scoped roles, plus the platform-level SuperAdmin. Roles are NOT
 * per-company: every company sees the same list, and a user's company scope
 * comes from `users.company_id`.
 *
 * This enum is the single source of truth. We adopted spatie/laravel-permission
 * for storage and checking, but the *policy* — which role exists and which
 * capabilities it receives (permissions() below) — stays here in versioned,
 * reviewable code rather than being hand-typed into the database. RoleSeeder
 * reads this enum and pushes it into Spatie.
 */
enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case CompanyOwner = 'company_owner';
    case HrManager = 'hr_manager';
    case Recruiter = 'recruiter';
    case Administrator = 'administrator';

    /**
     * Human-readable label for dropdowns and transactional emails.
     */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Bexis Admin',
            self::CompanyOwner => 'Founder',
            self::HrManager => 'HR Manager',
            self::Recruiter => 'Recruiter',
            self::Administrator => 'Administrator',
        };
    }

    /**
     * Roles that may be handed out through a team invitation at all.
     *
     * Excludes SuperAdmin (Bexis staff only) and CompanyOwner (transferring
     * ownership is its own audited action, never a side effect of an invite).
     *
     * Whether a *specific* user may invite a given role is a permission check
     * (team.invite.*), not this list — this only bounds the universe of
     * invitable roles, e.g. for validating the `role` field on the request.
     *
     * @return list<self>
     */
    public static function invitable(): array
    {
        return [
            self::HrManager,
            self::Recruiter,
            self::Administrator,
        ];
    }

    /**
     * The permissions this role is granted, applied by RoleSeeder.
     *
     * SuperAdmin returns [] on purpose: it is a platform account with no
     * company, so rather than attach every permission we grant it blanket
     * access with a Gate::before() bypass (added when we build the admin slice).
     *
     * Permissions beyond stage 3 (jobs.*, hires.*, applicants.*, interviews.*)
     * are declared here so the map is complete for hand-off, but nothing
     * enforces them until each feature slice is built.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [],

            self::CompanyOwner => [
                Permission::CompanyView,
                Permission::CompanyUpdate,
                Permission::CompanySettings,
                Permission::TeamInviteHrManager,
                Permission::TeamInviteRecruiter,
                Permission::TeamInviteAdministrator,
                Permission::TeamRolesAssign,
                Permission::AccountResetPassword,
                Permission::JobsCreate,
                Permission::JobsView,
                Permission::HiresRecommend,
                Permission::HiresDecide,
                Permission::ApplicantsManage,
                Permission::InterviewsSchedule,

                // the founder can reset the password of any user in the company.
            ],

            self::HrManager => [
                Permission::CompanyView,
                Permission::CompanyUpdate,
                Permission::CompanySettings,
                Permission::TeamInviteHrManager,
                Permission::TeamInviteRecruiter,
                Permission::TeamInviteAdministrator,
                Permission::TeamRolesAssign,
                Permission::AccountResetPassword,
                Permission::JobsCreate,
                Permission::JobsView,
                Permission::HiresDecide,
                Permission::ApplicantsManage,
                Permission::InterviewsSchedule,
            ],

            self::Recruiter => [
                Permission::JobsCreate,
                Permission::JobsView,
                Permission::HiresRecommend,
            ],

            self::Administrator => [
                Permission::ApplicantsManage,
                Permission::InterviewsSchedule,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
