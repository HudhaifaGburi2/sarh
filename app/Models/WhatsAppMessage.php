<?php

namespace App\Models;

use App\Enums\MessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every WhatsApp message, in and out. An outgoing one is saved with the change it speaks of
 * and sent afterwards, so a crash in between loses nothing (App\Jobs\SendWhatsAppMessage).
 *
 * @property MessageStatus $status
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $read_at
 */
#[Fillable(['conversation_id', 'direction', 'provider_message_id', 'dedupe_key', 'kind', 'template', 'category', 'body', 'payload', 'status', 'attempts', 'error', 'sent_at', 'delivered_at', 'read_at'])]
#[Hidden(['body', 'payload'])]
class WhatsAppMessage extends Model
{
    use Prunable;

    public const IN = 'in';

    public const OUT = 'out';

    protected $table = 'message_log';

    protected $attributes = ['attempts' => 0];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'body' => 'encrypted',
            'payload' => 'encrypted:array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    /**
     * The counts behind the cost report stay for 13 months; what was said, for 90 days.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subMonths(13));
    }

    public static function forgetOldTexts(): int
    {
        return self::query()->where('created_at', '<', now()->subDays(90))
            ->where(fn (Builder $query) => $query->whereNotNull('body')->orWhereNotNull('payload'))
            ->update(['body' => null, 'payload' => null]);
    }

    /** @return BelongsTo<WhatsAppConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }
}
