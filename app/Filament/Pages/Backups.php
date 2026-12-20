<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use Spatie\Backup\BackupDestination\BackupDestination;

/**
 * Admin › Settings › Backups: where the nightly backups go and the newest one on each
 * (config/backup.php). "Back up now" asks the scheduler to run one within a minute: a
 * backup can take longer than a web request or a queued job may (routes/console.php).
 */
class Backups extends Page implements HasTable
{
    use InteractsWithTable;

    /** Cache key the scheduler polls every minute. */
    public const REQUEST_KEY = 'sarh:backup-requested';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 95;

    protected string $view = 'filament.pages.backups';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('operations.manage') ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('quote.settings.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.backups.title');
    }

    public function getTitle(): string
    {
        return __('admin.backups.title');
    }

    /**
     * The disks backups go to (BACKUP_DISKS, config/backup.php).
     *
     * @return list<string>
     */
    public static function disks(): array
    {
        return array_values(array_filter((array) config('backup.backup.destination.disks'), 'is_string'));
    }

    /** True when every backup stays on this server: not a backup yet. */
    public function onlyOnThisServer(): bool
    {
        return self::disks() === ['backups'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')
                ->label(__('admin.backups.run'))
                ->icon(Heroicon::OutlinedPlay)
                ->extraAttributes(['id' => 'backup-run'])
                ->requiresConfirmation()
                ->modalDescription(__('admin.backups.run_confirm'))
                ->action(function (): void {
                    Cache::put(self::REQUEST_KEY, auth()->id(), now()->addMinutes(10));
                    Notification::make()->title(__('admin.backups.requested'))->success()->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        $tz = config('sarh.display_timezone');

        return $table
            ->records(fn (): array => collect(self::disks())
                ->map(function (string $disk) use ($tz): array {
                    $destination = BackupDestination::create($disk, config('backup.backup.name'));
                    $reachable = $destination->isReachable();
                    $newest = $reachable ? $destination->newestBackup() : null;

                    return [
                        'key' => $disk,
                        'disk' => __("admin.backups.disks.{$disk}"),
                        'state' => $reachable ? 'ok' : 'unreachable',
                        'newest' => $newest
                            ? $newest->date()->setTimezone($tz)->locale(app()->getLocale())->translatedFormat(__('admin.health.datetime')).' ('.$newest->date()->locale(app()->getLocale())->diffForHumans().')'
                            : __('admin.backups.none'),
                        'count' => $reachable ? $destination->backups()->count() : null,
                        'used' => $reachable ? Number::fileSize($destination->usedStorage(), precision: 1) : null,
                        'error' => $reachable ? null : $destination->connectionError()?->getMessage(),
                    ];
                })
                ->all())
            ->columns([
                TextColumn::make('disk')->label(__('admin.backups.disk')),
                TextColumn::make('state')
                    ->label(__('admin.health.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("admin.backups.states.{$state}"))
                    ->color(fn (string $state): string => $state === 'ok' ? 'success' : 'danger')
                    ->tooltip(fn (array $record): ?string => $record['error']),
                TextColumn::make('newest')->label(__('admin.backups.newest')),
                TextColumn::make('count')->label(__('admin.backups.count'))->placeholder('—'),
                TextColumn::make('used')->label(__('admin.backups.used'))->placeholder('—'),
            ])
            ->paginated(false);
    }
}
