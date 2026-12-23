<?php

return [
    'method' => ['cash' => 'Cash', 'transfer' => 'Exchange office transfer', 'card' => 'Card', 'bank' => 'Bank account'],
    'state' => ['none' => 'No fee', 'later' => 'After delivery', 'due' => 'Not paid', 'part' => 'Partly paid', 'paid' => 'Paid'],
    'resources' => ['one' => 'driver payment', 'many' => 'Drivers\' pay'],
    'section' => 'Driver\'s pay',
    'fields' => [
        'fee' => 'Fee', 'paid' => 'Paid', 'left' => 'Left to pay', 'state' => 'Status', 'amount' => 'Amount', 'currency' => 'Currency', 'method' => 'Paid by', 'reference' => 'Transfer or receipt number', 'paid_on' => 'Paid on',
        'note' => 'Note', 'reason' => 'Reason', 'payment' => 'Payment', 'by' => 'By', 'driver' => 'Driver', 'to' => 'Paid to', 'shipment' => 'Shipment', 'voided' => 'Voided', 'from' => 'From', 'until' => 'Until', 'total' => 'Total',
    ],
    'hints' => ['advance' => 'The truck is not delivered yet, so this is an advance.', 'company' => 'The truck belongs to :company, so the company is paid.', 'none' => 'Nothing was paid yet.', 'no_fee' => 'Set the fee first.', 'wish' => 'The driver wants it by: :method.', 'changed' => 'The driver changed this on :date. Call them before you pay.'],
    'actions' => [
        'pay' => 'Record a payment', 'fee' => 'Change the fee', 'fee_text' => 'Agree with the driver first. The reason stays in the shipment\'s history.', 'void' => 'Void a payment', 'void_text' => 'It no longer counts, and stays in the list with the reason.',
        'paid' => 'Payment recorded', 'voided' => 'Payment voided', 'open' => 'Open the shipment',
    ],
];
