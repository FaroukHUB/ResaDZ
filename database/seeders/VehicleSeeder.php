<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        // Créer les catégories
        $categories = [
            ['name' => 'SUV', 'slug' => 'suv', 'sort_order' => 1],
            ['name' => 'Berline', 'slug' => 'berline', 'sort_order' => 2],
            ['name' => 'Citadine', 'slug' => 'citadine', 'sort_order' => 3],
        ];

        foreach ($categories as $categoryData) {
            Category::firstOrCreate(
                ['slug' => $categoryData['slug']],
                $categoryData
            );
        }

        // Créer les marques avec logos
        $brands = [
            ['name' => 'Volkswagen', 'slug' => 'volkswagen', 'logo' => 'assets/vw.png', 'sort_order' => 1],
            ['name' => 'BMW', 'slug' => 'bmw', 'logo' => 'assets/bmw.svg', 'sort_order' => 2],
            ['name' => 'Mercedes', 'slug' => 'mercedes', 'logo' => 'assets/mercedes.svg', 'sort_order' => 3],
            ['name' => 'Audi', 'slug' => 'audi', 'logo' => 'assets/Audi.webp', 'sort_order' => 4],
            ['name' => 'Peugeot', 'slug' => 'peugeot', 'logo' => 'assets/peugeot.svg', 'sort_order' => 5],
            ['name' => 'Renault', 'slug' => 'renault', 'logo' => 'assets/renault.svg', 'sort_order' => 6],
            ['name' => 'Dacia', 'slug' => 'dacia', 'logo' => 'assets/dacia.jpg', 'sort_order' => 7],
            ['name' => 'Fiat', 'slug' => 'fiat', 'logo' => 'assets/fiat.svg', 'sort_order' => 8],
            ['name' => 'Seat', 'slug' => 'seat', 'logo' => 'assets/Seat.svg', 'sort_order' => 9],
            ['name' => 'Skoda', 'slug' => 'skoda', 'logo' => 'assets/skoda.svg', 'sort_order' => 10],
            ['name' => 'Suzuki', 'slug' => 'suzuki', 'logo' => 'assets/logosuzuki.jpg', 'sort_order' => 11],
            ['name' => 'Hyundai', 'slug' => 'hyundai', 'logo' => 'assets/Hyundai.svg', 'sort_order' => 12],
        ];

        foreach ($brands as $brandData) {
            Brand::firstOrCreate(
                ['slug' => $brandData['slug']],
                $brandData
            );
        }

        // Aucun véhicule créé ici : les annonces sont ajoutées par les loueurs.
        $this->command->info('Marques: ' . Brand::count() . ', catégories: ' . Category::count());
    }
}
