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

    /**
     * 管理画面でのアカウント編集ではパスワードを変えない（本人へ再設定メールを送る）。
     * メールアドレスは編集中のアカウント自身との重複を除いて確認する。
     */
    public function rules(): array
    {
        $updating = $this->routeIs('admin.users.update', 'admin.users.customers.update');
        $customerOnly = $this->routeIs('admin.users.customers.store', 'admin.users.customers.update');
        $adminRoleInput = $this->routeIs('admin.*') && ! $customerOnly;

        return [
            'name' => ['required', 'string', 'max:100'],
            'name_kana' => ['required', 'string', 'max:100', 'regex:/\A[ァ-ヶー・ 　]+\z/u'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->withoutTrashed()->ignore($this->route('user'))],
            'password' => $updating ? ['prohibited'] : ['required', 'string', 'max:72', 'confirmed', Password::min(12)->letters()->numbers()],
            'role' => match (true) {
                $this->routeIs('admin.users.customers.store') => ['sometimes', 'string', Rule::in(['customer'])],
                $adminRoleInput => ['required', 'string', Rule::in($this->assignableRoles())],
                default => ['prohibited'],
            },
            'admin_role_id' => $adminRoleInput ? ['nullable', 'required_if:role,staff', 'prohibited_unless:role,staff', 'integer', Rule::exists('admin_roles', 'id')] : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name_kana.regex' => 'フリガナは全角カタカナで入力してください。',
            'admin_role_id.required_if' => 'ロールを選択してください。',
            'admin_role_id.exists' => '選択したロールは削除されています。画面を再読み込みしてください。',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'お名前', 'name_kana' => 'フリガナ', 'email' => 'メールアドレス', 'password' => 'パスワード', 'role' => '権限', 'admin_role_id' => 'ロール'];
    }
}
