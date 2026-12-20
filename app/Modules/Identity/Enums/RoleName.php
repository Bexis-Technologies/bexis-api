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
    case Administrator = 'administrator';
    case HrManager = 'hr_manager';
    case Recruiter = 'recruiter';
    case Candidate = 'candidate';

    /**
     * Human-readable label for dropdowns and transactional emails.
     */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Bexis Admin',
            self::CompanyOwner => 'Founder',
            self::Administrator => 'Administrator',
            self::HrManager => 'HR Manager',
            self::Recruiter => 'Recruiter',
            self::Candidate => 'Candidate',
        };
    }

    /**
     * Roles attached to a company tenant (`users.company_id !== null`).
     *
     * @return list<self>
     */
    public static function companyRoles(): array
    {
        return [
            self::CompanyOwner,
            self::Administrator,
            self::HrManager,
            self::Recruiter,
        ];
    }

    public function isCompanyRole(): bool
    {
        return in_array($this, self::companyRoles(), true);
    }

    /**
     * Roles that may be handed out through a team invitation at all.
     *
     * Excludes SuperAdmin (Bexis staff only), CompanyOwner (transferring
     * ownership is its own audited action, never a side effect of an invite),
     * and Candidate (self-registered, never attached to a company tenant).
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
     * Roles a non-owner (e.g. Administrator) may assign via team.roles.assign.
     *
     * Enforces privilege ceiling: only a Founder may promote/invite
     * Administrators or transfer CompanyOwner status.
     *
     * @return list<self>
     */
    public static function assignableByNonOwner(): array
    {
        return [
            self::HrManager,
            self::Recruiter,
        ];
    }

    /**
     * The permissions this role is granted, applied by RoleSeeder.
     *
     * SuperAdmin returns [] on purpose: it is a platform account with no
     * company, so rather than attach every permission we grant it blanket
     * access with a Gate::before() bypass in IdentityServiceProvider.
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
                Permission::CompanyIntelligenceView,
                Permission::CompanyIntelligenceUpdate,
                Permission::CompanyBillingManage,
                Permission::CompanyOwnershipTransfer,
                Permission::TeamView,
                Permission::TeamInviteAdministrator,
                Permission::TeamInviteHrManager,
                Permission::TeamInviteRecruiter,
                Permission::TeamInvitationsRevoke,
                Permission::TeamRolesAssign,
                Permission::TeamMembersRemove,
                Permission::AccountResetPassword,
                Permission::JobsView,
                Permission::JobsCreate,
                Permission::JobsUpdateDraft,
                Permission::JobsUpdate,
                Permission::JobsPublish,
                Permission::JobsDelete,
                Permission::ApplicantsView,
                Permission::ApplicantsReview,
                Permission::ApplicantsManage,
                Permission::AssessmentsView,
                Permission::AssessmentsManage,
                Permission::EvidenceView,
                Permission::EvidenceReview,
                Permission::InterviewsView,
                Permission::InterviewsSchedule,
                Permission::InterviewsUpdate,
                Permission::InterviewsFeedbackSubmit,
                Permission::HiresRecommend,
                Permission::HiresDecide,
            ],

            self::Administrator => [
                Permission::CompanyView,
                Permission::CompanyUpdate,
                Permission::CompanySettings,
                Permission::CompanyIntelligenceView,
                Permission::CompanyIntelligenceUpdate,
                Permission::TeamView,
                Permission::TeamInviteHrManager,
                Permission::TeamInviteRecruiter,
                Permission::TeamInvitationsRevoke,
                Permission::TeamRolesAssign,
                Permission::TeamMembersRemove,
                Permission::AccountResetPassword,
                Permission::JobsView,
                Permission::ApplicantsView,
            ],

            self::HrManager => [
                Permission::CompanyView,
                Permission::CompanyIntelligenceView,
                Permission::CompanyIntelligenceUpdate,
                Permission::TeamView,
                Permission::TeamInviteRecruiter,
                Permission::JobsView,
                Permission::JobsCreate,
                Permission::JobsUpdateDraft,
                Permission::JobsUpdate,
                Permission::JobsPublish,
                Permission::JobsDelete,
                Permission::ApplicantsView,
                Permission::ApplicantsReview,
                Permission::ApplicantsManage,
                Permission::AssessmentsView,
                Permission::AssessmentsManage,
                Permission::EvidenceView,
                Permission::EvidenceReview,
                Permission::InterviewsView,
                Permission::InterviewsSchedule,
                Permission::InterviewsUpdate,
                Permission::InterviewsFeedbackSubmit,
                Permission::HiresRecommend,
                Permission::HiresDecide,
            ],

            self::Recruiter => [
                Permission::CompanyView,
                Permission::CompanyIntelligenceView,
                Permission::TeamView,
                Permission::JobsView,
                Permission::JobsCreate,
                Permission::JobsUpdateDraft,
                Permission::ApplicantsView,
                Permission::ApplicantsReview,
                Permission::AssessmentsView,
                Permission::EvidenceView,
                Permission::EvidenceReview,
                Permission::InterviewsView,
                Permission::InterviewsSchedule,
                Permission::InterviewsUpdate,
                Permission::InterviewsFeedbackSubmit,
                Permission::HiresRecommend,
            ],

            self::Candidate => [
                Permission::CandidateProfileView,
                Permission::CandidateProfileUpdate,
                Permission::CandidateApplicationsView,
                Permission::CandidateApplicationsCreate,
                Permission::CandidateApplicationsWithdraw,
                Permission::CandidateAssessmentsView,
                Permission::CandidateAssessmentsTake,
                Permission::CandidateEvidenceView,
                Permission::CandidateEvidenceManage,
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
