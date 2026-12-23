<?php

namespace App\Http\Controllers;

use App\WhatsApp\Inbox;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What Meta calls: once to check the address, then for every message and every delivery report. */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = (string) config('sarh.whatsapp.verify_token');

        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    /** Saves and answers at once; the queue does the rest. Without a 200, Meta tries again for days. */
    public function receive(Request $request, Inbox $inbox): Response
    {
        $inbox->receive($request->json()->all());

        return response('', 200);
    }
}
