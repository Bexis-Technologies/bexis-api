{{-- <!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>You're on the Bexis waitlist</title>
</head>
<body style="margin: 0; padding: 24px; background: #f8fafc; font-family: Arial, Helvetica, sans-serif; color: #1f2937; line-height: 1.6;">
    <div style="max-width: 480px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 32px;">
        <h1 style="font-size: 20px; margin: 0 0 8px;">You're on the list, {{ $name }} 🎉</h1>

        <p style="margin: 0 0 16px;">
            Thanks for joining the Bexis waitlist. We're building hiring that goes
            beyond the résumé, and you'll be among the first to know when we launch.
        </p>

        @if ($isEmployer)
            <p style="margin: 0 0 16px;">
                As an early team, you'll get priority access to evaluate candidates
                through real evidence experience, work samples, and role fit.
            </p>
        @else
            <p style="margin: 0 0 16px;">
                As an early candidate, you'll get to build a profile that showcases
                what you can actually do — not just what fits on one page.
            </p>
        @endif

        <p style="color: #6b7280; font-size: 13px; margin: 24px 0 0;">
            No spam, ever. If you didn't sign up for this, you can safely ignore this email.
        </p>
    </div>
</body>
</html> --}}

<x-mail::message>
# You're on the list, {{ $name }} 🎉

Thanks for joining the Bexis waitlist. We're building hiring that goes beyond the résumé, and you'll be among the first to know when we launch.

@if ($isEmployer)
As an early team, you'll get priority access to evaluate candidates through real evidence experience, work samples, and role fit.
@else
As an early candidate, you'll get to build a profile that showcases what you can actually do — not just what fits on one page.
@endif

Thanks,<br>
{{ config('app.name') }}

<small>No spam, ever. If you didn't sign up for this, you can safely ignore this email.</small>
</x-mail::message>