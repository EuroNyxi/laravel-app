<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OnboardingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // The model can either be picked from the list or typed in by hand.
        $custom = trim((string) $this->string('model_name_custom'));

        if ($custom !== '') {
            $this->merge(['model_name' => $custom]);
        }

        $this->request->remove('model_name_custom');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'model_name' => ['required', 'string', 'max:255'],
            'agent_name' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'model_name' => __('model'),
            'agent_name' => __('agent name'),
        ];
    }
}
