<?php

namespace App\Actions\Cadastros;

use App\Models\DadoBancario;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Auditoria;
use Illuminate\Support\Facades\DB;

/**
 * Deixa as contas bancárias da pessoa iguais à lista enviada: atualiza as que
 * têm id, cria as novas e exclui as que saíram. Há exatamente uma principal
 * quando existe alguma conta (a primeira, se não for indicada outra).
 */
class SincronizarDadosBancarios
{
    /**
     * @param  array<int, array<string, mixed>>  $contas
     * @param  int|string|null  $principal  Posição da conta principal na lista.
     * @return bool  True quando alguma conta foi criada, alterada ou removida.
     */
    public function executar(PessoaFisica|PessoaJuridica $pessoa, array $contas, int|string|null $principal = null, bool $auditar = true): bool
    {
        $contas = array_values($contas);
        $principal = ($principal !== null && isset($contas[(int) $principal])) ? (int) $principal : 0;

        return DB::transaction(function () use ($pessoa, $contas, $principal, $auditar) {
            $existentes = $pessoa->dadosBancarios()->get()->keyBy('id');
            $mantidas = [];
            $alterou = false;

            foreach ($contas as $posicao => $dados) {
                $atributos = [
                    'banco' => trim((string) $dados['banco']),
                    'agencia' => trim((string) $dados['agencia']),
                    'conta' => trim((string) $dados['conta']),
                    'tipo' => $dados['tipo'],
                    'principal' => $posicao === $principal,
                ];

                /** @var DadoBancario|null $conta */
                $conta = isset($dados['id']) ? $existentes->get((int) $dados['id']) : null;

                if ($conta) {
                    $conta->fill($atributos);
                    $alterou = $alterou || $conta->isDirty();
                    $conta->save();
                } else {
                    $conta = $pessoa->dadosBancarios()->create($atributos);
                    $alterou = true;
                }

                $mantidas[] = $conta->id;
            }

            $removidas = $existentes->keys()->diff($mantidas);
            if ($removidas->isNotEmpty()) {
                $pessoa->dadosBancarios()->whereIn('id', $removidas)->get()->each->delete();
                $alterou = true;
            }

            if ($alterou && $auditar) {
                // Nunca a conta nem a agência: só quantas contas ficaram.
                Auditoria::registrar('pessoa-dados-bancarios-alterados', $pessoa, ['contas' => count($mantidas)]);
            }

            return $alterou;
        });
    }
}
