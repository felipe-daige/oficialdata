<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
});

function telaDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

it('o card traz Beta, Sob consulta e o CTA Solicitar orçamento para a tela própria', function () {
    $u = telaDono();
    $card = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $u->id))->pluck('fontes')->flatten(1)->keyBy('chave')['registradores_cadeia_dominial'];
    expect($card['beta'])->toBeTrue()->and($card['preco_sob_consulta'])->toBeTrue()
        ->and($card['orcamento_disponivel'])->toBeTrue()->and($card['selecionavel'])->toBeFalse()
        ->and($card['orcamento_url'])->toBe(route('app.consulta.cadeia-dominial'))
        ->and(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->not->toContain('registradores_cadeia_dominial');

    $this->actingAs($u)->get(route('app.consulta.nova'))->assertOk()
        ->assertSee('fonte-opt-beta', false)->assertSee(route('app.consulta.cadeia-dominial'), false)->assertSee('Solicitar orçamento');
});

it('portão fechado: o card não oferece orçamento e a tela some', function () {
    config(['consultas.registradores.cadeia_dominial.habilitado' => false]);
    $u = telaDono();
    $card = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $u->id))->pluck('fontes')->flatten(1)->keyBy('chave')['registradores_cadeia_dominial'] ?? null;
    expect($card)->toBeNull()
        ->and(app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('certidao-cadeia-dominial')->estado())->toBe('em-construcao');
    $this->actingAs($u)->get(route('app.consulta.cadeia-dominial'))->assertNotFound();
});

it('a tela mostra valor, taxa, total e prazo; aprovar debita uma vez', function () {
    $u = telaDono();
    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.solicitar'), [
        'imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000', 'imovel_finalidade' => 2,
    ])->assertRedirect(route('app.consulta.cadeia-dominial'));
    $p = CertidaoPedido::where('tipo', 'registradores_cadeia_dominial')->firstOrFail();
    $s = app(OrcamentoCadeiaDominial::class);
    $s->registrarProtocolo($p, 'P26110644881D');
    $s->registrarOrcamento($p, 153.96, now());
    $o = $p->fresh()->correlacao['orcamento'];

    // Só o fragmento da tela (AJAX): o layout tem texto de outras telas.
    $this->actingAs($u)->get(route('app.consulta.cadeia-dominial'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee(\App\Support\Dinheiro::brl(153.96))->assertSee(\App\Support\Dinheiro::brl((float) $o['total']))
        ->assertSee('Taxa de serviço')->assertSee('Aprove até')->assertSee('5 dias úteis')->assertDontSee('—');

    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $o['versao']])->assertSessionHasErrors('aceite');
    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $o['versao'], 'aceite' => '1'])->assertRedirect();
    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $o['versao'], 'aceite' => '1'])->assertRedirect();
    expect(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(1);
});

it('pedido de outra conta responde 404 e não debita', function () {
    $u = telaDono();
    $p = app(OrcamentoCadeiaDominial::class)->solicitar($u, ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000']);
    app(OrcamentoCadeiaDominial::class)->registrarProtocolo($p, 'P26110644881D');
    app(OrcamentoCadeiaDominial::class)->registrarOrcamento($p, 153.96, now());
    $outro = telaDono();
    $this->actingAs($outro)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $p->fresh()->correlacao['orcamento']['versao'], 'aceite' => '1'])->assertNotFound();
    expect(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0);
});

it('o modal Consultar matrícula oferece a cadeia só com o portão ligado', function () {
    $html = view('autenticado.consulta.partials._modal-especifica')->render();
    expect($html)->toContain('value="registradores_cadeia_dominial"')
        ->and($html)->toContain('data-url-cadeia="'.route('app.consulta.cadeia-dominial.solicitar').'"')
        ->and($html)->toContain('id="ce-cadeia-finalidade"');

    config(['consultas.registradores.cadeia_dominial.habilitado' => false]);
    $fechado = view('autenticado.consulta.partials._modal-especifica')->render();
    expect($fechado)->not->toContain('registradores_cadeia_dominial')->and($fechado)->not->toContain('data-url-cadeia')
        ->and($fechado)->toContain('value="registradores_certidao"');
});

it('o pedido pelo modal (JSON) cria um pedido só, sem cobrar, e leva à tela de aprovação', function () {
    $u = telaDono();
    $corpo = ['imovel_uf' => 'SP', 'imovel_municipio' => 'TAQUARITINGA', 'imovel_cartorio' => '1', 'imovel_matricula' => '1.000', 'imovel_finalidade' => '2'];

    $this->actingAs($u)->postJson(route('app.consulta.cadeia-dominial.solicitar'), $corpo)->assertOk()
        ->assertExactJson(['success' => true, 'redirect_url' => route('app.consulta.cadeia-dominial')])
        ->assertSessionHas('status');
    $this->actingAs($u)->postJson(route('app.consulta.cadeia-dominial.solicitar'), $corpo)->assertOk();

    $pedidos = CertidaoPedido::where('tipo', 'registradores_cadeia_dominial')->get();
    expect($pedidos)->toHaveCount(1)
        ->and($pedidos[0]->alvo_contexto['imovel'])->toMatchArray(['uf' => 'SP', 'municipio' => 'TAQUARITINGA', 'cartorio' => 1, 'matricula' => '1000'])
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', '!=', 'purchase')->count())->toBe(0);
});

it('sem depósito o modal recebe 422 com o motivo, e nada é pedido', function () {
    config(['advocacia.fontes_exigem_deposito' => ['registradores_cadeia_dominial']]);
    $u = User::factory()->create(['credits' => 100, 'cnpj' => '19131243000197', 'cpf' => null]); // saldo sem nunca ter depositado
    $this->actingAs($u)->postJson(route('app.consulta.cadeia-dominial.solicitar'), [
        'imovel_uf' => 'SP', 'imovel_municipio' => 'TAQUARITINGA', 'imovel_cartorio' => '1', 'imovel_matricula' => '1000', 'imovel_finalidade' => '2',
    ])->assertStatus(422)->assertJsonPath('errors.pedido.0', \App\Support\Consultas\ExigeDeposito::MOTIVO);
    expect(CertidaoPedido::where('tipo', 'registradores_cadeia_dominial')->count())->toBe(0);
});

/**
 * A tela própria manda o cliente para "Ver acompanhamento e documento", que é o detalhe do LOTE. O
 * detalhe percorre só `ResultadoDetalhePresenter::ORDEM`: sem a chave lá, o pedido pago chegava ao
 * fim e o documento não aparecia em lugar nenhum da tela (achado em 30/11/2026, antes do 1º pedido
 * concluído conhecido).
 */
it('o detalhe do lote mostra a certidão entregue, e o pedido enquanto o cartório emite', function (string $status, string $esperado) {
    $u = telaDono();
    $participante = \App\Models\Participante::create(['cliente_id' => donoTeste($u->id), 'user_id' => $u->id,
        'documento' => '19131243000197', 'razao_social' => 'IMOVEL TESTE LTDA', 'uf' => 'SP']);
    $lote = \App\Models\ConsultaLote::create(['user_id' => $u->id, 'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-cadeia',
        'fontes_selecionadas' => ['registradores_cadeia_dominial']]);
    $resultado = \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(), 'resultado_dados' => [
            'consultas_realizadas' => ['registradores_cadeia_dominial'],
            'registradores_cadeia_dominial' => ['status_consulta' => $status,
                'identificadores' => ['numero_pedido' => 'P26110644881D', 'matricula' => '1000'],
                'comprovante' => $status === 'SUCESSO' ? 'https://exemplo.test/cadeia.pdf' : null],
        ]]);

    $bloco = collect(app(\App\Services\Consultas\ResultadoDetalhePresenter::class)
        ->blocos($resultado, ['registradores_cadeia_dominial']))->firstWhere('chave', 'registradores_cadeia_dominial');

    expect($bloco)->not->toBeNull()
        ->and(json_encode($bloco, JSON_UNESCAPED_UNICODE))->toContain($esperado)
        // Conteúdo de cartório não é veredito de regularidade: nem verde nem vermelho.
        ->and(json_encode($bloco, JSON_UNESCAPED_UNICODE))->not->toContain('Irregular');
    if ($status === 'SUCESSO') {
        expect($bloco['comprovante_rotulo'])->toBe('Ver certidão (PDF)');
    }

    // A página que o cliente abre: protocolo nos dois estados, e o botão do PDF quando entregue.
    $pagina = $this->actingAs($u)->get(route('app.consulta.lote.show', $lote->id))->assertOk()
        ->assertSee('Protocolo do pedido')->assertSee('P26110644881D');
    $status === 'SUCESSO' ? $pagina->assertSee('Ver certidão (PDF)') : $pagina->assertSee('aguardando emissão');
})->with([['SUCESSO', 'Consulta concluída'], ['EM_EMISSAO', 'Aguardando emissão pelo cartório']]);

/** Lote de cadeia já entregue; `$extra` completa o bloco (arquivo arquivado ou link da origem). */
function cadeiaEntregue(array $extra): array
{
    $u = telaDono();
    $participante = \App\Models\Participante::create(['cliente_id' => donoTeste($u->id), 'user_id' => $u->id,
        'documento' => '19131243000197', 'razao_social' => 'IMOVEL TESTE LTDA', 'uf' => 'SP']);
    $lote = \App\Models\ConsultaLote::create(['user_id' => $u->id, 'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-cadeia-pdf',
        'fontes_selecionadas' => ['registradores_cadeia_dominial']]);
    $resultado = \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['registradores_cadeia_dominial' => ['status_consulta' => 'SUCESSO'] + $extra]]);

    return [$u, $resultado];
}

it('o PDF da cadeia sai sempre pela cópia sem o requerente', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    [$u, $resultado] = cadeiaEntregue([]);
    $path = "comprovantes/{$u->id}/cadeia.pdf";
    \Illuminate\Support\Facades\Storage::disk('local')->put($path, '%PDF-1.4 original com requerente');
    $dados = $resultado->resultado_dados;
    $dados['registradores_cadeia_dominial']['comprovante_arquivo'] = $path;
    $resultado->update(['resultado_dados' => $dados]);
    $copia = tempnam(sys_get_temp_dir(), 'cadeia-copia-');
    file_put_contents($copia, '%PDF-1.4 copia');
    // O serviço é falso (o runner do CI não tem PyMuPDF): o que se prova é que a entrega passa por ele.
    $this->mock(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)
        ->shouldReceive('resposta')->once()->andReturn(response()->file($copia));

    $r = $this->actingAs($u)->get(route('app.consulta.comprovante', [$resultado, 'registradores_cadeia_dominial']))->assertOk();

    expect(file_get_contents($r->baseResponse->getFile()->getPathname()))->toBe('%PDF-1.4 copia');
    unlink($copia);
});

it('sem arquivo nosso, a cadeia nunca redireciona para o PDF da origem, que traz o requerente', function () {
    [$u, $resultado] = cadeiaEntregue(['comprovante' => 'https://origem.example/cadeia.pdf']);

    $this->actingAs($u)->get(route('app.consulta.comprovante', [$resultado, 'registradores_cadeia_dominial']))
        ->assertStatus(422);
});
