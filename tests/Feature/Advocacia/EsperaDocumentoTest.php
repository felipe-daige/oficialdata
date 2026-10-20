<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FonteEsperaCurta;
use App\Services\Consultas\EsperaDocumentoPresenter;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ThrottleProvider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('consultas.registradores.direta.protocolo.certidao', false);
    config()->set('consultas.registradores.expediente', [
        'timezone' => 'America/Sao_Paulo', 'inicio' => '09:00', 'fim' => '16:00',
        'dias' => [1, 2, 3, 4, 5], 'feriados' => [],
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-10-18 08:00', 'America/Sao_Paulo'));
});

function pedidoEspera(string $tipo = 'registradores_certidao', array $overrides = []): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'fontes_selecionadas' => [$tipo], 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $pedido = CertidaoPedido::create(array_replace([
        'user_id' => $user->id, 'consulta_lote_id' => $lote->id, 'tipo' => $tipo, 'estado' => 'processando',
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197', 'entrega' => 'protocolo',
        'correlacao' => ['numero_pedido' => 'P26100527194D'], 'alvo_contexto' => ['matricula' => '28651', 'municipio' => 'Lages', 'uf' => 'SC', 'prazo_minutos' => 240],
        'solicitado_em' => CarbonImmutable::parse('2026-10-18 02:48:03', 'America/Sao_Paulo')->utc(),
        'proxima_verificacao_em' => now()->subMinute(), 'tentativas' => 0,
    ], $overrides));

    return [$user, $lote, $pedido];
}

it('mantém a espera após concluir o lote e conta o pedido de domingo na segunda', function () {
    [$user, $lote] = pedidoEspera();
    $snapshot = app(EsperaDocumentoPresenter::class)->snapshot($lote);
    expect($snapshot['total'])->toBe(1)
        ->and($snapshot['itens'][0]['prazo'])->toContain('4 horas úteis')
        ->and($snapshot['itens'][0]['previsao'])->toBe('19/10/2026 às 13h00')
        ->and($snapshot['itens'][0]['abertura'])->toBe('19/10/2026 às 09h00');
    actingAs($user)->getJson('/app/consulta/lote/'.$lote->id.'/status?espera_documentos=1')
        ->assertOk()->assertJsonPath('espera_documentos.total', 1)->assertSee('Seu documento', false);
    Http::assertNothingSent();
});

it('respeita o prazo congelado e não contamina o prazo do pedido seguinte', function () {
    [, $lote, $p] = pedidoEspera(overrides: ['alvo_contexto' => ['prazo_minutos' => 2100]]);
    $presenter = app(EsperaDocumentoPresenter::class);
    expect($presenter->snapshot($lote)['itens'][0]['prazo'])->toContain('5 dias úteis');
    $p->update(['alvo_contexto' => ['prazo_minutos' => 240]]);
    expect($presenter->snapshot($lote)['itens'][0]['prazo'])->toContain('4 horas úteis');
});

it('pula feriado local sem contar a noite nem o fim de semana', function () {
    config()->set('consultas.registradores.expediente.feriados', ['2026-10-19']);
    [, $lote] = pedidoEspera();
    $item = app(EsperaDocumentoPresenter::class)->snapshot($lote)['itens'][0];
    expect($item['previsao'])->toBe('20/10/2026 às 13h00')->and($item['abertura'])->toBe('20/10/2026 às 09h00');
});

it('não transforma o timeout do e-mail ou a próxima conferência em promessa de emissão', function () {
    [, $lote] = pedidoEspera('certidao_florestal_mg', ['entrega' => 'email', 'alvo_contexto' => null, 'proxima_verificacao_em' => now()->addDays(30)]);
    $item = app(EsperaDocumentoPresenter::class)->snapshot($lote)['itens'][0];
    expect($item['prazo'])->toBe('Prazo de emissão não informado pela origem')
        ->and($item['previsao'])->toBeNull()->and($item['proxima'])->toBeNull()->and($item['email'])->toBeTrue();
    [, $lote] = pedidoEspera('certidao_tjms_direta', ['alvo_contexto' => null]);
    $item = app(EsperaDocumentoPresenter::class)->snapshot($lote)['itens'][0];
    expect($item['previsao'])->toBeNull()->and($item['proxima'])->not->toBeNull();
});

it('atende todas as fontes registradas com contratos assíncronos sem chamadas externas', function () {
    $count = 0;
    foreach (app(FonteRegistry::class)->todas() as $chave => $fonte) {
        if (! $fonte instanceof FonteDuasEtapas && ! $fonte instanceof FonteEntregaEmail && ! $fonte instanceof FonteEsperaCurta) {
            continue;
        }
        if ($fonte instanceof FonteEsperaCurta) {
            [$user, $lote, $p] = pedidoEspera($chave);
            $p->delete();
            ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '19131243000197', 'status' => 'sucesso', 'resultado_dados' => [$chave => ['status_consulta' => 'EM_EMISSAO']]]);
        } else {
            [, $lote] = pedidoEspera($chave, ['entrega' => $fonte instanceof FonteEntregaEmail ? 'email' : 'protocolo']);
        }
        expect(app(EsperaDocumentoPresenter::class)->snapshot($lote)['total'])->toBe(1, $chave);
        $count++;
    }
    expect($count)->toBeGreaterThanOrEqual(61);
    Http::assertNothingSent();
});

it('não duplica fonte própria e comercial nem perpetua EM_EMISSAO depois da entrega', function () {
    [, $lote, $pedido] = pedidoEspera();
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $pedido->alvo_documento, 'status' => 'sucesso', 'resultado_dados' => ['registradores_certidao_direta' => ['status_consulta' => 'EM_EMISSAO']]]);
    expect(app(EsperaDocumentoPresenter::class)->snapshot($lote)['total'])->toBe(1);
    $pedido->update(['estado' => 'baixada']);
    expect(app(EsperaDocumentoPresenter::class)->snapshot($lote)['total'])->toBe(0);
});

it('preserva um painel por alvo e distingue PDF recebido de entrega concluída', function () {
    [$user, $lote, $pedido] = pedidoEspera('certidao_tjms');
    $outro = $pedido->replicate();
    $outro->alvo_documento = '00000000000191';
    $outro->estado = CertidaoPedido::DISPONIVEL;
    $outro->save();
    $snapshot = app(EsperaDocumentoPresenter::class)->snapshot($lote);
    expect($snapshot['total'])->toBe(2)->and($snapshot['itens'][0]['finalizando'])->toBeTrue();
});

it('expõe atraso sem reiniciar prazo e oculta dados privados da correlação', function () {
    [, $lote, $p] = pedidoEspera(overrides: ['solicitado_em' => now()->subDays(10), 'correlacao' => ['numero_pedido' => '<script>alert(1)</script>', 'senha' => 'segredo-teste']]);
    $snapshot = app(EsperaDocumentoPresenter::class)->snapshot($lote);
    expect($snapshot['itens'][0]['atrasado'])->toBeTrue();
    $html = view('autenticado.consulta.partials._espera-documentos', ['esperaDocumentos' => $snapshot])->render();
    expect($html)->toContain('Prazo da origem ultrapassado')->not->toContain('<script>alert(1)</script>')->not->toContain('segredo-teste')->not->toContain('role="progressbar"');
});

it('recusa ler pedidos e polling de outra conta', function () {
    [, $lote, $p] = pedidoEspera();
    actingAs(User::factory()->create())->getJson('/app/consulta/lote/'.$lote->id.'/status?espera_documentos=1')->assertNotFound();
    $p->update(['user_id' => User::factory()->create()->id]);
    expect(app(EsperaDocumentoPresenter::class)->snapshot($lote)['total'])->toBe(0);
});

it('reagenda job atrasado fora do expediente sem pagar nem consumir tentativas', function (string $agora, string $abertura) {
    $this->travelTo(CarbonImmutable::parse($agora, 'America/Sao_Paulo'));
    [, , $pedido] = pedidoEspera();
    $this->mock(ThrottleProvider::class)->shouldNotReceive('aguardar');
    app(CertidaoPedidoService::class)->verificar($pedido);
    $pedido->refresh();
    expect($pedido->tentativas)->toBe(0)->and($pedido->tentativas_tecnicas)->toBe(0)
        ->and($pedido->proxima_verificacao_em->setTimezone('America/Sao_Paulo')->format('d/m H:i'))->toBe($abertura);
    Http::assertNothingSent();
})->with([
    'domingo' => ['2026-10-18 08:00', '19/10 09:00'],
    'antes de abrir' => ['2026-10-19 07:00', '19/10 09:00'],
    'após fechar' => ['2026-10-19 16:00', '20/10 09:00'],
    'feriado seguido de fim de semana' => ['2026-11-20 10:00', '23/11 09:00'],
]);

it('usa faixa compacta só quando a espera divide a tela com outro resultado', function () {
    [, $lote, $pedido] = pedidoEspera();
    $presenter = app(EsperaDocumentoPresenter::class);
    expect($presenter->snapshot($lote)['compacta'])->toBeFalse();

    // Caminho próprio e chave comercial são a MESMA célula: continua sendo só o documento.
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $pedido->alvo_documento, 'status' => 'sucesso', 'resultado_dados' => ['_fontes_meta' => ['registradores_certidao_direta' => [], 'registradores_certidao' => []]]]);
    expect($presenter->snapshot($lote)['compacta'])->toBeFalse();

    $resultado->update(['resultado_dados' => ['_fontes_meta' => ['registradores_certidao_direta' => [], 'cadastro' => []]]]);
    expect($presenter->snapshot($lote)['compacta'])->toBeTrue();

    $resultado->update(['resultado_dados' => []]);
    $outroAlvo = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '00000000000191', 'status' => 'sucesso', 'resultado_dados' => []]);
    expect($presenter->snapshot($lote)['compacta'])->toBeTrue();

    $outroAlvo->delete();
    $outro = $pedido->replicate();
    $outro->alvo_documento = '00000000000191';
    $outro->save();
    $snapshot = $presenter->snapshot($lote);
    expect($snapshot['total'])->toBe(2)->and($snapshot['compacta'])->toBeTrue();
    $html = view('autenticado.consulta.partials._espera-documentos', ['esperaDocumentos' => $snapshot])->render();
    expect($html)->toContain('2 documentos em emissão')->toContain('19/10/2026 às 13h00')
        ->toContain('P26100527194D')->not->toContain('class="espera-foco"');
});
