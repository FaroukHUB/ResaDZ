<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Booking;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RentalsToCheckWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Locations à vérifier')
            ->description('Ces locations sont passées, mais rien ne prouve encore qu\'elles ont eu lieu. Aucune n\'est facturée.')
            ->query(Booking::query()->commissionToCheck()->with(['loueur', 'vehicle']))
            ->defaultSort('end_date', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('reference')->label('Location')->searchable()->weight('bold')->wrap()
                    ->formatStateUsing(fn (Booking $r) => $r->vehicle?->full_name ?? $r->reference)
                    ->description(fn (Booking $r) => "{$r->reference}, {$r->start_date->format('d/m')} au {$r->end_date->format('d/m/Y')}"),
                Tables\Columns\TextColumn::make('loueur.company_name')->label('Loueur')->searchable()->wrap()
                    ->description(fn (Booking $r) => $r->loueur?->phone),
                Tables\Columns\TextColumn::make('client_name')->label('Client')->searchable()->wrap()
                    ->description(fn (Booking $r) => $r->client_phone),
                Tables\Columns\TextColumn::make('commission_amount_dzd')->label('Commission')->sortable()
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', ' ') . ' DA')
                    ->description(fn (Booking $r) => self::reason($r))->wrap(),
            ])
            ->actions([
                Tables\Actions\Action::make('yes')->label('A eu lieu')->icon('heroicon-o-check')->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('La location a eu lieu')
                    ->modalDescription('La commission sera due et ajoutée à la prochaine facture du loueur.')
                    ->form(fn (Booking $r) => $r->confirmed_by_loueur_at ? [] : [
                        Checkbox::make('accepted')->label('J\'ai vérifié que le loueur avait accepté cette réservation')->accepted(),
                    ])
                    ->action(function (Booking $r) {
                        $r->adminVerify(true);
                        Notification::make()->success()->title('Commission ajoutée au dû')->send();
                    }),
                Tables\Actions\Action::make('no')->label('Pas eu lieu')->icon('heroicon-o-x-mark')->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Aucune commission ne sera demandée.')
                    ->action(function (Booking $r) {
                        $r->adminVerify(false);
                        Notification::make()->success()->title('Location écartée')->send();
                    }),
            ])
            ->emptyStateHeading('Rien à vérifier');
    }

    public static function reason(Booking $r): string
    {
        $client = match ($r->client_took_place) {
            true => 'Le client dit oui.',
            false => 'Le client dit non.',
            default => 'Pas de réponse du client.',
        };

        return match (true) {
            $r->took_place === 'yes' && $r->client_took_place === false => 'Désaccord : le loueur dit oui, le client dit non.',
            $r->took_place === 'no' => "Le loueur dit non. {$client}",
            $r->confirmed_by_loueur_at === null => "Validation du loueur non trouvée. {$client}",
            $r->status === 'completed' => "Marquée terminée, sans confirmation. {$client}",
            default => "Le loueur n'a pas clôturé. {$client}",
        };
    }
}
