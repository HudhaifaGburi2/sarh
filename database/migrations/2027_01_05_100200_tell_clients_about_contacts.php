<?php

use App\Enums\BlockType;
use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** The list of contacts and the separate yes to offers (ADR 0025), under the page's own text. PLACEHOLDER: to be reviewed by the company's lawyer. */
    public function up(): void
    {
        $page = Page::query()->where('slug', 'privacy')->first();

        $page?->blocks()->create(['type' => BlockType::RichText, 'sort' => (int) $page->blocks()->max('sort') + 1, 'data' => ['body' => [
            'ar' => <<<'MD'
                ## جهات الاتصال والعروض

                نجمع طلبات عروض الأسعار لكل رقم واتساب في جهة اتصال واحدة: الاسم والشركة والبلد والرقم والبريد والمنتجات التي طُلبت. يطّلع عليها فريق المبيعات فقط.

                لا نرسل عروضاً جديدة إلا لمن وافق عليها في نموذج الطلب، وهي موافقة اختيارية ومنفصلة عن الطلب نفسه. لإيقافها أو لحذف بياناتك، أخبر فريق المبيعات على واتساب أو راسلنا عبر صفحة التواصل.
                MD,
            'en' => <<<'MD'
                ## Contacts and offers

                We keep the quotation requests of each WhatsApp number together as one contact: the name, company, country, number, email and the products asked for. Only the sales team sees them.

                We send new offers only to people who agreed to them in the request form. That choice is optional and separate from the request itself. To stop them, or to have your details deleted, tell our sales team on WhatsApp or write to us from the contact page.
                MD,
        ]]]);
    }
};
