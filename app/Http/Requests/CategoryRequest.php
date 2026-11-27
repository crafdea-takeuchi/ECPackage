<?php

namespace App\Http\Requests;

use App\Actions\Products\ProductImageInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('images_present')) {
            $this->merge(['images' => $this->input('images', [])]);
        }
    }

    public function rules(): array
    {
        return [
            ...ProductImageInput::rules('category_id', $this->route('category')?->id, 1),
            'name' => ['required', 'string', 'max:100', 'not_regex:/[>|]/'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999999'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'lock_version' => [$this->route('category') ? 'required' : 'nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'images.max' => '商品分類のアイコンは1枚だけ登録できます。',
            'images.*.id.exists' => 'この商品分類のアイコンを選び直してください。',
            'images.*.file.image' => 'JPEG・PNG・WebP・GIFの画像を選択してください。',
            'images.*.file.mimes' => 'JPEG・PNG・WebP・GIFの画像を選択してください。',
            'images.*.file.max' => '画像は1枚5MB以内にしてください。',
            'images.*.file.dimensions' => '画像は縦・横6000ピクセル以内にしてください。',
            'name.required' => '商品分類名を入力してください。',
            'name.max' => '商品分類名は100文字以内で入力してください。',
            'name.not_regex' => '商品分類名に「>」「|」は使用できません。',
            'parent_id.exists' => '親分類を選び直してください。',
            'sort_order.required' => '表示順を入力してください。',
            'sort_order.integer' => '表示順は0〜999999の整数で入力してください。',
            'sort_order.min' => '表示順は0〜999999の整数で入力してください。',
            'sort_order.max' => '表示順は0〜999999の整数で入力してください。',
            'status.in' => '有効または無効を選択してください。',
            'lock_version.required' => '画面を再読み込みしてから保存してください。',
        ];
    }
}
