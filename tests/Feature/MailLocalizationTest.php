<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Notifications\BackorderReady;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MailLocalizationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_email_verification_mail_is_written_in_japanese(): void
    {
        $user = User::factory()->create();
        $message = (new VerifyEmail)->toMail($user);

        $this->assertSame('メールアドレスを確認してください', $message->subject);
        $this->assertSame('メールアドレスを確認する', $message->actionText);
        $this->assertSame([
            '以下のボタンをクリックして、メールアドレスの確認を完了してください。',
        ], $message->introLines);
        $this->assertSame([
            'このアカウント登録に心当たりがない場合は、このメールを破棄してください。',
        ], $message->outroLines);

        $html = (string) $message->render();

        $this->assertStringNotContainsString('こんにちは', $html);
        $this->assertStringContainsString('よろしくお願いいたします。', $html);
        $this->assertStringContainsString('以下のURLをコピーしてブラウザへ貼り付けてください。', $html);
        $this->assertStringNotContainsString('Hello!', $html);
        $this->assertStringNotContainsString('Regards,', $html);
    }

    public function test_password_reset_mail_is_written_in_japanese(): void
    {
        $user = User::factory()->create();
        $message = (new ResetPassword('test-token'))->toMail($user);
        $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        $this->assertSame('パスワードを再設定してください', $message->subject);
        $this->assertSame('パスワードを再設定する', $message->actionText);
        $this->assertSame([
            'パスワード再設定のリクエストを受け付けました。',
        ], $message->introLines);
        $this->assertSame([
            "このパスワード再設定リンクの有効期限は{$expire}分です。",
            'パスワード再設定をリクエストしていない場合は、このメールを破棄してください。',
        ], $message->outroLines);

        $html = (string) $message->render();

        $this->assertStringNotContainsString('こんにちは', $html);
        $this->assertStringContainsString('よろしくお願いいたします。', $html);
        $this->assertStringContainsString('以下のURLをコピーしてブラウザへ貼り付けてください。', $html);
        $this->assertStringNotContainsString('Reset Password', $html);
    }

    public function test_backorder_ready_mail_keeps_the_customer_name_without_hello(): void
    {
        $user = User::factory()->create(['name' => '山田 太郎']);
        $order = Order::factory()->create(['customer_id' => $user->id]);
        $message = (new BackorderReady($order))->toMail($user);

        $this->assertSame('取り寄せ商品が揃いました｜'.$order->order_number, $message->subject);
        $this->assertSame('山田 太郎 様', $message->greeting);
        $this->assertSame('注文内容を確認する', $message->actionText);
        $this->assertSame([
            'ご注文の取り寄せ商品がすべて揃いました。',
            '注文番号：'.$order->order_number,
        ], $message->introLines);
        $this->assertSame([
            '発送準備が整い次第、順次お手続きを進めます。',
        ], $message->outroLines);

        $html = (string) $message->render();

        $this->assertStringContainsString('山田 太郎 様', $html);
        $this->assertStringNotContainsString('こんにちは', $html);
    }
}
