<?php

namespace Database\Seeders;

use App\Enums\ProductColor;
use App\Enums\ProductFamily;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SpecDefinition;
use App\Support\Images\ImageSanitizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * PLACEHOLDER starter catalogue from the spec (PAGES AND CONTENT) until the owner sends
 * the real product list and photos. Values are the usual limits of the named standards,
 * with typical values flagged; check every figure against the supplier's certificate.
 *
 * Grades are published in local development only. Everywhere else (staging) they are
 * drafts until staff review and publish them; staff can preview drafts on the site.
 * Photos are the placeholder images, attached when imagick is available and not in tests.
 */
class DemoCatalogueSeeder extends Seeder
{
    /** @var Collection<string, int> spec definition ids by key */
    private Collection $definitions;

    public function run(): void
    {
        $this->definitions = SpecDefinition::query()->pluck('id', 'key');
        $publish = app()->isLocal();
        $withImages = ImageSanitizer::available() && ! app()->runningUnitTests();

        foreach ($this->catalogue() as $sort => $category) {
            $model = ProductCategory::query()->updateOrCreate(['slug' => $category['slug']], [
                'name' => $category['name'],
                'tagline' => $category['tagline'],
                'description' => $category['description'],
                'product_color' => $category['color'],
                'family' => ProductFamily::tryFrom($category['slug']),
                'sort' => $sort,
                'is_published' => true,
            ]);

            if ($withImages && ! $model->hasMedia('hero')) {
                $this->attach($model, $category['image'], 'hero', null);
            }

            foreach ($category['grades'] as $gradeSort => $grade) {
                $product = Product::query()->updateOrCreate(
                    ['category_id' => $model->id, 'slug' => $grade['slug']],
                    [
                        'name' => $grade['name'],
                        'grade_code' => $grade['code'],
                        'standard' => $grade['standard'],
                        'summary' => $grade['summary'],
                        'origin' => $grade['origin'] ?? ['ar' => 'العراق', 'en' => 'Iraq'],
                        'loading_ports' => $grade['ports'] ?? ['ar' => ['أم قصر', 'البصرة'], 'en' => ['Umm Qasr', 'Basra']],
                        'min_order_mt' => $grade['min_order'],
                        'packing_options' => $grade['packing'],
                        'key_specs' => array_map(fn (string $key): int => $this->definition($key), (array) $grade['key']),
                        'is_featured' => $gradeSort === 0,
                        'is_published' => $publish,
                        'sort' => $gradeSort,
                    ],
                );

                foreach ($grade['specs'] as $specSort => $spec) {
                    [$key, $min, $max] = $spec;
                    $product->specs()->updateOrCreate(['spec_definition_id' => $this->definition($key)], [
                        'value_min' => $min,
                        'value_max' => $max,
                        'value_text' => $spec['text'] ?? null,
                        'is_typical' => $spec['typical'] ?? false,
                        'sort' => $specSort,
                    ]);
                }

                if ($withImages && ! $product->hasMedia('gallery')) {
                    $this->attach($product, $category['image'], 'gallery', 'product');
                    $this->attach($product, 'placeholder-horizon', 'gallery', 'loading');
                }
            }
        }
    }

    private function definition(string $key): int
    {
        return (int) ($this->definitions[$key] ?? throw new \RuntimeException("Run ReferenceDataSeeder first: no spec definition {$key}."));
    }

    private function attach(ProductCategory|Product $model, string $image, string $collection, ?string $shot): void
    {
        $model->addMedia(resource_path("images/source/{$image}.jpg"))
            ->preservingOriginal()
            ->withCustomProperties(array_filter([
                'caption' => ['ar' => 'صورة مؤقتة حتى جلسة التصوير', 'en' => 'Placeholder until the photo shoot'],
                'alt' => ['ar' => 'صورة مؤقتة', 'en' => 'Placeholder image'],
                'shot_type' => $shot,
            ]))
            ->toMediaCollection($collection);
    }

    /** @return list<array<string, mixed>> */
    private function catalogue(): array
    {
        $iran = ['origin' => ['ar' => 'إيران', 'en' => 'Iran'], 'ports' => ['ar' => ['بندر عباس'], 'en' => ['Bandar Abbas']]];
        $uae = ['origin' => ['ar' => 'الإمارات', 'en' => 'UAE'], 'ports' => ['ar' => ['جبل علي'], 'en' => ['Jebel Ali']]];

        return [
            [
                'slug' => 'bitumen', 'color' => ProductColor::Bitumen, 'image' => 'placeholder-horizon',
                'name' => ['ar' => 'البيتومين', 'en' => 'Bitumen'],
                'tagline' => ['ar' => 'درجات الاختراق والأداء والإسفلت السائل، بالبراميل أو سائباً.', 'en' => 'Penetration, performance and cutback grades, in drums or bulk.'],
                'description' => ['ar' => 'بيتومين بمواصفات ASTM وEN وAASHTO للطرق والعزل، مع شهادة تحليل لكل شحنة.', 'en' => 'Bitumen to ASTM, EN and AASHTO specifications for roads and waterproofing, with a certificate of analysis for every shipment.'],
                'grades' => [
                    $this->penetration('60-70', '60/70', [60, 70], [49, 56], 'ASTM D946 / EN 12591'),
                    $this->penetration('80-100', '80/100', [80, 100], [45, 52], 'ASTM D946 / EN 12591'),
                    $this->penetration('40-50', '40/50', [40, 50], [52, 60], 'ASTM D946 / EN 12591', $iran),
                    $this->penetration('85-100', '85/100', [85, 100], [45, 52], 'ASTM D946', $iran),
                    [
                        ...$uae,
                        'slug' => 'pg-64-22', 'code' => 'PG 64-22', 'standard' => 'AASHTO M 320', 'min_order' => 100,
                        'name' => ['ar' => 'بيتومين PG 64-22', 'en' => 'Bitumen PG 64-22'],
                        'summary' => ['ar' => 'درجة أداء للطرق ذات الحركة الكثيفة والحرارة العالية.', 'en' => 'Performance grade for heavy traffic and hot climates.'],
                        'packing' => ['drums_180kg', 'flexitank', 'bulk_truck'],
                        'key' => ['dsr_original', 'rotational_viscosity_135', 'flash_point'],
                        'specs' => [
                            ['dsr_original', 1.0, null],
                            ['rotational_viscosity_135', null, 3],
                            ['flash_point', 230, null],
                            ['solubility', 99, null],
                            ['density', 1.02, 1.04, 'typical' => true],
                        ],
                    ],
                    [
                        'slug' => 'mc-30', 'code' => 'MC-30', 'standard' => 'ASTM D2027', 'min_order' => 50,
                        'name' => ['ar' => 'إسفلت سائل MC-30', 'en' => 'Cutback MC-30'],
                        'summary' => ['ar' => 'إسفلت سائل متوسط التطاير للطبقة الأساسية (البرايم كوت).', 'en' => 'Medium-curing cutback for prime coats.'],
                        'packing' => ['drums_180kg', 'bulk_truck'],
                        'key' => ['kinematic_viscosity_60', 'flash_point_toc', 'residue_360'],
                        'specs' => [
                            ['kinematic_viscosity_60', 30, 60],
                            ['flash_point_toc', 38, null],
                            ['water_content', null, 0.2],
                            ['residue_360', 50, null],
                        ],
                    ],
                    [
                        'slug' => 'css-1', 'code' => 'CSS-1', 'standard' => 'ASTM D2397', 'min_order' => 50,
                        'name' => ['ar' => 'مستحلب بيتوميني CSS-1', 'en' => 'Bitumen emulsion CSS-1'],
                        'summary' => ['ar' => 'مستحلب كاتيوني بطيء التصلب للطبقة اللاصقة والخلطات الباردة.', 'en' => 'Cationic slow-setting emulsion for tack coats and cold mixes.'],
                        'packing' => ['drums_180kg', 'flexitank', 'bulk_truck'],
                        'key' => ['residue_distillation', 'saybolt_viscosity_25', 'particle_charge'],
                        'specs' => [
                            ['saybolt_viscosity_25', 20, 100],
                            ['storage_stability', null, 1],
                            ['particle_charge', null, null, 'text' => ['ar' => 'موجبة', 'en' => 'Positive']],
                            ['sieve_test', null, 0.1],
                            ['residue_distillation', 57, null],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'sulfur', 'color' => ProductColor::Sulfur, 'image' => 'placeholder-sulfur',
                'name' => ['ar' => 'الكبريت', 'en' => 'Sulfur'],
                'tagline' => ['ar' => 'كبريت حبيبي وكتلي ومسحوق وسائل بنقاوة عالية للصناعة والزراعة.', 'en' => 'Granular, lump, powder and liquid sulfur of high purity for industry and agriculture.'],
                'description' => ['ar' => 'كبريت عنصري بنقاوة لا تقل عن 99.5% لصناعة الأسمدة وحمض الكبريتيك.', 'en' => 'Elemental sulfur of at least 99.5% purity for fertiliser and sulfuric acid plants.'],
                'grades' => [
                    $this->sulfur('granular', ['ar' => 'كبريت حبيبي', 'en' => 'Granular sulfur'], [['particle_size', 2, 6], ['moisture', null, 0.5]], ['purity', 'particle_size', 'moisture']),
                    $this->sulfur('lump', ['ar' => 'كبريت كتلي', 'en' => 'Lump sulfur'], [['moisture', null, 1.0]], ['purity', 'moisture', 'ash']),
                    $this->sulfur('powder', ['ar' => 'كبريت مسحوق', 'en' => 'Sulfur powder'], [['particle_size', null, 0.15], ['moisture', null, 0.5]], ['purity', 'particle_size', 'moisture']),
                    [
                        'slug' => 'liquid', 'code' => null, 'standard' => null, 'min_order' => 500,
                        'name' => ['ar' => 'كبريت سائل', 'en' => 'Liquid sulfur'],
                        'summary' => ['ar' => 'كبريت منصهر بصهاريج مُدفأة لمصانع حمض الكبريتيك.', 'en' => 'Molten sulfur in heated tankers for sulfuric acid plants.'],
                        'packing' => ['bulk_truck', 'bulk_vessel'],
                        'key' => ['purity', 'h2s_content', 'delivery_temperature'],
                        'specs' => [
                            ['purity', 99.9, null],
                            ['ash', null, 0.03],
                            ['carbon_content', null, 0.03],
                            ['h2s_content', null, 10, 'typical' => true],
                            ['delivery_temperature', 135, 145, 'typical' => true],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'petroleum-products', 'color' => ProductColor::Energy, 'image' => 'placeholder-horizon',
                'name' => ['ar' => 'المنتجات النفطية', 'en' => 'Petroleum products'],
                'tagline' => ['ar' => 'زيت الوقود والزيوت الأساسية وشمع البارافين للمصانع ومحطات الطاقة.', 'en' => 'Fuel oil, base oils and paraffin wax for plants and power stations.'],
                'description' => ['ar' => 'منتجات مصافٍ بمواصفات موثقة، بالصهاريج أو السفن.', 'en' => 'Refinery products with documented specifications, by tanker or vessel.'],
                'grades' => [
                    [
                        'slug' => 'fuel-oil-380', 'code' => '380 cSt', 'standard' => 'ISO 8217 RMG 380', 'min_order' => 1000,
                        'name' => ['ar' => 'زيت الوقود 380', 'en' => 'Fuel oil 380'],
                        'summary' => ['ar' => 'زيت وقود ثقيل للمحطات والمصانع والسفن.', 'en' => 'Heavy fuel oil for power plants, factories and ships.'],
                        'packing' => ['bulk_truck', 'bulk_vessel'],
                        'key' => ['viscosity_50', 'sulfur_content', 'flash_point'],
                        'specs' => [['viscosity_50', null, 380], ['sulfur_content', null, 3.5], ['flash_point', 60, null], ['pour_point', null, 30], ['water_content', null, 0.5]],
                    ],
                    [
                        ...$uae,
                        'slug' => 'base-oil-sn500', 'code' => 'SN 500', 'standard' => 'API Group I', 'min_order' => 200,
                        'name' => ['ar' => 'زيت أساس SN 500', 'en' => 'Base oil SN 500'],
                        'summary' => ['ar' => 'زيت أساس من المجموعة الأولى لخلط زيوت التشحيم.', 'en' => 'Group I base oil for blending lubricants.'],
                        'packing' => ['drums_180kg', 'flexitank', 'bulk_truck'],
                        'key' => ['viscosity_40', 'flash_point', 'pour_point'],
                        'specs' => [['viscosity_40', 90, 110], ['flash_point', 230, null], ['pour_point', null, -6]],
                    ],
                    [
                        ...$iran,
                        'slug' => 'paraffin-wax', 'code' => '58/60', 'standard' => 'Fully refined', 'min_order' => 50,
                        'name' => ['ar' => 'شمع البارافين 58/60', 'en' => 'Paraffin wax 58/60'],
                        'summary' => ['ar' => 'شمع مكرر بالكامل للشموع والتغليف.', 'en' => 'Fully refined wax for candles and packaging.'],
                        'packing' => ['jumbo_bag_1mt'],
                        'key' => ['melting_point', 'oil_content'],
                        'specs' => [['melting_point', 58, 60], ['oil_content', null, 0.5]],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array{0: int, 1: int}  $penetration
     * @param  array{0: int, 1: int}  $softening
     * @param  array<string, mixed>  $source  origin and loading ports
     * @return array<string, mixed>
     */
    private function penetration(string $slug, string $code, array $penetration, array $softening, string $standard, array $source = []): array
    {
        return [
            ...$source,
            'slug' => $slug, 'code' => $code, 'standard' => $standard, 'min_order' => 100,
            'name' => ['ar' => "بيتومين {$code}", 'en' => "Bitumen {$code}"],
            'summary' => ['ar' => "بيتومين بدرجة اختراق {$code} لرصف الطرق.", 'en' => "Penetration grade {$code} bitumen for road paving."],
            'packing' => ['drums_180kg', 'bitubag', 'flexitank', 'bulk_truck'],
            'key' => ['penetration', 'softening_point', 'ductility'],
            'specs' => [
                ['penetration', ...$penetration],
                ['softening_point', ...$softening],
                ['ductility', 100, null],
                ['flash_point', 232, null],
                ['solubility', 99, null],
                ['loss_on_heating', null, 0.8],
                ['density', 1.01, 1.06, 'typical' => true],
                ['kinematic_viscosity_135', 300, null, 'typical' => true],
            ],
        ];
    }

    /**
     * @param  array<string, string>  $name
     * @param  list<array{0: string, 1: ?float, 2: ?float}>  $extra
     * @param  list<string>  $key  spec keys for the product cards
     * @return array<string, mixed>
     */
    private function sulfur(string $slug, array $name, array $extra, array $key): array
    {
        return [
            'slug' => $slug, 'code' => null, 'standard' => null, 'min_order' => 1000,
            'name' => $name,
            'summary' => ['ar' => 'كبريت عنصري بنقاوة لا تقل عن 99.5%.', 'en' => 'Elemental sulfur, at least 99.5% pure.'],
            'packing' => ['jumbo_bag_1mt', 'bulk_vessel'],
            'key' => $key,
            'specs' => [['purity', 99.5, null], ...$extra, ['ash', null, 0.05], ['acidity', null, 0.01]],
        ];
    }
}
