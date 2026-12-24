<?php

namespace App\Filament\Pages;

use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Support\Phone;
use App\WhatsApp\Cloud\Simulator;
use App\WhatsApp\Inbox;
use App\WhatsApp\Template;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Transport › Try the bot: a chat like the driver's phone, through the same inbox, flows and
 * outbox as real WhatsApp. Exists only while SARH_WHATSAPP_GATEWAY=simulator, never in production.
 */
class WhatsAppSimulator extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?string $slug = 'try-the-bot';

    protected static ?int $navigationSort = 41;

    protected string $view = 'filament.pages.whatsapp-simulator';

    public string $phone = '+9647700000001';

    public string $text = '';

    public ?TemporaryUploadedFile $photo = null;

    public static function canAccess(): bool
    {
        return Simulator::isOn() && (bool) config('sarh.features.whatsapp_bot') && (auth()->user()?->can('logistics.manage') ?? false);
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('bot.admin.simulator');
    }

    public function getTitle(): string
    {
        return __('bot.admin.simulator');
    }

    public function write(): void
    {
        if (trim($this->text) !== '') {
            $this->deliver(['type' => 'text', 'text' => ['body' => mb_substr($this->text, 0, 1000)]]);
            $this->text = '';
        }
    }

    public function choose(string $id, string $title): void
    {
        $this->deliver(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $id, 'title' => $title]]]);
    }

    public function voice(): void
    {
        $this->deliver(['type' => 'audio', 'audio' => ['id' => 'none', 'mime_type' => 'audio/ogg']]);
    }

    public function updatedPhoto(): void
    {
        $this->validate(['photo' => ['required', 'image', 'max:15360']]);
        $name = Str::ulid().'.jpg';
        $this->photo?->storeAs(Simulator::FOLDER, $name, 'local');
        $this->photo = null;
        $this->deliver(['type' => 'image', 'image' => ['id' => $name, 'mime_type' => 'image/jpeg']]);
    }

    /** @return Collection<int, WhatsAppMessage> */
    public function messages(): Collection
    {
        $chat = WhatsAppConversation::query()->where('phone_e164', Phone::e164($this->phone))->first();

        return $chat ? $chat->messages()->latest('id')->limit(40)->get()->reverse()->values() : collect();
    }

    /** @return array<string, string> the buttons of a template: Meta holds their titles, the message only our ids */
    public function templateButtons(WhatsAppMessage $message): array
    {
        $template = Template::tryFrom((string) $message->template);
        $ids = array_column(array_column(array_filter($message->payload['template']['components'] ?? [], fn (array $part): bool => $part['type'] === 'button'), 'parameters'), 0);

        return $template ? array_combine(array_column($ids, 'payload'), array_values($template->buttons((string) data_get($message->payload, 'template.language.code', 'ar')))) : [];
    }

    /** @param array<string, mixed> $message */
    private function deliver(array $message): void
    {
        abort_unless(self::canAccess(), 403);
        $phone = Phone::e164($this->phone);

        if (! $phone) {
            $this->addError('phone', __('logistics.errors.phone'));

            return;
        }

        app(Inbox::class)->receive(['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => config('sarh.whatsapp.phone_number_id')],
            'messages' => [['id' => 'sim.'.Str::ulid(), 'from' => ltrim($phone, '+'), 'timestamp' => (string) now()->timestamp, ...$message]],
        ]]]]]]);
        $this->resetErrorBag();
    }
}
