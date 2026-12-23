<?php

return [
    'status' => [
        'planned' => 'Planned', 'assigned' => 'Waiting to load', 'at_loading' => 'At the loading site', 'loaded' => 'Loaded', 'departed' => 'Departed', 'at_border' => 'At the border',
        'customs_cleared' => 'Customs cleared', 'in_transit' => 'Crossed the border', 'arrived' => 'Arrived', 'delivered' => 'Delivered', 'closed' => 'Closed', 'cancelled' => 'Cancelled',
    ],
    'event' => ['created' => 'Created', 'status' => 'New status', 'note' => 'Note', 'paper' => 'A photo arrived', 'certificate' => 'Certificate confirmed', 'certificate_void' => 'Certificate voided'],
    'source' => ['app' => 'Driver app', 'admin' => 'Admin', 'company' => 'Company page', 'whatsapp' => 'WhatsApp', 'excel' => 'Excel file', 'api' => 'Partner system', 'system' => 'Automatic'],
    'resources' => ['one' => 'shipment', 'many' => 'Shipments'],
    'sections' => ['trip' => 'Shipment', 'carrier' => 'Driver and truck', 'timeline' => 'What happened', 'status' => 'Status'],
    'fields' => [
        'tracking_no' => 'Tracking number', 'phone' => 'Phone', 'status' => 'Status', 'driver' => 'Driver', 'plate' => 'Truck', 'trailer_plate' => 'Trailer', 'carrier' => 'Cargo company', 'independent' => 'Independent driver',
        'planned_loading_on' => 'Loading day', 'planned_kg' => 'Planned load (t)', 'driver_fee' => 'Driver\'s pay', 'load' => 'Load', 'order' => 'Order', 'merchant' => 'Merchant',
        'time' => 'Time', 'note' => 'Note', 'reason' => 'Reason', 'new_status' => 'New status', 'not_reported' => 'Not reported', 'updated' => 'Last news', 'none' => 'Not set yet', 'heard' => 'We heard at :time',
    ],
    'filters' => ['live' => 'Running now', 'no_certificate' => 'No confirmed certificate'],
    'actions' => [
        'assign' => 'Assign a driver', 'move' => 'Update the status', 'note' => 'Add a note', 'cancel' => 'Cancel the shipment', 'cancel_confirm' => 'If it came from a load, the place is offered to the next driver waiting.', 'close' => 'Close', 'done' => 'Saved', 'map' => 'Place on the map',
    ],
];
