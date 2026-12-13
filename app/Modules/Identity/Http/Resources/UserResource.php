<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape for a user. An explicit allow-list: sensitive columns
 * (password, oauth_provider_id, remember_token) can never appear here because
 * they are simply not named.
 *
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'job_title' => $this->job_title,
            'avatar_url' => $this->avatar_url,
            'email_verified' => $this->hasVerifiedEmail(),
            'roles' => $this->getRoleNames()->toArray(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
