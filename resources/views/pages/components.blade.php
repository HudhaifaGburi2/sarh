{{--
    Living design-system documentation. Staff only, noindex. Every component in every
    state, light and dark; switch language in the header to see AR and EN.
    Components that need catalogue data (cards, gallery, spec table, quote sheet) join in steps 4 to 6.
--}}
@php
    $locale = app()->getLocale();
    $sample = $locale === 'ar'
        ? ['h' => 'بيتومين بمواصفات معتمدة', 'p' => 'درجة الاختراق', 'grade' => '60/70', 'std' => 'ASTM D946']
        : ['h' => 'Bitumen to a certified specification', 'p' => 'Penetration grade', 'grade' => '60/70', 'std' => 'ASTM D946'];

    // Panels for demos that render each theme separately (unique ids per panel).
    $themes = [
        'light' => 'min-w-0 rounded-md border border-border bg-bg p-s-6',
        'dark' => 'theme-dark min-w-0 rounded-md bg-navy-900 p-s-6 text-ink',
    ];
    $ar = $locale === 'ar';
    $f = $ar ? [
        'name' => 'الاسم الكامل', 'company' => 'الشركة', 'company_value' => 'شركة الرافدين للمقاولات', 'company_hint' => 'كما يظهر في السجل التجاري',
        'email' => 'البريد الإلكتروني', 'email_error' => 'أدخل بريداً إلكترونياً صحيحاً، مثل name@company.com', 'incoterm' => 'شرط التسليم',
        'phone' => 'رقم واتساب', 'qty' => 'الكمية', 'qty_units' => 'الكمية والتعبئة', 'notes' => 'ملاحظات', 'grade' => 'الدرجة',
        'consent' => 'أوافق على أن تتواصل معي صرح الأفق بخصوص هذا الطلب.', 'consent_error' => 'نحتاج موافقتك لنتمكن من الرد عليك.',
        'packing' => 'التعبئة', 'packing_error' => 'اختر طريقة التعبئة.', 'documents' => 'المستندات المطلوبة',
        'draft' => 'مسودة', 'published' => 'منشور', 'pending' => 'بانتظار المراجعة', 'spam' => 'رسالة مزعجة', 'new' => 'جديد',
        'drums' => 'براميل', 'bulk' => 'سائب', 'flexitank' => 'فلكسي تانك',
        'tooltip' => 'قيم نموذجية؛ المواصفات النهائية حسب العقد وشهادة الفحص.', 'tooltip_short' => 'ورقة المواصفات، 240 كيلوبايت', 'typical' => 'قيم نموذجية',
        'toast_success' => 'وصل طلبك. رقم الطلب SO-20261220-JOR-000007-O.', 'toast_info' => 'تم نسخ الرابط.', 'toast_warning' => 'لم يُفتح واتساب. اضغط «افتح واتساب» للمتابعة.', 'toast_danger' => 'تعذّر إرسال الطلب. تحقق من الاتصال وحاول مرة أخرى.',
        'open_modal' => 'افتح نافذة', 'open_drawer' => 'افتح اللوح الجانبي', 'modal_title' => 'تأكيد الطلب', 'modal_text' => 'راجع بياناتك قبل الإرسال.', 'drawer_title' => 'طلب عرض سعر',
        'tab_specs' => 'الخواص الفيزيائية والحرارية مع طرق الفحص.', 'tab_packing' => 'براميل 180 كغم، أكياس جامبو 1 طن، سائب، فلكسي تانك.', 'tab_documents' => 'شهادة التحليل، شهادة المنشأ، تقرير الفحص المستقل.',
        'clear_filters' => 'إزالة عوامل التصفية',
        'image_alt_horizon' => 'صورة مؤقتة: أفق بألوان العلامة', 'image_alt_sulfur' => 'صورة مؤقتة: كومة كبريت حبيبي',
        'statement' => 'من أنهار بلاد الرافدين إلى أسواق العالم', 'statement_lead' => 'نوفّر البيتومين والكبريت والمنتجات النفطية بمواصفات معتمدة، ونرافق كل شحنة من المصدر حتى موقعك.',
    ] : [
        'name' => 'Full name', 'company' => 'Company', 'company_value' => 'Al-Rafidain Contracting', 'company_hint' => 'As shown on your commercial registration',
        'email' => 'Email', 'email_error' => 'Enter a valid email address, like name@company.com', 'incoterm' => 'Incoterm',
        'phone' => 'WhatsApp number', 'qty' => 'Quantity', 'qty_units' => 'Quantity and packing', 'notes' => 'Notes', 'grade' => 'Grade',
        'consent' => 'Sarh Al-Ofuq may contact me about this request.', 'consent_error' => 'We need your consent to reply to you.',
        'packing' => 'Packing', 'packing_error' => 'Choose a packing option.', 'documents' => 'Documents needed',
        'draft' => 'Draft', 'published' => 'Published', 'pending' => 'Awaiting review', 'spam' => 'Spam', 'new' => 'New',
        'drums' => 'Drums', 'bulk' => 'Bulk', 'flexitank' => 'Flexitank',
        'tooltip' => 'Typical values; final specs per contract and inspection certificate.', 'tooltip_short' => 'Spec sheet, 240 KB', 'typical' => 'Typical values',
        'toast_success' => 'Request received. Your number is SO-20261220-JOR-000007-O.', 'toast_info' => 'Link copied.', 'toast_warning' => 'WhatsApp did not open. Select Open WhatsApp to continue.', 'toast_danger' => 'The request was not sent. Check your connection and try again.',
        'open_modal' => 'Open modal', 'open_drawer' => 'Open drawer', 'modal_title' => 'Confirm your request', 'modal_text' => 'Check your details before sending.', 'drawer_title' => 'Request a quotation',
        'tab_specs' => 'Physical and thermal properties with their test methods.', 'tab_packing' => 'Drums 180 kg, jumbo bags 1 MT, bulk, flexitank.', 'tab_documents' => 'Certificate of analysis, certificate of origin, independent inspection report.',
        'clear_filters' => 'Clear filters',
        'image_alt_horizon' => 'Placeholder: a horizon in brand colours', 'image_alt_sulfur' => 'Placeholder: a heap of granular sulfur',
        'statement' => 'From the rivers of Mesopotamia to the markets of the world', 'statement_lead' => 'We supply bitumen, sulfur and petroleum products to certified specifications, and stay with every shipment from source to your site.',
    ];
    $packing = $ar ? [
        'drums' => ['label' => 'براميل 180 كغم', 'hint' => 'للمواقع الصغيرة والتخزين', 'icon' => 'cylinder'],
        'bags' => ['label' => 'أكياس جامبو 1 طن', 'hint' => 'للكبريت الحبيبي والكتلي', 'icon' => 'package'],
        'bulk' => ['label' => 'سائب', 'hint' => 'صهاريج أو سفن', 'icon' => 'ship'],
        'flexi' => ['label' => 'فلكسي تانك', 'hint' => 'داخل حاوية 20 قدم', 'icon' => 'container'],
    ] : [
        'drums' => ['label' => 'Drums 180 kg', 'hint' => 'For small sites and storage', 'icon' => 'cylinder'],
        'bags' => ['label' => 'Jumbo bags 1 MT', 'hint' => 'For granular and lump sulfur', 'icon' => 'package'],
        'bulk' => ['label' => 'Bulk', 'hint' => 'Tankers or vessels', 'icon' => 'ship'],
        'flexi' => ['label' => 'Flexitank', 'hint' => 'Inside a 20 ft container', 'icon' => 'container'],
    ];
    $documents = $ar
        ? ['coa' => 'شهادة التحليل', 'coo' => 'شهادة المنشأ', 'inspection' => 'تقرير فحص مستقل', 'msds' => 'صحيفة بيانات السلامة']
        : ['coa' => 'Certificate of analysis', 'coo' => 'Certificate of origin', 'inspection' => 'Independent inspection', 'msds' => 'Safety data sheet'];
    $tabs = $ar ? ['specs' => 'المواصفات', 'packing' => 'التعبئة', 'documents' => 'المستندات'] : ['specs' => 'Specifications', 'packing' => 'Packing', 'documents' => 'Documents'];
    $faq = $ar ? [
        ['ما الحد الأدنى للطلب؟', 'يختلف حسب الدرجة وطريقة التعبئة؛ نذكره في صفحة كل درجة ونؤكده في عرض السعر.'],
        ['من يفحص الشحنة؟', 'جهة فحص مستقلة تختارها أو نقترحها، قبل التحميل وعند الوصول إذا طلبت.'],
        ['ما طرق الدفع المتاحة؟', 'اعتماد مستندي، أو تحويل مقدّم، أو الدفع مقابل المستندات.'],
    ] : [
        ['What is the minimum order?', 'It depends on the grade and packing; each grade page states it and the quotation confirms it.'],
        ['Who inspects the shipment?', 'An independent inspection company you choose or we propose, before loading and on arrival if you ask.'],
        ['Which payment terms do you accept?', 'Letter of credit, telegraphic transfer in advance, or cash against documents.'],
    ];
    $paginator = new \Illuminate\Pagination\LengthAwarePaginator(range(1, 12), 132, 12, 4, ['path' => url()->current()]);
    // PLACEHOLDER figures until the owner confirms them in admin settings (step 6).
    $stats = $ar
        ? [[12, '', 'سوقاً نخدمها'], [250000, '+', 'طن متري سنوياً'], [15, '', 'سنة خبرة'], [4, '', 'موانئ تحميل']]
        : [[12, '', 'markets served'], [250000, '+', 'metric tons a year'], [15, '', 'years of experience'], [4, '', 'loading ports']];
@endphp
<x-layouts.site title="Component library" robots="noindex, nofollow">
    <x-page-header eyebrow="Design system" title="Component library"
        lead="Every component reads resources/css/tokens.css. Switch language in the header to check Arabic (RTL) and English (LTR)." />

    <x-section>
        <x-container size="wide" class="flex flex-col gap-s-9">

            {{-- Colour --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Colour</x-heading>
                <p dir="auto" class="max-w-text text-ink-muted">Weight a layout about 60% navy or white, 25% sand, 10% teal, 5% amber. One amber accent per screen. Product colours appear only on their own product.</p>
                @foreach ($palette as $group => $names)
                    <div class="flex flex-col gap-s-2">
                        <h3 class="text-sm font-semibold capitalize">{{ $group }}</h3>
                        <div class="grid grid-cols-2 gap-s-3 sm:grid-cols-4 lg:grid-cols-7">
                            @foreach ($names as $name)
                                <figure class="overflow-hidden rounded-md border border-border bg-surface">
                                    <div class="h-16" style="background-color: var(--{{ $name }})"></div>
                                    <figcaption class="flex flex-col p-s-2 text-2xs">
                                        <span dir="ltr" class="ltr font-semibold">--{{ $name }}</span>
                                        <span dir="ltr" class="ltr text-ink-muted">{{ $tokens[$name] }}</span>
                                    </figcaption>
                                </figure>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <div class="flex flex-col gap-s-2">
                    <h3 class="text-sm font-semibold">Semantic roles (light, then inside .theme-dark)</h3>
                    @foreach (['', 'theme-dark'] as $theme)
                        <div @class(['grid grid-cols-2 gap-s-2 rounded-md p-s-3 sm:grid-cols-4 lg:grid-cols-8', $theme, 'bg-bg' => ! $theme, 'bg-navy-900' => $theme])>
                            @foreach ($semantic as $name)
                                <div class="flex items-center gap-s-2 text-2xs text-ink">
                                    <span class="size-5 shrink-0 rounded-xs ring-1 ring-border" style="background-color: var(--{{ $name }})"></span>
                                    <span dir="ltr" class="ltr truncate">{{ $name }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="grid gap-s-3 sm:grid-cols-3">
                    @foreach (\App\Enums\ProductColor::cases() as $color)
                        @php $product = $color->value; @endphp
                        <div data-product="{{ $product }}" class="flex h-24 flex-col justify-end rounded-md bg-product p-s-4 text-product-ink">
                            <span dir="ltr" class="ltr text-xs font-semibold">[data-product="{{ $product }}"]</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Type --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Type</x-heading>
                <x-library.demo title="Headings" note="Arabic: Noto Kufi Arabic 800 (levels 1–2) and 700 (3–4). English: IBM Plex Sans Arabic SemiBold, never Kufi.">
                    <div class="flex flex-col gap-s-4">
                        <x-heading :level="1">{{ $sample['h'] }}</x-heading>
                        <x-heading :level="2">{{ $sample['h'] }}</x-heading>
                        <x-heading :level="3">{{ $sample['h'] }}</x-heading>
                        <x-heading :level="4">{{ $sample['h'] }}</x-heading>
                    </div>
                </x-library.demo>
                <x-library.demo title="Display (hero only)" single>
                    <x-heading :level="1" display class="leading-heading ltr:leading-tight">{{ config('sarh.tagline.'.$locale) }}</x-heading>
                </x-library.demo>
                <x-library.demo title="Body sizes and eyebrows">
                    <div class="flex flex-col gap-s-3">
                        <x-eyebrow>Bitumen · ASTM D946</x-eyebrow>
                        <x-eyebrow>البيتومين والكبريت</x-eyebrow>
                        @foreach (['text-xl', 'text-lg', 'text-md', 'text-sm', 'text-xs', 'text-2xs'] as $size)
                            <p class="{{ $size }}"><span dir="ltr" class="ltr me-s-2 text-ink-muted">{{ $size }}</span>{{ $sample['p'] }} <x-ltr>{{ $sample['grade'] }}</x-ltr>, {{ $sample['std'] }}</p>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="LTR codes inside Arabic text (x-ltr)">
                    <p class="text-md">رقم العرض <x-ltr>SO-20261219-JOR-000003-O</x-ltr> لدرجة <x-ltr>60/70</x-ltr>، الهاتف <x-ltr>+964 770 000 0000</x-ltr>.</p>
                </x-library.demo>
            </div>

            {{-- Space, shape, depth, motion --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Space, shape, depth, motion</x-heading>
                <x-library.demo title="Space scale (4px base)" single>
                    <div class="flex flex-col gap-s-2">
                        @foreach (range(1, 11) as $n)
                            <div class="flex items-center gap-s-4 text-2xs">
                                <span dir="ltr" class="ltr w-16 shrink-0 text-ink-muted">--s-{{ $n }} {{ $tokens['s-'.$n] }}</span>
                                <span class="h-3 rounded-xs bg-teal-600" style="width: var(--s-{{ $n }})"></span>
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Radius and shadow" single>
                    <div class="flex flex-wrap gap-s-5">
                        @foreach (['xs', 'sm', 'md', 'lg', 'xl', 'pill'] as $r)
                            <div class="flex size-24 items-end justify-center border border-border bg-surface pb-s-2 text-2xs" style="border-radius: var(--radius-{{ $r }})"><span dir="ltr" class="ltr">{{ $r }}</span></div>
                        @endforeach
                        @foreach ([1, 2, 3] as $sh)
                            <div class="flex size-24 items-end justify-center rounded-md bg-surface pb-s-2 text-2xs" style="box-shadow: var(--shadow-{{ $sh }})"><span dir="ltr" class="ltr">shadow-{{ $sh }}</span></div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Motion" note="Durations collapse to 0ms under prefers-reduced-motion." single>
                    <dl class="grid grid-cols-2 gap-x-s-6 gap-y-s-1 text-xs sm:grid-cols-3" dir="ltr">
                        @foreach (['dur-1', 'dur-2', 'dur-3', 'dur-4', 'dur-5', 'dur-hero', 'ease-out', 'ease-in-out', 'ease-std', 'stagger', 'reveal-distance'] as $m)
                            <div class="flex gap-s-2"><dt class="font-semibold">--{{ $m }}</dt><dd class="text-ink-muted">{{ $tokens[$m] }}</dd></div>
                        @endforeach
                    </dl>
                </x-library.demo>
            </div>

            {{-- Brand motifs --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Brand motifs</x-heading>
                <x-library.demo title="Horizon rule with the sunrise dot" note="dot: center | start | end">
                    <div class="flex flex-col gap-s-5">
                        <x-motif.horizon-rule dot="center" />
                        <x-motif.horizon-rule dot="start" tone="muted" />
                        <x-motif.horizon-rule dot="end" />
                    </div>
                </x-library.demo>
                <x-library.demo title="Horizon arcs" note="1 to 3 thin arcs, currentColor">
                    <div class="grid grid-cols-3 gap-s-3 text-navy-300">
                        @foreach ([1, 2, 3] as $count)
                            <div class="relative h-28 overflow-hidden rounded-sm border border-border">
                                <x-motif.horizon-arcs :count="$count" class="absolute inset-0 size-full" />
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Converging rivers, base band, mark">
                    <div class="flex flex-col gap-s-5">
                        <x-motif.rivers class="h-20 w-full" />
                        <x-motif.base-band />
                        <x-motif.mark class="w-20 text-ink" />
                    </div>
                </x-library.demo>
                <x-library.demo title="Landscape (hero and campaigns only)" single>
                    <div class="theme-dark overflow-hidden rounded-md bg-navy-900">
                        <x-motif.landscape class="mx-auto h-auto w-full max-w-md" />
                    </div>
                </x-library.demo>
                <x-library.demo title="Logos" note="Reverse on navy, colour on light. Minimum width 160px. Never stretched or recoloured.">
                    <div class="flex flex-wrap items-center gap-s-6">
                        <x-logo variant="color" class="in-[.theme-dark]:hidden" />
                        <x-logo variant="reverse" class="hidden in-[.theme-dark]:block" />
                        <x-logo lockup="stacked" variant="color" :width="160" class="in-[.theme-dark]:hidden" />
                        <x-logo lockup="stacked" variant="reverse" :width="160" class="hidden in-[.theme-dark]:block" />
                        <x-logo lockup="mark" variant="color" :width="56" class="in-[.theme-dark]:hidden" />
                        <x-logo lockup="mark" variant="reverse" :width="56" class="hidden in-[.theme-dark]:block" />
                    </div>
                </x-library.demo>
            </div>

            {{-- Buttons --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Buttons</x-heading>
                @foreach (['primary', 'secondary', 'ghost', 'link', 'whatsapp'] as $variant)
                    <x-library.demo :title="ucfirst($variant)">
                        <div class="flex flex-wrap items-center gap-s-3">
                            @foreach (['sm', 'md', 'lg'] as $size)
                                <x-button :variant="$variant" :size="$size">{{ __('site.cta.request_quotation') }}</x-button>
                            @endforeach
                            <x-button :variant="$variant" icon-end="arrow-right">{{ __('site.cta.explore_products') }}</x-button>
                            <x-button :variant="$variant" loading>{{ __('site.cta.request_quotation') }}</x-button>
                            <x-button :variant="$variant" disabled>{{ __('site.cta.request_quotation') }}</x-button>
                        </div>
                    </x-library.demo>
                @endforeach
            </div>

            {{-- Icons --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Icons</x-heading>
                <x-library.demo title="Sprite icons" note="Lucide-style 1.5px stroke. Directional icons mirror in RTL. Brand glyphs only link to their service.">
                    <ul class="grid grid-cols-3 gap-s-3 sm:grid-cols-5 lg:grid-cols-6">
                        @foreach ($icons as $icon)
                            <li class="flex flex-col items-center gap-s-1 text-2xs text-ink-muted">
                                <x-icon :name="$icon" :size="24" class="text-ink" />
                                <span dir="ltr" class="ltr">{{ $icon }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-library.demo>
            </div>

            {{-- Forms --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Forms</x-heading>
                <x-library.demo title="Fields" note="48px controls, 1.5px border, 3px teal focus ring at 18%. Label, hint, error (aria-live) and required marker come from x-field." bare>
                    <div class="grid gap-s-4 lg:grid-cols-2">
                        @foreach ($themes as $t => $panel)
                            <div class="{{ $panel }} grid gap-s-5">
                                <x-input :name="'name_'.$t" :label="$f['name']" required autocomplete="name" />
                                <x-input :name="'company_'.$t" :label="$f['company']" :value="$f['company_value']" :hint="$f['company_hint']" />
                                <x-input :name="'email_'.$t" type="email" :label="$f['email']" optional ltr :error="$f['email_error']" value="sales@" />
                                <x-select :name="'incoterm_'.$t" :label="$f['incoterm']" :options="['FOB' => 'FOB', 'CFR' => 'CFR', 'CIF' => 'CIF', 'DAP' => 'DAP']" value="CIF" />
                                <x-phone-input :name="'phone_'.$t" :label="$f['phone']" required />
                                <x-number-unit :name="'qty_'.$t" :label="$f['qty']" value="500" required />
                                <x-number-unit :name="'qty2_'.$t" :label="$f['qty_units']" :units="['mt' => __('ui.units.mt'), 'drums' => __('ui.units.drums'), 'bags' => __('ui.units.bags')]" unit="drums" />
                                <x-textarea :name="'notes_'.$t" :label="$f['notes']" optional />
                                <x-input :name="'disabled_'.$t" :label="$f['grade']" value="60/70" ltr disabled />
                                <x-checkbox :name="'consent_'.$t" :label="$f['consent']" required />
                                <x-checkbox :name="'consent_err_'.$t" :label="$f['consent']" :error="$f['consent_error']" />
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Radio tiles" note="Packing options; multiple: true turns them into checkboxes." bare>
                    <div class="grid gap-s-4 lg:grid-cols-2">
                        @foreach ($themes as $t => $panel)
                            <div class="{{ $panel }} flex flex-col gap-s-6">
                                <x-radio-tiles :name="'packing_'.$t" :legend="$f['packing']" :options="$packing" value="drums" :columns="2" required />
                                <x-radio-tiles :name="'docs_'.$t" :legend="$f['documents']" :options="$documents" :value="['coa']" multiple :columns="2" />
                                <x-radio-tiles :name="'packing_err_'.$t" :legend="$f['packing']" :options="array_slice($packing, 0, 2, true)" :error="$f['packing_error']" :columns="2" />
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
            </div>

            {{-- Labels --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Badges, chips and tags</x-heading>
                <x-library.demo title="Badges" note="neutral, product (follows data-product), success, warning, danger, info">
                    <div class="flex flex-wrap items-center gap-s-2">
                        <x-badge>{{ $f['draft'] }}</x-badge>
                        @foreach (\App\Enums\ProductColor::cases() as $color)
                            <x-badge variant="product" :product="$color->value">{{ $color->getLabel() }}</x-badge>
                        @endforeach
                        <x-badge variant="success" icon="circle-check">{{ $f['published'] }}</x-badge>
                        <x-badge variant="warning">{{ $f['pending'] }}</x-badge>
                        <x-badge variant="danger">{{ $f['spam'] }}</x-badge>
                        <x-badge variant="info">{{ $f['new'] }}</x-badge>
                    </div>
                </x-library.demo>
                <x-library.demo title="Filter chips and tags" note="Chips toggle aria-pressed; tags are not interactive.">
                    <div class="flex flex-col gap-s-4">
                        <div class="flex flex-wrap gap-s-2">
                            <x-chip pressed :count="4">ASTM D946</x-chip>
                            <x-chip :count="2">EN 12591</x-chip>
                            <x-chip icon="cylinder">{{ $f['drums'] }}</x-chip>
                            <x-chip pressed removable>{{ $f['bulk'] }}</x-chip>
                            <x-chip disabled>{{ $f['flexitank'] }}</x-chip>
                        </div>
                        <div class="flex flex-wrap gap-s-2">
                            @foreach (['60/70', '80/100', '40/50', 'PG 64-22'] as $grade)
                                <x-tag ltr>{{ $grade }}</x-tag>
                            @endforeach
                        </div>
                    </div>
                </x-library.demo>
            </div>

            {{-- Overlays and feedback --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Overlays and feedback</x-heading>
                <x-library.demo title="Tooltip" note="Hover or focus the buttons. Esc hides." bare>
                    <div class="grid gap-s-4 lg:grid-cols-2">
                        @foreach ($themes as $t => $panel)
                            <div class="{{ $panel }} flex flex-wrap gap-s-6 pt-s-9">
                                <x-tooltip :text="$f['tooltip']">
                                    <x-button variant="ghost" size="sm" icon="info">{{ $f['typical'] }}</x-button>
                                </x-tooltip>
                                <x-tooltip :text="$f['tooltip_short']" placement="bottom">
                                    <x-button variant="secondary" size="sm" icon="download">PDF</x-button>
                                </x-tooltip>
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Toast" note="One live region per page. Livewire: $this->dispatch('toast', message: …, type: 'success')." single>
                    <div class="flex flex-wrap gap-s-3">
                        @foreach (['success', 'info', 'warning', 'danger'] as $type)
                            <x-button variant="ghost" size="sm" :data-toast="$type" :data-message="$f['toast_'.$type]" x-data x-on:click="$dispatch('toast', { message: $el.dataset.message, type: $el.dataset.toast })">{{ ucfirst($type) }}</x-button>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Modal and drawer" note="Native dialog: focus trap, Esc, inert page, focus returns to the opener. The drawer opens from the inline start and becomes a bottom sheet on small screens." single>
                    <div class="flex flex-wrap gap-s-3">
                        <x-button variant="secondary" id="open-demo-modal" x-data x-on:click="$dispatch('open-dialog', 'demo-modal')">{{ $f['open_modal'] }}</x-button>
                        <x-button variant="ghost" id="open-demo-drawer" x-data x-on:click="$dispatch('open-dialog', 'demo-drawer')">{{ $f['open_drawer'] }}</x-button>
                    </div>
                    <x-modal name="demo-modal" :title="$f['modal_title']" :description="$f['modal_text']">
                        <div class="grid gap-s-4">
                            <x-input name="modal_name" :label="$f['name']" required />
                            <x-select name="modal_incoterm" :label="$f['incoterm']" :options="['FOB' => 'FOB', 'CIF' => 'CIF']" />
                        </div>
                        <x-slot:footer>
                            <x-button variant="ghost" data-close>{{ __('ui.close') }}</x-button>
                            <x-button data-close>{{ __('site.cta.request_quotation') }}</x-button>
                        </x-slot:footer>
                    </x-modal>
                    <x-drawer name="demo-drawer" :title="$f['drawer_title']">
                        <div class="flex flex-col gap-s-5">
                            <x-image image="placeholder-sulfur" ratio="4/3" :alt="$f['image_alt_sulfur']" sizes="30rem" class="rounded-md" />
                            <x-number-unit name="drawer_qty" :label="$f['qty']" required />
                            <x-radio-tiles name="drawer_packing" :legend="$f['packing']" :options="$packing" :columns="2" />
                        </div>
                        <x-slot:footer>
                            <x-button class="flex-1" data-close>{{ __('site.cta.request_quotation') }}</x-button>
                        </x-slot:footer>
                    </x-drawer>
                </x-library.demo>
            </div>

            {{-- Disclosure --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Tabs and accordion</x-heading>
                <x-library.demo title="Tabs" note="Arrow keys follow the reading direction; Home and End jump." bare>
                    <div class="grid gap-s-4 lg:grid-cols-2">
                        @foreach ($themes as $t => $panel)
                            <div class="{{ $panel }}">
                                <x-tabs :id="'demo-tabs-'.$t" :tabs="$tabs" :label="$f['grade']">
                                    @foreach ($tabs as $key => $label)
                                        <x-tabs.panel :name="$key"><p class="text-ink-muted">{{ $f['tab_'.$key] }}</p></x-tabs.panel>
                                    @endforeach
                                </x-tabs>
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
                <x-library.demo title="Accordion (FAQ)" note="One open at a time within a named group." bare>
                    <div class="grid gap-s-4 lg:grid-cols-2">
                        @foreach ($themes as $t => $panel)
                            <div class="{{ $panel }}">
                                <x-accordion :name="'faq-'.$t">
                                    @foreach ($faq as $i => [$question, $answer])
                                        <x-accordion.item :title="$question" :open="$i === 0">{{ $answer }}</x-accordion.item>
                                    @endforeach
                                </x-accordion>
                            </div>
                        @endforeach
                    </div>
                </x-library.demo>
            </div>

            {{-- Loading and empty --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Loading and empty states</x-heading>
                <x-library.demo title="Skeleton" note="Shimmer stops under prefers-reduced-motion.">
                    <div class="grid gap-s-5 sm:grid-cols-[8rem_1fr]">
                        <x-skeleton shape="rect" class="aspect-4/5 w-full" />
                        <div class="flex flex-col gap-s-4">
                            <div class="flex items-center gap-s-3"><x-skeleton shape="circle" class="size-10" /><x-skeleton :lines="1" class="flex-1" /></div>
                            <x-skeleton :lines="3" />
                        </div>
                    </div>
                </x-library.demo>
                <x-library.demo title="Empty state" note="Say what happened and what to do next.">
                    <x-empty-state>
                        <x-button variant="ghost" size="sm">{{ $f['clear_filters'] }}</x-button>
                        <x-button variant="whatsapp" size="sm" :href="\App\Support\WhatsApp::link()">{{ __('site.cta.chat_sales') }}</x-button>
                    </x-empty-state>
                </x-library.demo>
            </div>

            {{-- Pagination and breadcrumbs --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Pagination and breadcrumbs</x-heading>
                <x-library.demo title="Pagination" note="Previous and next mirror in RTL; page numbers stay LTR.">
                    <x-pagination :paginator="$paginator" />
                </x-library.demo>
                <x-library.demo title="Breadcrumbs" note="Prints BreadcrumbList JSON-LD." single>
                    <x-breadcrumbs :items="[['label' => __('site.nav.products'), 'url' => route('products.index')], ['label' => __('catalogue.product_color.bitumen'), 'url' => route('products.category', 'bitumen')], ['label' => '60/70']]" />
                </x-library.demo>
            </div>

            {{-- Images --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Images</x-heading>
                <x-library.demo title="x-image" note="AVIF and WebP sources with a JPEG fallback, width and height set, blurred placeholder underneath. Lazy by default; priority marks the LCP image. Placeholder art until the photo shoot." single>
                    <div class="grid gap-s-5 md:grid-cols-[2fr_1fr]">
                        <figure class="flex flex-col gap-s-2">
                            <x-image image="placeholder-horizon" :alt="$f['image_alt_horizon']" sizes="(min-width: 68.75rem) 50vw, 100vw" class="rounded-md" />
                            <figcaption class="text-xs text-ink-muted">3:2, lazy</figcaption>
                        </figure>
                        <figure class="flex flex-col gap-s-2">
                            <x-image image="placeholder-sulfur" ratio="4/5" :alt="$f['image_alt_sulfur']" sizes="(min-width: 53.75rem) 25vw, 100vw" class="rounded-md" />
                            <figcaption class="text-xs text-ink-muted">4:5 crop, lazy</figcaption>
                        </figure>
                    </div>
                </x-library.demo>
            </div>

            {{-- Motion --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Motion</x-heading>
                <x-library.demo title="Reveals" note="data-reveal: fade-up | fade (whole blocks, never split text), data-reveal-delay up to 180ms. Figures show their value from the first paint. Instant under reduced motion." single>
                    <div class="grid gap-s-6 md:grid-cols-2">
                        @foreach (['fade-up', 'fade'] as $i => $mode)
                            <div data-reveal="{{ $mode }}" data-reveal-delay="{{ $i * 60 }}" class="rounded-md bg-surface p-s-5 shadow-1">
                                <span dir="ltr" class="ltr text-xs text-ink-muted">{{ $mode }}</span>
                                <p class="mt-s-2 font-semibold">{{ $sample['h'] }}</p>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-s-6 grid gap-s-6 md:grid-cols-2">
                        <div data-reveal="fade" class="overflow-hidden rounded-md">
                            <x-image image="placeholder-horizon" :alt="$f['image_alt_horizon']" sizes="(min-width: 53.75rem) 40vw, 100vw" />
                        </div>
                        <div class="flex flex-col justify-center gap-s-4">
                            <x-heading :level="3" data-reveal="fade-up">{{ $f['statement'] }}</x-heading>
                            <p data-reveal="fade-up" data-reveal-delay="60" class="text-ink-muted">{{ $f['statement_lead'] }}</p>
                        </div>
                    </div>
                    <dl class="mt-s-6 grid grid-cols-2 gap-s-5 md:grid-cols-4">
                        @foreach ($stats as [$value, $suffix, $label])
                            <div class="flex flex-col gap-s-1 border-t border-border pt-s-4">
                                <dt class="order-2 text-xs text-ink-muted">{{ $label }}</dt>
                                <dd class="order-1 heading text-h2"><span dir="ltr" class="ltr">{{ number_format($value) }}{{ $suffix }}</span></dd>
                            </div>
                        @endforeach
                    </dl>
                </x-library.demo>
            </div>

            {{-- Navigation --}}
            <div class="flex flex-col gap-s-6">
                <x-heading :level="2">Navigation and footer</x-heading>
                <x-library.demo title="Language switch" note="Keeps the same page and sets lang and dir.">
                    <x-lang-switch />
                </x-library.demo>
                <p dir="auto" class="max-w-text text-ink-muted">The header (transparent over the page header, solid navy after 80px of scroll, Products as a plain link, mobile sheet), the footer and the WhatsApp button (bottom inline end) are live on this page. Internal links use wire:navigate, prefetched on hover.</p>
            </div>
        </x-container>
    </x-section>
</x-layouts.site>
