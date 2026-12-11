<?php

namespace App\Http\Controllers\Cadastros;

use App\Actions\Cadastros\ResolverConflitoUau;
use App\Actions\Uau\EnviarPessoa;
use App\Enums\EnvioUau;
use App\Http\Controllers\Controller;
use App\Integrations\Uau\Jobs\EnviarPessoaUauJob;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Auditoria;
use DomainException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ações do envio de PF e PJ ao UAU na tela da pessoa (E2 fatia 4): enviar de
 * novo depois de um erro e resolver um conflito. Nenhuma chama o UAU na hora:
 * o envio vai pela fila.
 */
class PessoaUauController extends Controller
{
    public function enviar(string $cadastro, int $id): JsonResponse
    {
        $pessoa = $this->pessoa($cadastro, $id);

        if ($pessoa->uau_envio === EnvioUau::Conflito) {
            return $this->resposta(false, 'Resolva o conflito antes de enviar de novo.', 422);
        }

        EnviarPessoa::marcarPendente($pessoa);
        EnviarPessoaUauJob::dispatch($pessoa->getMorphClass(), $pessoa->id);
        Auditoria::registrar('pessoa-uau-reenviada', $pessoa, [], auth()->user());

        return $this->resposta(true, EnviarPessoa::habilitada()
            ? 'Envio ao UAU colocado na fila.'
            : 'Pessoa marcada como pendente. A gravação no UAU ainda não foi ligada.');
    }

    public function conflito(Request $request, string $cadastro, int $id, ResolverConflitoUau $resolver): JsonResponse
    {
        $dados = $request->validate([
            'lado' => ['required', Rule::in([ResolverConflitoUau::SISTEMA, ResolverConflitoUau::UAU])],
        ]);

        try {
            $resolver->executar($this->pessoa($cadastro, $id), $dados['lado']);
        } catch (DomainException $e) {
            return $this->resposta(false, $e->getMessage(), 422);
        }

        return $this->resposta(true, $dados['lado'] === ResolverConflitoUau::UAU
            ? 'Dados do UAU aplicados na pessoa.'
            : 'Envio ao UAU colocado na fila com os dados do sistema.');
    }

    private function pessoa(string $cadastro, int $id): PessoaFisica|PessoaJuridica
    {
        /** @var class-string<PessoaFisica|PessoaJuridica> $model */
        $model = Relation::getMorphedModel($cadastro);

        return $model::findOrFail($id);
    }

    private function resposta(bool $sucesso, string $mensagem, int $status = 200): JsonResponse
    {
        return response()->json(['success' => $sucesso, 'message' => $mensagem, 'data' => []], $status);
    }
}
