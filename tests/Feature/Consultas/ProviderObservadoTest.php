<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use App\Services\Consultas\Providers\ProviderObservado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * A detecção de saúde tem de valer para TODAS as entradas do provedor, não só para a Consulta CNPJ.
 *
 * Na primeira versão ela morava no `ProcessarConsultaJob`, e as outras 11 entradas — monitoramento
 * de processos (comando horário PAGO), vigilância, clearance, certidões de 2 etapas, expansão de
 * páginas, JUCESP, smokes — chamavam o provedor direto e ficavam cegas: a origem podia cair,
 * derrubar a varredura de todo mundo, e nada aparecer em /app/status nem bloquear a venda.
 */
beforeEach(function () {
    Cache::flush();

    foreach (['cnd_federal' => 'CND Federal', 'certidao_tjms' => 'Certidão TJMS'] as $chave => $nome) {
        IntegracaoStatus::create([
            'chave' => $chave, 'nome' => $nome, 'grupo' => 'consultas', 'familia' => 'fiscal',
            'ordem' => 1, 'status' => IntegracaoStatus::STATUS_OPERACIONAL,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
        ]);
    }
});

function fakeProvider(RespostaProvider $resposta): ConsultaProvider
{
    $fake = new class($resposta) implements ConsultaProvider
    {
        public function __construct(private RespostaProvider $resposta) {}

        public function nome(): string
        {
            return 'infosimples';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            return $this->resposta;
        }
    };

    app()->instance(InfoSimplesProvider::class, $fake);

    return $fake;
}

it('o resolver entrega um provider OBSERVADO, não o cru', function () {
    expect(app(ProviderResolver::class)->resolver('infosimples'))->toBeInstanceOf(ProviderObservado::class);
    expect(app(ProviderResolver::class)->resolver('minhareceita'))->toBeInstanceOf(ProviderObservado::class);
});

it('transporte sem resposta alimenta saude e preserva a excecao original', function (bool $rede) {
    $erro = $rede ? new \Illuminate\Http\Client\ConnectionException('falha simulada') : new \LogicException('bug local');
    $interno = Mockery::mock(ConsultaProvider::class);
    $interno->shouldReceive('nome')->andReturn('infosimples');
    $interno->shouldReceive('consultar')->once()->andThrow($erro);
    $saude = Mockery::mock(\App\Services\Consultas\Saude\FonteSaudeService::class);
    if ($rede) {
        $saude->shouldReceive('registrar')->once()->with('cnd_federal',
            Mockery::on(fn ($r) => $r->status === 'retry' && $r->httpCode === 0 && $r->billable === false), '11111111000191');
    } else {
        $saude->shouldNotReceive('registrar');
    }
    $provider = new ProviderObservado($interno, $saude, app(\App\Services\Consultas\FonteRegistry::class),
        app(\App\Services\Provedores\RegistroCustoProvedor::class));
    try {
        $provider->consultar('receita-federal/pgfn', ['cnpj' => '11111111000191']);
        $this->fail('A exceção original deve continuar para o chamador.');
    } catch (\Throwable $recebido) {
        expect($recebido)->toBe($erro);
    }
})->with([true, false]);

it('qualquer caller que use o resolver alimenta o breaker — não só a Consulta CNPJ', function () {
    fakeProvider(new RespostaProvider('retry', 615, [], 'origem fora', billable: false));

    $provider = app(ProviderResolver::class)->resolver('infosimples');

    // Chamada pelo SLUG, como fazem VarreduraProcessos / CertidaoPedidoService / clearance —
    // nenhum deles conhece a chave da fonte.
    $provider->consultar('receita-federal/pgfn', ['cnpj' => '11111111000191']);
    $provider->consultar('receita-federal/pgfn', ['cnpj' => '22222222000191']);

    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_FORA);
});

it('resolve a fonte pelo slug dinâmico da CND Municipal', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    expect($registry->chavePorSlug('pref/sp/sao-paulo/cnd'))->toBe('cnd_municipal');
    expect($registry->chavePorSlug('pref/rj/rio-janeiro/cnd'))->toBe('cnd_municipal');
});

/**
 * 🔴 Regressão do CEAT, medida em 2026-09-10: as DUAS fontes de CEAT declaram slug com
 * placeholder (`tribunal/trt{n}/ceat` e `…/ceat-digital`), e `chavePorSlug` só casava slug EXATO —
 * com um `if` à mão para a CND Municipal e nada para o resto. As 8 chamadas pagas de CEAT da base
 * (R$ 1,92) gravaram `provedor_custos.fonte_chave = NULL`, então a trilha não conseguia pôr o gasto
 * na linha da fonte (mostrava "—"), e `fonte_saude_eventos` tem **zero** linha de CEAT: a fonte era
 * invisível para o breaker, então uma queda do TRT nunca sairia da venda sozinha.
 *
 * O `{n}` casa só dígitos e o `$` de fim é obrigatório: sem ele `tribunal/trt{n}/ceat` engoliria
 * `tribunal/trt2/ceat-digital`, que é OUTRA fonte, com OUTRO acervo e OUTRA cobrança.
 */
it('resolve a fonte pelo slug dinâmico de qualquer fonte, não só da CND Municipal', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    expect($registry->chavePorSlug('tribunal/trt12/ceat'))->toBe('ceat_trt')
        ->and($registry->chavePorSlug('tribunal/trt23/ceat'))->toBe('ceat_trt')
        ->and($registry->chavePorSlug('tribunal/trt2/ceat'))->toBe('ceat_trt')
        // O digital é fonte separada — o padrão do físico não pode engoli-lo.
        ->and($registry->chavePorSlug('tribunal/trt2/ceat-digital'))->toBe('ceat_trt_digital')
        ->and($registry->chavePorSlug('tribunal/trt10/ceat-digital'))->toBe('ceat_trt_digital');

    // Slug exótico que só PARECE CEAT não vira fonte: `{n}` é dígito, e o fim é ancorado.
    expect($registry->chavePorSlug('tribunal/trtXX/ceat'))->toBeNull()
        ->and($registry->chavePorSlug('tribunal/trt12/ceat/extra'))->toBeNull();
});

it('resolve o cadastro pelo provider (minhareceita não manda slug)', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    expect($registry->chavePorSlug('', 'minhareceita'))->toBe('cadastro');
});

it('slug fora do catálogo não quebra nem inventa fonte', function () {
    fakeProvider(new RespostaProvider('retry', 615, [], null, billable: false));

    $provider = app(ProviderResolver::class)->resolver('infosimples');

    // Probe de descoberta: endpoint que não é fonte registrada.
    expect(fn () => $provider->consultar('endpoint/inexistente', ['cnpj' => '11111111000191']))
        ->not->toThrow(\Throwable::class);
});

it('não observa duas vezes (voto contado em dobro abriria o breaker cedo demais)', function () {
    fakeProvider(new RespostaProvider('retry', 615, [], null, billable: false));

    $observado = app(ProviderResolver::class)->resolver('infosimples');
    app()->instance(InfoSimplesProvider::class, $observado);

    // Reenvolver um provider já observado contaria cada chamada duas vezes.
    expect(app(ProviderResolver::class)->resolver('infosimples'))->toBe($observado);
});

it('sucesso pelo resolver reabre a fonte fechada pelo breaker', function () {
    fakeProvider(new RespostaProvider('retry', 615, [], null, billable: false));
    $provider = app(ProviderResolver::class)->resolver('infosimples');
    $provider->consultar('receita-federal/pgfn', ['cnpj' => '11111111000191']);
    $provider->consultar('receita-federal/pgfn', ['cnpj' => '22222222000191']);
    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))->toBe(IntegracaoStatus::STATUS_FORA);

    fakeProvider(new RespostaProvider('sucesso', 200, ['code' => 200], null, billable: true));
    app(ProviderResolver::class)->resolver('infosimples')
        ->consultar('receita-federal/pgfn', ['cnpj' => '33333333000191']);

    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('dedup por alvo também vale nas entradas sem CNPJ (processo, chave de acesso)', function () {
    fakeProvider(new RespostaProvider('retry', 615, [], null, billable: false));
    $provider = app(ProviderResolver::class)->resolver('infosimples');

    // Mesmo processo tentado 5×: 1 voto, não 5 — senão um único processo derrubaria o tribunal.
    for ($i = 0; $i < 5; $i++) {
        $provider->consultar('tribunal/tjms/certidao', ['numero_processo' => '0800000-11.2020.8.12.0001']);
    }

    expect(IntegracaoStatus::where('chave', 'certidao_tjms')->value('status'))
        ->not->toBe(IntegracaoStatus::STATUS_FORA);
});

it('TODA entrada do provedor é observada — nenhuma feature paga fica cega', function () {
    // Guarda de arquitetura: se alguém injetar a classe CONCRETA de novo, aquela feature volta a
    // consultar sem alimentar o breaker, em silêncio. Foi assim que 11 das 12 entradas ficaram
    // cegas na primeira versão.
    $classes = [
        \App\Services\Monitoramento\VarreduraProcessos::class,
        \App\Services\Monitoramento\VigilanciaPartes::class,
        \App\Services\Clearance\Sefaz\DocumentoConsultaService::class,
    ];

    foreach ($classes as $classe) {
        $ctor = (new ReflectionClass($classe))->getConstructor();

        foreach ($ctor?->getParameters() ?? [] as $param) {
            $tipo = (string) $param->getType();

            expect($tipo)->not->toContain('Providers\\InfoSimplesProvider',
                "{$classe} injeta o provider concreto e não seria observada");
        }
    }

    // E o contrato resolve para o decorator.
    expect(app(ConsultaProvider::class))->toBeInstanceOf(ProviderObservado::class);
});

// Lote 1170 (24/11/2026): a 1ª passada do TJBA falhou, a 2ª deu certo e apagou o motivo da 1ª, que custou
// R$ 1,48. O motivo da tentativa fica no log mesmo quando a seguinte resolve, sem documento de ninguém.
it('grava o motivo da tentativa que falhou, sem o documento do alvo', function (string $status) {
    \Illuminate\Support\Facades\Log::spy();
    fakeProvider(new RespostaProvider($status, 200, [], 'Falha para 111.444.777-35 e 11222333000181. Conexão caiu (cURL 35).', price: 1.48));
    app(\App\Services\Provedores\RegistroCustoProvedor::class)->contexto('consulta', 1170);

    app(ProviderResolver::class)->resolver('infosimples')->consultar('receita-federal/pgfn', ['cnpj' => '11222333000181']);

    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(
        fn ($mensagem, $contexto = []) => $mensagem === 'consulta.tentativa_falhou'
            && $contexto['consulta_lote_id'] === 1170 && $contexto['fonte'] === 'cnd_federal'
            && $contexto['status'] === $status && $contexto['custo'] === 1.48
            && str_contains($contexto['motivo'], 'Conexão caiu (cURL 35)')
            && ! str_contains($contexto['motivo'], '111.444') && ! str_contains($contexto['motivo'], '11222333000181')
    )->once();
})->with(['retry', 'fatal']);

it('resposta da origem não vira tentativa falha no log', function () {
    \Illuminate\Support\Facades\Log::spy();
    fakeProvider(new RespostaProvider('nao_encontrado', 200, [], 'Nada consta.'));
    app(ProviderResolver::class)->resolver('infosimples')->consultar('receita-federal/pgfn', ['cnpj' => '11222333000181']);
    \Illuminate\Support\Facades\Log::shouldNotHaveReceived('warning', [Mockery::on(fn ($m) => $m === 'consulta.tentativa_falhou'), Mockery::any()]);
});
