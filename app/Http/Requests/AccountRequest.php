<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->routeIs('admin.*') || ($this->user()?->canAccessAdmin() ?? false);
    }

    /**
     * 管理者アカウントを作成できるのは管理者だけ。スタッフが自分より強い権限を作れないようにする。
     *
     * @return list<string>
     */
    private function assignableRoles(): array
    {
        return $this->user()?->isAdmin() ? ['customer', 'staff', 'admin'] : ['customer', 'staff'];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(12)->letters()->numbers()],
            'role' => $this->routeIs('admin.*') ? ['required', 'string', Rule::in($this->assignableRoles())] : ['prohibited'],
            'admin_role_id' => $this->routeIs('admin.*') ? ['nullable', 'required_if:role,staff', 'prohibited_unless:role,staff', 'integer', Rule::exists('admin_roles', 'id')] : ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'お名前', 'email' => 'メールアドレス', 'password' => 'パスワード', 'role' => '権限', 'admin_role_id' => 'ロール'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'admin_role_id.required_if' => 'ロールを選択してください。',
            'admin_role_id.exists' => '選択したロールは削除されています。画面を再読み込みしてください。',
        ];
    }
}
