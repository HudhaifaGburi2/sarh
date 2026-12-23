<?php

namespace App\Models;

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
 * @property Carbon|null $last_inbound_at
 * @property Carbon|null $needs_person_at
 * @property Carbon|null $loads_opt_out_at
 * @property Carbon|null $updates_opt_out_at a merchant who stopped the news of their trucks
 */
#[Fillable(['phone_e164', 'whatsapp_user_id', 'user_id', 'state', 'misses', 'last_inbound_at', 'needs_person_at', 'loads_opt_out_at', 'updates_opt_out_at'])]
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
        return DB::transaction(function () use ($phoneE164, $userId): self {
            $byId = $userId ? self::query()->where('whatsapp_user_id', $userId)->lockForUpdate()->first() : null;
            $byPhone = $phoneE164 ? self::query()->where('phone_e164', $phoneE164)->lockForUpdate()->first() : null;

            // The same person wrote before they shared their phone: that chat joins the phone's.
            if ($byId && $byPhone && $byId->isNot($byPhone)) {
                $byId->update(['whatsapp_user_id' => null]);

                if ($byId->phone_e164 === null) {
                    $byId->messages()->update(['conversation_id' => $byPhone->id]);
                    $byId->delete();
                }
            }

            $conversation = $byPhone ?? $byId;

            if (! $conversation) {
                return self::query()->createOrFirst($phoneE164 ? ['phone_e164' => $phoneE164] : ['whatsapp_user_id' => $userId], ['whatsapp_user_id' => $userId]);
            }

            // A new phone is a new account: nothing of the old one is carried over.
            if ($phoneE164 && $conversation->phone_e164 !== $phoneE164) {
                $conversation->fill(['phone_e164' => $phoneE164, 'user_id' => null, 'state' => null]);
            }

            $conversation->whatsapp_user_id = $userId ?? $conversation->whatsapp_user_id;
            $conversation->save();

            return $conversation;
            // Two first messages at once: the database lets one of them start over.
        }, attempts: 5);
    }

    /** The chat of a driver who uses the bot. Someone who never wrote to it hears nothing from it. */
    public static function of(Driver $driver): ?self
    {
        return config('sarh.features.whatsapp_bot') ? self::query()->where('user_id', $driver->user_id)->first() : null;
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
