<?php

namespace Tests\Feature;

use App\Http\Requests\StoreBookingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class BookingDocumentsTest extends TestCase
{
    private function erreurs(int $ko, string $type = 'image/jpeg', string $nom = 'permis.jpg'): array
    {
        app()->setLocale('fr');
        $r = new StoreBookingRequest;
        $regles = array_intersect_key($r->rules(), ['client_license_front' => 1]);

        return Validator::make(['client_license_front' => UploadedFile::fake()->create($nom, $ko, $type)], $regles, $r->messages())->errors()->all();
    }

    public function test_une_photo_de_telephone_de_9_mo_ne_bloque_plus_la_reservation(): void
    {
        $this->assertSame([], $this->erreurs(9 * 1024));
    }

    public function test_un_fichier_trop_lourd_donne_un_message_clair(): void
    {
        $this->assertStringContainsString('dépasse 15 Mo', $this->erreurs(16 * 1024)[0]);
    }

    public function test_tous_les_messages_existent_en_francais(): void
    {
        $en = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $fr = require lang_path('fr/validation.php');
        foreach ($en as $cle => $v) {
            $this->assertArrayHasKey($cle, $fr);
            if (is_array($v) && $cle !== 'custom') {
                $this->assertSame([], array_diff_key($v, $fr[$cle]));
            }
        }
        $this->assertStringStartsWith('Le fichier « permis (recto) »', $this->erreurs(10, 'text/plain', 'a.txt')[0]);
    }
}
