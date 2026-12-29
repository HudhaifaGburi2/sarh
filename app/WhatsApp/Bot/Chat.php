<?php

namespace App\WhatsApp\Bot;

use App\Drivers\DriverProfile;
use App\Drivers\HomeCountry;
use App\Enums\DriverDocument;
use App\Enums\DriverStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentPaperKind;
use App\Enums\Source;
use App\Merchants\MerchantAccount;
use App\Models\Driver;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Partners\Partners;
use App\PhoneLogin\PhoneAccount;
use App\Support\Origin;
use App\WhatsApp\Incoming;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/** One chat while a message is answered: who writes, their driver's file, and the few notes kept between messages. */
final class Chat
{
    /** So many photos can wait for "what is this?"; a driver may send a whole album. */
    private const PHOTOS = 10;

    private ?Driver $driver = null;

    /** @var Collection<int, Organization>|null */
    private ?Collection $merchants = null;

    public function __construct(public readonly WhatsAppConversation $conversation, private readonly ?Incoming $incoming = null, private readonly ?CarbonInterface $at = null) {}

    /** Who asks the application for something. WhatsApp's message id makes a delivery handled twice one action. */
    public function origin(): Origin
    {
        return new Origin($this->user(), Source::WhatsApp, $this->incoming?->id ? 'wa:'.sha1($this->incoming->id) : null, $this->at);
    }

    /** The account of this phone, if there is one. Asking creates nothing. */
    public function user(): ?User
    {
        $conversation = $this->conversation;

        if (! $conversation->user_id && $conversation->phone_e164) {
            $id = User::query()->where('phone_e164', $conversation->phone_e164)->value('id');

            if ($id) {
                $conversation->update(['user_id' => $id]);
                $conversation->unsetRelation('user');
            }
        }

        return $conversation->user()->first();
    }

    public function driver(): ?Driver
    {
        if ($this->driver) {
            return $this->driver;
        }

        $user = $this->user();
        $driver = $user?->isPhoneUser() ? $user->driver()->first() : null;

        return $this->driver = $driver?->setRelation('user', $user)->load(DriverProfile::RELATIONS);
    }

    /** @return Collection<int, Organization> the merchants this phone may ask for. WhatsApp has proved the phone, as a code would. */
    public function merchants(): Collection
    {
        if ($this->merchants) {
            return $this->merchants;
        }

        $phone = $this->conversation->phone_e164;

        if ($phone && MerchantAccount::isExpected($phone) && $user = PhoneAccount::open($phone)) {
            MerchantAccount::claim($user);
        }

        return $this->merchants = $this->companies()->where('type', OrganizationType::Merchant)->values();
    }

    /** @return Collection<int, Organization> every company this person works for, of any kind */
    public function companies(): Collection
    {
        $user = $this->user();

        return $user ? Partners::of($user) : new Collection;
    }

    /** A merchant and not a driver. Someone who is both is asked what they need. */
    public function isMerchant(): bool
    {
        return $this->get('as') !== 'driver' && ! $this->hasFile() && $this->merchants()->isNotEmpty();
    }

    /** Looking at the driver app opens an empty file. Only what is in it makes someone a driver. */
    private function hasFile(): bool
    {
        $driver = $this->driver();

        return $driver && ($driver->status !== DriverStatus::Draft || filled($driver->full_name) || $driver->readings->isNotEmpty() || $driver->media->isNotEmpty());
    }

    /** Drivers with trucks come from these countries (ADR 0009). Others are here to buy and are not asked to register. */
    public function mayBeDriver(): bool
    {
        return in_array($this->conversation->country(), HomeCountry::ALPHA2, true);
    }

    /** Abroad the menu leads to the quotation: talking to sales is offered once there is a request to talk about (ADR 0027). */
    public function isOfferedSales(): bool
    {
        return $this->mayBeDriver() || $this->merchants()->isNotEmpty();
    }

    /** Someone here to buy, or nobody has said yet: sales looks after them. */
    public function isClient(): bool
    {
        return $this->isMerchant() || ($this->driver() === null && $this->get('as') !== 'driver');
    }

    /** Opens the driver's file the first time they send something for it. WhatsApp has proved the phone. */
    public function openFile(): ?Driver
    {
        if ($this->driver()) {
            return $this->driver;
        }

        $user = $this->conversation->phone_e164 ? PhoneAccount::open($this->conversation->phone_e164, Language::ofDrivers()) : null;

        if (! $user) {
            return null;
        }

        $this->conversation->update(['user_id' => $user->id]);

        return $this->driver = DriverProfile::for($user)->setRelation('user', $user);
    }

    /** The driver's file and the companies as they are now, after an action changed them. */
    public function refresh(): self
    {
        $this->driver = null;
        $this->merchants = null;

        return $this;
    }

    /**
     * A photo we ask about. Several may wait at once, so the buttons under each question carry its key.
     *
     * @return string the key
     */
    public function keepPhoto(Incoming $incoming): string
    {
        $key = substr(sha1((string) $incoming->mediaId), 0, 8);
        $this->put('photos', array_slice([...(array) $this->get('photos'), "p{$key}" => (string) $incoming->mediaId], -self::PHOTOS));

        return $key;
    }

    /** WhatsApp's id of a photo that still waits for its answer. */
    public function photo(string $key): ?string
    {
        return ((array) $this->get('photos'))["p{$key}"] ?? null;
    }

    public function forgetPhoto(string $key): void
    {
        $this->put('photos', array_diff_key((array) $this->get('photos'), ["p{$key}" => true]) ?: null);
    }

    /** The driver chose this paper from the list; its photo comes next. */
    public function expect(DriverDocument $paper): void
    {
        $this->put('paper', [$paper->value, now()->timestamp]);
    }

    /** The driver said that the next photo is the slip of the factory's scale. */
    public function expectWeighSlip(): void
    {
        $this->put('paper', [ShipmentPaperKind::WeighSlip->value, now()->timestamp]);
    }

    public function expectsWeighSlip(): bool
    {
        return $this->named() === ShipmentPaperKind::WeighSlip->value;
    }

    /** The paper of their own named a moment ago. After an hour a photo may be anything. */
    public function expected(): ?DriverDocument
    {
        return DriverDocument::tryFrom($this->named());
    }

    private function named(): string
    {
        [$paper, $at] = (array) $this->get('paper') + [null, 0];

        return $at > now()->subHour()->timestamp ? (string) $paper : '';
    }

    public function get(string $key): mixed
    {
        return $this->conversation->state[$key] ?? null;
    }

    /** null forgets the note. */
    public function put(string $key, mixed $value): void
    {
        $state = array_filter([...$this->conversation->state ?? [], $key => $value], fn (mixed $note): bool => $note !== null);
        $this->conversation->update(['state' => $state ?: null]);
    }
}
