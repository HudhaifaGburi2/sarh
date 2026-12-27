<?php

/* "Where is my shipment?" for merchants in the chat, the news of their trucks, and who may see what. */

use App\Enums\DriverStatus;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\ShipmentPaperKind;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentMoved;
use App\Listeners\TellMerchantOfTrucks;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\Shipment;
use App\Models\ShipmentPaper;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Settings\SalesSettings;
use App\Shipments\MoveShipment;
use App\Shipments\Papers\SendPaper;
use App\Support\Origin;
use App\WhatsApp\ReceiptLink;
use App\WhatsApp\Template;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

const BUYER = '962790000001';

beforeEach(function () {
    $this->travelTo('2027-03-10 09:00:00');
    openWhatsAppBot();
    Storage::fake(ShipmentPaper::DISK);
});

/** A company, and a person of it who has a chat with the bot. */
function buyer(string $phone = BUYER, bool $open = true): Organization
{
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Approved]);
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+'.$phone, 'locale' => 'ar']);
    $person->forceFill(['phone_verified_at' => now()])->save();
    $company->users()->attach($person);
    WhatsAppConversation::query()->create(['phone_e164' => '+'.$phone, 'user_id' => $person->id, 'last_inbound_at' => $open ? now()->subHour() : now()->subDays(3)]);

    return $company;
}

function boughtTruck(Organization $company, ShipmentStatus $status = ShipmentStatus::Assigned): Shipment
{
    $order = Order::factory()->create(['merchant_id' => $company->id]);

    return Shipment::factory()->driven($status)->create(['order_id' => $order->id, 'product_id' => $order->product_id, 'destination_site_id' => $order->destination_site_id, 'driver_fee' => 1250]);
}

function moves(Shipment $trip, ShipmentStatus $to): void
{
    app(MoveShipment::class)($trip->refresh(), $to, Origin::staff(User::factory()->create()));
}

function hasReceipt(Shipment $trip, string $file = 'receipt.jpg'): ShipmentPaper
{
    return app(SendPaper::class)($trip, ShipmentPaperKind::Receipt, UploadedFile::fake()->image($file, 900, 1200), Origin::staff(User::factory()->create()));
}

// Where is my shipment? -----------------------------------------------------------

it('shows a merchant their orders and each truck, without the driver, the supplier or the pay', function () {
    $company = buyer();
    $trip = boughtTruck($company, ShipmentStatus::AtLoading);
    giveCertificate($trip, ['number' => 'B-77']);
    botSaid();

    writes('شحنتي وين؟', BUYER);
    $orders = botAnswer();
    expect($orders['text'])->toContain($trip->order->reference)->toContain('500 طن')
        ->and($orders['buttons'])->toBe(["buy.truck:{$trip->tracking_no}", 'buy.requests', 'buy.quote', 'human']);

    taps("buy.truck:{$trip->tracking_no}", BUYER);
    $card = botAnswer();
    expect($card['text'])->toContain($trip->tracking_no)->toContain(ShipmentStatus::Loaded->label('ar'))->toContain('B-77')->toContain((string) $trip->plate)
        ->toContain("/ar/account/{$company->code}/trucks/{$trip->tracking_no}")
        ->not->toContain($trip->driver->full_name)->not->toContain($trip->loadingSite->name)->not->toContain('1,250')
        ->and($card['buttons'])->toBe(['buy.orders', 'human']);

    // The number alone is enough.
    writes(strtolower($trip->tracking_no), BUYER);
    expect(botAnswer()['text'])->toBe($card['text']);
});

it('greets a merchant with their orders, not with the drivers\' form', function () {
    boughtTruck(buyer());
    writes('السلام عليكم', BUYER);
    expect(botAnswer()['text'])->not->toContain(__('bot.welcome'))->toContain(__('bot.buyer.which'));
    expect(Driver::query()->whereRelation('user', 'phone_e164', '+'.BUYER)->exists())->toBeFalse();
});

it('still knows a merchant who only looked at the driver app', function () {
    boughtTruck(buyer());
    $person = User::query()->where('phone_e164', '+'.BUYER)->sole();
    $this->actingAs($person)->getJson('/api/v1/me')->assertSuccessful();

    writes('السلام عليكم', BUYER);
    expect(botAnswer()['text'])->toContain(__('bot.buyer.which', locale: 'ar'));

    // With something in the file they are a driver who registers.
    $person->driver->update(['full_name' => 'سائق وتاجر']);
    writes('السلام عليكم', BUYER);
    expect(botAnswer()['text'])->not->toContain(__('bot.buyer.which', locale: 'ar'));
});

it('never shows another company\'s truck', function () {
    boughtTruck(buyer());
    $other = boughtTruck(Organization::factory()->create(['type' => OrganizationType::Merchant]), ShipmentStatus::Arrived);
    hasReceipt($other);

    foreach (['truck', 'receipt'] as $button) {
        taps("buy.{$button}:{$other->tracking_no}", BUYER);
        expect(botAnswer())->text->toStartWith(__('bot.buyer.unknown'))->not->toContain($other->tracking_no);
    }
});

it('forgets a person who was taken off the company, and a suspended company', function (Closure $out) {
    $company = buyer();
    $trip = boughtTruck($company);
    $out($company);
    taps("buy.truck:{$trip->tracking_no}", BUYER);
    expect(botAnswer()['text'])->toBe(__('bot.welcome'));
    moves($trip, ShipmentStatus::AtLoading);
    giveCertificate($trip->refresh());
    expect(botSaid())->toBe([]);
})->with([
    'removed' => [fn (Organization $company) => $company->users()->detach()],
    'suspended' => [fn (Organization $company) => $company->update(['status' => OrganizationStatus::Suspended])],
]);

it('leads from the requests back to the shipments', function () {
    boughtTruck(buyer());
    taps('buy.requests', BUYER);
    expect(botAnswer()['buttons'])->toBe(['buy.orders', 'buy.quote', 'human']);
    taps('buy.orders', BUYER);
    expect(botAnswer()['text'])->toContain(__('bot.buyer.which'));
});

// Who is a merchant ---------------------------------------------------------------

it('knows a merchant by the request sent from the same phone', function () {
    $request = QuoteRequest::factory()->create(['phone_e164' => '+'.BUYER, 'company' => 'شركة تجريبية']);
    writes('مرحبا', BUYER);
    expect(botAnswer())->text->toContain($request->reference)->toContain(__('account.status.new'))->buttons->toBe(['buy.quote', 'human', 'lang.list']);
    expect($request->refresh()->organization->name)->toBe('شركة تجريبية')->and(User::query()->where('phone_e164', '+'.BUYER)->sole()->phone_verified_at)->not->toBeNull();
});

it('knows a person staff invited, at their first message', function () {
    $company = Organization::factory()->create(['type' => OrganizationType::Merchant, 'status' => OrganizationStatus::Approved]);
    $person = User::factory()->create(['email' => null, 'password' => null, 'phone_e164' => '+'.BUYER, 'phone_verified_at' => null, 'locale' => 'en']);
    $company->users()->attach($person);
    boughtTruck($company);
    writes('hello', BUYER);
    expect(botAnswer()['text'])->toContain(__('bot.buyer.which', [], 'en'));
});

it('lets someone who once asked for a price register as a driver', function () {
    QuoteRequest::factory()->create(['phone_e164' => '+'.BUYER]);
    writes('مرحبا', BUYER);
    botSaid();
    taps('buy.driver', BUYER);
    expect(botAnswer()['text'])->toBe(__('bot.form'));
    sendsPhoto(BUYER);
    expect(botAnswer()['text'])->toStartWith(__('bot.check'));
});

it('asks someone who is both what they need, and never in the middle of a trip', function () {
    $company = buyer();
    $driver = Driver::factory()->complete(DriverStatus::Approved)->create(['user_id' => $company->users()->sole()->id]);
    writes('مرحبا', BUYER);
    expect(botAnswer())->text->toBe(__('bot.buyer.both'))->buttons->toBe(['buy.driver', 'buy.orders', 'human']);

    $trip = Shipment::factory()->driven(ShipmentStatus::AtLoading, $driver)->create();
    writes('مرحبا', BUYER);
    expect(botAnswer()['text'])->toContain($trip->tracking_no);
    sendsPhoto(BUYER);
    expect($trip->papers()->sole()->kind)->toBe(ShipmentPaperKind::Certificate);
    botSaid();

    boughtTruck($company);
    writes('شحنتي', BUYER);
    expect(botAnswer()['text'])->toContain(__('bot.buyer.which'));
});

it('sends a merchant who wants a person to sales', function () {
    app(SalesSettings::class)->fill(['whatsapp_number_e164' => '+9647800000033'])->save();
    botSettings(['support_phone_e164' => '+9647800000044']);
    boughtTruck(buyer());

    foreach ([fn () => taps('human', BUYER), fn () => sendsPhoto(BUYER)] as $ask) {
        $ask();
        expect(botAnswer()['raw']['interactive']['action']['parameters']['url'])->toContain('9647800000033');
    }
    expect(Driver::query()->whereRelation('user', 'phone_e164', '+'.BUYER)->exists())->toBeFalse();
});

// Documents -----------------------------------------------------------------------

it('sends the photo of the receipt, from an address that works for an hour', function (string $file) {
    $company = buyer();
    $trip = boughtTruck($company, ShipmentStatus::Arrived);
    $paper = hasReceipt($trip, $file);
    botSaid();
    taps("buy.receipt:{$trip->tracking_no}", BUYER);
    $said = botAnswer();
    $url = $said['raw']['interactive']['header']['image']['link'];
    expect($said['text'])->toContain($trip->tracking_no);

    $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
    // Meta does not know the staging password; the signature is enough.
    config(['sarh.staging_password' => 'horizon-2026']);
    expect($this->get($path)->assertOk()->headers->get('Content-Type'))->toBeIn(['image/jpeg', 'image/png']);
    $this->get(parse_url($url, PHP_URL_PATH))->assertForbidden();
    // Meta has no password for the staging site.
    config(['sarh.staging_password' => 'secret']);
    $this->get($path)->assertOk();
    $another = hasReceipt(boughtTruck($company, ShipmentStatus::Arrived));
    $this->get(str_replace("receipts/{$paper->id}?", "receipts/{$another->id}?", $path))->assertForbidden();
    $this->travel(61)->minutes();
    $this->get($path)->assertForbidden();
})->with(['receipt.jpg', 'receipt.png', 'receipt.webp']);

it('never gives the photo of the certificate, which names our supplier', function () {
    $trip = boughtTruck(buyer(), ShipmentStatus::AtLoading);
    $paper = app(SendPaper::class)($trip, ShipmentPaperKind::Certificate, UploadedFile::fake()->image('bojer.jpg', 900, 1200), Origin::staff(User::factory()->create()));
    $this->get(URL::temporarySignedRoute('whatsapp.receipt', now()->addHour(), ['paper' => $paper->id], false))->assertNotFound();
    expect(ReceiptLink::to($paper))->toContain('signature=');
});

// News ----------------------------------------------------------------------------

it('tells the merchant when a truck left, arrived and is delivered, each once', function () {
    $company = buyer();
    $trip = boughtTruck($company);
    moves($trip, ShipmentStatus::AtLoading);
    expect(botSaid())->toBe([]);

    giveCertificate($trip->refresh());
    expect(botAnswer()['text'])->toStartWith(__('bot.buyer.told.merchant_truck_left'));
    moves($trip, ShipmentStatus::AtBorder);
    moves($trip, ShipmentStatus::InTransit);
    expect(botSaid())->toBe([]);

    moves($trip, ShipmentStatus::Arrived);
    expect(botAnswer()['text'])->toStartWith(__('bot.buyer.told.merchant_truck_arrived'))->toContain(__('bot.buyer.confirm'));
    hasReceipt($trip->refresh());
    expect(botAnswer())->text->toStartWith(__('bot.buyer.told.merchant_truck_delivered'))->buttons->toBe(["buy.receipt:{$trip->tracking_no}", 'buy.orders', 'human']);
});

it('uses the paid message when the chat is closed', function () {
    $trip = boughtTruck(buyer(open: false), ShipmentStatus::InTransit);
    moves($trip, ShipmentStatus::Arrived);
    expect(botAnswer()['raw']['template'])->name->toBe(Template::TruckArrived->value)
        ->components->{0}->parameters->{0}->text->toBe($trip->tracking_no);
});

it('says nothing to someone who never wrote, stopped the news, or when staff switched it off', function () {
    $company = buyer();
    $trip = boughtTruck($company, ShipmentStatus::InTransit);
    taps('buy.quiet', BUYER);
    expect(botAnswer()['buttons'])->toBe(['buy.news', 'buy.orders']);
    moves($trip, ShipmentStatus::Arrived);
    expect(botSaid())->toBe([]);

    taps('buy.news', BUYER);
    botSaid();
    botSettings(['merchant_news' => false]);
    moves($trip, ShipmentStatus::Delivered);
    expect(botSaid())->toBe([]);

    botSettings(['merchant_news' => true]);
    WhatsAppConversation::query()->delete();
    moves(boughtTruck($company, ShipmentStatus::InTransit), ShipmentStatus::Arrived);
    expect(botSaid())->toBe([]);
});

it('waits until the morning', function () {
    $this->travelTo('2027-03-10 22:00:00');
    $trip = boughtTruck(buyer(), ShipmentStatus::InTransit);
    moves($trip, ShipmentStatus::Arrived);
    $event = new ShipmentMoved($trip, $trip->events()->latest('id')->first());
    expect(app(TellMerchantOfTrucks::class)->withDelay($event))->toBeGreaterThan(3600);
    $this->travelTo('2027-03-11 09:00:00');
    expect(app(TellMerchantOfTrucks::class)->withDelay($event))->toBe(0);
});

// What a trial of the merchants' conversations showed ---------------------------------

it('does not take a merchant\'s bare number for a load', function () {
    boughtTruck(buyer());
    writes('500', BUYER);
    expect(botAnswer()['text'])->not->toContain(__('bot.loads.register_first'))->toContain(__('bot.buyer.which'));
});

it('goes back to the orders after "I am a driver" was a wrong tap', function () {
    boughtTruck(buyer());
    taps('buy.driver', BUYER);
    expect(botAnswer()['text'])->toBe(__('bot.form'));
    writes('شحناتي', BUYER);
    writes('هلا', BUYER);
    expect(collect(botSaid())->last()['text'])->toContain(__('bot.buyer.which'));
});

it('finds a truck however its number is typed', function (Closure $typed) {
    $trip = boughtTruck(buyer());
    writes($typed($trip->tracking_no), BUYER);
    expect(botAnswer()['text'])->toContain($trip->tracking_no)->not->toContain(__('bot.buyer.unknown'));
})->with([
    'spaces' => [fn (string $number): string => 'وين '.str_replace('-', ' ', $number).'؟'],
    'no dashes' => [fn (string $number): string => str_replace('-', '', $number)],
    'long dashes' => [fn (string $number): string => str_replace('-', '–', $number)],
    'Arabic digits' => [fn (string $number): string => strtr($number, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩'])],
]);

it('says where the rest is when a list has no room for every truck', function () {
    $company = buyer();
    foreach (range(1, 8) as $i) {
        boughtTruck($company);
    }
    writes('شحناتي', BUYER);
    expect($said = botAnswer())->text->toContain('/ar/account')->and($said['buttons'])->toHaveCount(10);
});

it('shows a cargo company the way to its account, not the drivers\' form', function () {
    $company = buyer();
    $company->update(['type' => OrganizationType::Carrier]);
    writes('السلام عليكم', BUYER);
    expect(botAnswer())->text->toContain($company->name)
        ->raw->interactive->action->parameters->url->toEndWith('/ar/account');
});

it('speaks the language of the quotation request from the first answer', function () {
    QuoteRequest::factory()->create(['phone_e164' => '+'.BUYER, 'locale' => 'en', 'company' => 'Test Trading']);
    writes('hello', BUYER);
    expect(botAnswer()['text'])->toStartWith(__('bot.buyer.requests', [], 'en'));
});

it('gives WhatsApp a receipt of a size it takes', function () {
    $paper = hasReceipt(boughtTruck(buyer(), ShipmentStatus::Arrived));
    Storage::disk($paper->photo()->disk)->put($paper->photo()->getPathRelativeToRoot(), UploadedFile::fake()->image('big.png', 4096, 3000)->getContent());
    $url = ReceiptLink::to($paper);
    $answer = $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    [$width, $height] = getimagesizefromstring($answer->getContent());
    expect(max($width, $height))->toBe(2000)->and(strlen($answer->getContent()))->toBeLessThan(5 * 1024 * 1024);
});
