<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Notifications and what waits on the phone (ADR 0015). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.', 'إذا سمح السائق بالتنبيهات، نحفظ عنوان هاتفه لها، وتصل مشفّرة عبر خدمة التنبيهات في متصفحه، مثل Google أو Apple. وما يفعله بلا إنترنت يبقى في هاتفه حتى يصلنا، 14 يوماً على الأكثر.'],
        'en' => ['We keep the delivery receipts and what was paid for our accounts.', 'If the driver allows notifications, we keep the phone\'s address for them, and they travel encrypted through the browser\'s own service, such as Google or Apple. What the driver does without internet stays on their phone until it reaches us, for 14 days at most.'],
    ];

    public function up(): void
    {
        $blocks = Page::query()->where('slug', 'privacy')->first()?->blocks()->where('type', BlockType::RichText)->get();

        $blocks?->each(function (PageBlock $block): void {
            $data = $block->data;

            foreach (self::AFTER as $locale => [$ours, $more]) {
                if (is_string($text = $data['body'][$locale] ?? null) && ! str_contains($text, $more)) {
                    $data['body'][$locale] = str_replace($ours, "{$ours}\n\n{$more}", $text);
                }
            }

            $block->update(['data' => $data]);
        });
    }
};
