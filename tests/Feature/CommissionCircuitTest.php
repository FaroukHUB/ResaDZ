<?php

namespace Tests\Feature;

use App\Filament\Admin\Widgets\DebtorsWidget;
use App\Filament\Admin\Widgets\RentalsToCheckWidget;
use App\Models\Booking;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Loueur;
use App\Models\Setting;
use App\Models\TransferBooking;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\InvoiceSentNotification;
use App\Notifications\RentalCheckNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionCircuitTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-28 06:00:00');
        Notification::fake();
        view()->share(['faviconUrl' => '/favicon.ico', 'companyName' => 'ResaDZ']);
    }

    private function loueur(string $type = 'loueur'): Loueur
    {
        $i = ++$this->n;
        $user = User::create(['name' => "L{$i}", 'email' => "l{$i}@test.dz", 'password' => 'x', 'role' => 'loueur']);

        return Loueur::create(['user_id' => $user->id, 'company_name' => "Loueur {$i}", 'slug' => "l{$i}",
            'phone' => '0550123456', 'is_active' => true, 'account_type' => $type, 'onboarding_completed_at' => now()]);
    }

    private function booking(Loueur $l, array $with = []): Booking
    {
        $i = ++$this->n;
        $vehicle = Vehicle::create(['loueur_id' => $l->id, 'model' => 'Duster', 'full_name' => 'Dacia Duster', 'slug' => "v{$i}",
            'brand_id' => Brand::firstOrCreate(['slug' => 'dacia'], ['name' => 'Dacia'])->id,
            'category_id' => Category::firstOrCreate(['slug' => 'suv'], ['name' => 'SUV'])->id, 'price_per_day' => 7000, 'year' => 2024]);

        return Booking::create($with + ['loueur_id' => $l->id, 'vehicle_id' => $vehicle->id, 'status' => 'pending',
            'start_date' => '2026-12-19', 'end_date' => '2026-12-24', 'total_days' => 5, 'base_price' => 35000, 'total_price' => 35000,
            'commission_amount' => 2800, 'commission_rate' => 8, 'currency' => 'DZD', 'client_name' => 'Client', 'client_email' => 'c@test.dz']);
    }

    private function accept(Booking $b): Booking
    {
        $this->actingAs($b->loueur->user);
        $b->update(['status' => 'confirmed']);

        return $b;
    }

    private function finish(Booking $b): Booking
    {
        $this->accept($b)->update(['status' => 'completed']);
        auth()->logout();

        return $b->fresh();
    }

    private function invoiceRun(): void
    {
        auth()->logout();
        $this->artisan('invoices:generate-weekly')->assertSuccessful();
    }

    public function test_deux_loueurs_sont_factures_et_relancer_ne_double_pas(): void
    {
        $a = $this->finish($this->booking($this->loueur()));
        $this->finish($this->booking($a->loueur));
        $this->finish($this->booking($this->loueur()));
        $this->travel(4)->days();

        $this->invoiceRun();
        $this->invoiceRun();

        $this->assertSame(2, Invoice::count());
        $this->assertEquals(5600, Invoice::where('loueur_id', $a->loueur_id)->value('total'));
        $this->assertEquals(8400, Invoice::sum('total'));
        Notification::assertSentTimes(InvoiceSentNotification::class, 2);
    }

    public function test_rien_n_est_du_sans_validation_et_sans_location_effectuee(): void
    {
        $l = $this->loueur();
        $this->booking($l);                                   // jamais acceptee
        $this->accept($this->booking($l));                    // acceptee, passee, non cloturee
        $this->accept($this->booking($l, ['start_date' => '2027-01-05', 'end_date' => '2027-01-09']));
        auth()->logout();
        $stripe = $this->booking($l, ['status' => 'confirmed']); // confirmee sans le loueur
        $old = $this->booking($l, ['status' => 'completed']);    // historique

        $this->invoiceRun();

        $this->assertSame(0, Invoice::count());
        $this->assertEquals(0, $l->getTotalUnpaidCommission());
        $this->assertSame(3, Booking::commissionToCheck()->count());
        $this->assertSame(1, Booking::commissionUpcoming()->count());

        $old->adminVerify(true);
        $stripe->adminVerify(false);
        $this->invoiceRun();
        $this->assertEquals(2800, Invoice::sum('total'));
        $this->assertSame(1, Booking::commissionToCheck()->count());
    }

    public function test_cloture_tardive_est_facturee(): void
    {
        $b = $this->booking($this->loueur(), ['start_date' => '2026-11-01', 'end_date' => '2026-11-05']);
        $this->finish($b);
        $this->travel(4)->days();
        $this->invoiceRun();
        $this->assertEquals(2800, Invoice::sum('total'));
    }

    public function test_client_en_desaccord_bloque_la_facture_et_l_admin_tranche(): void
    {
        $b = $this->finish($this->booking($this->loueur()));
        $url = route('booking.verify', $b->confirmation_token);
        $this->get($url)->assertOk()->assertSee('a-t-elle bien eu lieu');
        $this->assertNull($b->fresh()->client_took_place);
        $this->post($url, ['answer' => 'no'])->assertRedirect();
        $this->travel(5)->days();
        $this->invoiceRun();
        $this->assertSame(0, Invoice::count());
        $this->assertSame(1, Booking::commissionToCheck()->count());
        $b->fresh()->adminVerify(true);
        $this->invoiceRun();
        $this->assertSame(1, Invoice::count());
    }

    public function test_le_loueur_ne_peut_pas_faire_disparaitre_une_commission(): void
    {
        $b = $this->accept($this->booking($this->loueur()));
        $this->assertFalse($b->delete());
        $this->assertFalse($b->vehicle->delete());
        $b->update(['status' => 'cancelled']);
        $this->assertNotNull($b->fresh());
        $this->assertSame(1, Booking::commissionToCheck()->count());

        $pending = $this->booking($b->loueur);
        $this->assertTrue($pending->delete());
    }

    public function test_euros_convertis_et_figes(): void
    {
        Setting::set('eur_to_dzd_rate', 274, 'pricing', 'number');
        $b = $this->finish($this->booking($this->loueur(), ['currency' => 'EUR', 'commission_amount' => 12]));
        $b->update(['currency' => 'DZD']);
        $this->travel(4)->days();
        $this->invoiceRun();
        $this->assertEquals(3288, Invoice::sum('total'));
        $this->assertEquals(12, Invoice::first()->totalEur());
    }

    public function test_paiement_solde_puis_annulation_rend_facturable(): void
    {
        $b = $this->finish($this->booking($this->loueur()));
        $this->travel(4)->days();
        $this->invoiceRun();
        $this->assertEquals(2800, $b->loueur->getTotalUnpaidCommission());
        Invoice::first()->markAsPaid('baridimob');
        $this->assertTrue($b->fresh()->commission_paid);
        $this->assertEquals(0, $b->loueur->getTotalUnpaidCommission());
        $this->invoiceRun();
        $this->assertSame(1, Invoice::count());
        Invoice::first()->cancel();
        $this->invoiceRun();
        $this->assertSame(2, Invoice::count());
    }

    public function test_transfert_termine_facture_et_verrouille(): void
    {
        $l = $this->loueur('taxi');
        $t = TransferBooking::create(['loueur_id' => $l->id, 'departure' => 'Alger', 'destination' => 'Blida', 'transfer_date' => '2026-12-20',
            'transfer_time' => '10:00', 'passengers' => 2, 'price' => 4000, 'client_name' => 'C', 'client_phone' => '05', 'client_email' => 'c@test.dz', 'status' => 'confirmed']);
        $this->assertEquals(0, $l->getTotalUnpaidCommission());
        $this->actingAs($l->user);
        $t->update(['status' => 'completed']);
        $t->update(['status' => 'cancelled']);
        $this->assertSame('completed', $t->fresh()->status);
        $this->assertFalse($t->delete());
        $this->invoiceRun();
        $this->assertEquals(400, Invoice::sum('total'));
    }

    public function test_relances(): void
    {
        $this->finish($this->booking($this->loueur()));
        $this->travel(4)->days();
        $this->invoiceRun();
        $this->artisan('invoices:follow-up');
        $this->assertSame('sent', Invoice::first()->status);
        for ($i = 0; $i < 60; $i++) {
            $this->travel(1)->days();
            $this->artisan('invoices:follow-up');
        }
        $this->assertSame('overdue', Invoice::first()->status);
        $this->assertSame(3, Invoice::first()->reminder_count);
    }

    public function test_suspension_a_15_jours_puis_reactivation_au_paiement(): void
    {
        $b = $this->finish($this->booking($this->loueur()));
        $l = $b->loueur;
        $l->update(['is_approved' => true]);
        $this->travel(4)->days();
        $this->invoiceRun();
        $day = fn () => $this->artisan('invoices:follow-up')->assertSuccessful();

        $this->travelTo(Invoice::first()->due_date->addDays(1)->setTime(9, 30));
        $day();
        $this->travelTo(Invoice::first()->due_date->addDays(14)->setTime(9, 30));
        $day();
        $this->assertFalse($l->fresh()->is_suspended);
        $this->assertSame(1, Vehicle::fromApprovedLoueur()->count());
        $this->travel(1)->days();
        $day();
        $this->assertTrue($l->fresh()->is_suspended);
        $this->assertSame(0, Vehicle::fromApprovedLoueur()->count());
        $this->get('/reserver/' . $b->vehicle->slug)->assertNotFound();
        $this->actingAs($l->user->fresh())->get('/loueur/invoices')->assertOk()->assertSee('Votre compte est suspendu');

        Invoice::first()->markAsPaid('ccp');
        $this->assertFalse($l->fresh()->is_suspended);

        // Une suspension decidee par l'admin n'est pas levee par un paiement
        $l->fresh()->update(['is_suspended' => true, 'suspension_reason' => 'Autre motif']);
        $l->fresh()->liftCommissionSuspension();
        $this->assertTrue($l->fresh()->is_suspended);
    }

    public function test_verification_n_ecrit_pas_aux_anciens_clients(): void
    {
        $l = $this->loueur();
        $this->accept($this->booking($l, ['end_date' => '2026-12-27']));
        $this->accept($this->booking($l, ['start_date' => '2026-06-01', 'end_date' => '2026-06-05']));
        $this->artisan('bookings:verify-rentals');
        $this->artisan('bookings:verify-rentals');
        Notification::assertSentTimes(RentalCheckNotification::class, 2); // un client, un loueur
        Notification::assertSentTo(new AnonymousNotifiable, RentalCheckNotification::class);
    }

    public function test_adresse_de_retour_stripe_ne_valide_plus_un_paiement(): void
    {
        $b = $this->booking($this->loueur());
        $this->get("/paiement/{$b->reference}/success?type=full")->assertRedirect();
        $this->assertSame('pending', $b->fresh()->status);
        $this->postJson('/webhook/stripe', ['type' => 'checkout.session.completed', 'data' => ['object' => ['metadata' => ['booking_reference' => $b->reference]]]])->assertStatus(400);
        $this->assertSame('pending', $b->fresh()->status);
    }

    public function test_ecrans_admin_et_loueur(): void
    {
        Setting::set('pay_ccp', '0001 cle 22', 'pricing', 'text');
        $l = $this->loueur();
        $due = $this->finish($this->booking($l));
        $check = $this->accept($this->booking($l));
        auth()->logout();
        $this->travel(4)->days();
        $this->invoiceRun();

        $admin = User::create(['name' => 'A', 'email' => 'a@test.dz', 'password' => 'x', 'role' => 'super_admin']);
        $this->actingAs($admin);
        foreach (['/admin', '/admin/revenues', '/admin/invoices', '/admin/platform-settings', '/admin/bookings', '/admin/invoices/' . Invoice::first()->id] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin')->assertSee('À encaisser')->assertSee('2 800 DA');
        Livewire::test(DebtorsWidget::class)->assertCanSeeTableRecords([$l]);
        Livewire::test(RentalsToCheckWidget::class)->assertCanSeeTableRecords([$check])->assertCanNotSeeTableRecords([$due])
            ->callTableAction('yes', $check)->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$check]);
        $this->assertSame('yes', $check->fresh()->took_place);
        $this->assertStringContainsString('0001 cle 22', $l->commissionReminderText());
        $this->assertStringStartsWith('https://wa.me/213550123456?', $l->whatsappUrl('x'));
        $this->assertStringContainsString('0001 cle 22', view('invoices.pdf', ['invoice' => Invoice::first(), 'items' => Invoice::first()->items, 'loueur' => $l])->render());

        $this->flushSession();
        $this->actingAs($l->user->fresh());
        foreach (['/loueur', '/loueur/invoices', '/loueur/bookings', '/loueur/finance-dashboard'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/loueur/invoices')->assertSee('0001 cle 22');
    }
}
