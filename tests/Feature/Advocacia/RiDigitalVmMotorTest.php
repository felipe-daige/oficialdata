<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('motor mantém pedido da revenda em emissão na ausência ou sessão caída sem estorno nem pedido novo', function (array $resposta, int $tentativas, int $tecnicas) {
    Http::preventStrayRequests();
    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::response($resposta)]);
    Notification::fake();
    Queue::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000', 'advocacia.fontes_publicas_liberadas' => ['registradores_matricula_direta']]);
    [$lote, $participante, $user] = montarLoteParticipante();
    $pedido = CertidaoPedido::create(['user_id' => $user, 'participante_id' => $participante, 'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197', 'tipo' => 'registradores_matricula', 'slug_obter' => 'registradores/matric/download', 'estado' => 'solicitada', 'correlacao' => ['numero_pedido' => 'VM031239928'], 'tentativas' => 0, 'consulta_lote_id' => $lote, 'solicitado_em' => now(), 'proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido);
    expect($pedido->refresh()->estado)->not->toBe('falhou')->and($pedido->tentativas)->toBe($tentativas)->and($pedido->tentativas_tecnicas)->toBe($tecnicas)->and($pedido->arquivo_path)->toBeNull();
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples') || str_contains($r->url(), '/pedido'));
})->with([[['estado' => 'VAZIO', 'pedidos' => []], 1, 0], [['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 0, 1]]);

it('entrega pelo motor na chave vendida e arquiva o PDF do pedido já pago', function (bool $propria, bool $mesmoProtocolo) {
    Http::preventStrayRequests();
    Storage::fake('local');
    Notification::fake();
    Queue::fake();
    Process::fake(['*' => Process::result(output: 'SOLICITADO POR: empresa DATA: 08/10/2026')]);
    $pdf = "%PDF-1.7\nfixture";
    $arquivo = 'rpa/ridigital/vm/VM031239928/31239928.pdf';
    Storage::disk('local')->put($arquivo, $pdf);
    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::response(['estado' => 'SUCESSO', 'pedidos' => [['numero_pedido' => 'VM031239928', 'itens' => [['anexo_id' => '31239928']]]]]), 'rpa-onr:3000/onr/vm/documento' => Http::response(['estado' => 'SUCESSO', 'protocolo' => 'VM031239928', 'anexo_id' => '31239928', 'arquivo' => $arquivo, 'sha256' => hash('sha256', $pdf)])]);
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000', 'advocacia.fontes_publicas_liberadas' => ['registradores_matricula_direta']]);
    [$lote, $participante, $user] = montarLoteParticipante();
    $chaveInicial = $propria ? 'registradores_matricula_direta' : 'registradores_matricula';
    ConsultaResultado::create(['consulta_lote_id' => $lote, 'participante_id' => $participante, 'status' => 'sucesso', 'resultado_dados' => [$chaveInicial => ['status_consulta' => 'EM_EMISSAO', 'identificadores' => ['numero_pedido' => $mesmoProtocolo ? 'VM031239928' : 'VM000000001']]]]);
    $pedido = CertidaoPedido::create(['user_id' => $user, 'participante_id' => $participante, 'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197', 'tipo' => 'registradores_matricula', 'slug_obter' => 'registradores/matric/download', 'estado' => 'solicitada', 'correlacao' => ['numero_pedido' => 'VM031239928'], 'tentativas' => 0, 'consulta_lote_id' => $lote, 'solicitado_em' => now(), 'proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido);
    expect($pedido->refresh()->estado)->toBe('baixada')->and(Storage::disk('local')->get($pedido->arquivo_path))->toBe($pdf);
    $resultado = ConsultaResultado::where('consulta_lote_id', $lote)->first();
    expect($resultado->resultado_dados['registradores_matricula']['status_consulta'])->toBe('SUCESSO')
        ->and($resultado->resultado_dados[$chaveInicial]['status_consulta'])->toBe($mesmoProtocolo ? 'SUCESSO' : 'EM_EMISSAO')
        ->and($resultado->temDocumentoEmEmissao())->toBe(! $mesmoProtocolo);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples') || str_contains($r->url(), '/pedido'));
})->with(['revenda' => [false, true], 'própria' => [true, true], 'outro protocolo preservado' => [true, false]]);

it('intenção própria preserva conferente mesmo quando o gate público muda', function () {
    Http::preventStrayRequests();
    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::response(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'])]);
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000', 'advocacia.fontes_publicas_liberadas' => []]);
    [$lote, $participante, $user] = montarLoteParticipante();
    $pedido = CertidaoPedido::create(['user_id' => $user, 'participante_id' => $participante,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197', 'tipo' => 'registradores_matricula',
        'slug_obter' => 'ri/vm/conferir', 'estado' => 'solicitada',
        'correlacao' => ['numero_pedido' => 'VM031239928', 'vm_escopo' => 'fixture'],
        'consulta_lote_id' => $lote, 'solicitado_em' => now(), 'proxima_verificacao_em' => now()->subMinute()]);
    app(CertidaoPedidoService::class)->verificar($pedido);
    expect($pedido->refresh()->estado)->toBe('solicitada')->and($pedido->tentativas_tecnicas)->toBe(1);
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples') || str_contains($r->url(), '/pedido'));
});
