<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Cadastro do UAU que o administrador escolhe usar no sistema (E1 fatia 7h).
 *
 * em_uso é a escolha feita aqui; ativo é a situação no UAU. Só o que está em uso
 * é sincronizado e aparece nas listas.
 */
trait EscolhidoParaUso
{
    public function scopeEmUso(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('em_uso'), true);
    }

    /** O que pode ser escolhido num cadastro: em uso e ativo no UAU. */
    public function scopeDisponiveis(Builder $query): Builder
    {
        return $query->emUso()->ativos();
    }
}
