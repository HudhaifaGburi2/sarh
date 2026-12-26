<?php

namespace Database\Seeders;

use App\Enums\SpecGroup;
use App\Models\Market;
use App\Models\PackingType;
use App\Models\SpecDefinition;
use Illuminate\Database\Seeder;

/**
 * Spec definitions, packing types and markets. Safe to run more than once: rows are
 * matched by key and updated. Staff can edit all of these in the admin.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->specDefinitions() as $sort => [$key, $ar, $en, $unit, $method, $group]) {
            SpecDefinition::query()->updateOrCreate(['key' => $key], [
                'label' => ['ar' => $ar, 'en' => $en],
                'unit' => $unit,
                'test_method' => $method,
                'group' => $group,
                'sort' => $sort,
            ]);
        }

        foreach ($this->packingTypes() as $sort => [$key, $name, $description, $icon]) {
            PackingType::query()->updateOrCreate(['key' => $key], [
                'name' => $name,
                'description' => $description,
                'icon' => $icon,
                'sort' => $sort,
            ]);
        }

        // PLACEHOLDER: the markets the owner confirms replace this list (admin → Markets).
        foreach ($this->markets() as $sort => [$iso3, $ar, $en, $lat, $lng]) {
            Market::query()->updateOrCreate(['country_iso3' => $iso3], [
                'name' => ['ar' => $ar, 'en' => $en],
                'latitude' => $lat,
                'longitude' => $lng,
                'sort' => $sort,
            ]);
        }
    }

    /**
     * Only the named ones that are not there yet, for the live site: what staff wrote stays as it is.
     *
     * @param  list<string>  $specs
     * @param  list<string>  $packing
     */
    public function fill(array $specs, array $packing): void
    {
        foreach ($this->specDefinitions() as $sort => [$key, $ar, $en, $unit, $method, $group]) {
            if (in_array($key, $specs, true)) {
                SpecDefinition::query()->firstOrCreate(['key' => $key], ['label' => ['ar' => $ar, 'en' => $en], 'unit' => $unit, 'test_method' => $method, 'group' => $group, 'sort' => $sort]);
            }
        }

        foreach ($this->packingTypes() as $sort => [$key, $name, $description, $icon]) {
            if (in_array($key, $packing, true)) {
                PackingType::query()->firstOrCreate(['key' => $key], ['name' => $name, 'description' => $description, 'icon' => $icon, 'sort' => $sort]);
            }
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string, 5: SpecGroup}> */
    private function specDefinitions(): array
    {
        return [
            // Bitumen
            ['penetration', 'الاختراق عند 25 °م', 'Penetration at 25 °C', '0.1 mm', 'ASTM D5', SpecGroup::Physical],
            ['softening_point', 'نقطة التليّن (الحلقة والكرة)', 'Softening point (ring and ball)', '°C', 'ASTM D36', SpecGroup::Thermal],
            ['ductility', 'المطيلية عند 25 °م', 'Ductility at 25 °C', 'cm', 'ASTM D113', SpecGroup::Physical],
            ['flash_point', 'نقطة الوميض (كليفلاند، كأس مفتوح)', 'Flash point (Cleveland open cup)', '°C', 'ASTM D92', SpecGroup::Thermal],
            ['solubility', 'الذوبانية في ثلاثي كلورو الإيثيلين', 'Solubility in trichloroethylene', '%', 'ASTM D2042', SpecGroup::Composition],
            ['density', 'الكثافة عند 25 °م', 'Density at 25 °C', 'g/cm³', 'ASTM D70', SpecGroup::Physical],
            ['loss_on_heating', 'الفقد بالتسخين', 'Loss on heating', '%', 'ASTM D6', SpecGroup::Thermal],
            ['spot_test', 'اختبار البقعة (نافثا قياسية)', 'Spot test (standard naphtha)', null, 'AASHTO T 102', SpecGroup::Composition],
            ['kinematic_viscosity_135', 'اللزوجة الكينماتيكية عند 135 °م', 'Kinematic viscosity at 135 °C', 'mm²/s', 'ASTM D2170', SpecGroup::Physical],
            // Performance grade (AASHTO M 320)
            ['rotational_viscosity_135', 'اللزوجة الدورانية عند 135 °م', 'Rotational viscosity at 135 °C', 'Pa·s', 'ASTM D4402', SpecGroup::Physical],
            ['dsr_original', 'القص الديناميكي G*/sinδ عند 64 °م', 'Dynamic shear G*/sinδ at 64 °C', 'kPa', 'AASHTO T 315', SpecGroup::Physical],
            // Cutback (ASTM D2027) and emulsion (ASTM D2397)
            ['kinematic_viscosity_60', 'اللزوجة الكينماتيكية عند 60 °م', 'Kinematic viscosity at 60 °C', 'mm²/s', 'ASTM D2170', SpecGroup::Physical],
            ['flash_point_toc', 'نقطة الوميض (كأس تاغ مفتوح)', 'Flash point (Tag open cup)', '°C', 'ASTM D3143', SpecGroup::Thermal],
            ['residue_360', 'المتبقي من التقطير حتى 360 °م', 'Residue from distillation to 360 °C', '% v/v', 'ASTM D402', SpecGroup::Composition],
            ['saybolt_viscosity_25', 'لزوجة سيبولت فيورول عند 25 °م', 'Saybolt Furol viscosity at 25 °C', 's', 'ASTM D7496', SpecGroup::Physical],
            ['storage_stability', 'ثبات التخزين، 24 ساعة', 'Storage stability, 24 h', '%', 'ASTM D6930', SpecGroup::Physical],
            ['sieve_test', 'اختبار المنخل', 'Sieve test', '%', 'ASTM D6933', SpecGroup::Physical],
            ['particle_charge', 'شحنة الحبيبات', 'Particle charge', null, 'ASTM D7402', SpecGroup::Composition],
            ['residue_distillation', 'المتبقي بالتقطير', 'Residue by distillation', '%', 'ASTM D6997', SpecGroup::Composition],
            // Sulfur
            ['purity', 'النقاوة', 'Purity', '%', null, SpecGroup::Composition],
            ['moisture', 'الرطوبة', 'Moisture', '%', null, SpecGroup::Composition],
            ['ash', 'الرماد', 'Ash', '%', null, SpecGroup::Composition],
            ['ash_inorganic', 'الرماد (غير عضوي)', 'Ash (inorganic)', '%', null, SpecGroup::Composition],
            ['ash_organic', 'الرماد (عضوي)', 'Ash (organic)', '%', null, SpecGroup::Composition],
            ['acidity', 'الحموضة (كحمض الكبريتيك)', 'Acidity (as H₂SO₄)', '%', null, SpecGroup::Composition],
            ['appearance', 'الشكل', 'Appearance', null, null, SpecGroup::Physical],
            ['color', 'اللون', 'Color', null, null, SpecGroup::Physical],
            ['particle_size', 'حجم الحبيبات', 'Particle size', 'mm', null, SpecGroup::Physical],
            ['h2s_content', 'محتوى كبريتيد الهيدروجين', 'Hydrogen sulfide content', 'mg/kg', null, SpecGroup::Composition],
            ['carbon_content', 'محتوى الكربون', 'Carbon content', '%', null, SpecGroup::Composition],
            ['delivery_temperature', 'درجة حرارة التسليم', 'Delivery temperature', '°C', null, SpecGroup::Logistics],
            // Petroleum products
            ['viscosity_50', 'اللزوجة الكينماتيكية عند 50 °م', 'Kinematic viscosity at 50 °C', 'cSt', 'ASTM D445', SpecGroup::Physical],
            ['viscosity_40', 'اللزوجة الكينماتيكية عند 40 °م', 'Kinematic viscosity at 40 °C', 'cSt', 'ASTM D445', SpecGroup::Physical],
            ['sulfur_content', 'محتوى الكبريت', 'Sulfur content', '% m/m', 'ASTM D4294', SpecGroup::Composition],
            ['pour_point', 'نقطة الانسكاب', 'Pour point', '°C', 'ASTM D97', SpecGroup::Thermal],
            ['water_content', 'محتوى الماء', 'Water content', '% v/v', 'ASTM D95', SpecGroup::Composition],
            ['melting_point', 'نقطة الانصهار', 'Melting point', '°C', 'ASTM D87', SpecGroup::Thermal],
            ['oil_content', 'المحتوى الزيتي', 'Oil content', '%', 'ASTM D721', SpecGroup::Composition],
        ];
    }

    /** @return list<array{0: string, 1: array<string, string>, 2: array<string, string>, 3: string}> */
    private function packingTypes(): array
    {
        return [
            ['drums_180kg', ['ar' => 'براميل 180 كغم', 'en' => 'Drums, 180 kg'], ['ar' => 'براميل فولاذية جديدة، 110 براميل في الحاوية 20 قدماً تقريباً.', 'en' => 'New steel drums, about 110 to a 20 ft container.'], 'cylinder'],
            ['bitubag', ['ar' => 'أكياس بيتومين (بيتوباغ)', 'en' => 'Bitubags'], ['ar' => 'أكياس بلاستيكية للبيتومين الصلب، تُصهر في الموقع.', 'en' => 'Plastic bags for solid bitumen, melted on site.'], 'package'],
            ['jumbo_bag_1mt', ['ar' => 'أكياس جامبو 1 طن', 'en' => 'Jumbo bags, 1 MT'], ['ar' => 'أكياس منسوجة بسعة طن واحد للكبريت.', 'en' => 'Woven one-tonne bags for sulfur.'], 'package'],
            ['flexitank', ['ar' => 'فلكسي تانك', 'en' => 'Flexitank'], ['ar' => 'خزان مرن داخل حاوية 20 قدماً.', 'en' => 'A flexible tank inside a 20 ft container.'], 'container'],
            ['bulk_truck', ['ar' => 'صهاريج برية', 'en' => 'Bulk by road tanker'], ['ar' => 'صهاريج مُدفأة للبيتومين والمنتجات النفطية.', 'en' => 'Heated tankers for bitumen and petroleum products.'], 'truck'],
            ['bulk_vessel', ['ar' => 'سائب بالسفن', 'en' => 'Bulk by vessel'], ['ar' => 'شحنات سائبة كبيرة من موانئ التحميل.', 'en' => 'Large bulk cargoes from the loading ports.'], 'ship'],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: float, 4: float}> */
    private function markets(): array
    {
        return [
            ['IRQ', 'العراق', 'Iraq', 33.2232, 43.6793],
            ['JOR', 'الأردن', 'Jordan', 30.5852, 36.2384],
            ['SYR', 'سوريا', 'Syria', 34.8021, 38.9968],
            ['LBN', 'لبنان', 'Lebanon', 33.8547, 35.8623],
            ['TUR', 'تركيا', 'Türkiye', 38.9637, 35.2433],
            ['SAU', 'السعودية', 'Saudi Arabia', 23.8859, 45.0792],
            ['KWT', 'الكويت', 'Kuwait', 29.3117, 47.4818],
            ['ARE', 'الإمارات', 'United Arab Emirates', 23.4241, 53.8478],
            ['QAT', 'قطر', 'Qatar', 25.3548, 51.1839],
            ['OMN', 'عُمان', 'Oman', 21.4735, 55.9754],
            ['BHR', 'البحرين', 'Bahrain', 26.0667, 50.5577],
            ['EGY', 'مصر', 'Egypt', 26.8206, 30.8025],
            ['IND', 'الهند', 'India', 20.5937, 78.9629],
            ['PAK', 'باكستان', 'Pakistan', 30.3753, 69.3451],
            ['KEN', 'كينيا', 'Kenya', -0.0236, 37.9062],
            ['TZA', 'تنزانيا', 'Tanzania', -6.3690, 34.8888],
        ];
    }
}
