<?php

namespace App\Console\Commands;

use App\Enums\ProductColor;
use App\Enums\ProductFamily;
use App\Enums\ShotType;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SpecDefinition;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The three product cards of the live site (ADR 0025), run once by the owner. A card that already has its
 * choices was edited by staff and stays as it is, so running it again is safe.
 *
 * The limits of the 60/70 are those of ASTM D946 as the laboratory report behind them lists them (2026-12-26). The values of
 * the sulfur are those of one tested sample, shown as typical.
 * No name, number or image of any report is published.
 */
#[Signature('sarh:products {--only : Also hide every other category and grade from the site} {--replace : Write the cards again over what staff changed}')]
#[Description('Fills the cards of bitumen 60/70, sulfur and crude oil on the products page')]
class PrepareProducts extends Command
{
    /** Key, lowest, highest. The first three stand on the card. Limits of the standard. */
    private const BITUMEN = [
        ['penetration', 60, 70],
        ['softening_point', 46, null],
        ['flash_point', 230, null],
        ['ductility', 100, null],
        ['solubility', 99, null],
        ['density', 1.01, 1.06],
        ['loss_on_heating', null, 0.2],
        ['spot_test', ['ar' => 'سالب', 'en' => 'Negative'], null],
    ];

    /** One tested sample, rounded: typical values, never limits. */
    private const SULFUR = [
        ['purity', 99.8, 99.8],
        ['moisture', 0.063, 0.063],
        ['acidity', 0.081, 0.081],
        ['ash_inorganic', 0.031, 0.031],
        ['ash_organic', 0.022, 0.022],
        ['appearance', ['ar' => 'كتل ومسحوق', 'en' => 'Lumps and powder'], null],
        ['color', ['ar' => 'أصفر ساطع', 'en' => 'Bright yellow'], null],
    ];

    /**
     * Caption and alternative text, Arabic and English. The two "product" ones are made on a computer: never shown as photos of our
     * cargo. The others are real, from the owner. The ones of tests say what is tested, never that the laboratory is ours.
     */
    private const PICTURES = [
        'product-bitumen' => ['صورة توضيحية', 'Illustration', 'صورة توضيحية: بيتومين أسود لامع', 'Illustration: glossy black bitumen'],
        'product-crude' => ['صورة توضيحية', 'Illustration', 'صورة توضيحية: عينات نفط خام في زجاج مختبر', 'Illustration: crude oil samples in laboratory glass'],
        'sulfur-pile' => ['كبريت كتل ومسحوق', 'Sulfur in lumps and powder', 'كومة كبريت أصفر من كتل ومسحوق', 'A heap of yellow sulfur in lumps and powder'],
        'sulfur-face' => ['الكبريت في الموقع', 'Sulfur at the site', 'كبريت أصفر مكدّس في الموقع', 'Yellow sulfur stacked at the site'],
        'sulfur-bags' => ['كبريت معبأ في أكياس جامبو', 'Sulfur packed in jumbo bags', 'أكياس جامبو بيضاء مملوءة بالكبريت الأصفر', 'White jumbo bags filled with yellow sulfur'],
        'sulfur-yard' => ['التعبئة في ساحة الكبريت', 'Filling bags in the sulfur yard', 'حفارة وأكياس جامبو أمام أكوام الكبريت في الساحة', 'An excavator and jumbo bags in front of heaps of sulfur in the yard'],
        'bags-yard' => ['أكياس معبأة جاهزة للتحميل', 'Filled bags ready for loading', 'أكياس جامبو معبأة على منصات خشبية في الساحة', 'Filled jumbo bags on wooden pallets in the yard'],
        'bags-rows' => ['صفوف الأكياس في ساحة التحميل', 'Rows of bags in the loading yard', 'صفوف طويلة من الأكياس المعبأة على منصات خشبية', 'Long rows of filled bags on wooden pallets'],
        'bag-filling' => ['تعبئة كيس جامبو', 'Filling a jumbo bag', 'عامل يعبئ كيس جامبو أبيض من أنبوب التعبئة', 'A worker fills a white jumbo bag from the filling pipe'],
        'lab-penetration' => ['فحص الاختراق', 'Penetration test', 'جهاز الاختراق وإبرته فوق عينة بيتومين في حمام ماء', 'A penetrometer with its needle on a bitumen sample in a water bath'],
        'lab-flash' => ['فحص نقطة الوميض', 'Flash point test', 'لهب فوق كأس مفتوح لعينة بيتومين على سخان', 'A flame over an open cup of bitumen on a heater'],
        'lab-softening' => ['فحص نقطة التليّن', 'Softening point test', 'حلقتان من البيتومين مع ميزان حرارة في كأس ماء', 'Two rings of bitumen and a thermometer in a beaker of water'],
        'lab-ductility' => ['جهاز فحص المطيلية', 'Ductility tester', 'حوض جهاز المطيلية ومسطرته', 'The bath and the scale of a ductility tester'],
        'lab-molds' => ['صب العينات في القوالب', 'Pouring samples into moulds', 'صب البيتومين الساخن في قوالب نحاسية', 'Hot bitumen poured into brass moulds'],
        'lab-balance' => ['وزن العينة', 'Weighing the sample', 'صب عينة بيتومين في صحن على ميزان دقيق', 'A bitumen sample poured into a dish on a precision balance'],
    ];

    /** The first photos under the cards: our sites, then the tests of bitumen (ShotType::Lab). */
    private const SITE_PHOTOS = [
        'sulfur-yard', 'bags-yard', 'bag-filling', 'sulfur-bags',
        'lab-penetration', 'lab-flash', 'lab-softening', 'lab-ductility', 'lab-molds', 'lab-balance',
    ];

    /** Files that came with the code, now or before, not from staff. */
    private const OURS = ['placeholder-horizon.jpg', 'placeholder-sulfur.jpg', 'product-bitumen.jpg', 'product-crude.jpg', 'sulfur-pile.jpg', 'sulfur-face.jpg', 'sulfur-bags.jpg', 'sulfur-yard.jpg',
        'bags-yard.jpg', 'bags-rows.jpg', 'bag-filling.jpg', 'lab-penetration.jpg', 'lab-flash.jpg', 'lab-softening.jpg', 'lab-ductility.jpg', 'lab-molds.jpg', 'lab-balance.jpg'];

    private const BITUMEN_PACKING = ['drums_180kg', 'bitubag', 'flexitank', 'bulk_truck'];

    private const SULFUR_PACKING = ['jumbo_bag_1mt', 'bulk_vessel'];

    private const SULFUR_SLUG = 'lumps-powder';

    public function handle(ReferenceDataSeeder $reference): int
    {
        $reference->fill(array_column([...self::BITUMEN, ...self::SULFUR], 0), ['jumbo_bag_1mt', 'bulk_vessel', ...self::BITUMEN_PACKING]);
        $keep = [];

        foreach ($this->cards() as $sort => [$family, $facts, $picture]) {
            $card = ProductCategory::query()->where('family', $family)->ordered()->first()
                ?? ProductCategory::query()->firstOrNew(['slug' => $facts['slug']]);
            $keep[] = $name = $facts['name']['ar'];

            if (filled($card->choices) && ! $this->option('replace')) {
                $this->line("{$name}: already prepared, left as it is.");

                continue;
            }

            DB::transaction(function () use ($card, $family, $facts, $sort): void {
                $card->fill([...$facts, 'slug' => $card->slug ?? $facts['slug'], 'family' => $family, 'sort' => $sort, 'is_published' => true])->save();

                $grade = match ($family) {
                    ProductFamily::Bitumen => $this->bitumen($card),
                    ProductFamily::Sulfur => $this->sulfur($card),
                    default => null,
                };

                if ($grade) {
                    $card->update(['choices' => array_map(fn (array $choice): array => [...$choice, 'product_id' => $grade->id], $facts['choices'])]);
                }
            });

            $this->pictures($card, 'hero', [$picture]);

            // The first photos for the gallery under the cards.
            if ($family === ProductFamily::Sulfur && ($page = Page::query()->where('slug', 'products')->first())) {
                $this->pictures($page, 'gallery', self::SITE_PHOTOS);
            }

            $this->info("{$name}: ready.");
        }

        if (! ProductFamily::CrudeOil->isSold()) {
            $this->line('Crude oil is prepared but hidden, on the site and in the bot. Tick it in Settings › Sales, What we sell, to show it.');
        }

        $this->others();

        return self::SUCCESS;
    }

    private function bitumen(ProductCategory $card): Product
    {
        $grade = $card->products()->where('grade_code', '60/70')->first() ?? $card->products()->firstOrNew(['slug' => '60-70']);

        return $this->grade($grade, [
            'name' => ['ar' => 'بيتومين 60/70', 'en' => 'Bitumen 60/70'],
            'grade_code' => '60/70',
            'standard' => 'ASTM D946',
            'summary' => [
                'ar' => 'بيتومين بدرجة اختراق 60/70 لخلطات الإسفلت الساخن في الطرق والمطارات.',
                'en' => 'Penetration grade 60/70 bitumen for hot-mix asphalt on roads and airfields.',
            ],
            'packing_options' => self::BITUMEN_PACKING,
        ], self::BITUMEN, ['product-bitumen', 'bag-filling', 'bags-rows', 'lab-penetration', 'lab-softening']);
    }

    private function sulfur(ProductCategory $card): Product
    {
        return $this->grade($card->products()->firstOrNew(['slug' => self::SULFUR_SLUG]), [
            'name' => ['ar' => 'كبريت', 'en' => 'Sulfur'],
            'summary' => [
                'ar' => 'كبريت بنقاوة نموذجية 99.8% للأسمدة وحمض الكبريتيك والصناعات الكيميائية.',
                'en' => 'Sulfur of typically 99.8% purity for fertilizers, sulfuric acid and the chemical industry.',
            ],
            'packing_options' => self::SULFUR_PACKING,
        ], self::SULFUR, ['sulfur-pile', 'sulfur-face', 'sulfur-bags'], typical: true);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  list<array{string, float|int|array<string, string>|null, float|int|null}>  $specs
     * @param  list<string>  $pictures
     */
    private function grade(Product $grade, array $facts, array $specs, array $pictures, bool $typical = false): Product
    {
        $grade->fill([
            ...$facts,
            'min_order_mt' => null,
            'key_specs' => array_map($this->definition(...), array_column(array_slice($specs, 0, 3), 0)),
            'is_featured' => true,
            'is_published' => true,
            'sort' => 0,
        ])->save();

        $grade->specs()->delete();

        foreach ($specs as $sort => [$key, $min, $max]) {
            $grade->specs()->create([
                'spec_definition_id' => $this->definition($key), 'value_min' => is_array($min) ? null : $min, 'value_max' => $max,
                'value_text' => is_array($min) ? $min : null, 'is_typical' => $typical, 'sort' => $sort,
            ]);
        }

        $this->pictures($grade, 'gallery', $pictures);

        return $grade;
    }

    private function definition(string $key): int
    {
        return (int) SpecDefinition::query()->where('key', $key)->valueOrFail('id');
    }

    /**
     * Takes the place of nothing, or of pictures of ours; a photo that staff uploaded stays.
     *
     * @param  list<string>  $pictures  keys of PICTURES
     */
    private function pictures(ProductCategory|Product|Page $of, string $collection, array $pictures): void
    {
        $of->getMedia($collection)->filter(fn ($media): bool => $media instanceof Media && in_array($media->file_name, self::OURS, true))->each->delete();

        if ($of->refresh()->getMedia($collection)->isNotEmpty()) {
            return;
        }

        foreach ($pictures as $picture) {
            [$captionAr, $captionEn, $altAr, $altEn] = self::PICTURES[$picture];

            $of->addMedia(resource_path("images/products/{$picture}.jpg"))->preservingOriginal()->withCustomProperties([
                'caption' => ['ar' => $captionAr, 'en' => $captionEn],
                'alt' => ['ar' => $altAr, 'en' => $altEn],
                'shot_type' => match ($picture) {
                    'sulfur-bags', 'bag-filling' => ShotType::Packing->value,
                    'sulfur-yard', 'bags-yard', 'bags-rows' => ShotType::Storage->value,
                    default => str_starts_with($picture, 'lab-') ? ShotType::Lab->value : ShotType::Product->value,
                },
                // Upright ones are cut to the width of a card: keep what they show.
                'focal' => match ($picture) {
                    'bags-yard', 'bags-rows' => ['x' => 50, 'y' => 60],
                    'bag-filling' => ['x' => 50, 'y' => 20],
                    default => ['x' => 50, 'y' => 50],
                },
            ])->toMediaCollection($collection);
        }
    }

    private function others(): void
    {
        $families = array_column(ProductFamily::cases(), 'value');
        $cards = ProductCategory::query()->where('is_published', true)->where(fn ($card) => $card->whereNull('family')->orWhereNotIn('family', $families))->get();
        $grades = Product::query()->where('is_published', true)->whereHas('category', fn ($card) => $card->whereIn('family', $families))
            ->where(fn ($grade) => $grade->whereNull('grade_code')->orWhere('grade_code', '!=', '60/70'))
            ->where('slug', '!=', self::SULFUR_SLUG)->get();

        foreach ([...$cards, ...$grades] as $other) {
            if ($this->option('only')) {
                $other->update(['is_published' => false]);
            }

            $this->line(($this->option('only') ? 'Hidden: ' : 'Still on the site: ').$other->localized('name', 'ar')->text);
        }

        if (! $this->option('only') && $cards->count() + $grades->count() > 0) {
            $this->warn('Add --only to hide these. Nothing is deleted: they can be published again in the admin.');
        }
    }

    /** @return list<array{ProductFamily, array<string, mixed>, string}> */
    private function cards(): array
    {
        $choice = fn (string $ar, string $en, ?string $note = null): array => ['name_ar' => $ar, 'name_en' => $en, 'note' => $note, 'product_id' => null];

        return [
            [ProductFamily::Bitumen, [
                'slug' => 'bitumen', 'product_color' => ProductColor::Bitumen,
                'name' => ['ar' => 'بيتومين 60/70', 'en' => 'Bitumen 60/70'],
                'tagline' => ['ar' => 'للطرق والمطارات. اختر الاسم المعتمد في بلدك.', 'en' => 'For roads and airfields. Choose the name your market uses.'],
                'description' => ['ar' => 'درجة اختراق واحدة بأسمائها في الأسواق. شهادة الفحص تبيّن المعيار الذي تطابقه كل شحنة.', 'en' => 'One penetration grade under the names its markets use. The test certificate says which standard each cargo meets.'],
                'choices' => [
                    $choice('60/70', '60/70', 'ASTM D946'),
                    $choice('VG 30', 'VG 30', 'IS 73'),
                    $choice('PG 64-22', 'PG 64-22', 'AASHTO M 320'),
                    $choice('50/70', '50/70', 'EN 12591'),
                ],
                'inspection' => ['ar' => 'يصدر تقرير فحص من SGS مع كل عقد جديد.', 'en' => 'An SGS inspection report is issued for every new contract.'],
                'packing_options' => self::BITUMEN_PACKING,
            ], 'product-bitumen'],
            [ProductFamily::Sulfur, [
                'slug' => 'sulfur', 'product_color' => ProductColor::Sulfur,
                'name' => ['ar' => 'كبريت', 'en' => 'Sulfur'],
                'tagline' => ['ar' => 'للأسمدة وحمض الكبريتيك والصناعات الكيميائية.', 'en' => 'For fertilizers, sulfuric acid and the chemical industry.'],
                'description' => ['ar' => 'القيم نموذجية. شهادة الفحص تبيّن قيم كل شحنة.', 'en' => 'The values are typical. The test certificate gives those of each cargo.'],
                'choices' => [$choice('كتل', 'Lumps'), $choice('مسحوق', 'Powder')],
                'inspection' => ['ar' => 'تصدر تقارير فحص من SGS للكبريت أيضاً.', 'en' => 'SGS inspection reports are issued for sulfur too.'],
                'packing_options' => self::SULFUR_PACKING,
            ], 'sulfur-pile'],
            [ProductFamily::CrudeOil, [
                'slug' => 'crude-oil', 'product_color' => ProductColor::Energy,
                'name' => ['ar' => 'نفط خام', 'en' => 'Crude oil'],
                'tagline' => ['ar' => 'حدد النوع حسب الكثافة، ونرسل لك المواصفات والعرض.', 'en' => 'Choose the kind by its gravity, and we send you the specifications and the offer.'],
                'description' => ['ar' => 'حدد النوع والكمية ووجهة الشحن في طلبك.', 'en' => 'Name the kind, the quantity and the destination in your request.'],
                'choices' => [$choice('خفيف', 'Light', 'API > 31.1°'), $choice('متوسط', 'Medium', 'API 22.3°–31.1°'), $choice('ثقيل', 'Heavy', 'API < 22.3°')],
                'packing_options' => ['bulk_truck', 'bulk_vessel'],
            ], 'product-crude'],
        ];
    }
}
