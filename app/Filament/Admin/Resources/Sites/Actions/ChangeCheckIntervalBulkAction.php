<?php

namespace App\Filament\Admin\Resources\Sites\Actions;

use App\Domain\Monitoring\Contracts\CachePortInterface;
use App\Filament\Admin\Resources\Sites\CheckIntervals;
use App\Models\Site;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;

class ChangeCheckIntervalBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('changeCheckInterval')
            ->label('Change check interval')
            ->icon('heroicon-o-clock')
            ->modalHeading('Change check interval for selected sites')
            ->modalSubmitActionLabel('Apply')
            ->schema([
                Select::make('update_interval')
                    ->label('Check interval')
                    ->options(CheckIntervals::options())
                    ->required(),
            ])
            ->action(function (Collection $records, array $data): void {
                $interval = (int) $data['update_interval'];

                $updated = Site::query()
                    ->whereKey($records->modelKeys())
                    ->update(['update_interval' => $interval]);

                $cache = app(CachePortInterface::class);

                $records->pluck('user_id')
                    ->filter()
                    ->unique()
                    ->each(fn (int $userId) => $cache->clearUserSitesCache($userId));

                Notification::make()
                    ->title('Check interval set to '.CheckIntervals::label($interval)." for {$updated} site(s)")
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
