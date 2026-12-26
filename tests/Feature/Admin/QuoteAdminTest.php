<?php

use App\Enums\QuoteStatus;
use App\Filament\Pages\ManageSalesSettings;
use App\Filament\Resources\QuoteRequests\Pages\ListQuoteRequests;
use App\Filament\Resources\QuoteRequests\Pages\QuoteBoard;
use App\Filament\Resources\QuoteRequests\Pages\ViewQuoteRequest;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Filament\Resources\QuoteRequests\RelationManagers\NotesRelationManager;
use App\Filament\Widgets\LatestQuotes;
use App\Filament\Widgets\QuotePipelineChart;
use App\Filament\Widgets\QuotesByCountryChart;
use App\Filament\Widgets\QuotesByProductChart;
use App\Filament\Widgets\QuoteStats;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Quotes\QuoteMessage;
use App\Settings\SalesSettings;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** An admin with two-factor sign-in set up (required for owners and admins). */
function quoteAdmin(string $role = 'admin'): User
{
    $user = staff($role);
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    return $user;
}

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('opens the quote pages for sales and keeps editors out', function () {
    $quote = QuoteRequest::factory()->create();

    $this->actingAs(staff('sales'));
    foreach (['index', 'board'] as $page) {
        $this->get(QuoteRequestResource::getUrl($page))->assertOk();
    }
    $this->get(QuoteRequestResource::getUrl('view', ['record' => $quote]))->assertOk()->assertSee($quote->reference);

    $this->actingAs(staff('editor'));
    $this->get(QuoteRequestResource::getUrl('index'))->assertForbidden();
    $this->get(QuoteRequestResource::getUrl('view', ['record' => $quote]))->assertForbidden();
});

it('counts new requests in the navigation badge', function () {
    $this->actingAs(staff('sales'));
    QuoteRequest::factory()->count(3)->create();
    QuoteRequest::factory()->status(QuoteStatus::Contacted)->create();

    expect(QuoteRequestResource::getNavigationBadge())->toBe('3');
});

it('lists requests without spam until spam is asked for', function () {
    $this->actingAs(staff('sales'));
    $real = QuoteRequest::factory()->create();
    $spam = QuoteRequest::factory()->status(QuoteStatus::Spam)->create();

    Livewire::test(ListQuoteRequests::class)
        ->assertCanSeeTableRecords([$real])
        ->assertCanNotSeeTableRecords([$spam])
        ->filterTable('status', [QuoteStatus::Spam->value])
        ->assertCanSeeTableRecords([$spam])
        ->assertCanNotSeeTableRecords([$real]);
});

it('exports the listed requests to Excel', function () {
    $this->actingAs(staff('sales'));
    QuoteRequest::factory()->count(2)->create();

    Livewire::test(ListQuoteRequests::class)
        ->callAction('export')
        ->assertFileDownloaded();
});

it('changes the status with a note and keeps the history', function () {
    $sales = staff('sales');
    $this->actingAs($sales);
    $quote = QuoteRequest::factory()->create();

    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->getRouteKey()])
        ->callAction('status', ['status' => QuoteStatus::OfferSent->value, 'note' => 'أرسلنا العرض بالبريد'])
        ->assertHasNoActionErrors()
        ->callAction('assign', ['assigned_to' => $sales->id]);

    $quote->refresh();
    expect($quote->status)->toBe(QuoteStatus::OfferSent)
        ->and($quote->assigned_to)->toBe($sales->id)
        ->and($quote->notes()->sole()->body)->toBe('أرسلنا العرض بالبريد')
        ->and($quote->activitiesAsSubject()->count())->toBe(3);

    $this->get(QuoteRequestResource::getUrl('view', ['record' => $quote]))
        ->assertSee('data-quote-timeline', false)
        ->assertSee('أرسلنا العرض بالبريد');
});

it('replies on WhatsApp in the customer language', function () {
    $this->actingAs(staff('sales'));
    $quote = QuoteRequest::factory()->create(['locale' => 'en', 'phone_e164' => '+962791234567']);

    Livewire::test(ViewQuoteRequest::class, ['record' => $quote->getRouteKey()])
        ->assertActionHasUrl('reply', 'https://wa.me/962791234567?text='.rawurlencode(QuoteMessage::reply($quote)));
});

it('keeps a request that became an order', function () {
    $this->actingAs(staff('owner'));
    $quote = QuoteRequest::factory()->create();
    $view = fn () => Livewire::test(ViewQuoteRequest::class, ['record' => $quote->id]);

    $view()->assertActionEnabled('delete');
    Order::factory()->create(['quote_request_id' => $quote->id]);
    $view()->assertActionDisabled('delete');
});

it('adds team notes', function () {
    $sales = staff('sales');
    $this->actingAs($sales);
    $quote = QuoteRequest::factory()->create();

    Livewire::test(NotesRelationManager::class, ['ownerRecord' => $quote, 'pageClass' => ViewQuoteRequest::class])
        ->callTableAction('create', data: ['body' => 'اتصلنا بالعميل'])
        ->assertHasNoTableActionErrors();

    expect($quote->notes()->sole())->body->toBe('اتصلنا بالعميل')->user_id->toBe($sales->id);
});

it('moves requests across the board', function () {
    $this->actingAs(staff('sales'));
    $quote = QuoteRequest::factory()->create();
    $old = QuoteRequest::factory()->status(QuoteStatus::Won)->create(['updated_at' => now()->subDays(90)]);

    Livewire::test(QuoteBoard::class)
        ->assertSee($quote->reference)
        ->assertDontSee($old->reference)
        ->call('move', $quote->id, QuoteStatus::Contacted->value)
        ->assertNotified();

    expect($quote->refresh()->status)->toBe(QuoteStatus::Contacted);
});

it('says in Arabic that there are no requests yet', function () {
    app()->setLocale('ar');
    $this->actingAs(staff('sales'));

    Livewire::test(LatestQuotes::class)->assertSee('لا طلبات هنا.')->assertDontSee('quote requests');
});

it('shows the quote widgets on the dashboard to sales only', function () {
    QuoteRequest::factory()->count(3)->create();

    $this->actingAs(staff('sales'));
    foreach ([QuoteStats::class, LatestQuotes::class, QuotePipelineChart::class, QuotesByProductChart::class, QuotesByCountryChart::class] as $widget) {
        expect($widget::canView())->toBeTrue();
        Livewire::test($widget)->assertOk();
    }

    $this->actingAs(staff('editor'));
    expect(QuoteStats::canView())->toBeFalse();
});

it('saves the sales settings and checks the WhatsApp number', function () {
    $this->actingAs(quoteAdmin());

    Livewire::test(ManageSalesSettings::class)
        ->fillForm(['whatsapp_number_e164' => '0770 123'])
        ->call('save')
        ->assertHasFormErrors(['whatsapp_number_e164']);

    Livewire::test(ManageSalesSettings::class)
        ->assertSee('data-message-preview', false)
        ->fillForm(['whatsapp_number_e164' => '+964 770 123 4567', 'sales_email' => 'sales@example.test'])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(SalesSettings::class)->refresh();
    expect($settings->whatsapp_number_e164)->toBe('+9647701234567')
        ->and($settings->sales_email)->toBe('sales@example.test');

    // As a phone in Iraq types it: Arabic digits, no country code.
    Livewire::test(ManageSalesSettings::class)->fillForm(['whatsapp_number_e164' => '٠٧٧٠١٢٣٤٥٦٨'])->call('save')->assertHasNoFormErrors();
    expect(app(SalesSettings::class)->refresh()->whatsapp_number_e164)->toBe('+9647701234568');
});

it('takes the serials of the register, however they are typed', function () {
    $this->actingAs(quoteAdmin());
    expect(app(SalesSettings::class)->serials_used)->toBe(['JOR' => 4, 'THA' => 2]);
    Livewire::test(ManageSalesSettings::class)->set('data.whatsapp_number_e164', '+9647701234567')->set('data.serials_used', [['key' => 'jor', 'value' => '٦'], ['key' => 'IND', 'value' => '1']])
        ->call('save')->assertHasNoFormErrors();
    expect(app(SalesSettings::class)->refresh()->serials_used)->toBe(['JOR' => 6, 'IND' => 1]);

    foreach ([['key' => 'KSA', 'value' => '1'], ['key' => 'SAU', 'value' => 'three'], ['key' => 'SAU', 'value' => '']] as $wrong) {
        Livewire::test(ManageSalesSettings::class)->set('data.serials_used', [$wrong])->call('save')->assertHasFormErrors(['serials_used']);
    }
});

it('keeps the sales settings to owners and admins', function () {
    $this->actingAs(staff('sales'));
    $this->get(ManageSalesSettings::getUrl())->assertForbidden();

    $this->actingAs(quoteAdmin('owner'));
    $this->get(ManageSalesSettings::getUrl())->assertOk()->assertSee('{reference}');
});

it('finds a request by the customer\'s phone as people write it', function () {
    $this->actingAs(staff('sales'));
    $quote = QuoteRequest::factory()->create(['phone_e164' => '+9647701234567', 'company' => 'شركة أولى']);
    $other = QuoteRequest::factory()->create(['company' => 'شركة ثانية']);

    foreach (['0770 123 4567', '٠٧٧٠١٢٣٤٥٦٧', 'أولى'] as $typed) {
        Livewire::test(ListQuoteRequests::class)->searchTable($typed)->assertCanSeeTableRecords([$quote])->assertCanNotSeeTableRecords([$other]);
    }
});

it('has an Arabic heading over every column of the notes', function () {
    app()->setLocale('ar');
    $this->actingAs(staff('sales'));
    Livewire::test(NotesRelationManager::class, ['ownerRecord' => QuoteRequest::factory()->create(), 'pageClass' => ViewQuoteRequest::class])
        ->assertSee(__('quote.admin.fields.written_at'))->assertDontSee('Created at');
});
