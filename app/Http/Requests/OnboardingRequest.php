<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnboardingRequest extends FormRequest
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
            'api_key' => ['required', 'string', 'max:255'],
            'model_id' => ['required', 'uuid', Rule::exists('ai_models', 'id')->where('is_active', true)],
            'agent_name' => ['required', 'string', 'max:255'],
        ];
    }
}
