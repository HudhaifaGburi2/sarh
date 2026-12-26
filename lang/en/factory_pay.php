<?php

// What we buy from factories: the price of a ton times the net weight of the weighbridge slip, in dollars.
return [
    'resources' => ['one' => 'factory account', 'many' => 'factory accounts'],
    'section' => 'Factory account',
    'payments' => 'Payments',
    'trips' => 'Loaded trucks',
    'fields' => [
        'rate' => 'Factory price for a ton', 'less' => 'Iron and packing (kg)', 'net' => 'Net weight (kg)', 'counted' => 'Weight that counts (kg)', 'due' => 'Owed to the factory', 'paid' => 'Paid', 'left' => 'Left',
        'open' => 'Trucks not settled', 'site' => 'Factory', 'ahead' => 'We paid ahead',
    ],
    'hints' => [
        'rate' => 'In dollars. Drivers and customers never see it.', 'less' => 'For jumbo bags and barrels: taken off for the factory only, not from the driver\'s pay.',
        'no_rate' => 'Enter the price of a ton first.', 'no_weight' => 'The amount is worked out once the weighbridge weight is confirmed.', 'open' => 'Loaded, but the price or the confirmed weight is missing.', 'pay' => 'In dollars. It may be paid ahead, before loading.',
    ],
    'errors' => ['less' => 'Write the weight in kilograms, such as 850.'],
    'actions' => ['price' => 'Price and deduction', 'pay' => 'Record a payment', 'void' => 'Void the payment'],
];
