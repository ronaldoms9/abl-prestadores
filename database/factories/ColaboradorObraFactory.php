<?php

namespace Database\Factories;

use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use App\Models\Obra;
use Illuminate\Database\Eloquent\Factories\Factory;

class ColaboradorObraFactory extends Factory
{
    protected $model = ColaboradorObra::class;

    public function definition(): array
    {
        return [
            'colaborador_id' => Colaborador::factory(),
            'obra_id' => Obra::factory(),
            'percentual' => 100,
            'descricao' => null,
            'inicio' => now()->startOfMonth(),
            'fim' => null,
        ];
    }
}
