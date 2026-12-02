<?php

namespace App\Filament\Admin\Resources\Sites\Tables;

use App\Filament\Admin\Resources\Sites\Actions\ChangeCheckIntervalBulkAction;
use App\Filament\Admin\Resources\Sites\CheckIntervals;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SitesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('url')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                IconColumn::make('is_active')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('update_interval')
                    ->label('Interval')
                    ->formatStateUsing(fn (?int $state): string => CheckIntervals::label($state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('configurations_count')
                    ->counts('configurations')
                    ->label('Checks')
                    ->badge(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('update_interval')
                    ->label('Interval')
                    ->options(CheckIntervals::options()),
            ])
            ->paginated([25, 50, 100, 250])
            ->defaultPaginationPageOption(50)
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ChangeCheckIntervalBulkAction::make(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
