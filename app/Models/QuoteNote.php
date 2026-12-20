<?php

namespace App\Models;

use Database\Factories\QuoteNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff note on a quotation request (calls, offers, follow-ups). */
#[Fillable(['quote_request_id', 'user_id', 'body'])]
class QuoteNote extends Model
{
    /** @use HasFactory<QuoteNoteFactory> */
    use HasFactory;

    /** @return BelongsTo<QuoteRequest, $this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
