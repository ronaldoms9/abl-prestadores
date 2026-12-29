<?php

namespace App\Actions\Uau;

use App\Integrations\Uau\Data\ObraUau;
use App\Integrations\Uau\Mappers\ObraMapper;
use App\Integrations\Uau\UauGateway;
use App\Models\Empresa;
use App\Models\Obra;
use Illuminate\Support\Facades\DB;

/**
 * Atualiza com os dados do UAU as obras em uso (D5.2 a D5.5 da fatia 5 e E1 fatia 7h).
 *
 * - Só as em uso: não cria obra. Quem inclui é a tela de escolha (D7h.4).
 *   Sem nenhuma em uso, não chama o UAU.
 * - Chave: (empresa_id, uau_codigo); o mesmo código existe em empresas diferentes.
 * - Inativa só as obras das empresas que vieram na lista: uma empresa que não
 *   veio não tem as obras desativadas por engano.
 * - Lista vazia ou que desativaria demais lança ImportacaoSuspensa sem gravar.
 */
class ImportarObras
{
    public function __construct(private readonly UauGateway $uau)
    {
    }

    public function executar(int $tentativa = 1): ResumoImportacao
    {
        if (! Obra::withTrashed()->emUso()->exists()) {
            return new ResumoImportacao();
        }

        $obrasUau = $this->uau->comContexto(tentativa: $tentativa)->obrasAtivas();

        $empresas = Empresa::withTrashed()->get()->keyBy(fn (Empresa $empresa) => (int) $empresa->uau_codigo);

        // Obra de empresa que nunca foi escolhida não interessa aqui.
        $conhecidas = collect($obrasUau)->filter(fn (ObraUau $obra) => $empresas->has($obra->empresaCodigo));

        $chaves = $conhecidas
            ->map(fn (ObraUau $obra) => self::chave($empresas->get($obra->empresaCodigo)->getKey(), $obra->codigo))
            ->all();
        $empresasNaLista = $conhecidas
            ->map(fn (ObraUau $obra) => $empresas->get($obra->empresaCodigo)->getKey())
            ->unique()->values()->all();

        $aInativar = Obra::disponiveis()->whereIn('empresa_id', $empresasNaLista)->get(['id', 'empresa_id', 'uau_codigo'])
            ->reject(fn (Obra $obra) => in_array(self::chave($obra->empresa_id, $obra->uau_codigo), $chaves, true))
            ->modelKeys();

        ImportacaoSuspensa::verificar('obras', count($obrasUau), Obra::disponiveis()->count(), count($aInativar));

        return DB::transaction(function () use ($conhecidas, $empresas, $aInativar) {
            $locais = Obra::withTrashed()->emUso()->get()->keyBy(fn (Obra $obra) => self::chave($obra->empresa_id, $obra->uau_codigo));
            $atualizadas = $reativadas = 0;

            foreach ($conhecidas as $obraUau) {
                $empresa = $empresas->get($obraUau->empresaCodigo);
                $obra = $locais->get(self::chave($empresa->getKey(), $obraUau->codigo));

                if ($obra === null) {
                    continue;
                }

                match (Upsert::gravar($obra, ObraMapper::atributos($obraUau, $empresa))) {
                    Upsert::REATIVADA => $reativadas++,
                    Upsert::ATUALIZADA => $atualizadas++,
                    Upsert::SEM_MUDANCA => null,
                };
            }

            $inativadas = Upsert::inativar(Obra::class, $aInativar);

            return new ResumoImportacao(atualizadas: $atualizadas, reativadas: $reativadas, inativadas: $inativadas);
        });
    }

    private static function chave(int|string $empresaId, string $codigo): string
    {
        return $empresaId.'|'.$codigo;
    }
}
