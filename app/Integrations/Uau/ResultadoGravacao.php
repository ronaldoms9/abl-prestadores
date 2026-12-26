<?php

namespace App\Integrations\Uau;

use App\Integrations\Uau\Exceptions\UauRejeitou;
use InvalidArgumentException;

/**
 * Lê a resposta 200 de Pessoas/GravarPessoa: {CodigoPessoa, Sucesso, Mensagem, CampoValidado, Tipo}.
 *
 * Usado pelo cliente real e pelo simulado, para os dois tratarem igual um
 * "Sucesso: false", que vem com HTTP 200.
 */
final class ResultadoGravacao
{
    /**
     * @throws UauRejeitou com Sucesso false (o cliente grava o log e completa o status)
     * @throws InvalidArgumentException fora do formato esperado
     */
    public static function codigo(mixed $json): int
    {
        $linha = RespostaUau::objeto($json)
            ?? throw new InvalidArgumentException('era esperado o resultado da gravação');

        $sucesso = RespostaUau::valor($linha, 'Sucesso');

        if ($sucesso === false || $sucesso === 0 || $sucesso === 'false') {
            $mensagem = trim((string) RespostaUau::valor($linha, 'Mensagem'));
            $campo = trim((string) RespostaUau::valor($linha, 'CampoValidado'));

            throw new UauRejeitou(trim(($mensagem !== '' ? $mensagem : 'O UAU recusou a gravação da pessoa.')
                .($campo !== '' ? " (campo: {$campo})" : '')));
        }

        $codigo = RespostaUau::valor($linha, 'CodigoPessoa');

        if (! is_numeric($codigo) || (int) $codigo <= 0) {
            throw new InvalidArgumentException('o UAU não devolveu o código da pessoa');
        }

        return (int) $codigo;
    }
}
