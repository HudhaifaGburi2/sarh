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
    private const RETRY_CODES = [1, 2, 4, 80007, 130429, 131000, 131016, 131048, 131056, 133004];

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

        $body = $this->call(fn (): Response => $this->http()->timeout(30)->withoutRedirecting()->get($url))->body();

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
        return (string) $this->call(fn (): Response => $this->http()->timeout(30)
            ->post($this->url(config('sarh.whatsapp.business_account_id').'/message_templates'), $template))->json('status');
    }

    /**
     * Our account's messages come to this address. Meta calls it first with the verify token.
     *
     * @throws GatewayError
     */
    public function subscribe(string $url, string $verifyToken): void
    {
        $this->call(fn (): Response => $this->http()->timeout(30)
            ->post($this->url(config('sarh.whatsapp.business_account_id').'/subscribed_apps'), ['override_callback_uri' => $url, 'verify_token' => $verifyToken]));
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
    private function call(callable $request): Response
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

            throw new GatewayError($error, $response->serverError() || in_array($code, self::RETRY_CODES, true));
        }

        return $response;
    }
}
