<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** The photo of the weighbridge slip, القبان, is read outside Iraq too (ADR 0019). Only our own sentence is changed: what staff wrote stays. */
    private const SENTENCES = [
        'ar' => ['وصورة البوجر لنقل ما فيها', 'وصورة البوجر وصورة ورقة القبان لنقل ما فيها'],
        'en' => ['the driving licence and the loading certificate to copy', 'the driving licence, the loading certificate and the weighbridge slip to copy'],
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
