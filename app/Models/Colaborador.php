<?php

namespace App\Models;

use App\Enums\StatusColaborador;
use App\Models\Concerns\Auditavel;
use App\Models\Concerns\RegistraAutoria;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Colaborador extends Model
{
    use Auditavel, HasFactory, RegistraAutoria, SoftDeletes;

    protected $table = 'colaboradores';

    protected $fillable = [
        'pessoa_fisica_id',
        'pessoa_juridica_id',
        'cargo_id',
        'empresa_id',
        'obra_id',
        'status',
        'data_admissao',
        'data_desligamento',
        'motivo_desligamento',
    ];

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusColaborador::class,
            'data_admissao' => 'date',
            'data_desligamento' => 'date',
        ];
    }

    public function pessoaFisica(): BelongsTo
    {
        return $this->belongsTo(PessoaFisica::class);
    }

    public function pessoaJuridica(): BelongsTo
    {
        return $this->belongsTo(PessoaJuridica::class);
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function obra(): BelongsTo
    {
        return $this->belongsTo(Obra::class);
    }

    /** Partes do colaborador em cada obra, com vigência (rateio). */
    public function obras(): HasMany
    {
        return $this->hasMany(ColaboradorObra::class, 'colaborador_id');
    }

    /**
     * Colaboradores que atuam na obra na data (hoje, por padrão): pelo rateio vigente ou,
     * sem rateio, pela obra do cadastro.
     */
    public function scopeNaObra(Builder $query, int|string $obraId, CarbonInterface|string|null $data = null): Builder
    {
        $data ??= now();

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $sem) => $sem->where('colaboradores.obra_id', $obraId)
                ->whereNotIn('colaboradores.id', ColaboradorObra::query()->vigentesEm($data)->select('colaborador_id')))
            ->orWhereIn('colaboradores.id', ColaboradorObra::query()->vigentesEm($data)->where('obra_id', $obraId)->select('colaborador_id')));
    }

    public function remuneracoes(): HasMany
    {
        return $this->hasMany(Remuneracao::class, 'colaborador_id');
    }

    /** Linhas do rateio (todas as vigências), inclusive a parte "Fora do UAU" (obra nula). */
    public function centrosDeCusto(): HasMany
    {
        return $this->hasMany(ColaboradorObra::class, 'colaborador_id');
    }

    /** Linhas do rateio vigentes hoje. */
    public function centrosDeCustoVigentes(): HasMany
    {
        return $this->centrosDeCusto()->vigentesEm(now());
    }

    public function vinculosEquipe(): HasMany
    {
        return $this->hasMany(ColaboradorEquipe::class, 'colaborador_id');
    }

    public function qualificacoes(): HasMany
    {
        return $this->hasMany(ColaboradorQualificacao::class, 'colaborador_id');
    }

    public function contratos(): HasMany
    {
        return $this->hasMany(Contrato::class, 'colaborador_id');
    }

    public function beneficios(): HasMany
    {
        return $this->hasMany(ColaboradorBeneficio::class, 'colaborador_id');
    }

    public function feriasSolicitacoes(): HasMany
    {
        return $this->hasMany(FeriasSolicitacao::class, 'colaborador_id');
    }

    public function feriasPeriodos(): HasMany
    {
        return $this->hasMany(FeriasPeriodo::class, 'colaborador_id');
    }

    public function checklistAdmissao(): HasMany
    {
        return $this->hasMany(AdmissaoChecklist::class, 'colaborador_id');
    }

    /** Equipes em que o colaborador está no dia. */
    public function equipesVigentesEm(CarbonInterface|string $data): Builder
    {
        return Equipe::query()->whereIn('equipes.id', ColaboradorEquipe::query()
            ->where('colaborador_id', $this->id)
            ->vigentesEm($data)
            ->select('equipe_id'));
    }

    public function documentos(): MorphMany
    {
        return $this->morphMany(Documento::class, 'documentavel');
    }

    protected static function booted(): void
    {
        // Admissão registrada antes do primeiro rateio puxa o início dele (D7d.12).
        static::saved(function (Colaborador $colaborador) {
            if ($colaborador->wasChanged('data_admissao') || ($colaborador->wasRecentlyCreated && $colaborador->data_admissao)) {
                \App\Actions\Cadastros\DefinirCentrosDeCusto::puxarInicioParaAdmissao($colaborador);
            }
        });
    }

    protected function prefixoAuditoria(): string
    {
        return 'colaborador';
    }

    protected function camposAuditados(): array
    {
        return ['pessoa_juridica_id', 'cargo_id', 'empresa_id', 'obra_id', 'status', 'data_admissao', 'data_desligamento', 'motivo_desligamento'];
    }

    /**
     * Colaboradores que o usuário enxerga: todos, para quem edita ou não gere
     * equipes; só os das equipes que gere hoje, para o gestor (README D7).
     */
    public function scopeVisiveisPara(Builder $query, User $usuario): Builder
    {
        if ($usuario->can('colaborador-edit') || $usuario->can('colaborador-create') || ! $usuario->can('equipe-gerir')) {
            return $query;
        }

        return $query->whereIn('colaboradores.id', $usuario->colaboradoresGeridosEm(now())->select('colaboradores.id'));
    }
}
