<?php

namespace App\WhatsApp\Cloud;

use App\WhatsApp\Gateway;
use App\WhatsApp\GatewayError;
use App\WhatsApp\Recipient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Meta's WhatsApp Cloud API, for the bot and for sign-in codes.
 * https://developers.facebook.com/documentation/business-messaging/whatsapp/
 */
final class CloudApi implements Gateway
{
    /** Too fast, or Meta's servers: worth another try. Everything else is refused for good. */
    private const RETRY_CODES = [1, 2, 4, 80007, 130429, 131000, 131016, 131056, 131057, 133004];

    /** Our token, permission, payment, number or template: nothing is wrong with the message, and it can go later. */
    private const ACCOUNT_CODES = [3, 10, 190, 131005, 131031, 131042, 131045, 132001, 132015, 133010];

    private const MAX_BYTES = 15 * 1024 * 1024;

    public function isReady(): bool
    {
        return filled(config('sarh.whatsapp.phone_number_id')) && filled(config('sarh.whatsapp.token'));
    }

    public function send(Recipient $to, array $message): string
    {
        $response = $this->call(fn (): Response => $this->http()->post($this->url(config('sarh.whatsapp.phone_number_id').'/messages'), [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', ...$to->toArray(), ...$message,
        ]));

        return (string) $response->json('messages.0.id') ?: throw new GatewayError('WhatsApp gave no message id.');
    }

    public function typing(string $messageId): void
    {
        $this->call(fn (): Response => $this->http()->timeout(5)->post($this->url(config('sarh.whatsapp.phone_number_id').'/messages'), [
            'messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $messageId, 'typing_indicator' => ['type' => 'text'],
        ]));
    }

    public function download(string $mediaId): string
    {
        $media = $this->call(fn (): Response => $this->http()->get($this->url(rawurlencode($mediaId))));
        $url = (string) $media->json('url');

        // The token goes with this request, so only to Meta's own servers.
        if (! preg_match('~^https://([a-z0-9-]+\.)*(fbsbx\.com|facebook\.com|fbcdn\.net|whatsapp\.net)/~i', $url)) {
            throw new GatewayError('WhatsApp gave an unexpected address for a photo.');
        }

        if ((int) $media->json('file_size') > self::MAX_BYTES) {
            throw new GatewayError('The photo is too large.');
        }

        $response = $this->call(fn (): Response => $this->http()->timeout(30)->withoutRedirecting()->get($url));
        // A redirect is no photo either.
        $body = $response->successful() ? $response->body() : '';

        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            throw new GatewayError('The photo is empty or too large.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'wa-photo');
        file_put_contents($path, $body);

        return $path;
    }

    /**
     * Sends a template to Meta for approval (App\Console\Commands\SubmitWhatsAppTemplates).
     *
     * @param  array<string, mixed>  $template
     * @return string Meta's answer: PENDING, APPROVED or REJECTED
     *
     * @throws GatewayError
     */
    public function submitTemplate(array $template): string
    {
        return (string) $this->manage('post', config('sarh.whatsapp.business_account_id').'/message_templates', $template)->json('status');
    }

    /**
     * Our account's messages come to this address. Meta calls it first with the verify token.
     *
     * @throws GatewayError
     */
    public function subscribe(string $url, string $verifyToken): void
    {
        $path = config('sarh.whatsapp.business_account_id').'/subscribed_apps';

        // Meta wants the app subscribed before it takes an address of our own.
        $this->manage('post', $path);
        $this->manage('post', $path, ['override_callback_uri' => $url, 'verify_token' => $verifyToken]);
    }

    /**
     * Opens the number for sending, once. No screen of Meta does it.
     *
     * @throws GatewayError
     */
    public function register(string $pin): void
    {
        $this->manage('post', config('sarh.whatsapp.phone_number_id').'/register', ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    }

    /** @return array<string, mixed> how Meta sees our number */
    public function number(): array
    {
        return (array) $this->manage('get', (string) config('sarh.whatsapp.phone_number_id'), ['fields' => 'display_phone_number,verified_name,name_status,code_verification_status,status'])->json();
    }

    /** @return list<array<string, mixed>> the apps that hear of our account's messages */
    public function subscriptions(): array
    {
        return array_values((array) $this->manage('get', config('sarh.whatsapp.business_account_id').'/subscribed_apps')->json('data'));
    }

    /** @return list<string> where Meta delivers our account's messages, when we have said so (`whatsapp:connect`) */
    public function deliveryAddresses(): array
    {
        return array_values(array_unique(array_filter(array_column($this->subscriptions(), 'override_callback_uri'))));
    }

    /** @return list<array<string, mixed>> name, language and status of each template */
    public function templates(): array
    {
        return array_values((array) $this->manage('get', config('sarh.whatsapp.business_account_id').'/message_templates', ['fields' => 'name,language,status', 'limit' => 200])->json('data'));
    }

    /**
     * For staff in the terminal, about our own account: Meta's sentence for people is worth reading,
     * and no driver's phone can be in it.
     *
     * @param  'get'|'post'  $method
     * @param  array<string, mixed>  $data
     */
    private function manage(string $method, string $path, array $data = []): Response
    {
        return $this->call(fn (): Response => $this->http()->timeout(30)->{$method}($this->url($path), $data), true);
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) config('sarh.whatsapp.token'))->timeout(10)->connectTimeout(5);
    }

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.config('sarh.whatsapp.version').'/'.$path;
    }

    /** @param callable(): Response $request */
    private function call(callable $request, bool $explain = false): Response
    {
        try {
            $response = $request();
        } catch (Throwable $e) {
            throw new GatewayError('WhatsApp could not be reached.', true, $e);
        }

        if ($response->failed()) {
            // Meta's own code and title only: its "details" can repeat the phone.
            $code = (int) $response->json('error.code');
            $error = trim('WhatsApp refused: '.$response->status().' '.$code.' '.$response->json('error.type').' '.$response->json('error.error_subcode'));

            if ($explain) {
                $error .= rtrim(' '.($response->json('error.error_user_msg') ?: $response->json('error.message')));
            }

            throw new GatewayError(
                $error,
                $response->serverError() || $response->tooManyRequests() || in_array($code, self::RETRY_CODES, true),
                isOurs: $response->unauthorized() || in_array($code, self::ACCOUNT_CODES, true),
            );
        }

        return $response;
    }
}
