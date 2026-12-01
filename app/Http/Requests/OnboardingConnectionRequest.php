<?php

namespace App\Http\Requests;

use App\Enums\AiProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class OnboardingConnectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string|Rule>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', new Enum(AiProvider::class)],
            // Hetzner and Mistral bring a default base URL; a custom
            // provider has to name it explicitly.
            'base_url' => [
                Rule::requiredIf($this->input('provider') === AiProvider::Custom->value),
                'nullable',
                'url',
                'max:255',
            ],
            'api_key' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'base_url' => __('base URL'),
            'api_key' => __('API key'),
        ];
    }
}
