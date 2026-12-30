<?php

// Chinese (simplified), for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => '信用证 (L/C)',
        'tt_advance' => '预付电汇 (TT)',
        'cad' => '付款交单 (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*报价*\n编号：{offer}\n\n{name}，您好：\n感谢您的询价。我们的报价如下：\n\n产品：{product}\n数量：{quantity}\n包装：{packing}\n*每吨价格：{price}*\n总价：{total}\n交货条件：{incoterm} {place}\n付款方式：{payment}\n有效期至：{valid_until}\n\n{note}\n\n如需确认或有疑问，请点击下方按钮。",
];
