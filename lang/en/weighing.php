<?php

return [
    'section' => 'Weighbridge slip',
    'journal' => 'Weighbridge net :kg kg',
    'fields' => [
        'slip_no' => 'Card number', 'weighed_on' => 'Weighed on', 'empty_kg' => 'Empty weight (kg)', 'total_kg' => 'Total weight (kg)', 'net_kg' => 'Net weight (kg)',
        'driver_name' => 'Driver on the slip', 'plate' => 'Truck on the slip',
    ],
    'status' => ['waiting' => 'Waits to be confirmed', 'confirmed' => 'Confirmed'],
    'hints' => [
        'empty' => 'No weighbridge slip yet. The driver photographs it after loading, or you enter it.',
        'counts' => 'The net weight confirmed here is the loaded quantity, and the shortage at delivery is worked out from it.',
        'kg' => 'In kilograms, as on the slip.',
    ],
    'errors' => ['kg' => 'Write the weight in kilograms, such as 25100.'],
    'problem' => [
        'net_missing' => 'The net weight is missing or makes no sense.', 'sum_wrong' => 'Total less empty is not the net weight.', 'slip_used' => 'The same slip is recorded for another shipment.',
        'weight_far' => 'The weight is far from the planned load.', 'certificate_differs' => 'The weight differs from the loading certificate.', 'driver' => 'Another driver\'s name.', 'plate' => 'Another truck\'s number.',
        'photo_unclear' => 'Some values are not clear on the photo.',
    ],
    'actions' => ['confirm' => 'Confirm the weight', 'enter' => 'Enter the weighbridge slip', 'change' => 'Correct the weight', 'photo' => 'Add a photo of the slip', 'saved' => 'Weighbridge weight confirmed'],
    'notify' => ['review' => 'A weighbridge slip waits to be confirmed: :tracking'],
];
