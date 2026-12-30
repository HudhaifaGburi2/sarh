<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One person's chat with the bot (ADR 0011). Most of where they are comes from their driver's
 * file; `state` keeps only what the file does not say, and never a personal value.
 *
 * @property array<string, mixed>|null $state
 * @property string|null $locale what they wrote or chose here (App\WhatsApp\Bot\Language)
 * @property Carbon|null $last_inbound_at
 * @property Carbon|null $needs_person_at
 * @property Carbon|null $loads_opt_out_at
 * @property Carbon|null $updates_opt_out_at a merchant who stopped the news of their trucks
 */
#[Fillable(['phone_e164', 'whatsapp_user_id', 'user_id', 'locale', 'state', 'misses', 'last_inbound_at', 'needs_person_at', 'loads_opt_out_at', 'updates_opt_out_at'])]
class WhatsAppConversation extends Model
{
    protected $table = 'whatsapp_conversations';

    protected $attributes = ['misses' => 0];

    protected function casts(): array
    {
        return ['state' => 'array', 'misses' => 'integer', 'last_inbound_at' => 'datetime', 'needs_person_at' => 'datetime', 'loads_opt_out_at' => 'datetime', 'updates_opt_out_at' => 'datetime'];
    }

    /** The chat of a sender, known by phone, by WhatsApp's user id, or both. */
    public static function from(?string $phoneE164, ?string $userId): self
    {
        $ids = self::query()->where(fn ($query) => $query
            ->when($phoneE164, fn ($query) => $query->orWhere('phone_e164', $phoneE164))
            ->when($userId, fn ($query) => $query->orWhere('whatsapp_user_id', $userId)))->orderBy('id')->pluck('id');

        // Locking a row that is not there yet locks the place of other new people's rows too, and many
        // of them at once end in deadlocks. So the row is made first, and only then locked by its id.
        if ($ids->isEmpty()) {
            $ids = collect([self::query()->createOrFirst($phoneE164 ? ['phone_e164' => $phoneE164] : ['whatsapp_user_id' => $userId])->id]);
        }

        return DB::transaction(function () use ($phoneE164, $userId, $ids): self {
            $chats = self::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $byId = $userId ? $chats->firstWhere('whatsapp_user_id', $userId) : null;
            $byPhone = $phoneE164 ? $chats->firstWhere('phone_e164', $phoneE164) : null;

            // The same person wrote before they shared their phone: that chat joins the phone's.
            if ($byId && $byPhone && $byId->isNot($byPhone)) {
                $byId->update(['whatsapp_user_id' => null]);
                $byPhone->locale ??= $byId->locale;

                if ($byId->phone_e164 === null) {
                    $byId->messages()->update(['conversation_id' => $byPhone->id]);
                    $byId->delete();
                }
            }

            $conversation = $byPhone ?? $byId;

            // Another message of the same person joined or changed the chat a moment ago: look again.
            if (! $conversation) {
                return self::from($phoneE164, $userId);
            }

            // A new phone is a new account: nothing of the old one is carried over.
            if ($phoneE164 && $conversation->phone_e164 !== $phoneE164) {
                $conversation->fill(['phone_e164' => $phoneE164, 'user_id' => null, 'state' => null]);
            }

            $conversation->whatsapp_user_id = $userId ?? $conversation->whatsapp_user_id;
            $conversation->save();

            return $conversation;
        }, attempts: 5);
    }

    /** The chat of a driver who uses the bot. Someone who never wrote to it hears nothing from it. */
    public static function of(Driver $driver): ?self
    {
        return config('sarh.features.whatsapp_bot') ? self::query()->where('user_id', $driver->user_id)->first() : null;
    }

    /** The chat of a client who has written to the bot themselves; null while the bot is off. */
    public static function withClient(string $phoneE164): ?self
    {
        return config('sarh.features.whatsapp_bot') ? self::query()->where('phone_e164', $phoneE164)->whereNotNull('last_inbound_at')->first() : null;
    }

    /** Where the number is from (ISO alpha-2). Someone who hides it has the country in WhatsApp's id: "IQ.100". */
    public function country(): ?string
    {
        return $this->phone_e164 ? Phone::country($this->phone_e164) : (preg_match('/^([A-Z]{2})\./', (string) $this->whatsapp_user_id, $found) ? $found[1] : null);
    }

    /** Free-form replies are allowed for 24 hours after the driver's last message; a margin covers the queue. */
    public function isWindowOpen(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subHours(24)->addMinutes(10));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WhatsAppMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'conversation_id');
    }
}
