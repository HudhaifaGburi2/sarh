<?php

namespace App\Filament\Resources\Organizations\RelationManagers;

use App\Filament\Support\PhoneInput;
use App\Models\Organization;
use App\Models\User;
use App\Partners\InvitePerson;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Who may open the company's account on the website. They sign in with their phone (ADR 0016) or with Google (ADR 0031). */
class PeopleRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('partners.people.title');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->recordTitleAttribute('name')->paginated(false)
            ->emptyStateHeading(__('partners.people.none'))->emptyStateDescription(__('partners.people.invite_text'))
            ->columns([
                TextColumn::make('name')->label(__('partners.people.name'))->weight('medium'),
                TextColumn::make('phone_e164')->label(__('partners.people.phone'))->state(fn (User $record): ?string => $record->contactPhone())->formatStateUsing(fn (string $state): string => Phone::international($state))
                    ->description(fn (User $record): ?string => $record->phone_e164 === null ? __('partners.people.unproven') : null)->extraAttributes(['dir' => 'ltr'])->copyable(),
                TextColumn::make('last_login_at')->label(__('partners.people.last_login'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz)->placeholder(__('partners.people.never')),
            ])
            ->headerActions([
                Action::make('invite')->label(__('partners.people.invite'))->icon(Heroicon::OutlinedUserPlus)
                    ->authorize(fn (): bool => $this->mayChange())
                    ->modalDescription(__('partners.people.invite_text'))->modalWidth('md')
                    ->schema([
                        TextInput::make('name')->label(__('partners.people.name'))->required()->maxLength(120),
                        PhoneInput::make('phone_e164')->label(__('partners.people.phone'))->required(),
                    ])
                    ->action(function (array $data, InvitePerson $invite): void {
                        try {
                            $person = $invite($this->company(), $data['phone_e164'], $data['name'], $this->staff());
                        } catch (ValidationException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            throw new Halt;
                        }
                        Notification::make()->title(__('partners.people.invited', ['name' => $person->name]))->success()->persistent()
                            ->actions([Action::make('send')->label(__('partners.people.send'))->button()->url(InvitePerson::message($this->company(), $person), shouldOpenInNewTab: true)])->send();
                    }),
            ])
            ->recordActions([
                Action::make('send')->label(__('partners.people.send'))->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                    ->url(fn (User $record): string => InvitePerson::message($this->company(), $record))->openUrlInNewTab(),
                Action::make('remove')->label(__('partners.people.remove'))->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->authorize(fn (): bool => $this->mayChange())
                    ->requiresConfirmation()->modalDescription(__('partners.people.remove_text'))
                    ->action(fn (User $record, InvitePerson $invite) => $invite->remove($this->company(), $record, $this->staff()))
                    ->successNotificationTitle(__('partners.people.removed'))->after(fn (Action $action) => $action->success()),
            ]);
    }

    private function company(): Organization
    {
        /** @var Organization */
        return $this->getOwnerRecord();
    }

    private function mayChange(): bool
    {
        return $this->staff()->can('update', $this->company());
    }

    private function staff(): User
    {
        /** @var User */
        return auth()->user();
    }
}
