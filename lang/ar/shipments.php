<?php

// Shipments (one truck, one load): labels and the admin.
return [
    'status' => [
        'planned' => 'مخطط لها', 'assigned' => 'بانتظار التحميل', 'at_loading' => 'في موقع التحميل', 'loaded' => 'حُمّلت', 'departed' => 'غادرت', 'at_border' => 'على الحدود',
        'customs_cleared' => 'أُنجز التخليص', 'in_transit' => 'عبرت الحدود', 'arrived' => 'وصلت', 'delivered' => 'سُلّمت', 'closed' => 'أُغلقت', 'cancelled' => 'ملغاة',
    ],
    'event' => ['created' => 'أُنشئت', 'status' => 'تغيّرت الحالة', 'note' => 'ملاحظة', 'paper' => 'وصلت صورة', 'certificate' => 'تأكد البوجر', 'certificate_void' => 'أُلغي البوجر'],
    'source' => ['app' => 'تطبيق السواق', 'admin' => 'لوحة الإدارة', 'company' => 'صفحة الشركة', 'whatsapp' => 'واتساب', 'excel' => 'ملف إكسل', 'api' => 'نظام شريك', 'system' => 'تلقائياً'],
    'resources' => ['one' => 'شحنة', 'many' => 'الشحنات'],
    'sections' => ['trip' => 'الشحنة', 'carrier' => 'السائق والسيارة', 'timeline' => 'ما حدث', 'status' => 'الحالة'],
    'fields' => [
        'tracking_no' => 'رقم التتبع', 'phone' => 'الهاتف', 'status' => 'الحالة', 'driver' => 'السائق', 'plate' => 'السيارة', 'trailer_plate' => 'المقطورة', 'carrier' => 'شركة النقل', 'independent' => 'سائق مستقل',
        'planned_loading_on' => 'يوم التحميل', 'planned_kg' => 'الحمولة المخططة (طن)', 'driver_fee' => 'أجرة السائق', 'load' => 'النقلة المعلنة', 'order' => 'الطلبية', 'merchant' => 'التاجر',
        'time' => 'الوقت', 'note' => 'ملاحظة', 'reason' => 'السبب', 'new_status' => 'الحالة الجديدة', 'not_reported' => 'لم يُبلَّغ عنها', 'updated' => 'آخر خبر', 'none' => 'لم يُحدد بعد', 'heard' => 'وصلنا الخبر :time',
    ],
    'filters' => ['live' => 'الجارية الآن', 'no_certificate' => 'بلا بوجر مؤكد'],
    'actions' => [
        'assign' => 'تعيين سائق', 'move' => 'تحديث الحالة', 'note' => 'إضافة ملاحظة', 'cancel' => 'إلغاء الشحنة', 'cancel_confirm' => 'إذا كانت من نقلة معلنة يُعرض المكان على من ينتظر.', 'close' => 'إغلاق', 'done' => 'تم الحفظ', 'map' => 'الموقع على الخريطة',
    ],
];
