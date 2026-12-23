<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify your email</title>
</head>
<body style="margin: 0; padding: 24px; background: #f8fafc; font-family: Arial, Helvetica, sans-serif; color: #1f2937; line-height: 1.6;">
    <div style="max-width: 480px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 32px;">
        <h1 style="font-size: 20px; margin: 0 0 8px;">Confirm your email</h1>

        <p style="margin: 0 0 16px;">Use this code to verify your Bexis account:</p>

        <p style="font-size: 34px; font-weight: bold; letter-spacing: 8px; text-align: center; margin: 24px 0; color: #1d4ed8;">
            {{ $code }}
        </p>

        @if (! empty($verificationUrl))
            <p style="margin: 0 0 16px;">Or verify your email directly using the button below:</p>

            <p style="text-align: center; margin: 24px 0;">
                <a href="{{ $verificationUrl }}" style="display: inline-block; background: #1d4ed8; color: #ffffff; text-decoration: none; font-weight: bold; padding: 12px 24px; border-radius: 8px;">
                    Verify email
                </a>
            </p>

            <p style="margin: 0 0 8px; color: #6b7280; font-size: 13px;">
                If the button doesn't work, copy and paste this URL into your browser:
            </p>
            <p style="margin: 0 0 16px; word-break: break-all; font-size: 13px; color: #1d4ed8;">
                {{ $verificationUrl }}
            </p>
        @endif

        <p style="margin: 0 0 16px;">This code expires in {{ $expiresInMinutes }} minutes.</p>

        <p style="color: #6b7280; font-size: 13px; margin: 0;">
            If you didn't create a Bexis account, you can safely ignore this email.
        </p>
    </div>
</body>
</html>
