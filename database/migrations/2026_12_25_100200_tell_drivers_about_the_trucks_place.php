<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Where the truck is during a trip, and what we pay (ADR 0014). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['لا نرسل إليها الصور الأخرى.', 'أثناء النقلة نحفظ موقع الشاحنة إذا سمح السائق بذلك في هاتفه، من الوصول إلى موقع التحميل حتى التسليم، ونحذفه بعد التسليم بـ 90 يوماً. ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.'],
        'en' => ['We do not send it the other photos.', 'During a trip we save where the truck is, if the driver allows it on their phone, from the loading site until the delivery, and delete it 90 days after the delivery. We keep the delivery receipts and what was paid for our accounts.'],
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
