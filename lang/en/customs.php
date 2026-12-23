<?php

return [
    'direction' => ['export' => 'Export', 'transit' => 'Transit', 'import' => 'Import'],
    'status' => ['collecting' => 'Collecting papers', 'submitted' => 'Declared', 'query' => 'Customs ask for something', 'cleared' => 'Cleared', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'],
    'paper' => [
        'invoice' => 'Commercial invoice', 'packing_list' => 'Packing list', 'origin' => 'Certificate of origin', 'export_permit' => 'Export permit', 'quality' => 'Inspection certificate', 'contract' => 'Contract',
        'waybill' => 'Waybill', 'authorisation' => 'Broker\'s authorisation', 'certificate' => 'Loading certificate (بوجر)', 'passport' => 'Driver\'s passport', 'driving_licence' => 'Driving licence', 'vehicle_registration' => 'Vehicle registration',
        'truck_insurance' => 'Truck insurance', 'national_id' => 'National ID', 'declaration' => 'Customs declaration', 'other' => 'Another paper',
    ],
    'fields' => [
        'shipment' => 'Shipment', 'trip' => 'The truck now', 'border' => 'Border crossing', 'broker' => 'Broker', 'broker_id' => 'Broker', 'ourselves' => 'We do it ourselves', 'papers' => 'Papers', 'status' => 'Customs file', 'remark' => 'What customs said',
        'direction' => 'Direction', 'declaration_no' => 'Declaration number', 'fee_usd' => 'Clearing cost (USD)', 'usual_usd' => 'Cost before (USD)', 'saving' => 'Saved', 'submitted_at' => 'Declared', 'cleared_at' => 'Cleared',
        'question' => 'What do customs ask for?', 'reason' => 'Why was it rejected?', 'kind' => 'Kind of paper', 'file' => 'File', 'number' => 'Its number', 'for_order' => 'For all trucks of the order', 'licence_no' => 'Broker\'s licence number', 'hs_code' => 'Customs tariff code (HS)',
    ],
    'declare' => [
        'shipment' => 'Shipment number', 'direction' => 'Direction', 'border' => 'Border crossing', 'exporter' => 'Exporter', 'consignee' => 'Consignee', 'country' => 'Country of arrival', 'contract' => 'Contract or order', 'incoterm' => 'Delivery term',
        'product' => 'Goods', 'hs_code' => 'Tariff code (HS)', 'net_kg' => 'Net weight (kg)', 'volume_l' => 'Volume (litres)', 'certificate_no' => 'Loading certificate no.', 'certificate_day' => 'Loading certificate date', 'seals' => 'Seals',
        'from' => 'Loaded at', 'to' => 'Unloaded at', 'plate' => 'Truck plate', 'trailer_plate' => 'Trailer plate', 'registration_no' => 'Vehicle registration no.', 'driver' => 'Driver', 'passport_no' => 'Passport no.', 'licence_no' => 'Driving licence no.',
        'declaration_no' => 'Declaration number',
    ],
    'sheet' => ['name' => 'Declaration', 'papers' => 'Papers', 'there' => 'Included', 'missing' => 'Missing'],
    'pack' => ['complete' => 'All the papers it needs are here.', 'missing' => '{1} One paper is missing.|[2,*] :count papers are missing.', 'open' => 'Open', 'known' => 'On record'],
    'wrong_file' => 'Send a PDF or a clear photo, up to 15 MB.',
    'from' => ['order' => 'For all trucks of the order', 'truck' => 'For this truck', 'trip' => 'From the trip', 'driver' => 'From the driver\'s file'],
    // Staff
    'resources' => ['one' => 'customs file', 'many' => 'Customs clearance'],
    'tabs' => ['collecting' => 'Collecting papers', 'submitted' => 'With customs', 'answer' => 'Need an answer', 'cleared' => 'Cleared', 'all' => 'All'],
    'sections' => ['title' => 'Customs: :tracking', 'declare' => 'What to declare', 'status' => 'Customs file', 'cost' => 'Cost', 'shipment' => 'Customs clearance'],
    'hints' => [
        'list' => 'Every truck that crosses a border has a file. It opens by itself when a driver takes the trip, if the crossing is set.', 'declare' => 'From our records. An empty field has not reached us yet.', 'fee' => 'Everything we paid for this truck at the crossing. It can be written later.',
        'usual' => 'What we paid for a truck before we cleared them ourselves.', 'no_usual' => 'Write the cost before in the settings to see what is saved.', 'file' => 'A PDF or a photo, up to 15 MB.', 'for_order' => 'Such as the contract: it appears in the file of every truck of this order.',
        'border' => 'Sites of the kind "Border crossing".', 'border_load' => 'Choose it for trips to another country: each truck then gets a customs file.', 'ask_driver' => 'The driver is told in the app to photograph the papers that are missing, at most once a day.', 'none' => 'No file yet.',
        'cancel' => 'For a file at the wrong crossing, or a truck that goes another way. It leaves the broker\'s account together with the driver\'s papers. If it was declared, withdraw the declaration. You can open it again on the shipment\'s page.',
        'hs_code' => 'Such as 2713.20 for petroleum bitumen. Check it with the broker.',
    ],
    'actions' => [
        'submit' => 'Declared to customs', 'answered' => 'Answered and declared again', 'take_back' => 'Not cleared yet', 'clear' => 'Cleared', 'ask' => 'Customs ask for something', 'reject' => 'Rejected', 'details' => 'Change broker and cost',
        'cancel' => 'Cancel this file', 'tell_broker' => 'Tell the broker on WhatsApp', 'ask_driver' => 'Ask the driver for papers', 'asked' => 'We told the driver', 'done' => 'Saved', 'open' => 'Open a customs file',
        'add' => 'Add a paper', 'added' => 'The paper was added', 'download' => 'Download the whole file', 'remove' => 'Delete', 'removed' => 'A paper was deleted', 'remove_text' => 'The paper is deleted from this file.', 'remove_order' => 'This paper is for all trucks of the order and is deleted from all their files.',
        'message' => "Hello, we have a truck to clear.\nShipment: :tracking\nTruck: :plate\nCrossing: :border\nAll papers are in your account:\n:url",
    ],
    'notify' => [
        'withdraw' => 'Shipment :tracking was cancelled after it was declared', 'query' => 'Customs ask for something for shipment :tracking', 'rejected' => 'Customs rejected shipment :tracking', 'at_border' => 'Shipment :tracking is at the border and its customs file is not ready',
        'missing' => 'Missing: :papers', 'open' => 'Open the file',
    ],
    'stats' => [
        'cleared' => 'Trucks cleared this year', 'cleared_text' => '{0} No files open|{1} One file open|[2,*] :count files open', 'time' => 'Usual time to clear', 'hours' => ':hours h', 'time_text' => 'From the declaration to cleared', 'fees' => 'Clearing cost this year', 'fees_text' => '{0} No cost written yet|{1} For one truck|[2,*] For :count trucks',
        'saving' => 'Saved this year', 'saving_text' => '{1} For one truck|[2,*] :each a truck, for :count trucks', 'no_saving' => 'Write the cost before in the settings', 'saving_later' => 'Counted once a truck is cleared and its cost is written',
    ],
    'settings' => [
        'title' => 'Customs clearance', 'saved' => 'The customs settings were saved', 'papers' => 'Papers each truck needs', 'papers_hint' => 'Check them with the broker for each crossing. The loading certificate and the driver\'s papers come from our own files.',
        'usual_usd' => 'Cost of clearing a truck before (USD)', 'usual_usd_hint' => 'What you paid before you cleared trucks yourselves. The saving is counted from it, for files opened from now on.', 'broker' => 'Who clears new files', 'broker_hint' => 'Add a company of the kind "Customs broker", then invite the people who sign in for it.',
    ],
    // The broker's account on the website
    'broker' => [
        'none' => 'No files now', 'none_text' => 'When we send a truck to the crossing it appears here with its papers.', 'waiting' => 'Waiting to be cleared', 'cleared' => 'Cleared', 'back' => 'All files', 'truck_is' => 'The truck: :status', 'what_now' => 'What happened?',
        'steps' => ['submit' => 'I declared it', 'ask' => 'Customs ask for something', 'clear' => 'It is cleared', 'reject' => 'It was rejected'], 'save' => ['submit' => 'Save as declared', 'ask' => 'Send the question to Sarh Al-Ofuq', 'clear' => 'Confirm it is cleared', 'reject' => 'Send the reason'],
        'done' => ['submit' => 'We noted that it was declared.', 'ask' => 'We have the question and answer you soon.', 'clear' => 'Thank you. We told the driver the road is open.', 'reject' => 'We have the reason and get in touch.', 'add' => 'The paper was added.', 'remove' => 'The paper was deleted.'],
        'fee_hint' => 'Everything we pay you for this truck. You can leave it empty for now.', 'fee_wrong' => 'Write the amount in dollars, such as 150.', 'long' => 'The text or number is too long.', 'no_file' => 'Choose the file first.', 'download' => 'Download all', 'add' => 'Add a paper or a photo of the declaration',
        'remove_yes' => 'Yes, delete it', 'private' => 'The driver\'s papers are private: you see them only until the file is cleared, and each opening is logged.', 'help' => 'Ask about this truck', 'help_message' => 'Hello, I am asking about the customs clearance of shipment :tracking.',
    ],
    // The driver app
    'app' => ['title' => 'Customs at :border', 'cleared' => 'Your papers are cleared. The road is open.', 'working' => 'We are working on your papers. Wait until you hear from us.', 'number' => 'Declaration number', 'call' => 'Call the broker'],
];
