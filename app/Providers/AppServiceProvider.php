<?php

namespace App\Providers;

use App\Integrations\Uau\FakeUauClient;
use App\Integrations\Uau\RegistroIntegracao;
use App\Integrations\Uau\Sanitizador;
use App\Integrations\Uau\UauClient;
use App\Integrations\Uau\UauGateway;
use App\Http\View\Composers\IndicadorIntegracao;
use App\Models\Cargo;
use App\Models\Colaborador;
use App\Models\Empresa;
use App\Models\Equipe;
use App\Models\ImportacaoPessoa;
use App\Models\Obra;
use App\Models\PessoaFisica;
use App\Models\IntegracaoLog;
use App\Models\PessoaJuridica;
use App\Models\Sincronizacao;
use App\Models\User;
use App\Role;
use App\View\Menu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // PDF dos contratos: dompdf quando instalado; sem ele, falha clara na geração (E3, fatia 3).
        $this->app->bind(
            \App\Support\Contratos\GeradorPdf::class,
            class_exists(\Dompdf\Dompdf::class) ? \App\Support\Contratos\DompdfGerador::class : \App\Support\Contratos\PdfIndisponivel::class,
        );

        // Competência aprovada (ou fechada) não aceita mais lançamentos com data no mês (E4, fatia 7).
        $this->app->bind(\App\Support\Competencias\CompetenciaFechada::class, \App\Support\Competencias\CompetenciasAprovadas::class);
        // Centros de custo (E1 fatia 7d) com a trava de mês fechado da E4.
        $this->app->bind(\App\Actions\Cadastros\DefinirCentrosDeCusto::class, \App\Actions\Cadastros\DefinirRateioObras::class);
        $this->app->singleton(Sanitizador::class, fn () => new Sanitizador(config('uau.campos_ocultos', [])));
        $this->app->bind(UauClient::class, fn ($app) => new UauClient($app->make(RegistroIntegracao::class), config('uau')));
        $this->app->bind(FakeUauClient::class, fn ($app) => new FakeUauClient($app->make(RegistroIntegracao::class), config('uau.fake_fixtures')));

        // UAU_FAKE=true usa os dados de exemplo; false, a API real. Singleton:
        // o contexto de cada job vai numa cópia (comContexto), nunca no singleton.
        $this->app->singleton(UauGateway::class, fn ($app) => config('uau.fake')
            ? $app->make(FakeUauClient::class)
            : $app->make(UauClient::class));
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        /**
         * Colunas de autoria e de ciclo de vida, no lugar de timestamps() e
         * softDeletes(). Os autores são opcionais: jobs e seeders gravam sem
         * usuário logado. Par do trait App\Models\Concerns\RegistraAutoria.
         */
        Blueprint::macro('auditoria', function () {
            /** @var Blueprint $this */
            $this->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $this->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $this->timestamps();
            $this->softDeletes();
        });

        // Política única de senha (Q21), usada em todo ponto em que uma senha é definida.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Apelidos fixos nas colunas polimórficas (integracao_logs, activity_log), em vez
        // do nome da classe: mover um model de pasta não quebra o histórico. Todo model
        // usado em relação polimórfica precisa estar aqui.
        Relation::enforceMorphMap([
            'usuario' => User::class,
            'perfil' => Role::class,
            'empresa' => Empresa::class,
            'obra' => Obra::class,
            'pessoa-fisica' => PessoaFisica::class,
            'pessoa-juridica' => PessoaJuridica::class,
            'colaborador' => Colaborador::class,
            'equipe' => Equipe::class,
            'cargo' => Cargo::class,
            'qualificacao-tipo' => \App\Models\QualificacaoTipo::class,
            'documento-tipo' => \App\Models\DocumentoTipo::class,
            'reajuste' => \App\Models\Reajuste::class,
            'contrato-modelo' => \App\Models\ContratoModelo::class,
            'contrato' => \App\Models\Contrato::class,
            'beneficio' => \App\Models\Beneficio::class,
            'beneficio-valor' => \App\Models\BeneficioValor::class,
            'colaborador-beneficio' => \App\Models\ColaboradorBeneficio::class,
            'remuneracao' => \App\Models\Remuneracao::class,
            'ajuste-avulso' => \App\Models\AjusteAvulso::class,
            'ferias-solicitacao' => \App\Models\FeriasSolicitacao::class,
            'feriado' => \App\Models\Feriado::class,
            'ocorrencia' => \App\Models\Ocorrencia::class,
            'competencia' => \App\Models\Competencia::class,
            'fechamento' => \App\Models\Fechamento::class,
            'colaborador-obra' => \App\Models\ColaboradorObra::class,
            'fechamento-rateio' => \App\Models\FechamentoRateio::class,
            'nota-fiscal' => \App\Models\NotaFiscal::class,
            'nota-retencao' => \App\Models\NotaRetencao::class,
            'titulo-pagar' => \App\Models\TituloPagar::class,
            'uau-mapeamento' => \App\Models\UauMapeamento::class,
            'importacao-pessoa' => ImportacaoPessoa::class,
            'sincronizacao' => Sincronizacao::class,
            'integracao-log' => IntegracaoLog::class,
        ]);

        // Fora de produção, relação não carregada com with() é barrada: quebra no
        // desenvolvimento e nos testes; na homologação só vai para o log (D9.1 da fatia 9).
        Model::preventLazyLoading(! app()->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relacao) {
            // Mesma exceção do Laravel: model ainda não gravado ou recém-criado não conta.
            if (! $model->exists || $model->wasRecentlyCreated) {
                return;
            }

            if (app()->environment('local', 'testing')) {
                throw new LazyLoadingViolationException($model, $relacao);
            }

            Log::warning('Carregamento sob demanda de relação: '.$model::class."::{$relacao}");
        });

        View::composer('layouts.partials._sidebar', function ($view) {
            $view->with('menu', Menu::fromConfig()->itensVisiveis(auth()->user()));
        });

        View::composer('layouts.partials._navbar', IndicadorIntegracao::class);
    }
}
