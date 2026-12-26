<?php

return [
    'title' => 'Company account',
    'lead' => 'Sign in with your phone to follow your requests and trucks. Cargo companies and manufacturers that work with us sign in here too.',
    'nav' => 'Account sections',
    'companies' => 'Your companies',
    'pages' => [
        'orders' => 'Orders', 'requests' => 'Quotation requests', 'loads' => 'Loads', 'trips' => 'Trips and pay', 'drivers' => 'Drivers', 'groups' => 'Orders and drivers', 'permits' => 'Permit lists', 'trucks' => 'Waiting for a certificate', 'certificates' => 'Certificates', 'clearances' => 'Customs clearance',
    ],
    'empty' => [
        'title' => 'There is no company for this number', 'text' => 'Request a quotation with this number and it appears here. If your company works with us, write to us and we add you to it.',
        'driver_title' => 'You are registered as a driver', 'driver_text' => 'Your loads and pay are in the driver app.', 'driver_open' => 'Open the driver app',
    ],
    'orders' => [
        'none' => 'No orders yet', 'none_text' => 'Once we agree on your request, the order appears here with every truck on its way to you.', 'to' => 'To :place', 'contract' => 'contract',
        'delivered' => 'Delivered', 'moving' => 'On the way', 'left' => 'Still to come', 'of' => ':done of :total', 'trucks' => ':done of :total trucks delivered', 'no_trucks' => 'No trucks have been arranged yet.',
        'on_way' => 'Trucks now', 'arrived' => 'Trucks delivered (:count)', 'expected' => 'Expected :day', 'confirm' => 'Confirm what arrived', 'progress' => ':delivered delivered and :moving on the way of :total',
    ],
    'truck' => [
        'back' => 'All orders', 'number' => 'Shipment', 'driver' => 'Driver', 'plate' => 'Truck', 'trailer' => 'Trailer', 'road' => 'Road', 'from_to' => 'From :from to :to', 'steps' => 'The trip', 'not_reported' => 'Not reported',
        'expected' => 'Expected arrival', 'usual' => 'The usual time on this road', 'no_day' => 'We tell you once the day is known', 'weights' => 'Weights', 'loaded' => 'When loaded', 'received' => 'At your site', 'difference' => 'Difference',
        'planned' => 'Planned weight', 'short' => ':kg kg less (:percent%)', 'more' => ':kg kg more', 'same' => 'No difference', 'papers' => 'Papers', 'certificate' => 'Loading certificate :number of :day', 'seals' => 'Seals: :seals',
        'no_papers' => 'The papers appear after loading.', 'receipt' => 'Photo of the delivery receipt', 'confirm_title' => 'What arrived?', 'confirm_text' => 'Write the weight from your scale, and check the seals before unloading. It cannot be changed after you send it.',
        'weight' => 'Received weight in tons', 'weight_hint' => 'Such as 33.9', 'not_weighed' => 'We did not weigh the truck', 'seals_question' => 'Were the seals whole?', 'yes' => 'Yes, all of them', 'no' => 'No, one was open or broken',
        'note' => 'Note', 'send' => 'Confirm the delivery', 'confirmed' => 'Thank you. We noted what arrived.', 'done' => 'Delivery confirmed on :day', 'not_weighed_done' => 'Not weighed', 'seals_whole' => 'Seals whole', 'seals_broken' => 'Seals not whole',
        'required' => 'Please fill this in.', 'weight_wrong' => 'Write the weight in tons, such as 33.9.', 'help' => 'Ask about this truck', 'help_message' => 'Hello, I am asking about shipment :tracking.',
    ],
    'loads' => [
        'none' => 'No open loads right now', 'none_text' => 'A new load appears here when we announce it.', 'number' => 'Load :number', 'loading' => 'Loading :dates', 'each' => ':tons for each truck', 'free' => '{0} All places are taken|{1} One place left|[2,*] :count places left',
        'pay' => ':pay for each truck', 'no_pay' => 'Pay by agreement', 'pick_open' => 'Take a place for a driver', 'pick_full' => 'Put a driver on the waiting list', 'close' => 'Close', 'who' => 'Which driver?', 'pick' => 'Choose the driver first.',
        'no_drivers' => 'Your company has no other approved driver.', 'take' => 'Take the place', 'wait' => 'Put on the waiting list', 'taken' => 'The place is taken for :name, and we told them.', 'waits' => ':name is on the waiting list.', 'left' => 'The place of :name is cancelled.',
        'yours' => 'Your drivers on this load', 'position' => 'Number :number on the waiting list', 'offer' => 'A place came free. Answer before :time', 'answer_yes' => 'Take it', 'give_up' => 'Cancel', 'sure' => 'Are you sure? The place goes to another driver.', 'late' => 'Loading is soon, so this counts as a late cancellation.', 'yes' => 'Yes, cancel it', 'no' => 'No', 'gone' => 'This place is no longer held for :name.',
    ],
    'trips' => [
        'none' => 'No trips yet', 'none_text' => 'Every trip of your drivers appears here with its pay.', 'due' => 'We owe you', 'due_trips' => '{1} for one trip|[2,*] for :count trips', 'due_none' => 'Nothing is due right now.',
        'live' => 'On the road now', 'past' => 'Finished trips', 'fee' => 'Fee', 'paid' => 'Paid', 'left' => 'Left', 'delivered' => 'Delivered on :day',
        'pay' => ['none' => 'No fee set', 'later' => 'After delivery', 'due' => 'Due', 'part' => 'Part paid', 'paid' => 'Paid'],
    ],
    'drivers' => [
        'none' => 'No drivers under your company yet', 'text' => 'A driver registers in the app and chooses your company. Then we approve them.', 'invite' => 'Send the registration link', 'help' => 'A driver left the company? Tell us',
        'message' => "Hello, please register as a driver in the Sarh Al-Ofuq app and choose our company “:company”:\n:url", 'help_message' => 'Hello, this is :company. I want to change our list of drivers: ',
        'free' => 'Free', 'busy' => 'On a trip', 'pending' => 'We are checking their file', 'expires' => ':paper: runs out on :day', 'expired' => ':paper: ran out on :day', 'no_truck' => 'No truck in their file',
    ],
    'groups' => [
        'text' => 'Each order with the company it is for and the drivers who will load at your site. Download the drivers\' file to get the security permit.',
        'none' => 'No orders at your site now', 'none_text' => 'Each order loaded at your site appears here with the company it is for, and then the drivers when they accept.', 'waiting' => 'No drivers are waiting to load for this order now. They appear here when they accept a load.',
        'company' => 'Company', 'product' => 'Product', 'order' => 'Order', 'names' => 'Names of the drivers', 'download' => 'Download the drivers\' file (:count)', 'preparing' => 'Preparing the file',
        'private' => 'The file holds ID numbers and names of the drivers\' family members. Use it for the security permit only. Each download is logged with the name of who made it.',
        'gone' => 'No drivers are waiting to load for this order any more.',
    ],
    'trucks' => [
        'none' => 'No trucks wait for a certificate', 'none_text' => 'When we send a truck to your site, it appears here with the driver and the plate.', 'no_site' => 'We have no loading site for your company yet. Write to us to add it.',
        'driver' => 'Driver', 'plate' => 'Truck', 'load' => 'Load', 'to' => 'Consignee', 'day' => 'Loading day', 'here' => 'At the site now', 'coming' => 'On its way to you', 'gone' => 'Left without a certificate', 'checking' => 'Being checked',
        'write' => 'Write the certificate', 'change' => 'Correct the certificate', 'close' => 'Close', 'number' => 'Certificate number', 'issued_on' => 'Certificate date', 'weight' => 'Net weight', 'weight_hint' => 'In tons or in kilograms', 'volume' => 'Volume in litres', 'seals' => 'Seal numbers', 'seals_hint' => 'With a space between them', 'left_at' => 'Left the site at', 'left_hint' => 'Such as 14:30',
        'save' => 'Save the certificate', 'saved' => 'Certificate :number is saved.', 'being_checked' => 'We received certificate :number and are checking a value that differs from ours.', 'not_waiting' => 'This truck no longer waits for a certificate.',
        'sheet_title' => 'Several trucks in an Excel file', 'sheet_text' => 'Download the file with the waiting trucks, fill in the coloured columns and send it back here.', 'site' => 'Loading site', 'download' => 'Download the file', 'file' => 'The file you filled in', 'send' => 'Send the file', 'sending' => 'Sending',
        'wrong' => ['date' => 'Write the date like 2026-12-23.', 'weight' => 'Write the weight in tons or kilograms, such as 34.8 or 34810.', 'volume' => 'Write the volume in litres, such as 34465.', 'time' => 'Write the time like 14:30.', 'no_file' => 'Choose the file first.', 'not_excel' => 'Send an Excel file (xlsx).', 'big' => 'The file is larger than 5 MB.'],
    ],
    'certificates' => [
        'none' => 'No certificates yet', 'none_text' => 'Every certificate you give one of our trucks appears here.', 'files' => 'Files we received', 'from' => ':day · :site', 'original' => 'Result',
    ],
    'people' => [
        'title' => 'Who can open the company\'s account', 'count' => 'People', 'name' => 'Name', 'phone' => 'Phone', 'last_login' => 'Last sign-in', 'never' => 'Has not signed in yet', 'invite' => 'Add a person', 'invite_text' => 'They sign in on the website with their phone and a code sent on WhatsApp, and see only this company.',
        'send' => 'Send the invitation on WhatsApp', 'remove' => 'Remove', 'remove_text' => 'They can no longer open the company\'s account. If their phone is the contact phone of a merchant, it is removed too, because it opens the account.', 'invited' => ':name was added. Send them the invitation on WhatsApp.', 'removed' => 'Removed', 'none' => 'Nobody yet',
        'not_possible' => 'This number belongs to our staff or to a suspended account.', 'message' => "Hello :name,\nWe opened an account for “:company” on the Sarh Al-Ofuq website. Sign in with this phone number, and the code arrives on WhatsApp:\n:url",
    ],
    'expected' => ['action' => 'Expected arrival', 'day' => 'Day', 'hint' => 'The merchant sees it. Leave it empty to work it out from earlier trips on the same road.', 'usual' => ':day, the usual time'],
    'notify' => ['received' => 'The customer confirmed shipment :tracking', 'open' => 'Open the shipment'],
];
