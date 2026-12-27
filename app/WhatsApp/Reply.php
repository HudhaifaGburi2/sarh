<?php

namespace App\WhatsApp;

use Illuminate\Support\Str;

/**
 * One message to a driver: a text with up to three buttons, a list, or a link. Limits are
 * Meta's: https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/interactive-reply-buttons-messages
 */
final readonly class Reply
{
    public const MAX_BUTTONS = 3;

    public const MAX_ROWS = 10;

    public const BUTTON = 20;

    public const ROW = 24;

    /** With buttons or a link. A list or a plain text may have 4096. */
    public const TEXT = 1024;

    /**
     * @param  array<string, string>  $buttons  our id => title
     * @param  array<string, string|array{0: string, 1: string}>  $rows  our id => title, or title and description
     * @param  bool  $private  holds personal values: the text is not kept in the log
     */
    private function __construct(
        public string $text,
        public array $buttons = [],
        public array $rows = [],
        public string $open = '',
        public ?string $image = null,
        public ?string $video = null,
        public ?string $url = null,
        public bool $private = false,
        public bool $asksPhone = false,
        public ?string $answers = null,
    ) {}

    public static function text(string $text): self
    {
        return new self($text);
    }

    /** With WhatsApp's own button that shares the phone of someone who hides it behind a username. */
    public static function askPhone(string $text): self
    {
        return new self($text, asksPhone: true);
    }

    /** The same message with something said before it. */
    public function after(string $intro): self
    {
        return $this->with(['text' => $intro."\n\n".$this->text]);
    }

    /** The same message with something said below it. */
    public function then(string $more): self
    {
        return $this->with(['text' => $this->text."\n\n".$more]);
    }

    /** @param array<string, string> $buttons */
    public function buttons(array $buttons): self
    {
        return $this->with(['buttons' => array_slice($buttons, 0, self::MAX_BUTTONS, true), 'rows' => [], 'url' => null]);
    }

    /** @param array<string, string|array{0: string, 1: string}> $rows */
    public function list(string $open, array $rows): self
    {
        return $this->with(['buttons' => [], 'rows' => array_slice($rows, 0, self::MAX_ROWS, true), 'open' => $open]);
    }

    /**
     * Buttons while they fit, else a list: the ways on from a message.
     *
     * @param  array<string, string>  $choices
     */
    public function choices(array $choices): self
    {
        return count($choices) > self::MAX_BUTTONS ? $this->list(__('bot.buttons.choose'), $choices) : $this->buttons($choices);
    }

    /** A button that opens a page or another chat. It cannot stand beside other buttons. */
    public function link(string $title, string $url): self
    {
        return $this->with(['buttons' => [], 'rows' => [], 'open' => $title, 'url' => $url]);
    }

    /** The company's logo above the text. */
    public function branded(): self
    {
        return $this->withImage(asset('bot/logo.png'));
    }

    public function withImage(string $url): self
    {
        return $this->with(['image' => $url, 'video' => null]);
    }

    /** MP4 with H.264, at most 16 MB. */
    public function withVideo(string $url): self
    {
        return $this->with(['video' => $url, 'image' => null]);
    }

    public function asPrivate(): self
    {
        return $this->with(['private' => true]);
    }

    /** Shown under this message of the driver's, so they see which of several photos is meant. */
    public function to(string $messageId): self
    {
        return $this->with(['answers' => $messageId ?: null]);
    }

    /** @param array<string, mixed> $changes */
    private function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    public function kind(): string
    {
        return match (true) {
            $this->asksPhone => 'ask_phone',
            $this->url !== null => 'link',
            $this->rows !== [] => 'list',
            $this->buttons !== [] => 'buttons',
            $this->image !== null => 'image',
            $this->video !== null => 'video',
            default => 'text',
        };
    }

    /** @return array<string, mixed> Meta's message object */
    public function toMeta(): array
    {
        $body = fn (int $max): array => ['text' => Str::limit($this->text, $max - 1, '…')];

        $header = match (true) {
            $this->image !== null => ['header' => ['type' => 'image', 'image' => ['link' => $this->image]]],
            $this->video !== null => ['header' => ['type' => 'video', 'video' => ['link' => $this->video]]],
            default => [],
        };

        return [...$this->answers ? ['context' => ['message_id' => $this->answers]] : [], ...match ($this->kind()) {
            'ask_phone' => ['type' => 'interactive', 'interactive' => [
                'type' => 'request_contact_info', 'body' => $body(self::TEXT), 'action' => ['name' => 'request_contact_info'],
            ]],
            'link' => ['type' => 'interactive', 'interactive' => [
                'type' => 'cta_url', ...$header, 'body' => $body(self::TEXT),
                'action' => ['name' => 'cta_url', 'parameters' => ['display_text' => self::short($this->open, self::BUTTON), 'url' => $this->url]],
            ]],
            'list' => ['type' => 'interactive', 'interactive' => [
                'type' => 'list', 'body' => $body(4096),
                'action' => ['button' => self::short($this->open, self::BUTTON), 'sections' => [['title' => self::short($this->open, self::ROW), 'rows' => collect($this->rows)->map(function (string|array $row, string $id): array {
                    [$title, $description] = (array) $row + [1 => ''];

                    return ['id' => $id, 'title' => self::short($title, self::ROW), ...filled($description) ? ['description' => self::short($description, 72)] : []];
                })->values()->all()]]],
            ]],
            'buttons' => ['type' => 'interactive', 'interactive' => [
                'type' => 'button',
                ...$header,
                'body' => $body(self::TEXT),
                'action' => ['buttons' => collect($this->buttons)->map(fn (string $title, string $id): array => ['type' => 'reply', 'reply' => ['id' => $id, 'title' => self::short($title, self::BUTTON)]])->values()->all()],
            ]],
            'image' => ['type' => 'image', 'image' => ['link' => $this->image, 'caption' => $body(self::TEXT)['text']]],
            'video' => ['type' => 'video', 'video' => ['link' => $this->video, 'caption' => $body(self::TEXT)['text']]],
            default => ['type' => 'text', 'text' => ['body' => $body(4096)['text'], 'preview_url' => false]],
        }];
    }

    private static function short(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1).'…' : $text;
    }
}
