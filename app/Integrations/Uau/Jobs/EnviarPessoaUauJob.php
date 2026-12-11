<?php

namespace App\Integrations\Uau\Jobs;

use App\Actions\Uau\EnviarPessoa;
use App\Integrations\Uau\Exceptions\UauException;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Envia uma PF ou PJ ao UAU (E2 fatia 4, D4.4).
 *
 * Guarda só o tipo e o id: a pessoa é lida na hora, e dois saves seguidos
 * viram um envio com o estado mais recente (único até começar a rodar).
 * UauIndisponivel tenta de novo com o backoff da E1; UauRejeitou e o fim das
 * tentativas marcam a pessoa com erro.
 */
class EnviarPessoaUauJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    /** @param  string  $tipo  Apelido do morph map: pessoa-fisica ou pessoa-juridica. */
    public function __construct(public string $tipo, public int $id)
    {
        if (! in_array($tipo, ['pessoa-fisica', 'pessoa-juridica'], true)) {
            throw new InvalidArgumentException("Tipo de pessoa inválido para o UAU: {$tipo}");
        }

        $this->onQueue('uau');
        $this->afterCommit();
    }

    public static function para(PessoaFisica|PessoaJuridica $pessoa): self
    {
        return new self($pessoa->getMorphClass(), (int) $pessoa->getKey());
    }

    public function uniqueId(): string
    {
        return "enviar-pessoa:{$this->tipo}:{$this->id}";
    }

    public function handle(EnviarPessoa $enviar): void
    {
        $pessoa = $this->pessoa();

        if ($pessoa === null) {
            return;
        }

        try {
            $situacao = $enviar->executar($pessoa, $this->attempts());
            Log::info("EnviarPessoaUauJob: {$this->tipo} {$this->id} - {$situacao->value}");
        } catch (UauRejeitou $e) {
            $this->fail($e);
        }
    }

    public function failed(?Throwable $erro): void
    {
        $pessoa = $this->pessoa();

        if ($pessoa === null) {
            return;
        }

        $mensagem = match (true) {
            $erro instanceof UauRejeitou => 'O UAU recusou: '.$erro->getMessage(),
            $erro instanceof UauException => 'O UAU não respondeu depois de '.$this->tries.' tentativas: '.$erro->getMessage(),
            default => 'Falha inesperada no envio ao UAU. A equipe técnica foi avisada pelo registro de erros.',
        };

        EnviarPessoa::marcarErro($pessoa, $mensagem);
    }

    private function pessoa(): PessoaFisica|PessoaJuridica|null
    {
        /** @var class-string<PessoaFisica|PessoaJuridica> $model */
        $model = Relation::getMorphedModel($this->tipo);

        return $model::withTrashed()->find($this->id);
    }
}
