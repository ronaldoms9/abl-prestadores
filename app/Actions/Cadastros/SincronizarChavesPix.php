<?php

namespace App\Actions\Cadastros;

use App\Models\ChavePix;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Auditoria;
use Illuminate\Support\Facades\DB;

/**
 * Deixa as chaves PIX da pessoa iguais à lista enviada: atualiza as que têm id,
 * cria as novas e exclui as que saíram. Há exatamente uma principal quando
 * existe alguma chave (a primeira, se não for indicada outra).
 */
class SincronizarChavesPix
{
    /**
     * @param  array<int, array<string, mixed>>  $chaves
     * @param  int|string|null  $principal  Posição da chave principal na lista.
     * @return bool  True quando alguma chave foi criada, alterada ou removida.
     */
    public function executar(PessoaFisica|PessoaJuridica $pessoa, array $chaves, int|string|null $principal = null, bool $auditar = true): bool
    {
        $chaves = array_values($chaves);
        $principal = ($principal !== null && isset($chaves[(int) $principal])) ? (int) $principal : 0;

        return DB::transaction(function () use ($pessoa, $chaves, $principal, $auditar) {
            $existentes = $pessoa->chavesPix()->get()->keyBy('id');
            $mantidas = [];
            $alterou = false;

            foreach ($chaves as $posicao => $dados) {
                $atributos = [
                    'tipo' => $dados['tipo'],
                    'chave' => trim((string) $dados['chave']),
                    'principal' => $posicao === $principal,
                    'ativo' => (bool) ($dados['ativo'] ?? true),
                ];

                /** @var ChavePix|null $chave */
                $chave = isset($dados['id']) ? $existentes->get((int) $dados['id']) : null;

                if ($chave) {
                    $chave->fill($atributos);
                    $alterou = $alterou || $chave->isDirty();
                    $chave->save();
                } else {
                    $chave = $pessoa->chavesPix()->create($atributos);
                    $alterou = true;
                }

                $mantidas[] = $chave->id;
            }

            $removidas = $existentes->keys()->diff($mantidas);
            if ($removidas->isNotEmpty()) {
                $pessoa->chavesPix()->whereIn('id', $removidas)->get()->each->delete();
                $alterou = true;
            }

            if ($alterou && $auditar) {
                // Nunca grava a chave PIX na auditoria: só quantas chaves ficaram.
                Auditoria::registrar('pessoa-chaves-pix-alteradas', $pessoa, ['chaves' => count($mantidas)]);
            }

            return $alterou;
        });
    }
}
