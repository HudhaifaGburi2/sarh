<?php

use App\Enums\BlockType;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Companies register themselves and may sign in with Google (ADR 0031). PLACEHOLDER: to be reviewed by the company's lawyer. */
    private const CHANGES = [
        'ar' => ['ويحفظ حساب التاجر رقم هاتفه وطلباته.', 'ويحفظ حساب التاجر رقم هاتفه وطلباته. وعند تسجيل شركة أو مصنع نحفظ اسم الشركة واسم المسؤول ورقمه وما في استمارة التسجيل، ويرى السواق القادمون للتحميل موقع المصنع ورقم المسؤول. ومن يدخل بحساب Google نأخذ منه الاسم والبريد الإلكتروني فقط لنتعرف عليه، ولا نطّلع على أي شيء آخر في حسابه.'],
        'en' => ['A merchant\'s account keeps their phone number and their requests.', 'A merchant\'s account keeps their phone number and their requests. When a company or a factory registers, we keep its name, the name and number of the person in charge and what is on the registration form; drivers who come to load see the factory\'s location and that number. From someone who signs in with Google we take only the name and the e-mail address, to recognise them, and nothing else in their account.'],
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
