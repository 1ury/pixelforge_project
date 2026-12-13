<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $imageExpired = $this->image_url_expires_at?->isPast() ?? false;

        return [
            'id' => $this->id,
            'pixelforge_id' => $this->pixelforge_id,
            'status' => $this->status->value,
            'status_detail' => $this->status_detail,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images,
            'estimated_min' => Money::toArray($this->estimated_min_nano),
            'estimated_max' => Money::toArray($this->estimated_max_nano),
            'charge' => Money::toArray($this->user_charge_nano),
            'usage' => $this->usage()?->toArray(),
            'image_url' => $imageExpired ? null : $this->image_url,
            'image_expired' => $imageExpired,
            'image_url_expires_at' => $this->image_url_expires_at?->toIso8601String(),
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
