<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Invoice;
use App\Models\Loueur;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class DebtorsWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $da = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' DA';

        return $table
            ->heading('Qui doit de l\'argent')
            ->query(Loueur::query()->owingCommission()
                ->withSum(['invoices as overdue_total' => fn ($q) => $q->forCommission()->open()->whereDate('due_date', '<', today())], 'total')
                ->withMin(['invoices as oldest_due' => fn ($q) => $q->forCommission()->open()], 'due_date'))
            ->paginated([10, 25])
            ->columns([
                Tables\Columns\TextColumn::make('company_name')->label('Loueur')->searchable()->weight('bold')
                    ->description(fn (Loueur $r) => $r->is_suspended ? 'Suspendu' : $r->phone),
                Tables\Columns\TextColumn::make('due')->label('Doit')->weight('bold')
                    ->state(fn (Loueur $r) => $da($r->getTotalUnpaidCommission()))
                    ->description(fn (Loueur $r) => $r->getTotalUnpaidCount() . ' prestation(s)'),
                Tables\Columns\TextColumn::make('overdue_total')->label('En retard')->color('danger')
                    ->placeholder('-')->formatStateUsing(fn ($state) => $da($state))
                    ->description(fn (Loueur $r) => $r->overdue_total
                        ? (int) \Carbon\Carbon::parse($r->oldest_due)->diffInDays(today()) . ' jour(s)' : null),
            ])
            ->actions([
                Tables\Actions\Action::make('whatsapp')->label('Relancer')
                    ->icon('heroicon-o-chat-bubble-left-right')->color('success')
                    ->visible(fn (Loueur $r) => $r->whatsappUrl('') !== null)
                    ->url(fn (Loueur $r) => $r->whatsappUrl($r->commissionReminderText()), shouldOpenInNewTab: true),
                Tables\Actions\Action::make('invoices')->label('Factures')->icon('heroicon-o-document-text')->color('gray')
                    ->visible(fn (Loueur $r) => Invoice::where('loueur_id', $r->id)->open()->exists())
                    ->url(fn (Loueur $r) => \App\Filament\Admin\Resources\InvoiceResource::getUrl('index', [
                        'tableFilters' => ['loueur_id' => ['value' => $r->id]],
                    ])),
            ])
            ->emptyStateHeading('Aucune commission à encaisser')
            ->emptyStateDescription('Une commission apparaît ici quand la location a été validée par le loueur et qu\'elle a eu lieu.');
    }
}
