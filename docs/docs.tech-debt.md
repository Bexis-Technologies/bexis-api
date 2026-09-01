# Tech Debt

## Business logic living in models (PR #1 review, item 2)
Kept on models for now because the Actions that should own it don't exist yet,
and the register slice depends on the readers. To be relocated per slice:

| Method | Model | Moves to | When (slice) |
|---|---|---|---|
| markEmailAsVerified() | User | VerifyEmailAction | email-verification |
| markConsumed(), isUsable() | EmailVerificationToken | VerifyEmailAction | email-verification |
| isPending() | TeamInvitation | AcceptInvitationAction | team-invitations |
| isVerified(), hasCompletedOnboarding(), canOperate() | Company | Company policy / onboarding Action | company-onboarding |
| isSuperAdmin(), hasVerifiedEmail(), hasPassword() | User | Gate/policy or keep as accessors | admin / auth |