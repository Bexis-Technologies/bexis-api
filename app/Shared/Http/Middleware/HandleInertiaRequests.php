<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Shares the minimum browser state every Inertia page needs.
 *
 * Scoped to the Inertia route group in routes/web.php only. It is deliberately
 * not global: Filament and Livewire have their own session/prop pipeline and
 * must not receive Inertia headers or responses.
 */
final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                'user' => fn (): ?array => $this->userPayload($request),
            ],
            'flash' => [
                'status' => fn (): ?string => $request->session()->get('status'),
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userPayload(Request $request): ?array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'company_id' => $user->company_id,
            'email_verified' => $user->hasVerifiedEmail(),
            'roles' => $user->getRoleNames()->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
        ];
    }
}
