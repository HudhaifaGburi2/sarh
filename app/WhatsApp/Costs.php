<?php

namespace App\WhatsApp;

use App\Enums\MessageStatus;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Carbon;

/** What the bot's messages cost in a month, estimated from our own log (config/sarh.php: whatsapp.prices). */
final class Costs
{
    /** @return array{sent: int, delivered: int, failed: int, usd: float} */
    public static function month(?Carbon $month = null): array
    {
        $from = ($month ?? now('Asia/Baghdad'))->copy()->startOfMonth()->utc();
        $out = fn () => WhatsAppMessage::query()->where('direction', WhatsAppMessage::OUT)->whereBetween('created_at', [$from, $from->copy()->addMonth()]);

        // Meta charges for what was delivered.
        $delivered = $out()->whereNotNull('delivered_at')->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');
        $free = (int) config('sarh.whatsapp.free_replies');
        $usd = 0.0;

        foreach ((array) config('sarh.whatsapp.prices') as $category => $price) {
            $count = (int) ($delivered[$category] ?? 0);
            $usd += ($category === 'service' ? max(0, $count - $free) : $count) * $price;
        }

        return [
            'sent' => $out()->whereNotNull('sent_at')->count(),
            'delivered' => (int) $delivered->sum(),
            'failed' => $out()->where('status', MessageStatus::Failed)->count(),
            'usd' => round($usd, 2),
        ];
    }
}
