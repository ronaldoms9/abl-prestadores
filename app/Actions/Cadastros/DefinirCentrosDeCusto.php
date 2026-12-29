<?php

namespace App\Actions\Cadastros;

use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use App\Models\Obra;
use App\Support\Auditoria;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Define os centros de custo do colaborador a partir de uma data (E1 fatia 7d).
 *
 * - Obras de qualquer empresa, em uso e ativas, sem repetir, de 0,01% a 100% cada.
 *   A obra que o colaborador já tem vale mesmo fora de uso (E1 fatia 7h).
 * - A soma das obras vai até 100%. O que falta vira a linha "Fora do UAU", sem
 *   obra, com a descrição opcional. As linhas de cada vigência somam 100.
 * - Vigência: as linhas que começam na data ou depois são substituídas, e as
 *   vigentes na data são encerradas nela (fim exclusivo: valem até a véspera).
 * - A data não pode ser anterior à admissão nem ao início do rateio vigente hoje.
 * - A obra principal (`colaboradores.obra_id`) é a de maior percentual vigente
 *   hoje entre as obras do sistema (empate: a primeira informada). Rateio que
 *   começa no futuro só troca a principal quando chegar o dia (AtualizarObraPrincipal).
 */
class DefinirCentrosDeCusto
{
    public const TOTAL = 10000;

    /**
     * @param  list<array{obra_id: int|string|null, percentual: int|float|string|null}>  $partes
     */
    public function executar(Colaborador $colaborador, array $partes, CarbonInterface $inicio, ?string $descricaoForaDoUau = null): void
    {
        $inicio = Carbon::parse($inicio->toDateString());
        $normalizadas = $this->validar($colaborador, $partes, $inicio);
        $resto = self::TOTAL - array_sum(array_column($normalizadas, 'bp'));
        $descricao = $resto > 0 ? (trim((string) $descricaoForaDoUau) ?: null) : null;

        if ($descricao !== null && mb_strlen($descricao) > 255) {
            throw ValidationException::withMessages(['descricao' => 'A descrição da parte fora do UAU tem no máximo 255 caracteres.']);
        }

        DB::transaction(function () use ($colaborador, $normalizadas, $inicio, $resto, $descricao) {
            $dia = $inicio->toDateString();

            ColaboradorObra::query()->where('colaborador_id', $colaborador->id)
                ->whereDate('inicio', '>=', $dia)->get()->each->delete();

            ColaboradorObra::query()->where('colaborador_id', $colaborador->id)
                ->whereDate('inicio', '<', $dia)
                ->where(fn ($q) => $q->whereNull('fim')->orWhereDate('fim', '>', $dia))
                ->get()->each->update(['fim' => $dia]);

            foreach ($normalizadas as ['obra_id' => $obraId, 'bp' => $bp]) {
                ColaboradorObra::create([
                    'colaborador_id' => $colaborador->id, 'obra_id' => $obraId,
                    'percentual' => self::percentual($bp), 'inicio' => $dia, 'fim' => null,
                ]);
            }

            if ($resto > 0) {
                ColaboradorObra::create([
                    'colaborador_id' => $colaborador->id, 'obra_id' => null, 'descricao' => $descricao,
                    'percentual' => self::percentual($resto), 'inicio' => $dia, 'fim' => null,
                ]);
            }

            self::atualizarObraPrincipal($colaborador);

            $obras = Obra::with('empresa')->whereIn('id', array_column($normalizadas, 'obra_id'))->get()->keyBy('id');
            Auditoria::registrar('colaborador-centros-de-custo-alterados', $colaborador, array_filter([
                'a_partir_de' => $dia,
                'centros' => array_map(fn ($p) => ColaboradorObra::rotuloDaObra($obras->get($p['obra_id'])).': '.self::percentual($p['bp']).'%', $normalizadas),
                'fora_do_uau' => $resto > 0 ? self::percentual($resto).'%'.($descricao ? ' ('.$descricao.')' : '') : null,
            ]));
        });
    }

    /**
     * Grava em `obra_id` a obra de maior percentual vigente hoje (empate: a primeira
     * informada). Sem obra vigente hoje, mantém a atual. Não gera auditoria própria:
     * a alteração do rateio já registra.
     */
    public static function atualizarObraPrincipal(Colaborador $colaborador): void
    {
        $principal = ColaboradorObra::query()->where('colaborador_id', $colaborador->id)
            ->whereNotNull('obra_id')->vigentesEm(now())
            ->orderByDesc('percentual')->orderBy('id')->value('obra_id');

        if ($principal !== null && $principal !== $colaborador->obra_id) {
            $colaborador->forceFill(['obra_id' => $principal])->saveQuietly();
        }
    }

    /**
     * Com a admissão registrada antes do primeiro rateio, o primeiro rateio passa a
     * começar na admissão, para não haver dias sem centro de custo (D7d.12).
     */
    public static function puxarInicioParaAdmissao(Colaborador $colaborador): void
    {
        if ($colaborador->data_admissao === null) {
            return;
        }

        $primeiro = ColaboradorObra::query()->where('colaborador_id', $colaborador->id)->min('inicio');

        if ($primeiro !== null && $colaborador->data_admissao->toDateString() < substr((string) $primeiro, 0, 10)) {
            ColaboradorObra::query()->where('colaborador_id', $colaborador->id)
                ->whereDate('inicio', substr((string) $primeiro, 0, 10))
                ->get()->each->update(['inicio' => $colaborador->data_admissao->toDateString()]);
        }
    }

    public static function percentual(int $bp): string
    {
        return number_format($bp / 100, 2, '.', '');
    }

    /** @return list<array{obra_id: int, bp: int}> */
    private function validar(Colaborador $colaborador, array $partes, Carbon $inicio): array
    {
        $erro = fn (string $m) => ValidationException::withMessages(['obras' => $m]);

        $partes = array_values(array_filter($partes, fn ($p) => ($p['obra_id'] ?? '') !== '' || ($p['percentual'] ?? '') !== ''));
        if ($partes === []) {
            throw $erro('Informe ao menos uma obra.');
        }

        $normalizadas = [];
        foreach ($partes as $p) {
            $obraId = (int) ($p['obra_id'] ?? 0);
            $texto = str_replace(',', '.', trim((string) ($p['percentual'] ?? '')));

            if ($obraId <= 0) {
                throw $erro('Escolha a obra em todas as linhas.');
            }
            if (! is_numeric($texto)) {
                throw $erro('Informe o percentual de cada obra.');
            }

            $bp = (int) round(((float) $texto) * 100);
            if ($bp <= 0 || $bp > self::TOTAL) {
                throw $erro('O percentual de cada obra fica entre 0,01% e 100%.');
            }
            $normalizadas[] = ['obra_id' => $obraId, 'bp' => $bp];
        }

        if (count(array_unique(array_column($normalizadas, 'obra_id'))) !== count($normalizadas)) {
            throw $erro('Há obra repetida no rateio.');
        }

        if (array_sum(array_column($normalizadas, 'bp')) > self::TOTAL) {
            throw $erro('A soma das obras passa de 100%.');
        }

        $obras = Obra::query()->whereIn('id', array_column($normalizadas, 'obra_id'))->get()->keyBy('id');
        $atuais = ColaboradorObra::query()->where('colaborador_id', $colaborador->id)->vigentesEm(now())->whereNotNull('obra_id')->pluck('obra_id')
            ->push($colaborador->obra_id)->all();
        foreach ($normalizadas as $p) {
            $obra = $obras->get($p['obra_id']);

            if ($obra === null) {
                throw $erro('Obra não encontrada.');
            }
            if (! $obra->ativo) {
                throw $erro('A obra '.$obra->descricao.' está inativa e não pode entrar num rateio novo.');
            }
            if (! $obra->em_uso && ! in_array($obra->id, $atuais, true)) {
                throw $erro('A obra '.$obra->descricao.' não está em uso no sistema.');
            }
        }

        if ($colaborador->data_admissao !== null && $inicio->lt($colaborador->data_admissao)) {
            throw $erro('O rateio não pode começar antes da admissão ('.$colaborador->data_admissao->format('d/m/Y').').');
        }

        $inicioVigente = ColaboradorObra::query()->where('colaborador_id', $colaborador->id)->vigentesEm(now())->max('inicio');
        if ($inicioVigente !== null && $inicio->toDateString() < substr((string) $inicioVigente, 0, 10)) {
            throw $erro('O rateio não pode começar antes do início do rateio vigente ('.Carbon::parse($inicioVigente)->format('d/m/Y').').');
        }

        return $normalizadas;
    }
}
