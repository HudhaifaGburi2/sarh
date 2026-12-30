<?php

// Russian, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'Аккредитив (L/C)',
        'tt_advance' => 'Предоплата переводом (TT)',
        'cad' => 'Оплата против документов (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*Ценовое предложение*\nНомер: {offer}\n\nЗдравствуйте, {name}!\nСпасибо за ваш запрос. Наше предложение:\n\nТовар: {product}\nКоличество: {quantity}\nУпаковка: {packing}\n*Цена за тонну: {price}*\nИтого: {total}\nУсловия поставки: {incoterm} {place}\nОплата: {payment}\nДействует до: {valid_until}\n\n{note}\n\nЧтобы принять предложение или задать вопрос, нажмите кнопку ниже.",
];
