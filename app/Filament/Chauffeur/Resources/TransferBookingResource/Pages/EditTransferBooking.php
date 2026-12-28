<?php

namespace App\Filament\Chauffeur\Resources\TransferBookingResource\Pages;

use App\Filament\Chauffeur\Resources\TransferBookingResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTransferBooking extends EditRecord
{
    protected static string $resource = TransferBookingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn () => ! $this->record->commissionLocked()),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
