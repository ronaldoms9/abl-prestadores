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
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PessoaFisica extends Model
{
    use Ativavel, Auditavel, EnviaAoUau, HasFactory, RegistraAutoria, SoftDeletes;

    protected $table = 'pessoas_fisicas';

    protected $fillable = [
        'uau_codigo',
        'cpf',
        'nome',
        'nascimento',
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
            'cpf' => SomenteDigitos::class,
            'nascimento' => 'date',
            'endereco' => AsEndereco::class,
            'ativo' => 'boolean',
            'sincronizado_em' => 'datetime',
            'uau_alterado_em' => 'datetime',
        ];
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(User::class, 'pessoa_fisica_id');
    }

    /** Vínculos em que esta pessoa é a responsável por uma pessoa jurídica. */
    public function responsabilidades(): HasMany
    {
        return $this->hasMany(ResponsavelPessoaJuridica::class, 'pessoa_fisica_id');
    }

    public function vinculosSugeridos(): HasMany
    {
        return $this->hasMany(VinculoSugerido::class, 'pessoa_fisica_id');
    }

    public function pessoasJuridicasSugeridas(): BelongsToMany
    {
        return $this->belongsToMany(PessoaJuridica::class, 'vinculos_sugeridos', 'pessoa_fisica_id', 'pessoa_juridica_id')
            ->withPivot('utilizado_em', 'importacao_pessoa_id')
            ->withTimestamps()
            ->wherePivotNull('deleted_at');
    }

    /**
     * Pessoas jurídicas vinculadas (E1, fatia 7g): responsáveis vigentes primeiro,
     * depois os vínculos da planilha, sem repetir. `desde` só vem no responsável.
     *
     * @return Collection<int, array{pessoa: PessoaJuridica, desde: ?\Carbon\CarbonInterface}>
     */
    public function pessoasJuridicasVinculadas(): Collection
    {
        $responsaveis = $this->responsabilidades->toBase()
            ->filter(fn (ResponsavelPessoaJuridica $v) => $v->fim === null && $v->pessoaJuridica !== null)
            ->map(fn (ResponsavelPessoaJuridica $v) => ['pessoa' => $v->pessoaJuridica, 'desde' => $v->inicio]);
        $sugeridas = $this->pessoasJuridicasSugeridas->toBase()
            ->map(fn (PessoaJuridica $p) => ['pessoa' => $p, 'desde' => null]);

        return $responsaveis->concat($sugeridas)
            ->unique(fn (array $v) => $v['pessoa']->id)
            ->sortBy(fn (array $v) => ($v['desde'] ? '0' : '1').Str::lower(Str::ascii($v['pessoa']->razao_social)))
            ->values();
    }

    public function colaboradores(): HasMany
    {
        return $this->hasMany(Colaborador::class, 'pessoa_fisica_id');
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

    public function getCpfFormatadoAttribute(): ?string
    {
        return Documento::formatar($this->cpf);
    }

    public function tipoUau(): TipoPessoaUau
    {
        return TipoPessoaUau::Fisica;
    }

    public function documentoUau(): string
    {
        return (string) $this->cpf;
    }

    public function nomeUau(): string
    {
        return (string) $this->nome;
    }

    protected function prefixoAuditoria(): string
    {
        return 'pessoa-fisica';
    }

    /** Fora daqui ficam os campos da sincronização, para a importação do UAU não encher a auditoria. */
    protected function camposAuditados(): array
    {
        return ['cpf', 'nome', 'nascimento', 'email', 'telefone', 'endereco', 'ativo'];
    }
}
