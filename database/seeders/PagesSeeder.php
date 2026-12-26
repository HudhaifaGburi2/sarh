<?php

namespace Database\Seeders;

use App\Enums\BlockType;
use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * The pages of the site map with their starting blocks. A page that already exists is
 * never touched, so staff edits survive a rerun (it runs from a migration on every server).
 *
 * PLACEHOLDER: all copy here is a starting draft for the owner to review in Admin › Pages,
 * in particular the company claims, the story of the mark and the legal pages.
 */
class PagesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->pages() as $sort => [$slug, $title, $summary, $blocks]) {
            if (Page::withTrashed()->where('slug', $slug)->exists()) {
                continue;
            }

            $page = Page::query()->create([
                'slug' => $slug,
                'title' => $title,
                'summary' => $summary,
                'is_published' => true,
                'sort' => $sort,
            ]);

            foreach ($blocks as $position => [$type, $data]) {
                $page->blocks()->create(['type' => $type, 'data' => $data, 'sort' => $position]);
            }
        }
    }

    /** @return array{ar: string, en: string} */
    private static function t(string $ar, string $en): array
    {
        return ['ar' => $ar, 'en' => $en];
    }

    /** @return list<array{0: string, 1: array<string, string>, 2: array<string, string>|null, 3: list<array{0: BlockType, 1: array<string, mixed>}>}> */
    private function pages(): array
    {
        $cta = [BlockType::CtaBand, [
            'title' => self::t('جاهز لطلب عرض سعر؟', 'Ready for a quotation?'),
            'text' => self::t('اختر الدرجة والكمية وميناء الوصول، ونرد عليك عبر واتساب خلال ساعات العمل.', 'Choose the grade, the quantity and the destination port, and we reply on WhatsApp during working hours.'),
        ]];

        $map = [BlockType::MarketsMap, [
            'title' => self::t('أين نسلّم', 'Where we deliver'),
            'lead' => self::t('نحمّل من موانئ جنوب العراق إلى أسواق الخليج والمشرق وشرق أفريقيا وجنوب آسيا.', 'We load at the ports of southern Iraq for markets in the Gulf, the Levant, East Africa and South Asia.'),
        ]];

        $partners = [BlockType::LogoStrip, [
            'title' => self::t('الفحص والاعتماد', 'Inspection and certification'),
        ]];

        return [
            ['home', self::t('الرئيسية', 'Home'), null, [
                [BlockType::Hero, [
                    'eyebrow' => self::t('Energy & petroleum products trading, Iraq', 'Energy & petroleum products trading, Iraq'),
                    'title' => self::t('نحو أفقٍ أرحب في تجارة الطاقة', 'Toward a wider horizon in energy trade'),
                    'lead' => self::t(
                        'شركة عراقية متخصصة في تجارة وتوريد البيتومين والكبريت والمنتجات النفطية، بشراكات موثوقة وتسليم منضبط من المصدر إلى موقعك.',
                        'An Iraqi company trading and supplying bitumen, sulfur and petroleum products, with dependable partners and disciplined delivery from source to your site.',
                    ),
                ]],
                [BlockType::Statement, [
                    'text' => self::t('من أنهار بلاد الرافدين إلى أسواق العالم', 'From the rivers of Mesopotamia to the markets of the world'),
                    'lead' => self::t(
                        'نوفّر البيتومين والكبريت والمنتجات النفطية بمواصفات معتمدة، ونرافق كل شحنة من المصدر حتى موقعك.',
                        'We supply bitumen, sulfur and petroleum products to certified specifications, and stay with every shipment from source to your site.',
                    ),
                ]],
                [BlockType::Showcase, [
                    'title' => self::t('منتجاتنا', 'Our products'),
                    'lead' => self::t('مواصفات معتمدة، فحص مستقل لكل شحنة، وتعبئة تناسب مشروعك.', 'Certified specifications, independent inspection of every shipment, and packing that suits your project.'),
                ]],
                [BlockType::FeaturedGrades, [
                    'title' => self::t('درجات مختارة', 'Featured grades'),
                ]],
                [BlockType::FeatureList, [
                    'eyebrow' => self::t('لماذا صرح الأفق', 'Why Sarh Al-Ofuq'),
                    'title' => self::t('من المصدر إلى موقعك، خطوة بخطوة', 'From source to your site, step by step'),
                    'items' => [
                        ['title' => self::t('التوريد', 'Sourcing'), 'text' => self::t(
                            'نشتري من مصافٍ ومنتجين نعرفهم، ونطابق كل شحنة مع المواصفة المطلوبة قبل التحميل.',
                            'We buy from refineries and producers we know, and match every cargo to the required specification before loading.',
                        )],
                        ['title' => self::t('الجودة والفحص', 'Quality and inspection'), 'text' => self::t(
                            'فحص مستقل عند التحميل، وشهادة تحليل لكل شحنة وفق طرق ASTM وEN.',
                            'Independent inspection at loading, and a certificate of analysis for every shipment to ASTM and EN methods.',
                        )],
                        ['title' => self::t('الشحن والموانئ', 'Logistics and ports'), 'text' => self::t(
                            'تحميل من أم قصر والبصرة، بحراً أو براً، بالتعبئة التي يحتاجها موقعك.',
                            'Loading at Umm Qasr and Basra, by sea or by road, in the packing your site needs.',
                        )],
                        ['title' => self::t('المستندات وتمويل التجارة', 'Documentation and trade finance'), 'text' => self::t(
                            'عقود وفواتير ومستندات شحن جاهزة للاعتماد المستندي أو الدفع المسبق.',
                            'Contracts, invoices and shipping documents ready for a letter of credit or advance payment.',
                        )],
                    ],
                ]],
                [BlockType::StatRow, ['title' => self::t('بالأرقام', 'In figures')]],
                $map,
                $partners,
                $cta,
            ]],

            ['products', self::t('منتجاتنا', 'Our products'),
                self::t('اختر المنتج والمواصفة التي تحتاجها، واطلب عرض السعر. نكمل معك على واتساب.', 'Choose the product and the spec you need, then request a quotation. We continue with you on WhatsApp.'), [
                    [BlockType::SitePhotos, [
                        'title' => self::t('من مواقعنا', 'From our sites'),
                        'lead' => self::t('صور حقيقية من مواقع العمل والتحميل.', 'Real photos of our work and loading sites.'),
                        'show' => 'sites',
                    ]],
                    [BlockType::SitePhotos, [
                        'title' => self::t('فحص البيتومين', 'Bitumen testing'),
                        'lead' => self::t('أجهزة الفحوص المخبرية للبيتومين وخطواتها.', 'The tools and steps of laboratory tests on bitumen.'),
                        'show' => 'lab',
                    ]],
                ]],
            ['about', self::t('من نحن', 'About us'), self::t(
                'شركة عراقية لتجارة وتوريد البيتومين والكبريت والمنتجات النفطية، من المصدر إلى موقعك.',
                'An Iraqi company trading and supplying bitumen, sulfur and petroleum products, from source to your site.',
            ), [
                [BlockType::Statement, [
                    'text' => self::t('صرحٌ يمتد من بلاد الرافدين إلى أسواق العالم', 'An edifice that grows from Mesopotamia to the markets of the world'),
                ]],
                [BlockType::Split, [
                    'eyebrow' => self::t('الشركة', 'The company'),
                    'title' => self::t('تجارة منضبطة بالمواصفة', 'Trade held to the specification'),
                    'text' => self::t(
                        "صرح الأفق شركة عراقية للتجارة العامة والاستيراد والتصدير، مقرها بغداد.\n\nنوفّر البيتومين والكبريت والمنتجات النفطية للمقاولين والمصانع والموزعين، ونتابع كل طلب من عرض السعر حتى وصول الشحنة.",
                        "Sarh Al-Ofuq is an Iraqi general trading, import and export company based in Baghdad.\n\nWe supply bitumen, sulfur and petroleum products to contractors, plants and distributors, and follow every order from the quotation to the delivery.",
                    ),
                    'side' => 'start',
                    'link' => 'products.index',
                    'link_label' => self::t('تصفّح المنتجات', 'Browse the products'),
                ]],
                [BlockType::FeatureList, [
                    'eyebrow' => self::t('قصة الشعار', 'The story of the mark'),
                    'title' => self::t('لكل خط في شعارنا معنى', 'Every line in our mark means something'),
                    'items' => [
                        ['title' => self::t('الأفق', 'The horizon'), 'text' => self::t(
                            'أقواس الأفق هي اسمنا: الأفق الذي نعمل نحوه، أوسع من كل شحنة.',
                            'The horizon arcs are our name, Al-Ofuq: the horizon we work toward, wider than any one shipment.',
                        )],
                        ['title' => self::t('الشروق', 'The sunrise'), 'text' => self::t(
                            'النقطة الكهرمانية على خط الأفق شمسٌ تشرق: يوم عمل جديد، ووضوح في كل اتفاق.',
                            'The amber dot on the horizon line is the sun rising: a new working day, and clarity in every agreement.',
                        )],
                        ['title' => self::t('النهران', 'The two rivers'), 'text' => self::t(
                            'دجلة والفرات يلتقيان في شط العرب قرب موانئنا، كما يلتقي المنتج بسوقه.',
                            'The Tigris and the Euphrates meet at the Shatt al-Arab near our ports, as a product meets its market.',
                        )],
                        ['title' => self::t('الصرح', 'The edifice'), 'text' => self::t(
                            'الشريط الكحلي في الأسفل هو الأساس: صرحٌ يُبنى على مواصفات وعقود واضحة.',
                            'The navy band at the base is the foundation: an edifice built on clear specifications and contracts.',
                        )],
                    ],
                ]],
                $cta,
            ]],

            ['quality', self::t('الجودة', 'Quality'), self::t(
                'مواصفات معتمدة وفحص مستقل لكل شحنة.',
                'Certified specifications and independent inspection of every shipment.',
            ), [
                [BlockType::Split, [
                    'eyebrow' => self::t('المواصفات', 'Specifications'),
                    'title' => self::t('نبيع بالمواصفة، لا بالوصف', 'We sell to a specification, not a description'),
                    'text' => self::t(
                        'لكل درجة مواصفة مرجعية (ASTM أو EN) وقيم اختبار نموذجية منشورة في صفحتها. المواصفة الملزمة هي ما يُثبت في العقد وفي شهادة الفحص.',
                        'Every grade has a reference standard (ASTM or EN) and typical test values published on its page. The binding specification is the one in the contract and the inspection certificate.',
                    ),
                    'side' => 'end',
                    'link' => 'products.index',
                    'link_label' => self::t('مواصفات الدرجات', 'Grade specifications'),
                ]],
                [BlockType::FeatureList, [
                    'eyebrow' => self::t('كيف نفحص', 'How we inspect'),
                    'title' => self::t('أربع خطوات قبل أن تغادر الشحنة', 'Four steps before a shipment leaves'),
                    'items' => [
                        ['title' => self::t('أخذ العينات', 'Sampling'), 'text' => self::t('عينات من كل دفعة عند التحميل، تُختم وتُحفظ.', 'Samples from every batch at loading, sealed and kept.')],
                        ['title' => self::t('التحليل المخبري', 'Lab testing'), 'text' => self::t('الاختراق ونقطة التليّن والمطيلية وغيرها، وفق طرق ASTM.', 'Penetration, softening point, ductility and more, to ASTM methods.')],
                        ['title' => self::t('الفحص المستقل', 'Independent inspection'), 'text' => self::t('جهة فحص يتفق عليها الطرفان تشهد التحميل وتحلل العينات.', 'An inspector agreed by both sides witnesses loading and tests the samples.')],
                        ['title' => self::t('الشهادة', 'The certificate'), 'text' => self::t('شهادة تحليل مع مستندات الشحن، مقابل المواصفة المتفق عليها.', 'A certificate of analysis with the shipping documents, against the agreed specification.')],
                    ],
                ]],
                $partners,
                [BlockType::Faq, [
                    'title' => self::t('أسئلة عن الجودة', 'Questions about quality'),
                    'items' => [
                        ['question' => self::t('هل يمكن أن نختار جهة الفحص؟', 'Can we choose the inspection company?'), 'answer' => self::t('نعم. نتفق على جهة الفحص في العقد، ويمكن أن تكون من اختياركم.', 'Yes. The inspector is agreed in the contract, and it can be one you choose.')],
                        ['question' => self::t('هل القيم المنشورة مضمونة؟', 'Are the published values guaranteed?'), 'answer' => self::t('هي قيم نموذجية. القيم الملزمة هي ما يُثبت في العقد وفي شهادة الفحص.', 'They are typical values. The binding values are those in the contract and the inspection certificate.')],
                        ['question' => self::t('هل تصلنا شهادة التحليل قبل الدفع؟', 'Do we receive the certificate before paying?'), 'answer' => self::t('نعم، ترافق شهادة التحليل مستندات الشحن، وهي من مستندات الاعتماد المستندي عادةً.', 'Yes. The certificate of analysis comes with the shipping documents, and is usually one of the documents of a letter of credit.')],
                    ],
                ]],
                $cta,
            ]],

            ['logistics', self::t('الشحن والتعبئة', 'Logistics'), self::t(
                'موانئ التحميل وشروط التسليم والتعبئة.',
                'Loading ports, delivery terms and packing.',
            ), [
                [BlockType::Split, [
                    'eyebrow' => self::t('الموانئ', 'Ports'),
                    'title' => self::t('من موانئ جنوب العراق', 'From the ports of southern Iraq'),
                    'text' => self::t(
                        'نحمّل بحراً من ميناء أم قصر وموانئ البصرة، ونشحن براً إلى دول الجوار. نرتب الشحن حتى ميناء الوصول، أو نسلّم على ظهر الباخرة، حسب شرط التسليم.',
                        'We load by sea at Umm Qasr and the ports of Basra, and by road to neighbouring countries. We arrange freight to your port, or deliver on board, depending on the delivery terms.',
                    ),
                    'side' => 'start',
                ]],
                [BlockType::FeatureList, [
                    'eyebrow' => self::t('شروط التسليم', 'Delivery terms'),
                    'title' => self::t('نعمل بشروط إنكوترمز 2020', 'We work to Incoterms 2020'),
                    'items' => [
                        ['title' => self::t('FOB', 'FOB'), 'text' => self::t('التسليم على ظهر الباخرة في ميناء التحميل.', 'Delivered on board at the loading port.')],
                        ['title' => self::t('CFR', 'CFR'), 'text' => self::t('ندفع الشحن حتى ميناء الوصول، والتأمين عليكم.', 'We pay freight to the destination port; insurance is yours.')],
                        ['title' => self::t('CIF', 'CIF'), 'text' => self::t('الشحن والتأمين حتى ميناء الوصول علينا.', 'Freight and insurance to the destination port are ours.')],
                        ['title' => self::t('DAP', 'DAP'), 'text' => self::t('التسليم في موقعكم، والتخليص الجمركي عليكم.', 'Delivered at your site; import clearance is yours.')],
                    ],
                ]],
                $map,
                [BlockType::Faq, [
                    'title' => self::t('أسئلة عن الشحن', 'Questions about shipping'),
                    'items' => [
                        ['question' => self::t('ما الحد الأدنى للطلب؟', 'What is the minimum order?'), 'answer' => self::t('يختلف حسب الدرجة والتعبئة، وتذكره صفحة كل درجة، ويؤكده عرض السعر.', 'It depends on the grade and the packing. Each grade page states it, and the quotation confirms it.')],
                        ['question' => self::t('كم تستغرق الشحنة؟', 'How long does a shipment take?'), 'answer' => self::t('يعتمد على الميناء والكمية والتعبئة. نذكر موعد التحميل المتوقع في عرض السعر.', 'It depends on the port, the quantity and the packing. The quotation gives the expected loading date.')],
                    ],
                ]],
                $cta,
            ]],

            ['markets', self::t('الأسواق', 'Markets'), self::t(
                'الدول التي نشحن إليها من العراق.',
                'The countries we ship to from Iraq.',
            ), [
                [BlockType::MarketsMap, []],
                [BlockType::RichText, [
                    'title' => self::t('لا ترى بلدك؟', 'Don’t see your country?'),
                    'body' => self::t(
                        'نشحن إلى أسواق جديدة عند الطلب. أرسل طلب عرض سعر مع ميناء الوصول، ونرد عليك بالخيارات المتاحة.',
                        'We open new markets on request. Send a quotation request with your destination port, and we reply with the options.',
                    ),
                ]],
                $cta,
            ]],

            ['contact', self::t('تواصل معنا', 'Contact'), self::t(
                'نرد على واتساب والبريد خلال ساعات العمل.',
                'We reply on WhatsApp and by email during working hours.',
            ), [
                [BlockType::Contact, []],
            ]],

            ['privacy', self::t('سياسة الخصوصية', 'Privacy policy'), null, [
                [BlockType::RichText, ['body' => self::t($this->privacy('ar'), $this->privacy('en'))]],
            ]],

            ['terms', self::t('الشروط والأحكام', 'Terms of use'), null, [
                [BlockType::RichText, ['body' => self::t($this->terms('ar'), $this->terms('en'))]],
            ]],
        ];
    }

    /** PLACEHOLDER: describes what the site does today; to be reviewed by the company's lawyer. */
    private function privacy(string $locale): string
    {
        return $locale === 'ar' ? <<<'MD'
            ## ما نجمعه

            عند طلب عرض سعر نحفظ ما تكتبه في النموذج: الاسم والشركة والبلد والمدينة أو الميناء ورقم الهاتف والبريد وتفاصيل الطلب. ونحفظ معه الصفحة التي أرسلت منها والحملة التي أوصلتك إلينا إن وُجدت، ونسخة مشفّرة من عنوان IP لا يمكن إرجاعها إلى العنوان.

            ## لماذا نجمعه

            لنرد على طلبك ونعدّ عرض السعر، ولنتواصل معك بخصوصه عبر واتساب أو الهاتف أو البريد. لا نبيع بياناتك ولا نشاركها لأغراض تسويقية.

            ## أين نحفظه ومدة الحفظ

            على خوادم الشركة، ويطّلع عليه فريق المبيعات فقط. نحتفظ بالطلبات ما دامت لازمة للتعامل التجاري والالتزامات القانونية.

            ## حقوقك

            يمكنك أن تطلب نسخة من بياناتك أو تصحيحها أو حذفها بمراسلتنا عبر صفحة التواصل.

            ## ملفات تعريف الارتباط

            نستخدم ملف جلسة ضرورياً لعمل الموقع فقط. ويحفظ متصفحك اسمك وبيانات التواصل لتعبئة الطلب التالي، ويمكنك مسحها من النموذج.
            MD : <<<'MD'
            ## What we collect

            When you request a quotation we keep what you write in the form: your name, company, country, city or port, phone number, email and the details of the order. With it we keep the page you sent it from, the campaign that brought you to us if there was one, and a one-way hash of your IP address that cannot be turned back into the address.

            ## Why we collect it

            To answer your request and prepare the quotation, and to contact you about it on WhatsApp, by phone or by email. We do not sell your data or share it for marketing.

            ## Where we keep it, and for how long

            On the company's servers, where only the sales team sees it. We keep requests for as long as the business relationship and our legal obligations need them.

            ## Your rights

            You can ask for a copy of your data, or for it to be corrected or deleted, by writing to us from the contact page.

            ## Cookies

            We use one session cookie that the site needs to work. Your browser keeps your name and contact details to fill in your next request; you can clear them from the form.
            MD;
    }

    /** PLACEHOLDER: to be reviewed by the company's lawyer. */
    private function terms(string $locale): string
    {
        return $locale === 'ar' ? <<<'MD'
            ## المعلومات على الموقع

            المواصفات المنشورة قيم نموذجية للتعريف بالمنتج. المواصفة الملزمة هي ما يُثبت في العقد وفي شهادة الفحص.

            ## عروض الأسعار

            طلب عرض السعر لا يُلزم أي طرف. العرض الذي نرسله يحدد السعر والكمية وشروط التسليم والدفع ومدة صلاحيته، ولا يصبح ملزماً إلا بعقد موقّع.

            ## الملكية

            الشعار والصور والنصوص على هذا الموقع ملك لشركة صرح الأفق، ولا يجوز استخدامها دون إذن مكتوب.

            ## القانون المطبّق

            تخضع هذه الشروط لقوانين جمهورية العراق.
            MD : <<<'MD'
            ## Information on the site

            The published specifications are typical values that describe the product. The binding specification is the one in the contract and the inspection certificate.

            ## Quotations

            A quotation request binds neither side. The offer we send states the price, quantity, delivery and payment terms and how long it is valid, and becomes binding only through a signed contract.

            ## Ownership

            The mark, photos and text on this site belong to Sarh Al-Ofuq and may not be used without written permission.

            ## Governing law

            These terms are governed by the laws of the Republic of Iraq.
            MD;
    }
}
