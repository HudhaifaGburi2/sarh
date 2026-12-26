<?php

// The permit list, البرقية (ADR 0030): the drivers of one trader for one route, whom the factory submits for the security permit.
return [
    'one' => 'permit list', 'many' => 'Permit lists',
    'axis' => ['basra' => 'Basra', 'jordan' => 'Jordan', 'syria' => 'Syria'],
    'status' => ['draft' => 'Draft', 'sent' => 'With the factory', 'approved' => 'Valid', 'ended' => 'Over'],
    'trucks_by' => ['us' => 'We do', 'trader' => 'The trader, with own trucks and drivers'],
    'ours' => 'Sarh Al-Ofuq (our own stock)',
    'fields' => [
        'reference' => 'Number', 'merchant' => 'Trader', 'site' => 'Factory', 'axis' => 'Route', 'status' => 'Status', 'notes' => 'Notes', 'names' => 'Names', 'sent_at' => 'Sent', 'approved_at' => 'Permit given', 'ends_on' => 'Last day of the list',
        'file' => 'The trader\'s file (Excel)', 'full_name' => 'Name', 'plate' => 'Truck', 'problem' => 'What is missing', 'refused' => 'Permit', 'drivers' => 'Drivers', 'trucks_by' => 'Who sends the trucks', 'needs_permit' => 'Loading only with a security permit',
    ],
    'hints' => [
        'merchant' => 'Leave it empty for our own drivers and stock. Each trader has a list of their own.', 'axis_one' => 'One list for each route. The same driver may be on the lists of several routes.',
        'file' => 'A row for each driver, with the rows of the driver\'s form. The order of the columns does not matter. It can be added later.', 'ends_on' => 'A list lasts one month. After this day its drivers cannot load until their names are submitted again.',
        'needs_permit' => 'When this is on, a driver can take a load from this factory only with their name on a valid list for the same trader and route.',
        'axis' => 'Which list loads to this place count for.', 'axis_usual' => 'By its country',
        'trucks_by' => 'The trader\'s trucks: only drivers on the trader\'s list take the load, the trader pays them, and there are no loyalty points.',
    ],
    'actions' => [
        'import' => 'Add an Excel file', 'add_drivers' => 'Add drivers from the system', 'send' => 'Send to the factory', 'send_text' => 'The list appears on the factory\'s page with the drivers\' file. The names do not change after that, unless you take it back to a draft.', 'take_back' => 'Back to a draft', 'take_back_text' => 'It leaves the factory\'s page until you send it again.',
        'approve' => 'The permit was given', 'approve_text' => 'Its drivers can load from now on. Whoever has no file with us gets one from what the trader sent, and signs in with their phone number.', 'change_end' => 'Change the last day', 'end' => 'End the list', 'end_text' => 'Its drivers no longer load with this list. Trips under way go on.',
        'renew' => 'New list with the same names', 'renew_text' => 'A draft for another month, without those who did not get the permit.', 'download' => 'Download the drivers\' file', 'correct' => 'Correct', 'refuse' => 'Did not get the permit', 'allow' => 'Got the permit', 'remove' => 'Take off the list',
        'done' => 'Done', 'imported' => ':added added, :repeated repeated',
    ],
    'refused' => 'No permit', 'allowed' => 'On the list',
    'gaps' => 'Missing or wrong: :names',
    'problem' => [
        'national_id' => 'No ID number, so we cannot know the driver at loading.', 'phone' => 'The phone number is missing or wrong, so the driver cannot sign in.', 'phone_used' => 'The phone number belongs to another driver or to staff.',
        'not_approved' => 'Has a file with us that is not approved yet. Review it under Drivers.', 'details' => 'The ID, plate or chassis number belongs to another driver.', 'rows' => 'No file was made. Correct: :names',
    ],
    'via_trader' => ['label' => 'Trader\'s driver', 'text' => 'Takes only the loads of their permit lists.', 'open' => 'Make them our driver', 'open_text' => 'Our own loads open to them too. Review their file and speak with them first.'],
    'page' => [
        'title' => 'Permit lists', 'text' => 'Each list is for one trader and one route. Download the drivers\' file, submit it for the security permit, and tell us when it is given.',
        'none' => 'No lists now', 'none_text' => 'When we send you the drivers of a trader, the list appears here.', 'company' => 'Company', 'axis' => 'Route', 'count' => 'Drivers', 'until' => 'Valid until', 'sent' => 'Sent',
        'download' => 'Download the drivers\' file', 'show' => 'Show the names', 'hide' => 'Hide the names', 'approved' => 'The permit was given', 'approve_hint' => 'If someone did not get it, show the names and mark them first. A list lasts one month.', 'approve_ask' => 'Was the permit given to everyone on this list, except those you marked?',
        'approved_done' => 'Thank you. Its drivers can load until :day.', 'refuse' => 'Did not get it', 'allow' => 'Got it', 'saved' => 'Saved.', 'gone' => 'This list has changed. Reload the page.',
        'waiting' => 'Waiting for the permit', 'running' => 'Valid', 'names' => 'Names of the drivers',
    ],
];
