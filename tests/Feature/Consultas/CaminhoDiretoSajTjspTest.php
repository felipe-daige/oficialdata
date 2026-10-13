<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspCivelDistribuicaoDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspExecucaoPenalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspFalenciasDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspInventariosDiretaFonte;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Certidões de distribuição do TJSP pelo SAJ lido por nós (pendência #21): o produto continua sendo
 * a vendida; o que muda é por onde as duas etapas saem.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('consultas.providers.saj_certidoes.portais.tjsp', 'https://esaj.tjsp.jus.br');
    config()->set('consultas.providers.saj_certidoes.pausa_ms', 0);
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);
    config()->set('services.capsolver.key', 'chave-teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_falencias', 'certidao_tjsp_falencias_direta']);
    // A config de produção já libera PF nas 5 (2026-09-12). Cada teste diz o gate que quer.
    config()->set('advocacia.fontes_pf_liberadas', []);
});

function sajPedidoDaRevenda(): array
{
    $user = User::factory()->create();
    $clienteId = \DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA',
        'razao_social' => 'F. D. D. SERVICOS LTDA', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $clienteId, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_tjsp_falencias' => ['status' => 'Em andamento']],
    ]);

    // Exatamente o que a vendida grava na etapa 1: slug e correlação da REVENDA.
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '63112970000107', 'tipo' => 'certidao_tjsp_falencias',
        'slug_obter' => 'tribunal/tjsp/obter-certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '100278979', 'pedido_data' => '2026-09-10', 'email_envio' => 'certidoes-c5c554c7@oficialdata.com.br'],
        'tentativas' => 0, 'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);

    return [$user, $pedido, $resultado];
}

function sajFakeDownload(string $resposta, array $cabecalhos = []): void
{
    Http::fake([
        'esaj.tjsp.jus.br/sco/abrirDownload.do' => Http::response(file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjsp_download_form.html')), 200),
        'esaj.tjsp.jus.br/sco/realizarDownload.do' => Http::response($resposta, 200, $cabecalhos),
        '*' => Http::response(['code' => 600, 'code_message' => 'não devia ter sido chamado', 'errors' => [], 'data' => []], 200),
    ]);
}

$alvoPj = ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'cnpj' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'];

/** O par por CHAVE é o que casa "o que foi vendido" com "o que rodou" — presenter, retry, pendência. */
it('cada vendida da família SAJ tem o seu caminho direto registrado', function () {
    $registry = app(FonteRegistry::class);
    $pares = [
        'certidao_tjsp_falencias' => TjspFalenciasDiretaFonte::class,
        'certidao_tjsp_inventarios' => TjspInventariosDiretaFonte::class,
        'certidao_tjsp_civel' => TjspCivelDistribuicaoDiretaFonte::class,
        'certidao_tjsp_criminal' => TjspCriminalDiretaFonte::class,
        'certidao_tjsp_execucao_penal' => TjspExecucaoPenalDiretaFonte::class,
    ];

    foreach ($pares as $vendida => $classe) {
        expect($registry->get(CaminhoDiretoResolver::CAMINHOS_DIRETOS[$vendida] ?? ''))->toBeInstanceOf($classe);
    }
});

it('protocola pela vendida enquanto o protocolo direto está desligado, mesmo com a conferência liberada', function () use ($alvoPj) {
    $vendida = app(FonteRegistry::class)->get('certidao_tjsp_falencias');

    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvoPj)->chave())->toBe('certidao_tjsp_falencias');
});

it('protocolo direto ligado, gate de PF fechado: PJ sai pelo SAJ nosso e PF continua na vendida', function () use ($alvoPj) {
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', true);
    $vendida = app(FonteRegistry::class)->get('certidao_tjsp_falencias');
    $resolver = app(CaminhoDiretoResolver::class);
    $alvoPf = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735', 'nome' => 'FULANO DE TAL', 'rg' => '1234567', 'genero' => 'M'];

    expect($resolver->efetiva($vendida, $alvoPj))->toBeInstanceOf(TjspFalenciasDiretaFonte::class)
        ->and($resolver->efetiva($vendida, $alvoPf)->chave())->toBe('certidao_tjsp_falencias');
});

it('confere pelo SAJ o pedido que a REVENDA protocolou: PDF arquivado, veredito no card da vendida, sem chamar a revenda', function () {
    Storage::fake('local');
    $pdf = file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjsp_certidao_falencias_pj.pdf'));
    [$user, $pedido, $resultado] = sajPedidoDaRevenda();
    sajFakeDownload($pdf, ['Content-Type' => 'application/pdf;charset=UTF-8']);

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and($pedido->status_certidao)->toBe('Negativa')
        ->and($pedido->certidao_codigo)->toBe('4593223')
        ->and(Storage::disk('local')->get($pedido->arquivo_path))->toBe($pdf);

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'infosimples'));

    // O produto é a vendida: o card e o registro canônico ficam na chave dela, e o PDF em base64
    // não vai para o jsonb do resultado.
    $card = $resultado->fresh()->resultado_dados['certidao_tjsp_falencias'];
    expect($card['status'])->toBe('Negativa')
        ->and($card)->not->toHaveKey('comprovante_bytes_base64')
        ->and(\DB::table('certidoes')->where('user_id', $user->id)->where('tipo', 'certidao_tjsp_falencias')->value('status'))
        ->toBe('Negativa');
});

it('com a direta fora da liberação a conferência volta à revenda — a saída de emergência é config', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_falencias']);
    [, $pedido] = sajPedidoDaRevenda();
    Http::fake(fn (Request $r) => str_contains($r->url(), 'tribunal/tjsp/obter-certidao')
        ? Http::response(['code' => 200, 'code_message' => 'ok', 'errors' => [], 'data' => [[]]], 200)
        : Http::response('', 404));

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'tribunal/tjsp/obter-certidao'));
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'esaj.tjsp.jus.br'));
});

it('recado do tribunal na conferência direta vira nova conferência, no ritmo da direta', function () {
    [, $pedido] = sajPedidoDaRevenda();
    sajFakeDownload(file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjsp_download_nao_encontrado.html')));

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    $pedido->refresh();
    expect($pedido->estado)->toBe(CertidaoPedido::PROCESSANDO)
        ->and($pedido->tentativas)->toBe(1)
        ->and((int) round(now()->diffInMinutes($pedido->proxima_verificacao_em)))->toBe(5); // degrau curto: conferir no SAJ é grátis (2026-09-30)
});

it('conferência direta de pessoa FÍSICA vai com tpPessoa F e o CPF — o tipo sai do documento do pedido', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_execucao_penal', 'certidao_tjsp_execucao_penal_direta']);
    $user = User::factory()->create();
    $clienteId = \DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '11144477735', 'nome' => 'FULANO DE TAL',
        'razao_social' => 'FULANO DE TAL', 'created_at' => now(), 'updated_at' => now(),
    ]);
    // O pedido não guarda `tipo_pessoa`: o motor remonta o alvo e o documento decide.
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '11144477735', 'tipo' => 'certidao_tjsp_execucao_penal',
        'slug_obter' => 'tribunal/tjsp/obter-certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['numero_pedido' => '99947819', 'pedido_data' => '2026-08-30'],
        'tentativas' => 0, 'solicitado_em' => now(),
    ]);
    sajFakeDownload(file_get_contents(base_path('tests/Fixtures/SajCertidoes/tjsp_download_nao_encontrado.html')));

    app(CertidaoPedidoService::class)->verificar($pedido->fresh());

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/realizarDownload.do')
        && str_contains($r->body(), 'entity.tpPessoa=F')
        && str_contains($r->body(), 'entity.nuCpfFormatado=111.444.777-35')
        && ! str_contains($r->body(), 'nuCnpjFormatado'));
});

/**
 * PF pelo caminho direto (pendência #21, item 1 do handoff): o gate é a chave da DIRETA em
 * `advocacia.fontes_pf_liberadas`, o mesmo de toda fonte cujo ramo PF existe e nunca foi exercido.
 * Com ele desligado, o CPF sai pela revenda — que é o estado de produção enquanto não houver smoke.
 */
it('PF só troca de caminho quando a chave da direta está em fontes_pf_liberadas', function () {
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', true);
    $vendida = app(FonteRegistry::class)->get('certidao_tjsp_falencias');
    $resolver = app(CaminhoDiretoResolver::class);
    $alvoPf = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735',
        'nome' => 'FULANO DE TAL', 'rg' => '1234567', 'genero' => 'M'];

    expect($resolver->efetiva($vendida, $alvoPf)->chave())->toBe('certidao_tjsp_falencias');

    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjsp_falencias_direta']);

    expect($resolver->efetiva($vendida, $alvoPf))->toBeInstanceOf(TjspFalenciasDiretaFonte::class);

    // Desligar o protocolo direto devolve o CPF à revenda sem deploy — a saída de emergência.
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);
    expect($resolver->efetiva($vendida, $alvoPf)->chave())->toBe('certidao_tjsp_falencias');
});

/**
 * 🔴 A conferência NUNCA dependeu do gate de PF: ler um pedido que já existe é idempotente e só
 * precisa de número, data e documento. O pedido de PF que a revenda protocolou continua sendo
 * baixado pelo SAJ nosso, com o gate de PF desligado.
 */
it('a conferência de um pedido de PF não passa pelo gate de PF', function () {
    config()->set('advocacia.fontes_pf_liberadas', []);
    $vendida = app(FonteRegistry::class)->get('certidao_tjsp_falencias');

    expect(app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($vendida))
        ->toBeInstanceOf(TjspFalenciasDiretaFonte::class);
});
