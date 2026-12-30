<?php

// Kurdish (Sorani), for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in Arabic.
return [
    'payment' => [
        'lc' => 'ئیعتیمادی بانکی (L/C)',
        'tt_advance' => 'حەواڵەی پێشوەختە (TT)',
        'cad' => 'پارەدان بەرامبەر بەڵگەنامە (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*نرخنامە*\nژمارە: {offer}\n\nسڵاو {name}،\nسوپاس بۆ داواکەتان. نرخنامەکەمان:\n\nبەرهەم: {product}\nبڕ: {quantity}\nپێچانەوە: {packing}\n*نرخی هەر تەنێک: {price}*\nکۆی گشتی: {total}\nمەرجی گەیاندن: {incoterm} {place}\nپارەدان: {payment}\nکاردەکات تا: {valid_until}\n\n{note}\n\nبۆ ڕازیبوون یان پرسیارکردن، دوگمەی خوارەوە دابگرن.",
];
