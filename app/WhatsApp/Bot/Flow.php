<?php

namespace App\WhatsApp\Bot;

use App\WhatsApp\Incoming;
use App\WhatsApp\Reply;

/**
 * One part of the conversation, such as registration. A flow turns a tap, a text or a photo
 * into a call to the application's own actions, and the result into one reply. It holds no
 * business rule and writes nothing to the database itself (tests/Feature/Architecture).
 */
interface Flow
{
    /** The first part of this flow's button ids: "reg" for "reg.fix:birth_date". */
    public function prefix(): string;

    /** A button of this flow, tapped now or days ago. False shows the driver where they are. */
    public function button(Chat $chat, string $action, string $value): Reply|false|null;

    /** A text, photo or location. False when this flow is not waiting for it. */
    public function input(Chat $chat, Incoming $incoming): Reply|false|null;

    /** What the driver should do now, or null when this flow has nothing for them. */
    public function current(Chat $chat): ?Reply;
}
