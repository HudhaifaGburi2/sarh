<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** The factory gets the whole form for the security permit (ADR 0029). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.', 'قبل التحميل نعطي المصنع معلومات استمارة السائق كاملة، ومنها رقم البطاقة الموحدة والبطاقة التموينية وبطاقة السكن واسم الأم واسم الزوجة، مع اسم الشركة التي يحمّل لها، ليستحصل المصنع التصريح الأمني. لا نعطيها إلا عن سائق سيحمّل من ذلك المصنع، ونسجّل كل ملف يُنشأ.'],
        'en' => ['We keep the delivery receipts and what was paid for our accounts.', 'Before loading, we give the factory everything on the driver\'s form, including the national ID, ration card and residence card numbers and the names of the mother and wife, with the company the driver loads for, so that the factory can get the security permit. We give it only for a driver who will load at that factory, and we log each file that is made.'],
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
