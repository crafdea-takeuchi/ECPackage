<?php

namespace App\Http\Requests;

use App\Enums\AdminScreen;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::notIn(['管理者', 'お客様']), Rule::unique('admin_roles', 'name')->ignore($this->route('role'))],
            'screens' => ['required', 'array', 'min:1'],
            'screens.*' => ['string', 'distinct', Rule::enum(AdminScreen::class)],
            'lock_version' => [$this->route('role') ? 'required' : 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'ロール名を入力してください。',
            'name.max' => 'ロール名は50文字以内で入力してください。',
            'name.not_in' => '「管理者」「お客様」はあらかじめ用意された権限のため、ロール名に使用できません。',
            'name.unique' => '同じ名前のロールがすでに登録されています。',
            'screens.required' => 'アクセスできる画面を1つ以上選択してください。',
            'screens.min' => 'アクセスできる画面を1つ以上選択してください。',
            'screens.*' => 'アクセスできる画面の選択内容が正しくありません。画面を再読み込みしてください。',
        ];
    }
}
