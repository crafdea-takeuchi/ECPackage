<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->routeIs('admin.*') || ($this->user()?->isAdmin() ?? false);
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('name_kana'))) {
            $normalized['name_kana'] = trim(mb_convert_kana($this->input('name_kana'), 'KVs', 'UTF-8'));
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = mb_strtolower(trim($this->input('email')));
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'name_kana' => ['required', 'string', 'max:100', 'regex:/\A[ァ-ヶー・ 　]+\z/u'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(12)->letters()->numbers()],
            'role' => $this->routeIs('admin.*') ? ['required', Rule::in(['customer', 'admin'])] : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name_kana.regex' => 'フリガナは全角カタカナで入力してください。',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'お名前', 'name_kana' => 'フリガナ', 'email' => 'メールアドレス', 'password' => 'パスワード', 'role' => '権限'];
    }
}
