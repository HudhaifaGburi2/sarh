<?php

// The drivers' WhatsApp bot (ADR 0011): one thing to do in each message.
// Limits: a button 20 characters, a row of a list 24 (tests/Feature/WhatsApp/BotTextsTest.php).
return [
    'welcome' => "Welcome to *Sarh Al-Ofuq* 👋\nTo register, take a photo of your information form and send it here.\nKeep the whole page in the photo, clear and without shadow.\n\nBy sending the photo you agree that we keep your information and the photos of your papers only to organise loads and customs clearance, and that an AI service outside Iraq reads the photos of the form and of the licence.",
    'blank_form' => 'This is an empty form. Fill it in, take a photo and send it here.',
    'reading' => 'We have the photo ✅ We are reading it now. One moment.',
    'not_the_form' => "This photo is not the information form.\nTake a photo of the whole form and send it here.",
    'not_read' => "We could not read the photo.\nTake it again in good light, the whole page and clear.",
    'read_by_staff' => 'We have your form ✅ Our staff will read it and tell you here.',
    'photo_again' => 'We could not open the photo. Please send it again.',
    'check' => 'We have your form ✅ Check your information:',
    'check_more' => 'The rest is behind "Something is wrong".',
    'many_doubts' => "The photo has :count unclear items.\nThe easiest way is a new photo in good light. Send it here.",
    'written' => 'Written: :value',
    'write_right' => 'Write the right one here.',
    'write_date' => 'Write the date here, such as 5/8/1985.',
    'which_row' => 'What is wrong? Choose it, then write the right one.',
    'more_rows' => 'More',
    'carries' => 'What do you carry?',
    'all_products' => 'All of them',
    'goes' => 'Where do you work?',
    'ready' => 'Your information is complete. Send it to us?',
    'submitted' => "You are registered ✅ We will check your information and tell you here.\nIf you like, send photos of your national ID, licence, vehicle registration or passport. They are optional.",
    'submitted_wait' => 'We have your registration ✅ We are checking it and will tell you here.',
    'approved' => "Congratulations :name, you are approved ✅\nWe will tell you when there is a load for you.",
    'approved_idle' => 'You are approved ✅ We will tell you when there is a load for you.',
    'sent_back' => "Your information needs a correction:\n:reason",
    'send_form_again' => 'Take a photo of the corrected form and send it here.',
    'which_paper' => 'What is this photo? Choose from the list.',
    'send_paper' => 'Send the photo here: :paper.',
    'paper_saved' => 'We have the photo ✅ (:paper)',
    'papers_done' => 'We have all your papers ✅ Nothing else is needed.',
    'sorry' => 'Something went wrong on our side. Tap "Continue" or talk to our staff.',

    'papers' => [
        'national_id_front' => 'National ID, front', 'national_id_back' => 'National ID, back', 'driving_licence' => 'Driving licence',
        'vehicle_registration' => 'Vehicle registration', 'passport' => 'Passport',
    ],

    'buttons' => [
        'human' => 'Talk to staff', 'continue' => 'Continue', 'no_form' => 'I have no form', 'right' => 'Correct', 'wrong' => 'Something is wrong',
        'type' => 'I will type them', 'keep' => 'It is right', 'empty' => 'Leave it empty', 'choose' => 'Choose',
        'inside' => 'Inside Iraq', 'outside' => 'Outside Iraq', 'both' => 'Both', 'send' => 'Send it',
        'papers' => 'Send papers', 'not_now' => 'Not now', 'fix' => 'Correct it',
    ],

    'help' => [
        'asked' => 'Of course.', 'voice' => 'We cannot hear voice messages here.', 'unclear' => 'Let us talk to you directly.',
        'taken' => 'This number is already registered. Our staff will sort it out with you.', 'owner' => 'We could not confirm the number. Our staff will help you.', 'suspended' => 'Your account is suspended.',
        'tap' => 'Tap the button to reach our staff.', 'no_number' => 'We have your request and will write to you.', 'hours' => 'Hours: :hours',
        'open' => 'Write to staff', 'message' => 'Hello, I am a driver and I need help.',
    ],

    'owner' => [
        'ask' => 'It has been a long time. To make sure it is you, write the last 4 digits of your national ID.',
        'wrong' => 'That is not right. Write the last 4 digits of your national ID.',
    ],

    'words' => ['human' => ['staff', 'person', 'help', 'موظف']],

    'rows' => [
        'full_name' => 'Full name', 'birth_date' => 'Date of birth', 'birth_place' => 'Place of birth', 'governorate' => 'Governorate',
        'neighbourhood' => 'District / street / no.', 'address' => 'Address', 'ration_card_no' => 'Ration card number', 'national_id' => 'National ID number',
        'national_id_issuer' => 'National ID issuer', 'civil_register' => 'Register / page', 'mother_name' => "Mother's name", 'wife_name' => "Wife's name",
        'plate_number' => 'Plate number', 'plate_letter' => 'Plate letter', 'plate_region_code' => 'Plate region code', 'make' => 'Truck make',
        'colour' => 'Truck colour', 'model_year' => 'Truck model year', 'owner_name' => 'Truck owner', 'chassis_no' => 'Chassis number',
        'registration_no' => 'Registration number', 'registration_expires_on' => 'Registration expiry', 'phone' => 'Phone number',
        'residence_address' => 'Residence address', 'residence_card_no' => 'Residence card number', 'residence_card_issuer' => 'Residence card issuer',
    ],

    'templates' => [
        'driver_approved' => ['body' => 'Congratulations {{1}}, your registration with Sarh Al-Ofuq is approved ✅ We will tell you here when there is a load for you.', 'examples' => ['Test Driver']],
        'driver_sent_back' => ['body' => 'Hello {{1}}, your registration with Sarh Al-Ofuq needs a correction: {{2}}. Tap the button to correct it.', 'examples' => ['Test Driver', 'The registration number is not clear']],
        'driver_share_phone' => ['body' => 'To open your file with Sarh Al-Ofuq we need your phone number. Tap the button to share it with us.'],
    ],

    'admin' => [
        'title' => 'WhatsApp bot', 'support' => 'Talk to staff', 'support_phone' => 'Staff WhatsApp number',
        'support_phone_hint' => 'A driver who asks for a person gets a chat with this number. Empty uses the sales number.',
        'support_hours' => 'Answering hours', 'support_hours_hint' => 'The driver reads them with the button, such as: every day, 9:00 to 21:00. Leave empty if not decided.',
        'chats' => 'Driver chats', 'chat' => 'Chat', 'sender' => 'Driver', 'phone' => 'Phone', 'hidden' => 'Number hidden', 'last' => 'Last message',
        'needs_person' => 'Asked for staff', 'only_waiting' => 'Waiting for staff', 'open_file' => "Driver's file", 'write' => 'Write', 'done' => 'Done', 'nobody' => 'No chats yet',
        'month_sent' => 'Our messages this month', 'month_cost' => 'Estimated WhatsApp cost', 'month_failed' => 'Not delivered',
        'cost_hint' => 'The first :free replies are free. Meta\'s invoice decides.', 'delivered' => ':count delivered', 'failed_hint' => 'This month',
        'simulator' => 'Try the bot', 'simulator_hint' => 'A test chat with the bot. Nothing is sent to WhatsApp.', 'simulator_phone' => 'Test driver\'s number',
        'simulator_write' => 'Write a message', 'simulator_photo' => 'Photo', 'simulator_send' => 'Send', 'simulator_voice' => 'Voice message', 'simulator_empty' => 'Write "hello" to start.', 'private' => 'Holds personal information, so the text is not kept.',
    ],
];
