<?php

use App\Enums\MessageStatus;
use App\Http\Middleware\ProtectStaging;
use App\Jobs\AnswerWhatsApp;
use App\Jobs\SendWhatsAppMessage;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\WhatsApp\Bot\Bot;
use App\WhatsApp\BotHealthCheck;
use App\WhatsApp\Costs;
use App\WhatsApp\Messenger;
use App\WhatsApp\Reply;
use App\WhatsApp\Template;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Health\Enums\Status;

beforeEach(function () {
    openWhatsAppBot();
});

function chat(): WhatsAppConversation
{
    return WhatsAppConversation::query()->firstOrCreate(['phone_e164' => '+9647700000001'], ['last_inbound_at' => now()]);
}

function metaReports(string $id, string $status, array $more = []): void
{
    webhook(['statuses' => [['id' => $id, 'status' => $status, 'timestamp' => (string) now()->timestamp, ...$more]]])->assertOk();
}

function metaAnswers(callable $answer): void
{
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => $answer]);
}

it('is closed until its switch is on', function () {
    config(['sarh.features.whatsapp_bot' => false]);
    writes('هلا')->assertNotFound();
    $this->get('/webhooks/whatsapp')->assertNotFound();
});

it('accepts only what Meta signed', function (?string $secret) {
    webhook(['messages' => [['id' => 'wamid.x', 'from' => '9647700000001', 'type' => 'text', 'text' => ['body' => 'هلا']]]], secret: $secret)->assertForbidden();
    expect(WhatsAppMessage::query()->count())->toBe(0);
})->with(['wrong', '']);

it('accepts nothing without a secret', function () {
    config(['sarh.whatsapp.app_secret' => null]);
    webhook([], secret: '')->assertForbidden();
});

it('proves the address to Meta', function () {
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify&hub.challenge=12345')->assertOk()->assertSeeText('12345');
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1')->assertForbidden();
    config(['sarh.whatsapp.verify_token' => null]);
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
});

it('is open to Meta on the staging site too', function () {
    config(['sarh.staging_password' => 'secret']);
    $this->get('/ar')->assertUnauthorized();
    writes('هلا')->assertOk();
    expect(class_exists(ProtectStaging::class))->toBeTrue();
});

it('answers a message once, however often it is delivered', function () {
    foreach (range(1, 3) as $i) {
        fromWhatsApp(['type' => 'text', 'text' => ['body' => 'هلا']], id: 'wamid.same')->assertOk();
    }
    expect(botSaid())->toHaveCount(1)->and(WhatsAppMessage::query()->where('direction', 'in')->count())->toBe(1);
});

it('leaves out other numbers, reactions and empty deliveries', function () {
    webhook(['messages' => [['id' => 'wamid.x', 'from' => '9647700000001', 'type' => 'text', 'text' => ['body' => 'هلا']]]], number: '2000')->assertOk();
    fromWhatsApp(['type' => 'reaction', 'reaction' => ['emoji' => '👍']])->assertOk();
    webhook([])->assertOk();
    $this->call('POST', '/webhooks/whatsapp', server: ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', 'not json', 'test-secret')], content: 'not json')->assertOk();
    expect(botSaid())->toBe([])->and(WhatsAppConversation::query()->count())->toBe(0);
});

it('answers in the order the driver wrote', function () {
    $this->freezeSecond();
    Queue::fake();
    fromWhatsApp(['type' => 'text', 'text' => ['body' => 'second'], 'timestamp' => (string) now()->timestamp]);
    fromWhatsApp(['type' => 'text', 'text' => ['body' => 'first'], 'timestamp' => (string) now()->subMinute()->timestamp]);
    Queue::assertPushedOn('whatsapp', AnswerWhatsApp::class);
    (new AnswerWhatsApp(chat()))->handle(app(Bot::class));

    expect(WhatsAppMessage::query()->where('direction', 'in')->pluck('status')->unique()->all())->toBe([MessageStatus::Handled])
        ->and(chat()->last_inbound_at->timestamp)->toBe(now()->timestamp);
});

it('keeps what was said encrypted, and forgets it after 90 days', function () {
    writes('كلام خاص');
    expect((string) json_encode(DB::table('message_log')->get(), JSON_UNESCAPED_UNICODE))->not->toContain('كلام خاص')->not->toContain('صرح');
    $this->travel(91)->days();
    WhatsAppMessage::forgetOldTexts();
    expect(DB::table('message_log')->whereNotNull('body')->count())->toBe(0)->and(DB::table('message_log')->count())->toBe(2);
    $this->travel(14)->months();
    $this->artisan('model:prune')->assertSuccessful();
    expect(DB::table('message_log')->count())->toBe(0);
});

it('tries again when Meta is busy, and gives up when it refuses', function (callable $answer, MessageStatus $status) {
    metaAnswers($answer);
    Queue::fake();
    $message = app(Messenger::class)->reply(chat(), Reply::text('x'));
    $job = (new SendWhatsAppMessage($message))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);
    expect($message->refresh())->status->toBe($status)->attempts->toBe(1)->error->not->toContain('9647700000001');
    $status === MessageStatus::Queued ? $job->assertReleased(5) : $job->assertNotReleased();
})->with([
    'too fast' => [fn () => Http::response(['error' => ['code' => 130429, 'message' => '9647700000001']], 400), MessageStatus::Queued],
    'server error' => [fn () => Http::response('', 503), MessageStatus::Queued],
    'no connection' => [fn () => throw new ConnectionException('9647700000001'), MessageStatus::Queued],
    'refused' => [fn () => Http::response(['error' => ['code' => 131047, 'message' => '9647700000001']], 400), MessageStatus::Failed],
]);

it('gives up after five tries', function () {
    metaAnswers(fn () => Http::response('', 503));
    Queue::fake();
    $message = app(Messenger::class)->reply(chat(), Reply::text('x'));
    $message->update(['attempts' => 4]);
    app()->call([(new SendWhatsAppMessage($message))->withFakeQueueInteractions(), 'handle']);
    expect($message->refresh()->status)->toBe(MessageStatus::Failed);
});

it('sends a message once when two workers take it', function () {
    Queue::fake();
    $message = app(Messenger::class)->reply(chat(), Reply::text('x'));
    foreach ([1, 2] as $worker) {
        app()->call([new SendWhatsAppMessage(WhatsAppMessage::query()->findOrFail($message->id)), 'handle']);
    }
    expect(botSaid())->toHaveCount(1);
});

it('follows a message to the driver\'s phone, in any order', function () {
    writes('هلا');
    $message = WhatsAppMessage::query()->where('direction', 'out')->sole();
    $id = (string) $message->provider_message_id;
    metaReports($id, 'read');
    metaReports($id, 'delivered');
    metaReports($id, 'sent', ['pricing' => ['category' => 'utility']]);
    expect($message->refresh())->status->toBe(MessageStatus::Read)->delivered_at->not->toBeNull()->read_at->not->toBeNull()->category->toBe('utility');
    metaReports('wamid.unknown', 'delivered');
    metaReports($id, 'deleted');
    expect($message->refresh()->status)->toBe(MessageStatus::Read);
});

it('notes why a message did not arrive', function () {
    writes('هلا');
    $message = WhatsAppMessage::query()->where('direction', 'out')->sole();
    metaReports((string) $message->provider_message_id, 'failed', ['errors' => [['code' => 131026]]]);
    expect($message->refresh())->status->toBe(MessageStatus::Failed)->error->toBe('Meta: 131026')->and(Costs::month()['failed'])->toBe(1);
});

it('counts the month\'s cost, with the free replies first', function () {
    config(['sarh.whatsapp.free_replies' => 2, 'sarh.whatsapp.prices' => ['service' => 0.01, 'utility' => 0.02, 'marketing' => 0.03]]);
    $save = fn (string $category, int $count, bool $delivered = true) => collect(range(1, $count))->each(fn () => chat()->messages()->create(['direction' => 'out', 'kind' => 'text', 'category' => $category, 'status' => MessageStatus::Delivered, 'sent_at' => now(), 'delivered_at' => $delivered ? now() : null]));
    $save('service', 5);
    $save('utility', 4);
    $save('marketing', 10, false);
    expect(Costs::month())->toMatchArray(['sent' => 19, 'delivered' => 9, 'usd' => 0.11]);
    expect(Costs::month(now()->subMonths(2)))->toMatchArray(['sent' => 0, 'usd' => 0.0]);
});

it('picks up what a dead worker left', function () {
    Queue::fake();
    writes('هلا');
    $lost = app(Messenger::class)->reply(chat(), Reply::text('lost'));
    $half = app(Messenger::class)->reply(chat(), Reply::text('half'));
    $half->update(['status' => MessageStatus::Sending, 'attempts' => 1]);
    $this->artisan('whatsapp:retry')->assertSuccessful();
    Queue::assertPushedTimes(SendWhatsAppMessage::class, 2);

    $this->travel(13)->minutes();
    expect((new BotHealthCheck)->run()->status)->toEqual(Status::failed());
    $this->artisan('whatsapp:retry')->assertSuccessful();
    Queue::assertPushedTimes(SendWhatsAppMessage::class, 4);
    Queue::assertPushedTimes(AnswerWhatsApp::class, 2);
    expect($half->refresh()->status)->toBe(MessageStatus::Queued);

    // Not again a minute later, and not a day later.
    $this->artisan('whatsapp:retry');
    Queue::assertPushedTimes(SendWhatsAppMessage::class, 4);
    $this->travel(2)->days();
    $this->artisan('whatsapp:retry');
    Queue::assertPushedTimes(SendWhatsAppMessage::class, 4);
});

it('tells the health panel when the bot cannot speak', function () {
    expect((new BotHealthCheck)->run()->status)->toEqual(Status::ok());
    config(['sarh.whatsapp.token' => null]);
    expect((new BotHealthCheck)->run()->status)->toEqual(Status::failed());
});

it('points Meta at this server', function () {
    $this->artisan('whatsapp:connect')->expectsOutputToContain('SARH_WHATSAPP_BUSINESS_ACCOUNT_ID')->assertFailed();
    config(['sarh.whatsapp.business_account_id' => '555']);
    metaAnswers(fn () => Http::response(['success' => true]));
    $this->artisan('whatsapp:connect')->assertSuccessful();
    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/555/subscribed_apps')
        && ($request->data()['override_callback_uri'] ?? null) === url('webhooks/whatsapp') && $request['verify_token'] === 'test-verify');
    metaAnswers(fn () => Http::response(['error' => ['code' => 190]], 401));
    $this->artisan('whatsapp:connect')->expectsOutputToContain('190')->assertFailed();
});

it('asks before it takes the messages from another server', function () {
    config(['sarh.whatsapp.business_account_id' => '555']);
    $live = 'https://live.example/webhooks/whatsapp';
    metaAnswers(fn ($request) => Http::response(match (true) {
        $request->method() === 'POST' => ['success' => true],
        str_contains($request->url(), 'subscribed_apps') => ['data' => [['override_callback_uri' => $live]]],
        default => ['data' => []],
    }));
    $question = "Messages now go to {$live}. That server will hear nothing more. Move them to ".url('webhooks/whatsapp').'?';

    $this->artisan('whatsapp:check')->expectsOutputToContain("they go to {$live}")->assertFailed();
    $this->artisan('whatsapp:connect')->expectsConfirmation($question, 'no')->assertFailed();
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');

    $this->artisan('whatsapp:connect')->expectsConfirmation($question, 'yes')->assertSuccessful();
    Http::assertSent(fn ($request) => ($request->data()['override_callback_uri'] ?? null) === url('webhooks/whatsapp'));
});

it('does not take the messages while the simulator is on', function () {
    config(['sarh.whatsapp.business_account_id' => '555', 'sarh.whatsapp.gateway' => 'simulator']);
    metaAnswers(fn () => Http::response(['success' => true]));
    $this->artisan('whatsapp:connect')->expectsOutputToContain('SARH_WHATSAPP_GATEWAY')->assertFailed();
    Http::assertNothingSent();
});

it('shows Meta the templates in both languages', function () {
    $this->artisan('whatsapp:templates', ['--show' => true])->expectsOutputToContain('driver_approved (ar, utility)')->assertSuccessful();
    Http::assertNothingSent();
    $this->artisan('whatsapp:templates')->assertFailed();

    config(['sarh.whatsapp.business_account_id' => '555']);
    metaAnswers(fn () => Http::response(['status' => 'PENDING']));
    $this->artisan('whatsapp:templates')->expectsOutputToContain('PENDING')->assertSuccessful();
    Http::assertSentCount((count(Template::cases()) + 1) * 2);
    Http::assertSent(fn ($request) => $request['name'] === 'sign_in_code' && $request['language'] === 'ar' && $request['category'] === 'AUTHENTICATION'
        && $request['components'][2]['buttons'] === [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]);
    metaAnswers(fn () => Http::response(['error' => ['code' => 10, 'message' => 'x', 'error_user_msg' => 'Verify the business first.']], 400));
    $this->artisan('whatsapp:templates')->expectsOutputToContain('Verify the business first.')->assertFailed();
    metaAnswers(fn () => Http::response(['status' => 'PENDING']));
    $this->artisan('whatsapp:templates');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/555/message_templates') && $request['name'] === 'driver_sent_back' && $request['language'] === 'ar'
        && count($request['components'][0]['example']['body_text'][0]) === 2 && $request['components'][1]['buttons'][0]['type'] === 'QUICK_REPLY');
});

it('opens the number for sending, with a PIN that is not shown', function () {
    metaAnswers(fn () => Http::response(['success' => true]));
    $this->artisan('whatsapp:register')->expectsQuestion('Six digits. If the number already has a two-step verification PIN, type that one. Keep it with the passwords.', '123456')
        ->doesntExpectOutputToContain('123456')->assertSuccessful();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/1000/register') && $request['pin'] === '123456' && $request['messaging_product'] === 'whatsapp');
});

it('says what is missing between this server and WhatsApp', function () {
    config(['sarh.whatsapp.business_account_id' => '555']);
    metaAnswers(fn () => Http::response(['error' => ['code' => 190, 'message' => 'Session has expired']], 401));
    $this->artisan('whatsapp:check')->expectsOutputToContain('Session has expired')->assertFailed();

    $approved = false;
    metaAnswers(function ($request) use (&$approved) {
        return Http::response(match (true) {
            str_contains($request->url(), 'subscribed_apps') => ['data' => $approved ? [['override_callback_uri' => url('webhooks/whatsapp')]] : []],
            str_contains($request->url(), 'message_templates') => ['data' => $approved ? collect([...array_column(Template::cases(), 'value'), 'sign_in_code'])
                ->crossJoin(['ar', 'en'])->map(fn (array $pair): array => ['name' => $pair[0], 'language' => $pair[1], 'status' => 'APPROVED'])->all() : []],
            default => ['display_phone_number' => '+964 770 000 0000', 'status' => $approved ? 'CONNECTED' : 'PENDING'],
        });
    });
    $this->artisan('whatsapp:check')->expectsOutputToContain('whatsapp:register')->expectsOutputToContain('whatsapp:connect')
        ->expectsOutputToContain('whatsapp:templates')->doesntExpectOutputToContain('test-secret')->assertFailed();

    $approved = true;
    botSettings(['bot_phone_e164' => '+9647700000000', 'support_phone_e164' => '+9647700000009']);
    $this->artisan('whatsapp:check')->assertSuccessful();
});

it('takes a redirect for no photo', function () {
    Http::swap(new Factory);
    Http::fake([
        'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out.'.Str::ulid()]]]),
        'graph.facebook.com/*/photo-*' => Http::response(['url' => 'https://lookaside.fbsbx.com/photo']),
        'lookaside.fbsbx.com/*' => Http::response('<html>moved</html>', 302, ['Location' => 'https://example.com']),
    ]);
    sendsPhoto();
    expect(botAnswer()['text'])->toBe(__('bot.photo_again'));
});

it('keeps messages while our account does not work, and sends them when it does', function (int $status, int $code) {
    $works = false;
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => function () use (&$works, $status, $code) {
        return $works ? Http::response(['messages' => [['id' => 'wamid.out.1']]]) : Http::response(['error' => ['code' => $code]], $status);
    }]);
    writes('هلا');
    $message = WhatsAppMessage::query()->where('direction', 'out')->sole();
    expect($message)->status->toBe(MessageStatus::Queued)->error->toContain((string) $code)
        ->and((new BotHealthCheck)->run()->status->value)->toBe('failed');

    $works = true;
    $this->travel(13)->minutes();
    $this->artisan('whatsapp:retry');
    expect($message->refresh())->status->toBe(MessageStatus::Sent)->error->toBeNull();
})->with(['expired token' => [401, 190], 'no payment method' => [400, 131042], 'not registered' => [400, 133010]]);

it('does not send an answer hours late', function () {
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190]], 401)]);
    writes('هلا');
    foreach (range(1, 6) as $i) {
        $this->travel(13)->minutes();
        $this->artisan('whatsapp:retry');
    }
    expect(WhatsAppMessage::query()->where('direction', 'out')->sole())->status->toBe(MessageStatus::Failed)->payload->toBeNull();
});

it('saves a very long text, and the messages beside a broken one', function () {
    webhook(['messages' => ['broken', ['id' => 'wamid.long', 'from' => '9647700000001', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => str_repeat('ش', 20000)]]]])->assertOk();
    expect(WhatsAppMessage::query()->where('direction', 'in')->sole())->provider_message_id->toBe('wamid.long');
});

it('makes the chat of a new person before it locks anything, so that many new people do not block each other', function () {
    DB::enableQueryLog();
    $chat = WhatsAppConversation::from('+9647701234599', 'IQ.99');
    $queries = collect(DB::getQueryLog())->pluck('query');

    $locks = $queries->filter(fn (string $sql) => str_contains($sql, 'for update'));

    expect($queries->search(fn (string $sql) => str_starts_with($sql, 'insert')))->toBeLessThan($locks->keys()->first())
        ->and($locks)->toHaveCount(1)
        ->and($locks->first())->toContain('`id` in')
        ->and($chat->only('phone_e164', 'whatsapp_user_id'))->toBe(['phone_e164' => '+9647701234599', 'whatsapp_user_id' => 'IQ.99']);
});
