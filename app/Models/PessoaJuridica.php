<?php

namespace App\Models;

use App\Casts\AsEndereco;
use App\Casts\SomenteDigitos;
use App\Models\Concerns\Ativavel;
use App\Models\Concerns\Auditavel;
use App\Models\Concerns\EnviaAoUau;
use App\Integrations\Uau\Data\TipoPessoaUau;
use App\Models\Concerns\RegistraAutoria;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PessoaJuridica extends Model
{
    use Ativavel, Auditavel, EnviaAoUau, HasFactory, RegistraAutoria, SoftDeletes;

    protected $table = 'pessoas_juridicas';

    protected $fillable = [
        'uau_codigo',
        'cnpj',
        'razao_social',
        'nome_fantasia',
        'regime_tributario',
        'inscricao_municipal',
        'inscricao_estadual',
        'email',
        'telefone',
        'endereco',
        'ativo',
        'sincronizado_em',
        'uau_alterado_em',
    ];

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'cnpj' => SomenteDigitos::class,
            'endereco' => AsEndereco::class,
            'ativo' => 'boolean',
            'sincronizado_em' => 'datetime',
            'uau_alterado_em' => 'datetime',
        ];
    }

    /** PJs que podem ser a empresa da parte "Fora do UAU" do rateio: ativas e cadastradas no UAU (D7i.2). */
    public function scopeParaRateioForaDoUau(Builder $query): Builder
    {
        return $query->where('ativo', true)->whereNotNull('uau_codigo');
    }

    public function vinculosSugeridos(): HasMany
    {
        return $this->hasMany(VinculoSugerido::class, 'pessoa_juridica_id');
    }

    public function pessoasFisicasSugeridas(): BelongsToMany
    {
        return $this->belongsToMany(PessoaFisica::class, 'vinculos_sugeridos', 'pessoa_juridica_id', 'pessoa_fisica_id')
            ->withPivot('utilizado_em', 'importacao_pessoa_id')
            ->withTimestamps()
            ->wherePivotNull('deleted_at');
    }

    /**
     * Pessoas físicas vinculadas (E1, fatia 7g): responsáveis vigentes primeiro,
     * depois os vínculos da planilha, sem repetir. `desde` só vem no responsável.
     *
     * @return Collection<int, array{pessoa: PessoaFisica, desde: ?\Carbon\CarbonInterface}>
     */
    public function pessoasFisicasVinculadas(): Collection
    {
        $responsaveis = collect([$this->responsavelAtual])
            ->filter(fn (?ResponsavelPessoaJuridica $v) => $v?->pessoaFisica !== null)
            ->map(fn (ResponsavelPessoaJuridica $v) => ['pessoa' => $v->pessoaFisica, 'desde' => $v->inicio]);
        $sugeridas = $this->pessoasFisicasSugeridas->toBase()
            ->map(fn (PessoaFisica $p) => ['pessoa' => $p, 'desde' => null]);

        return $responsaveis->concat($sugeridas)
            ->unique(fn (array $v) => $v['pessoa']->id)
            ->sortBy(fn (array $v) => ($v['desde'] ? '0' : '1').Str::lower(Str::ascii($v['pessoa']->nome)))
            ->values();
    }

    public function colaboradores(): HasMany
    {
        return $this->hasMany(Colaborador::class, 'pessoa_juridica_id');
    }

    public function dadosBancarios(): MorphMany
    {
        return $this->morphMany(DadoBancario::class, 'pessoa');
    }

    public function chavesPix(): MorphMany
    {
        return $this->morphMany(ChavePix::class, 'pessoa');
    }

    public function documentos(): MorphMany
    {
        return $this->morphMany(\App\Models\Documento::class, 'documentavel');
    }

    /** Histórico de responsáveis, do mais recente ao mais antigo. */
    public function responsaveis(): HasMany
    {
        return $this->hasMany(ResponsavelPessoaJuridica::class, 'pessoa_juridica_id')->orderByDesc('inicio')->orderByDesc('id');
    }

    /** Responsável vigente (vínculo sem data de fim). */
    public function responsavelAtual(): HasOne
    {
        return $this->hasOne(ResponsavelPessoaJuridica::class, 'pessoa_juridica_id')->whereNull('fim')->latestOfMany();
    }

    public function getCnpjFormatadoAttribute(): ?string
    {
        return Documento::formatar($this->cnpj);
    }

    public function tipoUau(): TipoPessoaUau
    {
        return TipoPessoaUau::Juridica;
    }

    public function documentoUau(): string
    {
        return (string) $this->cnpj;
    }

    public function nomeUau(): string
    {
        return (string) $this->razao_social;
    }

    protected function prefixoAuditoria(): string
    {
        return 'pessoa-juridica';
    }

    /** Fora daqui ficam os campos da sincronização, para a importação do UAU não encher a auditoria. */
    protected function camposAuditados(): array
    {
        return ['cnpj', 'razao_social', 'nome_fantasia', 'regime_tributario', 'inscricao_municipal', 'inscricao_estadual', 'email', 'telefone', 'endereco', 'ativo'];
    }
}
