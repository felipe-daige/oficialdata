<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\AtualizarFichaCadastralService;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function dadosCadastrais(array $over = []): array
{
    return array_merge([
        'razao_social' => 'ACME LTDA',
        'situacao_cadastral' => 'ATIVA',
        'regime_tributario' => 'Simples Nacional',
        'porte' => 'ME',
        'natureza_juridica' => '206-2',
        'endereco' => [
            'uf' => 'SP', 'cep' => '01001000', 'municipio' => 'SAO PAULO', 'bairro' => 'SE',
            'numero' => '10', 'logradouro' => 'DA SE', 'tipo_logradouro' => 'PRACA', 'codigo_municipio' => '3550308',
        ],
        'cnaes' => [
            ['codigo' => '6201500', 'descricao' => 'Desenvolvimento', 'principal' => true],
            ['codigo' => '6202300', 'descricao' => 'Suporte', 'principal' => false],
        ],
        'qsa' => [['nome' => 'Fulano', 'qualificacao' => 'Sócio']],
    ], $over);
}

it('preenche campos vazios da ficha a partir da consulta', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais());
    $p->refresh();

    expect($mudou)->toBeTrue();
    expect($p->razao_social)->toBe('ACME LTDA');
    expect($p->situacao_cadastral)->toBe('ATIVA');
    expect($p->uf)->toBe('SP');
    expect($p->municipio)->toBe('SAO PAULO');
    expect($p->cnae_principal)->toBe('6201500');
    expect($p->cnaes_secundarios)->toHaveCount(1);
    expect($p->qsa)->toHaveCount(1);
    expect($p->ultima_consulta_em)->not->toBeNull();
});

it('preserva o email cadastral no cliente quando a origem o publica', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11111111000111',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($cliente, dadosCadastrais([
        'email' => 'fiscal@acme.com.br',
    ]));

    expect($cliente->fresh()->email)->toBe('fiscal@acme.com.br');
});

it('atualiza voláteis (situação/regime) e a razão social oficial mesmo preenchidos', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11111111000111',
        'razao_social' => 'NOME ANTIGO', 'situacao_cadastral' => 'BAIXADA', 'regime_tributario' => 'Lucro Real',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais());
    $p->refresh();

    expect($p->situacao_cadastral)->toBe('ATIVA');           // volátil → sobrescreve
    expect($p->regime_tributario)->toBe('Simples Nacional'); // volátil → sobrescreve
    expect($p->razao_social)->toBe('ACME LTDA');             // nome oficial da RFB → sobrescreve (NomeOficialNaFicha)
});

it('não altera nada quando a consulta não trouxe bloco cadastral', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($p, ['cnd_federal' => ['status' => 'ok']]);

    expect($mudou)->toBeFalse();
    expect($p->fresh()->razao_social)->toBeNull();
});

it('preenche o CRT a partir do regime consultado', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'simples_nacional' => true,
    ]));

    expect($p->fresh()->crt)->toBe(\App\Support\Crt::SIMPLES);
});

it('grava CRT 4 (MEI) quando a RFB marca opção pelo MEI', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    // MEI vence Simples: o optante pelo MEI também é optante pelo Simples na RFB.
    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'regime_tributario' => 'MEI', 'mei' => true, 'simples_nacional' => true,
    ]));

    expect($p->fresh()->crt)->toBe(\App\Support\Crt::MEI);
});

it('deriva CRT 3 de Lucro Real/Presumido', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'regime_tributario' => 'Lucro Presumido',
    ]));

    expect($p->fresh()->crt)->toBe(\App\Support\Crt::NORMAL);
});

it('não sobrescreve CRT posto na mão (única fonte do excesso de sublimite)', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11111111000111',
        'crt' => \App\Support\Crt::SIMPLES_EXCESSO,
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais(['simples_nacional' => true]));

    expect($p->fresh()->crt)->toBe(\App\Support\Crt::SIMPLES_EXCESSO);
});

it('não deriva CRT de regime estimado pelo sistema', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    // Estimativa é heurística de CNAE/porte — CRT chutado viraria CRT_DIVERGENTE falso.
    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'regime_tributario' => 'Lucro Presumido',
        'regime_tributario_origem' => 'estimado',
    ]));

    $p->refresh();
    expect($p->crt)->toBeNull()
        ->and($p->regime_tributario)->toBe('Lucro Presumido');
});

it('não deriva CRT quando a RFB não publica o regime', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'regime_tributario' => 'Não informado',
    ]));

    expect($p->fresh()->crt)->toBeNull();
});

/**
 * F1 do enriquecimento (`docs/plataforma/camada-consultas/enriquecimento-ficha-cadastral.md`): a IE que o cliente já
 * pagou no SINTEGRA/JUCESP passa a entrar na ficha. Antes ficava só no card do resultado, e a
 * consulta seguinte pedia a mesma inscrição de novo.
 */
it('grava a IE do SINTEGRA quando a ficha está sem inscrição estadual', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'sintegra' => ['inscricao_estadual' => '110042490114', 'situacao' => 'Habilitado'],
    ]));
    $p->refresh();

    expect($mudou)->toBeTrue()
        ->and($p->inscricao_estadual)->toBe('110042490114');
});

it('IE já existente nunca é sobrescrita pela fonte paga', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11111111000111',
        'inscricao_estadual' => '999999999999',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'sintegra' => ['inscricao_estadual' => '110042490114'],
    ]));
    $p->refresh();

    expect($p->inscricao_estadual)->toBe('999999999999');
});

it('lote sem bloco cadastral ainda enriquece a IE, sem estampar ultima_consulta_em', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    // Consulta que marcou SÓ o SINTEGRA: nenhum campo top-level da CadastroFonte.
    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'sintegra' => ['inscricao_estadual' => '110042490114', 'situacao' => 'Habilitado'],
    ]);
    $p->refresh();

    expect($mudou)->toBeTrue()
        ->and($p->inscricao_estadual)->toBe('110042490114')
        // Marcador de frescor do CADASTRO: consulta de outra natureza não pode zerar o alerta de
        // ficha vencida.
        ->and($p->ultima_consulta_em)->toBeNull()
        ->and($p->razao_social)->toBeNull();
});

it('JUCESP é fallback de IE quando o SINTEGRA não veio', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'jucesp_ficha' => ['identificadores' => ['nire' => '35111111111', 'inscricao_estadual' => '110042490114']],
    ]);
    $p->refresh();

    expect($p->inscricao_estadual)->toBe('110042490114');
});

it('ISENTO e valor longo não viram IE — gravar texto blindaria a inscrição real', function () {
    $user = User::factory()->create();

    $isento = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);
    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($isento, [
        'sintegra' => ['inscricao_estadual' => 'ISENTO'],
    ]);

    $longo = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '22222222000122']);
    app(AtualizarFichaCadastralService::class)->aplicar($longo, [
        'sintegra' => ['inscricao_estadual' => '1234567890123456789012345'],
    ]);

    expect($mudou)->toBeFalse()
        ->and($isento->refresh()->inscricao_estadual)->toBeNull()
        ->and($longo->refresh()->inscricao_estadual)->toBeNull();
});

it('SINTEGRA sem sucesso não grava nada na ficha', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'sintegra' => ['situacao' => 'INDETERMINADO', 'mensagem' => 'origem fora do ar'],
    ]);

    expect($mudou)->toBeFalse()
        ->and($p->refresh()->inscricao_estadual)->toBeNull();
});

/**
 * F3 do enriquecimento: a ficha COMPLETA da JUCESP (única vendida desde 2026-07-30) alimenta os
 * campos que a RFB não publicou. Preenche-se-vazio — a Junta registra o ato societário, a RFB é o
 * cadastro fiscal, e quando as duas falam do mesmo campo a RFB manda.
 */
it('JUCESP completa preenche razão social, capital e início de atividade vazios', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    $mudou = app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'jucesp_completa' => [
            'identificadores' => ['nome' => 'ACP AGROPECUARIA LTDA.', 'nire' => '35219661994', 'inscricao_estadual' => '110042490114'],
            'dados' => [
                'capital' => ['valor' => 10000.0, 'moeda' => 'R$'],
                'inicio_atividades' => '23/11/2004',
                'objeto_social' => 'ATIVIDADES DE APOIO À PECUÁRIA',
            ],
        ],
    ]);
    $p->refresh();

    expect($mudou)->toBeTrue()
        ->and($p->razao_social)->toBe('ACP AGROPECUARIA LTDA.')
        ->and((float) $p->capital_social)->toBe(10000.0)
        // `d/m/Y` pelo parse canônico: o Carbon padrão leria 23/11 como mês 23 e explodiria.
        ->and($p->data_inicio_atividade->format('Y-m-d'))->toBe('2004-11-23')
        ->and($p->inscricao_estadual)->toBe('110042490114');
});

it('a RFB continua mandando: campo preenchido não é sobrescrito pela Junta', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11111111000111',
        'razao_social' => 'ACME LTDA', 'capital_social' => 55.0,
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, dadosCadastrais([
        'jucesp_completa' => [
            'identificadores' => ['nome' => 'NOME DA JUNTA'],
            'dados' => ['capital' => ['valor' => 999999.0]],
        ],
    ]));
    $p->refresh();

    expect($p->razao_social)->toBe('ACME LTDA')
        ->and((float) $p->capital_social)->toBe(55.0);
});

it('NIRE e objeto social não viram coluna — ficam no resultado da consulta', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11111111000111']);

    app(AtualizarFichaCadastralService::class)->aplicar($p, [
        'jucesp_completa' => [
            'identificadores' => ['nome' => 'ACME LTDA', 'nire' => '35219661994'],
            'dados' => ['objeto_social' => 'FABRICAÇÃO DE AÇÚCAR'],
        ],
    ]);

    expect($p->refresh()->getAttributes())->not->toHaveKey('nire')
        ->and($p->getAttributes())->not->toHaveKey('objeto_social');
});
