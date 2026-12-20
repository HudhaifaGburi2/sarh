<?php

namespace Database\Seeders;

use App\Enums\ProductColor;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SpecDefinition;
use App\Support\Images\ImageSanitizer;
use Illuminate\Database\Seeder;

/**
 * PLACEHOLDER catalogue until the owner sends the real product list and photos.
 * Values are the usual limits of the named standards; check every figure against the
 * supplier's certificate before publishing. Runs in local and staging only.
 * Photos are the two placeholder images, attached when imagick is available and not in tests.
 */
class DemoCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = SpecDefinition::query()->pluck('id', 'key');
        $withImages = ImageSanitizer::available() && ! app()->runningUnitTests();

        foreach ($this->catalogue() as $sort => $category) {
            $model = ProductCategory::query()->updateOrCreate(['slug' => $category['slug']], [
                'name' => $category['name'],
                'tagline' => $category['tagline'],
                'description' => $category['description'],
                'product_color' => $category['color'],
                'sort' => $sort,
                'is_published' => true,
            ]);

            if ($withImages && ! $model->hasMedia('hero')) {
                $model->addMedia(resource_path("images/source/{$category['image']}.jpg"))
                    ->preservingOriginal()
                    ->withCustomProperties(['alt' => ['ar' => 'صورة مؤقتة', 'en' => 'Placeholder image']])
                    ->toMediaCollection('hero');
            }

            foreach ($category['grades'] as $gradeSort => $grade) {
                $product = Product::query()->updateOrCreate(
                    ['category_id' => $model->id, 'slug' => $grade['slug']],
                    [
                        'name' => $grade['name'],
                        'grade_code' => $grade['code'],
                        'standard' => $grade['standard'],
                        'summary' => $grade['summary'],
                        'origin' => ['ar' => 'العراق', 'en' => 'Iraq'],
                        'loading_ports' => ['ar' => ['أم قصر', 'البصرة'], 'en' => ['Umm Qasr', 'Basra']],
                        'min_order_mt' => $grade['min_order'],
                        'packing_options' => $grade['packing'],
                        'key_specs' => array_map(fn (string $key): int => (int) $definitions[$key], (array) $grade['key']),
                        'is_featured' => $gradeSort === 0,
                        'is_published' => true,
                        'sort' => $gradeSort,
                    ],
                );

                foreach ($grade['specs'] as $specSort => [$key, $min, $max]) {
                    $product->specs()->updateOrCreate(['spec_definition_id' => $definitions[$key]], [
                        'value_min' => $min,
                        'value_max' => $max,
                        'is_typical' => $key === 'density',
                        'sort' => $specSort,
                    ]);
                }

                if ($withImages && ! $product->hasMedia('gallery')) {
                    $product->addMedia(resource_path("images/source/{$category['image']}.jpg"))
                        ->preservingOriginal()
                        ->withCustomProperties([
                            'caption' => ['ar' => 'صورة مؤقتة حتى جلسة التصوير', 'en' => 'Placeholder until the photo shoot'],
                            'alt' => ['ar' => 'صورة مؤقتة', 'en' => 'Placeholder image'],
                            'shot_type' => 'product',
                        ])
                        ->toMediaCollection('gallery');
                }
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function catalogue(): array
    {
        return [
            [
                'slug' => 'bitumen', 'color' => ProductColor::Bitumen, 'image' => 'placeholder-horizon',
                'name' => ['ar' => 'البيتومين', 'en' => 'Bitumen'],
                'tagline' => ['ar' => 'درجات الاختراق والإسفلت السائل، بالبراميل أو سائباً.', 'en' => 'Penetration grades and cutbacks, in drums or bulk.'],
                'description' => ['ar' => 'بيتومين بمواصفات ASTM وEN للطرق والعزل، مع شهادة تحليل لكل شحنة.', 'en' => 'Bitumen to ASTM and EN specifications for roads and waterproofing, with a certificate of analysis for every shipment.'],
                'grades' => [
                    $this->bitumen('60-70', '60/70', [60, 70], [49, 56]),
                    $this->bitumen('80-100', '80/100', [80, 100], [45, 52]),
                    $this->bitumen('40-50', '40/50', [40, 50], [52, 60]),
                ],
            ],
            [
                'slug' => 'sulfur', 'color' => ProductColor::Sulfur, 'image' => 'placeholder-sulfur',
                'name' => ['ar' => 'الكبريت', 'en' => 'Sulfur'],
                'tagline' => ['ar' => 'كبريت حبيبي وكتلي بنقاوة عالية للصناعة والزراعة.', 'en' => 'Granular and lump sulfur of high purity for industry and agriculture.'],
                'description' => ['ar' => 'كبريت عنصري بنقاوة لا تقل عن 99.5% لصناعة الأسمدة وحمض الكبريتيك.', 'en' => 'Elemental sulfur of at least 99.5% purity for fertiliser and sulfuric acid plants.'],
                'grades' => [
                    $this->sulfur('granular', ['ar' => 'كبريت حبيبي', 'en' => 'Granular sulfur'], [['particle_size', 2, 6], ['moisture', null, 0.5]], ['purity', 'particle_size', 'moisture']),
                    $this->sulfur('lump', ['ar' => 'كبريت كتلي', 'en' => 'Lump sulfur'], [['moisture', null, 1.0]], ['purity', 'moisture', 'ash']),
                    $this->sulfur('powder', ['ar' => 'كبريت بودرة', 'en' => 'Sulfur powder'], [['particle_size', null, 0.15], ['moisture', null, 0.5]], ['purity', 'particle_size', 'moisture']),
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
                        'slug' => 'base-oil-sn500', 'code' => 'SN 500', 'standard' => 'API Group I', 'min_order' => 200,
                        'name' => ['ar' => 'زيت أساس SN 500', 'en' => 'Base oil SN 500'],
                        'summary' => ['ar' => 'زيت أساس من المجموعة الأولى لخلط زيوت التشحيم.', 'en' => 'Group I base oil for blending lubricants.'],
                        'packing' => ['drums_180kg', 'flexitank', 'bulk_truck'],
                        'key' => ['viscosity_40', 'flash_point', 'pour_point'],
                        'specs' => [['viscosity_40', 90, 110], ['flash_point', 230, null], ['pour_point', null, -6]],
                    ],
                    [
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
     * @return array<string, mixed>
     */
    private function bitumen(string $slug, string $code, array $penetration, array $softening): array
    {
        return [
            'slug' => $slug, 'code' => $code, 'standard' => 'ASTM D946 / EN 12591', 'min_order' => 100,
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
                ['density', 1.01, 1.06],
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
