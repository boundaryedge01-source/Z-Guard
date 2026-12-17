<?php

namespace App\Filament\Resources\ApprovalFlows\Tables;

use App\Enums\RequestType;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ApprovalFlowsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['department', 'steps.position', 'steps.user']))
            ->columns([
                TextColumn::make('request_type')
                    ->label('Jenis pengajuan')
                    ->formatStateUsing(fn (RequestType $state): string => $state->label())
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('department.name')
                    ->label('Divisi')
                    ->placeholder('Semua divisi'),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(),
                TextColumn::make('chain')
                    ->label('Urutan approver')
                    ->state(fn (ApprovalFlow $record): string => $record->steps
                        ->map(fn (ApprovalFlowStep $step): string => $step->label().($step->conditionLabel() ? ' ['.$step->conditionLabel().']' : ''))
                        ->implode(' → '))
                    ->wrap(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultSort('request_type')
            ->filters([
                SelectFilter::make('request_type')
                    ->label('Jenis pengajuan')
                    ->options(RequestType::options()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
