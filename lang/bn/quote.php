<?php

// Bengali, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'লেটার অব ক্রেডিট (L/C)',
        'tt_advance' => 'অগ্রিম ব্যাংক ট্রান্সফার (TT)',
        'cad' => 'নথির বিপরীতে নগদ (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*কোটেশন*\nনম্বর: {offer}\n\nনমস্কার {name},\nআপনার অনুরোধের জন্য ধন্যবাদ। আমাদের প্রস্তাব:\n\nপণ্য: {product}\nপরিমাণ: {quantity}\nপ্যাকিং: {packing}\n*প্রতি টনের দাম: {price}*\nমোট: {total}\nডেলিভারির শর্ত: {incoterm} {place}\nপেমেন্ট: {payment}\nমেয়াদ: {valid_until} পর্যন্ত\n\n{note}\n\nগ্রহণ করতে বা প্রশ্ন করতে নিচের বোতামে চাপুন।",
];
