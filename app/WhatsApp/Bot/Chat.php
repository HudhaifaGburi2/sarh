<?php

namespace App\WhatsApp\Bot;

use App\Drivers\DriverProfile;
use App\Enums\Source;
use App\Models\Driver;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\PhoneLogin\PhoneAccount;
use App\Support\Origin;
use App\WhatsApp\Incoming;
use Carbon\CarbonInterface;

/** One chat while a message is answered: who writes, their driver's file, and the few notes kept between messages. */
final class Chat
{
    private ?Driver $driver = null;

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

    /** Opens the driver's file the first time they send something for it. WhatsApp has proved the phone. */
    public function openFile(): ?Driver
    {
        if ($this->driver()) {
            return $this->driver;
        }

        $user = $this->conversation->phone_e164 ? PhoneAccount::open($this->conversation->phone_e164) : null;

        if (! $user) {
            return null;
        }

        $this->conversation->update(['user_id' => $user->id]);

        return $this->driver = DriverProfile::for($user)->setRelation('user', $user);
    }

    /** The driver's file as it is now, after an action changed it. */
    public function refresh(): self
    {
        $this->driver = null;

        return $this;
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
