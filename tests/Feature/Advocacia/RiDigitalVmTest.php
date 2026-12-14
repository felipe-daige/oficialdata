<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\RpaRiDigitalVmProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000']);
    Storage::fake('local');
    Process::fake(['*' => Process::result(output: 'SOLICITADO POR: empresa DATA: 08/10/2026')]);
    $this->arquivo = 'rpa/ridigital/vm/VM031239928/31239928.pdf';
    $this->pdf = "%PDF-1.7\nfixture";
    Storage::disk('local')->put($this->arquivo, $this->pdf);
    $this->documento = ['estado' => 'SUCESSO', 'protocolo' => 'VM031239928', 'anexo_id' => '31239928', 'arquivo' => $this->arquivo, 'sha256' => hash('sha256', $this->pdf), 'prova' => ['achado' => true]];
});

function fakeVmRi(array $documento, string $estado = 'SUCESSO'): void
{
    Http::preventStrayRequests();
    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::response(['estado' => $estado, 'pedidos' => [['numero_pedido' => 'VM031239928', 'itens' => [['anexo_id' => '31239928']]]]]), 'rpa-onr:3000/onr/vm/documento' => Http::response($documento)]);
}

it('confere bytes, hash e carimbo independentemente da prova do robô', function () {
    fakeVmRi($this->documento);
    $r = app(RpaRiDigitalVmProvider::class)->consultar('ri/vm/conferir', ['protocolo' => 'VM031239928']);
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->raw['data'][0]['arquivo'])->toBe($this->arquivo);
    Http::assertSentCount(2);
});

it('não entrega bytes divergentes nem caminho fora do pedido', function (string $campo, string $valor) {
    fakeVmRi(array_replace($this->documento, [$campo => $valor]));
    expect(app(RpaRiDigitalVmProvider::class)->consultar('ri/vm/conferir', ['protocolo' => 'VM031239928'])->status)->toBe('retry');
})->with([['sha256', str_repeat('a', 64)], ['arquivo', '../segredo.pdf'], ['protocolo', 'VM031067994']]);

it('print, ausência e sessão transitória nunca autorizam outro pedido', function () {
    fakeVmRi($this->documento);
    Process::fake(['*' => Process::result(output: 'VISUALIZAR PEDIDOS')]);
    expect(app(RpaRiDigitalVmProvider::class)->consultar('ri/vm/conferir', ['protocolo' => 'VM031239928'])->status)->toBe('nao_encontrado');

    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/pedido'));
});

it('direta confere sem protocolar e mantém o produto vendido', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['registradores_matricula_direta']]);
    $registry = app(FonteRegistry::class);
    $direta = $registry->get('registradores_matricula_direta');
    expect($direta)->not->toBeNull()->and($direta->protocoloPronto())->toBeFalse()
        ->and($direta->etapa2AindaProcessando(['errors' => ['RI_EM_ABERTO']]))->toBeTrue();
    expect(app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($registry->get('registradores_matricula')))->toBe($direta);
});

it('sessão caída é retry técnico, sem pedido nem fallback', function () {
    fakeVmRi($this->documento, 'FALHA');
    expect(app(RpaRiDigitalVmProvider::class)->consultar('ri/vm/conferir', ['protocolo' => 'VM031239928'])->status)->toBe('retry');
    Http::assertSentCount(1);
});

it('cutover seleciona própria mesmo sem configuração ou alvo aplicável, sem fallback pago', function () {
    Http::preventStrayRequests();
    config(['consultas.registradores.direta.protocolo.matricula' => true,
        'rpa.token' => '', 'rpa.onr.base_url' => '', 'advocacia.fontes_publicas_liberadas' => []]);
    $registry = app(FonteRegistry::class);
    $vendida = $registry->get('registradores_matricula');
    $direta = $registry->get('registradores_matricula_direta');
    $resolver = app(CaminhoDiretoResolver::class);
    expect($direta->pronta())->toBeFalse()
        ->and($resolver->efetiva($vendida, []))->toBe($direta)
        ->and($resolver->conferenteDaEtapa2($vendida))->toBe($direta);
    Http::assertNothingSent();
});

/**
 * Lote 975 (2026-10-16): depois de um clique ambíguo, "não está na lista" virou "nada foi protocolado,
 * pode pedir de novo" — e o pedido existia (VM031346102). A lista só RECUPERA; ausência nela não prova
 * que o ato não aconteceu (a origem pode demorar a listar), então a reconciliação fica inconclusiva.
 */
it('pedido ambíguo ausente da lista é inconclusivo; presente é recuperado', function () {
    Http::preventStrayRequests();
    $hoje = now()->setTimezone('America/Sao_Paulo')->format('d/m/Y');
    $alvo = ['imovel_uf' => 'MG', 'imovel_municipio' => 'Aiuruoca', 'imovel_cartorio' => '1', 'imovel_matricula' => '2791'];
    $direta = app(FonteRegistry::class)->get('registradores_matricula_direta');

    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::sequence()
        ->push(['estado' => 'SUCESSO', 'pedidos' => [
            ['numero_pedido' => 'VM031342434', 'protocolo' => 'VM031342434', 'data' => $hoje, 'matricula' => '40457', 'cartorio' => '01º - BARRA DO GARÇAS - MT'],
        ]])
        ->push(['estado' => 'SUCESSO', 'pedidos' => [
            ['numero_pedido' => 'VM031346121', 'protocolo' => 'VM031346121', 'data' => $hoje, 'matricula' => '2791', 'cartorio' => '01º - AIURUOCA - MG'],
        ]])]);
    expect($direta->reconciliarPedido($alvo))->toBe(['respondeu' => false, 'correlacao' => []]);
    expect($direta->reconciliarPedido($alvo))->toBe(['respondeu' => true, 'correlacao' => ['numero_pedido' => 'VM031346121']]);
});

it('prazo de 24 h do ONR vencido sem cópia guardada é falha definitiva, nunca outro pedido', function () {
    fakeVmRi(['estado' => 'EXPIRADO', 'protocolo' => 'VM031239928', 'anexo_id' => '31239928',
        'motivo' => 'Esse pedido não pode mais ser visualizado. O prazo para visualização expirou em 03/12/2026']);
    $r = app(RpaRiDigitalVmProvider::class)->consultar('ri/vm/conferir', ['protocolo' => 'VM031239928']);
    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('24 horas')->and($r->billable)->toBeFalse();
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/pedido'));
});
