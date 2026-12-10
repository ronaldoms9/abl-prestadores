<?php

namespace App\Integrations\Uau\Jobs;

use App\Actions\Cadastros\BuscaPessoaUau;
use App\Actions\Uau\ImportarPessoa;
use App\Enums\ResultadoImportacao;
use App\Integrations\Uau\Exceptions\UauIndisponivel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Busca de uma pessoa no UAU pedida na tela de cadastro (E2 fatia 4a).
 *
 * Ao contrário do ImportarPessoaJob da conciliação, tenta uma vez só: há
 * alguém esperando, e a tela oferece "Tentar de novo" (D4a.2). Roda na fila
 * uau-busca, que o supervisor do UAU lê antes da uau (D4a.7).
 */
class BuscarPessoaUauJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public string $chave, public string $documento)
    {
        $this->onQueue('uau-busca');
    }

    public function handle(ImportarPessoa $importar): void
    {
        // Criada no sistema entre o pedido e a execução: não consulta o UAU.
        $local = BuscaPessoaUau::local($this->documento);
        if ($local !== null && ! $local->trashed()) {
            BuscaPessoaUau::concluir($this->chave, ['situacao' => BuscaPessoaUau::ENCONTRADA, 'pessoa' => $local->getKey(), 'inativa' => ! $local->ativo]);

            return;
        }

        try {
            $resultado = $importar->executar($this->documento);
        } catch (UauIndisponivel) {
            $this->falhou('O UAU não respondeu agora.');

            return;
        } catch (Throwable $e) {
            report($e);
            $this->falhou('A consulta ao UAU falhou.');

            return;
        }

        if ($resultado->resultado->temPessoa()) {
            BuscaPessoaUau::concluir($this->chave, [
                'situacao' => BuscaPessoaUau::ENCONTRADA,
                'pessoa' => $resultado->pessoa->getKey(),
                'inativa' => $resultado->resultado === ResultadoImportacao::Inativa,
            ]);

            return;
        }

        BuscaPessoaUau::concluir($this->chave, ['situacao' => BuscaPessoaUau::NAO_ENCONTRADA]);
    }

    /** Timeout do worker ou erro fora do handle. */
    public function failed(?Throwable $e): void
    {
        $this->falhou('A consulta ao UAU não terminou.');
    }

    private function falhou(string $mensagem): void
    {
        BuscaPessoaUau::concluir($this->chave, ['situacao' => BuscaPessoaUau::FALHA, 'mensagem' => $mensagem]);
    }
}
