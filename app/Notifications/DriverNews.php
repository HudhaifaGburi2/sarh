<?php

namespace App\Notifications;

use App\Enums\LoadStatus;
use App\Enums\NewsKind;
use App\Models\Driver;
use App\Models\Load;
use App\Models\User;
use App\Support\Locales;
use App\Support\QuietHours;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;
use Ramsey\Uuid\Uuid;

/**
 * News for a driver: always in the app's list ("notifications" table), and on the phone's
 * screen when they allowed it. At night the phone stays silent until the morning, and it says
 * nothing about what the driver has read meanwhile or what is no longer true (ADR 0015).
 */
final class DriverNews extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, array{title: string, text: string}>  $words  by language
     * @param  string  $link  the screen it opens: "#trip"
     * @param  int|null  $loadId  only worth a sound while this load is open
     * @param  int  $told  in microseconds: puts two of the same second in order
     */
    private function __construct(public readonly NewsKind $kind, public readonly array $words, public readonly string $link, public readonly ?int $loadId, public readonly int $told) {}

    /**
     * @param  Closure(string): array<string, string>|null  $facts  what stands in the text, for a language
     * @param  string|null  $once  the same news is told to a driver once
     */
    public static function tell(Driver $driver, NewsKind $kind, string $link = '', ?Closure $facts = null, ?string $once = null, ?int $loadId = null): void
    {
        $id = $once ? Uuid::uuid5(Uuid::NAMESPACE_URL, "sarh:news:{$driver->user_id}:{$kind->value}:{$once}")->toString() : (string) Str::uuid();

        if ($once && $driver->user->notifications()->whereKey($id)->exists()) {
            return;
        }

        $words = [];
        foreach (Locales::codes() as $locale) {
            $values = $facts ? $facts($locale) : [];
            $words[$locale] = ['title' => __("news.{$kind->value}.title", $values, $locale), 'text' => __("news.{$kind->value}.text", $values, $locale)];
        }

        $news = new self($kind, $words, $link, $loadId, (int) (microtime(true) * 1_000_000));
        $news->id = $id;
        $driver->user->notify($news);
    }

    /** @return list<string> */
    public function via(User $driver): array
    {
        $canPush = ! $this->kind->isQuiet() && filled(config('webpush.vapid.public_key')) && $driver->pushSubscriptions()->exists();

        return $canPush ? ['database', WebPushChannel::class] : ['database'];
    }

    /** @return array<string, \DateTimeInterface> */
    public function withDelay(User $driver): array
    {
        return QuietHours::isNow() ? [WebPushChannel::class => QuietHours::end()] : [];
    }

    public function shouldSend(User $driver, string $channel): bool
    {
        $known = $driver->notifications()->whereKey($this->id);

        return match (true) {
            $channel === 'database' => ! $known->exists(),
            $this->loadId !== null && Load::query()->whereKey($this->loadId)->where('status', LoadStatus::Open)->doesntExist() => false,
            default => ! $known->whereNotNull('read_at')->exists(),
        };
    }

    /** @return array<string, mixed> */
    public function toArray(User $driver): array
    {
        return ['kind' => $this->kind->value, 'words' => $this->words, 'link' => $this->link, 'told' => $this->told];
    }

    /** What the service worker shows (resources/views/driver/service-worker.blade.php). */
    public function toWebPush(User $driver): WebPushMessage
    {
        $locale = Locales::supports((string) $driver->locale) ? (string) $driver->locale : Locales::SOURCE;

        return (new WebPushMessage)
            ->title($this->words[$locale]['title'])
            ->body($this->words[$locale]['text'])
            ->icon('/icon-192.png')
            ->lang($locale)
            ->dir(Locales::dir($locale))
            ->tag($this->id)
            ->data(['path' => route('driver.app', $locale === Locales::SOURCE ? [] : $locale, absolute: false).$this->link])
            ->options(['TTL' => $this->kind->isUrgent() ? 6 * 3600 : 24 * 3600, 'urgency' => $this->kind->isUrgent() ? 'high' : 'normal']);
    }
}
