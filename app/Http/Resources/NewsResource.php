<?php

namespace App\Http\Resources;

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/** @mixin DatabaseNotification */
class NewsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $words = $this->data['words'][app()->getLocale()] ?? $this->data['words'][Locales::SOURCE];

        return [
            'id' => $this->id,
            'kind' => $this->data['kind'],
            'title' => $words['title'],
            'text' => trim($words['text']),
            'link' => $this->data['link'],
            'at' => $this->created_at?->toIso8601String(),
            'is_new' => $this->read_at === null,
        ];
    }
}
