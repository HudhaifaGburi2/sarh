<?php

namespace App\Models\Contracts;

use App\Models\Media;

/** A record with a photo for link previews (Open Graph, WhatsApp). */
interface HasShareImage
{
    public function shareImage(): ?Media;
}
