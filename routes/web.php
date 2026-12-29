<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Auth::routes(['register' => false]);

Route::group(['middleware' => 'auth'], function () {
    Route::get('/', [App\Http\Controllers\HomeController::class, 'index'])->name('main');
    Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
    Route::get('/dashboard', [App\Http\Controllers\HomeController::class, 'index'])->name('dashboard');

    /**
     * Rotas do perfil do usuário
     */
    Route::group(['prefix' => 'perfil'], function(){
        Route::get('/', ['as' => 'profile.edit', 'uses' => 'App\Http\Controllers\ProfileController@edit']);
        Route::put('/', ['as' => 'profile.update', 'uses' => 'App\Http\Controllers\ProfileController@update']);
        Route::put('password', ['as' => 'profile.password', 'uses' => 'App\Http\Controllers\ProfileController@password']);
        Route::patch('photo', ['as' => 'profile.photo', 'uses' => 'App\Http\Controllers\ProfileController@updatePhoto']);
    });


    /**
     * Rotas de usuarios
     */
    Route::group(['prefix' => 'users'], function(){
        Route::get('/', [App\Http\Controllers\Config\UserController::class, 'index'])
            ->name('user.index')->middleware('permission:user-list');
        Route::get('/form/{id?}', [App\Http\Controllers\Config\UserController::class, 'form'])
            ->name('user.form')->middleware('permission:user-create|user-edit');
        Route::post('/store/{id?}', [App\Http\Controllers\Config\UserController::class, 'store'])
            ->name('user.store')->middleware('permission:user-create|user-edit');
        Route::delete('/delete/{id}', [App\Http\Controllers\Config\UserController::class, 'delete'])
            ->name('user.delete')->middleware('permission:user-delete');
    });

    Route::group(['prefix' => 'grupos'], function(){
        Route::get('/', [App\Http\Controllers\Config\PermissoesController::class, 'index'])
            ->name('grupo.index')->middleware('permission:grupo-list');
        Route::get('/form/{id?}', [App\Http\Controllers\Config\PermissoesController::class, 'form'])
            ->name('grupo.form')->middleware('permission:grupo-create|grupo-edit');
        Route::post('/store/{id?}', [App\Http\Controllers\Config\PermissoesController::class, 'store'])
            ->name('grupo.store')->middleware('permission:grupo-create|grupo-edit');
        Route::delete('/delete/{id}', [App\Http\Controllers\Config\PermissoesController::class, 'delete'])
            ->name('grupo.delete')->middleware('permission:grupo-delete');
    });

    /**
     * Telas de consulta (fatia 7), só leitura
     */
    // Tela única de pessoas físicas e jurídicas, com a carga por planilha (fatia 7b).
    Route::get('/pessoas', [App\Http\Controllers\Cadastros\PessoaController::class, 'index'])
        ->middleware('permission:pessoa-list')->name('pessoa.index');

    Route::group(['prefix' => 'pessoas/fisicas', 'middleware' => 'permission:pessoa-list'], function(){
        // Fatia 7b: a lista de PF virou a tela única de pessoas; o endereço antigo leva até ela.
        Route::redirect('/', '/pessoas?tipo=pf')->name('pessoa-fisica.index');
        Route::get('/{id}', [App\Http\Controllers\Cadastros\PessoaFisicaController::class, 'show'])
            ->whereNumber('id')->name('pessoa-fisica.show');
    });

    Route::group(['prefix' => 'pessoas/fisicas', 'middleware' => 'permission:pessoa-create|pessoa-edit|colaborador-create|colaborador-edit'], function(){
        Route::get('/buscar', [App\Http\Controllers\Cadastros\PessoaFisicaController::class, 'buscar'])->name('pessoa-fisica.buscar');
    });

    Route::group(['prefix' => 'pessoas/juridicas', 'middleware' => 'permission:colaborador-create|colaborador-edit|pessoa-create|pessoa-edit'], function(){
        Route::get('/buscar', [App\Http\Controllers\Cadastros\PessoaJuridicaController::class, 'buscar'])->name('pessoa-juridica.buscar');
    });

    Route::group(['prefix' => 'pessoas/fisicas', 'middleware' => 'permission:pessoa-create|pessoa-edit'], function(){
        Route::get('/form/{id?}', [App\Http\Controllers\Cadastros\PessoaFisicaController::class, 'form'])
            ->whereNumber('id')->name('pessoa-fisica.form');
        Route::post('/store/{id?}', [App\Http\Controllers\Cadastros\PessoaFisicaController::class, 'store'])
            ->whereNumber('id')->name('pessoa-fisica.store');
    });

    /** Primeiro passo do cadastro de PF e PJ: busca no sistema e no UAU (E2 fatia 4a). */
    Route::group(['prefix' => 'pessoas/busca-uau', 'middleware' => 'permission:pessoa-create'], function(){
        $c = App\Http\Controllers\Cadastros\BuscaUauController::class;
        Route::get('/resultado/{chave}', [$c, 'resultado'])->whereUuid('chave')->name('busca-uau.resultado');
        Route::get('/{cadastro}', [$c, 'form'])->whereIn('cadastro', ['pessoa-fisica', 'pessoa-juridica'])->name('busca-uau.form');
        Route::post('/{cadastro}', [$c, 'iniciar'])->whereIn('cadastro', ['pessoa-fisica', 'pessoa-juridica'])->name('busca-uau.iniciar');
    });

    /** Envio de PF e PJ ao UAU (E2 fatia 4): enviar de novo e resolver conflito. */
    Route::group(['prefix' => 'pessoas/uau', 'middleware' => 'permission:pessoa-edit'], function(){
        $c = App\Http\Controllers\Cadastros\PessoaUauController::class;
        Route::post('/{cadastro}/{id}/enviar', [$c, 'enviar'])->whereIn('cadastro', ['pessoa-fisica', 'pessoa-juridica'])->whereNumber('id')->name('pessoa-uau.enviar');
        Route::post('/{cadastro}/{id}/conflito', [$c, 'conflito'])->whereIn('cadastro', ['pessoa-fisica', 'pessoa-juridica'])->whereNumber('id')->name('pessoa-uau.conflito');
    });

    Route::group(['prefix' => 'pessoas/juridicas', 'middleware' => 'permission:pessoa-list'], function(){
        Route::redirect('/', '/pessoas?tipo=pj')->name('pessoa-juridica.index');
        Route::get('/{id}', [App\Http\Controllers\Cadastros\PessoaJuridicaController::class, 'show'])
            ->whereNumber('id')->name('pessoa-juridica.show');
    });

    Route::group(['prefix' => 'pessoas/juridicas', 'middleware' => 'permission:pessoa-create|pessoa-edit'], function(){
        Route::get('/form/{id?}', [App\Http\Controllers\Cadastros\PessoaJuridicaController::class, 'form'])
            ->whereNumber('id')->name('pessoa-juridica.form');
        Route::post('/store/{id?}', [App\Http\Controllers\Cadastros\PessoaJuridicaController::class, 'store'])
            ->whereNumber('id')->name('pessoa-juridica.store');
    });

    /** Cadastro de cargos (E1 fatia 7d; remuneração e reajustes são da E2). */
    Route::group(['prefix' => 'cargos'], function(){
        $c = App\Http\Controllers\Cadastros\CargoController::class;
        Route::get('/', [$c, 'index'])->name('cargo.index')->middleware('permission:cargo-list');
        Route::get('/form/{id?}', [$c, 'form'])->whereNumber('id')->name('cargo.form')->middleware('permission:cargo-create|cargo-edit');
        Route::post('/store/{id?}', [$c, 'store'])->whereNumber('id')->name('cargo.store')->middleware('permission:cargo-create|cargo-edit');
        Route::delete('/delete/{id}', [$c, 'delete'])->whereNumber('id')->name('cargo.delete')->middleware('permission:cargo-edit');
    });

    Route::group(['prefix' => 'colaboradores'], function(){
        $c = App\Http\Controllers\Cadastros\ColaboradorController::class;
        Route::get('/', [$c, 'index'])->name('colaborador.index')->middleware('permission:colaborador-list');
        Route::get('/sugestoes', [$c, 'sugestoes'])->name('colaborador.sugestoes')->middleware('permission:colaborador-create|colaborador-edit');
        Route::get('/form/{id?}', [$c, 'form'])->whereNumber('id')->name('colaborador.form')->middleware('permission:colaborador-create|colaborador-edit');
        Route::post('/store/{id?}', [$c, 'store'])->whereNumber('id')->name('colaborador.store')->middleware('permission:colaborador-create|colaborador-edit');
        Route::post('/equipes/{id}/encerrar', [$c, 'equipeEncerrar'])->whereNumber('id')->name('colaborador.equipe.encerrar')->middleware('permission:colaborador-edit');
        Route::post('/{id}/centros-de-custo', [$c, 'centrosDeCustoStore'])->whereNumber('id')->name('colaborador.centros-de-custo.store')->middleware('permission:colaborador-edit');
        Route::post('/{id}/equipes', [$c, 'equipeStore'])->whereNumber('id')->name('colaborador.equipe.store')->middleware('permission:colaborador-edit');
        Route::get('/{id}', [$c, 'show'])->whereNumber('id')->name('colaborador.show')->middleware('permission:colaborador-list');
    });

    Route::group(['prefix' => 'equipes'], function(){
        $c = App\Http\Controllers\Cadastros\EquipeController::class;
        Route::get('/', [$c, 'index'])->name('equipe.index')->middleware('permission:equipe-list');
        Route::get('/form/{id?}', [$c, 'form'])->whereNumber('id')->name('equipe.form')->middleware('permission:equipe-create|equipe-edit');
        Route::post('/store/{id?}', [$c, 'store'])->whereNumber('id')->name('equipe.store')->middleware('permission:equipe-create|equipe-edit');
        Route::delete('/delete/{id}', [$c, 'delete'])->whereNumber('id')->name('equipe.delete')->middleware('permission:equipe-edit');
        Route::post('/gestores/{id}/encerrar', [$c, 'gestorEncerrar'])->whereNumber('id')->name('equipe.gestor.encerrar')->middleware('permission:equipe-edit');
        Route::post('/{id}/gestores', [$c, 'gestorStore'])->whereNumber('id')->name('equipe.gestor.store')->middleware('permission:equipe-edit');
        Route::get('/{id}', [$c, 'show'])->whereNumber('id')->name('equipe.show')->middleware('permission:equipe-list');
    });

    // Empresas e obras do UAU usadas no sistema (E1 fatia 7h).
    Route::group(['prefix' => 'empresas/escolher', 'middleware' => 'permission:empresa-obra-escolher'], function(){
        $c = App\Http\Controllers\Cadastros\EscolhaEmpresaObraController::class;
        Route::get('/', [$c, 'index'])->name('empresa-escolha.index');
        Route::get('/lista', [$c, 'lista'])->name('empresa-escolha.lista');
        Route::post('/atualizar', [$c, 'atualizar'])->name('empresa-escolha.atualizar');
        Route::post('/{codigo}', [$c, 'empresa'])->whereNumber('codigo')->name('empresa-escolha.empresa');
        Route::get('/{codigo}/obras', [$c, 'obras'])->whereNumber('codigo')->name('empresa-escolha.obras');
        Route::post('/{codigo}/obras', [$c, 'definirObras'])->whereNumber('codigo')->name('empresa-escolha.obras.store');
    });

    Route::group(['prefix' => 'empresas', 'middleware' => 'permission:empresa-list'], function(){
        Route::get('/', [App\Http\Controllers\Cadastros\EmpresaController::class, 'index'])->name('empresa.index');
        Route::get('/{id}', [App\Http\Controllers\Cadastros\EmpresaController::class, 'show'])
            ->whereNumber('id')->name('empresa.show');
    });

    Route::group(['prefix' => 'obras', 'middleware' => 'permission:obra-list'], function(){
        Route::get('/', [App\Http\Controllers\Cadastros\ObraController::class, 'index'])->name('obra.index');
        Route::get('/{id}', [App\Http\Controllers\Cadastros\ObraController::class, 'show'])
            ->whereNumber('id')->name('obra.show');
    });

    Route::group(['prefix' => 'pessoas/planilhas', 'middleware' => 'permission:pessoa-importar'], function(){
        Route::get('/', [App\Http\Controllers\Pessoas\ImportacaoPessoaController::class, 'index'])->name('importacao-pessoa.index');
        Route::get('/modelo', [App\Http\Controllers\Pessoas\ImportacaoPessoaController::class, 'modelo'])->name('importacao-pessoa.modelo');
        Route::post('/', [App\Http\Controllers\Pessoas\ImportacaoPessoaController::class, 'store'])->name('importacao-pessoa.store');
        Route::get('/{id}', [App\Http\Controllers\Pessoas\ImportacaoPessoaController::class, 'show'])
            ->whereNumber('id')->name('importacao-pessoa.show');
        Route::post('/{id}/reprocessar', [App\Http\Controllers\Pessoas\ImportacaoPessoaController::class, 'reprocessar'])
            ->whereNumber('id')->name('importacao-pessoa.reprocessar');
    });

    Route::group(['prefix' => 'integracoes', 'middleware' => 'permission:integracao-list'], function(){
        Route::get('/', [App\Http\Controllers\Integracoes\IntegracaoController::class, 'index'])->name('integracao.index');
        Route::get('/{id}', [App\Http\Controllers\Integracoes\IntegracaoController::class, 'show'])
            ->whereNumber('id')->name('integracao.show');
    });
    Route::post('/integracoes/sincronizar', [App\Http\Controllers\Integracoes\IntegracaoController::class, 'sincronizar'])
        ->name('integracao.sincronizar')->middleware('permission:integracao-sincronizar');
    Route::post('/integracoes/{id}/reprocessar', [App\Http\Controllers\Integracoes\IntegracaoController::class, 'reprocessar'])
        ->whereNumber('id')->name('integracao.reprocessar')->middleware('permission:integracao-reenviar');

    Route::group(['prefix' => 'auditoria', 'middleware' => 'permission:auditoria-list'], function(){
        Route::get('/', [App\Http\Controllers\Config\AuditoriaController::class, 'index'])->name('auditoria.index');
        Route::get('/{id}', [App\Http\Controllers\Config\AuditoriaController::class, 'show'])
            ->whereNumber('id')->name('auditoria.show');
    });

});

