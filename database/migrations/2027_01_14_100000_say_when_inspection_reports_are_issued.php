<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first texts of the pages and cards promised an inspection and a certificate for every shipment. A report is issued for every new
 * contract, or every two months with the same client, and less often for sulfur (ADR 0025). Only a text that still is word for word
 * the first one is replaced: what staff wrote stays.
 */
return new class extends Migration
{
    private const TEXTS = [
        'We supply bitumen, sulfur and petroleum products to certified specifications, and stay with every shipment from source to your site.' => 'We supply bitumen, sulfur and petroleum products to recognised specifications, and stay with every shipment from source to your site.',
        'مواصفات معتمدة، فحص مستقل لكل شحنة، وتعبئة تناسب مشروعك.' => 'مواصفات معتمدة، وتقارير فحص مستقلة، وتعبئة تناسب مشروعك.',
        'Certified specifications, independent inspection of every shipment, and packing that suits your project.' => 'Recognised specifications, independent inspection reports, and packing that suits your project.',
        'نشتري من مصافٍ ومنتجين نعرفهم، ونطابق كل شحنة مع المواصفة المطلوبة قبل التحميل.' => 'نشتري من مصافٍ ومنتجين نعرفهم، وفق المواصفة المتفق عليها في العقد.',
        'We buy from refineries and producers we know, and match every cargo to the required specification before loading.' => 'We buy from refineries and producers we know, to the specification agreed in the contract.',
        'فحص مستقل عند التحميل، وشهادة تحليل لكل شحنة وفق طرق ASTM وEN.' => 'يصدر تقرير فحص مستقل مع كل عقد بيتومين جديد، وتصدر تقارير فحص للكبريت أيضاً.',
        'Independent inspection at loading, and a certificate of analysis for every shipment to ASTM and EN methods.' => 'An independent inspection report is issued for every new bitumen contract, and reports are issued for sulfur too.',
        'مواصفات معتمدة وفحص مستقل لكل شحنة.' => 'مواصفات معتمدة وتقارير فحص مستقلة.',
        'Certified specifications and independent inspection of every shipment.' => 'Recognised specifications and independent inspection reports.',
        'كيف نفحص' => 'الفحص',
        'How we inspect' => 'Inspection',
        'أربع خطوات قبل أن تغادر الشحنة' => 'من العينة إلى التقرير',
        'Four steps before a shipment leaves' => 'From the sample to the report',
        'عينات من كل دفعة عند التحميل، تُختم وتُحفظ.' => 'تؤخذ عينات من المنتج للفحص.',
        'Samples from every batch at loading, sealed and kept.' => 'Samples of the product are taken for testing.',
        'جهة فحص يتفق عليها الطرفان تشهد التحميل وتحلل العينات.' => 'تتولى الفحص جهة مستقلة يتفق عليها الطرفان.',
        'An inspector agreed by both sides witnesses loading and tests the samples.' => 'An independent inspector agreed by both sides does the inspection.',
        'الشهادة' => 'تقرير الفحص',
        'The certificate' => 'The inspection report',
        'شهادة تحليل مع مستندات الشحن، مقابل المواصفة المتفق عليها.' => 'يبيّن النتائج مقابل المواصفة. ويصدر مع كل عقد بيتومين جديد.',
        'A certificate of analysis with the shipping documents, against the agreed specification.' => 'It gives the results against the specification. One is issued for every new bitumen contract.',
        'هل تصلنا شهادة التحليل قبل الدفع؟' => 'متى يصدر تقرير الفحص؟',
        'Do we receive the certificate before paying?' => 'When is an inspection report issued?',
        'نعم، ترافق شهادة التحليل مستندات الشحن، وهي من مستندات الاعتماد المستندي عادةً.' => 'للبيتومين يصدر تقرير فحص مستقل مع كل عقد جديد، أو كل شهرين مع العميل نفسه. وتصدر تقارير للكبريت أيضاً، لكن بوتيرة أقل.',
        'Yes. The certificate of analysis comes with the shipping documents, and is usually one of the documents of a letter of credit.' => 'For bitumen, an independent inspection report is issued for every new contract, or every two months with the same client. Reports are issued for sulfur too, but less often.',
        'درجة اختراق واحدة بأسمائها في الأسواق. شهادة الفحص تبيّن المعيار الذي تطابقه كل شحنة.' => 'درجة اختراق واحدة بأسمائها في الأسواق. شهادة الفحص تبيّن المعايير التي تثبتها.',
        'One penetration grade under the names its markets use. The test certificate says which standard each cargo meets.' => 'One penetration grade under the names its markets use. The test certificate says which standards it covers.',
        'القيم نموذجية. شهادة الفحص تبيّن قيم كل شحنة.' => 'القيم نموذجية. القيم الملزمة هي ما يُثبت في العقد.',
        'The values are typical. The test certificate gives those of each cargo.' => 'The values are typical. The binding ones are those in the contract.',
        'بيتومين بمواصفات ASTM وEN وAASHTO للطرق والعزل، مع شهادة تحليل لكل شحنة.' => 'بيتومين بمواصفات ASTM وEN وAASHTO للطرق والعزل.',
        'Bitumen to ASTM, EN and AASHTO specifications for roads and waterproofing, with a certificate of analysis for every shipment.' => 'Bitumen to ASTM, EN and AASHTO specifications for roads and waterproofing.',
    ];

    public function up(): void
    {
        foreach (['page_blocks' => ['data'], 'pages' => ['summary', 'seo_description'], 'product_categories' => ['description']] as $table => $columns) {
            foreach (DB::table($table)->get(['id', ...$columns]) as $row) {
                $changed = [];

                foreach ($columns as $column) {
                    $value = json_decode((string) $row->{$column}, true);

                    if (is_array($value) && ($new = $this->reword($value)) !== $value) {
                        $changed[$column] = json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    }
                }

                $changed === [] || DB::table($table)->where('id', $row->id)->update([...$changed, 'updated_at' => now()]);
            }
        }
    }

    /** The first texts were not true: nothing to go back to. */
    public function down(): void {}

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function reword(array $value): array
    {
        return array_map(fn (mixed $part): mixed => match (true) {
            is_array($part) => $this->reword($part),
            is_string($part) => self::TEXTS[$part] ?? $part,
            default => $part,
        }, $value);
    }
};
