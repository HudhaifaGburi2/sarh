<?php

// Thai, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'เลตเตอร์ออฟเครดิต (L/C)',
        'tt_advance' => 'โอนเงินล่วงหน้า (TT)',
        'cad' => 'ชำระเงินเมื่อรับเอกสาร (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*ใบเสนอราคา*\nเลขที่: {offer}\n\nเรียน {name}\nขอบคุณสำหรับคำขอของคุณ ข้อเสนอของเรา:\n\nสินค้า: {product}\nปริมาณ: {quantity}\nบรรจุภัณฑ์: {packing}\n*ราคาต่อตัน: {price}*\nรวม: {total}\nเงื่อนไขการส่งมอบ: {incoterm} {place}\nการชำระเงิน: {payment}\nใช้ได้ถึง: {valid_until}\n\n{note}\n\nหากต้องการตอบรับหรือสอบถาม กรุณากดปุ่มด้านล่าง",
];
