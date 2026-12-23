<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** The photo of بوجر is read outside Iraq too (ADR 0013). Only our own sentence is changed: what staff wrote stays. */
    private const SENTENCES = [
        'ar' => ['صورة الاستمارة وصورة الإجازة لنقل ما فيهما', 'صورة الاستمارة وصورة الإجازة وصورة البوجر لنقل ما فيها'],
        'en' => ['the photo of the form and of the driving licence to copy', 'the photos of the form, the driving licence and the loading certificate to copy'],
    ];

    public function up(): void
    {
        $blocks = Page::query()->where('slug', 'privacy')->first()?->blocks()->where('type', BlockType::RichText)->get();

        $blocks?->each(function (PageBlock $block): void {
            $data = $block->data;

            foreach (self::SENTENCES as $locale => [$before, $after]) {
                if (is_string($text = $data['body'][$locale] ?? null)) {
                    $data['body'][$locale] = str_replace($before, $after, $text);
                }
            }

            $block->update(['data' => $data]);
        });
    }
};
