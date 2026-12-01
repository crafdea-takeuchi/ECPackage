<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AccountWithdrawalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->canAccessAdmin();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password:web'],
            'confirmation' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => '現在のパスワードを入力してください。',
            'password.current_password' => '現在のパスワードが正しくありません。',
            'confirmation.accepted' => '退会に同意してください。',
        ];
    }
}
