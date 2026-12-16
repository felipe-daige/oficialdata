<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\FecharLoteService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(DatabaseTransactions::class);

it('motor arquiva PDF e registra validade; manual estorna integralmente uma única vez', function (bool $manual) {
    Storage::fake('local');
    Http::preventStrayRequests();
    $chave = 'certidao_tjto_civel_2g';
    config()->set('consultas.providers.tjto_certidoes.capacidades.2.civel.PJ', true);
    // Este teste exercita o HTTP direto; o caminho pela sessão gov.br tem os seus em TjtoCertidoesTest.
    config()->set('consultas.providers.tjto_certidoes.via_sessao', false);
    config()->set('advocacia.fontes_publicas_liberadas', [$chave]);
    config()->set('consultas.infosimples_ativo', false);
    $user = User::factory()->create(['credits' => 10]);
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA']);
    $saldo = app(SaldoService::class);
    $saldo->debitar($user, 1.25, 'consulta_lote', 'Smoke TJTO isolado');
    $lote = ConsultaLote::create(['user_id' => $user->id, 'plano_id' => null, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 1.25, 'fontes_selecionadas' => [$chave]]);
    $fixture = fn ($name) => file_get_contents(base_path('tests/Fixtures/TjtoCertidoes/'.$name));
    $seq = Http::fakeSequence()->push($fixture('formulario.html'))->push($fixture('consulta_local.html'));
    if ($manual) {
        $seq->push($fixture('manual.html'));
    } else {
        $seq->push($fixture('emitida.html'))->push($fixture('civel_2g_pj.pdf'))->push($fixture('verificada.html'));
    }
    $job = new ProcessarConsultaJob(loteId: $lote->id, alvoTipo: 'cliente', alvoId: $cliente->id, userId: $user->id,
        tabId: 'tjto-test-'.$lote->id, consultasIncluidas: [$chave], alvo: ['cnpj' => $cliente->documento, 'razao_social' => $cliente->razao_social, 'tipo_pessoa' => 'PJ'],
        etapas: [], somenteFontes: [$chave], precosVenda: [$chave => 1.25]);
    app()->call([$job, 'handle']);
    app(FecharLoteService::class)->fechar($lote->id);
    app(FecharLoteService::class)->fechar($lote->id);
    $bloco = ConsultaResultado::where('consulta_lote_id', $lote->id)->firstOrFail()->resultado_dados[$chave];
    expect($saldo->getBalance($user->fresh()))->toBe($manual ? 10.0 : 8.75)
        ->and(CertidaoPedido::where('consulta_lote_id', $lote->id)->count())->toBe(0);
    if ($manual) {
        expect($bloco['nada_consta'])->toBeNull()
            ->and(SaldoTransacao::where('source_type', ConsultaLote::class)->where('source_id', $lote->id)->where('type', 'consulta_refund')->count())->toBe(1)
            ->and(Certidao::where('consulta_lote_id', $lote->id)->count())->toBe(0);
    } else {
        $certidao = Certidao::where('consulta_lote_id', $lote->id)->firstOrFail();
        expect($bloco['nada_consta'])->toBeTrue()->and($certidao->valida_ate->format('Y-m-d'))->toBe('2026-12-06');
        Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
    }
})->with([false, true]);
