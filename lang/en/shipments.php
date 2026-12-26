<?php

return [
    'status' => [
        'planned' => 'Planned', 'assigned' => 'Waiting to load', 'at_loading' => 'At the loading site', 'loaded' => 'Loaded', 'departed' => 'Departed', 'at_border' => 'At the border',
        'customs_cleared' => 'Customs cleared', 'in_transit' => 'Crossed the border', 'arrived' => 'Arrived', 'delivered' => 'Delivered', 'closed' => 'Closed', 'cancelled' => 'Cancelled',
    ],
    'event' => ['created' => 'Created', 'status' => 'New status', 'note' => 'Note', 'paper' => 'A photo arrived', 'certificate' => 'Certificate confirmed', 'certificate_void' => 'Certificate voided', 'weigh_slip' => 'Weighbridge weight confirmed', 'delivery' => 'Delivery confirmed', 'fee' => 'The driver\'s fee changed', 'expected' => 'Expected arrival', 'customs' => 'Customs clearance'],
    'source' => ['app' => 'Driver app', 'admin' => 'Admin', 'company' => 'Company account', 'whatsapp' => 'WhatsApp', 'excel' => 'Excel file', 'api' => 'Partner system', 'system' => 'Automatic'],
    'resources' => ['one' => 'shipment', 'many' => 'Shipments'],
    'sections' => ['trip' => 'Shipment', 'carrier' => 'Driver and truck', 'timeline' => 'What happened', 'status' => 'Status', 'delivery' => 'Delivery'],
    'fields' => [
        'tracking_no' => 'Tracking number', 'phone' => 'Phone', 'status' => 'Status', 'driver' => 'Driver', 'plate' => 'Truck', 'trailer_plate' => 'Trailer', 'carrier' => 'Cargo company', 'independent' => 'Independent driver',
        'planned_loading_on' => 'Loading day', 'planned_kg' => 'Planned load (t)', 'driver_fee' => 'Driver\'s pay', 'load' => 'Load', 'order' => 'Order', 'merchant' => 'Merchant',
        'time' => 'Time', 'note' => 'Note', 'reason' => 'Reason', 'new_status' => 'New status', 'not_reported' => 'Not reported', 'updated' => 'Last news', 'none' => 'Not set yet', 'heard' => 'We heard at :time',
        'delivered_at' => 'Delivered', 'received_kg' => 'Received weight (t)', 'loaded_kg' => 'Loaded weight', 'shortage' => 'Shortage', 'seals_intact' => 'Seals', 'delivery_note' => 'Note on the delivery', 'receipt' => 'Delivery receipt', 'confirmed' => 'Confirmed by', 'last_location' => 'Last seen',
    ],
    'delivery' => [
        'not_weighed' => 'Not weighed at the customer', 'shortage' => ':kg kg short (:percent%)', 'short_by' => ':kg kg (:percent%)', 'more' => ':kg kg more', 'seals_intact' => 'Seals whole', 'seals_broken' => 'Seals not whole', 'no_receipt' => 'No delivery receipt',
        'waiting' => 'What arrived at the customer is not confirmed yet.', 'not_yet' => 'The truck has not arrived yet.', 'too_short' => 'More than allowed', 'no_location' => 'No place received yet',
    ],
    'tabs' => ['all' => 'All', 'live' => 'Running', 'late' => 'Late', 'to_weigh' => 'Weights to confirm', 'to_confirm' => 'Delivery to confirm', 'pay_due' => 'Pay due', 'to_close' => 'Ready to close'],
    'notify' => ['delivered' => 'Shipment :tracking was delivered', 'open' => 'Confirm the delivery', 'late' => 'Shipment :tracking is late', 'open_trip' => 'Open the shipment'],
    'delay' => ['not_loading' => 'Its loading day passed and it has not arrived there', 'silent' => 'No news for a while'],
    'map' => [
        'title' => 'Truck map', 'live' => 'Trucks on the road', 'none' => 'No shipments are running', 'seen' => 'Last seen :ago', 'never' => 'No place received yet', 'show' => 'Show on the map', 'open' => 'Open the shipment', 'factory' => 'Open the factory',
        'hint' => 'Where the phone was at the last step or the last time the app was open. It is not live tracking.', 'late' => 'Late', 'zoom_in' => 'Zoom in', 'zoom_out' => 'Zoom out',
    ],
    'filters' => ['live' => 'Running now', 'no_certificate' => 'No confirmed certificate'],
    'actions' => [
        'assign' => 'Assign a driver', 'move' => 'Update the status', 'note' => 'Add a note', 'cancel' => 'Cancel the shipment', 'cancel_confirm' => 'If it came from a load, the place is offered to the next driver waiting.', 'close' => 'Close', 'done' => 'Saved', 'map' => 'Place on the map',
        'delivery_confirm' => 'Confirm the delivery', 'delivery_change' => 'Correct the delivery', 'delivery_receipt' => 'Add a photo of the receipt', 'delivery_done' => 'Delivery confirmed', 'delivery_hint' => 'From the delivery receipt or the customer\'s scale. Leave empty if it was not weighed.', 'open_receipt' => 'Open the receipt',
    ],
];
