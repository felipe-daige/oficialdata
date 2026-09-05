<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Os identificadores de IMÓVEL precisam sobreviver ao lote.
 *
 * Sem eles, "Pode pedir de novo quando quiser" significava redigitar matrícula, cartório e
 * município, e o preço da reconsulta caía no piso da vitrine em vez do emolumento cotado — o
 * `_alvo_contexto` do lote #354 (2026-08-21) tinha só documento, nome e UF.
 */
uses(RefreshDatabase::class);

it('grava os identificadores de imóvel no contexto do alvo', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    app(PersistenciaCnpj::class)->gravarContextoAlvo($lote->id, 'cliente', $cliente->id, [
        'documento' => '01540022838',
        'tipo_pessoa' => 'PF',
        'nome' => 'Lucia',
        'uf' => 'MS',
        'imovel_matricula' => '10142',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Dourados',
        'imovel_uf' => 'MS',
        'parcela_codigo' => 'abc-123',
        'car' => 'MS-5003702-ABC',
        // Não é campo de alvo: precisa ficar de fora, ou o contexto vira depósito de qualquer coisa.
        'senha_do_portal' => 'nunca',
    ]);

    $contexto = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
        ->where('cliente_id', $cliente->id)
        ->value('resultado_dados')['_alvo_contexto'];

    expect($contexto)
        ->toMatchArray([
            'imovel_matricula' => '10142',
            'imovel_cartorio' => '1',
            'imovel_municipio' => 'Dourados',
            'imovel_uf' => 'MS',
            'parcela_codigo' => 'abc-123',
            'car' => 'MS-5003702-ABC',
        ])
        ->not->toHaveKey('senha_do_portal');
});

it('preserva o veredito da reconciliação entre marcações', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);
    $p = app(PersistenciaCnpj::class);

    $p->marcarErroFonte($lote->id, 'cliente', $cliente->id, 'registradores_matricula', 'integracao', 'retry', 605, reconciliado: true);
    // `normalizarFontesErro` RECONSTRÓI a entrada: sem preservar a chave, o incremento de tentativa
    // apagaria o que a origem respondeu sobre o emolumento.
    $p->incrementarTentativaFonte($lote->id, 'cliente', $cliente->id, 'registradores_matricula');

    $erro = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
        ->where('cliente_id', $cliente->id)
        ->value('resultado_dados')['_fontes_erro']['registradores_matricula'];

    expect($erro['reconciliado'])->toBeTrue()
        ->and($erro['tentativas'])->toBe(1);
});

it('não marca reconciliado quando ninguém conferiu', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    app(PersistenciaCnpj::class)
        ->marcarErroFonte($lote->id, 'cliente', $cliente->id, 'registradores_matricula', 'integracao', 'retry', 605);

    $erro = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
        ->where('cliente_id', $cliente->id)
        ->value('resultado_dados')['_fontes_erro']['registradores_matricula'];

    expect($erro)->not->toHaveKey('reconciliado');
});

it('guarda o município da consulta — escolha de escopo do usuário', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    app(PersistenciaCnpj::class)->gravarContextoAlvo($lote->id, 'cliente', $cliente->id, [
        'documento' => '11444777000161',
        'uf' => 'RJ',
        // Validado no POST e usado na consulta, mas NÃO era persistido: a reconsulta de uma CND
        // Municipal perdia a cidade escolhida e voltava à do cadastro — o oposto do que o campo
        // existe para permitir.
        'municipio' => 'Niterói',
    ]);

    $contexto = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
        ->where('cliente_id', $cliente->id)
        ->value('resultado_dados')['_alvo_contexto'];

    expect($contexto)->toMatchArray(['uf' => 'RJ', 'municipio' => 'Niterói']);
});
