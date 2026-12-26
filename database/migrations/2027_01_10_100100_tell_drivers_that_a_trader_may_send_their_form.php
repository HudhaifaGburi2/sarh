<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** A trader sends the forms of their drivers, and the whole list goes to the factory (ADR 0030). The sentence of ADR 0029 said less. */
    private const CHANGES = [
        'ar' => ['لا نعطيها إلا عن سائق سيحمّل من ذلك المصنع، ونسجّل كل ملف يُنشأ.', 'لا نعطيها إلا عن سائق سيحمّل من ذلك المصنع أو يُطلب له التصريح للتحميل منه، ونسجّل كل ملف يُنشأ. وقد يرسل إلينا التاجر الذي يعمل معه السائق معلومات استمارته لهذا الغرض، فنفتح له بها ملفاً عند صدور التصريح.'],
        'en' => ['We give it only for a driver who will load at that factory, and we log each file that is made.', 'We give it only for a driver who will load at that factory or for whom the permit to load there is requested, and we log each file that is made. A trader the driver works with may send us the driver\'s form for this purpose; we then open a file for the driver with it when the permit is given.'],
    ];

    public function up(): void
    {
        $blocks = Page::query()->where('slug', 'privacy')->first()?->blocks()->where('type', BlockType::RichText)->get();

        $blocks?->each(function (PageBlock $block): void {
            $data = $block->data;

            foreach (self::CHANGES as $locale => [$before, $now]) {
                if (is_string($text = $data['body'][$locale] ?? null)) {
                    $data['body'][$locale] = str_replace($before, $now, $text);
                }
            }

            $block->update(['data' => $data]);
        });
    }
};
