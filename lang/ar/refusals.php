<?php

// Why something is not possible (App\Support\Refused): read by drivers in the app and on
// WhatsApp, and by staff. Say what to do next when there is something to do.
return [
    'full' => 'اكتمل العدد. يمكنك الدخول في قائمة الانتظار.',
    'closed' => 'هذه النقلة لم تعد مفتوحة.',
    'not_for_driver' => 'هذه النقلة لسواق محددين.',
    'not_approved' => 'ملفك لم يُعتمد بعد. نخبرك عند الموافقة.',
    'not_available' => 'فعّل «أنا متاح للنقل» أولاً.',
    'wrong_product' => ':product ليس ضمن المنتجات التي اخترتها. عدّلها من ملفي.',
    'wrong_country' => 'هذه الوجهة ليست ضمن الدول التي اخترتها. عدّلها من ملفي.',
    'no_truck' => 'لا توجد سيارة في ملفك. راسلنا على واتساب.',
    'expired_document' => 'انتهت :paper بتاريخ :date. جدّدها وأرسل صورتها لنا على واتساب.',
    'busy' => 'لديك نقلة لم تنتهِ بعد.',
    'truck_busy' => 'هذه السيارة على نقلة أخرى لم تنتهِ بعد.',
    'wrong_step' => 'هذه الخطوة غير ممكنة الآن. حالة النقلة: :status.',
    'too_late' => 'لا يمكن إلغاء النقلة بعد التحميل. راسلنا على واتساب.',
    'needs_certificate' => 'صوّر البوجر أولاً.',
    'certificate_done' => 'البوجر :number مؤكد لهذه النقلة.',
    'certificate_blocked' => 'لا يمكن تأكيد البوجر: :problem',
    'below_taken' => 'أُعطيت :count أماكن. لا يمكن أن يكون العدد أقل منها.',
    'has_trips' => 'لهذا السائق نقلات مسجّلة، فلا يمكن حذفه. أوقفه بدلاً من ذلك.',
    // The same, said to staff about a driver.
    'staff' => [
        'full' => 'اكتمل العدد. زد عدد السيارات أولاً.',
        'not_approved' => 'ملف السائق أو شركته غير معتمد.',
        'no_truck' => 'لا توجد سيارة في ملف السائق.',
        'expired_document' => 'انتهت :paper لهذا السائق بتاريخ :date.',
        'busy' => 'لدى السائق نقلة لم تنتهِ بعد.',
        'needs_certificate' => 'أدخل البوجر وأكّده أولاً.',
        'certificate_done' => 'البوجر :number مؤكد لهذه الشحنة وفيه قيم مختلفة. ألغِه أولاً إذا كان خطأ.',
        'too_late' => 'انتهت هذه النقلة، فلا يمكن إلغاؤها.',
    ],
    'key_used' => 'أُرسل هذا الطلب من قبل. حدّث الصفحة وأعد المحاولة.',
];
