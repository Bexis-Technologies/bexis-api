<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Every capability in the system, dot-namespaced by domain.
 *
 * These are seeded into spatie/laravel-permission by RoleSeeder and assigned to
 * roles via RoleName::permissions(). At the call site you check them with
 * $user->can('company.update') or the `can:` route middleware.
 *
 * The string values ARE the identifiers stored in the `permissions` table, so
 * treat them as stable — renaming one is a data change, not just a code change.
 */
enum Permission: string
{
    // Company profile & settings (stage 3)
    case CompanyView = 'company.view';
    case CompanyUpdate = 'company.update';
    case CompanySettings = 'company.settings';

    // Team management (stage 3)
    case TeamInviteHrManager = 'team.invite.hr_manager';
    case TeamInviteRecruiter = 'team.invite.recruiter';
    case TeamInviteAdministrator = 'team.invite.administrator';
    case TeamRolesAssign = 'team.roles.assign';
    case AccountResetPassword = 'account.reset_password';

    // Jobs (stages 5-6) — seeded now, no endpoint enforces them yet
    case JobsCreate = 'jobs.create';
    case JobsView = 'jobs.view';

    // Hiring decisions (stage 11) — seeded now, enforced later
    case HiresRecommend = 'hires.recommend';
    case HiresDecide = 'hires.decide';

    // Applicants & interviews (stages 7-8) — seeded now, enforced later
    case ApplicantsManage = 'applicants.manage';
    case InterviewsSchedule = 'interviews.schedule';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
