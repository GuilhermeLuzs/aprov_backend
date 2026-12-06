<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'regex:/[A-Za-zÀ-ÿ]/', 'regex:/\d/'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Campo obrigatório.',
            'email.email' => 'Informe um e-mail válido.',
            'password.min' => 'A senha precisa ter 8 caracteres ou mais, com letra e número.',
            'password.regex' => 'A senha precisa ter 8 caracteres ou mais, com letra e número.',
        ];
    }
}
