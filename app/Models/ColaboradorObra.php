<?php

namespace App\Models;

use App\Models\Concerns\RegistraAutoria;
use App\Models\Concerns\TemVigencia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Parte do colaborador num centro de custo, com vigência (E1 fatia 7d). Sem obra,
 * é a parte "Fora do UAU", com a empresa dona dela (fatia 7i); rateios anteriores à 7i
 * têm só a `descricao`. As linhas de uma vigência somam 100.
 */
class ColaboradorObra extends Model
{
    use HasFactory, RegistraAutoria, SoftDeletes, TemVigencia;

    protected $table = 'colaborador_obras';

    protected $fillable = ['colaborador_id', 'obra_id', 'pessoa_juridica_id', 'percentual', 'descricao', 'inicio', 'fim'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return ['percentual' => 'decimal:2', 'inicio' => 'date', 'fim' => 'date'];
    }

    /** Percentual em pontos-base (1% = 100), para somar sem decimal. */
    public function pontosBase(): int
    {
        return (int) round(((float) $this->percentual) * 100);
    }

    public function foraDoUau(): bool
    {
        return $this->obra_id === null;
    }

    /** "Empresa · Obra", ou "Fora do UAU" com a empresa (ou a descrição dos rateios antigos). */
    public function rotulo(): string
    {
        if ($this->foraDoUau()) {
            $origem = $this->pessoaJuridica?->razao_social ?? $this->descricao;

            return 'Fora do UAU'.($origem ? ' ('.$origem.')' : '');
        }

        return self::rotuloDaObra($this->obra);
    }

    public static function rotuloDaObra(?Obra $obra): string
    {
        if ($obra === null) {
            return '—';
        }

        return trim(($obra->empresa?->razao_social ?? '').' · '.$obra->descricao, ' ·');
    }

    public function colaborador(): BelongsTo
    {
        return $this->belongsTo(Colaborador::class);
    }

    public function obra(): BelongsTo
    {
        return $this->belongsTo(Obra::class)->withTrashed();
    }

    /** Empresa da parte "Fora do UAU". */
    public function pessoaJuridica(): BelongsTo
    {
        return $this->belongsTo(PessoaJuridica::class, 'pessoa_juridica_id')->withTrashed();
    }
}
