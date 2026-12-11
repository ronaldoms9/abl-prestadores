<?php

namespace Tests\Feature\Titulos;

use App\Enums\StatusTituloPagar;
use App\Integrations\Uau\Jobs\EnviarTituloPagarUauJob;
use App\Integrations\Uau\Mappers\TituloPagarPayload;
use App\Models\Obra;
use App\Models\TituloPagar;
use App\Models\UauMapeamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Títulos na tela da nota, reenvio e tela do de-para (E5 fatia 6, D6.7 e D6.10). */
class TitulosTelasTest extends TestCase
{
    use RefreshDatabase;

    public function test_nota_mostra_os_titulos_com_situacao_processo_e_erro(): void
    {
        $obra = Obra::factory()->create(['uau_codigo' => 'OBA', 'descricao' => 'Residencial Aurora']);
        $titulo = TituloPagar::factory()->create(['obra_id' => $obra->id, 'status' => StatusTituloPagar::Erro, 'uau_erro' => 'falta o de-para "Insumo do item"']);
        TituloPagar::factory()->create(['nota_fiscal_id' => $titulo->nota_fiscal_id, 'fechamento_id' => $titulo->fechamento_id, 'obra_id' => Obra::factory()->create()->id, 'status' => StatusTituloPagar::Enviado, 'uau_processo' => '5123']);

        $this->actingAs($this->usuarioCom('nota-list', 'nota-decidir'))
            ->get(route('nota.show', $titulo->nota_fiscal_id))
            ->assertOk()
            ->assertSee('Títulos a pagar no UAU')
            ->assertSee('OBA · Residencial Aurora')
            ->assertSee('5123')
            ->assertSee('falta o de-para', false)
            ->assertSee('Reenviar ao UAU');

        $this->actingAs($this->usuarioCom('nota-list'))
            ->get(route('nota.show', $titulo->nota_fiscal_id))
            ->assertOk()
            ->assertDontSee('Reenviar ao UAU');
    }

    public function test_reenviar_coloca_na_fila_e_audita_e_recusa_titulo_ja_enviado_ou_chave_desligada(): void
    {
        Queue::fake();
        $usuario = $this->usuarioCom('nota-decidir');
        $titulo = TituloPagar::factory()->create(['status' => StatusTituloPagar::Erro, 'uau_erro' => 'O UAU recusou: x']);

        $this->actingAs($usuario)->postJson(route('titulo-pagar.enviar', $titulo->id))->assertOk();
        Queue::assertPushed(EnviarTituloPagarUauJob::class, fn ($job) => $job->tituloId === $titulo->id);
        $this->assertSame(StatusTituloPagar::Pendente, $titulo->refresh()->status);
        $this->assertNull($titulo->uau_erro);
        $this->assertSame(1, Activity::where('event', 'titulo-uau-reenviado')->count());

        $titulo->forceFill(['status' => StatusTituloPagar::Enviado, 'uau_processo' => '77'])->save();
        $this->actingAs($usuario)->postJson(route('titulo-pagar.enviar', $titulo->id))->assertStatus(422)->assertJsonPath('message', 'Este título já está no UAU (processo 77).');

        config(['uau.fake' => false, 'uau.enviar_titulos' => false]);
        $titulo->forceFill(['status' => StatusTituloPagar::Erro])->save();
        $this->actingAs($usuario)->postJson(route('titulo-pagar.enviar', $titulo->id))->assertStatus(422);
    }

    public function test_de_para_inclui_recusa_repetido_e_exclui(): void
    {
        $usuario = $this->usuarioCom('uau-depara-editar');
        $obra = Obra::factory()->create(['uau_codigo' => 'OBA', 'descricao' => 'Residencial Aurora']);

        $this->actingAs($usuario)->post(route('uau-depara.store'), ['tipo' => TituloPagarPayload::INSUMO, 'chave_local' => (string) $obra->id, 'codigo_uau' => ' SERV-01 '])
            ->assertRedirect(route('uau-depara.index'));
        $linha = UauMapeamento::sole();
        $this->assertSame('SERV-01', $linha->codigo_uau);
        $this->assertSame((string) $obra->id, $linha->chave_local);

        $this->actingAs($usuario)->post(route('uau-depara.store'), ['tipo' => TituloPagarPayload::INSUMO, 'chave_local' => (string) $obra->id, 'codigo_uau' => 'OUTRO'])
            ->assertSessionHas('error');
        $this->actingAs($usuario)->post(route('uau-depara.store'), ['tipo' => 'qualquer', 'chave_local' => '999999', 'codigo_uau' => 'X'])
            ->assertSessionHasErrors(['tipo', 'chave_local']);
        $this->assertSame(1, UauMapeamento::count());

        $this->actingAs($usuario)->get(route('uau-depara.index'))->assertOk()
            ->assertSee('Insumo do item')->assertSee('OBA · Residencial Aurora')->assertSee('SERV-01');

        $this->actingAs($usuario)->delete(route('uau-depara.destroy', $linha->id))->assertRedirect(route('uau-depara.index'));
        $this->assertSame(0, UauMapeamento::withTrashed()->count());
        $this->assertSame(['uau-depara-incluido', 'uau-depara-excluido'], Activity::whereIn('event', ['uau-depara-incluido', 'uau-depara-excluido'])->orderBy('id')->pluck('event')->all());
    }
}
