<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use App\Support\Api\CamposDeAlvo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * `POST /v1/consultas/{slug}` e `GET /v1/consultas/{protocolo}` — Fase 8 do padrão.
 *
 * 🔴 Os testes contam LOTE e SALDO, não só status HTTP. "Respondeu 202" não prova nada sobre
 * dinheiro: o lote 339 cobrou R$ 27,04 e não rodou porque o teste olhava o provider e não o que
 * acontecia entre o catálogo e o motor.
 */
function contaApi(float $saldo = 200.0): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    // A liberação manual (gate de maturidade da API) nasce fechada em toda conta — inclusive aqui.
    liberarApiTeste($owner);
    $conta->refresh();

    // A empresa própria nasce por middleware do grupo `web`, que não roda em rota de API. É a ela
    // que o alvo novo fica associado — `participantes.cliente_id` é NOT NULL.
    App\Models\Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Conta API',
        'razao_social' => 'Conta API',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];

    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta, $owner, $texto];
}

/** @return array<string, string> */
function cabecalhos(string $texto, ?string $chave = null): array
{
    return [
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => $chave ?? (string) Str::uuid(),
    ];
}

beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    Bus::fake();
});

it('aceita com 202, cobra UMA vez e pelo mesmo valor que o orçamento disse', function () {
    [, $owner, $texto] = contaApi();
    $saldoAntes = app(SaldoService::class)->getBalance($owner);

    $orcamento = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);
    $cotado = (float) $orcamento->json('data.0.preco.total');

    Auth::forgetGuards();

    $r = $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);

    $r->assertStatus(202)
        ->assertJsonPath('code', 202)
        // O saldo cai na ACEITAÇÃO, como na tela. Declarar `false` aqui e `true` no fim faria o
        // cliente somar a mesma consulta duas vezes.
        ->assertJsonPath('header.billable', true)
        ->assertJsonPath('header.price', $cotado)
        ->assertJsonPath('data.0.intervalo_consulta_segundos', 10)
        ->assertJsonPath('data.0.escada_polling_s', [10, 10, 30, 60]);

    // 🔴 Orçar e cobrar têm de dar o MESMO número: é a razão de os dois passarem pelo
    // `precificar()`. Divergir aqui é o cliente integrar por um preço e receber outro na fatura.
    expect($cotado)->toBeGreaterThan(0.0);
    expect(round($saldoAntes - app(SaldoService::class)->getBalance($owner), 2))->toBe(round($cotado, 2));

    $lote = ConsultaLote::where('user_id', $owner->id)->first();
    expect($lote)->not->toBeNull();
    expect($lote->fontes_selecionadas)->toBe(['pesquisa_previa_bens']);
    expect($r->json('data.0.protocolo'))->toBe((string) $lote->id);
    expect($r->json('data.0.consultar_em'))->toBe("/v1/consultas/{$lote->id}");
});

it('a mesma Idempotency-Key não cria um segundo lote nem debita de novo', function () {
    [, $owner, $texto] = contaApi();
    $chave = (string) Str::uuid();
    $corpo = ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'];

    $primeira = $this->withHeaders(cabecalhos($texto, $chave))->postJson('/v1/consultas/pesquisa-previa-bens', $corpo);
    $saldoDepoisDaPrimeira = app(SaldoService::class)->getBalance($owner);

    $segunda = $this->withHeaders(cabecalhos($texto, $chave))->postJson('/v1/consultas/pesquisa-previa-bens', $corpo);

    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(1);
    expect(app(SaldoService::class)->getBalance($owner))->toBe($saldoDepoisDaPrimeira);
    expect($segunda->json())->toBe($primeira->json());
    expect($segunda->headers->get('Idempotent-Replayed'))->toBe('true');
});

it('Pesquisa Prévia sem chave externa cria uma nova consulta a cada POST', function () {
    [, $owner, $texto] = contaApi();
    $saldoAntes = app(SaldoService::class)->getBalance($owner);
    $payload = ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'];

    $primeira = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/pesquisa-previa-bens', $payload)->assertStatus(202);
    Auth::forgetGuards();
    $segunda = $this->postJson('/v1/consultas/pesquisa-previa-bens', $payload)
        ->assertStatus(202)->assertHeaderMissing('Idempotent-Replayed');

    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(2)
        ->and($segunda->json('data.0.protocolo'))->not->toBe($primeira->json('data.0.protocolo'))
        ->and(round($saldoAntes - app(SaldoService::class)->getBalance($owner), 2))
        ->toBe(round((float) $primeira->json('header.price') + (float) $segunda->json('header.price'), 2));
});

it('sem saldo responde 402 e NÃO debita nem cria lote', function () {
    [, $owner, $texto] = contaApi(saldo: 0.0);

    $r = $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);

    $r->assertStatus(402)
        ->assertJsonPath('header.billable', false);

    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
    expect(app(SaldoService::class)->getBalance($owner))->toBe(0.0);
});

it('fonte inaplicável ao alvo responde 602 sem cobrar e sem lote', function () {
    [, $owner, $texto] = contaApi();
    $saldoAntes = app(SaldoService::class)->getBalance($owner);

    // Sem UF a Pesquisa Prévia não roda: é por estado, e cada estado é uma cobrança.
    $r = $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197']);

    // HTTP 200: o transporte funcionou. O desfecho vive no `code` (invariante 2).
    $r->assertOk()
        ->assertJsonPath('code', 602)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0);

    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
    expect(app(SaldoService::class)->getBalance($owner))->toBe($saldoAntes);
});

/**
 * 🔴 **Inverso do teste que existia aqui até 2026-11-09.** Ele guardava o `422` do cadastro de PF
 * nova sem `finalidade` declarada (LGPD). O campo saiu da API por decisão do Felipe, e o que
 * precisa de guarda agora é que o CPF novo entre: um 422 sobrevivente recusaria integração por um
 * campo que a doc não publica mais.
 *
 * `nome` vai no payload porque `pesquisa-previa-bens` o exige para CPF (`obrigatorio_pf`) — aquele
 * guard é da ORIGEM e não tem relação com este, mas é o que responde primeiro e esconderia o
 * resultado.
 *
 * 🔴 **O CPF precisa ser VÁLIDO, e o do teste anterior não era.** Ele usava `19839388005`, que não
 * passa no dígito verificador: a recusa que o teste lia como "finalidade obrigatória" era na
 * verdade "Documento inválido", emitida antes daquele guard. A asserção nunca exercitou a regra que
 * dizia guardar — descoberto em 09/11/2026, ao inverter o teste.
 */
it('cadastra pessoa física sem finalidade declarada, e sem bloco de LGPD no alvo', function () {
    [, $owner, $texto] = contaApi();

    $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', [
            'cpf_cnpj' => '44227304873',
            'uf' => 'MS',
            'nome' => 'MARIA DE SOUZA LIMA',
        ])
        ->assertStatus(202);

    $alvo = Participante::where('user_id', $owner->id)->sole();

    expect($alvo->documento)->toBe('44227304873')
        ->and($alvo->origem_ref['fonte'] ?? null)->toBe('api_publica')
        // Sem declaração não há o que guardar: o bloco `lgpd` não é mais gravado por esta rota.
        ->and($alvo->origem_ref)->not->toHaveKey('lgpd');
    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(1);
});

it('reaproveita o alvo já cadastrado em vez de duplicar', function () {
    [, $owner, $texto] = contaApi();
    $participante = Participante::create([
        'user_id' => $owner->id,
        'cliente_id' => $owner->empresaPropria()->id,
        'documento' => '19131243000197',
        'tipo_documento' => 'PJ',
        'razao_social' => 'EMPRESA EXEMPLO',
    ]);

    $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertStatus(202);

    expect(Participante::where('user_id', $owner->id)->count())->toBe(1);
    expect(ConsultaLote::first()->participantes()->pluck('participantes.id')->all())->toBe([$participante->id]);
});

it('o acompanhamento devolve 202 enquanto roda e 200 com o dado quando fecha', function () {
    [, $owner, $texto] = contaApi();

    $criacao = $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);
    $protocolo = $criacao->json('data.0.protocolo');

    Auth::forgetGuards();
    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$protocolo}")
        ->assertStatus(202)
        ->assertJsonPath('data.0.estado', 'processando')
        ->assertJsonPath('data.0.intervalo_consulta_segundos', 10);

    $lote = ConsultaLote::find((int) $protocolo);
    $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => Participante::where('user_id', $owner->id)->value('id'),
        'status' => 'sucesso',
        'resultado_dados' => [
            'pesquisa_previa_bens' => ['status' => 'Positiva', 'total_registros' => 2, 'site_receipt' => 'https://x/recibo.pdf'],
            // Chave de OUTRA fonte: não pode vazar na resposta — o cliente não pediu nem pagou.
            'cnd_federal' => ['status' => 'Negativa'],
        ],
        'consultado_em' => now(),
    ]);

    Auth::forgetGuards();
    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson("/v1/consultas/{$protocolo}");

    $r->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('header.billable', true)
        // 🔴 Na RAIZ de `data[0]`, que é onde `camposResposta()` da spec publica o campo. Enquanto
        // a resposta vinha como `data.0.pesquisa_previa_bens.total_registros`, quem escreveu o
        // cliente pela doc lia `null` em tudo.
        ->assertJsonPath('data.0.total_registros', 2);

    // A chave interna da fonte não é contrato de ninguém e não aparece.
    expect($r->json('data.0'))->not->toHaveKey('pesquisa_previa_bens');
    expect($r->json('data.0'))->not->toHaveKey('cnd_federal');
    expect($r->json('site_receipts'))->toBe(['https://x/recibo.pdf']);
});

it('as APIs ONR orientam dez segundos enquanto processam sem cobrar nem chamar a origem', function (string $fonte) {
    [, $owner, $texto] = $fonte === 'pesquisa_previa_bens' ? contaApi() : contaRiDigital();
    $lote = ConsultaLote::forceCreate([
        'user_id' => $owner->id,
        'cliente_id' => $owner->empresaPropria()->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'origem' => ConsultaLote::ORIGEM_API,
        'fontes_selecionadas' => [$fonte],
        'total_participantes' => 1,
        'creditos_cobrados' => 7.62,
        'tab_id' => (string) Str::uuid(),
    ]);
    $saldo = app(SaldoService::class)->getBalance($owner);
    \Illuminate\Support\Facades\Http::fake();
    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertStatus(202)
        ->assertJsonPath('data.0.intervalo_consulta_segundos', 10);

    expect(app(SaldoService::class)->getBalance($owner))->toBe($saldo)
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(1);
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->with(['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao']);

it('o acompanhamento não entrega protocolo de outra conta', function () {
    [, , $textoA] = contaApi();
    [, , $textoB] = contaApi();

    $protocolo = $this->withHeaders(cabecalhos($textoA))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->json('data.0.protocolo');

    Auth::forgetGuards();

    // Mesma resposta de protocolo inexistente: distinguir os dois conta a quem procura que o
    // número existe em algum lugar.
    $this->withHeader('Authorization', "Bearer {$textoB}")
        ->getJson("/v1/consultas/{$protocolo}")
        ->assertStatus(404);
});

it('o acompanhamento exige o escopo da fonte que o protocolo executou', function () {
    [$conta, , $texto] = contaApi();

    $protocolo = $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->json('data.0.protocolo');

    // 🔴 O protocolo é um número na URL: sem conferir o escopo contra a FONTE que aquele lote
    // executou, um token de outra consulta leria o resultado desta.
    $outro = $conta->createToken('escopo de outra coisa', ['consultas:outra-coisa']);

    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$outro->plainTextToken}")
        ->getJson("/v1/consultas/{$protocolo}")
        ->assertStatus(403)
        ->assertJsonPath('code', 403);
});

it('cobra a escada do plano: a API paga o mesmo preço da tela', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_federal']);

    $semPlano = User::factory()->create();
    $corporativo = User::factory()->create();
    App\Models\AccountSubscription::create([
        'user_id' => $corporativo->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    // O endpoint que cobra não tem tabela própria: ele chama este `precificar()`. É o que garante
    // que o preço da tela seja o preço da API — e, no Corporativo, o mesmo repasse nos dois.
    // Sem plano, a `cnd_federal` sai pelo Gratuito da categoria `certidoes`
    // (`advocacia.preco_gratuito_por_categoria`), R$ 4,90; o R$ 1,00 escrito aqui era de antes do
    // preço por categoria.
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precificar(['cnd_federal'], $semPlano->id)['total'])->toBe(4.90);

    // 🔴 O Corporativo tem DUAS regras de preço, e a ordem entre elas é o que este bloco tranca:
    // na cascata do `precoDe()`, `inclusaNoPlano()` (R$ 0) vem ANTES de `precoAoCustoPara()`.
    //
    // A linha de baixo já mediu as duas com a MESMA fonte, e apodreceu em silêncio: escrita em
    // 2026-09-02 contra a `cnd_federal` "ao custo", ela passou a falhar em 2026-09-04, quando a
    // fonte entrou nas inclusas do Corporativo (robô próprio — o seeder guarda o cálculo dos ~2
    // em 10 que ainda caem no fallback pago). Uma fonte por regra, e a premissa afirmada.
    // A lista desceu do `enterprise` para o `corporativo` (Escritório) na cascata de 2026-09-14
    // (D2). O invariante é da LISTA, não do tier: onde ela morar, é robô/integração nossa.
    // 🔴 A LISTA morreu na escada (cotas de 14/10/2026): `EscadaPlanos::capabilities()` devolve
    // `fontes_inclusas => []` e o seeder faz `array_replace`, então todo plano da escada — o
    // `corporativo` inclusive — fica sem lista, como a produção confirma. A gratuidade do topo
    // vem da CORTESIA e da franquia (`CatalogoFontesAvulsas::regraComercial()`), que é o que as
    // três asserções abaixo medem. A lista no seeder segue para plano fora da escada.
    $inclusas = SubscriptionPlan::where('codigo', 'corporativo')->first()->capabilities['fontes_inclusas'] ?? [];
    expect($inclusas)->toBe([]);

    // 1) Fonte de robô próprio → R$ 0 pela cortesia do tier.
    expect($catalogo->precificar(['cnd_federal'], $corporativo->id)['total'])->toBe(0.0);

    // 2) Dentro da FRANQUIA (2026-09-14, D1) → R$ 0 também na fonte que não é inclusa por lista:
    //    a cortesia do tier cobre toda a InfoSimples enquanto a franquia tem saldo.
    expect($catalogo->precificar(['cade_processos'], $corporativo->id)['total'])->toBe(0.0);

    // 3) ACIMA da cota → a extraordinária do topo volta a ser cobrada.
    //
    // 🔴 O medidor MUDOU na escada de 2026-10: quem conta consulta usada é
    // `franquia_consumos` (`FranquiaCota::usado`), não mais o acumulado em reais de
    // `provedor_custos` — e por isso este bloco enchia 3.000 linhas de custo sem mover o
    // ponteiro, deixando a asserção presa no R$ 0 da cortesia.
    App\Models\Account::create(['owner_user_id' => $corporativo->id, 'nome' => 'Conta']);
    $contaId = $corporativo->fresh()->accountOwner()->ownedAccount->id;
    App\Models\FranquiaConsumoRegistro::create([
        'account_id' => $contaId,
        'eixo' => App\Support\Consultas\EixoFranquia::CONSULTAS,
        'unidades' => (int) app(App\Services\Entitlements\EntitlementService::class)
            ->consultasInclusasMes($corporativo->fresh()),
        'fonte_chave' => 'crf_fgts', 'alvo_chave' => 'alvo', 'created_at' => now(),
    ]);

    // Fora da cota o tier volta ao REPASSE MEDIDO (`modo_consultas => 'custo'` em
    // `regraComercial`), e não à extraordinária de (custo + R$ 0,10) / 0,85 da escada pública:
    // medido em 29/10/2026, R$ 0,24 — o próprio custo de provedor.
    expect(app(CatalogoFontesAvulsas::class)->precificar(['cade_processos'], $corporativo->fresh()->id)['total'])
        ->toBe((float) config('advocacia.custo_provedor.cade_processos'));
});

/*
|--------------------------------------------------------------------------
| RI Digital — visualização de matrícula e certidão de inteiro teor
|--------------------------------------------------------------------------
|
| As duas endereçam o IMÓVEL, não a pessoa: `cpf_cnpj` é o consulente, e quem localiza o documento
| são os quatro campos `imovel_*`. Foi o que quebrou a premissa do controller, escrito quando a
| única API era a Pesquisa Prévia (alvo = documento + UF).
*/

/** Conta com escopo das três APIs do registro de imóveis. */
function contaRiDigital(float $saldo = 500.0): array
{
    // Admin: a certidão de inteiro teor é só de teste interno desde 2026-10-16 (`somenteAdmin`).
    $owner = User::factory()->create(['empresa' => 'Parceiro RI', 'is_admin' => true]);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    App\Models\Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Parceiro RI',
        'razao_social' => 'Parceiro RI',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', [
        'consultas:visualizacao-matricula',
        'consultas:certidao-inteiro-teor',
    ])['texto'];

    app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');

    return [$conta, $owner, $texto];
}

/** `Participante` não tem factory neste projeto: os demais testes o criam à mão, com o mesmo par. */
function participanteDeTeste(User $owner): Participante
{
    return Participante::create([
        'user_id' => $owner->id,
        'cliente_id' => $owner->empresaPropria()->id,
        'documento' => '19131243000197',
        'tipo_documento' => 'PJ',
        'razao_social' => 'EMPRESA EXEMPLO',
    ]);
}

/** @return array<string, mixed> */
function imovelDeTeste(): array
{
    return [
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ];
}

it('as duas APIs do RI Digital respondem na rota, com escopo próprio', function () {
    [, , $texto] = contaRiDigital();

    foreach (['visualizacao-matricula', 'certidao-inteiro-teor'] as $slug) {
        Auth::forgetGuards();

        // 404 seria "não existe endpoint"; o que se prova aqui é que a rota existe e o escopo passa.
        // O desfecho depende da cotação na origem, que não roda em teste — por isso o assert é
        // sobre o que NÃO pode acontecer.
        $r = $this->withHeaders(cabecalhos($texto))->postJson("/v1/consultas/{$slug}", imovelDeTeste());

        expect($r->status())->not->toBe(404);
        expect($r->status())->not->toBe(403);
    }
});

it('o token de uma das APIs do RI Digital não abre a outra', function () {
    [$conta, $owner] = contaRiDigital();
    // Token ANTIGO, de escopo único: desde 2026-10-16 o emitido vale para todas, mas o de antes
    // continua preso à fonte dele.
    $soVisualizacao = $conta->createToken('Só visualização', ['consultas:visualizacao-matricula'])->plainTextToken;

    Auth::forgetGuards();

    // 🔴 A certidão custa ~7,5× a visualização. Escopo por fonte é o que impede o token barato de
    // comprar o caro.
    $this->withHeaders(cabecalhos($soVisualizacao))
        ->postJson('/v1/consultas/certidao-inteiro-teor', imovelDeTeste())
        ->assertStatus(403);
});

it('o payload chega ao alvo — inclusive o parâmetro opcional que não é requisito da fonte', function () {
    // ⚠️ Este teste lia `$lote->alvos_selecionados[0]` — uma coluna que NÃO EXISTE em
    // `consulta_lotes` (conferido no schema em 2026-09-01). O `?? []` devolvia array vazio e o
    // `if ($lote === null) return;` engolia o resto, então ele passava sem provar nada: verde
    // vacuoso sobre o `imovel_finalidade`, que é justamente a regressão que ele diz cobrir.
    //
    // A prova real é a lista de campos que os controllers leem do payload — o mesmo
    // `CamposDeAlvo` que o executar e o orçar usam, sem depender de a origem ter cotação no
    // ambiente de teste.
    $spec = app(App\Services\Api\CatalogoApisProprias::class)->porSlug('visualizacao-matricula');

    $request = Illuminate\Http\Request::create('/v1/consultas/visualizacao-matricula', 'POST', imovelDeTeste() + [
        // Declaração jurídica ao cartório, publicada pela spec e NÃO listada em
        // `advocacia.requisitos_alvo` (que só tem o obrigatório). Antes do `CamposDeAlvo` ela era
        // descartada em silêncio e todo pedido saía no padrão.
        'imovel_finalidade' => 1,
    ]);

    $alvo = CamposDeAlvo::daRequisicao($request, $spec);

    expect($alvo['imovel_matricula'])->toBe('21916');
    expect($alvo['imovel_finalidade'])->toBe('1');
});

it('o acompanhamento troca o path interno do arquivo por uma URL que não expira', function () {
    [, $owner, $texto] = contaRiDigital();

    $lote = ConsultaLote::create([
        'user_id' => $owner->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => ['registradores_matricula'],
        'total_participantes' => 1,
        'creditos_cobrados' => 28.85,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => participanteDeTeste($owner)->id,
        'resultado_dados' => [
            'registradores_matricula' => [
                'status_consulta' => 'SUCESSO',
                'identificadores' => ['numero_pedido' => 'VM030158741'],
                // Path do disco: é o ponteiro INTERNO, e carrega o id do dono da conta.
                'comprovante_arquivo' => "comprovantes/{$owner->id}/2026/matricula.pdf",
                // URL da origem: assinada, morre em ~7 dias.
                'comprovante' => 'https://origem/expira-em-7-dias.pdf',
            ],
        ],
        'consultado_em' => now(),
    ]);

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson("/v1/consultas/{$lote->id}");

    $r->assertOk();

    $bloco = $r->json('data.0');

    // 🔴 O path do disco não vaza: não serve ao cliente e revela o id interno do dono.
    expect($bloco)->not->toHaveKey('comprovante_arquivo');

    // A entrega é a nossa URL, que autentica com o mesmo Bearer e lê o arquivo arquivado.
    expect($bloco['documento_url'])->toEndWith("/v1/consultas/{$lote->id}/documento");

    // A da origem continua em `site_receipts[]`, para auditoria — nunca como a entrega.
    expect($r->json('site_receipts'))->toBe(['https://origem/expira-em-7-dias.pdf']);
});

it('entrega os mesmos bytes do comprovante arquivado sem regerar nem acessar a origem', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $disco = \Illuminate\Support\Facades\Storage::fake('local');
    [, $owner, $token] = contaApi();
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => ['pesquisa_previa_bens'], 'total_participantes' => 1, 'creditos_cobrados' => 0,
    ]);
    $arquivo = app(\App\Services\Consultas\ComprovanteArquivador::class)->arquivarPesquisaPrevia(
        $owner->id, 'Pesquisa Prévia', ['pesquisado_documento' => '12345678909', 'protocolo' => 'PP-TESTE',
            'ocorrencia' => false, 'imoveis' => [], 'uf' => 'SP'],
    );
    expect($arquivo)->not->toBeNull();
    $pdf = $disco->get($arquivo['path']);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => participanteDeTeste($owner)->id,
        'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => ['comprovante_arquivo' => $arquivo['path'], 'comprovante_sintetico' => true]],
        'consultado_em' => now(),
    ]);
    $this->mock(\App\Support\Pdf\Comprovante::class)->shouldNotReceive('gerar');

    Auth::forgetGuards();
    $download = $this->withHeader('Authorization', "Bearer {$token}")->get("/v1/consultas/{$lote->id}/documento");
    $download->assertOk()->assertDownload()->assertHeader('Content-Type', 'application/pdf');
    expect(hash('sha256', $download->streamedContent()))->toBe(hash('sha256', $pdf));
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('o download do documento exige o escopo da fonte daquele protocolo', function () {
    [$conta, $owner, $texto] = contaRiDigital();

    $lote = ConsultaLote::create([
        'user_id' => $owner->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => ['registradores_certidao'],
        'total_participantes' => 1,
        'creditos_cobrados' => 96.83,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => participanteDeTeste($owner)->id,
        'resultado_dados' => [
            'registradores_certidao' => ['comprovante' => 'https://origem/certidao.pdf'],
        ],
        'consultado_em' => now(),
    ]);

    // Token antigo, sem o escopo da certidão: não baixa o documento dela.
    $outro = $conta->createToken('Só visualização', ['consultas:visualizacao-matricula'])->plainTextToken;

    Auth::forgetGuards();
    $this->withHeader('Authorization', "Bearer {$outro}")
        ->getJson("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(403);

    Auth::forgetGuards();

    // Com o escopo certo e SEM arquivo local: desde a cópia sem identificação do requerente
    // ({@see \App\Services\Consultas\Cartorio\DocumentoSemRequerente}), o documento de cartório
    // não cai mais no link da origem. O PDF da origem traz o "SOLICITADO POR:", que é justamente o
    // que a cópia existe para ocultar: entregá-lo vazaria o requerente. Falha fechada, em 422.
    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(422)
        ->assertJsonPath('header.billable', false);
});

it('o documento de outra conta responde 404, igual a protocolo inexistente', function () {
    [, , $textoA] = contaRiDigital();
    [, $ownerB] = contaRiDigital();

    $lote = ConsultaLote::create([
        'user_id' => $ownerB->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => ['registradores_matricula'],
        'total_participantes' => 1,
    ]);

    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$textoA}")
        ->getJson("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(404);
});

/**
 * O bloco que a fonte de duas etapas grava enquanto o cartório não entregou.
 *
 * @param  array<string, mixed>  $extra
 */
function loteEmEmissao(User $owner, string $chaveFonte, array $extra = []): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $owner->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => [$chaveFonte],
        'total_participantes' => 1,
        'creditos_cobrados' => 96.83,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => participanteDeTeste($owner)->id,
        'resultado_dados' => [$chaveFonte => array_merge([
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => 'CT030158741'],
            'previsao_entrega_em' => now()->addHours(4)->toIso8601String(),
            'mensagem' => 'Pedido protocolado no cartório. A certidão chega em cerca de 4 horas úteis.',
        ], $extra)],
        'consultado_em' => now(),
    ]);

    return $lote;
}

it('certidão em emissão responde 202, e NUNCA 200 — o documento ainda não existe', function () {
    [, $owner, $texto] = contaRiDigital();

    $lote = loteEmEmissao($owner, 'registradores_certidao');

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson("/v1/consultas/{$lote->id}");

    // 🔴 O lote fecha em `EM_EMISSAO` e o cartório entrega ~4 h ÚTEIS depois. Enquanto isto saía
    // como `200`, o cliente que para de fazer polling no primeiro `200` — que é o que a nossa doc
    // manda — nunca receberia a certidão que pagou. E a certidão é a única fonte SEM rota de
    // reconciliação: perder o protocolo é perder o documento e o emolumento.
    $r->assertStatus(202)
        ->assertJsonPath('code', 202)
        ->assertJsonPath('data.0.estado', 'em_emissao')
        ->assertJsonPath('data.0.numero_pedido', 'CT030158741')
        // O saldo caiu na aceitação: declarar `false` aqui faria o cliente somar duas vezes.
        ->assertJsonPath('header.billable', true)
        ->assertJsonPath('header.price', 96.83);

    expect($r->json('data.0.previsao_entrega_em'))->not->toBeNull();

    // Decisão de 16/10/2026: as três APIs ONR orientam 10 s, inclusive em emissão.
    // A previsão do cartório continua separada da frequência de checagem local.
    expect($r->json('data.0.intervalo_consulta_segundos'))->toBe(10);

    // Não anuncia documento que não existe.
    expect($r->json('data.0'))->not->toHaveKey('documento_url');
});

it('quando o cartório entrega, o MESMO protocolo passa a 200 com a URL estável', function () {
    [, $owner, $texto] = contaRiDigital();

    $lote = loteEmEmissao($owner, 'registradores_certidao');

    // O que `CertidaoPedidoService::concluir()` faz horas depois.
    $resultado = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();
    $resultado->update(['resultado_dados' => ['registradores_certidao' => [
        'status_consulta' => 'SUCESSO',
        'status' => 'Emitida',
        'identificadores' => ['numero_pedido' => 'CT030158741'],
        'certidao_codigo' => '1234-5678-9012',
        'comprovante_arquivo' => "comprovantes/{$owner->id}/2026/certidao.pdf",
        'comprovante' => 'https://origem/expira-em-7-dias.pdf',
    ]]]);

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson("/v1/consultas/{$lote->id}");

    $r->assertOk()
        ->assertJsonPath('code', 200)
        // Na RAIZ, como a spec publica — e o `certidao_codigo` é o que um terceiro usa para
        // conferir a assinatura do cartório.
        ->assertJsonPath('data.0.status_consulta', 'SUCESSO')
        ->assertJsonPath('data.0.certidao_codigo', '1234-5678-9012')
        ->assertJsonPath('data.0.identificadores.numero_pedido', 'CT030158741');

    expect($r->json('data.0.documento_url'))->toEndWith("/v1/consultas/{$lote->id}/documento");
    expect($r->json('data.0'))->not->toHaveKey('comprovante_arquivo');
});

it('pedido que morreu na origem responde 615 e diz que nada foi cobrado', function () {
    [, $owner, $texto] = contaRiDigital();

    // O terminal que `CertidaoPedidoService::marcarBlocoComoFalho()` escreve quando o sweep
    // desiste — e o `estornar()` já devolveu o valor.
    $lote = loteEmEmissao($owner, 'registradores_certidao', [
        'status_consulta' => 'INDISPONIVEL',
        'mensagem' => 'O pedido não foi concluído e o valor já voltou integralmente para o seu saldo.',
    ]);

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson("/v1/consultas/{$lote->id}");

    // HTTP 200 com `code` 6xx é a invariante 2: o status fala de transporte, o desfecho vive no
    // `code`. Antes disto o bloco saía como sucesso, anunciando um documento que nunca existirá.
    $r->assertOk()
        ->assertJsonPath('code', 615)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0);

    expect(implode(' ', $r->json('errors')))->toContain('voltou integralmente');
});

it('baixar o documento em emissão responde 202, não "concluiu sem documento"', function () {
    [, $owner, $texto] = contaRiDigital();

    $lote = loteEmEmissao($owner, 'registradores_certidao');

    Auth::forgetGuards();

    // A frase antiga ("A consulta concluiu, mas não há documento arquivado nem link vivo") é falsa
    // durante a emissão e mandava o integrador ao suporte por causa de uma espera normal.
    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(202)
        ->assertJsonPath('code', 202)
        ->assertJsonPath('data.0.estado', 'em_emissao')
        ->assertJsonPath('data.0.intervalo_consulta_segundos', 10)
        ->assertJsonPath('data.0.consultar_em', "/v1/consultas/{$lote->id}");
});

it('em emissão, o download nunca entrega arquivo — nem com um comprovante no bloco', function () {
    // 🔴 Pedido #85 (2026-10-08): o recibo do pedido chegou a ser tomado pela certidão. Em
    // `EM_EMISSAO` o documento vendido ainda não existe, por definição: qualquer arquivo no bloco
    // é provisório, e `documento_url` é "A ENTREGA" no contrato publicado.
    [, $owner, $texto] = contaRiDigital();
    \Illuminate\Support\Facades\Storage::fake('local');
    $path = "comprovantes/{$owner->id}/2026/10/recibo.pdf";
    \Illuminate\Support\Facades\Storage::disk('local')->put($path, '%PDF-1.4 recibo do pedido');

    $lote = loteEmEmissao($owner, 'registradores_certidao', [
        'comprovante' => 'https://origem.test/recibo-do-pedido.pdf',
        'comprovante_arquivo' => $path,
    ]);

    Auth::forgetGuards();

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(202)
        ->assertJsonPath('data.0.estado', 'em_emissao');
});

it('chave da fonte com nome de envelope não é achatada — o envelope vence', function () {
    [, $owner, $texto] = contaRiDigital();

    $lote = ConsultaLote::create([
        'user_id' => $owner->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => ['registradores_matricula'],
        'total_participantes' => 1,
        'creditos_cobrados' => 28.85,
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => participanteDeTeste($owner)->id,
        'resultado_dados' => ['registradores_matricula' => [
            'status_consulta' => 'SUCESSO',
            // 🔴 Não é hipótese: o `estado` de uma fonte já colidiu com o do transporte e fez toda
            // impressão bem-sucedida chegar marcada como falha (playbook §3.1).
            'header' => ['algo' => 'da fonte'],
        ]],
        'consultado_em' => now(),
    ]);

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson("/v1/consultas/{$lote->id}");

    // O envelope continua íntegro: `header` é o do transporte, e o bloco fica aninhado.
    $r->assertOk()->assertJsonPath('header.billable', true);

    expect($r->json('header'))->toHaveKey('request_id');
    expect($r->json('data.0.registradores_matricula.status_consulta'))->toBe('SUCESSO');
});

it('o orçamento monta o alvo com os MESMOS campos que a execução', function () {
    // 🔴 A regressão que isto tranca: `camposDeAlvoDaSpec` existia só no controller que COBRA, e o
    // orçamento respondia sobre um alvo com menos campos do que o que seria executado.
    $spec = app(App\Services\Api\CatalogoApisProprias::class)->porSlug('visualizacao-matricula');

    $nomes = CamposDeAlvo::nomes($spec);

    // Obrigatórios da fonte (`advocacia.requisitos_alvo`) e o OPCIONAL que só a spec publica.
    expect($nomes)->toContain('imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf');
    expect($nomes)->toContain('imovel_finalidade');

    // O que o controller trata por nome próprio não vira campo de alvo — dois valores para o mesmo
    // conceito é como um deles passa a divergir. E cabeçalho HTTP nunca é campo de corpo.
    expect($nomes)->not->toContain('cpf_cnpj');
    expect($nomes)->not->toContain('finalidade');
    expect($nomes)->not->toContain('Idempotency-Key');

    $request = Illuminate\Http\Request::create('/v1/orcamento/visualizacao-matricula', 'POST', [
        'imovel_matricula' => '21916',
        'imovel_finalidade' => 1,
        'imovel_uf' => 'sp',
    ]);

    $alvo = CamposDeAlvo::daRequisicao($request, $spec);

    expect($alvo['imovel_finalidade'])->toBe('1');
    // UF viaja em maiúscula, aqui como no executar.
    expect($alvo['imovel_uf'])->toBe('SP');
});

it('a API cobra a margem do CANAL, não a do tier do plano', function () {
    $fonte = app(App\Services\Consultas\FonteRegistry::class)->get('pesquisa_previa_bens');
    $emolumento = (float) config('rpa.onr.cobertura_por_uf.SP.valor');

    // Usuário SEM plano: na tela cai no piso conservador de 25% (`PADRAO_PCT`).
    $semPlano = User::factory()->create();
    $base = ['user_id' => $semPlano->id, 'uf' => 'SP'];

    expect($fonte->precoPara($base))->toEqualWithDelta($emolumento + 29.90, 0.01);

    // 🔴 Pela API, 10% — independente de plano. Quem integra é REVENDEDOR e precisa de margem
    // própria em cima da nossa; sem este eixo ele pagava os 25% do "demais" (chega sem assinatura),
    // mais caro que o cliente Corporativo da tela, que é o inverso de um canal de revenda.
    $porApi = $base + ['canal' => App\Support\Consultas\MargemOnrResolver::CANAL_API];

    // Sem plano, a API cobra o MESMO da tela (Felipe, 25/11/2026). A tabela `api.onr_taxas`
    // (9,90/14,90/19,90) ficou para plano contratado sem degrau.
    expect($fonte->precoPara($porApi))->toEqualWithDelta($emolumento + 29.90, 0.01);

    // O canal vence o tier nos dois sentidos: o Corporativo (5%) também paga 10% pela API — o
    // número é do canal, não um teto nem um piso sobre a escada.
    config()->set('api.margem_onr_pct', 10.0);
    expect($fonte->precoPara($porApi))->toBeGreaterThan($fonte->precoPara($base + ['canal' => 'tela']) * 0.4);
});

it('orçamento e execução cobram o MESMO valor — o canal está nos dois', function () {
    [, $owner, $texto] = contaApi();

    $orcado = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->json('data.0.preco.total');

    Auth::forgetGuards();

    $cobrado = $this->withHeaders(cabecalhos($texto))
        ->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->json('header.price');

    // 🔴 A regressão que isto tranca: o `canal` posto só no controller que COBRA faria o orçamento
    // responder com a margem de tier e a fatura sair com a de API. Orçamento que não bate com a
    // fatura é pior que não orçar — é o defeito que o endpoint de orçamento existe para impedir.
    expect($orcado)->not->toBeNull();
    expect((float) $cobrado)->toEqualWithDelta((float) $orcado, 0.01);
});

it('o cliente não escolhe a própria margem mandando `canal` no payload', function () {
    [, $owner, $texto] = contaApi();
    // Sem cota: dentro dela o cartório sai só pelo emolumento (2026-10-15) e a margem sumiria da prova.
    $plano = $owner->fresh()->subscription->plan;
    // Cota diária (08/12/2026): o degrau do cartório sai da cota do dia, então ela zera também.
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_mes' => 0, 'consultas_inclusas_dia' => 0, 'cartorio_inclusos_dia' => 0])]);

    $emolumento = (float) config('rpa.onr.cobertura_por_uf.MS.valor');

    $r = $this->withHeaders(cabecalhos($texto))->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '19131243000197',
        'uf' => 'MS',
        // Campos do SERVIDOR, mandados pelo cliente. `array_merge` deixa o último vencer, e as
        // chaves que decidem QUANTO se cobra e de QUEM entram depois do payload por isto.
        'canal' => 'promocional',
        'user_id' => 999999,
    ]);

    // 🔴 A prova é o PREÇO, não o alvo persistido: continua a margem de API (10%), não uma que o
    // cliente tenha escolhido — nem a de tier, nem uma inventada.
    expect((float) $r->json('header.price'))->toEqualWithDelta($emolumento + (float) config('api.onr_taxas.pesquisa_previa_bens'), 0.01);
});

it('TJGO orça e executa o mesmo recorte, mantendo idempotência e preço', function () {
    config(['consultas.providers.projudi_tjgo.habilitado' => true, 'rpa.proxy_residencial.ativo' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos_primeiro_grau']]);
    [$conta, $owner] = contaApi();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'TJGO', ['consultas:processos-tjgo-primeiro-grau'])['texto'];
    $body = ['cpf_cnpj' => '00000000000191', 'pagina' => 2, 'status_processo' => 'arquivado'];
    $orc = $this->withHeader('Authorization', "Bearer {$texto}")->postJson('/v1/orcamento/processos-tjgo-primeiro-grau', $body);
    $orc->assertOk();
    $cotado = (float) $orc->json('data.0.preco.total');
    $saldo = app(SaldoService::class)->getBalance($owner);
    Auth::forgetGuards();
    $headers = cabecalhos($texto);
    $r = $this->withHeaders($headers)->postJson('/v1/consultas/processos-tjgo-primeiro-grau', $body);
    $r->assertStatus(202)->assertJsonPath('header.price', $cotado);
    Bus::assertBatched(fn ($batch) => collect($batch->jobs)->contains(fn ($job) => $job instanceof \App\Jobs\ProcessarConsultaJob && ($job->alvo['status_processo'] ?? '') === 'arquivado' && (string) ($job->alvo['pagina'] ?? '') === '2'));
    $lote = ConsultaLote::where('user_id', $owner->id)->firstOrFail();
    expect($lote->fontes_selecionadas)->toBe(['tjgo_projudi_processos_primeiro_grau']);
    expect(round($saldo - app(SaldoService::class)->getBalance($owner), 2))->toBe(round($cotado, 2));
    Auth::forgetGuards();
    $this->withHeaders($headers)->postJson('/v1/consultas/processos-tjgo-primeiro-grau', $body)->assertStatus(202);
    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(1);
    $spec = app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('processos-tjgo-primeiro-grau');
    $campos = CamposDeAlvo::daRequisicao(\Illuminate\Http\Request::create('/', 'POST', $body), $spec);
    expect($campos['status_processo'])->toBe('arquivado')->and($campos['pagina'])->toBe('2');
});

it('TJGO recusa página e recorte inválidos em orçamento e execução antes de cobrar', function () {
    [$conta, $owner] = contaApi();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'TJGO', ['consultas:processos-tjgo-primeiro-grau'])['texto'];
    foreach (['orcamento', 'consultas'] as $rota) {
        Auth::forgetGuards();
        $this->withHeaders(cabecalhos($texto))->postJson('/v1/'.$rota.'/processos-tjgo-primeiro-grau', ['cpf_cnpj' => '00000000000191', 'pagina' => 41, 'status_processo' => 'inventado'])->assertStatus(422);
    }
    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
});

it('TJGO entrega os campos documentados na raiz de data e preserva paginação', function () {
    config(['consultas.providers.projudi_tjgo.habilitado' => true, 'rpa.proxy_residencial.ativo' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos_primeiro_grau']]);
    [$conta, $owner] = contaApi();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'TJGO contrato', ['consultas:processos-tjgo-primeiro-grau'])['texto'];
    $r = $this->withHeaders(cabecalhos($texto))->postJson('/v1/consultas/processos-tjgo-primeiro-grau', ['cpf_cnpj' => '00000000000191']);
    $r->assertStatus(202);
    $lote = ConsultaLote::findOrFail((int) $r->json('data.0.protocolo'));
    $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    $bloco = ['status' => 'Positiva', 'mensagem' => 'Recorte público paginado.', 'registros' => [],
        'pagina_atual' => 1, 'total_paginas' => 3, 'tem_mais_paginas' => true];
    ConsultaResultado::create(['consulta_lote_id' => $lote->id,
        'participante_id' => Participante::where('user_id', $owner->id)->value('id'),
        'status' => 'sucesso', 'resultado_dados' => ['tjgo_projudi_processos_primeiro_grau' => $bloco], 'consultado_em' => now()]);
    Auth::forgetGuards();
    $resposta = $this->withHeader('Authorization', "Bearer {$texto}")->getJson('/v1/consultas/'.$lote->id)->assertOk();
    $spec = app(\App\Services\Api\EspecificacaoProcessosTjgoPrimeiroGrau::class);
    foreach ($spec->camposResposta() as $campo) {
        expect(data_get($bloco, $campo['caminho']))->not->toBeNull();
        $resposta->assertJsonPath('data.0.'.$campo['caminho'], data_get($bloco, $campo['caminho']));
    }
    expect($resposta->json('data.0'))->not->toHaveKey('tjgo_projudi_processos_primeiro_grau')
        ->and($spec->exemploResposta())->not->toHaveKey('tjgo_projudi_processos_primeiro_grau');
});

/*
 * 🔴 Lotes #1105/#1106 e #1111–#1114 (2026-11-11, integração da LM Corretora): seis pedidos da
 * certidão do TJMG aceitos com `202`, R$ 0,33 debitados em cada um e nenhum protocolo no tribunal
 * — a comarca não era decidível, o job recusou dentro do lote e o fechamento estornou. O orçamento
 * tinha dito `disponivel: true` no segundo anterior, porque a matriz da porta não pergunta
 * `aplicavelPara()`: ela lê `requisitos_alvo`, `FonteRecusaDefinitiva` e `FonteCoberturaAlvo`, e
 * esta fonte não declarava nenhum dos três.
 *
 * O teste conta LOTE e SALDO: "respondeu 422" não prova o conserto, o que prova é não ter débito
 * nem lote — e o texto nomear o campo que faltou, que é o que o integrador copia.
 */
it('TJMG sem comarca recusa na porta, sem lote e sem debito, e o orcamento concorda', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['certidao_tjmg_civel']]);
    [$conta, $owner] = contaApi();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'TJMG', ['consultas:certidao-tjmg-civel'])['texto'];
    $saldo = app(SaldoService::class)->getBalance($owner);
    $body = ['cpf_cnpj' => '11144477735', 'nome' => 'FULANO DE TAL'];

    $orc = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/certidao-tjmg-civel', $body)->assertOk();

    expect($orc->json('data.0.disponivel'))->toBeFalse()
        ->and($orc->json('data.0.motivo'))->toContain('comarca_id')
        // Preço `null`, nunca zero: zero se lê como "de graça".
        ->and($orc->json('data.0.preco.total'))->toBeNull();

    Auth::forgetGuards();
    $r = $this->withHeaders(cabecalhos($texto))->postJson('/v1/consultas/certidao-tjmg-civel', $body);

    // Invariante 2 do padrão: quem diz o desfecho é o `code`, não o HTTP — célula excluída é
    // `602` (fatal permanente) com `200` de transporte, e sem cobrar.
    $r->assertOk()->assertJsonPath('code', 602);
    expect($r->json('code_message'))->toContain('comarca_id')
        ->and($r->json('header.billable'))->toBeFalse()
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0)
        ->and(app(SaldoService::class)->getBalance($owner))->toBe($saldo);
});

it('orcamento do TJMG devolve a comarca deduzida de municipio que NAO e sede', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['certidao_tjmg_civel']]);
    [$conta, $owner] = contaApi();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'TJMG', ['consultas:certidao-tjmg-civel'])['texto'];

    // Confins não é sede: responde em Pedro Leopoldo. É o caso que a doc dizia não resolver.
    $orc = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/certidao-tjmg-civel', ['cpf_cnpj' => '11144477735', 'municipio' => 'Confins'])
        ->assertOk();

    expect($orc->json('data.0.disponivel'))->toBeTrue()
        ->and($orc->json('data.0.alvo.comarca'))->toBe('PEDRO LEOPOLDO')
        ->and($orc->json('data.0.alvo.comarca_id'))->toBe(App\Support\ComarcaTjmg::porSlug('pedro-leopoldo')['id']);
});

it('TJMG com comarca_id passa a porta e cobra uma vez', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['certidao_tjmg_civel']]);
    [$conta, $owner] = contaApi();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'TJMG', ['consultas:certidao-tjmg-civel'])['texto'];
    $body = ['cpf_cnpj' => '11144477735', 'nome' => 'FULANO DE TAL',
        'comarca_id' => App\Support\ComarcaTjmg::porSlug('belo-horizonte')['id']];

    $r = $this->withHeaders(cabecalhos($texto))->postJson('/v1/consultas/certidao-tjmg-civel', $body);

    $r->assertStatus(202);
    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(1);
    Bus::assertBatched(fn ($batch) => collect($batch->jobs)->contains(
        fn ($job) => $job instanceof \App\Jobs\ProcessarConsultaJob
            && (string) ($job->alvo['comarca_id'] ?? '') === (string) App\Support\ComarcaTjmg::porSlug('belo-horizonte')['id'],
    ));
});
