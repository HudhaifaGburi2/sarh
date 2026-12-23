<?php

// The bot translates taps into the application's own actions (ADR 0011). It has no business
// rules, no queries that write, and nothing else in the application knows it exists.
arch('the bot talks to WhatsApp only through the gateway')
    ->expect('App\WhatsApp\Bot')
    ->not->toUse(['Illuminate\Support\Facades\Http', 'Illuminate\Support\Facades\DB', 'App\WhatsApp\Cloud']);

arch('the business does not know the bot')
    ->expect(['App\Drivers', 'App\Loads', 'App\Shipments', 'App\Events'])
    ->not->toUse(['App\WhatsApp', 'App\Models\WhatsAppConversation', 'App\Models\WhatsAppMessage']);
