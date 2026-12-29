<?php

/*
|--------------------------------------------------------------------------
| Integração com o UAU (Globaltec)
|--------------------------------------------------------------------------
|
| Credenciais e limites da API REST do UAU. Com 'fake' ligado, a aplicação
| usa o cliente falso em vez de chamar a API (ligação feita na fatia 4).
|
*/

return [
    'base_url' => env('UAU_BASE_URL'),
    'login' => env('UAU_LOGIN'),
    'senha' => env('UAU_SENHA'),
    'token_integracao' => env('UAU_TOKEN_INTEGRACAO'),
    'timeout' => (int) env('UAU_TIMEOUT', 30),
    'token_ttl' => (int) env('UAU_TOKEN_TTL', 1800),
    'fake' => (bool) env('UAU_FAKE', true),

    // Gravação de PF e PJ no UAU (E2 fatia 4, D4.1). Só vale para o cliente real:
    // com o simulado, a gravação sempre roda. Ligar depois da P36 (base de
    // homologação, permissão de gravar e campos obrigatórios confirmados).
    'gravar_pessoas' => (bool) env('UAU_GRAVAR_PESSOAS', false),

    // usrcad_pes/usralt_pes do GravarPessoa: usuário do UAU que fica como autor do cadastro.
    'usuario_cadastro' => env('UAU_USUARIO_CADASTRO', env('UAU_LOGIN')),

    // Título de contas a pagar no UAU (E5 fatia 6). Como gravar_pessoas: só vale
    // para o cliente real e fica desligado até a P36.
    'enviar_titulos' => (bool) env('UAU_ENVIAR_TITULOS', false),

    'titulo' => [
        // P27 (provisório): "obra" = um título por obra do rateio; "unico" = um
        // título na obra principal do colaborador.
        'agrupamento' => env('UAU_TITULO_AGRUPAMENTO', 'obra'),
        // P34 (provisório): dia do mês seguinte à competência.
        'dia_vencimento' => (int) env('UAU_TITULO_DIA_VENCIMENTO', 5),
        // "liquido" ou "bruto": se o UAU gera os impostos do serviço sozinho,
        // enviar o líquido desconta duas vezes (pergunta na P36).
        'valor' => env('UAU_TITULO_VALOR', 'liquido'),
    ],

    // Prefixo do header Authorization antes do token. O UAU aceita o token puro
    // (confirmado na integração do SGTR); "Bearer " fica disponível sem mudar código.
    'authorization_prefixo' => env('UAU_AUTHORIZATION_PREFIXO', ''),

    // Recusa URL http:// fora do ambiente local: login, senha e tokens trafegam nas chamadas.
    'exigir_https' => (bool) env('UAU_EXIGIR_HTTPS', true),

    // Mensagem de um 400 em Pessoas/ConsultarDadosPessoaPorCpfCnpjEStatus que
    // significa "pessoa não encontrada". Provisório: confirmar com uau:ping --documento.
    'padrao_nao_encontrada' => '/n[ãa]o (foi )?encontrad|nenhum/iu',

    // Campos trocados por "[oculto]" em integracao_logs, em qualquer nível, sem
    // diferenciar maiúsculas. Nunca gravar senha, token ou dado bancário.
    'campos_ocultos' => [
        'senha', 'senhauauweb', 'loguinuauweb', 'dadosbancarios',
        'chavepix', 'chavespix', 'conta', 'agencia', 'banco', 'codigobanco',
        'token', 'authorization', 'x-integration-authorization',
        // Login e senha do portal do UAU em Pessoas/ConsultarPessoasPorCondicao (fatia 6b).
        'senhaloginpessoa', 'loginpessoa', 'senha_pes', 'login_pes',
    ],

    // Dados de exemplo do FakeUauClient (fictícios; ver o README da pasta).
    'fake_fixtures' => resource_path('fixtures/uau'),

    // Trava da importação de empresas e obras: uma lista que desativaria mais
    // que esta fração dos ativos em uso (ou uma lista vazia) suspende a importação
    // sem gravar nada. Vale a partir de 2 inativações (E1 fatia 7h). Com aval da ABL PRIME, rodar uma vez com 1.0 para liberar.
    'limite_inativacao' => (float) env('UAU_LIMITE_INATIVACAO', 0.5),

    // Carga de pessoas por planilha (fatia 5b): limite de linhas por arquivo,
    // linhas consultadas por execução do job e disco onde o arquivo fica guardado.
    // Sem andamento por parada_minutos, a carga pode ser reprocessada (fatia 5c).
    'planilha' => [
        'max_linhas' => (int) env('UAU_PLANILHA_MAX_LINHAS', 2000),
        'lote' => (int) env('UAU_PLANILHA_LOTE', 50),
        'disco' => env('UAU_PLANILHA_DISCO', 'local'),
        'parada_minutos' => (int) env('UAU_PLANILHA_PARADA_MINUTOS', 15),
    ],

    // Conciliação diária (fatia 6), no fuso APP_TIMEZONE. Nos dias comuns, só as
    // pessoas alteradas no UAU; no dia da varredura (0 = domingo ... 6 = sábado),
    // todas as pessoas do sistema (fatia 6b).
    'sincronizacao' => [
        'horario' => env('UAU_SINCRONIZACAO_HORARIO', '05:00'),
        'dia_completa' => (int) env('UAU_SINCRONIZACAO_DIA_COMPLETA', 0),
    ],

    // Pessoas alteradas (Pessoas/ConsultarPessoasPorCondicao, condição dataalt_pes >= data).
    // 'Ymd' (AAAAMMDD) é lido igual pelo SQL Server em qualquer idioma. Provisório:
    // confirmar com o UAU real; trocar aqui se ele recusar.
    'pessoas_alteradas' => [
        'formato_data' => env('UAU_PESSOAS_ALTERADAS_FORMATO_DATA', 'Ymd'),
    ],

    // Significado dos códigos de Status_obr (código => rótulo). Código fora do mapa
    // aparece como "Código N". PROVISÓRIO (25/12/2026): a ordem das situações do
    // cadastro de obras no manual do UAU, a partir de 0; a ABL PRIME não confirmou
    // (P5). Conferir uma obra de código 3 no UAU: se não for Paralisada, corrigir aqui.
    'status_obra' => [
        0 => 'Andamento',
        1 => 'Fim financeiro',
        2 => 'Travada/oculta',
        3 => 'Paralisada',
        4 => 'Cancelada',
    ],
];
