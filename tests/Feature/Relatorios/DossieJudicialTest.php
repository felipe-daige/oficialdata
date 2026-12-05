<?php

use App\Jobs\Relatorios\GerarDossieJudicialJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\DossieJudicial;
use App\Services\Relatorios\MontarDossieJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    Storage::fake('local');
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'fixture-sem-rede']);
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj', 'certidao_tjsp_civel'],
        'advocacia.fontes_em_manutencao' => [], 'consultas.fontes_pausadas' => []]);
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj', 'certidao_stj_direta', 'certidao_tjsp_civel'],
        'consultas.providers.stj_certidoes.url' => 'https://stj-fixture.invalid']);
    config()->set('varredura_judicial.fontes', array_intersect_key(config('varredura_judicial.fontes'), array_flip(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])));
    $this->admin = User::factory()->create(['is_admin' => true, 'credits' => 1000]);
    $this->actingAs($this->admin);
    $this->entrada = ['classe' => 'aprofundado', 'documento' => '00000000000191', 'nome' => 'Empresa sintética',
        'ufs' => ['SP'], 'esferas' => ['estadual', 'superiores'], 'finalidade' => 'Análise judicial de fornecedor autorizado'];
});

function ofertaJudicial($test, array $extras = []): array
{
    return $test->postJson('/app/relatorios/judicial/orcamento', array_replace($test->entrada, $extras))->assertOk()->json('orcamento');
}

function comprarJudicial($test, array $oferta): RelatorioPedido
{
    $id = $test->postJson('/app/relatorios/judicial', ['orcamento_id' => $oferta['orcamento_id'], 'aceite' => true])->assertOk()->json('pedido.id');

    return RelatorioPedido::findOrFail($id);
}

test('tres classes discriminam servico e fontes sem executar no orcamento', function () {
    $totais = [];
    foreach (DossieJudicial::CLASSES as $classe => $config) {
        $oferta = ofertaJudicial($this, ['classe' => $classe]);
        expect($oferta['fontes'])->not->toBeEmpty();
        expect($oferta['preco']['servico'])->toEqual($config['servico']);
        expect($oferta['preco']['total'])->toEqual(round($config['servico'] + array_sum(array_column($oferta['fontes'], 'preco')), 2));
        $totais[$classe] = $oferta['preco']['total'];
        if ($classe !== 'aprofundado') {
            expect(array_unique(array_column($oferta['fontes'], 'tipo')))->toBe([$classe === 'certidoes' ? 'certidoes' : 'processos']);
        }
    }
    expect($totais['aprofundado'])->toBeGreaterThan($totais['varredura'])->toBeGreaterThan($totais['certidoes'])
        ->and((float) $this->admin->fresh()->credits)->toBe(1000.0)
        ->and(RelatorioPedido::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

test('UF e esfera filtram de verdade e fonte de escopo proprio so entra uma vez', function () {
    $oferta = ofertaJudicial($this, ['ufs' => ['SP', 'GO', 'MS'], 'esferas' => ['superiores']]);
    expect(array_column($oferta['fontes'], 'chave'))->toBe(['certidao_stj']);
    expect($oferta['lotes'])->toBe(['certidoes:BR' => ['certidao_stj']]);
    $fora = ofertaJudicial($this, ['ufs' => ['GO'], 'classe' => 'varredura', 'esferas' => ['estadual']]);
    expect($fora['fontes'])->toBe([]);
    $this->postJson('/app/relatorios/judicial', ['orcamento_id' => $fora['orcamento_id'], 'aceite' => true])->assertUnprocessable();
    expect(RelatorioPedido::count())->toBe(0);
});

test('dados faltantes ficam fora do preco e motivos sao mostrados', function () {
    config(['advocacia.fontes_pf_liberadas' => ['certidao_stj']]);
    config(['advocacia.requisitos_pf.certidao_stj' => ['nome_mae']]);
    $oferta = ofertaJudicial($this, ['classe' => 'certidoes', 'documento' => '00000000191', 'esferas' => ['superiores']]);
    expect($oferta['fontes'])->toBe([])->and($oferta['preco']['fontes'])->toEqual(0);
    expect($oferta['excluidas'][0]['chave'])->toBe('certidao_stj');
    expect($oferta['excluidas'][0]['campos'])->toContain('nome_mae');
});

test('confirmacao e replay debitam uma vez preservando contrato e classificacao', function () {
    $oferta = ofertaJudicial($this);
    $pedido = comprarJudicial($this, $oferta);
    $novamente = comprarJudicial($this, $oferta);
    expect($novamente->id)->toBe($pedido->id)->and(RelatorioPedido::count())->toBe(1)
        ->and($pedido->tipo)->toBe('judicial_aprofundado')
        ->and((float) $this->admin->fresh()->credits)->toEqual(1000 - $oferta['preco']['total']);
    expect(data_get($pedido->composicao, 'judicial.fontes'))->toEqual($oferta['fontes']);
    Cache::forget('dossie-judicial:'.$oferta['orcamento_id']);
    expect(comprarJudicial($this, $oferta)->id)->toBe($pedido->id);
    Bus::assertDispatched(GerarDossieJudicialJob::class, 1);
    Http::assertNothingSent();
});

test('cobertura alterada ou orcamento expirado bloqueiam antes do debito', function (bool $expirar) {
    $oferta = ofertaJudicial($this);
    if ($expirar) {
        Cache::forget('dossie-judicial:'.$oferta['orcamento_id']);
    } else {
        config(['advocacia.fontes_em_manutencao' => ['tjsp_esaj_primeiro_grau']]);
    }
    $this->postJson('/app/relatorios/judicial', ['orcamento_id' => $oferta['orcamento_id'], 'aceite' => true])->assertUnprocessable();
    expect(RelatorioPedido::count())->toBe(0)->and((float) $this->admin->fresh()->credits)->toBe(1000.0);
})->with([false, true]);

test('saldo insuficiente e ausencia de aceite nao criam pedido', function () {
    $oferta = ofertaJudicial($this);
    $this->postJson('/app/relatorios/judicial', ['orcamento_id' => $oferta['orcamento_id'], 'aceite' => false])->assertUnprocessable();
    $this->admin->update(['credits' => 0]);
    $this->postJson('/app/relatorios/judicial', ['orcamento_id' => $oferta['orcamento_id'], 'aceite' => true])->assertUnprocessable();
    expect(RelatorioPedido::count())->toBe(0);
    Bus::assertNothingDispatched();
});

test('cliente comum nao orca contrata le ou baixa dossie pela porta geral', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    $this->admin->update(['is_admin' => false]);
    $this->postJson('/app/relatorios/judicial/orcamento', $this->entrada)->assertForbidden();
    $this->postJson('/app/relatorios/judicial', ['orcamento_id' => data_get($pedido->composicao, 'judicial.orcamento_id'), 'aceite' => true])->assertForbidden();
    $this->getJson('/app/relatorios/judicial/pedidos/'.$pedido->id)->assertForbidden();
    $this->getJson('/app/relatorios/'.$pedido->id)->assertForbidden();
    $this->get('/app/relatorios/'.$pedido->id.'/baixar')->assertForbidden();
    $this->get('/app/relatorios/'.$pedido->id.'/visualizar')->assertForbidden();
});

test('orcamento e pedido nao podem ser usados por outra conta', function () {
    $oferta = ofertaJudicial($this);
    $pedido = comprarJudicial($this, $oferta);
    $outra = User::factory()->create(['is_admin' => true, 'credits' => 1000]);
    $this->actingAs($outra);
    $this->postJson('/app/relatorios/judicial', ['orcamento_id' => $oferta['orcamento_id'], 'aceite' => true])->assertUnprocessable();
    $this->getJson('/app/relatorios/judicial/pedidos/'.$pedido->id)->assertNotFound();
    expect((float) $outra->fresh()->credits)->toBe(1000.0);
});

test('rota geral de compra recusa tipo judicial mesmo para administrador', function () {
    $this->postJson('/app/relatorios', ['tipo' => 'judicial_certidoes', 'documento' => $this->entrada['documento'],
        'nome' => $this->entrada['nome'], 'ufs' => ['SP'], 'finalidade' => $this->entrada['finalidade']])->assertUnprocessable();
    expect(RelatorioPedido::count())->toBe(0);
});

test('maquina abre certidoes e processos sem condicionar a uma certidao positiva e nao duplica lotes', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    app()->call([new GerarDossieJudicialJob($pedido->id), 'handle']);
    $pedido->refresh();
    expect($pedido->lotesDa('principal'))->not->toBeEmpty()->and($pedido->lotesDa('processos'))->not->toBeEmpty();
    $quantidade = ConsultaLote::count();
    app()->call([new GerarDossieJudicialJob($pedido->id), 'handle']);
    expect(ConsultaLote::count())->toBe($quantidade);
    expect(ConsultaLote::sum('creditos_cobrados'))->toEqual(0);
    Http::assertNothingSent();
});

test('PDF deduplica CNJ preserva origem e estorna apenas fontes sem entrega uma vez', function () {
    $oferta = ofertaJudicial($this);
    $pedido = comprarJudicial($this, $oferta);
    app()->call([new GerarDossieJudicialJob($pedido->id), 'handle']);
    $pedido->refresh();
    $cnj = '10007440420268260022';
    foreach (ConsultaLote::whereIn('id', $pedido->todosLotes())->get() as $lote) {
        $dados = ['_fontes_meta' => []];
        foreach ($lote->fontes_selecionadas as $chave) {
            if ($chave === 'certidao_stj') {
                $dados[$chave] = ['status' => 'AUTORIZACAO_PENDENTE'];
                $dados['_fontes_meta'][$chave] = ['status' => 'erro_participante'];

                continue;
            }
            $dados[$chave] = str_starts_with($chave, 'tjsp_') ? ['status' => 'Positiva', 'total_registros' => 1,
                'registros' => [['processo' => $cnj, 'parte_consultada_polo' => 'Ré', 'situacao' => 'Em andamento']]] : ['status' => 'Negativa'];
            $dados['_fontes_meta'][$chave] = ['status' => 'sucesso', 'em' => now()->toIso8601String()];
        }
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => $pedido->alvo_tipo,
            'cliente_id' => $pedido->alvo_tipo === 'cliente' ? $pedido->alvo_id : null,
            'participante_id' => $pedido->alvo_tipo === 'participante' ? $pedido->alvo_id : null,
            'alvo_documento' => $pedido->documento, 'status' => 'sucesso', 'resultado_dados' => $dados]);
        $lote->update(['status' => 'concluido', 'processado_em' => now()]);
    }
    $montar = app(MontarDossieJudicial::class);
    $dados = $montar->dados($pedido);
    expect($dados['numeros'])->toBe([$cnj])->and($dados['ocorrencias'][$cnj])->toHaveCount(2);
    $montar->gerar($pedido);
    $pedido->refresh();
    expect($pedido->pronto())->toBeTrue()->and(Storage::disk('local')->get($pedido->arquivo_path))->toStartWith('%PDF');
    $estorno = collect($oferta['fontes'])->firstWhere('chave', 'certidao_stj')['preco'];
    expect((float) $this->admin->fresh()->credits)->toEqual(round(1000 - $oferta['preco']['total'] + $estorno, 2));
    $saldo = (float) $this->admin->fresh()->credits;
    $montar->gerar($pedido->fresh());
    expect((float) $this->admin->fresh()->credits)->toBe($saldo);
    Http::assertNothingSent();
});

test('falha de montagem devolve o total uma vez e pedido concluido nao e estornado', function () {
    $oferta = ofertaJudicial($this);
    $pedido = comprarJudicial($this, $oferta);
    $job = new GerarDossieJudicialJob($pedido->id);
    $job->failed(new RuntimeException('Falha simulada'));
    $job->failed(new RuntimeException('Job repetido'));
    expect((float) $this->admin->fresh()->credits)->toBe(1000.0)->and($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_FALHOU);
    Http::assertNothingSent();
});

test('entrega assincrona aberta impede a montagem mesmo com batch concluido', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    $job = new GerarDossieJudicialJob($pedido->id);
    app()->call([$job, 'handle']);
    $pedido->refresh();
    ConsultaLote::whereIn('id', $pedido->todosLotes())->update(['status' => 'concluido']);
    ConsultaResultado::create(['consulta_lote_id' => $pedido->todosLotes()[0], 'alvo_tipo' => $pedido->alvo_tipo,
        'cliente_id' => $pedido->alvo_tipo === 'cliente' ? $pedido->alvo_id : null,
        'participante_id' => $pedido->alvo_tipo === 'participante' ? $pedido->alvo_id : null,
        'alvo_documento' => $pedido->documento, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_stj' => ['status_consulta' => 'EM_EMISSAO', 'status' => 'Em andamento']]]);
    app()->call([$job, 'handle']);
    expect($pedido->fresh()->pronto())->toBeFalse()->and($pedido->fresh()->arquivo_path)->toBeNull();
    Http::assertNothingSent();
});

test('falha ao arquivar o PDF nao conclui o pedido nem devolve fontes antes da entrega', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    $saldo = (float) $this->admin->fresh()->credits;
    $disk = Storage::disk('local');
    $arquivo = Mockery::mock($disk)->makePartial();
    $arquivo->shouldReceive('put')->once()->andReturn(false);
    Storage::shouldReceive('disk')->with('local')->andReturn($arquivo);

    expect(fn () => app(MontarDossieJudicial::class)->gerar($pedido))->toThrow(RuntimeException::class);
    expect($pedido->fresh()->aberto())->toBeTrue()
        ->and($pedido->fresh()->arquivo_path)->toBeNull()
        ->and(data_get($pedido->fresh()->composicao, 'estornos_parciais', []))->toBe([])
        ->and((float) $this->admin->fresh()->credits)->toBe($saldo);
    Http::assertNothingSent();
});

test('montagem tardia nao sobrescreve um PDF entregue durante a renderizacao', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    $path = 'arquivos/'.$pedido->user_id.'/dossie-judicial-'.$pedido->id.'.pdf';
    $original = '%PDF-entrega-ja-concluida';
    $montagem = Mockery::mock(MontarDossieJudicial::class, [app(\App\Services\Relatorios\LeitorResultados::class), app(\App\Services\Monitoramento\ResultadoBuscaProcessos::class)])->makePartial();
    $montagem->shouldReceive('dados')->once()->andReturnUsing(function ($pedido) use ($path, $original) {
        $dados = app(MontarDossieJudicial::class)->dados($pedido);
        Storage::disk('local')->put($path, $original);
        RelatorioPedido::whereKey($pedido->id)->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path]);

        return $dados;
    });
    $saldo = (float) $this->admin->fresh()->credits;
    $montagem->gerar($pedido);

    expect(Storage::disk('local')->get($path))->toBe($original)
        ->and((float) $this->admin->fresh()->credits)->toBe($saldo);
    Http::assertNothingSent();
});

test('PDF judicial nao e acessivel pela central de arquivos apos perder acesso admin e continua na quota', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    app(MontarDossieJudicial::class)->gerar($pedido);
    $pedido->refresh();
    $servico = app(\App\Services\Arquivos\ArquivoUsuarioService::class);
    $id = $servico->identificador($pedido->arquivo_path);
    $bytes = Storage::disk('local')->size($pedido->arquivo_path);
    $this->get(route('app.arquivos.download', $id))->assertOk();
    $this->get(route('app.arquivos.preview', $id))->assertOk();

    $this->admin->update(['is_admin' => false]);
    $resposta = $this->get('/app/arquivos')->assertOk();
    expect(collect($resposta->viewData('arquivos')->items())->pluck('path'))->not->toContain($pedido->arquivo_path);
    expect($resposta->viewData('resumoArquivos')['usado_bytes'])->toBe($bytes);
    $this->get(route('app.arquivos.download', $id))->assertNotFound();
    $this->get(route('app.arquivos.preview', $id))->assertNotFound();
    $this->delete(route('app.arquivos.destroy', $id))->assertNotFound();
    Storage::disk('local')->assertExists($pedido->arquivo_path);
    Http::assertNothingSent();
});

test('ator comum na conta de dono admin nao ve o dossie em arquivos ou historico de consultas', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    app()->call([new GerarDossieJudicialJob($pedido->id), 'handle']);
    $pedido->refresh();
    $path = 'arquivos/'.$pedido->user_id.'/dossie-judicial-'.$pedido->id.'.pdf';
    $comprovante = 'comprovantes/'.$pedido->user_id.'/certidao-judicial.pdf';
    Storage::disk('local')->put($path, '%PDF-dossie');
    Storage::disk('local')->put($comprovante, '%PDF-origem');
    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path]);
    ConsultaResultado::create(['consulta_lote_id' => $pedido->todosLotes()[0], 'status' => 'sucesso',
        'resultado_dados' => ['certidao_tjsp_civel' => ['status' => 'Negativa', 'comprovante_arquivo' => $comprovante]]]);

    $ator = User::factory()->create(['is_admin' => false]);
    $conta = app(\App\Support\AccountContext::class)->account();
    app()->instance(\App\Support\AccountContext::class, new \App\Support\AccountContext($ator, $this->admin, $conta,
        new \App\Models\AccountMember(['user_id' => $ator->id, 'papel' => 'admin'])));
    // Reproduz a ponte legada: request usa o dono, mas o gate deve conferir o ator.
    $this->withoutMiddleware(\App\Http\Middleware\ResolveAccountContext::class);
    $resposta = $this->get('/app/arquivos')->assertOk();
    expect($resposta->viewData('arquivos')->items())->toBe([])
        ->and($resposta->viewData('resumoArquivos')['usado_bytes'])->toBe(strlen('%PDF-dossie%PDF-origem'));
    $id = app(\App\Services\Arquivos\ArquivoUsuarioService::class)->identificador($path);
    $this->get(route('app.arquivos.download', $id))->assertNotFound();
    $this->get(route('app.arquivos.preview', $id))->assertNotFound();

    $historico = app(\App\Services\Relatorios\RelatorioNoHistorico::class);
    expect($historico->linhas($this->admin->id, $pedido->todosLotes()))->toBe([])
        ->and($historico->lotesOcultos($this->admin->id))->toEqual($pedido->todosLotes());
    Http::assertNothingSent();
});

test('pedido judicial encerrado sem estorno nao e reaberto por montagem tardia', function () {
    $pedido = comprarJudicial($this, ofertaJudicial($this));
    $pedido->update(['status' => RelatorioPedido::STATUS_FALHOU]);
    $montagem = Mockery::mock(MontarDossieJudicial::class)->makePartial();
    $montagem->shouldNotReceive('dados');
    $montagem->gerar($pedido);

    expect($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_FALHOU)
        ->and($pedido->fresh()->arquivo_path)->toBeNull();
    Storage::disk('local')->assertMissing('arquivos/'.$pedido->user_id.'/dossie-judicial-'.$pedido->id.'.pdf');
    Http::assertNothingSent();
});

test('certidao disponivel no catalogo entra no dossie pela UF declarada, sem mexer nos cinco relatorios', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj',
        'certidao_tjsp_civel', 'certidao_tjmt_civel', 'certidao_mpsp_civel']]);

    $catalogo = app(DossieJudicial::class)->catalogo('PF', $this->admin->id);
    $porChave = collect($catalogo)->keyBy('chave');

    // Composição dos cinco relatórios continua intocada: a chave nova não está em `tj.*.certidoes`.
    expect(collect(config('relatorios.tj'))->pluck('certidoes')->flatten()->all())->not->toContain('certidao_mpsp_civel');
    expect($porChave['certidao_mpsp_civel']['ufs'])->toBe(['SP'])
        ->and($porChave['certidao_mpsp_civel']['esfera'])->toBe('estadual')
        ->and($porChave['certidao_mpsp_civel']['tipo'])->toBe('certidoes')
        ->and($porChave['certidao_tjmt_civel']['ufs'])->toBe(['MT']);
});

test('natureza nao decide tipo de pessoa: quem decide e o catalogo', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj',
        'certidao_tjsp_civel', 'certidao_tjsp_criminal', 'certidao_tjmt_civel']]);

    $pj = collect(app(DossieJudicial::class)->catalogo('PJ', $this->admin->id))->pluck('chave');
    $pf = collect(app(DossieJudicial::class)->catalogo('PF', $this->admin->id))->pluck('chave');

    // Criminal do TJSP é vendida a CNPJ no catálogo; a natureza do mapa não pode excluí-la.
    expect($pj)->toContain('certidao_tjsp_criminal')
        // TJMT só atende CPF no catálogo, e isso continua valendo sem filtro por natureza.
        ->and($pj)->not->toContain('certidao_tjmt_civel')
        ->and($pf)->toContain('certidao_tjmt_civel');
});

test('certidao regional cobre as UFs da regiao e e cobrada uma vez', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj',
        'certidao_tjsp_civel', 'certidao_trf3']]);

    $regional = collect(app(DossieJudicial::class)->catalogo('PJ', $this->admin->id))->firstWhere('chave', 'certidao_trf3');
    expect($regional['ufs'])->toBe(['SP', 'MS'])->and($regional['esfera'])->toBe('federal');

    $oferta = ofertaJudicial($this, ['classe' => 'certidoes', 'ufs' => ['MS', 'SP'], 'esferas' => ['estadual', 'federal']]);
    expect(collect($oferta['fontes'])->where('chave', 'certidao_trf3')->count())->toBe(1);
});

test('fonte que nao e certidao judicial nunca entra no dossie', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj',
        'certidao_tjsp_civel', 'certidao_florestal_mg', 'certidao_obito']]);

    // A asserção só vale se as chaves ESTIVEREM vendíveis: senão passaria por ausência no catálogo.
    // A florestal precisa do valor da DAE (env de produção) para ficar vendível; ela basta como
    // prova. O óbito depende do CRC habilitado e da tabela de emolumentos, fora do `app-test`, e
    // segue só nas asserções negativas.
    config(['advocacia.florestal_mg.dae_ufemg' => 1, 'advocacia.florestal_mg.ufemg_valor' => 5.0]);
    $this->actingAs($this->admin);
    $disponiveis = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis('PF', $this->admin->id);
    expect($disponiveis)->toContain('certidao_florestal_mg');

    $chaves = collect(app(DossieJudicial::class)->catalogo('PF', $this->admin->id))->pluck('chave');
    expect($chaves)->not->toContain('certidao_florestal_mg')->not->toContain('certidao_obito')->not->toContain('certidao_tcu');
});

test('fonte do MP estadual entra em SP e declara o proprio limite, nao o texto de tribunal', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
        'certidao_tjsp_civel', 'mp_sp_inquerito_civil']]);

    // Só vale se a chave ESTIVER vendível: senão a asserção passaria por ausência no catálogo.
    $disponiveis = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis('PF', $this->admin->id);
    expect($disponiveis)->toContain('mp_sp_inquerito_civil');

    $mp = collect(app(DossieJudicial::class)->catalogo('PF', $this->admin->id))->firstWhere('chave', 'mp_sp_inquerito_civil');

    expect($mp)->not->toBeNull()
        ->and($mp['ufs'])->toBe(['SP'])
        ->and($mp['esfera'])->toBe('estadual')
        // 🔴 O limite é da CHAVE, não da UF: chamar isto de "certidão do tribunal estadual" seria falso.
        ->and($mp['limite'])->toContain('não é certidão de tribunal')
        ->and($mp['limite'])->not->toContain('Certidão do tribunal estadual');
});

// Preço único da busca processual (10/11/2026): o relatório é a soma do catálogo, com a cota.
function adminNoPlanoDossie($test, string $codigo): void
{
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $test->admin->id, 'status' => 'ativa', 'ciclo' => 'mensal',
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', $codigo)->value('id')]);
    App\Models\Account::firstOrCreate(['owner_user_id' => $test->admin->id], ['nome' => 'Conta admin']);
    $test->admin = $test->admin->fresh();
    $test->actingAs($test->admin);
}

function restanteDossie($test): int
{
    return app(App\Services\Consultas\FranquiaCota::class)->restante($test->admin->fresh(), App\Support\Consultas\EixoFranquia::CONSULTAS);
}

/** Entrega os lotes do pedido; as chaves de `$falhas` não respondem. */
function entregarDossieUnico(RelatorioPedido $pedido, array $falhas): void
{
    app()->call([new GerarDossieJudicialJob($pedido->id), 'handle']);
    $pedido->refresh();
    foreach (ConsultaLote::whereIn('id', $pedido->todosLotes())->get() as $lote) {
        $dados = ['_fontes_meta' => []];
        foreach ($lote->fontes_selecionadas as $chave) {
            $dados[$chave] = in_array($chave, $falhas, true) ? ['status' => 'ERRO'] : ['status' => 'Negativa', 'total_registros' => 0, 'registros' => []];
            // `fatal` é falha estornável: a montagem lê "não respondeu" e devolve a fonte.
            $dados['_fontes_meta'][$chave] = ['status' => in_array($chave, $falhas, true) ? 'fatal' : 'sucesso', 'em' => now()->toIso8601String()];
        }
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => $pedido->alvo_tipo,
            'cliente_id' => $pedido->alvo_tipo === 'cliente' ? $pedido->alvo_id : null,
            'participante_id' => $pedido->alvo_tipo === 'participante' ? $pedido->alvo_id : null,
            'alvo_documento' => $pedido->documento, 'status' => 'sucesso', 'resultado_dados' => $dados]);
        $lote->update(['status' => 'concluido', 'processado_em' => now()]);
    }
    app(MontarDossieJudicial::class)->gerar($pedido->fresh());
}

test('preço único: as três classes não cobram serviço de montagem', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    foreach (array_keys(DossieJudicial::CLASSES) as $classe) {
        $oferta = ofertaJudicial($this, ['classe' => $classe]);

        expect($oferta['preco']['servico'])->toEqual(0)
            ->and($oferta['preco']['total'])->toEqual(round(array_sum(array_column($oferta['fontes'], 'preco')), 2));
    }
});

test('preço único: a varredura custa o mesmo que a busca com os mesmos tribunais', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    $oferta = ofertaJudicial($this, ['classe' => 'varredura', 'esferas' => ['estadual']]);
    $chaves = array_column($oferta['fontes'], 'chave');

    expect($chaves)->toEqualCanonicalizing(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])
        ->and($oferta['preco']['total'])->toEqual(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precificar($chaves, $this->admin->id)['total']);
});

test('preço único: o relatório usa a cota do plano, 1 por busca', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    adminNoPlanoDossie($this, 'escritorio');
    $antes = restanteDossie($this);

    $oferta = ofertaJudicial($this, ['classe' => 'varredura', 'esferas' => ['estadual']]);
    $pedido = comprarJudicial($this, $oferta);

    expect($oferta['preco']['total'])->toEqual(0)
        ->and(restanteDossie($this))->toBe($antes - 1)
        ->and(data_get($pedido->composicao, 'judicial.franquia_ids'))->toHaveCount(2);
});

test('preço único: tribunal sem entrega não devolve a cota enquanto outro do grupo entregou', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    adminNoPlanoDossie($this, 'escritorio');
    $antes = restanteDossie($this);
    $pedido = comprarJudicial($this, ofertaJudicial($this, ['classe' => 'varredura', 'esferas' => ['estadual']]));

    // Cai o tribunal que CARREGA a unidade (a primeira linha do grupo): ela tem de passar para o 2º grau.
    expect(App\Models\FranquiaConsumoRegistro::where('unidades', 1)->value('fonte_chave'))->toBe('tjsp_esaj_primeiro_grau');
    entregarDossieUnico($pedido, ['tjsp_esaj_primeiro_grau']);

    expect($pedido->fresh()->pronto())->toBeTrue()
        ->and(restanteDossie($this))->toBe($antes - 1);
});

test('preço único: a busca inteira sem entrega devolve a cota', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    adminNoPlanoDossie($this, 'escritorio');
    $antes = restanteDossie($this);
    $pedido = comprarJudicial($this, ofertaJudicial($this, ['classe' => 'varredura', 'esferas' => ['estadual']]));

    entregarDossieUnico($pedido, ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);

    expect(restanteDossie($this))->toBe($antes);
});

test('preço único: o estorno total do relatório devolve a cota', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    adminNoPlanoDossie($this, 'escritorio');
    $antes = restanteDossie($this);
    $pedido = comprarJudicial($this, ofertaJudicial($this, ['classe' => 'varredura', 'esferas' => ['estadual']]));

    app(App\Services\Relatorios\RelatorioPedidoService::class)->estornarTotal($pedido, 'teste');

    expect(restanteDossie($this))->toBe($antes);
});
