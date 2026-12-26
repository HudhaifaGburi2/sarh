<?php

namespace App\Livewire;

use App\Catalogue\Choice;
use App\Enums\Incoterm;
use App\Enums\PaymentTerms;
use App\Enums\QuoteStatus;
use App\Livewire\Account\SignIn;
use App\Models\Media;
use App\Models\PackingType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\QuoteRequest;
use App\Quotes\SubmitQuote;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\Turnstile;
use App\WhatsApp\WhatsAppChannel;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use libphonenumber\PhoneNumberUtil;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * The quotation request form: in the quote sheet on every public page (sheet: true, loaded
 * when the sheet first opens) and inline on /quote, where links opened in a new tab land.
 * The flow is in docs/website-build-prompt-and-vision.md, "WhatsApp quote flow".
 *
 * @property-read Product|null $product
 * @property-read ProductCategory|null $card
 * @property-read array<string, Choice> $choices
 * @property-read Media|null $photo
 * @property-read array<string, array{label: string, icon: string}> $packingOptions
 */
class QuoteForm extends Component
{
    /** Five requests a minute from one address, twenty a day from one phone number. */
    public const PER_MINUTE_PER_IP = 5;

    public const PER_DAY_PER_PHONE = 20;

    #[Locked]
    public bool $sheet = false;

    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public ?int $mediaId = null;

    /** The card they came from (ADR 0025), instead of one grade. */
    #[Locked]
    public ?int $categoryId = null;

    public string $choice = '';

    public bool $choosingProduct = false;

    public string $name = '';

    public string $company = '';

    public string $country = '';

    public string $destination = '';

    public string $phoneCountry = '';

    public string $phone = '';

    public string $email = '';

    public string $quantity = '';

    public string $packing = '';

    public string $incoterm = '';

    public string $deliveryWindow = '';

    public string $payment = '';

    public string $notes = '';

    public bool $consent = false;

    /** Separate and never required: offers later, apart from the answer to this request. */
    public bool $offers = false;

    /** Honeypot: hidden from people, filled in by form-filling bots. */
    public string $trap = '';

    public string $turnstileToken = '';

    /** Set once the request is stored: the success view shows instead of the form. */
    #[Locked]
    public ?string $reference = null;

    #[Locked]
    public ?string $whatsappUrl = null;

    #[Locked]
    public ?string $openedUrl = null;

    public function mount(?int $product = null, ?int $photo = null, bool $sheet = false, ?int $category = null, ?string $choice = null, ?string $packing = null): void
    {
        $this->sheet = $sheet;
        $this->select($product, $photo, $category, $choice, $packing);
    }

    /** Called by the sheet each time it opens from a "Request quotation" link or a product's card. */
    public function prefill(?int $product = null, ?int $photo = null, ?int $category = null, ?string $choice = null, ?string $packing = null): void
    {
        if ($this->reference !== null) {
            $this->startOver();
        }

        $this->select($product, $photo, $category, $choice, $packing);
        $this->resetValidation();
    }

    public function chooseProduct(): void
    {
        $this->choosingProduct = true;
    }

    /** The product select in the form ("change", or a general request when empty): a grade, or a card as "c5". */
    public function pick(string $value): void
    {
        preg_match('/^(c?)(\d+)$/', $value, $found);
        $id = isset($found[2]) ? (int) $found[2] : null;

        ($found[1] ?? '') === 'c' ? $this->select(null, null, $id) : $this->select($id, null);
        $this->choosingProduct = $this->productId === null && $this->categoryId === null;
    }

    public function updatedChoice(): void
    {
        unset($this->product);
    }

    /** The browser's time zone names the country, so most people never look for their dial code. */
    public function locate(string $timezone): void
    {
        if ($this->phoneCountry !== '' || $this->country !== '' || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return;
        }

        $location = (new DateTimeZone($timezone))->getLocation();
        $this->phoneCountry = $this->country = (string) Countries::fromAlpha2(is_array($location) ? $location['country_code'] : null);
    }

    public function updatedPhone(string $value): void
    {
        $this->phone = Digits::latin($value);
    }

    public function updatedQuantity(string $value): void
    {
        $this->quantity = Digits::number($value);
    }

    public function startOver(): void
    {
        $this->reset(['reference', 'whatsappUrl', 'openedUrl', 'quantity', 'packing', 'incoterm', 'deliveryWindow', 'payment', 'notes', 'consent', 'offers', 'trap', 'turnstileToken']);
    }

    public function submit(SubmitQuote $submit, WhatsAppChannel $whatsapp): void
    {
        $this->quantity = Digits::number($this->quantity);
        $this->phone = Digits::latin($this->phone);
        $data = $this->validate();

        $phone = $this->e164();
        $this->throttle($phone);

        if (! Turnstile::verify($this->turnstileToken, request()->ip())) {
            $this->dispatch('turnstile-reset');

            throw ValidationException::withMessages(['turnstileToken' => __('quote.errors.turnstile')]);
        }

        $quote = $submit([
            'customer_name' => trim($data['name']),
            'company' => trim($data['company']),
            'country_iso3' => $data['country'],
            'destination_port' => trim($data['destination']) ?: null,
            'phone_e164' => $phone,
            'email' => $data['email'] ?: null,
            'quantity_mt' => $data['quantity'],
            'packing_key' => $data['packing'] ?: null,
            'incoterm' => $data['incoterm'] ?: null,
            'delivery_window' => $data['deliveryWindow'] ?: null,
            'payment_terms' => $data['payment'] ?: null,
            'notes' => trim($data['notes']) ?: null,
            // A filled honeypot is kept for staff to check, but announced to no one.
            'status' => $this->trap !== '' ? QuoteStatus::Spam : QuoteStatus::New,
            'offers_consent_at' => $this->offers ? now() : null,
        ], $this->product, $this->photo, request(), $this->asked(), $this->card);

        $this->reference = $quote->reference;
        session()->put(SignIn::PHONE_KEY, $phone);
        $this->whatsappUrl = $whatsapp->quoteLink($quote);
        $this->openedUrl = $this->whatsappUrl ? URL::temporarySignedRoute('quotes.opened', now()->addDay(), ['quote' => $quote]) : null;

        // For analytics (quote_submit): what was asked for, never who asked. Window events are
        // readable by any script on the page, so no name, phone or email goes in them.
        $this->dispatch('quote-sent',
            grade: $this->product->slug ?? $this->card?->slug,
            form: $this->sheet ? 'sheet' : 'page',
            whatsapp: $this->whatsappUrl !== null,
        );
    }

    /** @return array<string, list<mixed>> */
    protected function rules(): array
    {
        $packing = array_keys($this->packingOptions());

        return [
            'name' => ['required', 'string', 'max:120'],
            'company' => ['required', 'string', 'max:160'],
            'country' => ['required', Rule::in(array_keys($this->countries()))],
            'destination' => ['nullable', 'string', 'max:120'],
            'phoneCountry' => ['nullable', Rule::in(array_keys($this->countries()))],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->e164() === null) {
                    $fail(__('quote.errors.phone'));
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'choice' => ['nullable', Rule::in(array_keys($this->choices()))],
            'offers' => ['boolean'],
            'packing' => [$packing === [] ? 'nullable' : 'required', Rule::in($packing)],
            'incoterm' => ['nullable', Rule::enum(Incoterm::class)],
            'deliveryWindow' => ['nullable', Rule::in(array_keys($this->months()))],
            'payment' => ['nullable', Rule::enum(PaymentTerms::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
            'trap' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'required' => __('quote.errors.required'),
            'max' => __('quote.errors.max'),
            'in' => __('quote.errors.choose'),
            'enum' => __('quote.errors.choose'),
            'email.email' => __('quote.errors.email'),
            'quantity.numeric' => __('quote.errors.quantity'),
            'quantity.gt' => __('quote.errors.quantity'),
            'quantity.max' => __('quote.errors.quantity'),
            'deliveryWindow.in' => __('quote.errors.month'),
            'consent.accepted' => __('quote.errors.consent'),
        ];
    }

    #[Computed]
    public function product(): ?Product
    {
        if ($card = $this->card()) {
            // Every choice of the card has the specs of the same grade: it is that grade, whatever they call it.
            $grades = collect($this->choices())->map(fn (Choice $choice): ?Product => $choice->product);
            $sole = $grades->filter()->count() === $grades->count() && $grades->unique('id')->count() === 1 ? $grades->first() : null;

            return ($this->choices()[$this->choice]->product ?? null)?->setRelation('category', $card) ?? ($this->choice === '' ? $sole?->setRelation('category', $card) : null);
        }

        return $this->productId ? Product::query()->published()->forCards()->find($this->productId) : null;
    }

    #[Computed]
    public function card(): ?ProductCategory
    {
        return $this->categoryId ? ProductCategory::query()->published()->forCards()->find($this->categoryId) : null;
    }

    /** @return array<string, Choice> */
    #[Computed]
    public function choices(): array
    {
        return $this->card()?->cardChoices()->all() ?? [];
    }

    /** @return array<int, string> the cards for the product select */
    #[Computed]
    public function cardOptions(): array
    {
        return ProductCategory::query()->published()->ordered()->get()->mapWithKeys(fn (ProductCategory $card): array => [$card->id => $card->localized('name')->text])->all();
    }

    #[Computed]
    public function photo(): ?Media
    {
        if ($card = $this->card()) {
            return $card->shareImage();
        }

        $product = $this->product();

        if (! $product) {
            return null;
        }

        $media = $this->mediaId ? $product->media->firstWhere('id', $this->mediaId) : $product->cardImage();

        return $media instanceof Media ? $media : null;
    }

    /** @return array<string, array<int, string>> category name => [product id => name] */
    #[Computed]
    public function productOptions(): array
    {
        return Product::query()->published()->ordered()->with('category')->get()
            ->groupBy(fn (Product $product): string => $product->category->localized('name')->text)
            ->map(fn (Collection $products): array => $products->mapWithKeys(fn (Product $product): array => [$product->id => $product->localized('name')->text])->all())
            ->all();
    }

    /** @return array<string, array{label: string, icon: string}> the grade's packing, or every type for a general request */
    #[Computed]
    public function packingOptions(): array
    {
        $types = $this->card()?->packingTypes() ?? $this->product()?->packingTypes() ?? PackingType::byKey()->values();

        return collect($types)->mapWithKeys(fn (PackingType $type): array => [
            $type->key => ['label' => $type->localized('name')->keepUnits()->text, 'icon' => $type->icon ?: 'package'],
        ])->all();
    }

    /** @return array<string, string> */
    #[Computed]
    public function countries(): array
    {
        return Countries::all();
    }

    /** @return array<string, string> alpha-3 => "+962", in the order of countries() */
    #[Computed]
    public function dialCodes(): array
    {
        $util = PhoneNumberUtil::getInstance();
        $codes = [];

        foreach (array_keys($this->countries()) as $alpha3) {
            $code = $util->getCountryCodeForRegion((string) Countries::alpha2($alpha3));
            if ($code > 0) {
                $codes[$alpha3] = "+{$code}";
            }
        }

        return $codes;
    }

    /** @return array<string, string> the next twelve months: "2027-02" => "February 2027" */
    #[Computed]
    public function months(): array
    {
        $months = [];
        $start = Carbon::now(config('sarh.display_timezone'))->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $month = $start->copy()->addMonths($i);
            $months[$month->format('Y-m')] = $month->locale(app()->getLocale())->translatedFormat('F Y');
        }

        return $months;
    }

    /** @return array<string, string> */
    #[Computed]
    public function incoterms(): array
    {
        return collect(Incoterm::cases())->mapWithKeys(fn (Incoterm $term): array => [$term->value => $term->value.' · '.$term->description()])->all();
    }

    /** @return array<string, string> */
    #[Computed]
    public function payments(): array
    {
        return collect(PaymentTerms::cases())->mapWithKeys(fn (PaymentTerms $terms): array => [$terms->value => $terms->getLabel()])->all();
    }

    public function render(): View
    {
        return view('livewire.quote-form', [
            'whatsappConfigured' => app(WhatsAppChannel::class)->takesQuotes(),
            'asked' => $this->reference ? QuoteRequest::query()->where('reference', $this->reference)->first()?->productName() : null,
            'toBot' => app(WhatsAppChannel::class)->quotesGoToBot(),
            'turnstileKey' => Turnstile::enabled() ? Turnstile::siteKey() : null,
        ]);
    }

    public function placeholder(): View
    {
        return view('livewire.quote-form-placeholder');
    }

    private function select(?int $product, ?int $photo, ?int $category = null, ?string $choice = null, ?string $packing = null): void
    {
        $this->categoryId = $category && ProductCategory::query()->published()->whereKey($category)->exists() ? $category : null;
        $product = $this->categoryId ? null : $product;
        $found = $product ? Product::query()->published()->forCards()->find($product) : null;

        $this->productId = $found?->id;
        $this->mediaId = $found && $photo && $found->media->whereIn('collection_name', ['hero', 'gallery'])->contains('id', $photo) ? $photo : null;
        $this->choosingProduct = false;
        unset($this->product, $this->photo, $this->packingOptions, $this->card, $this->choices);
        $this->choice = array_key_exists((string) $choice, $this->choices()) ? (string) $choice : '';
        $this->packing = filled($packing) ? $packing : $this->packing;

        if ($this->packing !== '' && ! array_key_exists($this->packing, $this->packingOptions())) {
            $this->packing = '';
        }

        // A single packing option needs no choice.
        if ($this->packing === '' && ($found || $this->categoryId) && count($this->packingOptions()) === 1) {
            $this->packing = (string) array_key_first($this->packingOptions());
        }
    }

    /**
     * What they asked for on the card, in words that the catalogue does not say by itself.
     *
     * @return array{name?: string, standard?: string}
     */
    private function asked(): array
    {
        $choice = $this->choices()[$this->choice] ?? null;
        $card = $this->card();

        if (! $card || ($choice === null && $this->product())) {
            return [];
        }

        $name = ($this->product() ?? $card)->localized('name')->text;

        return array_filter([
            'name' => match (true) {
                $choice === null || str_contains($name, $choice->name->text) => $name,
                $choice->product !== null => "{$name} ({$choice->name->text})",
                default => "{$name} · {$choice->name->text}",
            },
            'standard' => $choice?->note,
        ]);
    }

    /** The number in E.164, read with the chosen country code unless it starts with "+". */
    private function e164(): ?string
    {
        $region = Countries::exists($this->phoneCountry) ? Countries::alpha2($this->phoneCountry) : null;

        if (trim($this->phone) === '' || ($region === null && ! str_starts_with(ltrim($this->phone), '+'))) {
            return null;
        }

        try {
            $number = new PhoneNumber($this->phone, $region);

            return $number->isValid() ? $number->formatE164() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function throttle(?string $phone): void
    {
        $keys = [
            ['quote:ip:'.sha1((string) request()->ip()), self::PER_MINUTE_PER_IP, 60],
            ['quote:phone:'.$phone, self::PER_DAY_PER_PHONE, 86400],
        ];

        foreach ($keys as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'form' => __('quote.errors.too_many', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]),
                ]);
            }
        }

        foreach ($keys as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }
}
