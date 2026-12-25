<?php

namespace App\Http\Controllers\Cadastros;

use App\Actions\Cadastros\BuscaPessoaUau;
use App\Http\Controllers\Controller;
use App\Integrations\Uau\Jobs\BuscarPessoaUauJob;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Rules\Cnpj;
use App\Rules\Cpf;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Primeiro passo do cadastro de PF e PJ (E2 fatia 4a): procura o CPF/CNPJ no
 * sistema e, se não achar, no UAU por um job (a tela não chama o UAU, D4a.1).
 */
class BuscaUauController extends Controller
{
    private const TIPOS = [
        'pessoa-fisica' => ['documento' => 'CPF', 'digitos' => 11],
        'pessoa-juridica' => ['documento' => 'CNPJ', 'digitos' => 14],
    ];

    public function form(string $cadastro)
    {
        $tipo = $cadastro;
        return view('cadastros.busca-uau', [
            'tipo' => $tipo,
            'rotulo' => self::TIPOS[$tipo]['documento'],
            'titulo' => $tipo === 'pessoa-fisica' ? 'Nova pessoa física' : 'Nova pessoa jurídica',
        ]);
    }

    public function iniciar(Request $request, string $cadastro): JsonResponse
    {
        $tipo = $cadastro;
        $rotulo = self::TIPOS[$tipo]['documento'];
        $documento = Documento::digitos((string) $request->input('documento')) ?? '';
        $valido = $tipo === 'pessoa-fisica' ? Cpf::valido($documento) : Cnpj::valido($documento);

        if (! $valido) {
            return $this->erro("Informe um {$rotulo} válido.");
        }

        $local = BuscaPessoaUau::local($documento);

        if ($local?->trashed()) {
            return $this->erro("Este {$rotulo} é de um cadastro excluído. Peça ao administrador para restaurá-lo.");
        }

        if ($local !== null) {
            return response()->json([
                'success' => true,
                'situacao' => 'local',
                'mensagem' => "Este {$rotulo} já está cadastrado no sistema.",
            ] + $this->destino($tipo, $local));
        }

        $chave = BuscaPessoaUau::iniciar((int) $request->user()->id, $tipo, $documento);
        BuscarPessoaUauJob::dispatch($chave, $documento);

        return response()->json([
            'success' => true,
            'situacao' => BuscaPessoaUau::CONSULTANDO,
            'acompanhar' => route('busca-uau.resultado', $chave),
            // Para a tela oferecer o cadastro se desistir de esperar (D4a.6).
            'novo' => route("{$tipo}.form", ['documento' => $documento, 'uau' => 'falha']),
        ]);
    }

    public function resultado(Request $request, string $chave): JsonResponse
    {
        $busca = BuscaPessoaUau::ler($chave);
        abort_if($busca === null || $busca['usuario'] !== (int) $request->user()->id, 404);

        $tipo = $busca['tipo'];
        $rotulo = self::TIPOS[$tipo]['documento'];
        $novo = fn (string $motivo) => route("{$tipo}.form", ['documento' => $busca['documento'], 'uau' => $motivo]);

        // array_merge: a parte da situação pode corrigir a própria situação (pessoa sumiu).
        return response()->json(array_merge(['success' => true, 'situacao' => $busca['situacao']], match ($busca['situacao']) {
            BuscaPessoaUau::ENCONTRADA => $this->encontrada($tipo, $busca),
            BuscaPessoaUau::NAO_ENCONTRADA => [
                'mensagem' => "{$rotulo} não encontrado no UAU. Preencha o cadastro.",
                'url' => $novo('nao_encontrada'),
                'modal' => true,
            ],
            BuscaPessoaUau::FALHA => [
                'mensagem' => ($busca['mensagem'] ?? 'A consulta ao UAU falhou.').' Tente de novo ou cadastre mesmo assim, conferindo antes no UAU para não duplicar a pessoa.',
                'url' => $novo('falha'),
                'modal' => true,
            ],
            default => [],
        }));
    }

    /** @param  array<string, mixed>  $busca */
    private function encontrada(string $tipo, array $busca): array
    {
        $model = $tipo === 'pessoa-fisica' ? PessoaFisica::class : PessoaJuridica::class;
        $pessoa = $model::find($busca['pessoa']);

        if ($pessoa === null) {
            return ['situacao' => BuscaPessoaUau::FALHA, 'mensagem' => 'A pessoa encontrada não está mais disponível. Busque de novo.'];
        }

        $mensagem = $pessoa->uau_codigo ? 'Encontrada no UAU e trazida para o sistema.' : 'Já está cadastrada no sistema.';
        if (! empty($busca['inativa'])) {
            $mensagem .= ' Atenção: a pessoa está inativa no UAU.';
        }

        return ['mensagem' => $mensagem] + $this->destino($tipo, $pessoa);
    }

    /** Edição, para quem pode editar; senão, o detalhe da pessoa. */
    private function destino(string $tipo, PessoaFisica|PessoaJuridica $pessoa): array
    {
        return auth()->user()->can('pessoa-edit')
            ? ['url' => route("{$tipo}.form", $pessoa->id), 'modal' => true]
            : ['url' => route("{$tipo}.show", $pessoa->id), 'modal' => false];
    }

    private function erro(string $mensagem): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $mensagem], 422);
    }
}
