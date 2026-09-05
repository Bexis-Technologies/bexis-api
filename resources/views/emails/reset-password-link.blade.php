<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset your password</title>
</head>
<body style="margin: 0; padding: 24px; background: #f8fafc; font-family: Arial, Helvetica, sans-serif; color: #1f2937; line-height: 1.6;">
    <div style="max-width: 480px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 32px;">
        <h1 style="font-size: 20px; margin: 0 0 8px;">Reset your password</h1>

        <p style="margin: 0 0 16px;">We received a request to reset the password for your Bexis account. Click the button below to choose a new one:</p>

        <p style="text-align: center; margin: 28px 0;">
            <a href="{{ $resetUrl }}" style="display: inline-block; background: #1d4ed8; color: #ffffff; text-decoration: none; font-weight: bold; padding: 12px 24px; border-radius: 8px;">
                Reset password
            </a>
        </p>

        <p style="margin: 0 0 16px;">This link expires in {{ $expiresInMinutes }} minutes.</p>

        <p style="margin: 0 0 8px; color: #6b7280; font-size: 13px;">
            If the button doesn't work, copy and paste this URL into your browser:
        </p>
        <p style="margin: 0 0 16px; word-break: break-all; font-size: 13px; color: #1d4ed8;">
            {{ $resetUrl }}
        </p>

        <p style="color: #6b7280; font-size: 13px; margin: 0;">
            If you didn't request a password reset, you can safely ignore this email — your password won't change.
        </p>
    </div>
</body>
</html>
