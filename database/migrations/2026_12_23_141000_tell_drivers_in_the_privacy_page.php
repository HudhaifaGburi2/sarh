<?php

use App\Enums\BlockType;
use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * What we keep about drivers and merchants (ADR 0009, 0010, 0011), added under the page's own
     * text, which stays as staff wrote it. PLACEHOLDER: to be reviewed by the company's lawyer.
     */
    public function up(): void
    {
        $page = Page::query()->where('slug', 'privacy')->first();

        $page?->blocks()->create(['type' => BlockType::RichText, 'sort' => (int) $page->blocks()->max('sort') + 1, 'data' => ['body' => [
            'ar' => <<<'MD'
                ## السواق وحسابات التجار

                عند تسجيل السائق، في التطبيق أو عبر واتساب، نحفظ رقم هاتفه وما في استمارة المعلومات وصور المستمسكات التي يرسلها ومعلومات سيارته. نستخدمها لتنظيم النقلات والتخليص الكمركي فقط. أرقام الهويات وأسماء العائلة والعناوين محفوظة مشفّرة، والصور في مكان غير عام، ويطّلع عليها الموظفون المخوّلون فقط.

                تقرأ خدمة ذكاء اصطناعي خارج العراق صورة الاستمارة وصورة الإجازة لنقل ما فيهما، بعد موافقة السائق. لا نرسل إليها الصور الأخرى.

                تمر رسائل واتساب ورموز الدخول عبر شركة Meta. نحذف نصوص محادثات السواق مع نظامنا بعد 90 يوماً. ويحفظ حساب التاجر رقم هاتفه وطلباته.

                لحذف حسابك ومعلوماتك، راسلنا عبر صفحة التواصل أو اطلب ذلك من موظفنا على واتساب.
                MD,
            'en' => <<<'MD'
                ## Drivers and merchant accounts

                When a driver registers, in the app or on WhatsApp, we keep their phone number, what is on the information form, the photos of papers they send and the details of their truck. We use them only to organise loads and customs clearance. ID numbers, family names and addresses are encrypted, the photos are not public, and only authorised staff see them.

                An artificial intelligence service outside Iraq reads the photo of the form and of the driving licence to copy what they say, after the driver agrees. We do not send it the other photos.

                WhatsApp messages and sign-in codes pass through Meta. We delete the texts of drivers' chats with our system after 90 days. A merchant's account keeps their phone number and their requests.

                To delete your account and your information, write to us from the contact page or ask our staff on WhatsApp.
                MD,
        ]]]);
    }
};
