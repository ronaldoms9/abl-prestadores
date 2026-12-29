<?php

namespace App\Models;

use App\Enums\TipoChavePix;
use App\Models\Concerns\RegistraAutoria;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChavePix extends Model
{
    use HasFactory, RegistraAutoria, SoftDeletes;

    protected $table = 'chaves_pix';

    protected $fillable = [
        'tipo',
        'chave',
        'principal',
        'ativo',
    ];

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoChavePix::class,
            'principal' => 'boolean',
            'ativo' => 'boolean',
        ];
    }

    public function pessoa(): MorphTo
    {
        return $this->morphTo();
    }
}
