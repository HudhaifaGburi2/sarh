<?php

return [
    'phone' => 'Phone number',
    'phone_hint' => 'The number you use on WhatsApp, with the country code, such as +962 79 123 4567',
    'send' => 'Send the code on WhatsApp',
    'code' => 'Code',
    'code_hint' => 'Six digits we sent on WhatsApp to :phone. It works for 5 minutes.',
    'verify' => 'Sign in',
    'resend' => 'Send a new code',
    'change_phone' => 'Change the number',
    'sign_out' => 'Sign out',
    'pending' => 'We are reviewing your company account. You can follow your requests now.',
    'empty_title' => 'No requests from this number',
    'empty_text' => 'When you request a quotation with this number, it appears here with its status.',
    'general_request' => 'General request',
    'follow' => 'Follow this request',
    'sent_on' => 'Sent on :date',
    'status' => [
        'new' => 'Received',
        'contacted' => 'In contact',
        'offer_sent' => 'Offer sent',
        'won' => 'Agreed',
        'lost' => 'Closed',
    ],
    'errors' => [
        'phone' => 'Enter a valid phone number, such as 07701234567.',
        'closed' => 'Phone sign-in is not available right now. Message us on WhatsApp.',
        'not_sent' => 'We could not send the code. Check that the number has WhatsApp and try again in a minute.',
        'too_many' => 'Wait :seconds seconds before asking for a new code.',
        'code' => 'The code is wrong or has expired. Ask for a new one.',
        'not_allowed' => 'This number cannot sign in. Please contact us.',
    ],
];
