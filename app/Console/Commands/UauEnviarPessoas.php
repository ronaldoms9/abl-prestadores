<?php

namespace App\Console\Commands;

use App\Actions\Uau\EnviarPessoa;
use Illuminate\Console\Command;

/**
 * Coloca na fila o envio ao UAU das pessoas pendentes e, com --erros, das que
 * falharam (E2 fatia 4, D4.1). É o passo seguinte a ligar UAU_GRAVAR_PESSOAS.
 * Pessoas em conflito ficam de fora: pedem a escolha do RH na tela.
 */
class UauEnviarPessoas extends Command
{
    protected $signature = 'uau:enviar-pessoas {--erros : Inclui as pessoas com erro no último envio}';

    protected $description = 'Coloca na fila o envio ao UAU das pessoas físicas e jurídicas pendentes';

    public function handle(): int
    {
        if (! EnviarPessoa::habilitada()) {
            $this->warn('A gravação no UAU está desligada (UAU_GRAVAR_PESSOAS=false). Nada foi enviado.');

            return self::SUCCESS;
        }

        $total = EnviarPessoa::enfileirarPendentes((bool) $this->option('erros'));

        $this->info("{$total} pessoa(s) colocada(s) na fila uau. Acompanhe em Integrações.");

        return self::SUCCESS;
    }
}
