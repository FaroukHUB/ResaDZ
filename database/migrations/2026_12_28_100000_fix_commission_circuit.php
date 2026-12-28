<?php

use App\Support\VehiclePricing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ces deux colonnes etaient obligatoires : toute ligne de facture sans
        // objet lie faisait planter la facturation hebdomadaire.
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('itemable_type')->nullable()->change();
            $table->unsignedBigInteger('itemable_id')->nullable()->change();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedTinyInteger('reminder_count')->default(0);
            $table->timestamp('last_reminder_at')->nullable();
        });

        foreach (['bookings', 'transfer_bookings', 'delivery_bookings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            });
        }

        Schema::table('bookings', function (Blueprint $table) {
            // Montant fige en dinars a la reservation (les locations en euros
            // etaient additionnees telles quelles avec les dinars).
            $table->decimal('commission_amount_dzd', 12, 2)->default(0);

            // La location a-t-elle eu lieu ? yes / no / null (inconnu)
            $table->string('took_place', 3)->nullable();
            $table->string('took_place_by', 10)->nullable(); // loueur | admin
            $table->timestamp('took_place_at')->nullable();
            $table->boolean('client_took_place')->nullable();
            $table->timestamp('client_answered_at')->nullable();
            $table->timestamp('verification_sent_at')->nullable();
        });

        DB::table('bookings')->where('currency', '!=', 'EUR')
            ->update(['commission_amount_dzd' => DB::raw('commission_amount')]);
        DB::table('bookings')->where('currency', 'EUR')
            ->update(['commission_amount_dzd' => DB::raw('ROUND(commission_amount * ' . (float) VehiclePricing::rate() . ', 2)')]);

        // Factures vides laissees par les plantages : on les annule, sans les
        // supprimer. Aucune facture contenant une ligne n'est touchee.
        DB::table('invoices')
            ->where('invoice_number', 'like', 'FAC-%-S%')
            ->where('status', 'sent')
            ->where('total', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('invoice_items')
                ->whereColumn('invoice_items.invoice_id', 'invoices.id'))
            ->update(['status' => 'cancelled']);
    }

    public function down(): void
    {
        foreach (['bookings', 'transfer_bookings', 'delivery_bookings'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_id'));
        }
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn([
            'commission_amount_dzd', 'took_place', 'took_place_by', 'took_place_at',
            'client_took_place', 'client_answered_at', 'verification_sent_at',
        ]));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['reminder_count', 'last_reminder_at']));
    }
};
