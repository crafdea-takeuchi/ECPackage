<?php

namespace App\Mail;

use App\Actions\Orders\CalculateTaxes;
use App\Models\Order;
use App\Models\OrderLine;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * お客様の購入確定時に送る注文確認メール。
 * 本文はお客様向けの注文の詳細画面（Orders/Show）と同じ情報をテキストで載せる。
 */
class OrderConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * 注文の詳細画面と同じ状態名。
     *
     * @var array<string, string>
     */
    private const STATUS_LABELS = [
        'draft' => '確認中',
        'confirmed' => '受付済み',
        'preparing' => '準備中',
        'shipped' => '発送済み',
        'completed' => '完了',
        'cancelled' => 'キャンセル',
    ];

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '注文確認メール　注文番号：'.$this->order->order_number,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.order-confirmation',
            with: ['body' => $this->body()],
        );
    }

    /**
     * 冒頭のお礼と受付の案内の後に改行を2つ入れ、注文の詳細を続けた本文。
     */
    public function body(): string
    {
        return "ご購入頂きありがとうございました。\n以下の内容でご注文を受け付けました。\n\n".implode("\n", $this->detailLines());
    }

    /**
     * 購入確定の時点では発送がないため、詳細画面の「発送状況」は載せない。
     *
     * @return list<string>
     */
    private function detailLines(): array
    {
        $order = $this->order->loadMissing(['lines.components', 'lines.backorders']);
        $taxes = app(CalculateTaxes::class)->handle($order->lines->map(fn (OrderLine $line): array => [
            'tax_rate_name' => $line->tax_rate_name,
            'tax_rate' => $line->tax_rate,
            'amount' => $line->line_amount,
        ]))['taxes'];

        $lines = [
            '■ 注文の詳細',
            '注文番号：'.$order->order_number,
            '注文日：'.$order->ordered_on?->format('Y-m-d'),
            '状態：'.(self::STATUS_LABELS[$order->status] ?? $order->status),
            '備考：'.(filled($order->notes) ? $order->notes : '—'),
        ];

        $lines[] = '';
        $lines[] = '■ ご注文商品';
        foreach ($order->lines as $line) {
            $lines[] = '';
            $lines[] = $line->product_name;
            $lines[] = '　'.$line->product_sku;
            $lines[] = '　'.($line->tax_rate_name ? $line->tax_rate_name.'（'.self::number($line->tax_rate).'%）' : '非課税');
            if ($line->components->isNotEmpty()) {
                $lines[] = '　セット内容';
                foreach ($line->components as $component) {
                    $lines[] = '　　'.$component->component_name.' × '.self::number($component->quantity_per_set).' '.$component->unit_name;
                }
            }
            foreach ($line->backorders as $backorder) {
                $lines[] = '　'.$backorder->stock_product_name.'：'.(bccomp((string) $backorder->remaining_quantity, '0', 4) === 1
                    ? self::number($backorder->remaining_quantity).' '.$backorder->unit_name.' は取り寄せ中'
                    : '取り寄せ商品が揃いました');
            }
            $lines[] = '　単価：'.self::number($line->unit_sale_price);
            $lines[] = '　数量：'.self::number($line->quantity).' '.$line->unit_name;
            $lines[] = '　金額：'.self::number($line->line_amount);
        }

        $lines[] = '';
        $lines[] = '小計（税抜）：'.self::number($order->subtotal).' 円';
        foreach ($taxes as $tax) {
            $lines[] = $tax['name'].'（'.self::number($tax['rate']).'%）対象 '.self::number($tax['taxable_amount']).' 円：消費税 '.self::number($tax['tax_amount']).' 円';
        }
        $lines[] = '送料（税込）：'.self::number($order->shipping_fee).' 円';
        if ($order->payment_method === 'cash_on_delivery') {
            $lines[] = '代引き手数料（税込）：'.self::number($order->payment_fee).' 円';
        }
        $lines[] = 'ご注文合計（税込）：'.self::number($order->total).' 円';

        if ($order->payment_method === 'bank_transfer') {
            $lines = [...$lines, '', ...$this->bankTransferLines($order)];
        }

        if ($order->payment_method === 'card') {
            $lines[] = 'お支払い方法：クレジットカード（'.($order->payment_status === 'paid' ? 'お支払い済み' : 'お支払い待ち').'）';
        }

        if ($order->shipping_name) {
            $lines[] = '';
            $lines[] = '■ お届け先';
            $lines[] = $order->shipping_name.' 様';
            $lines[] = '〒'.$order->shipping_postal_code;
            $lines[] = $order->shipping_prefecture.$order->shipping_address_line1;
            if (filled($order->shipping_address_line2)) {
                $lines[] = $order->shipping_address_line2;
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function bankTransferLines(Order $order): array
    {
        $bank = $order->bank_transfer_snapshot;
        if (! is_array($bank)) {
            return ['■ お振込先', 'この注文には注文時点の振込先情報が保存されていません。'];
        }

        $lines = [
            '■ お振込先',
            ($bank['bank_name'] ?? '').'　'.($bank['branch_name'] ?? ''),
            ($bank['account_type'] ?? '').'　'.($bank['account_number'] ?? ''),
            '口座名義：'.($bank['account_holder'] ?? ''),
            '口座名義カナ：'.($bank['account_holder_kana'] ?? ''),
        ];
        if (filled($bank['instructions'] ?? null)) {
            $lines[] = '';
            $lines[] = $bank['instructions'];
        }

        return [
            ...$lines,
            '',
            'お振込みの際は、振込依頼人名の後ろに注文番号を付けてお振込みください。',
            '記入例：ヤマダタロウ ON2611AB23',
            '※お振込の際には別途振込手数料がかかります。',
        ];
    }

    /**
     * 画面と同じく、3桁区切りで小数点以下の不要な0を省いた数値にする。
     */
    private static function number(mixed $value): string
    {
        $value = (string) ($value ?? '0');
        $negative = str_starts_with($value, '-');
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $formatted = number_format((int) $integer);
        $fraction = rtrim($fraction, '0');

        return ($negative ? '-' : '').$formatted.($fraction !== '' ? '.'.$fraction : '');
    }
}
