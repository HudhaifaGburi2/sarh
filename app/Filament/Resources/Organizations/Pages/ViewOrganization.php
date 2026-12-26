<?php

namespace App\Filament\Resources\Organizations\Pages;

use App\Enums\OrganizationStatus;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Models\Organization;
use App\Models\User;
use App\Partners\ApproveCompany;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** A company, and who may open its account on the website. */
class ViewOrganization extends ViewRecord
{
    protected static string $resource = OrganizationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A company that registered itself (ADR 0031).
            Action::make('approve')->label(__('register.admin.approve'))->icon(Heroicon::OutlinedCheckBadge)
                ->visible(fn (Organization $record): bool => $record->status === OrganizationStatus::Pending)->authorize(fn (Organization $record): bool => auth()->user()?->can('update', $record) ?? false)
                ->requiresConfirmation()->modalDescription(fn (Organization $record): string => implode("\n\n", array_filter([
                    __('register.admin.approve_text', ['phone' => $record->contact_phone_e164 ? "\u{2066}".Phone::international($record->contact_phone_e164)."\u{2069}" : '—']),
                    $record->contact_unproven ? __('register.admin.unproven') : null,
                    ($twin = ApproveCompany::twin($record)) ? __('register.admin.twin', ['name' => $twin->name, 'id' => $twin->id]) : null,
                ])))
                ->action(function (Organization $record, ApproveCompany $approve): void {
                    /** @var User $staff */
                    $staff = auth()->user();
                    $approve($record, $staff);
                    $record->refresh();
                    Notification::make()->title(__('register.admin.approved', ['name' => $record->name]))->success()->persistent()
                        ->actions(($link = ApproveCompany::message($record)) ? [Action::make('send')->label(__('register.admin.send'))->button()->url($link, shouldOpenInNewTab: true)] : [])->send();
                }),
            EditAction::make(),
        ];
    }
}
