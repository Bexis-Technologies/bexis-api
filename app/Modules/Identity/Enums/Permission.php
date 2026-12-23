<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Every capability in the system, dot-namespaced by domain.
 *
 * These are seeded into spatie/laravel-permission by RoleSeeder and assigned to
 * roles via RoleName::permissions().
 *
 * Evaluation boundaries (multi-company membership architecture):
 * - Company permissions MUST be evaluated against the target company's active
 *   `CompanyMembership` via `CompanyPolicy`, `CompanyMembershipPolicy`,
 *   `$user->hasCompanyPermission($company, Permission::...)`, or the
 *   `company.permission:` route middleware — NEVER via global `$user->can('company.*')`
 *   or global Spatie `permission:` middleware.
 * - Candidate permissions are evaluated strictly against the user's own active
 *   `CandidateProfile` (`$user->candidateProfile?->hasPermission(Permission::...)`).
 * - Platform administration (`super_admin`) bypasses policies via `Gate::before`
 *   and uses platform-only `role:super_admin` route middleware.
 *
 * The string values ARE the identifiers stored in the `permissions` table, so
 * treat them as stable — renaming one is a data change, not just a code change.
 */
enum Permission: string
{
    // Company profile, intelligence, settings & ownership
    case CompanyView = 'company.view';
    case CompanyUpdate = 'company.update';
    case CompanySettings = 'company.settings';
    case CompanyIntelligenceView = 'company.intelligence.view';
    case CompanyIntelligenceUpdate = 'company.intelligence.update';
    case CompanyBillingManage = 'company.billing.manage';
    case CompanyOwnershipTransfer = 'company.ownership.transfer';

    // Team & access management
    case TeamView = 'team.view';
    case TeamInviteHrManager = 'team.invite.hr_manager';
    case TeamInviteRecruiter = 'team.invite.recruiter';
    case TeamInviteAdministrator = 'team.invite.administrator';
    case TeamInvitationsRevoke = 'team.invitations.revoke';
    case TeamRolesAssign = 'team.roles.assign';
    case TeamMembersRemove = 'team.members.remove';

    // Jobs
    case JobsView = 'jobs.view';
    case JobsCreate = 'jobs.create';
    case JobsUpdateDraft = 'jobs.update_draft';
    case JobsUpdate = 'jobs.update';
    case JobsPublish = 'jobs.publish';
    case JobsDelete = 'jobs.delete';

    // Applicants & hiring decisions
    case ApplicantsView = 'applicants.view';
    case ApplicantsReview = 'applicants.review';
    case ApplicantsManage = 'applicants.manage';
    case HiresRecommend = 'hires.recommend';
    case HiresDecide = 'hires.decide';

    // Assessments & evidence (company-side)
    case AssessmentsView = 'assessments.view';
    case AssessmentsManage = 'assessments.manage';
    case EvidenceView = 'evidence.view';
    case EvidenceReview = 'evidence.review';

    // Interviews
    case InterviewsView = 'interviews.view';
    case InterviewsSchedule = 'interviews.schedule';
    case InterviewsUpdate = 'interviews.update';
    case InterviewsFeedbackSubmit = 'interviews.feedback.submit';

    // Candidate self-service (strictly user_id-scoped via CandidateProfile; independent of company memberships)
    case CandidateProfileView = 'candidate.profile.view';
    case CandidateProfileUpdate = 'candidate.profile.update';
    case CandidateApplicationsView = 'candidate.applications.view';
    case CandidateApplicationsCreate = 'candidate.applications.create';
    case CandidateApplicationsWithdraw = 'candidate.applications.withdraw';
    case CandidateAssessmentsView = 'candidate.assessments.view';
    case CandidateAssessmentsTake = 'candidate.assessments.take';
    case CandidateEvidenceView = 'candidate.evidence.view';
    case CandidateEvidenceManage = 'candidate.evidence.manage';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
