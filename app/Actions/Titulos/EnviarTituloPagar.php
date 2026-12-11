<?php

namespace App\Actions\Titulos;

use App\Enums\StatusTituloPagar;
use App\Integrations\Uau\Data\ProcessoUau;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Integrations\Uau\Mappers\TituloIncompleto;
use App\Integrations\Uau\Mappers\TituloPagarPayload;
use App\Integrations\Uau\UauGateway;
use App\Models\TituloPagar;
use Carbon\CarbonImmutable;

/**
 * Gera o título no UAU (E5 fatia 6, D6.6 a D6.8). Chamada só pelo EnviarTituloPagarUauJob.
 *
 * Se uma tentativa anterior chegou a chamar o GerarProcesso, consulta antes:
 * a resposta pode ter se perdido depois de o UAU gravar. Roda fora de
 * transação, para o rollback não apagar o log das chamadas.
 */
class EnviarTituloPagar
{
    /**
     * O gateway é pedido só depois de conferir a chave, como no EnviarPessoa.
     *
     * @param  (\Closure(): UauGateway)|null  $uau
     */
    public function __construct(private readonly ?\Closure $uau = null)
    {
    }

    /** O cliente real só envia com UAU_ENVIAR_TITULOS ligada; o simulado, sempre (D6.1). */
    public static function habilitado(): bool
    {
        return (bool) config('uau.fake') || (bool) config('uau.enviar_titulos');
    }

    public static function marcarPendente(TituloPagar $titulo): void
    {
        $titulo->forceFill(['status' => StatusTituloPagar::Pendente, 'uau_erro' => null])->save();
    }

    public static function marcarErro(TituloPagar $titulo, string $mensagem): void
    {
        $titulo->forceFill(['status' => StatusTituloPagar::Erro, 'uau_erro' => $mensagem])->save();
    }

    /**
     * @throws UauRejeitou
     * @throws \App\Integrations\Uau\Exceptions\UauIndisponivel
     */
    public function executar(TituloPagar $titulo, int $tentativa = 1): StatusTituloPagar
    {
        if ($titulo->trashed() || $titulo->status === StatusTituloPagar::Enviado) {
            return $titulo->status;
        }

        if (! self::habilitado()) {
            self::marcarPendente($titulo);

            return StatusTituloPagar::Pendente;
        }

        try {
            $corpo = TituloPagarPayload::corpo($titulo);
        } catch (TituloIncompleto $e) {
            self::marcarErro($titulo, $e->getMessage());

            return StatusTituloPagar::Erro;
        }

        $uau = $this->gateway()->comContexto($titulo, $titulo->chave_idempotencia, $tentativa);

        if ($titulo->uau_tentado_em !== null) {
            $existente = $this->jaGerado($uau, $titulo, $corpo);

            if ($existente !== null) {
                return $this->marcarEnviado($titulo, $existente);
            }
        }

        // Gravado antes da chamada: se a resposta se perder, a próxima tentativa consulta primeiro.
        $titulo->forceFill(['uau_tentado_em' => now()])->save();

        return $this->marcarEnviado($titulo, $uau->gerarProcessoPagamento($corpo));
    }

    private function jaGerado(UauGateway $uau, TituloPagar $titulo, array $corpo): ?ProcessoUau
    {
        $desde = CarbonImmutable::parse($titulo->uau_tentado_em)->subDay();
        $vencimento = CarbonImmutable::parse($titulo->vencimento);

        foreach ($uau->processosPagamento($corpo['Empresa'], $corpo['Obra'], $desde, CarbonImmutable::now()) as $processo) {
            if ($processo->correspondeA($corpo['CodigoFornecedor'], (float) $titulo->valor, $vencimento)) {
                return $processo;
            }
        }

        return null;
    }

    private function marcarEnviado(TituloPagar $titulo, ProcessoUau $processo): StatusTituloPagar
    {
        $titulo->forceFill([
            'status' => StatusTituloPagar::Enviado,
            'uau_processo' => (string) $processo->numero,
            'uau_erro' => null,
            'uau_enviado_em' => now(),
        ])->save();

        return StatusTituloPagar::Enviado;
    }

    private function gateway(): UauGateway
    {
        return $this->uau !== null ? ($this->uau)() : app(UauGateway::class);
    }
}
