<?php

namespace App\WhatsApp\Bot;

use App\Models\PackingType;
use Illuminate\Support\Collection;

/** A packing that a client writes instead of tapping it: "براميل", "drums", "تنكر". */
final class PackingWords
{
    private const WORDS = [
        'drums_180kg' => ['برميل', 'براميل', 'بەرمیل', 'drum', 'drums', 'barrel', 'barrels', 'varil', 'fûts', 'fût', 'бочки', 'бочках', 'ड्रम', 'ড্রাম', 'thùng', '桶', 'ถัง'],
        'bitubag' => ['بيتوباغ', 'بيتوباج', 'بيتوباك', 'اكياس', 'أكياس', 'كيس', 'bitubag', 'bitubags', 'bag', 'bags'],
        'jumbo_bag_1mt' => ['جامبو', 'جمبو', 'اكياس', 'أكياس', 'كيس', 'jumbo', 'bag', 'bags'],
        'flexitank' => ['فلكسي', 'فليكسي', 'فلكسيتانك', 'flexi', 'flexitank', 'flexitanks'],
        'bulk_truck' => ['صهريج', 'صهاريج', 'تنكر', 'تناكر', 'تنكرات', 'تانكر', 'tanker', 'tankers', 'truck', 'trucks', 'bulk', 'سائب', 'فل'],
        'bulk_vessel' => ['سفينة', 'سفن', 'السفن', 'باخرة', 'vessel', 'ship', 'bulk', 'سائب', 'فل'],
    ];

    /**
     * The one of these that the text names. Null when it names none, or more than one: then the list is asked again.
     *
     * @param  Collection<string, PackingType>  $offered
     */
    public static function find(string $text, Collection $offered): ?string
    {
        $text = mb_strtolower(trim($text));
        $exact = $offered->filter(fn (PackingType $type): bool => in_array($text, array_map(mb_strtolower(...), array_values($type->getTranslations('name'))), true));
        $named = $exact->isNotEmpty() ? $exact : $offered->filter(fn (PackingType $type, string $key): bool => array_any(
            self::WORDS[$key] ?? [],
            fn (string $word): bool => preg_match('/\p{Han}|\p{Thai}/u', $word)
                ? str_contains($text, $word)
                : preg_match('/(?<![\p{L}\p{M}])(?:ال|بال)?'.preg_quote($word, '/').'(?![\p{L}\p{M}])/u', $text) === 1,
        ));

        return $named->count() === 1 ? $named->keys()->first() : null;
    }
}
