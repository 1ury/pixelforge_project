<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            // Also sent to Pixelforge as the Idempotency-Key and as metadata.local_id.
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pixelforge_id')->nullable()->unique();

            $table->string('status');
            $table->string('status_detail')->nullable();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            // Up-front estimate of what the user will be charged (markup included).
            $table->bigInteger('estimated_min_nano');
            $table->bigInteger('estimated_max_nano');
            // Credits reserved for this generation while it runs; 0 once settled.
            $table->bigInteger('hold_nano')->default(0);

            // Rates (USD per 1M tokens) fixed by Pixelforge when the generation was created.
            $table->json('rates')->nullable();
            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            // What Pixelforge charged us, and what we charged the user.
            $table->bigInteger('provider_cost_nano')->nullable();
            $table->bigInteger('user_charge_nano')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->unsignedSmallInteger('transient_failures')->default(0);
            $table->timestamp('last_submit_attempt_at')->nullable();
            $table->timestamp('started_at')->nullable();
            // Pixelforge bills a generation on the UTC day it completed.
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'updated_at']);
            $table->index('completed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
