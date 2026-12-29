<?php

namespace Database\Factories;

use App\Enums\TipoChavePix;
use App\Models\ChavePix;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ChavePix> */
class ChavePixFactory extends Factory
{
    protected $model = ChavePix::class;

    public function definition(): array
    {
        return [
            'tipo' => TipoChavePix::Email,
            'chave' => $this->faker->unique()->safeEmail(),
            'principal' => false,
            'ativo' => true,
        ];
    }
}
