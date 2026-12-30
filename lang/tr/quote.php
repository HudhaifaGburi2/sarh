<?php

// Turkish, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'Akreditif (L/C)',
        'tt_advance' => 'Peşin havale (TT)',
        'cad' => 'Vesaik karşılığı ödeme (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*Fiyat teklifi*\nNo: {offer}\n\nMerhaba {name},\ntalebiniz için teşekkür ederiz. Teklifimiz:\n\nÜrün: {product}\nMiktar: {quantity}\nAmbalaj: {packing}\n*Ton fiyatı: {price}*\nToplam: {total}\nTeslim şekli: {incoterm} {place}\nÖdeme: {payment}\nGeçerlilik tarihi: {valid_until}\n\n{note}\n\nKabul etmek veya soru sormak için aşağıdaki düğmeye dokunun.",
];
