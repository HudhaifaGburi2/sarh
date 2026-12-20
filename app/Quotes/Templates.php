<?php

namespace App\Quotes;

/**
 * The default WhatsApp texts, used by the settings migration and by "Restore default" in
 * the admin. Placeholders are listed in QuoteMessage::PLACEHOLDERS.
 */
final class Templates
{
    public const QUOTE = [
        'ar' => <<<'TXT'
            السلام عليكم، أرغب بطلب عرض سعر من صرح الأفق
            رقم الطلب: {reference}

            المنتج: {product}
            المواصفة: {standard}
            أهم المواصفات: {key_specs}
            الكمية: {quantity}
            التعبئة: {packing}
            الشروط: {incoterm}
            ميناء الوجهة: {destination}
            الفترة: {delivery_window}
            الدفع: {payment}

            الاسم: {name}
            الشركة: {company}
            البلد: {country}
            الهاتف: {phone}

            ملاحظات: {notes}

            صورة المنتج: {photo_url}
            رابط المنتج: {product_url}
            TXT,
        'en' => <<<'TXT'
            Hello, I would like a quotation from Sarh Al-Ofuq
            Request number: {reference}

            Product: {product}
            Standard: {standard}
            Key specs: {key_specs}
            Quantity: {quantity}
            Packing: {packing}
            Terms: {incoterm}
            Destination port: {destination}
            Delivery window: {delivery_window}
            Payment: {payment}

            Name: {name}
            Company: {company}
            Country: {country}
            Phone: {phone}

            Notes: {notes}

            Product photo: {photo_url}
            Product page: {product_url}
            TXT,
    ];

    public const REPLY = [
        'ar' => 'السلام عليكم {name}، معك فريق المبيعات في صرح الأفق بخصوص طلبكم {reference} ({product}).',
        'en' => 'Hello {name}, this is the sales team at Sarh Al-Ofuq about your request {reference} ({product}).',
    ];
}
