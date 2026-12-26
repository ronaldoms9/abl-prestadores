<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AcessosSeeder::class,
            UserCreateSeeder::class,
            DocumentoTipoSeeder::class,
            AdmissaoChecklistItemSeeder::class,
            FeriasNivelSeeder::class,
        ]);
    }
}
