<?php

namespace App\Filament\Widgets;

use App\Providers\OperationsServiceProvider;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Spatie\Health\Enums\Status;
use Spatie\Health\ResultStores\ResultStore;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;

/**
 * Dashboard: the latest server health checks (OperationsServiceProvider), run every minute
 * by the scheduler. Owner and admin only (operations.manage).
 */
class ServerHealth extends TableWidget
{
    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return auth()->user()?->can('operations.manage') ?? false;
    }

    public function table(Table $table): Table
    {
        $results = app(ResultStore::class)->latestResults();
        $tz = config('sarh.display_timezone');

        return $table
            ->heading(__('admin.health.title'))
            ->extraAttributes(['id' => 'server-health'])
            ->description($results
                ? __('admin.health.checked_at', ['time' => Carbon::instance($results->finishedAt)->setTimezone($tz)->locale(app()->getLocale())->translatedFormat(__('admin.health.datetime'))])
                : __('admin.health.none'))
            ->emptyStateHeading(__('admin.health.empty'))
            ->records(fn (): array => $results?->storedCheckResults
                ->map(fn (StoredCheckResult $check): array => [
                    'key' => $check->name,
                    'check' => self::label($check->name),
                    'status' => $check->status,
                    'summary' => self::summary($check),
                ])
                // Problems first, then in the order of OperationsServiceProvider::checks().
                ->sortBy([
                    fn (array $a, array $b): int => self::rank($a['status']) <=> self::rank($b['status']),
                    fn (array $a, array $b): int => self::position($a['key']) <=> self::position($b['key']),
                ])
                ->values()
                ->all() ?? [])
            ->columns([
                TextColumn::make('check')->label(__('admin.health.check')),
                TextColumn::make('status')
                    ->label(__('admin.health.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.health.statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'ok' => 'success',
                        'warning' => 'warning',
                        'skipped' => 'gray',
                        default => 'danger',
                    }),
                TextColumn::make('summary')->label(__('admin.health.summary'))->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Action::make('horizon')
                    ->label(__('admin.health.horizon'))
                    ->link()
                    ->url(url(config('horizon.path')), shouldOpenInNewTab: true),
                Action::make('check')
                    ->label(__('admin.health.run'))
                    ->action(function (): void {
                        OperationsServiceProvider::registerChecks();
                        Artisan::call('health:check');
                        Notification::make()->title(__('admin.health.done'))->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    /**
     * A passing check needs no words beyond its status, except a measure such as the disk's
     * "38%". A problem shows the check's own message (English, from spatie/laravel-health).
     */
    public static function summary(StoredCheckResult $check): ?string
    {
        if ($check->status === Status::ok()->value) {
            return preg_match('/\d/', $check->shortSummary) === 1 ? $check->shortSummary : null;
        }

        return $check->notificationMessage ?: $check->shortSummary;
    }

    private static function rank(string $status): int
    {
        return ['failed' => 0, 'crashed' => 0, 'warning' => 1, 'skipped' => 2][$status] ?? 3;
    }

    private static function position(string $name): int
    {
        $order = ['UsedDiskSpace', 'Database', 'Redis', 'Cache', 'Horizon', 'Schedule', 'DebugMode', 'Environment', 'OptimizedApp'];
        $position = array_search(str_starts_with($name, 'Backups:') ? 'OptimizedApp' : $name, $order, true);

        return ($position === false ? count($order) : $position) + (str_starts_with($name, 'Backups:') ? 1 : 0);
    }

    /** "Backups:backups-s3" → "Backups (Contabo Object Storage)" */
    public static function label(string $name): string
    {
        if (str_starts_with($name, 'Backups:')) {
            return __('admin.health.checks.Backups', ['disk' => __('admin.backups.disks.'.substr($name, 8))]);
        }

        $key = "admin.health.checks.{$name}";

        return __($key) === $key ? $name : __($key);
    }
}
