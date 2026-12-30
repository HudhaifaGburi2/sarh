<?php

// Hindi, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'लेटर ऑफ़ क्रेडिट (L/C)',
        'tt_advance' => 'अग्रिम बैंक ट्रांसफ़र (TT)',
        'cad' => 'दस्तावेज़ों पर नकद (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*कोटेशन*\nसंख्या: {offer}\n\nनमस्ते {name},\nआपके अनुरोध के लिए धन्यवाद। हमारा प्रस्ताव:\n\nउत्पाद: {product}\nमात्रा: {quantity}\nपैकिंग: {packing}\n*प्रति टन कीमत: {price}*\nकुल: {total}\nडिलीवरी की शर्तें: {incoterm} {place}\nभुगतान: {payment}\nमान्य तिथि: {valid_until} तक\n\n{note}\n\nस्वीकार करने या सवाल पूछने के लिए नीचे का बटन दबाएँ।",
];
