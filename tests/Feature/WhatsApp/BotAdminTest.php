<?php

use App\Filament\Pages\ManageBotSettings;
use App\Filament\Pages\WhatsAppSimulator;
use App\Filament\Resources\WhatsAppChats\Pages\ListWhatsAppChats;
use App\Filament\Resources\WhatsAppChats\WhatsAppChatResource;
use App\Filament\Resources\WhatsAppChats\Widgets\WhatsAppMonth;
use App\Models\Driver;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Settings\BotSettings;
use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\Gateway;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function botAdmin(string $role = 'admin'): User
{
    $user = staff($role);
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    return $user;
}

beforeEach(function () {
    openWhatsAppBot();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function simulate(): void
{
    config(['sarh.whatsapp.gateway' => 'simulator', 'sarh.whatsapp.phone_number_id' => null, 'sarh.whatsapp.token' => null]);
    app()->forgetInstance(Gateway::class);
}

it('lists the chats, those who wait first when asked', function () {
    sendsPhoto();
    taps('human', '9647700000002');
    [$driver, $waits] = [WhatsAppConversation::query()->firstWhere('phone_e164', '+9647700000001'), WhatsAppConversation::query()->firstWhere('phone_e164', '+9647700000002')];

    $this->actingAs(botAdmin());
    expect(WhatsAppChatResource::getNavigationBadge())->toBe('1')->and(WhatsAppChatResource::shouldRegisterNavigation())->toBeTrue();
    Livewire::test(ListWhatsAppChats::class)->assertCanSeeTableRecords([$driver, $waits])
        ->assertTableActionVisible('file', $driver)->assertTableActionHidden('file', $waits)
        ->assertTableActionHasUrl('write', 'https://wa.me/9647700000002', $waits)
        ->filterTable('waiting')->assertCanSeeTableRecords([$waits])->assertCanNotSeeTableRecords([$driver])
        ->callTableAction('done', $waits);
    expect($waits->refresh()->needs_person_at)->toBeNull()->and(WhatsAppChatResource::getNavigationBadge())->toBeNull();
    Livewire::test(WhatsAppMonth::class)->assertSee(__('bot.admin.month_cost'));
});

it('is read-only for sales and closed to editors and drivers', function () {
    taps('human');
    $this->actingAs(botAdmin('sales'));
    $this->get(WhatsAppChatResource::getUrl())->assertOk();
    Livewire::test(ListWhatsAppChats::class)->assertTableActionHidden('done', WhatsAppConversation::query()->sole());

    simulate();
    $this->get(WhatsAppSimulator::getUrl())->assertForbidden();
    foreach ([botAdmin('editor'), Driver::factory()->create()->user] as $user) {
        $this->actingAs($user);
        expect(in_array($this->get(WhatsAppChatResource::getUrl())->status(), [403, 404], true))->toBeTrue()
            ->and(in_array($this->get(ManageBotSettings::getUrl())->status(), [403, 404], true))->toBeTrue();
    }
});

it('saves the number of the person who answers', function () {
    $this->actingAs(botAdmin('owner'));
    Livewire::test(ManageBotSettings::class)->fillForm(['support_phone_e164' => '0780 000 0009', 'support_hours' => 'كل يوم'])->call('save')->assertHasNoFormErrors();
    expect(app(BotSettings::class)->refresh())->support_phone_e164->toBe('+9647800000009')->support_hours->toBe('كل يوم');
    Livewire::test(ManageBotSettings::class)->fillForm(['support_phone_e164' => '12'])->call('save')->assertHasFormErrors(['support_phone_e164']);
});

it('tries the whole registration in the admin, without WhatsApp', function () {
    simulate();
    Storage::fake('local');
    $this->actingAs(botAdmin());
    $page = Livewire::test(WhatsAppSimulator::class)->assertSee(__('bot.admin.simulator_empty'))
        ->set('text', 'هلا')->call('write')->assertSet('text', '')->assertSeeHtml('/bot/logo.png')->call('choose', 'buy.driver', 'x')->assertSee('استمارة معلومات السائق')->assertSeeHtml('data-button="reg.blank"')
        ->set('photo', UploadedFile::fake()->image('form.jpg', 900, 1200))->assertHasNoErrors()->assertSee('سائق تجريبي أول المثال')
        ->call('choose', 'reg.right', 'x')->call('choose', 'reg.go:both', 'x')->assertSee('تم التسجيل')
        ->call('voice')->assertSee(__('bot.help.voice'))
        ->set('phone', '12')->call('voice')->assertHasErrors('phone');
    expect(Driver::query()->sole()->user->phone_e164)->toBe('+9647700000001')
        ->and(Storage::disk('local')->allFiles(Simulator::FOLDER))->toBe([]);
    Http::assertNothingSent();
});

it('has no simulator in production or with the real gateway', function () {
    $this->actingAs(botAdmin());
    $this->get(WhatsAppSimulator::getUrl())->assertForbidden();
    simulate();
    app()->detectEnvironment(fn () => 'production');
    expect(WhatsAppSimulator::canAccess())->toBeFalse()->and((new Simulator)->isReady())->toBeFalse();
    app()->detectEnvironment(fn () => 'testing');
});

it('refuses the bot\'s own number as the person who answers, and reads Arabic digits', function () {
    $this->actingAs(staff());
    Livewire::test(ManageBotSettings::class)->fillForm(['bot_phone_e164' => '07701234567', 'support_phone_e164' => '+964 770 123 4567'])->call('save')->assertHasFormErrors(['support_phone_e164']);
    Livewire::test(ManageBotSettings::class)->fillForm(['bot_phone_e164' => '07701234567', 'support_phone_e164' => '٠٧٧٠١٢٣٤٥٦٨'])->call('save')->assertHasNoFormErrors();
    expect(app(BotSettings::class)->refresh()->support_phone_e164)->toBe('+9647701234568');
});
