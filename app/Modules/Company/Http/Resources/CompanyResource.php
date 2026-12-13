<?php

declare(strict_types=1);

namespace App\Modules\Company\Http\Resources;

use App\Modules\Company\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape for a company. Enums are surfaced as both a machine value
 * (`status`) and a human label (`status_label`); lifecycle flags come from the
 * model's own helpers.
 *
 * @mixin Company
 */
final class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'industry' => $this->industry,
            'size' => $this->size,
            'country' => $this->country,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_verified' => $this->isVerified(),
            'onboarding_completed' => $this->hasCompletedOnboarding(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
