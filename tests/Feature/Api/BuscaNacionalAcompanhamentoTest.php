<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\ChamadasPortalApi;
use App\Services\Api\ConsumoApiService;
use App\Services\Api\TokenApiService;
use App\Services\Api\WebhookApiService;
use App\Services\SaldoService;
use App\Support\Api\ApiDoLote;
use App\Support\Api\PrecoBuscaNacional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Acompanhamento da busca nacional (docs/plataforma/api/busca-processual-nacional.md §6 e §7): o
 * protocolo é lido pela MARCA do lote, nunca deduzido pela fonte — o lote tem fontes com spec
 * própria (`tjsp_esaj_primeiro_grau`), e a dedução o projetaria como a API de um tribunal só.
 */
const FONTES_ACOMP_BUSCA = ['tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau', 'tjsp_esaj_segundo_grau'];

/** @return array{0: User, 1: string} */
function donoAcompanhamentoBusca(): array
{
    $owner = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);

    return [$owner->refresh(), app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:todas'])['texto']];
}

function loteAcompanhamentoBusca(User $owner, string $status = ConsultaLote::STATUS_CONCLUIDO, array $extraResumo = []): ConsultaLote
{
    $p = Participante::create([
        'user_id' => $owner->id, 'cliente_id' => donoTeste($owner->id),
        'documento' => '19131243000197', 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO',
    ]);
    $precos = PrecoBuscaNacional::ratear(3.90, FONTES_ACOMP_BUSCA);
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 3.90,
        'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => FONTES_ACOMP_BUSCA, 'origem' => ConsultaLote::ORIGEM_API,
        'resultado_resumo' => array_merge(['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => '19131243000197', 'fontes' => FONTES_ACOMP_BUSCA, 'precos' => $precos, 'cota_registro_id' => null, 'fatias' => 3,
        ]], $extraResumo),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'consultado_em' => now()->subMinutes(5),
        'resultado_dados' => [
            'tjsp_esaj_primeiro_grau' => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2, 'tem_mais_paginas' => false,
                'relacao_limitada' => false, 'mensagem' => 'Foram localizados 2 processo(s).',
                'registros' => [
                    ['processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Procedimento Comum Cível', 'assunto' => 'Cobrança',
                        'foro' => 'Foro de Guarulhos', 'vara' => '3ª Vara Cível', 'distribuicao' => '14/03/2024',
                        'parte_consultada' => 'Reqda: ALVO', 'partes' => 'Reqte: X; Reqda: ALVO', 'valor_acao' => 'R$ 1,00'],
                    ['processo' => '1000001-00.2025.8.26.0100', 'classe' => 'Execução', 'assunto' => null, 'foro' => null,
                        'vara' => '1ª Vara', 'distribuicao' => null, 'parte_consultada' => null],
                ],
            ],
            'tjsc_eproc_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => [], 'tem_mais_paginas' => false],
            '_fontes_erro' => ['trf4_processos_primeiro_grau' => ['origem' => 'origem', 'status' => 'retry', 'codigo' => 0, 'mensagem' => 'O TRF4 não respondeu.']],
            '_fontes_excluidas' => ['tjba_pje_primeiro_grau' => ['motivo' => 'campo_ausente', 'detalhe' => 'Exige nome.', 'campos' => ['nome']]],
        ],
    ]);
    if ($status === ConsultaLote::STATUS_CONCLUIDO) {
        app(SaldoService::class)->add($owner, round($precos['trf4_processos_primeiro_grau'] + $precos['tjsp_esaj_segundo_grau'], 2),
            type: 'consulta_refund', description: 'Estorno', source: $lote);
    }

    return $lote->refresh();
}

function lerProtocoloBusca(string $texto, int $protocolo, string $sufixo = ''): Illuminate\Testing\TestResponse
{
    Auth::forgetGuards();

    return test()->withHeaders(['Authorization' => "Bearer {$texto}"])->getJson("/v1/consultas/{$protocolo}{$sufixo}");
}

it('a marca do lote diz qual API o criou', function () {
    [$owner] = donoAcompanhamentoBusca();

    expect(ApiDoLote::slug(loteAcompanhamentoBusca($owner)))->toBe('busca-processual-nacional')
        ->and(ApiDoLote::slug(new ConsultaLote))->toBeNull();
});

it('em andamento: 202 com intervalo de 60 s e tribunais concluídos/previstos', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner, ConsultaLote::STATUS_PROCESSANDO);

    $r = lerProtocoloBusca($texto, $lote->id)->assertStatus(202);

    expect($r->json('data.0.intervalo_consulta_segundos'))->toBe(60)
        ->and($r->json('data.0.tribunais_previstos'))->toBe(4)
        // 20/11/2026: 4 pesquisas, 3 tribunais (TJSP 1º e 2º contam um tribunal só).
        ->and($r->json('data.0.tribunais_distintos'))->toBe(3)
        ->and($r->json('data.0.tribunais_concluidos'))->toBe(3)
        ->and($r->json('header.billable'))->toBeTrue();
});

it('em execução coberta pela cota: 202 diz billable true, como o aceite', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner, ConsultaLote::STATUS_PROCESSANDO);
    $resumo = $lote->resultado_resumo;
    $resumo['busca_nacional']['cota_registro_id'] = 99;
    $lote->forceFill(['creditos_cobrados' => 0, 'resultado_resumo' => $resumo])->save();

    $r = lerProtocoloBusca($texto, $lote->id)->assertStatus(202);

    expect($r->json('header.billable'))->toBeTrue()
        ->and((float) $r->json('header.price'))->toBe(0.0);
});

// Amostra #1132 (12/11/2026): busca coberta pela cota terminou com `200` e `billable: false`, embora
// a unidade tenha sido gasta — o aceite e o `202` diziam `true`.
it('concluída coberta pela cota: 200 diz billable true; com a unidade devolvida, false', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);
    $registro = \App\Models\FranquiaConsumoRegistro::create([
        'account_id' => $owner->account_id ?? \App\Models\Account::where('owner_user_id', $owner->id)->value('id'),
        'eixo' => 'ordinarias', 'unidades' => 1, 'fonte_chave' => PrecoBuscaNacional::CHAVE_COTA,
        'alvo_chave' => 'participante:1', 'consulta_lote_id' => $lote->id, 'created_at' => now(),
    ]);
    $resumo = $lote->resultado_resumo;
    $resumo['busca_nacional']['cota_registro_id'] = $registro->id;
    $lote->forceFill(['creditos_cobrados' => 0, 'resultado_resumo' => $resumo])->save();
    SaldoTransacao::where('source_id', $lote->id)->where('type', 'consulta_refund')->delete();

    $r = lerProtocoloBusca($texto, $lote->id)->assertOk();
    expect($r->json('header.billable'))->toBeTrue()
        ->and((float) $r->json('header.price'))->toBe(0.0);

    $registro->forceFill(['estornado_em' => now()])->save();
    expect(lerProtocoloBusca($texto, $lote->id)->assertOk()->json('header.billable'))->toBeFalse();
});

it('concluída: 200 com UM item, tribunais[] e resumo coerente', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);

    $r = lerProtocoloBusca($texto, $lote->id)->assertOk();
    $d = $r->json('data.0');

    expect($r->json('data_count'))->toBe(1)
        ->and($d['protocolo'])->toBe((string) $lote->id)
        ->and($d['documento'])->toBe('***0197')
        ->and($d['reaproveitado'])->toBeFalse()
        ->and($d['resumo'])->toMatchArray([
            'tribunais_previstos' => 4, 'tribunais_distintos' => 3, 'tribunais_consultados' => 2, 'tribunais_com_falha' => 2,
            'tribunais_com_processo' => 1, 'total_processos' => 2,
        ])
        ->and(collect($d['tribunais'])->pluck('estado', 'fonte')->all())->toMatchArray([
            'tjsp_esaj_primeiro_grau' => 'positiva',
            'tjsc_eproc_primeiro_grau' => 'negativa',
            'trf4_processos_primeiro_grau' => 'falhou',
            'tjsp_esaj_segundo_grau' => 'falhou',
            'tjba_pje_primeiro_grau' => 'nao_executado',
        ])
        ->and(array_intersect(array_keys($d), ['code', 'code_message', 'header', 'data', 'data_count', 'errors']))->toBe([]);
});

// Felipe, 11/11/2026, sobre os "662" do Brasil Salomão (#1129): "foram mesmo 662 ou tudo isso foi
// achado na primeira página?" — eram 615 contados pelo TJSP e 72 entregues. O resumo diz os dois.
it('resumo separa o que a origem contou do que veio detalhado na resposta', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);
    $linha = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();
    $dados = $linha->resultado_dados;
    $dados['tjsp_esaj_primeiro_grau']['total_registros'] = 615;
    $dados['tjsp_esaj_primeiro_grau']['tem_mais_paginas'] = true;
    $linha->update(['resultado_dados' => $dados]);

    $resumo = lerProtocoloBusca($texto, $lote->id)->assertOk()->json('data.0.resumo');

    expect($resumo['total_processos'])->toBe(615)
        ->and($resumo['processos_entregues'])->toBe(2);
});

it('tribunal que falhou: estornado, preço 0, código do catálogo; header.price é o líquido', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);
    $precos = $lote->resultado_resumo['busca_nacional']['precos'];

    $r = lerProtocoloBusca($texto, $lote->id)->assertOk();
    $trf4 = collect($r->json('data.0.tribunais'))->firstWhere('fonte', 'trf4_processos_primeiro_grau');
    $esaj = collect($r->json('data.0.tribunais'))->firstWhere('fonte', 'tjsp_esaj_primeiro_grau');

    expect($trf4)->toMatchArray(['estornado' => true, 'preco' => 0.0, 'codigo' => 615, 'tribunal' => 'TRF4', 'grau' => 1])
        ->and($esaj)->toMatchArray(['estornado' => false, 'preco' => $precos['tjsp_esaj_primeiro_grau'], 'codigo' => 200, 'tribunal' => 'TJSP'])
        ->and((float) $r->json('header.price'))->toBe(round(3.90 - $precos['trf4_processos_primeiro_grau'] - $precos['tjsp_esaj_segundo_grau'], 2));
});

it('registros saem no formato comum, sem o bloco cru', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);

    $esaj = collect(lerProtocoloBusca($texto, $lote->id)->json('data.0.tribunais'))->firstWhere('fonte', 'tjsp_esaj_primeiro_grau');

    expect($esaj['registros'][0])->toBe([
        'processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Procedimento Comum Cível', 'assunto' => 'Cobrança',
        'orgao' => '3ª Vara Cível · Foro de Guarulhos', 'distribuicao' => '14/03/2024', 'parte_consultada' => 'Reqda: ALVO',
    ])->and($esaj['registros'][1])->toMatchArray(['orgao' => '1ª Vara', 'assunto' => null, 'distribuicao' => null])
        ->and($esaj)->toMatchArray(['total_registros' => 2, 'tem_mais_paginas' => false, 'relacao_limitada' => false]);
});

it('reaproveitada: reaproveitado true, protocolo_origem e consultado_em da busca original', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $original = loteAcompanhamentoBusca($owner);
    $copia = app(\App\Services\Api\BuscaNacional\ReaproveitamentoBuscaNacional::class);
    app(SaldoService::class)->add($owner, 5.0, type: 'purchase', description: 'Teste');
    $novo = $copia->entregar($owner, $original);

    $d = lerProtocoloBusca($texto, $novo->id)->assertOk()->json('data.0');

    expect($d['reaproveitado'])->toBeTrue()
        ->and($d['protocolo_origem'])->toBe((string) $original->id)
        ->and($d['consultado_em'])->toBe(ConsultaResultado::where('consulta_lote_id', $original->id)->value('consultado_em')->toIso8601String());
});

it('GET /documento do protocolo nacional: 404 sem cobrar', function () {
    [$owner, $texto] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);

    $r = lerProtocoloBusca($texto, $lote->id, '/documento')->assertStatus(404);

    expect($r->json('header.billable'))->toBeFalse();
});

it('consumo e portal de chamadas nomeiam a busca nacional, não um tribunal', function () {
    [$owner] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);

    $consumo = app(ConsumoApiService::class)->resumo($owner, app(CatalogoApisProprias::class));
    $portal = app(ChamadasPortalApi::class)->listar($owner, []);
    $filtrado = app(ChamadasPortalApi::class)->listar($owner, ['api' => 'busca-processual-nacional']);

    expect(collect($consumo['recentes'])->firstWhere('protocolo', (string) $lote->id)['nome'])->toBe('Busca processual nacional por CPF/CNPJ')
        ->and(collect($portal->items())->firstWhere('protocolo', $lote->id)['nome'])->toBe('Busca processual nacional por CPF/CNPJ')
        ->and($filtrado->total())->toBe(1);
});

it('o aviso de conclusão (webhook, desligado) apontaria o slug da busca e nenhum documento', function () {
    [$owner] = donoAcompanhamentoBusca();
    $lote = loteAcompanhamentoBusca($owner);

    $payload = (fn (ConsultaLote $l) => $this->payload($l))->call(app(WebhookApiService::class), $lote);

    expect(WebhookApiService::ativo())->toBeFalse()
        ->and($payload['consulta'])->toBe('busca-processual-nacional')
        ->and($payload['documento_em'])->toBeNull();
});
