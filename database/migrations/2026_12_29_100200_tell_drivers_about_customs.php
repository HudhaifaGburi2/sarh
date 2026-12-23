<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Who sees a driver's papers at the border (ADR 0018). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.', 'إذا كانت النقلة إلى خارج البلد، يرى المخلّص الكمركي الذي يعمل معنا اسم السائق وصور جوازه وإجازته وسنوية السيارة وأرقامها، ليقدّم معاملة الشاحنة. يراها حتى تخلص المعاملة فقط، ونسجّل كل فتح لها، وقد يقدّمها إلى الكمرك.'],
        'en' => ['We keep the delivery receipts and what was paid for our accounts.', 'For a trip to another country, the customs broker that works with us sees the driver\'s name, and the photos and numbers of the passport, the driving licence and the vehicle registration, to clear the truck. The broker sees them only until the truck is cleared, we log each opening, and the broker may hand them to customs.'],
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
