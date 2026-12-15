<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * F3 — assinatura por processo e varredura agendada.
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    // Só ESTE job é falsificado: a fila de teste é `sync`, então a varredura imediata que `ativar()`
    // despacha rodaria inline e faria a chamada paga dentro de um teste de ativação. O resto do
    // barramento (o `Bus::batch` da consulta) continua real.
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
});

/**
 * Devolve sempre a fixture paga, contando as chamadas feitas.
 *
 * Sufixo `Processual` porque helper de arquivo de teste do Pest é função GLOBAL: o nome curto
 * colidia com o `fakeProvider()` de `tests/Feature/Consultas/ProviderObservadoTest.php` (outra
 * assinatura, outro propósito) e derrubava a suíte inteira no boot com `Cannot redeclare`. Só
 * rodando por diretório o erro não aparecia.
 */
function fakeProviderProcessual(?array $raw = null): object
{
    $raw ??= json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_p1.json')),
        true,
    );

    $fake = new class($raw) implements ConsultaProvider
    {
        public array $chamadas = [];

        public function __construct(private array $raw) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = $params;

            return new RespostaProvider('sucesso', 200, $this->raw, null);
        }
    };

    app()->instance(ConsultaProvider::class, $fake);

    return $fake;
}

test('TribunalRouter acha a fonte pelo segmento do numero CNJ, sem mapa hardcoded', function () {
    $router = app(TribunalRouter::class);

    // 8.26 = Justiça Estadual de São Paulo.
    expect($router->resolver('0041913-62.2006.8.26.0224')->chave())->toBe('tjsp_primeiro_grau')
        ->and($router->resolver('0041913-62.2006.8.26.0224', 2)->chave())->toBe('tjsp_segundo_grau')
        ->and($router->cobre('0041913-62.2006.8.26.0224'))->toBeTrue();
});

test('carteira TJBA sem grau encontra segundo grau e grava fonte grau e movimentos', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau']]);
    $fontes = [new App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte,
        new App\Services\Consultas\Fontes\Advocacia\TjbaPjeSegundoGrauFonte];
    app()->instance(TribunalRouter::class, new TribunalRouter(new App\Services\Consultas\FonteRegistry($fontes)));
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('nome')->andReturn('fake');
    $provider->shouldReceive('consultar')->with('pje-consulta-publica/tjba/primeiro-grau', Mockery::type('array'))->once()
        ->andReturn(new RespostaProvider('nao_encontrado', 200, []));
    $provider->shouldReceive('consultar')->with('pje-consulta-publica/tjba/segundo-grau', Mockery::type('array'))->once()
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
            'processo' => '0011261-07.2024.8.05.0001', 'classe' => 'Recurso', 'sistema_origem' => 'pje',
            'ultimas_movimentacoes' => [['data' => '04/10/2026', 'movimento' => 'Conclusos para julgamento']],
        ]]]]]));
    app()->instance(ConsultaProvider::class, $provider);
    $p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00112610720248050001',
        'tribunal' => '8.05', 'monitorado' => true, 'extras' => ['tjba_militancia' => ['BA60205' => ['atuacoes' => []]]]]);
    $r = app(VarreduraProcessos::class)->executar(collect([$p]));
    $p->refresh();
    expect($r['chamadas'])->toBe(2)->and($r['movimentacoes_novas'])->toBe(0)
        ->and($p->grau)->toBe(2)->and($p->fonte_chave)->toBe('tjba_pje_segundo_grau')
        ->and($p->extras)->toHaveKey('tjba_militancia')
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->count())->toBe(1);
});

test('exceção após ausência TJBA interrompe as alternativas sem fingir nova ausência', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjba_projudi.habilitado' => true,
        'services.twocaptcha.key' => 'teste', 'advocacia.fontes_publicas_liberadas' => [
            'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjba_projudi_primeiro_grau']]);
    $fontes = [new App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte,
        new App\Services\Consultas\Fontes\Advocacia\TjbaPjeSegundoGrauFonte,
        new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte];
    app()->instance(TribunalRouter::class, new TribunalRouter(new App\Services\Consultas\FonteRegistry($fontes)));
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('nome')->andReturn('fake');
    $provider->shouldReceive('consultar')->with('pje-consulta-publica/tjba/primeiro-grau', Mockery::type('array'))->once()
        ->andReturn(new RespostaProvider('nao_encontrado', 200, []));
    $provider->shouldReceive('consultar')->with('pje-consulta-publica/tjba/segundo-grau', Mockery::type('array'))->once()
        ->andThrow(new RuntimeException('Origem indisponível'));
    app()->instance(ConsultaProvider::class, $provider);
    $p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00112610720248050001', 'tribunal' => '8.05', 'monitorado' => true]);
    $r = app(VarreduraProcessos::class)->executar(collect([$p]));
    expect($r['chamadas'])->toBe(2)->and($r['processos'])->toBe(0)
        ->and($p->fresh()->grau)->toBeNull()->and($p->fresh()->fonte_chave)->toBeNull();
});

test('tribunal fora da cobertura devolve motivo legivel, nunca um "nao" seco', function () {
    // A ausência é propriedade da configuração, não de um tribunal que pode ser integrado.
    $router = new TribunalRouter(new \App\Services\Consultas\FonteRegistry([]));

    // TJBA está integrado; aqui o registro vazio simula ausência de qualquer fonte.
    expect($router->cobre('0000001-11.2024.8.05.0001'))->toBeFalse()
        ->and($router->motivoNaoCobre('0000001-11.2024.8.05.0001'))
        ->toContain('Ainda não monitoramos este tribunal')
        // Número fora do padrão CNJ tem mensagem própria — o usuário precisa saber que digitou
        // errado, não achar que o tribunal não é coberto.
        ->and($router->motivoNaoCobre('123'))->toContain('fora do padrão CNJ');
});

test('nao ativa monitoramento de tribunal descoberto — nao cobra pelo que nao consulta', function () {
    app()->instance(TribunalRouter::class, new TribunalRouter(new \App\Services\Consultas\FonteRegistry([])));
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    // TJBA desabilitado neste cenário pelo registro vazio, sem chamada nem cobrança.
    $r = app(MonitorarProcessoService::class)->ativar($this->user, '0000001-11.2024.8.05.0001');

    expect($r['ok'])->toBeFalse()
        ->and($r['erro'])->toContain('Ainda não monitoramos')
        ->and(Processo::count())->toBe(0);
});

test('ativar cria o processo, agenda varredura imediata e exige saldo', function () {
    $service = app(MonitorarProcessoService::class);

    // Sem saldo não ativa: o usuário descobre na hora, não no primeiro ciclo.
    expect($service->ativar($this->user, '0041913-62.2006.8.26.0224')['ok'])->toBeFalse();

    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $r = $service->ativar($this->user, '0041913-62.2006.8.26.0224');

    expect($r['ok'])->toBeTrue();

    $p = $r['processo'];
    expect($p->monitorado)->toBeTrue()
        ->and($p->tribunal)->toBe('8.26')
        ->and($p->numero_formatado)->toBe('0041913-62.2006.8.26.0224')
        ->and($p->frequencia_dias)->toBe(1)
        // Varredura imediata: é ela que traz a linha de base; sem isso a tela fica vazia até amanhã.
        ->and($p->proxima_varredura_em)->not->toBeNull();
});

test('agrupa por parte — 25 processos do mesmo cliente viram UMA chamada', function () {
    $fake = fakeProviderProcessual();
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Vivo',
    ]);

    // 3 processos do MESMO cliente e tribunal.
    $processos = collect(['0041913-62.2006.8.26.0224', '1505899-42.2020.8.26.0344', '1505903-79.2020.8.26.0344'])
        ->map(fn ($n) => Processo::create([
            'user_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'numero_cnj' => Processo::normalizarNumero($n),
            'tribunal' => '8.26',
            'monitorado' => true,
            'frequencia_dias' => 1,
            'proxima_varredura_em' => now()->subHour(),
        ]));

    $r = app(VarreduraProcessos::class)->executar($processos);

    // A alavanca de margem: uma consulta por documento cobre até 25 processos pelo mesmo preço
    // de uma por número, que cobre 1.
    expect($r['chamadas'])->toBe(1)
        ->and($fake->chamadas[0])->toHaveKey('cnpj')
        ->and($fake->chamadas[0]['cnpj'])->toBe('02558157000162');
});

test('processo listado sem ficha é reconsultado por número para cobrir os eventos', function () {
    $raw = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_p1.json')), true);
    $raw['data'][0]['processos'][0]['movimentacoes_nao_servidas'] = true;
    $fake = fakeProviderProcessual($raw);
    $cliente = Cliente::create(['user_id' => $this->user->id, 'tipo_pessoa' => 'PJ', 'documento' => '02558157000162', 'nome' => 'Empresa teste']);
    $numero = Processo::normalizarNumero($raw['data'][0]['processos'][0]['processo']);
    $p = Processo::create(['user_id' => $this->user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => $numero,
        'tribunal' => '8.26', 'monitorado' => true, 'frequencia_dias' => 1, 'proxima_varredura_em' => now()->subHour()]);
    $r = app(VarreduraProcessos::class)->executar(collect([$p]));
    expect($r['chamadas'])->toBe(2)->and($fake->chamadas[1]['processo'])->toBe($numero);
});

test('processo avulso (so numero, sem parte) consulta pelo NUMERO', function () {
    $fake = fakeProviderProcessual(json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json')),
        true,
    ));

    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    // Sem documento da parte, o número é o único caminho — e é o modo com cobertura EXATA,
    // porque não pagina.
    expect($fake->chamadas[0])->toHaveKey('processo')
        ->and($fake->chamadas[0]['processo'])->toBe('00419136220068260224')
        ->and(ProcessoMovimentacao::where('processo_id', $processo->id)->count())->toBe(5);
});

test('chave eproc força leitura pelo número mesmo quando o processo pertence a uma parte', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrs_eproc_primeiro_grau']);
    config()->set('consultas.providers.eproc.portais.tjrs.primeiro-grau', [
        'url' => 'https://eproc.test', 'app' => 'eproc', 'habilitado' => true,
    ]);
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Parte de teste',
    ]);
    $numero = '50000000120258210001';
    $processo = Processo::create([
        'user_id' => $this->user->id, 'cliente_id' => $cliente->id,
        'numero_cnj' => $numero, 'tribunal' => '8.21', 'grau' => 1,
        'fonte_chave' => 'tjrs_eproc_primeiro_grau', 'eproc_chave' => 'chave-do-cliente',
        'monitorado' => true, 'frequencia_dias' => 1, 'proxima_varredura_em' => now()->subHour(),
    ]);
    $provider = Mockery::mock(\App\Services\Consultas\Providers\EprocProvider::class);
    $provider->shouldReceive('nome')->andReturn('eproc');
    $provider->shouldReceive('consultar')->once()
        ->with('eproc/tjrs/primeiro-grau', Mockery::on(fn ($p) => ($p['processo'] ?? '') === $numero && ($p['eproc_chave'] ?? '') === 'chave-do-cliente'
            && empty($p['documento'])))
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => [[
                'processo' => $numero,
                'ultimas_movimentacoes' => [['data' => '20/09/2026', 'movimento' => 'Juntada de documento']],
            ]],
        ]]], billable: false, price: 0.015));
    app()->instance(\App\Services\Consultas\Providers\EprocProvider::class, $provider);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(ProcessoMovimentacao::where('processo_id', $processo->id)->count())->toBe(1)
        ->and($processo->fresh()->eproc_chave)->toBe('chave-do-cliente')
        ->and($processo->getRawOriginal('eproc_chave'))->not->toBe('chave-do-cliente');
});

test('cadencia adaptativa afrouxa no processo seco e volta ao diario quando mexe', function () {
    $service = app(MonitorarProcessoService::class);
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'frequencia_dias' => 1,
    ]);

    // Seco: 1 → 2 → 4, e para no teto (dormente acorda e queima as 5 vagas em 2 dias).
    $service->agendarProxima($p, houveMovimentacao: false);
    expect($p->fresh()->frequencia_dias)->toBe(2);

    $service->agendarProxima($p->fresh(), houveMovimentacao: false);
    expect($p->fresh()->frequencia_dias)->toBe(4);

    $service->agendarProxima($p->fresh(), houveMovimentacao: false);
    expect($p->fresh()->frequencia_dias)->toBe(Processo::FREQUENCIA_MAX_DIAS);

    // Mexeu: volta a diário na hora — processo quente costuma continuar quente.
    $service->agendarProxima($p->fresh(), houveMovimentacao: true);
    expect($p->fresh()->frequencia_dias)->toBe(1);
});

test('lacuna forca cadencia diaria — a unica defesa possivel e encurtar o intervalo', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'frequencia_dias' => 4,
        'possivel_lacuna' => true,
    ]);

    // Não existe consulta profunda nesta fonte (medido: por número também devolve 5).
    app(MonitorarProcessoService::class)->agendarProxima($p, houveMovimentacao: false);

    expect($p->fresh()->frequencia_dias)->toBe(1);
});

test('fonte gated adia sem cobrar, e nao apaga a assinatura', function () {
    fakeProviderProcessual();
    // Tribunal sai do ar depois da assinatura — cenário real do TJRJ, bloqueado na origem.
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    $r = app(VarreduraProcessos::class)->executar(collect([$p]));

    expect($r['chamadas'])->toBe(0);

    $p->refresh();
    expect($p->monitorado)->toBeTrue()
        ->and($p->monitoramento_pausado_motivo)->toBe('cobertura')
        ->and($p->proxima_varredura_em)->not->toBeNull();
});

test('scheduler nao renova nem consulta enquanto o tribunal esta fora do ar', function () {
    $fake = fakeProviderProcessual();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'grau' => 1,
        'monitorado' => true,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    config()->set('advocacia.fontes_publicas_liberadas', []);

    $this->artisan('monitoramento:varrer-processos')->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and($processo->fresh()->cobrado_ate)->toBeNull()
        ->and($processo->fresh()->monitoramento_pausado_motivo)->toBe('cobertura')
        ->and($fake->chamadas)->toBeEmpty();
});

test('quando o tribunal volta o scheduler cobra e consulta no mesmo tick', function () {
    $fake = fakeProviderProcessual();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'grau' => 1,
        'monitorado' => true,
        'monitoramento_pausado_motivo' => 'cobertura',
        'proxima_varredura_em' => now()->subHour(),
    ]);

    $this->artisan('monitoramento:varrer-processos')->assertSuccessful();

    // Cobrou a verificação (R$ 1,00, piso Free da escada fixa) e consultou no mesmo tick.
    // `cobrado_ate` não entra mais na conta do processo — quem governa é `proxima_varredura_em`,
    // reagendada pela varredura.
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(100.00 - 1.00)
        ->and($processo->fresh()->monitoramento_pausado_motivo)->toBeNull()
        ->and($fake->chamadas)->toHaveCount(1);
});

test('dry run nao cobra e nao consulta', function () {
    $fake = fakeProviderProcessual();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'grau' => 1,
        'monitorado' => true,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    $this->artisan('monitoramento:varrer-processos', ['--dry-run' => true])->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and($processo->fresh()->proxima_varredura_em->isPast())->toBeTrue()
        ->and($fake->chamadas)->toBeEmpty();
});

test('comando cobra a verificacao e pausa por saldo sem cancelar a assinatura', function () {
    fakeProviderProcessual();
    // Financia exatamente UMA verificação no preço REAL cobrado (piso Free da escada fixa,
    // 2026-08-22) — `Processo::PRECO_VARREDURA` é só o preço de tabela e não é mais o debitado.
    app(SaldoService::class)->add($this->user, 1.00, 'manual_add');

    $comSaldo = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26', 'monitorado' => true, 'proxima_varredura_em' => now()->subHour(),
    ]);
    $semSaldo = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '15058994220208260344',
        'tribunal' => '8.26', 'monitorado' => true, 'proxima_varredura_em' => now()->subHour(),
    ]);

    $this->artisan('monitoramento:varrer-processos')->assertSuccessful();

    // Saldo dava para UMA verificação: a primeira passa, a segunda é recusada.
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(0.00)
        ->and(\App\Models\SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(1)
        ->and($comSaldo->fresh()->monitoramento_pausado_motivo)->toBeNull()
        // Pausa, não cancela: recarregou, volta sozinho. Cancelar faria o usuário perder prazo
        // sem entender por quê.
        ->and($semSaldo->fresh()->monitorado)->toBeTrue()
        ->and($semSaldo->fresh()->monitoramento_pausado_motivo)->toBe('saldo');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Tribunal fora do ar não vende silêncio
//
// A varredura já adiava sem cobrar a CHAMADA, mas a mensalidade saía igual: origem fora por
// semanas = cliente pagando por vigilância que não acontece.
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('tribunal fora do ar estorna a verificacao que ja tinha sido cobrada', function () {
    // Substitui o teste de "dia a mais no ciclo pago" (2026-07-31): não há ciclo para esticar.
    // Com o preço por verificação, quem chega à varredura JÁ pagou — passada que não consulta é
    // serviço cobrado e não prestado, e a devolução tem de ser automática.
    fakeProviderProcessual();
    config()->set('advocacia.fontes_publicas_liberadas', []);
    app(SaldoService::class)->add($this->user, 10, 'manual_add');

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26', 'monitorado' => true, 'proxima_varredura_em' => now()->subHour(),
    ]);

    // Cobra à mão para simular o que o scheduler faz antes de chamar a varredura — no preço REAL
    // do piso Free (R$ 1,00, escada fixa de 2026-08-22).
    app(SaldoService::class)->deduct($this->user, 1.00, 'monitoramento_processo', 'teste', $p);
    app(VarreduraProcessos::class)->executar(collect([$p]));

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(10.00)
        ->and(\App\Models\SaldoTransacao::where('type', 'monitoramento_processo_refund')->count())->toBe(1)
        ->and($p->fresh()->monitoramento_pausado_motivo)->toBe('cobertura');
});

test('provider sem resposta estorna a verificacao cobrada', function () {
    // O outro desfecho sem entrega: a fonte está de pé, a chamada sai, e nada volta.
    app()->instance(ConsultaProvider::class, new class implements ConsultaProvider
    {
        public function nome(): string
        {
            return 'fake-fatal';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            return new RespostaProvider('fatal', 500, []);
        }
    });
    app(SaldoService::class)->add($this->user, 10, 'manual_add');

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26', 'monitorado' => true, 'grau' => 1,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    app(SaldoService::class)->deduct($this->user, 1.00, 'monitoramento_processo', 'teste', $p);
    app(VarreduraProcessos::class)->executar(collect([$p]));

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(10.00);
});

test('varredura bem-sucedida limpa a pausa por cobertura e reabre a cobranca', function () {
    // Sem esta limpeza o motivo grudaria para sempre e o processo nunca mais seria cobrado —
    // o oposto do defeito, e pior, porque é silencioso.
    fakeProviderProcessual();
    app(SaldoService::class)->add($this->user, Processo::PRECO_VARREDURA * 2, 'manual_add');

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26', 'monitorado' => true, 'grau' => 1,
        'proxima_varredura_em' => now()->subHour(),
        'monitoramento_pausado_motivo' => 'cobertura',
    ]);

    app(VarreduraProcessos::class)->executar(collect([$p]));

    expect($p->fresh()->monitoramento_pausado_motivo)->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// A cobrança não pode deixar a espera pendurada nem o ciclo reservado sem pagamento
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('debito recusado NAO deixa a varredura reservada valendo', function () {
    // A reserva de `proxima_varredura_em` é o que torna job × scheduler idempotentes, mas
    // verificação que ninguém pagou não pode seguir liberada: a varredura consultaria de graça.
    fakeProviderProcessual();

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26', 'monitorado' => true, 'grau' => 1,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    // Saldo zero: o `deduct` recusa DEPOIS de a reserva ter sido gravada.
    $r = app(\App\Services\Monitoramento\CobrancaMonitoramento::class)->cobrarProcesso($p);

    expect($r)->toBe(\App\Services\Monitoramento\CobrancaMonitoramento::SEM_SALDO)
        ->and($p->fresh()->monitoramento_pausado_motivo)->toBe('saldo')
        // Reagendado para D+1, não deixado no passado: no passado o scheduler o repescaria a cada
        // hora e queimaria uma tentativa de débito por tick.
        ->and($p->fresh()->proxima_varredura_em->isFuture())->toBeTrue();
});

test('tribunal fora do ar no job encerra a espera em vez de girar', function () {
    // O banner pergunta "já chegou?" desde a ativação. Caminho que sai do job sem estado terminal
    // reintroduz o spinner eterno pela porta da cobrança.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    app(SaldoService::class)->add($this->user, Processo::PRECO_VARREDURA, 'manual_add');

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26', 'monitorado' => true, 'grau' => 1,
    ]);

    (new VarrerProcessosJob([$p->id]))->handle(
        app(VarreduraProcessos::class),
        app(\App\Services\Monitoramento\CobrancaMonitoramento::class),
    );

    $progresso = \App\Services\Monitoramento\ProgressoVarredura::ler($this->user->id, $p->id);

    expect($progresso['estado'])->toBe('indisponivel')
        ->and($progresso['concluido'])->toBeTrue()
        // E nada foi cobrado por uma verificação que não se consegue fazer.
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(0.60);
});

test('processo que ja tinha historico encerra a espera sem consultar de novo', function () {
    $fake = fakeProviderProcessual();
    app(SaldoService::class)->add($this->user, Processo::PRECO_VARREDURA, 'manual_add');

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26', 'monitorado' => true, 'grau' => 1,
        'ultima_verificacao_em' => now()->subDay(),
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $p->id, 'data' => now()->subDay(), 'texto' => 'Conclusos',
        'hash' => sha1($p->id.'|conclusos'), 'tier' => ProcessoMovimentacao::TIER_RUIDO,
    ]);

    (new VarrerProcessosJob([$p->id]))->handle(
        app(VarreduraProcessos::class),
        app(\App\Services\Monitoramento\CobrancaMonitoramento::class),
    );

    $progresso = \App\Services\Monitoramento\ProgressoVarredura::ler($this->user->id, $p->id);

    // ⚠️ Inverteu em 2026-08-18: antes o job cobrava o ciclo mensal aqui (o mês começava, mesmo
    // sem consulta). Com o preço por verificação, cobrar sem consultar é debitar por serviço não
    // prestado — o histórico veio da busca, então NADA é cobrado.
    expect($progresso['concluido'])->toBeTrue()
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(0.60)
        ->and(\App\Models\SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(0)
        ->and($fake->chamadas)->toBeEmpty();
});

test('processo que só tem publicações do DJEN ainda precisa da linha de base do tribunal', function () {
    // Processo nascido do monitoramento por OAB: as publicações do DJEN (`rotulo = djen`) NÃO são
    // o histórico do tribunal. Contá-las como "já tem histórico" fazia o "Acompanhar completo"
    // ligar o monitoramento sem consultar nada até o dia seguinte.
    $fake = fakeProviderProcessual();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26', 'monitorado' => true, 'grau' => 1,
    ]);
    ProcessoMovimentacao::create([
        'processo_id' => $p->id, 'data' => now()->subDay(), 'texto' => 'Intimação publicada no DJEN — Vara',
        'rotulo' => 'djen', 'historica' => true, 'notificada_em' => now(),
        'hash' => sha1($p->id.'|djen'), 'tier' => ProcessoMovimentacao::TIER_CRITICO,
    ]);

    (new VarrerProcessosJob([$p->id]))->handle(
        app(VarreduraProcessos::class),
        app(\App\Services\Monitoramento\CobrancaMonitoramento::class),
    );

    expect($fake->chamadas)->not->toBeEmpty()
        ->and($p->fresh()->ultima_verificacao_em)->not->toBeNull();
});

test('ativar respeita o grau que o processo já tem ao escolher a fonte', function () {
    // Processo do 2º grau (nascido pelo DJEN com origem 0000) não pode ganhar a fonte do 1º grau
    // só porque o `ativar()` perguntava ao roteador sem o grau.
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224', 'tribunal' => '8.26', 'grau' => 2, 'monitorado' => false,
        'cliente_id' => Cliente::where('user_id', $this->user->id)->value('id')]);

    $r = app(MonitorarProcessoService::class)->ativar($this->user, '0041913-62.2006.8.26.0224');

    expect($r['ok'])->toBeTrue()
        ->and($r['processo']->fonte_chave)->toBe(app(TribunalRouter::class)->resolver('00419136220068260224', 2)?->chave())
        ->and($r['processo']->fonte_chave)->not->toBe(app(TribunalRouter::class)->resolver('00419136220068260224', 1)?->chave());
});
