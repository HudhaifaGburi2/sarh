<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** The last fields of a driver's file (ADR 0014). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.', 'وإذا اختار السائق كيف يستلم أجرته، نحفظ رقم بطاقته أو حسابه أو اسم مستلم الحوالة مشفّراً، ولا يراه إلا من لديه صلاحية من موظفينا، ونسجّل كل مرة يُفتح فيها. وإذا أرسل صورة تأمين السيارة أو تخويل مالكها، نحفظها مع باقي مستمسكاته، وقد نرسل صورة التأمين إلى المخلّص الكمركي مع أوراق النقلة.'],
        'en' => ['We keep the delivery receipts and what was paid for our accounts.', 'If a driver chooses how to be paid, we keep the card or account number, or the name of who collects the transfer, encrypted. Only staff with permission for it see it, and we log each opening. If a driver sends a photo of the truck\'s insurance or of its owner\'s permission, we keep it with the other papers, and may give the photo of the insurance to the customs broker with the papers of the trip.'],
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
