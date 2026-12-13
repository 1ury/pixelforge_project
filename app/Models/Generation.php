<?php

namespace App\Models;

use App\Billing\TokenUsage;
use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string|null $status_detail
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property int $estimated_min_nano
 * @property int $estimated_max_nano
 * @property int $hold_nano
 * @property array<string, string>|null $rates
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property int|null $provider_cost_nano
 * @property int|null $user_charge_nano
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $transient_failures
 * @property CarbonImmutable|null $last_submit_attempt_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected $attributes = [
        'reference_images' => '[]',
        'hold_nano' => 0,
        'transient_failures' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'estimated_min_nano' => 'integer',
            'estimated_max_nano' => 'integer',
            'hold_nano' => 'integer',
            'provider_cost_nano' => 'integer',
            'user_charge_nano' => 'integer',
            'image_url_expires_at' => 'datetime',
            'last_submit_attempt_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function usage(): ?TokenUsage
    {
        if ($this->output_tokens === null) {
            return null;
        }

        return new TokenUsage($this->input_text_tokens, $this->input_image_tokens, $this->output_tokens, $this->reasoning_tokens);
    }

    /**
     * The request body we send to POST /v1/generations.
     *
     * @return array<string, mixed>
     */
    public function toPixelforgeRequest(): array
    {
        return array_filter([
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images ?: null,
            'metadata' => ['local_id' => $this->id],
        ], fn ($value) => $value !== null);
    }
}
