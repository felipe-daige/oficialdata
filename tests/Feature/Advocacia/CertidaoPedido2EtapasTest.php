<?php

use App\Jobs\VerificarCertidaoPedidoJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrjPedidoFonte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

// Suíte sem RefreshDatabase (estado compartilhado): isola as escritas deste arquivo numa transação
// revertida ao fim de cada teste, pra os participantes/clientes/certidões/pedidos criados aqui não
// vazarem e colidirem com outros arquivos.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.email_solicitante', 'sistema@oficialdata.com.br');
    // 🔴 Este arquivo guarda o MOTOR pelo caminho da REVENDA. Desde 2026-09-11 a conferência das
    // certidões do SAJ (TJSP e TJMS) sai pelo portal do tribunal quando a direta está liberada, e
    // esse caminho tem cobertura própria em `CaminhoDiretoSajTjspTest`. Tirar as diretas aqui é o
    // que mantém este arquivo medindo o que ele se propõe — e exercita a saída de emergência.
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_filter(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        fn (string $chave) => ! str_ends_with($chave, '_direta'),
    )));
});

function novoParticipante(int $userId): int
{
    return \DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($userId),
        'user_id' => $userId, 'documento' => '97551165000193', 'razao_social' => 'HIDRATOP',
        'uf' => 'MS', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function novoCliente(int $userId): int
{
    return \DB::table('clientes')->insertGetId([
        'user_id' => $userId, 'documento' => '97551165000193', 'nome' => 'HIDRATOP',
        'razao_social' => 'HIDRATOP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('TjmsPedidoFonte: contrato de 2 etapas (params, correlacao, obter)', function () {
    $fonte = new TjmsPedidoFonte;
    $alvo = ['cnpj' => '97.551.165/0001-93', 'uf' => 'MS', 'razao_social' => 'HIDRATOP LTDA', 'municipio' => 'DOURADOS'];

    expect($fonte)->toBeInstanceOf(FonteDuasEtapas::class)
        ->and($fonte->chave())->toBe('certidao_tjms')
        ->and($fonte->aplicavelPara($alvo))->toBeTrue()
        // fora de MS → indisponível sem cobrar
        ->and($fonte->aplicavelPara(['uf' => 'SP', 'razao_social' => 'X', 'municipio' => 'SP']))->toBeFalse();

    // Etapa 1: cnpj + nome_razao_social + comarca (Title-case do município) + modelo + email.
    // Grafia validada por smoke real (pedido 10559945): comarca "Dourados" + modelo "WEB - Ação Cível".
    expect($fonte->params($alvo))->toBe([
        'cnpj' => '97551165000193',
        'nome_razao_social' => 'HIDRATOP LTDA',
        'comarca' => 'Dourados',
        'modelo' => 'WEB - Ação Cível',
        'email' => 'sistema@oficialdata.com.br',
    ]);

    // Etapa 1 bem-sucedida = pedido pendente (Em andamento).
    $bloco = $fonte->normalizar(['data' => [['numero_pedido' => '12345', 'data_pedido' => '2026-07-22']]], 'sucesso');
    expect($bloco['certidao_tjms']['status'])->toBe('Em andamento');

    // Correlação extraída da etapa 1 → params da etapa 2.
    expect($fonte->extrairCorrelacao(['numero_pedido' => '12345', 'data_pedido' => '2026-07-22']))
        ->toBe(['numero_pedido' => '12345', 'data_pedido' => '2026-07-22'])
        ->and($fonte->extrairCorrelacao(['numero_pedido' => '']))->toBe([]); // etapa 1 incompleta

    // Etapa 2 exige data_pedido em ISO; a etapa 1 devolve BR (dd/mm/aaaa) → converte.
    // Mandar BR dá 607 com errors[] vazio (validado no smoke do pedido 10559945).
    expect($fonte->paramsObter($alvo, ['numero_pedido' => '12345', 'data_pedido' => '22/07/2026']))
        ->toBe(['cnpj' => '97551165000193', 'numero_pedido' => '12345', 'data_pedido' => '2026-07-22'])
        ->and($fonte->paramsObter($alvo, ['numero_pedido' => '1', 'data_pedido' => '2026-07-22'])['data_pedido'])
        ->toBe('2026-07-22'); // já ISO passa direto

    // Etapa 2: ainda não emitida × emitida negativa.
    expect($fonte->mapearObter(['conseguiu_emitir_pdf' => false])['pronta'])->toBeFalse();
    $ok = $fonte->mapearObter(['conseguiu_emitir_pdf' => true, 'nada_consta' => true, 'titulo' => 'CERTIDÃO', 'site_receipt' => 'http://x/cert.pdf']);
    expect($ok['pronta'])->toBeTrue()
        ->and($ok['bloco']['status'])->toBe('Negativa')
        ->and($ok['bloco']['comprovante'])->toBe('http://x/cert.pdf');
});

test('certidao_tjms esta registrada como fonte de 2 etapas', function () {
    $fonte = app(FonteRegistry::class)->get('certidao_tjms');
    expect($fonte)->toBeInstanceOf(FonteDuasEtapas::class);
});

test('TjrjPedidoFonte resolve finalidade POR COMARCA (Capital≠Petrópolis)', function () {
    // Smoke pago 2026-07-25: a lista de finalidades é específica por comarca+tipo. Capital cível
    // aceita "Cadastro" (não "Outros (Acao Civel)"); Petrópolis é o inverso — não há string única.
    $fonte = new TjrjPedidoFonte;

    $capital = $fonte->params(['cnpj' => '33.000.167/0001-01', 'uf' => 'RJ', 'razao_social' => 'PETROBRAS', 'municipio' => 'RIO DE JANEIRO']);
    expect($capital['comarca'])->toBe('Capital')
        ->and($capital['finalidade'])->toBe('Cadastro')
        ->and($capital['tipo_certidao'])->toBe('civel')
        ->and($capital['cnpj'])->toBe('33000167000101');

    $petropolis = $fonte->params(['cnpj' => '16691059000456', 'uf' => 'RJ', 'razao_social' => 'FAMART', 'municipio' => 'PETROPOLIS']);
    expect($petropolis['comarca'])->toBe('Petrópolis')
        ->and($petropolis['finalidade'])->toBe('Outros (Acao Civel)');

    // Comarca fora do mapa → best-effort Title-case do município + finalidade global (não validada;
    // pode dar 608 se a grafia/finalidade não bater — mapear a comarca quando surgir demanda).
    $foraMapa = $fonte->params(['cnpj' => '16691059000456', 'uf' => 'RJ', 'razao_social' => 'X', 'municipio' => 'ANGRA DOS REIS']);
    expect($foraMapa['comarca'])->toBe('Angra Dos Reis')
        ->and($foraMapa['finalidade'])->toBe('Cadastro'); // fallback global
});

test('criar(): etapa 1 vira CertidaoPedido solicitada; o sweep (nao criar) despacha o follow-up', function () {
    Queue::fake();
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    $fonte = new TjmsPedidoFonte;
    $alvo = ['cnpj' => '97551165000193', 'uf' => 'MS', 'razao_social' => 'HIDRATOP', 'municipio' => 'DOURADOS'];

    $pedido = app(CertidaoPedidoService::class)->criar(
        $fonte, $alvo, ['numero_pedido' => '999', 'data_pedido' => '2026-07-22'],
        $user->id, 'participante', $pid, '97551165000193', $lote->id,
    );

    expect($pedido)->not->toBeNull()
        ->and($pedido->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and($pedido->correlacao)->toBe(['numero_pedido' => '999', 'data_pedido' => '2026-07-22'])
        ->and($pedido->slug_obter)->toBe('tribunal/tjms/obter-certidao')
        ->and($pedido->proxima_verificacao_em)->not->toBeNull();

    // criar() NÃO despacha job (self-dispatch sob unique-lock era descartado); o sweep é o motor.
    Queue::assertNotPushed(VerificarCertidaoPedidoJob::class);

    // Etapa 1 sem correlação → não cria pedido (o motor trata como falha).
    expect(app(CertidaoPedidoService::class)->criar($fonte, $alvo, [], $user->id, 'participante', $pid, '97551165000193', $lote->id))
        ->toBeNull();
});

test('verificar(): etapa 2 emitida finaliza (certidoes + PDF + card do lote + estado baixada)', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $cid = novoCliente($user->id);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => null, 'cliente_id' => $cid,
        'status' => 'sucesso', 'resultado_dados' => ['certidao_tjms' => ['status' => 'Em andamento']],
    ]);
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'cliente_id' => $cid, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_tjms',
        'slug_obter' => 'tribunal/tjms/obter-certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '999', 'data_pedido' => '2026-07-22'],
        'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'tribunal/tjms/obter-certidao')) {
            return Http::response(['code' => 200, 'code_message' => 'ok', 'errors' => [], 'data' => [[
                'conseguiu_emitir_pdf' => true, 'nada_consta' => true, 'titulo' => 'CERTIDÃO CÍVEL',
                'numero_certidao' => 'TJMS-2026-1', 'site_receipt' => 'https://x/cert.pdf',
            ]]], 200);
        }

        return Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']); // download do PDF

    });

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->status_certidao)->toBe('Negativa')
        ->and($pedido->arquivo_path)->not->toBeNull()
        ->and($pedido->concluido_em)->not->toBeNull();

    // Gravou em `certidoes`.
    $cert = \DB::table('certidoes')->where('user_id', $user->id)->where('tipo', 'certidao_tjms')->first();
    expect($cert)->not->toBeNull()->and($cert->status)->toBe('Negativa');

    // Atualizou o card do lote (Em andamento → Negativa).
    expect($resultado->fresh()->resultado_dados['certidao_tjms']['status'])->toBe('Negativa');
});

test('verificar(): ainda nao emitida reagenda; estourar a janela marca falhou', function () {
    Queue::fake();
    $user = User::factory()->create();
    Http::fake(fn () => Http::response(['code' => 200, 'code_message' => 'ok', 'errors' => [], 'data' => [[
        'conseguiu_emitir_pdf' => false,
    ]]], 200));

    $pid = novoParticipante($user->id);
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'alvo_tipo' => 'participante', 'participante_id' => $pid,
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_tjms',
        'slug_obter' => 'tribunal/tjms/obter-certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '1', 'data_pedido' => '2026-07-22'], 'tentativas' => 0,
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());
    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->fresh()->proxima_verificacao_em)->not->toBeNull();

    // Esgota a janela → falhou. Reset de proxima pro passado simula o vencimento (o claim atômico
    // exige proxima <= now() pra reivindicar; em prod o sweep só re-dispara após o backoff).
    $pedido->update(['tentativas' => 5, 'proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido->fresh());
    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and($pedido->fresh()->concluido_em)->not->toBeNull();
});

test('claim atomico: pedido com proxima_verificacao no FUTURO nao e reivindicado (sem chamada paga)', function () {
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);
    Http::fake(); // qualquer chamada externa aqui seria um bug

    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'alvo_tipo' => 'participante', 'participante_id' => $pid,
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_tjms',
        'slug_obter' => 'tribunal/tjms/obter-certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '1', 'data_pedido' => '22/07/2026'],
        'proxima_verificacao_em' => now()->addHours(4), // ainda não venceu
    ]);

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    Http::assertNothingSent(); // não reivindicou → não consultou → não pagou
    expect($pedido->fresh()->estado)->toBe(CertidaoPedido::SOLICITADA);
});

test('falha TECNICA (615) nao consome conferencia do tribunal e usa retry curto 15s/30s', function () {
    Queue::fake();
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);
    // 615 = origem fora do ar → classe `retry` (transitória), não é "tribunal ainda não emitiu".
    Http::fake(fn () => Http::response(['code' => 615, 'code_message' => 'origem indisponivel', 'errors' => [], 'data' => []], 200));

    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'alvo_tipo' => 'participante', 'participante_id' => $pid,
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_tjms',
        'slug_obter' => 'tribunal/tjms/obter-certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '1', 'data_pedido' => '22/07/2026'],
    ]);

    // helper: força o pedido a "vencido" antes de cada verificar (em prod o sweep espera o backoff).
    $vencer = fn () => $pedido->update(['proxima_verificacao_em' => now()->subSecond()]);

    // 1ª falha técnica: tentativas do TRIBUNAL segue 0; técnica vai a 1; reagenda curto (~15s).
    app(CertidaoPedidoService::class)->verificar($pedido->fresh());
    $p = $pedido->fresh();
    expect($p->tentativas)->toBe(0)
        ->and($p->tentativas_tecnicas)->toBe(1)
        ->and($p->proxima_verificacao_em->diffInSeconds(now()))->toBeLessThanOrEqual(20);

    // 2ª falha técnica: técnica 2, ~30s, tribunal ainda 0.
    $vencer();
    app(CertidaoPedidoService::class)->verificar($pedido->fresh());
    $p = $pedido->fresh();
    expect($p->tentativas)->toBe(0)->and($p->tentativas_tecnicas)->toBe(2);

    // 3ª estoura o teto técnico (2) → conta como conferência do tribunal e zera a técnica.
    $vencer();
    app(CertidaoPedidoService::class)->verificar($pedido->fresh());
    $p = $pedido->fresh();
    expect($p->tentativas)->toBe(1)
        ->and($p->tentativas_tecnicas)->toBe(0)
        ->and($p->estado)->toBe(CertidaoPedido::PROCESSANDO);
});

test('backoff da conferencia é ESCALONADO (1h, 4h, 12h, 24h) — cada obter é chamada paga', function () {
    $fonte = new TjmsPedidoFonte;
    expect($fonte->prazoInicialMinutos())->toBe(60)
        ->and($fonte->intervaloVerificacaoMinutos(1))->toBe(60)
        ->and($fonte->intervaloVerificacaoMinutos(2))->toBe(240)
        ->and($fonte->intervaloVerificacaoMinutos(3))->toBe(720)
        ->and($fonte->intervaloVerificacaoMinutos(4))->toBe(1440)
        ->and($fonte->intervaloVerificacaoMinutos(9))->toBe(1440) // satura no último degrau
        ->and($fonte->maxVerificacoes())->toBe(5);
});

test('estado DISPONIVEL: falha na persistencia apos emissao retoma SEM re-consultar (nao re-paga)', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);

    // Pedido já em DISPONIVEL com o veredito guardado (etapa 2 emitiu mas a persistência falhou).
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'alvo_tipo' => 'participante', 'participante_id' => $pid,
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_tjms',
        'slug_obter' => 'tribunal/tjms/obter-certidao', 'estado' => CertidaoPedido::DISPONIVEL,
        'correlacao' => ['numero_pedido' => '1', 'data_pedido' => '22/07/2026'],
        'resultado_bloco' => ['status' => 'Negativa', 'certidao_codigo' => 'TJMS-9', 'comprovante' => 'https://x/c.pdf'],
        'proxima_verificacao_em' => now()->subMinute(),
    ]);

    // Só o DOWNLOAD do PDF pode sair; o obter-certidao (pago) NÃO pode ser chamado de novo.
    Http::fake(function ($request) {
        expect($request->url())->not->toContain('tribunal/tjms/obter-certidao');

        return Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']);
    });

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $p = $pedido->fresh();
    expect($p->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($p->status_certidao)->toBe('Negativa')
        ->and($p->resultado_bloco)->toBeNull(); // limpo ao concluir
});

test('sweep certidoes:verificar-pedidos reenfileira os vencidos e ignora os concluidos', function () {
    Queue::fake();
    CertidaoPedido::query()->delete(); // suíte sem RefreshDatabase: parte de estado limpo
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);
    $base = ['user_id' => $user->id, 'alvo_tipo' => 'participante', 'participante_id' => $pid,
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_tjms', 'slug_obter' => 'tribunal/tjms/obter-certidao'];

    CertidaoPedido::create($base + ['estado' => CertidaoPedido::SOLICITADA, 'proxima_verificacao_em' => now()->subHour()]); // vencido
    CertidaoPedido::create($base + ['estado' => CertidaoPedido::PROCESSANDO, 'proxima_verificacao_em' => now()->addDay()]); // futuro
    CertidaoPedido::create($base + ['estado' => CertidaoPedido::BAIXADA, 'proxima_verificacao_em' => now()->subHour()]);   // concluído

    $this->artisan('certidoes:verificar-pedidos')->assertSuccessful();

    Queue::assertPushed(VerificarCertidaoPedidoJob::class, 1); // só o vencido em aberto
});

test('CertidaoTrfFonte é FonteEntregaEmail e correlaciona por tribunal + documento (+protocolo)', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;

    expect($fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteEntregaEmail::class)
        ->and($fonte->correlacaoEmail(['cnpj' => '97.551.165/0001-93'], ['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO]))
        ->toBe(['tribunal' => 'trf', 'documento' => '97551165000193'])
        // protocolo quando presente no bloco
        ->and($fonte->correlacaoEmail(['documento' => '97551165000193'], ['certidao_codigo' => 'CJF-9'])['protocolo'])
        ->toBe('CJF-9');
});

test('criarEmail cria pedido trilha-email (sem slug_obter, deadline setada) e é idempotente', function () {
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;
    $svc = app(CertidaoPedidoService::class);
    $alvo = ['documento' => '97551165000193', 'tipo_pessoa' => 'PJ'];
    $bloco = ['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO];

    $p = $svc->criarEmail($fonte, $alvo, $bloco, $user->id, 'participante', $pid, '97551165000193', null);

    expect($p->entrega)->toBe(CertidaoPedido::ENTREGA_EMAIL)
        ->and($p->slug_obter)->toBeNull()
        ->and($p->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and($p->correlacao['tribunal'])->toBe('trf')
        ->and($p->proxima_verificacao_em)->not->toBeNull()
        ->and($p->entregaPorEmail())->toBeTrue();

    // Reprocessamento do lote não duplica o pedido aberto.
    $p2 = $svc->criarEmail($fonte, $alvo, $bloco, $user->id, 'participante', $pid, '97551165000193', null);
    expect($p2->id)->toBe($p->id)
        ->and(CertidaoPedido::where('user_id', $user->id)->where('entrega', 'email')->count())->toBe(1);
});

test('verificar() em pedido email vencido FALHA por timeout sem consultar o provedor', function () {
    Http::fake();
    $user = User::factory()->create();
    $pid = novoParticipante($user->id);

    $p = CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA, 'correlacao' => ['tribunal' => 'trf', 'documento' => '97551165000193'],
        'proxima_verificacao_em' => now()->subDay(), 'solicitado_em' => now()->subDays(4),
    ]);

    app(CertidaoPedidoService::class)->verificar($p);
    $p->refresh();

    expect($p->estado)->toBe(CertidaoPedido::FALHOU)
        ->and($p->concluido_em)->not->toBeNull();
    Http::assertNothingSent();
});

test('finalizarPorEmail arquiva o PDF (bytes), grava certidoes, atualiza card e notifica', function () {
    Storage::fake('local');
    Illuminate\Support\Facades\Notification::fake();

    $user = User::factory()->create();
    $pid = novoParticipante($user->id);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'fontes_selecionadas' => ['certidao_trf'],
        'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't-email',
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $pid, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_trf' => ['status' => 'Em andamento']],
    ]);

    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $pid, 'alvo_tipo' => 'participante',
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA, 'correlacao' => ['tribunal' => 'trf'],
        'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);

    app(CertidaoPedidoService::class)->finalizarPorEmail(
        $pedido,
        ['status' => 'Negativa', 'certidao_codigo' => 'CJF-777', 'nada_consta' => true],
        '%PDF-1.7 conteudo da certidao',
    );
    $pedido->refresh();

    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->status_certidao)->toBe('Negativa')
        ->and($pedido->arquivo_path)->toStartWith('comprovantes/'.$user->id.'/')
        ->and($pedido->arquivo_path)->toEndWith('.pdf')
        ->and($pedido->concluido_em)->not->toBeNull();
    Storage::disk('local')->assertExists($pedido->arquivo_path);

    // Card do lote passou de "Em andamento" pro veredito.
    $card = ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados['certidao_trf'];
    expect($card['status'])->toBe('Negativa')
        ->and($card['comprovante_arquivo'])->toBe($pedido->arquivo_path);

    // Gravou em certidoes + notificou o usuário.
    expect(\DB::table('certidoes')->where('tipo', 'certidao_trf')->where('alvo_documento', '97551165000193')->exists())->toBeTrue();
    Illuminate\Support\Facades\Notification::assertSentTo($user, \App\Notifications\CertidaoProntaNotification::class);
});

test('CertidaoProntaNotification entrega o PDF anexo, o resultado e o link pro Meus Arquivos', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    Storage::disk('local')->put('comprovantes/'.$user->id.'/2026/07/Certidao__X.pdf', '%PDF-1.7 x');

    $notif = new \App\Notifications\CertidaoProntaNotification(
        'certidao_trf', '97551165000193', 'Negativa',
        'comprovantes/'.$user->id.'/2026/07/Certidao__X.pdf', 'CJF-1',
        4242, // consulta_lote_id — destino do botão
        [
            'razao_social' => 'ACME COMERCIO LTDA',
            'tipo_label' => 'Participante · contraparte de MINHA EMPRESA LTDA',
            'mov_12m' => ['qtd' => 3, 'valor' => 1500.0],
            'mov_total' => ['qtd' => 10, 'valor' => 50000.0],
        ],
    );
    $mail = $notif->toMail($user);
    $arr = $mail->toArray();
    $html = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode("\n");

    expect($mail->subject)->toContain('Sua certidão está pronta')
        // botão leva pra PÁGINA do resultado da consulta (lote.show), não pro JSON nem download cru.
        ->and($arr['actionText'])->toBe('Ver resultado da consulta')
        ->and($arr['actionUrl'])->toEndWith('/app/consulta/lote/4242')
        ->and($arr['actionUrl'])->not->toContain('/resultados')
        ->and($arr['actionUrl'])->not->toContain('/download')
        // entrega: o PDF vai ANEXO (nome legível, sem o ULID do arquivamento) e a via fica no Meus Arquivos.
        ->and($mail->rawAttachments)->toHaveCount(1)
        ->and($mail->rawAttachments[0]['name'])->toBe('Certidão Justiça Federal (TRFs) - 97.551.165-0001-93.pdf')
        ->and($mail->rawAttachments[0]['data'])->toBe('%PDF-1.7 x')
        // resultado em destaque + leitura do que ele significa.
        ->and($mail->subject)->toContain('Negativa')
        ->and($html)->toContain('Resultado da certidão')
        ->and($html)->toContain('Nada consta contra o documento consultado')
        // contexto de negócio: razão social, cliente/participante (de quem) e movimentação 12m+total.
        ->and($html)->toContain('ACME COMERCIO LTDA')
        ->and($html)->toContain('contraparte de MINHA EMPRESA LTDA')
        ->and($html)->toContain('Movimentação com esta contraparte')
        ->and($html)->toContain('Últimos 12 meses')
        ->and($html)->toContain('Total histórico');
});

test('CertidaoProntaNotification sem lote cai pro download em Meus Arquivos (fallback do botão)', function () {
    $user = User::factory()->create();

    $notif = new \App\Notifications\CertidaoProntaNotification(
        'certidao_trf', '97551165000193', 'Negativa',
        'comprovantes/'.$user->id.'/2026/07/Certidao__X.pdf', 'CJF-1',
        null, // sem lote → fallback
    );
    $arr = $notif->toMail($user)->toArray();

    expect($arr['actionText'])->toBe('Abrir em Meus Arquivos')
        ->and($arr['actionUrl'])->toContain('/app/arquivos/')
        ->and($arr['actionUrl'])->toContain('/download');
});

test('TjrjPedidoFonte: 2 etapas RJ-only, correlação por numero_requerimento (array), obter emite', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjrj']);
    config()->set('advocacia.email_solicitante', 'contato@oficialdata.com.br');
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjrjPedidoFonte;
    $alvo = ['cnpj' => '19.131.243/0001-97', 'uf' => 'RJ', 'razao_social' => 'ACME RJ', 'municipio' => 'RIO DE JANEIRO'];

    expect($fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteDuasEtapas::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->aplicavelPara(['uf' => 'SP', 'razao_social' => 'X', 'municipio' => 'SP']))->toBeFalse();

    // Etapa 1: nome + email + tipo_certidao + comarca ("Capital" p/ a capital) + finalidade + cnpj.
    expect($fonte->params($alvo))->toBe([
        'cnpj' => '19131243000197',
        'nome' => 'ACME RJ',
        'email' => 'contato@oficialdata.com.br',
        'tipo_certidao' => 'civel',
        'comarca' => 'Capital',
        'finalidade' => 'Cadastro',
    ]);

    // Correlação: numero_requerimento vem como ARRAY — pega o 1º.
    expect($fonte->extrairCorrelacao(['numero_requerimento' => ['REQ-1', 'REQ-2']]))
        ->toBe(['numero_requerimento' => 'REQ-1'])
        ->and($fonte->extrairCorrelacao(['numero_requerimento' => []]))->toBe([]);

    // Etapa 1 marca pendente; etapa 2 sem emissão repete; com emissão finaliza.
    expect($fonte->normalizar(['data' => [[]]], 'sucesso')['certidao_tjrj']['status'])->toBe(\App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($fonte->mapearObter([])['pronta'])->toBeFalse();

    $ok = $fonte->mapearObter([
        'conseguiu_emitir_certidao_negativa' => true, 'numero_certidao' => 'CERT-9',
        'data_validade' => '31/12/2026', 'site_receipt' => 'https://x/tjrj.pdf', 'situacao' => 'Download efetuado',
    ]);
    expect($ok['pronta'])->toBeTrue()
        ->and($ok['bloco']['status'])->toBe('Negativa')
        ->and($ok['bloco']['certidao_codigo'])->toBe('CERT-9')
        ->and($ok['bloco']['comprovante'])->toBe('https://x/tjrj.pdf');
});

test('CertidaoTrf3Fonte: single-call (resolve na etapa 1), veredito por nada_consta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf3']);
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3Fonte;

    expect($fonte)->not->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteDuasEtapas::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);

    // PJ manda razao_social; PF manda nome. abrangencia/tipo default Regional/Cível.
    // ⚠️ SEM cnpj/cpf: o endpoint recusa documento + nome JUNTOS (607, smoke 2026-07-25) — só o nome.
    expect($fonte->params(['tipo_pessoa' => 'PJ', 'cnpj' => '19131243000197', 'razao_social' => 'ACME']))
        ->toBe(['abrangencia' => '1', 'tipo' => '1', 'razao_social' => 'ACME'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'cpf' => '08403652178', 'nome' => 'FULANO']))
        ->toBe(['abrangencia' => '1', 'tipo' => '1', 'nome' => 'FULANO']);

    $neg = $fonte->normalizar(['data' => [[
        'nada_consta' => true, 'numero_certidao' => 'TRF3-1', 'codigo_verificacao' => 'V1',
        'dados_solicitacao' => ['protocolo' => 'P-1'], 'site_receipt' => 'https://x/trf3.pdf',
    ]]], 'sucesso')['certidao_trf3'];

    expect($neg['status'])->toBe('Negativa')
        ->and($neg['nada_consta'])->toBeTrue()
        ->and($neg['certidao_codigo'])->toBe('TRF3-1')
        ->and($neg['comprovante'])->toBe('https://x/trf3.pdf'); // site_receipt injetado pela base

    $pos = $fonte->normalizar(['data' => [['nada_consta' => false, 'numero_certidao' => 'TRF3-2']]], 'sucesso')['certidao_trf3'];
    expect($pos['status'])->toBe('Positiva');
});

test('TJRJ dedup 30 dias vira bloco reembolsável (estornável), não 620 silencioso', function () {
    $fonte = new TjrjPedidoFonte;

    $dedup = ['errors' => ['Não é possível solicitar novas certidões cujo requerido (nome pesquisado) e modelo/finalidade já tenham sido solicitados a menos de 30 dias na mesma Comarca. Número da Certidão solicitada recentemente nesta Comarca: 2026.6660701.502-1. Nome pesquisado: X. Por favor, aguarde 30 dia(s) para solicitar nova certidão.']];

    $bloco = $fonte->blocoDedupReembolsavel($dedup);
    expect($bloco)->not->toBeNull()
        ->and($bloco['certidao_tjrj']['status'])->toBe('INDISPONIVEL')
        ->and($bloco['certidao_tjrj']['mensagem'])->toContain('2026.6660701.502-1')
        ->and($bloco['certidao_tjrj']['mensagem'])->not->toContain('502-1.') // sem ponto final grudado
        ->and($bloco['certidao_tjrj']['mensagem'])->toContain('estornado');

    // 620 comum (GOV.BR autorização) NÃO é dedup — segue a política padrão (não estorna).
    expect($fonte->blocoDedupReembolsavel(['errors' => ['Autorize o acesso no GOV.BR e tente novamente.']]))->toBeNull()
        ->and($fonte->blocoDedupReembolsavel([]))->toBeNull();
});

test('TJRJ obter "Pré Análise" é ainda-processando (reagenda), não falha terminal', function () {
    $fonte = new TjrjPedidoFonte;
    // Assinatura real do obter enquanto o requerimento não emitiu (smoke 2026-07-25).
    expect($fonte->etapa2AindaProcessando(['errors' => ['O site ou aplicativo de origem emitiu um erro... Pré Análise']]))->toBeTrue()
        ->and($fonte->etapa2AindaProcessando(['errors' => ['Pré-Análise']]))->toBeTrue()
        // Erro determinístico de verdade NÃO é "processando" → segue pra falha terminal.
        ->and($fonte->etapa2AindaProcessando(['errors' => ['Requerimento inválido ou inexistente.']]))->toBeFalse()
        ->and($fonte->etapa2AindaProcessando([]))->toBeFalse();

    // Default da base (fontes sem esse comportamento) é false.
    expect((new TjmsPedidoFonte)->etapa2AindaProcessando(['errors' => ['Pré Análise']]))->toBeFalse();
});

test('TJSP distribuição: o endereço do pedido é GRAVADO na etapa 1 e nunca recalculado', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);

    $user = User::factory()->create();
    $participanteId = novoParticipante($user->id);
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspFalenciasFonte;
    $alvo = ['tipo_pessoa' => 'PJ', 'documento' => '97551165000193', 'cnpj' => '97551165000193', 'razao_social' => 'HIDRATOP LTDA'];

    // Etapa 1: o endereço vai no `email_envio` e volta na correlação — é o mesmo, não outro.
    $enviado = $fonte->params($alvo)['email_envio'];

    $pedido = app(CertidaoPedidoService::class)->criar(
        $fonte, $alvo,
        ['numero_pedido' => '7253495', 'pedido_data' => '29/08/2026', 'cnpj' => '97551165000193'],
        $user->id, 'participante', $participanteId, '97551165000193', null,
    );

    expect($pedido)->not->toBeNull()
        ->and($pedido->tipo)->toBe('certidao_tjsp_falencias')
        ->and($pedido->slug_obter)->toBe('tribunal/tjsp/obter-certidao')
        // `entrega` vem do DEFAULT do banco (a instância recém-criada ainda não o tem em memória).
        ->and($pedido->fresh()->entrega)->toBe(CertidaoPedido::ENTREGA_PROTOCOLO)
        ->and($pedido->correlacao['email_envio'])->toBe($enviado)
        ->and($pedido->correlacao['pedido_data'])->toBe('2026-08-29');

    // Reler o pedido devolve o MESMO endereço: com pedido em voo, o tribunal responde no endereço
    // que constava dele — recalcular perderia a certidão.
    expect($pedido->fresh()->correlacao['email_envio'])->toBe($enviado);
});

test('etapa 2 de pessoa FÍSICA manda `cpf`, não `cnpj` — o tipo sai do documento', function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');

    $user = User::factory()->create();
    $cpf = '08403652178';
    \DB::table('participantes')->insert([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => $cpf, 'razao_social' => 'FULANO', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = \DB::table('participantes')->where('user_id', $user->id)->where('documento', $cpf)->value('id');

    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante',
        'alvo_documento' => $cpf, 'tipo' => 'certidao_tjsp_execucao_penal',
        'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO, 'slug_obter' => 'tribunal/tjsp/obter-certidao',
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '99947819', 'pedido_data' => '2026-08-30'],
        'proxima_verificacao_em' => now()->subMinute(), 'solicitado_em' => now(),
    ]);

    // 🔴 Enquanto o serviço montava `['cnpj' => $documento]` cravado, TODA fonte de 2 etapas de PF
    // mandava o CPF no param `cnpj` e a origem recusava — com o pedido já protocolado e pago
    // (medido nos pedidos #13–#15 do TJSP em 2026-08-30).
    Http::fake(['*' => Http::response([
        'code' => 200, 'code_message' => 'ok', 'errors' => [],
        'data' => [['certidao_codigo' => '4276313', 'conseguiu_emitir_certidao_negativa' => true,
            'emissao_data' => '2026-08-30', 'site_receipt' => 'https://origem/cert.pdf']],
    ], 200)]);
    Storage::fake('local');

    app(CertidaoPedidoService::class)->verificar($pedido);

    Http::assertSent(function ($request) use ($cpf) {
        $corpo = $request->data() ?: json_decode((string) $request->body(), true) ?: [];
        $url = (string) $request->url();

        return str_contains($url, 'obter-certidao')
            && (($corpo['cpf'] ?? null) === $cpf || str_contains($url, 'cpf='.$cpf))
            && ! isset($corpo['cnpj'])
            && ! str_contains($url, 'cnpj=');
    });

    expect($pedido->refresh()->status_certidao)->toBe('Negativa');
});
