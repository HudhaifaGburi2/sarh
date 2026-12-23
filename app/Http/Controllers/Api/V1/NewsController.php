<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NewsResource;
use App\Models\User;
use App\Notifications\DriverNews;
use App\Push\PushService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Minishlink\WebPush\ContentEncoding;
use NotificationChannels\WebPush\PushSubscription;

/** The driver's news, and the phone that may ring for them. */
class NewsController extends Controller
{
    private const SHOWN = 30;

    /** Phones of one driver. A new one takes the place of the oldest. */
    private const PHONES = 3;

    public function index(Request $request): AnonymousResourceCollection
    {
        $news = $this->user($request)->notifications()->where('type', DriverNews::class);

        $shown = (clone $news)->limit(self::SHOWN)->get()
            ->sortByDesc(fn (DatabaseNotification $item): array => [$item->created_at?->getTimestamp(), $item->data['told'] ?? 0])->values();

        return NewsResource::collection($shown)->additional(['unread' => $news->whereNull('read_at')->count()]);
    }

    public function read(Request $request): Response
    {
        $this->user($request)->unreadNotifications()->where('type', DriverNews::class)->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** Sent again each time the app opens, so the phone belongs to whoever is signed in on it. */
    public function subscribe(Request $request): Response
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH, 'ascii', new PushService],
            'keys.p256dh' => ['required', 'string', 'max:120', 'regex:/^[\w-]+=*$/'],
            'keys.auth' => ['required', 'string', 'max:60', 'regex:/^[\w-]+=*$/'],
            'encoding' => ['nullable', Rule::enum(ContentEncoding::class)],
        ]);
        $user = $this->user($request);
        $user->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], $data['encoding'] ?? ContentEncoding::aes128gcm->value);

        $kept = $user->pushSubscriptions()->latest('updated_at')->latest('id')->limit(self::PHONES)->pluck('id');
        $user->pushSubscriptions()->whereNotIn('id', $kept)->delete();

        return response()->noContent();
    }

    public function unsubscribe(Request $request): Response
    {
        $this->user($request)->deletePushSubscription($request->string('endpoint')->toString());

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
