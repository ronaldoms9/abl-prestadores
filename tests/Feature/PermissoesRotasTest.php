<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Colaborador;
use App\Models\ColaboradorEquipe;
use App\Models\Empresa;
use App\Models\Equipe;
use App\Models\EquipeGestor;
use App\Models\ImportacaoPessoa;
use App\Models\IntegracaoLog;
use App\Models\Obra;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Models\User;
use App\Role;
use App\Support\Auditoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Cada rota protegida recusa quem não tem a permissão e aceita quem tem.
 * O perfil do usuário tem nome aleatório (usuarioCom), o que prova que
 * nenhuma checagem depende do nome do perfil. Novas rotas: só acrescentar
 * linhas ao provider.
 */
class PermissoesRotasTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [método, rota (nome ou URI), parâmetros, permissão, status com a permissão].
     * Parâmetros com ":" (':usuario', ':perfil', ':registro', ':importacao', ':integracao', ':pessoa-fisica'...) viram ids criados no teste.
     * Nas rotas de escrita sem dados válidos, basta não ser 403 (null).
     */
    public static function rotas(): array
    {
        return [
            'user.index' => ['GET', 'user.index', [], 'user-list', 200],
            'user.form (criar)' => ['GET', 'user.form', [], 'user-create', 200],
            'user.form (editar)' => ['GET', 'user.form', [':usuario'], 'user-edit', 200],
            'user.store (criar)' => ['POST', 'user.store', [], 'user-create', null],
            'user.store (editar)' => ['POST', 'user.store', [':usuario'], 'user-edit', null],
            'user.delete' => ['DELETE', 'user.delete', [':usuario'], 'user-delete', 201],

            'grupo.index' => ['GET', 'grupo.index', [], 'grupo-list', 200],
            'grupo.form (criar)' => ['GET', 'grupo.form', [], 'grupo-create', 200],
            'grupo.form (editar)' => ['GET', 'grupo.form', [':perfil'], 'grupo-edit', 200],
            'grupo.store (criar)' => ['POST', 'grupo.store', [], 'grupo-create', null],
            'grupo.store (editar)' => ['POST', 'grupo.store', [':perfil'], 'grupo-edit', null],
            'grupo.delete' => ['DELETE', 'grupo.delete', [':perfil'], 'grupo-delete', 201],

            'auditoria.index' => ['GET', 'auditoria.index', [], 'auditoria-list', 200],
            'auditoria.show' => ['GET', 'auditoria.show', [':registro'], 'auditoria-list', 200],

            'pessoa.index' => ['GET', 'pessoa.index', [], 'pessoa-list', 200],
            'pessoa-fisica.index' => ['GET', 'pessoa-fisica.index', [], 'pessoa-list', 302],
            'pessoa-fisica.show' => ['GET', 'pessoa-fisica.show', [':pessoa-fisica'], 'pessoa-list', 200],
            'pessoa-juridica.index' => ['GET', 'pessoa-juridica.index', [], 'pessoa-list', 302],
            'pessoa-juridica.show' => ['GET', 'pessoa-juridica.show', [':pessoa-juridica'], 'pessoa-list', 200],
            'pessoa-fisica.form (criar)' => ['GET', 'pessoa-fisica.form', [], 'pessoa-create', 200],
            'pessoa-fisica.form (editar)' => ['GET', 'pessoa-fisica.form', [':pessoa-fisica'], 'pessoa-edit', 200],
            'pessoa-fisica.store (criar)' => ['POST', 'pessoa-fisica.store', [], 'pessoa-create', null],
            'pessoa-fisica.store (editar)' => ['POST', 'pessoa-fisica.store', [':pessoa-fisica'], 'pessoa-edit', null],
            'pessoa-fisica.buscar' => ['GET', 'pessoa-fisica.buscar', [], 'pessoa-edit', 200],
            'pessoa-juridica.form (criar)' => ['GET', 'pessoa-juridica.form', [], 'pessoa-create', 200],
            'pessoa-juridica.form (editar)' => ['GET', 'pessoa-juridica.form', [':pessoa-juridica'], 'pessoa-edit', 200],
            'pessoa-juridica.store (criar)' => ['POST', 'pessoa-juridica.store', [], 'pessoa-create', null],
            'pessoa-juridica.store (editar)' => ['POST', 'pessoa-juridica.store', [':pessoa-juridica'], 'pessoa-edit', null],
            'cargo.index' => ['GET', 'cargo.index', [], 'cargo-list', 200],
            'cargo.form (criar)' => ['GET', 'cargo.form', [], 'cargo-create', 200],
            'cargo.form (editar)' => ['GET', 'cargo.form', [':cargo'], 'cargo-edit', 200],
            'cargo.store (criar)' => ['POST', 'cargo.store', [], 'cargo-create', null],
            'cargo.store (editar)' => ['POST', 'cargo.store', [':cargo'], 'cargo-edit', null],
            'cargo.delete' => ['DELETE', 'cargo.delete', [':cargo'], 'cargo-edit', 201],
            'colaborador.index' => ['GET', 'colaborador.index', [], 'colaborador-list', 200],
            'colaborador.show' => ['GET', 'colaborador.show', [':colaborador'], 'colaborador-list', 200],
            'colaborador.form (criar)' => ['GET', 'colaborador.form', [], 'colaborador-create', 200],
            'colaborador.form (editar)' => ['GET', 'colaborador.form', [':colaborador'], 'colaborador-edit', 200],
            'colaborador.store (criar)' => ['POST', 'colaborador.store', [], 'colaborador-create', null],
            'colaborador.store (editar)' => ['POST', 'colaborador.store', [':colaborador'], 'colaborador-edit', null],
            'colaborador.sugestoes' => ['GET', 'colaborador.sugestoes', [], 'colaborador-create', 200],
            'colaborador.equipe.store' => ['POST', 'colaborador.equipe.store', [':colaborador'], 'colaborador-edit', null],
            'colaborador.centros-de-custo.store' => ['POST', 'colaborador.centros-de-custo.store', [':colaborador'], 'colaborador-edit', 422],
            'colaborador.equipe.encerrar' => ['POST', 'colaborador.equipe.encerrar', [':vinculo-equipe'], 'colaborador-edit', null],
            'pessoa-juridica.buscar' => ['GET', 'pessoa-juridica.buscar', [], 'colaborador-create', 200],
            'cargo.index' => ['GET', 'cargo.index', [], 'cargo-list', 200],
            'cargo.form (criar)' => ['GET', 'cargo.form', [], 'cargo-create', 200],
            'cargo.form (editar)' => ['GET', 'cargo.form', [':cargo'], 'cargo-edit', 200],
            'cargo.store (criar)' => ['POST', 'cargo.store', [], 'cargo-create', null],
            'cargo.store (editar)' => ['POST', 'cargo.store', [':cargo'], 'cargo-edit', null],
            'cargo.delete' => ['DELETE', 'cargo.delete', [':cargo'], 'cargo-edit', 201],
            'remuneracao.definir' => ['POST', 'remuneracao.definir', [':colaborador'], 'remuneracao-reajustar', null],
            'remuneracao.reajustar' => ['POST', 'remuneracao.reajustar', [':colaborador'], 'remuneracao-reajustar', null],
            'reajuste.lote' => ['GET', 'reajuste.lote', [], 'remuneracao-reajustar', 200],
            'reajuste.lote.previa' => ['POST', 'reajuste.lote.previa', [], 'remuneracao-reajustar', null],
            'reajuste.lote.aplicar' => ['POST', 'reajuste.lote.aplicar', [], 'remuneracao-reajustar', null],
            'colaborador.beneficio.store' => ['POST', 'colaborador.beneficio.store', [':colaborador'], 'colaborador-beneficio-edit', null],
            'colaborador.beneficio.encerrar' => ['POST', 'colaborador.beneficio.encerrar', [':vinculo-beneficio'], 'colaborador-beneficio-edit', null],
            'desligamento.form' => ['GET', 'desligamento.form', [':colaborador'], 'colaborador-desligar', 200],
            'desligamento.previa' => ['GET', 'desligamento.previa', [':colaborador'], 'colaborador-desligar', null],
            'desligamento.store' => ['POST', 'desligamento.store', [':colaborador'], 'colaborador-desligar', null],
            'admissao.iniciar' => ['POST', 'admissao.iniciar', [':colaborador'], 'admissao-gerir', null],
            'admissao.concluir' => ['POST', 'admissao.concluir', [':colaborador'], 'admissao-gerir', null],
            'admissao.marcar' => ['POST', 'admissao.marcar', [':linha-admissao'], 'admissao-gerir', null],
            'admissao-item.index' => ['GET', 'admissao-item.index', [], 'admissao-gerir', 200],
            'admissao-item.form (criar)' => ['GET', 'admissao-item.form', [], 'admissao-gerir', 200],
            'admissao-item.form (editar)' => ['GET', 'admissao-item.form', [':item-admissao'], 'admissao-gerir', 200],
            'admissao-item.store' => ['POST', 'admissao-item.store', [], 'admissao-gerir', null],
            'admissao-item.delete' => ['DELETE', 'admissao-item.delete', [':item-admissao'], 'admissao-gerir', 201],
            'aditivo.pendentes' => ['GET', 'aditivo.pendentes', [], 'contrato-gerar', 200],
            'aditivo.pendentes.gerar' => ['POST', 'aditivo.pendentes.gerar', [], 'contrato-gerar', null],
            'contrato.store' => ['POST', 'contrato.store', [':colaborador'], 'contrato-gerar', null],
            'contrato.previa' => ['GET', 'contrato.previa', [':contrato'], 'contrato-list', 200],
            'contrato.gerar' => ['POST', 'contrato.gerar', [':contrato'], 'contrato-gerar', null],
            'contrato.cancelar' => ['DELETE', 'contrato.cancelar', [':contrato'], 'contrato-gerar', 201],
            'contrato.renovar' => ['POST', 'contrato.renovar', [':contrato'], 'contrato-gerar', null],
            'contrato.pdf.regerar' => ['POST', 'contrato.pdf.regerar', [':contrato'], 'contrato-gerar', null],
            'contrato.pdf' => ['GET', 'contrato.pdf', [':contrato'], 'contrato-list', 404],
            'contrato.assinado' => ['POST', 'contrato.assinado', [':contrato'], 'contrato-assinar', null],
            'contrato.assinado.baixar' => ['GET', 'contrato.assinado.baixar', [':contrato'], 'contrato-list', 404],
            'contrato-modelo.index' => ['GET', 'contrato-modelo.index', [], 'contrato-modelo-gerir', 200],
            'contrato-modelo.form (criar)' => ['GET', 'contrato-modelo.form', [], 'contrato-modelo-gerir', 200],
            'contrato-modelo.form (editar)' => ['GET', 'contrato-modelo.form', [':contrato-modelo'], 'contrato-modelo-gerir', 200],
            'contrato-modelo.store' => ['POST', 'contrato-modelo.store', [], 'contrato-modelo-gerir', null],
            'contrato-modelo.previa' => ['POST', 'contrato-modelo.previa', [], 'contrato-modelo-gerir', null],
            'contrato-modelo.delete' => ['DELETE', 'contrato-modelo.delete', [':contrato-modelo'], 'contrato-modelo-gerir', 201],
            'beneficio.index' => ['GET', 'beneficio.index', [], 'beneficio-list', 200],
            'beneficio.valores' => ['GET', 'beneficio.valores', [':beneficio'], 'beneficio-list', 200],
            'beneficio.form (criar)' => ['GET', 'beneficio.form', [], 'beneficio-gerir', 200],
            'beneficio.form (editar)' => ['GET', 'beneficio.form', [':beneficio'], 'beneficio-gerir', 200],
            'beneficio.store' => ['POST', 'beneficio.store', [], 'beneficio-gerir', null],
            'beneficio.delete' => ['DELETE', 'beneficio.delete', [':beneficio'], 'beneficio-gerir', 201],
            'beneficio.valor.store' => ['POST', 'beneficio.valor.store', [':beneficio'], 'beneficio-gerir', null],
            'reajuste.beneficios' => ['GET', 'reajuste.beneficios', [], 'beneficio-gerir', 200],
            'reajuste.beneficios.previa' => ['POST', 'reajuste.beneficios.previa', [], 'beneficio-gerir', null],
            'reajuste.beneficios.aplicar' => ['POST', 'reajuste.beneficios.aplicar', [], 'beneficio-gerir', null],
            'documento.store' => ['POST', 'documento.store', ['pessoa-fisica', ':pessoa-fisica'], 'documento-edit', null],
            'documento.baixar' => ['GET', 'documento.baixar', [':documento'], 'documento-list', 404],
            'documento.excluir' => ['DELETE', 'documento.excluir', [':documento'], 'documento-edit', 201],
            'documento-tipo.index' => ['GET', 'documento-tipo.index', [], 'documento-tipo-gerir', 200],
            'documento-tipo.form (criar)' => ['GET', 'documento-tipo.form', [], 'documento-tipo-gerir', 200],
            'documento-tipo.form (editar)' => ['GET', 'documento-tipo.form', [':documento-tipo'], 'documento-tipo-gerir', 200],
            'documento-tipo.store' => ['POST', 'documento-tipo.store', [], 'documento-tipo-gerir', null],
            'documento-tipo.delete' => ['DELETE', 'documento-tipo.delete', [':documento-tipo'], 'documento-tipo-gerir', 201],
            'qualificacao.pendentes' => ['GET', 'qualificacao.pendentes', [], 'qualificacao-list', 200],
            'qualificacao.certificado' => ['GET', 'qualificacao.certificado', [':qualificacao'], 'qualificacao-list', 404],
            'qualificacao.registrar' => ['POST', 'qualificacao.registrar', [':colaborador'], 'qualificacao-edit', null],
            'qualificacao.excluir' => ['DELETE', 'qualificacao.excluir', [':qualificacao'], 'qualificacao-edit', 201],
            'qualificacao-tipo.index' => ['GET', 'qualificacao-tipo.index', [], 'qualificacao-tipo-gerir', 200],
            'qualificacao-tipo.form (criar)' => ['GET', 'qualificacao-tipo.form', [], 'qualificacao-tipo-gerir', 200],
            'qualificacao-tipo.form (editar)' => ['GET', 'qualificacao-tipo.form', [':qualificacao-tipo'], 'qualificacao-tipo-gerir', 200],
            'qualificacao-tipo.store' => ['POST', 'qualificacao-tipo.store', [], 'qualificacao-tipo-gerir', null],
            'qualificacao-tipo.delete' => ['DELETE', 'qualificacao-tipo.delete', [':qualificacao-tipo'], 'qualificacao-tipo-gerir', 201],
            'qualificacao.matriz' => ['GET', 'qualificacao.matriz', [], 'qualificacao-tipo-gerir', 200],
            'qualificacao.matriz.salvar' => ['POST', 'qualificacao.matriz.salvar', [], 'qualificacao-tipo-gerir', null],
            'equipe.index' => ['GET', 'equipe.index', [], 'equipe-list', 200],
            'equipe.show' => ['GET', 'equipe.show', [':equipe'], 'equipe-list', 200],
            'equipe.form (criar)' => ['GET', 'equipe.form', [], 'equipe-create', 200],
            'equipe.form (editar)' => ['GET', 'equipe.form', [':equipe'], 'equipe-edit', 200],
            'equipe.store (criar)' => ['POST', 'equipe.store', [], 'equipe-create', null],
            'equipe.store (editar)' => ['POST', 'equipe.store', [':equipe'], 'equipe-edit', null],
            'equipe.delete' => ['DELETE', 'equipe.delete', [':equipe'], 'equipe-edit', 201],
            'equipe.gestor.store' => ['POST', 'equipe.gestor.store', [':equipe'], 'equipe-edit', null],
            'equipe.gestor.encerrar' => ['POST', 'equipe.gestor.encerrar', [':gestor'], 'equipe-edit', null],
            'pessoa-juridica.consultar-cnpj' => ['GET', 'pessoa-juridica.consultar-cnpj', [], 'pessoa-create', null],
            'busca-uau.form' => ['GET', 'busca-uau.form', ['pessoa-fisica'], 'pessoa-create', 200],
            'busca-uau.iniciar' => ['POST', 'busca-uau.iniciar', ['pessoa-juridica'], 'pessoa-create', null],
            'busca-uau.resultado' => ['GET', 'busca-uau.resultado', ['9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d'], 'pessoa-create', 404],
            'pessoa-uau.enviar' => ['POST', 'pessoa-uau.enviar', ['pessoa-fisica', ':pessoa-fisica'], 'pessoa-edit', 200],
            'pessoa-uau.conflito' => ['POST', 'pessoa-uau.conflito', ['pessoa-juridica', ':pessoa-juridica'], 'pessoa-edit', 422],
            'empresa-escolha.index' => ['GET', 'empresa-escolha.index', [], 'empresa-obra-escolher', 200],
            'empresa-escolha.lista' => ['GET', 'empresa-escolha.lista', [], 'empresa-obra-escolher', 200],
            'empresa-escolha.atualizar' => ['POST', 'empresa-escolha.atualizar', [], 'empresa-obra-escolher', 200],
            'empresa-escolha.empresa' => ['POST', 'empresa-escolha.empresa', [1], 'empresa-obra-escolher', 422],
            'empresa-escolha.obras' => ['GET', 'empresa-escolha.obras', [1], 'empresa-obra-escolher', 404],
            'empresa-escolha.obras.store' => ['POST', 'empresa-escolha.obras.store', [1], 'empresa-obra-escolher', 422],
            'empresa.index' => ['GET', 'empresa.index', [], 'empresa-list', 200],
            'empresa.show' => ['GET', 'empresa.show', [':empresa'], 'empresa-list', 200],
            'obra.index' => ['GET', 'obra.index', [], 'obra-list', 200],
            'obra.show' => ['GET', 'obra.show', [':obra'], 'obra-list', 200],

            'importacao-pessoa.index' => ['GET', 'importacao-pessoa.index', [], 'pessoa-importar', 200],
            'importacao-pessoa.modelo' => ['GET', 'importacao-pessoa.modelo', [], 'pessoa-importar', 200],
            'importacao-pessoa.store' => ['POST', 'importacao-pessoa.store', [], 'pessoa-importar', null],
            'importacao-pessoa.show' => ['GET', 'importacao-pessoa.show', [':importacao'], 'pessoa-importar', 200],
            'importacao-pessoa.reprocessar' => ['POST', 'importacao-pessoa.reprocessar', [':importacao'], 'pessoa-importar', null],

            'integracao.index' => ['GET', 'integracao.index', [], 'integracao-list', 200],
            'integracao.show' => ['GET', 'integracao.show', [':integracao'], 'integracao-list', 200],
            'integracao.reprocessar' => ['POST', 'integracao.reprocessar', [':integracao'], 'integracao-reenviar', null],
            'integracao.sincronizar' => ['POST', 'integracao.sincronizar', [], 'integracao-sincronizar', null],
            'uau-depara.index' => ['GET', 'uau-depara.index', [], 'uau-depara-editar', 200],
            'uau-depara.store' => ['POST', 'uau-depara.store', [], 'uau-depara-editar', null],
            'uau-depara.destroy' => ['DELETE', 'uau-depara.destroy', [':depara'], 'uau-depara-editar', null],
            'titulo-pagar.enviar' => ['POST', 'titulo-pagar.enviar', [':titulo'], 'nota-decidir', 200],

            'horizon' => ['GET', '/horizon', [], 'horizon-acessar', 200],
        ];
    }

    #[DataProvider('rotas')]
    public function test_sem_a_permissao_recebe_403(string $metodo, string $rota, array $parametros, string $permissao, ?int $status): void
    {
        $outras = array_values(array_diff(
            ['user-list', 'user-create', 'user-edit', 'user-delete', 'grupo-list', 'grupo-create', 'grupo-edit', 'grupo-delete', 'auditoria-list', 'horizon-acessar', 'pessoa-importar', 'integracao-list', 'integracao-reenviar', 'integracao-sincronizar', 'pessoa-list', 'pessoa-create', 'pessoa-edit', 'empresa-list', 'obra-list', 'equipe-list', 'equipe-create', 'equipe-edit', 'colaborador-list', 'colaborador-create', 'colaborador-edit', 'cargo-list', 'cargo-create', 'cargo-edit', 'remuneracao-list', 'remuneracao-reajustar', 'documento-list', 'documento-edit', 'documento-tipo-gerir', 'qualificacao-list', 'qualificacao-edit', 'qualificacao-tipo-gerir', 'beneficio-list', 'beneficio-gerir', 'colaborador-beneficio-edit', 'contrato-list', 'contrato-gerar', 'contrato-assinar', 'contrato-modelo-gerir', 'admissao-gerir', 'colaborador-desligar', 'ferias-list', 'ferias-solicitar', 'ferias-aprovar-rh', 'ferias-aprovar-qualquer', 'ferias-niveis-configurar'],
            $this->permissoesQueLiberam($rota, $permissao),
        ));

        $this->actingAs($this->usuarioCom(...$outras))
            ->json($metodo, $this->url($rota, $parametros))
            ->assertForbidden();
    }

    #[DataProvider('rotas')]
    public function test_com_a_permissao_acessa(string $metodo, string $rota, array $parametros, string $permissao, ?int $status): void
    {
        $resposta = $this->actingAs($this->usuarioCom($permissao))
            ->json($metodo, $this->url($rota, $parametros));

        $status === null
            ? $this->assertNotSame(403, $resposta->status())
            : $resposta->assertStatus($status);
    }

    /** Permissões alternativas que também liberam a rota (ex.: form aceita criar ou editar). */
    private function permissoesQueLiberam(string $rota, string $permissao): array
    {
        return match ($rota) {
            'user.form', 'user.store' => ['user-create', 'user-edit'],
            'grupo.form', 'grupo.store' => ['grupo-create', 'grupo-edit'],
            'pessoa-fisica.buscar' => ['pessoa-create', 'pessoa-edit', 'colaborador-create', 'colaborador-edit'],
            'pessoa-fisica.form', 'pessoa-fisica.store',
            'pessoa-juridica.form', 'pessoa-juridica.store', 'pessoa-juridica.consultar-cnpj' => ['pessoa-create', 'pessoa-edit'],
            'equipe.form', 'equipe.store' => ['equipe-create', 'equipe-edit'],
            'cargo.form', 'cargo.store' => ['cargo-create', 'cargo-edit'],
            'colaborador.form', 'colaborador.store', 'colaborador.sugestoes' => ['colaborador-create', 'colaborador-edit'],
            'pessoa-juridica.buscar' => ['colaborador-create', 'colaborador-edit', 'pessoa-create', 'pessoa-edit'],
            default => [$permissao],
        };
    }

    private function url(string $rota, array $parametros): string
    {
        $parametros = array_map(fn ($valor) => match ($valor) {
            ':usuario' => User::factory()->create()->id,
            ':perfil' => Role::create(['name' => 'alvo-'.uniqid(), 'display_name' => 'Alvo'])->id,
            ':registro' => $this->registroDeAuditoria(),
            ':importacao' => ImportacaoPessoa::factory()->create()->id,
            ':integracao' => IntegracaoLog::factory()->erro()->create()->id,
            ':pessoa-fisica' => PessoaFisica::factory()->create()->id,
            ':pessoa-juridica' => PessoaJuridica::factory()->create()->id,
            ':colaborador' => Colaborador::factory()->create()->id,
            ':vinculo-equipe' => ColaboradorEquipe::factory()->create()->id,
            ':qualificacao' => \App\Models\ColaboradorQualificacao::factory()->create()->id,
            ':qualificacao-tipo' => \App\Models\QualificacaoTipo::factory()->create()->id,
            ':documento' => \App\Models\Documento::factory()->create()->id,
            ':documento-tipo' => \App\Models\DocumentoTipo::factory()->create()->id,
            ':cargo' => \App\Models\Cargo::factory()->create()->id,
            ':vinculo-beneficio' => \App\Models\ColaboradorBeneficio::factory()->create()->id,
            ':linha-admissao' => \App\Models\AdmissaoChecklist::factory()->create()->id,
            ':item-admissao' => \App\Models\AdmissaoChecklistItem::factory()->create()->id,
            ':contrato' => \App\Models\Contrato::factory()->create()->id,
            ':contrato-modelo' => \App\Models\ContratoModelo::factory()->create()->id,
            ':beneficio' => \App\Models\Beneficio::factory()->create()->id,
            ':equipe' => Equipe::factory()->create()->id,
            ':cargo' => Cargo::factory()->create()->id,
            ':gestor' => EquipeGestor::factory()->create()->id,
            ':empresa' => Empresa::factory()->create()->id,
            ':obra' => Obra::factory()->create()->id,
            ':depara' => \App\Models\UauMapeamento::create(['tipo' => 'titulo-insumo', 'chave_local' => '*', 'codigo_uau' => 'X'])->id,
            ':titulo' => \App\Models\TituloPagar::factory()->create()->id,
            default => $valor,
        }, $parametros);

        return str_starts_with($rota, '/') ? $rota : route($rota, $parametros);
    }

    private function registroDeAuditoria(): int
    {
        Auditoria::registrar('login-falhou', dados: ['email' => 'alguem@example.com']);

        return Activity::latest('id')->value('id');
    }
}
