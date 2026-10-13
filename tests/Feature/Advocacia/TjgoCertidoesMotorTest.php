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

require_once __DIR__.'/../../Fixtures/TjgoCertidoes/PdfPfSintetico.php';

it('motor arquiva PDF e registra vigência sem prazo inventado; manual estorna integralmente uma única vez', function (bool $manual, string $pessoa, string $tipo, int $grau) {
    Storage::fake('local');
    Http::preventStrayRequests();
    $chave = 'certidao_tjgo_'.$tipo.'_'.$grau.'g_'.strtolower($pessoa);
    $pdf = $pessoa === 'PF' ? tjgoCertPdfPfSintetico($tipo, $grau) : file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/'.$tipo.'_2g_pj.pdf'));
    $doc = \App\Services\Consultas\Tjgo\CertidaoTjgoDocumento::de($pdf);
    config()->set('consultas.providers.tjgo_certidoes.'.$tipo.'_'.$grau.'g_'.strtolower($pessoa).'_habilitado', true);
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'proxy-sintetico.example', 'porta' => 8080, 'usuario' => '', 'senha' => '']);
    $this->mock(\App\Services\Captcha\CapSolver::class, function ($mock) {
        $mock->shouldReceive('configurado')->andReturn(true);
        $mock->shouldReceive('resolverTurnstile')->andReturn('TOKEN_SINTETICO');
    });
    config()->set('advocacia.fontes_publicas_liberadas', [$chave]);
    config()->set('consultas.infosimples_ativo', false);
    $user = User::factory()->create(['credits' => 10]);
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => $pessoa, 'documento' => $doc['documento_certidao'], 'razao_social' => $doc['nome_certidao'], 'nome' => $doc['nome_certidao']]);
    $saldo = app(SaldoService::class);
    $saldo->debitar($user, 1.25, 'consulta_lote', 'Smoke TJGO isolado');
    $lote = ConsultaLote::create(['user_id' => $user->id, 'plano_id' => null, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 1.25, 'fontes_selecionadas' => [$chave]]);
    $fixture = fn ($name) => file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/'.$name));
    $form = $fixture($pessoa === 'PF' ? ($grau === 1 ? 'pf1.html' : 'pf2.html') : 'pj2.html');
    if ($grau === 1 && $tipo === 'criminal') {
        $form = str_replace('name="TipoArea" type="hidden" value="1"', 'name="TipoArea" type="hidden" value="2"', $form);
    }
    $seq = Http::fakeSequence()->push($form);
    if ($manual) {
        $seq->push($fixture('manual_pj_2g.html'));
    } else {
        $seq->push($pdf)->push($fixture('localizador.html'))->push($pdf);
    }
    $job = new ProcessarConsultaJob(loteId: $lote->id, alvoTipo: 'cliente', alvoId: $cliente->id, userId: $user->id,
        tabId: 'tjgo-test-'.$lote->id, consultasIncluidas: [$chave], alvo: ['documento' => $cliente->documento, 'nome' => $doc['nome_certidao'], 'tipo_pessoa' => $pessoa, 'nome_mae' => 'MÃE SINTÉTICA', 'birthdate' => '01/01/1980'],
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
        expect($bloco['nada_consta'])->toBeTrue()->and($certidao->valida_ate)->toBeNull()->and($certidao->certidao_codigo)->toBe($doc['certidao_codigo']);
        Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
    }
})->with([[false, 'PF', 'civel', 1], [false, 'PF', 'criminal', 1], [false, 'PF', 'civel', 2], [false, 'PF', 'criminal', 2], [false, 'PJ', 'civel', 2], [false, 'PJ', 'criminal', 2], [true, 'PJ', 'civel', 2]]);
