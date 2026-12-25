<?php

namespace App\Actions\Pessoas;

use App\Enums\StatusImportacao;
use App\Integrations\Uau\Jobs\ProcessarImportacaoPessoasJob;
use App\Models\ImportacaoPessoa;
use App\Support\Auditoria;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Manda de novo para a fila uma carga de planilha que falhou ou parou
 * (D5c.1 a D5c.4 da fatia 5c). As linhas prontas não são consultadas de novo.
 */
class ReprocessarCarga
{
    public const ERRO_FILA = 'A fila de processamento não respondeu. Confira o Horizon e o Redis no servidor e clique em Reprocessar.';

    /** Motivo pelo qual a carga não pode ser reprocessada, ou null se pode. */
    public static function motivoParaRecusar(ImportacaoPessoa $importacao): ?string
    {
        return match (true) {
            $importacao->status === StatusImportacao::Concluida => 'A carga já foi concluída. Para consultar de novo, envie a planilha outra vez.',
            $importacao->emAndamento() && ! $importacao->parada() => 'A carga está em andamento. Aguarde alguns minutos.',
            default => null,
        };
    }

    /**
     * @throws CargaNaoReprocessavel
     */
    public function executar(ImportacaoPessoa $importacao): string
    {
        if ($motivo = self::motivoParaRecusar($importacao)) {
            throw new CargaNaoReprocessavel($motivo);
        }

        $importacao->update([
            'status' => $importacao->iniciada_em ? StatusImportacao::Processando : StatusImportacao::Pendente,
            'erro' => null,
            'concluida_em' => null,
            'resumo' => null,
        ]);

        if (! self::despachar($importacao)) {
            throw new CargaNaoReprocessavel(self::ERRO_FILA);
        }

        Auditoria::registrar('planilha-reprocessada', $importacao, [
            'arquivo' => $importacao->nome_original,
            'pendentes' => $importacao->linhas()->pendentes()->count(),
        ]);

        return 'Carga enviada de novo para a fila. A página se atualiza sozinha.';
    }

    /**
     * Libera a trava de job único (D5c.3) e despacha. Se a fila não aceitar, a
     * carga vira Falhou com a mensagem para a tela e o detalhe vai para o log (D5c.4).
     */
    public static function despachar(ImportacaoPessoa $importacao): bool
    {
        $job = new ProcessarImportacaoPessoasJob($importacao->id);

        try {
            // A mesma loja de cache que o PendingDispatch usa para a trava.
            (new UniqueLock(app(Cache::class)))->release($job);

            // O PendingDispatch envia no destrutor, ao fim desta instrução: uma
            // exceção da fila sobe aqui, dentro do try.
            dispatch($job);

            return true;
        } catch (Throwable $e) {
            report($e);

            $importacao->update([
                'status' => StatusImportacao::Falhou,
                'erro' => self::ERRO_FILA,
                'resumo' => $importacao->calcularResumo(),
            ]);

            return false;
        }
    }
}
