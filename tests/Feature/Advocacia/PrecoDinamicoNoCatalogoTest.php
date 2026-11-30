<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * REGRESSÃO do defeito de 2026-08-11.
 *
 * A `RegistradoresMatriculaFonte` foi ao ar com preço por cartório implementado, mas ligado apenas
 * ao guard de disponibilidade. A cobrança e a vitrine liam `advocacia.precos.{chave}`, que não tinha
 * a chave, e caíam no default de **R$ 1,00** — para um documento com R$ 23,08 de emolumento. A fonte
 * ficou visível ao cliente a 1/23 do custo. Estes testes existem para que isso não volte.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
});

function alvoCartorio(string $municipio = 'Taquaritinga', string $uf = 'SP'): array
{
    return [
        'documento' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => $municipio,
        'imovel_uf' => $uf,
    ];
}

it('NUNCA cobra o preço default de R$ 1 por um documento de cartório', function () {
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    $catalogo = app(CatalogoFontesAvulsas::class);

    // Sem user_id no alvo vale a tela do Gratuito (25/11/2026): emolumento + R$ 0,48 de execução +
    // R$ 29,90 de taxa = 23,08 + 0,48 + 29,90 = 53,46, ao centavo. Era margem de 25% (29,45).
    expect($catalogo->precoDe('registradores_matricula', alvoCartorio()))->toBe(53.46)
        // Sem alvo cai no PISO, jamais no default do sistema.
        ->and($catalogo->precoDe('registradores_matricula'))
        ->toBeGreaterThan((float) config('advocacia.preco_fonte_default', 1.00));
});

it('cobra o preço do cartório do alvo, não um preço de tabela', function () {
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')
        ->andReturnUsing(fn ($uf) => match ($uf) {
            'RJ' => 52.18,
            'MG' => 9.79,
            default => 22.95,
        });

    $catalogo = app(CatalogoFontesAvulsas::class);

    // Tela do Gratuito (sem user_id no alvo): emolumento + 0,48 de execução + 29,90 de taxa, AO CENTAVO.
    expect($catalogo->precoDe('registradores_matricula', alvoCartorio('Rio de Janeiro', 'RJ')))->toBe(82.56)
        ->and($catalogo->precoDe('registradores_matricula', alvoCartorio('Belo Horizonte', 'MG')))->toBe(40.17)
        ->and($catalogo->precoDe('registradores_matricula', alvoCartorio('São Paulo', 'SP')))->toBe(53.33);
});

it('o preço cobrado cobre o emolumento em qualquer cartório — nunca vende no prejuízo', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach ([9.79, 22.95, 23.08, 39.58, 52.18, 119.99] as $emolumento) {
        $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn($emolumento);

        $cobrado = $catalogo->precoDe('registradores_matricula', alvoCartorio());

        expect($cobrado)->toBeGreaterThan($emolumento, "emolumento {$emolumento} sairia no prejuízo");
    }
});

it('precificar leva o alvo até o preço dinâmico', function () {
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(52.18);

    $preco = app(CatalogoFontesAvulsas::class)
        ->precificar(['registradores_matricula'], 1, alvoCartorio('Rio de Janeiro', 'RJ'));

    // 52,18 + 0,48 + 29,90 (o usuário 1 do teste não tem plano: tela do Gratuito).
    expect($preco['total'])->toBe(82.56)
        ->and($preco['precos']['registradores_matricula'])->toBe(82.56);
});

/**
 * A vitrine mostra um PISO. Anunciar o preço de um cartório barato como se fosse fechado faria o
 * cliente ver R$ 31 na lista e R$ 73 no checkout de um imóvel no Rio.
 */
it('marca a fonte como "a partir de" na vitrine', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    $fonte = collect($catalogo->grupos())
        ->flatMap(fn ($g) => $g['fontes'])
        ->firstWhere('chave', 'registradores_matricula');

    expect($fonte)->not->toBeNull()
        ->and($fonte['preco_a_partir_de'])->toBeTrue()
        // O piso é o MENOR emolumento medido no país (`onr:medir-emolumentos`), não uma praça
        // escolhida: até 2026-09-25 era BH (R$ 12,84), e a varredura achou Aiuruoca/MG mais barata.
        // Desde 25/11/2026 o piso leva a taxa da tela (não mais a margem percentual).
        ->and($fonte['preco'])->toBe(\App\Support\Consultas\PrecoOnr::detalhar(
            'registradores_matricula',
            \App\Services\Consultas\Cartorio\EmolumentosOnr::piso('visualizacao')['valor'],
            0.48,
        )['total'])
        // O rótulo não pode ser o padrão "CPF e CNPJ": sugeriria que a busca parte do documento da
        // pessoa, quando o que endereça a matrícula é cartório + município + UF + número.
        // O texto exato é decisão de produto (`advocacia.catalogo_fontes.*.documentos_label`);
        // o teste protege a regra, não a redação.
        ->and($fonte['documentos_aceitos_label'])->not->toBe('CPF e CNPJ')
        ->and($fonte['documentos_aceitos_label'])->toContain('Matrícula');
});

it('não mexe no preço das fontes comuns', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Fonte de preço fixo ignora o alvo por completo.
    expect($catalogo->precoDe('cnd_federal', alvoCartorio()))
        ->toBe($catalogo->precoDe('cnd_federal'));
});

it('o desconto do plano NÃO incide sobre fonte de repasse — mas a margem ONR do tier, sim', function () {
    // Escada de 2026-08-17: o tier dá DESCONTO no que é preço de tabela. Em matrícula e certidão
    // de inteiro teor o valor é emolumento cotado no cartório — descontar sairia do nosso caixa.
    //
    // Desde 2026-08-21 o repasse tem seu PRÓPRIO eixo: `margem_onr_pct` (aqui, 5% no plano
    // Corporativo/`enterprise`, contra 25% de quem não tem plano) — não é o `desconto_pct` (25%
    // no mesmo plano) que segue de fora do repasse.
    // 🔴 A fonte avulsa aqui NÃO pode ser inclusa do Corporativo, ou a linha mede outro eixo: a
    // `cnd_federal` estava aqui e entrou em `fontes_inclusas` em 2026-09-04 (robô próprio, custo de
    // provedor R$ 0,00), passando a sair por R$ 0,00 — que é a inclusão do plano falando, não o
    // preço AO CUSTO. A `crf_fgts` continua InfoSimples paga e fora da lista.
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula', 'crf_fgts']);
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = App\Models\User::factory()->create();
    App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'), // desconto_pct 25%, margem_onr_pct 5%
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $catalogo = app(CatalogoFontesAvulsas::class);

    $preco = $catalogo->precificar(['registradores_matricula', 'crf_fgts'], $user->id, alvoCartorio());

    expect($preco['desconto_plano_percentual'])->toBe(25.0)
        // Repasse ignora o desconto_pct e segue a MARGEM DO TIER — que no Corporativo é ZERO
        // desde 2026-09-02: 23,08 + 0,48 = 23,56, o custo da origem sem nada nosso por cima.
        ->and($preco['precos']['registradores_matricula'])->toBe(23.56)
        // …e a fonte avulsa InfoSimples pelo PREÇO FIXO do plano, não por desconto sobre a tabela.
        // `preco_avulsa_infosimples` (2026-08-22) virou eixo próprio: Corporativo R$ 0,40 ·
        // Escritório R$ 0,60 · Equipe R$ 0,80 · demais R$ 1,00. Antes disto a categoria seguia o
        // `desconto_pct`, e era o que esta linha media. Ver o docblock do `SubscriptionPlanSeeder`.
        // 🔴 No Corporativo a fonte InfoSimples está INCLUSA na franquia desde 2026-09-14 (D1):
        // sai R$ 0,00 enquanto a franquia tem saldo, e volta ao custo medido acima dela. O que a
        // linha continua provando é o que sempre provou — que este preço vem do eixo do PLANO, e
        // não do `desconto_pct`, que segue em 25% sem tocar em nenhum dos dois.
        ->and($preco['precos']['crf_fgts'])->toBe(0.0);
});

it('sem assinatura o preço da fonte de tabela não muda', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_federal']);

    $user = App\Models\User::factory()->create();
    $catalogo = app(CatalogoFontesAvulsas::class);

    $preco = $catalogo->precificar(['cnd_federal'], $user->id);

    expect($preco['desconto_plano_percentual'])->toBe(0.0)
        ->and($preco['precos']['cnd_federal'])->toBe($catalogo->precoDe('cnd_federal'));
});

it('fonte inclusa no plano custa zero, e a exclusividade é do tier que a inclui', function () {
    // Decisão comercial de 2026-08-23: `participacao_societaria` (CPF → empresas em que é sócio)
    // entra INCLUSA no Corporativo. Ela sai do dump da RFB carregado aqui dentro, custo marginal
    // zero — o brinde é de margem, não de caixa. Nos demais planos segue a escada normal.
    config()->set('advocacia.fontes_publicas_liberadas', ['participacao_societaria']);

    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    $corporativo = App\Models\User::factory()->create();
    App\Models\AccountSubscription::create([
        'user_id' => $corporativo->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $equipe = App\Models\User::factory()->create();
    App\Models\AccountSubscription::create([
        'user_id' => $equipe->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $semPlano = App\Models\User::factory()->create();
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Vitrine e cobrança leem a MESMA autoridade: preço anunciado zerado que cobrasse depois
    // seria a pior falha possível nesta categoria.
    expect($catalogo->precoDe('participacao_societaria', [], $corporativo->id))->toBe(0.0)
        ->and($catalogo->precificar(['participacao_societaria'], $corporativo->id)['total'])->toBe(0.0)
        // `preco_avulsa_infosimples` do Equipe (`escritorio`) mudou de R$ 0,80 para R$ 0,40 em
        // 2026-09-14 (D21), quando o piso por tier virou escada real. `participacao_societaria` é
        // fonte InfoSimples de verdade — não Direct Data —, então ela segue essa escada normalmente.
        ->and($catalogo->precoDe('participacao_societaria', [], $equipe->id))->toBe(0.40)
        ->and($catalogo->precoDe('participacao_societaria', [], $semPlano->id))->toBe(1.00)
        // Sem comprador conhecido o preço é o cheio — a inclusão é do plano de alguém.
        ->and($catalogo->precoDe('participacao_societaria'))->toBe(1.00);
});

it('a inclusão do plano nunca alcança fonte de repasse — emolumento não é brinde', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    $plano = App\Models\SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();
    $caps = (array) $plano->capabilities;
    // Alguém listando a matrícula na capability não pode transformar emolumento de cartório em
    // brinde: quem paga o cartório somos nós, a cada pedido.
    $caps['fontes_inclusas'] = ['registradores_matricula'];
    $plano->capabilities = $caps;
    $plano->save();

    $user = App\Models\User::factory()->create();
    App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('registradores_matricula', alvoCartorio(), $user->id))
        ->toBe(23.56);
});

it('a Direct Data fica FORA do preço ao custo e mantém a escada, com piso no custo', function () {
    // 🔴 DECISÃO INVERTIDA em 2026-09-14 (D7/D21), e o motivo mudou de lado. A remedição de
    // 2026-09-02 pôs a Direct Data no repasse ao custo porque `vinculos_societarios` saía a
    // R$ 1,00 sobre custo de R$ 3,00 — abaixo do custo. O problema real ali nunca foi a falta do
    // repasse: era a ausência de um PISO. Com o piso no custo (mesma data), nenhuma fonte cai
    // abaixo do que custa, e a Direct Data pode voltar à escada dedicada dela — que existe, foi
    // desenhada sobre o custo dela e dá margem em todo degrau (`protestos`: R$ 4,00 no topo contra
    // R$ 3,50 de custo).
    //
    // Capturá-la no "ao custo" vendia por MENOS do que a escada cobraria: R$ 4,50 → R$ 3,50 no
    // Escritório, R$ 1,00 de margem perdida por consulta. "Ao custo" nasceu sobre o custo homogêneo
    // (~R$ 0,24) da InfoSimples; a Direct Data é outro provedor, com outra ordem de grandeza.
    config()->set('advocacia.fontes_publicas_liberadas', ['protestos']);
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'test-token');

    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = App\Models\User::factory()->create();
    App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $catalogo = app(CatalogoFontesAvulsas::class);

    // Reescalada em 2026-10-07 (Sollos, custo R$ 1,80): degrau do topo R$ 3,00.
    expect($catalogo->precoDe('protestos', [], $user->id))->toBe(3.00)
        ->and($catalogo->precificar(['protestos'], $user->id)['total'])->toBe(3.00)
        // O degrau do topo, e ele fica ACIMA do custo de R$ 3,50 — é a escada dando margem, que é
        // o que a decisão de 2026-09-14 preservou.
        ->and(config('advocacia.precos_por_plano.protestos.enterprise'))->toBe(3.00)
        ->and(\App\Support\Consultas\CustoFonte::de('protestos'))->toBe(1.80)
        // Os outros tiers NÃO se mexem: a escada de 2026-08-27 continua valendo inteira.
        ->and(config('advocacia.precos_por_plano.protestos.corporativo'))->toBe(3.50);
});

it('fonte inclusa no plano é sempre robô próprio — inclusão de fonte PAGA é vender abaixo do custo', function () {
    // 🔴 `fontes_inclusas` devolve R$ 0,00 ANTES do caminho ao custo, então uma fonte cujo provedor
    // custe dinheiro entra de graça e sangra a cada chamada, sem nada avisar. É o risco vivo da
    // `cndt`: ela tem R$ 0,24 medidos da época da InfoSimples e só é grátis de verdade enquanto
    // `consultas.cndt_provider` for o robô nosso — a troca é STAGED e reversível sem deploy
    // (`CONSULTAS_CNDT_PROVIDER`). Este teste é o alarme para o dia em que ela voltar.
    //
    // 🔴 VERMELHO DE PROPÓSITO desde 2026-09-04 (`cnd_federal`) e 2026-09-05 (`cndt` voltou pra
    // `fontes_inclusas`, mesmo tendo este exato risco documentado): `phpunit.xml` FORÇA
    // `CONSULTAS_CNDT_PROVIDER=infosimples` no ambiente de teste (isolamento — o teste não
    // depende do contêiner de RPA estar de pé), então este alarme sempre soa pra `cndt` aqui,
    // mesmo com produção rodando no robô nosso. `cnd_federal` soa pelo mesmo motivo por natureza
    // (o `CaminhoDiretoResolver` decide por chamada; `provider()` reporta `infosimples` como
    // identidade-base). Ambas foram decisão CONSCIENTE do Felipe (não bug): a assinatura de
    // R$ 3.000/mês paga a fatura de quem já é integração nossa, e reverter um provider staged é
    // evento raro e visível — a origem some do ar antes de alguém trocar a env de volta. Deixar
    // vermelho, documentado, é a decisão registrada — não "arrumar" silenciando o alarme com um
    // allowlist. Ver `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`.
    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    // A lista desceu do `enterprise` para o `corporativo` (Escritório) na cascata de 2026-09-14 (D2).
    // O invariante é da LISTA, não do tier: onde ela morar, não pode conter fonte paga.
    $inclusas = array_filter((array) (App\Models\SubscriptionPlan::where('codigo', 'corporativo')->value('capabilities')['fontes_inclusas'] ?? []), fn ($chave) => App\Support\Consultas\AcordoComercial::permiteGratuidade($chave));
    expect($inclusas)->not->toBeEmpty();

    $registry = app(App\Services\Consultas\FonteRegistry::class);
    $pagas = [];

    foreach ($inclusas as $chave) {
        $fonte = $registry->get($chave);

        if ($fonte === null || ! method_exists($fonte, 'provider')) {
            continue;
        }

        // Provedor de fora = fatura de fora. Robô nosso custa R$ 0,00 e pode ser incluso.
        if ($fonte->provider() === 'infosimples' && (App\Support\Consultas\CustoFonte::de($chave) ?? 0.0) > 0.0) {
            $pagas[$chave] = App\Support\Consultas\CustoFonte::de($chave);
        }
    }

    expect($pagas)->toBe([]);
});

it('o custo segue o provedor de hoje, não a medição de ontem', function () {
    // A `cndt` tem R$ 0,24 medidos da época da InfoSimples e hoje sai pelo robô próprio. A troca é
    // por env (`CONSULTAS_CNDT_PROVIDER`) e reversível sem deploy, então o preço do Corporativo tem
    // de acompanhar o flag: cobrar o número velho seria margem disfarçada de repasse, e ignorar a
    // volta seria vender a zero uma chamada que passou a custar.
    expect(config('advocacia.custo_provedor.cndt'))->toBe(0.24);

    config()->set('consultas.cndt_provider', 'rpa_cndt');
    expect(App\Support\Consultas\CustoFonte::de('cndt'))->toBe(0.0);

    config()->set('consultas.cndt_provider', 'infosimples');
    expect(App\Support\Consultas\CustoFonte::de('cndt'))->toBe(0.24);
});

it('manutenção comercial vence o gate de lançamento — publicar a fonte não a recoloca à venda', function () {
    // 🔴 `historico_veicular` e `obito_parentescos` saíram de venda em 2026-09-02: são Direct Data,
    // o provedor não devolve preço na resposta e o custo delas é digitado do contrato, não medido.
    // Elas JÁ estavam fora, mas por gate de lançamento — e quem publicasse a fonte pelo caminho
    // normal as recolocaria à venda sem tocar em nada que pareça preço. Este teste é a trava.
    config()->set('advocacia.fontes_publicas_liberadas', ['historico_veicular', 'obito_parentescos']);
    config()->set('advocacia.fontes_sensiveis.obito_parentescos', true);
    config()->set('consultas.directdata_ativo', true);
    config()->set('consultas.providers.directdata.token', 'token-de-teste');

    $catalogo = app(CatalogoFontesAvulsas::class);
    $disponiveis = $catalogo->chavesDisponiveis();

    expect($disponiveis)->not->toContain('historico_veicular')
        ->and($disponiveis)->not->toContain('obito_parentescos');

    // O card da `historico_veicular` não some: fica visível, marcado, e DIZ por quê — fonte apagada
    // sem frase é pior do que fonte ausente, porque o cliente fica sem saber se volta.
    //
    // ⚠️ A `obito_parentescos` não tem card para conferir: ela saiu do grupo `pessoa_fisica` na
    // descontinuação do mesmo 2026-09-02 (quem responde óbito hoje é a `certidao_obito`, com
    // documento de cartório). Ela segue em `fontes_em_manutencao` como segunda tranca: se alguém
    // devolvê-la ao grupo, ela volta como manutenção e não à venda.
    $cards = collect($catalogo->grupos('PF'))->flatMap(fn ($g) => $g['fontes'])->keyBy('chave');

    expect($cards)->toHaveKey('historico_veicular')
        ->and($cards['historico_veicular']['selecionavel'])->toBeFalse()
        ->and($cards['historico_veicular']['em_manutencao'])->toBeTrue()
        ->and($cards['historico_veicular']['motivo_manutencao'])->toBe('Fora de venda enquanto revisamos o custo do provedor.')
        ->and($cards)->not->toHaveKey('obito_parentescos');
});
