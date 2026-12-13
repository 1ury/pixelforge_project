<?php

namespace App\Http\Requests;

use App\Generations\GenerationRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const QUALITIES = ['low', 'medium', 'high'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'prompt' => is_string($this->prompt) ? trim($this->prompt) : $this->prompt,
            // Ignore the empty rows of the reference URL list.
            'reference_images' => array_values(array_filter(
                array_map(fn ($url) => is_string($url) ? trim($url) : $url, (array) $this->input('reference_images', [])),
                fn ($url) => $url !== '' && $url !== null,
            )),
        ]);
    }

    /**
     * Mirrors Pixelforge's own limits, so a request we accept is one they accept.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::in(self::SIZES)],
            'quality' => ['required', Rule::in(self::QUALITIES)],
            'reference_images' => ['array', 'max:4'],
            'reference_images.*' => ['string', 'max:2048', 'url:http,https'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reference_images.max' => 'You can add up to 4 reference images.',
            'reference_images.*.url' => 'Reference images must be http(s) URLs.',
        ];
    }

    public function toGenerationRequest(): GenerationRequest
    {
        return new GenerationRequest(
            prompt: $this->validated('prompt'),
            size: $this->validated('size'),
            quality: $this->validated('quality'),
            referenceImages: $this->validated('reference_images', []),
        );
    }
}
