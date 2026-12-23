<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Who sees a driver's trip in the company accounts (ADR 0016). Added after our own sentence: what staff wrote stays. */
    private const AFTER = [
        'ar' => ['ونحفظ وصولات التسليم والأجور المدفوعة لحساباتنا.', 'يرى المصنع الذي تُحمَّل منه السيارة اسم السائق ورقم السيارة. ويرى الزبون رقم السيارة ومراحل الرحلة، دون اسم السائق. وإذا كان السائق يعمل مع شركة نقل، ترى شركته رقم هاتفه ورحلاته وأجورها ومتى تنتهي أوراقه، ولا ترى صور أوراقه ولا أرقامها.'],
        'en' => ['We keep the delivery receipts and what was paid for our accounts.', 'The manufacturer where the truck loads sees the driver\'s name and the plate. The customer sees the plate and the stages of the trip, without the driver\'s name. If a driver works for a cargo company, that company sees their phone number, their trips with the pay, and when their papers run out, but neither the photos of the papers nor the numbers on them.'],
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
