<?php

// Vietnamese, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'Thư tín dụng (L/C)',
        'tt_advance' => 'Chuyển khoản trước (TT)',
        'cad' => 'Trả tiền khi nhận chứng từ (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*Báo giá*\nSố: {offer}\n\nKính chào {name},\ncảm ơn quý khách đã gửi yêu cầu. Báo giá của chúng tôi:\n\nSản phẩm: {product}\nSố lượng: {quantity}\nĐóng gói: {packing}\n*Giá mỗi tấn: {price}*\nTổng cộng: {total}\nĐiều kiện giao hàng: {incoterm} {place}\nThanh toán: {payment}\nCó hiệu lực đến: {valid_until}\n\n{note}\n\nĐể chấp nhận hoặc đặt câu hỏi, vui lòng nhấn nút bên dưới.",
];
