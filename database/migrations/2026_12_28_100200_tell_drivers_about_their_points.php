<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** What the loyalty program keeps (ADR 0017). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.', 'ونحسب للسائق نقاطاً عن نقلاته المغلقة، ونحفظ ما اختاره من مكافآت. وإذا سجّل سائق برابط أرسله له سائق آخر، نحفظ من دعاه حتى نضيف نقاط الدعوة. ومن دعاه يعرف أن سائقاً دعاه أنهى نقلته الأولى، ولا يرى اسمه ولا رحلاته.'],
        'en' => ['We keep the delivery receipts and what was paid for our accounts.', 'We count points for a driver\'s closed trips, and keep which rewards they chose. If a driver registers with a link from another driver, we keep who invited them, to add the points for it. The one who invited them learns that a driver they invited finished a first trip, but sees neither the name nor the trips.'],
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
