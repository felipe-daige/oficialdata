<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Aceite e orçamento da busca processual nacional (docs/plataforma/api/busca-processual-nacional.md
 * §3 e §4): `POST /v1/consultas/busca-processual-nacional` e `POST /v1/orcamento/...`.
 */
const DOC_BUSCA_ACEITE = '19131243000197';

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function contaBuscaAceite(bool $admin = true, float $saldo = 100.0): array
{
    $owner = User::factory()->create(['empresa' => 'Integrador busca', 'is_admin' => $admin]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Integrador busca', 'razao_social' => 'Integrador busca', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:todas'])['texto'];
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta, $owner->refresh(), $texto];
}

function postarBusca(string $texto, array $corpo = [], string $rota = 'consultas'): Illuminate\Testing\TestResponse
{
    Auth::forgetGuards();

    return test()->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson("/v1/{$rota}/busca-processual-nacional", array_merge(['cpf_cnpj' => DOC_BUSCA_ACEITE], $corpo));
}

function buscaAnterior(User $owner, string $status = ConsultaLote::STATUS_CONCLUIDO, int $horas = 1, bool $daApi = true, int $entregues = 1, ?array $fontes = null, array $falhas = []): ConsultaLote
{
    $fontes ??= app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', $owner->id);
    $participante = Participante::firstOrCreate(
        ['user_id' => $owner->id, 'documento' => DOC_BUSCA_ACEITE],
        ['cliente_id' => donoTeste($owner->id), 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO'],
    );
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 3.90,
        'tab_id' => (string) Str::uuid(), 'fontes_selecionadas' => ['tjsp_esaj_primeiro_grau'],
        'origem' => $daApi ? ConsultaLote::ORIGEM_API : null,
        'resultado_resumo' => $daApi ? ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => DOC_BUSCA_ACEITE, 'fontes' => $fontes,
            'precos' => array_fill_keys($fontes, 0.10), 'cota_registro_id' => null, 'fatias' => 1, 'entregues' => $entregues,
        ]] : null,
    ]);
    ConsultaLote::whereKey($lote->id)->update(['created_at' => now()->subHours($horas)]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        // Toda fonte do plano com desfecho (realista: busca concluída responde por todos os
        // tribunais); `$falhas` = as que voltaram com erro estornado (20/11/2026, complemento).
        'resultado_dados' => array_fill_keys(array_diff($fontes, $falhas), ['status' => 'Negativa', 'registros' => []])
            + ($falhas === [] ? [] : ['_fontes_erro' => array_fill_keys($falhas, ['status' => 'retry', 'codigo' => 615, 'mensagem' => 'O PDPJ (CNJ) está instável agora.'])]),
        'consultado_em' => now()->subHours($horas),
    ]);

    return $lote->refresh();
}

function debitosDaConta(User $owner): int
{
    return SaldoTransacao::where('user_id', $owner->id)->where('type', 'consulta_lote')->count();
}

beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    config()->set('api.em_voo', ['por_conta' => 50, 'global' => 500, 'janela_minutos' => 120]);
    Bus::fake();
});

it('conta que não é admin toma 404 enquanto a API é só para admin', function () {
    [, $owner, $texto] = contaBuscaAceite(admin: false);

    postarBusca($texto)->assertStatus(404);
    expect(debitosDaConta($owner))->toBe(0);
});

it('aceita CNPJ: 202, protocolo, intervalo de 60 s, débito de 3,90 e cadeia na fila api-busca', function () {
    [, $owner, $texto] = contaBuscaAceite();

    $r = postarBusca($texto)->assertStatus(202);

    $lote = ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'));
    expect($r->json('header.billable'))->toBeTrue()
        ->and((float) $r->json('header.price'))->toBe(3.90)
        ->and($r->json('data.0.estado'))->toBe('processando')
        ->and($r->json('data.0.intervalo_consulta_segundos'))->toBe(60)
        ->and($r->json('data.0.escada_polling_s'))->toBe([60, 60, 120, 300])
        ->and($r->json('data.0.reaproveitado'))->toBeFalse()
        ->and($r->json('data.0.tribunais_previstos'))->toBe(count($lote->fontes_selecionadas))
        ->and($r->json('data.0.alvo.documento'))->toBe('***0197')
        ->and($lote->resultado_resumo['api_slug'])->toBe('busca-processual-nacional')
        ->and(debitosDaConta($owner))->toBe(1);

    Bus::assertBatched(fn (PendingBatch $b) => $b->queue() === 'api-busca' && is_array($b->jobs[0]));
});

it('orçamento devolve o mesmo total do aceite, sem executar e sem cobrar', function () {
    [, $owner, $texto] = contaBuscaAceite();

    $o = postarBusca($texto, rota: 'orcamento')->assertOk();

    expect((float) $o->json('header.price'))->toBe(0.0)
        ->and($o->json('data.0.disponivel'))->toBeTrue()
        ->and((float) $o->json('data.0.preco.total'))->toBe(3.90)
        ->and($o->json('data.0.reaproveitado'))->toBeFalse()
        ->and(ConsultaLote::count())->toBe(0)
        ->and(debitosDaConta($owner))->toBe(0);
    Bus::assertNothingBatched();

    expect((float) postarBusca($texto)->json('header.price'))->toBe((float) $o->json('data.0.preco.total'));
});

it('tribunal fora de operação fica fora do lote e do rateio', function () {
    config()->set('consultas.fontes_pausadas', ['trf4_processos_primeiro_grau']);
    [, , $texto] = contaBuscaAceite();

    $lote = ConsultaLote::findOrFail((int) postarBusca($texto)->assertStatus(202)->json('data.0.protocolo'));
    $plano = $lote->resultado_resumo['busca_nacional'];

    expect($lote->fontes_selecionadas)->not->toContain('trf4_processos_primeiro_grau')
        ->and(array_keys($plano['precos']))->toEqualCanonicalizing($lote->fontes_selecionadas)
        ->and(round(array_sum($plano['precos']), 2))->toBe(3.90);
});

it('mesmo documento em 24 h com a busca concluída: protocolo NOVO, R$ 0,30, sem robô', function () {
    [, $owner, $texto] = contaBuscaAceite();
    $anterior = buscaAnterior($owner);

    $r = postarBusca($texto)->assertStatus(202);
    $novo = ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'));

    expect($novo->id)->not->toBe($anterior->id)
        ->and((float) $r->json('header.price'))->toBe(0.30)
        ->and($r->json('data.0.reaproveitado'))->toBeTrue()
        ->and($r->json('data.0.estado'))->toBe('concluido')
        ->and($novo->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)
        ->and($novo->resultado_resumo['reaproveitado_de'])->toBe($anterior->id)
        ->and(ConsultaResultado::where('consulta_lote_id', $novo->id)->value('resultado_dados'))
        ->toBe(ConsultaResultado::where('consulta_lote_id', $anterior->id)->value('resultado_dados'));
    Bus::assertNothingBatched();
});

it('mesmo documento com a busca em andamento: o MESMO protocolo, sem cobrar de novo', function () {
    [, $owner, $texto] = contaBuscaAceite();
    $anterior = buscaAnterior($owner, ConsultaLote::STATUS_PROCESSANDO);

    $r = postarBusca($texto)->assertStatus(202);

    expect((int) $r->json('data.0.protocolo'))->toBe($anterior->id)
        ->and($r->json('header.billable'))->toBeFalse()
        ->and((float) $r->json('header.price'))->toBe(0.0)
        ->and($r->json('data.0.reaproveitado'))->toBeTrue()
        ->and(debitosDaConta($owner))->toBe(0);
});

it('nova_busca: true força uma busca nova pelo preço cheio', function () {
    [, $owner, $texto] = contaBuscaAceite();
    buscaAnterior($owner);

    $r = postarBusca($texto, ['nova_busca' => true])->assertStatus(202);

    expect((float) $r->json('header.price'))->toBe(3.90)
        ->and($r->json('data.0.reaproveitado'))->toBeFalse();
    Bus::assertBatchCount(1);
});

it('busca da tela, de 25 h atrás ou de outra conta não é reaproveitada', function () {
    [, $owner, $texto] = contaBuscaAceite();
    buscaAnterior($owner, daApi: false);
    buscaAnterior($owner, horas: 25);
    [, $outro] = contaBuscaAceite();
    buscaAnterior($outro);

    expect((float) postarBusca($texto)->assertStatus(202)->json('header.price'))->toBe(3.90);
});

it('segunda busca em andamento na conta: 429 com Retry-After, sem cobrar', function () {
    [, $owner, $texto] = contaBuscaAceite();
    postarBusca($texto)->assertStatus(202);

    $r = postarBusca($texto, ['cpf_cnpj' => '11444777000161'])->assertStatus(429);

    expect($r->headers->get('Retry-After'))->not->toBeNull()
        ->and($r->json('header.billable'))->toBeFalse()
        ->and(debitosDaConta($owner))->toBe(1);
});

it('dois POSTs simultâneos do mesmo documento não cobram duas buscas', function () {
    [$conta, $owner, $texto] = contaBuscaAceite();
    $trava = Cache::lock("api:busca-nacional:{$conta->id}:".DOC_BUSCA_ACEITE, 120);
    $trava->get();

    try {
        postarBusca($texto)->assertStatus(429);
    } finally {
        $trava->release();
    }

    expect(debitosDaConta($owner))->toBe(0);
});

// ---------------------------------------------------------------- menores da revisão (12/11/2026)

it('documento_oficial no corpo é ignorado: a busca não arquiva PDF de tribunal', function () {
    [, , $texto] = contaBuscaAceite();

    postarBusca($texto, ['documento_oficial' => true])->assertStatus(202);

    Bus::assertBatched(fn (PendingBatch $b) => collect($b->jobs->all())->flatten()
        ->every(fn ($job) => ($job->alvo['documento_oficial'] ?? null) === false));
});

it('orçamento usa o nome do cadastro, como o aceite: mesmos tribunais previstos', function () {
    // Hoje nenhum tribunal da busca exige nome (medido 12/11: 31/31 PJ, 21/21 PF). O que exigir
    // (como o PJe do TJBA exige na tela) sumiria do orçamento e apareceria no aceite.
    [, $owner, $texto] = contaBuscaAceite();
    $tribunal = app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', $owner->id)[0];
    config()->set("advocacia.requisitos_alvo.{$tribunal}", ['nome']);
    Participante::create([
        'user_id' => $owner->id, 'cliente_id' => donoTeste($owner->id), 'documento' => DOC_BUSCA_ACEITE,
        'tipo_documento' => 'PJ', 'razao_social' => 'EMPRESA CADASTRADA LTDA',
    ]);

    $orcamento = postarBusca($texto, rota: 'orcamento')->assertOk();
    $aceite = postarBusca($texto)->assertStatus(202);
    $orcado = $orcamento->json('data.0.tribunais_previstos');
    $aceito = $aceite->json('data.0.tribunais_previstos');

    // 20/11/2026: `tribunais_previstos` conta pesquisas (tribunal × grau × sistema); o número de
    // tribunais diferentes vem à parte, igual no orçamento e no aceite, e nunca passa das pesquisas.
    expect($orcamento->json('data.0.tribunais_distintos'))->toBe($aceite->json('data.0.tribunais_distintos'))
        ->and($aceite->json('data.0.tribunais_distintos'))->toBeGreaterThan(0)->toBeLessThanOrEqual($aceito);

    // O aceite também perdia: o `nome` publicado pela spec chegava vazio do corpo e apagava o do
    // cadastro no `array_merge` do alvo.
    expect($aceito)->toBe(count(app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', $owner->id)))
        ->and($orcado)->toBe($aceito);
});

it('a checagem de carga é atômica entre documentos: com a trava de carga presa, 429 sem cobrar', function () {
    [, $owner, $texto] = contaBuscaAceite();
    $trava = Cache::lock('api:busca-nacional:carga', 120);
    $trava->get();

    try {
        $r = postarBusca($texto)->assertStatus(429);
    } finally {
        $trava->release();
    }

    expect($r->headers->get('Retry-After'))->not->toBeNull()
        ->and(debitosDaConta($owner))->toBe(0)
        ->and(ConsultaLote::count())->toBe(0);
});

it('sem saldo: 402, sem lote', function () {
    [, $owner, $texto] = contaBuscaAceite(saldo: 0.0);

    postarBusca($texto)->assertStatus(402);

    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
});

it('CPF ou CNPJ inválido: 422 sem efeito', function () {
    [, $owner, $texto] = contaBuscaAceite();

    postarBusca($texto, ['cpf_cnpj' => '123'])->assertStatus(422);

    expect(ConsultaLote::count())->toBe(0)->and(debitosDaConta($owner))->toBe(0);
});

it('busca anterior que não entregou nenhum tribunal não é reaproveitada', function () {
    [, $owner, $texto] = contaBuscaAceite();
    buscaAnterior($owner, entregues: 0);

    expect((float) postarBusca($texto)->assertStatus(202)->json('header.price'))->toBe(3.90);
});

it('busca anterior que não cobria os tribunais de agora não é reaproveitada', function () {
    [, $owner, $texto] = contaBuscaAceite();
    buscaAnterior($owner, fontes: ['tjsp_esaj_primeiro_grau']);

    expect((float) postarBusca($texto)->assertStatus(202)->json('header.price'))->toBe(3.90);
});

// 20/11/2026: busca guardada com tribunal que FALHOU não devolve a mesma falha por R$ 0,30 — roda de
// novo só esses tribunais, cobra a parte deles e herda o resto.
it('repetir com tribunal que falhou: complemento roda só a falha, cobra a parte dela e herda o resto', function () {
    [, $owner, $texto] = contaBuscaAceite();
    $fontes = app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', $owner->id);
    $falha = $fontes[0];
    $anterior = buscaAnterior($owner, falhas: [$falha]);

    $r = postarBusca($texto)->assertStatus(202);
    $novo = ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'));
    $plano = $novo->resultado_resumo['busca_nacional'];

    expect($novo->id)->not->toBe($anterior->id)
        ->and($r->json('data.0.estado'))->toBe('processando')
        ->and($novo->fontes_selecionadas)->toBe([$falha])
        ->and($plano['complementa'])->toBe($anterior->id)
        ->and($plano['herdadas'])->not->toContain($falha)->toHaveCount(count($fontes) - 1)
        // Parte da falha na origem (0,10) com piso no preço do guardado (0,30).
        ->and((float) $r->json('header.price'))->toBe(0.30)
        ->and($plano['cota_registro_id'])->toBeNull();
    Bus::assertBatched(fn (PendingBatch $b) => $b->queue() === 'api-busca');
});

it('a resposta do complemento traz os herdados da origem, marcados e sem preço', function () {
    [, $owner] = contaBuscaAceite();
    $fontes = app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', $owner->id);
    $anterior = buscaAnterior($owner, falhas: [$fontes[0]]);
    $complemento = buscaAnterior($owner, fontes: [$fontes[0]]);
    $complemento->forceFill(['resultado_resumo' => array_replace_recursive($complemento->resultado_resumo, ['busca_nacional' => [
        'complementa' => $anterior->id, 'herdadas' => array_slice($fontes, 1),
    ]])])->save();

    $dados = ConsultaResultado::where('consulta_lote_id', $complemento->id)->value('resultado_dados');
    $p = app(\App\Services\Api\BuscaNacional\ProjecaoBuscaNacional::class)->projetar($complemento->refresh(), $dados, now());

    $herdados = array_values(array_filter($p['tribunais'], fn ($t) => ($t['herdado'] ?? false) === true));
    expect($p['complemento_de'])->toBe((string) $anterior->id)
        ->and($p['resumo']['tribunais_previstos'])->toBe(count($fontes))
        ->and($p['resumo']['tribunais_com_falha'])->toBe(0)
        ->and($herdados)->toHaveCount(count($fontes) - 1)
        ->and(array_sum(array_column($herdados, 'preco')))->toBe(0.0);
});

it('repetir de novo depois do complemento reaproveita o complemento, sem refazer nada', function () {
    [, $owner, $texto] = contaBuscaAceite();
    $fontes = app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', $owner->id);
    $anterior = buscaAnterior($owner, horas: 2, falhas: [$fontes[0]]);
    $complemento = buscaAnterior($owner, fontes: [$fontes[0]]);
    $complemento->forceFill(['resultado_resumo' => array_replace_recursive($complemento->resultado_resumo, ['busca_nacional' => [
        'complementa' => $anterior->id, 'herdadas' => array_slice($fontes, 1),
    ]])])->save();

    $r = postarBusca($texto)->assertStatus(202);

    expect($r->json('data.0.reaproveitado'))->toBeTrue()
        ->and(ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'))->resultado_resumo['reaproveitado_de'])->toBe($complemento->id);
    Bus::assertNothingBatched();
});
