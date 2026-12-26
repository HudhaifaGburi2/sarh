<?php

namespace App\Filament\Resources\QuoteRequests\Pages;

use App\Enums\QuoteStatus;
use App\Filament\Resources\QuoteRequests\QuoteRequestResource;
use App\Filament\Support\QuoteActions;
use App\Models\QuoteRequest;
use App\Support\Refused;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;

/**
 * The pipeline as columns: new, contacted, offer sent, won, lost. Drag a card to another
 * column, or pick its status from the card's menu (keyboard and touch). Won and lost show
 * the last 60 days; spam stays in the table.
 */
class QuoteBoard extends Page
{
    public const CLOSED_DAYS = 60;

    protected static string $resource = QuoteRequestResource::class;

    protected string $view = 'filament.quotes.board';

    public static function canAccess(array $parameters = []): bool
    {
        return QuoteRequestResource::canViewAny();
    }

    public function getTitle(): string
    {
        return __('quote.admin.board.title');
    }

    /** @return array<string, Collection<int, QuoteRequest>> status => requests, newest first */
    #[Computed]
    public function columns(): array
    {
        $quotes = QuoteRequest::query()
            ->with('assignee')
            ->where(fn (Builder $query) => $query
                ->whereIn('status', [QuoteStatus::New, QuoteStatus::Contacted, QuoteStatus::OfferSent])
                ->orWhere(fn (Builder $closed) => $closed
                    ->whereIn('status', [QuoteStatus::Won, QuoteStatus::Lost])
                    ->where('updated_at', '>=', now()->subDays(self::CLOSED_DAYS))))
            ->latest()
            ->limit(500)
            ->get();

        return collect(QuoteStatus::pipeline())
            ->mapWithKeys(fn (QuoteStatus $status): array => [$status->value => $quotes->where('status', $status)->values()->toBase()])
            ->all();
    }

    public function move(int $id, string $status): void
    {
        $quote = QuoteRequest::query()->findOrFail($id);
        Gate::authorize('update', $quote);
        $to = QuoteStatus::tryFrom($status);

        if (! $to || $quote->status === $to) {
            return;
        }

        try {
            QuoteActions::changeStatus($quote, $to);
        } catch (Refused $refused) {
            Notification::make()->title($refused->forStaff())->danger()->send();

            return;
        }
        unset($this->columns);

        Notification::make()
            ->title(__('quote.admin.board.moved', ['reference' => $quote->reference, 'status' => $to->getLabel()]))
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')
                ->label(__('quote.admin.actions.list'))
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->url(QuoteRequestResource::getUrl('index')),
        ];
    }
}
