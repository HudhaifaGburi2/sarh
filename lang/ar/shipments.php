<?php

// Shipments (one truck, one load): labels and the admin.
return [
    'status' => [
        'planned' => 'مخطط لها', 'assigned' => 'بانتظار التحميل', 'at_loading' => 'في موقع التحميل', 'loaded' => 'حُمّلت', 'departed' => 'غادرت', 'at_border' => 'على الحدود',
        'customs_cleared' => 'أُنجز التخليص', 'in_transit' => 'عبرت الحدود', 'arrived' => 'وصلت', 'delivered' => 'سُلّمت', 'closed' => 'أُغلقت', 'cancelled' => 'ملغاة',
    ],
    'event' => ['created' => 'أُنشئت', 'status' => 'تغيّرت الحالة', 'note' => 'ملاحظة', 'paper' => 'وصلت صورة', 'certificate' => 'تأكد البوجر', 'certificate_void' => 'أُلغي البوجر', 'weigh_slip' => 'تأكد وزن القبان', 'delivery' => 'تأكد ما وصل', 'fee' => 'تغيّرت أجرة السائق', 'expected' => 'الوصول المتوقع', 'customs' => 'التخليص الكمركي'],
    'source' => ['app' => 'تطبيق السواق', 'admin' => 'لوحة الإدارة', 'company' => 'حساب الشركة', 'whatsapp' => 'واتساب', 'excel' => 'ملف إكسل', 'api' => 'نظام شريك', 'system' => 'تلقائياً'],
    'resources' => ['one' => 'شحنة', 'many' => 'الشحنات'],
    'sections' => ['trip' => 'الشحنة', 'carrier' => 'السائق والسيارة', 'timeline' => 'ما حدث', 'status' => 'الحالة', 'delivery' => 'التسليم'],
    'fields' => [
        'tracking_no' => 'رقم التتبع', 'phone' => 'الهاتف', 'status' => 'الحالة', 'driver' => 'السائق', 'plate' => 'السيارة', 'trailer_plate' => 'المقطورة', 'carrier' => 'شركة النقل', 'independent' => 'سائق مستقل',
        'planned_loading_on' => 'يوم التحميل', 'planned_kg' => 'الحمولة المخططة (طن)', 'driver_fee' => 'أجرة السائق', 'load' => 'النقلة المعلنة', 'order' => 'الطلبية', 'merchant' => 'التاجر',
        'time' => 'الوقت', 'note' => 'ملاحظة', 'reason' => 'السبب', 'new_status' => 'الحالة الجديدة', 'not_reported' => 'لم يُبلَّغ عنها', 'updated' => 'آخر خبر', 'none' => 'لم يُحدد بعد', 'heard' => 'وصلنا الخبر :time',
        'delivered_at' => 'سُلّمت', 'received_kg' => 'الوزن المستلم (طن)', 'loaded_kg' => 'الوزن المحمّل', 'shortage' => 'النقص', 'seals_intact' => 'السيلات', 'delivery_note' => 'ملاحظة التسليم', 'receipt' => 'وصل التسليم', 'confirmed' => 'أكّده', 'last_location' => 'آخر موقع',
    ],
    'delivery' => [
        'not_weighed' => 'لم يُوزن عند الزبون', 'shortage' => 'النقص :kg كغم (:percent%)', 'short_by' => ':kg كغم (:percent%)', 'more' => 'أكثر بـ :kg كغم', 'seals_intact' => 'السيلات سليمة', 'seals_broken' => 'السيلات غير سليمة', 'no_receipt' => 'بلا وصل تسليم',
        'waiting' => 'لم يتأكد بعد ما وصل إلى الزبون.', 'not_yet' => 'لم تصل السيارة بعد.', 'too_short' => 'أكثر من المسموح', 'no_location' => 'لم يصل موقع بعد',
    ],
    'tabs' => ['all' => 'الكل', 'live' => 'الجارية', 'late' => 'متأخرة', 'to_weigh' => 'قبان ينتظر التأكيد', 'to_confirm' => 'تسليم ينتظر التأكيد', 'pay_due' => 'أجور لم تُدفع', 'to_close' => 'جاهزة للإغلاق'],
    'notify' => ['delivered' => 'سُلّمت الشحنة :tracking', 'open' => 'تأكيد التسليم', 'late' => 'الشحنة :tracking متأخرة', 'open_trip' => 'فتح الشحنة'],
    'delay' => ['not_loading' => 'مضى موعد التحميل ولم تصل إلى الموقع', 'silent' => 'لا خبر عنها منذ مدة'],
    'map' => [
        'title' => 'خريطة الشاحنات', 'live' => 'الشاحنات في الطريق', 'none' => 'لا توجد شحنات جارية الآن', 'seen' => 'آخر موقع :ago', 'never' => 'لم يصل موقع بعد', 'show' => 'عرض على الخريطة', 'open' => 'فتح الشحنة', 'factory' => 'فتح المصنع',
        'hint' => 'موقع الهاتف عند آخر خطوة أو آخر مرة فُتح فيها التطبيق، وليس تتبعاً مباشراً.', 'late' => 'متأخرة', 'zoom_in' => 'تكبير', 'zoom_out' => 'تصغير',
    ],
    'filters' => ['live' => 'الجارية الآن', 'no_certificate' => 'بلا بوجر مؤكد'],
    'actions' => [
        'assign' => 'تعيين سائق', 'move' => 'تحديث الحالة', 'note' => 'إضافة ملاحظة', 'cancel' => 'إلغاء الشحنة', 'cancel_confirm' => 'إذا كانت من نقلة معلنة يُعرض المكان على من ينتظر.', 'close' => 'إغلاق', 'done' => 'تم الحفظ', 'map' => 'الموقع على الخريطة',
        'delivery_confirm' => 'تأكيد التسليم', 'delivery_change' => 'تصحيح التسليم', 'delivery_receipt' => 'إضافة صورة الوصل', 'delivery_done' => 'تأكد التسليم', 'delivery_hint' => 'من وصل التسليم أو ميزان الزبون. اتركه فارغاً إذا لم يُوزن.', 'open_receipt' => 'فتح الوصل',
    ],
];
