<?php

use App\Jobs\ExpandirPaginasJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A máquina de etapas (§5.2). Os lotes do motor são simulados: o que se testa é a DECISÃO de cada
 * etapa a partir do que os lotes gravaram — avançar, esperar, pedir dado, falhar com estorno.
 */
function relJobPedido(array $extra = []): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, 100);
    $tipo = $extra['tipo_pessoa'] ?? 'PJ';
    $doc = $extra['documento'] ?? ($tipo === 'PJ' ? '00000000000191' : '52998224725');
    $alvo = app(AlvoRelatorio::class)->resolver($user, $doc, $tipo, null, 'Análise de risco de contrato.');
    app(SaldoService::class)->deduct($user, 39);

    return RelatorioPedido::create(array_merge([
        'user_id' => $user->id,
        'documento' => $doc,
        'tipo_pessoa' => $tipo,
        'ufs' => ['SP'],
        'finalidade' => 'Análise de risco de contrato.',
        'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
        'etapa_iniciada_em' => now(),
        'preco_cobrado' => 39,
        'alvo_tipo' => $alvo['tipo'],
        'alvo_id' => $alvo['id'],
    ], $extra));
}

function relJobRodar(RelatorioPedido $pedido): RelatorioPedido
{
    app()->call([new GerarRelatorioJob($pedido->id), 'handle']);

    return $pedido->fresh();
}

/** Lote fechado com o resultado dado, registrado na etapa. */
function relJobLote(RelatorioPedido $pedido, string $etapa, array $dados): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => [],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $pedido->alvo_tipo === 'participante' ? $pedido->alvo_id : null,
        'cliente_id' => $pedido->alvo_tipo === 'cliente' ? $pedido->alvo_id : null,
        'alvo_tipo' => $pedido->alvo_tipo,
        'resultado_dados' => $dados,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
    ]);
    $lotes = (array) $pedido->lotes;
    $lotes[$etapa][] = $lote->id;
    $pedido->update(['lotes' => $lotes]);

    return $lote;
}

if (! function_exists('todasAsChavesDoR1')) {
    function todasAsChavesDoR1(): array
    {
        $c = config('relatorios.composicao');
        $chaves = array_merge(
            $c['identificacao']['PJ'], $c['identificacao']['PF'], $c['confirmacao_pf'],
            $c['federais']['PJ'], $c['federais']['PF'], $c['estaduais']['PJ'], $c['dividas']['PJ'],
            $c['sancoes']['PJ'], $c['sancoes']['PF'], ['protestos_resumo', 'protestos', 'cenprot_sp_protestos'],
        );
        foreach (config('relatorios.tj') as $uf) {
            foreach ((array) ($uf['certidoes'] ?? []) as $lista) {
                $chaves = array_merge($chaves, $lista);
            }
            $chaves = array_merge($chaves, $uf['processos']);
        }

        return array_values(array_unique($chaves));
    }
}

beforeEach(function () {
    Bus::fake();
    config()->set('services.gemini.key', '');
    // Toda fonte do R1 conta como disponível: o que muda entre ambientes é o provider ligado.
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class, [app(\App\Services\Consultas\FonteRegistry::class)])->makePartial();
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    app()->bind(ComposicaoEssencial::class, fn () => (new ComposicaoEssencial($catalogo))->comDisponiveis(todasAsChavesDoR1()));
});

it('identificação de CNPJ abre o lote e espera', function () {
    $pedido = relJobRodar(relJobPedido());

    expect($pedido->lotesDa('identificacao'))->toHaveCount(1)
        ->and($pedido->etapa)->toBe('identificacao');
    Bus::assertDispatched(GerarRelatorioJob::class);
});

it('CNPJ identificado avança para a etapa principal com a sede', function () {
    $pedido = relJobPedido();
    relJobLote($pedido, 'identificacao', [
        'razao_social' => 'BANCO DO BRASIL SA', 'situacao_cadastral' => 'ATIVA',
        'endereco' => ['uf' => 'DF', 'municipio' => 'BRASILIA'],
    ]);

    $pedido = relJobRodar($pedido);

    expect($pedido->etapa)->toBe('principal')
        ->and($pedido->dados_identificacao['uf'])->toBe('DF')
        ->and($pedido->dados_identificacao['nome'])->toBe('BANCO DO BRASIL SA')
        ->and($pedido->ufs)->toBe(['SP']);
});

it('CNPJ que a Receita não devolve falha e estorna tudo', function () {
    $pedido = relJobPedido();
    relJobLote($pedido, 'identificacao', ['_fontes_erro' => ['cadastro' => ['status' => 'fatal']]]);

    $pedido = relJobRodar($pedido);
    $dono = User::find($pedido->user_id);

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_FALHOU)
        ->and($pedido->estornado_em)->not->toBeNull()
        ->and(round(app(SaldoService::class)->getBalance($dono), 2))->toBe(100.0);
});

it('CPF sem data de nascimento vai para aguardando_dados sem cobrar de novo', function () {
    $pedido = relJobPedido(['tipo_pessoa' => 'PF']);
    relJobLote($pedido, 'identificacao', ['investigativa_cpf' => ['nome' => 'FULANO DE TAL', 'status' => 'Positiva', 'enderecos' => []]]);

    $pedido = relJobRodar($pedido);

    expect($pedido->status)->toBe(RelatorioPedido::STATUS_AGUARDANDO_DADOS)
        ->and($pedido->erro)->toContain('data de nascimento')
        ->and($pedido->estornado_em)->toBeNull();
});

it('pedido de parceiro pela API sem data de nascimento segue sem confirmar, porque ninguém responde a tela', function () {
    $pedido = relJobPedido(['tipo_pessoa' => 'PF', 'tipo' => 'inquilino', 'ufs' => ['MS'], 'composicao' => ['referencia_parceiro' => 'ficha-7']]);
    relJobLote($pedido, 'identificacao', ['investigativa_cpf' => ['nome' => 'FULANO DE TAL', 'status' => 'Positiva', 'enderecos' => []]]);

    $pedido = relJobRodar($pedido);

    expect($pedido->status)->not->toBe(RelatorioPedido::STATUS_AGUARDANDO_DADOS)
        ->and($pedido->etapa)->toBe(RelatorioPedido::ETAPA_PRINCIPAL)
        ->and($pedido->dados_identificacao['nascimento_confirmado'])->toBeFalse()
        ->and($pedido->dados_identificacao['uf'])->toBe('MS');
});

it('CPF com data da base privada pede a confirmação da Receita', function () {
    $pedido = relJobPedido(['tipo_pessoa' => 'PF']);
    relJobLote($pedido, 'identificacao', ['investigativa_cpf' => ['nome' => 'FULANO', 'nascimento' => '07/08/1980', 'enderecos' => ['RUA X, 1 - CENTRO, CAMPO GRANDE-MS 79040040']]]);

    $pedido = relJobRodar($pedido);

    expect($pedido->dados_identificacao['nascimento_iso'])->toBe('1980-08-07')
        ->and($pedido->dados_identificacao['uf_privada'])->toBe('MS')
        ->and($pedido->lotesDa('identificacao'))->toHaveCount(2)
        ->and($pedido->etapa)->toBe('identificacao');
});

it('CPF confirmado pela Receita avança', function () {
    $pedido = relJobPedido(['tipo_pessoa' => 'PF', 'ufs' => []]);
    relJobLote($pedido, 'identificacao', [
        'investigativa_cpf' => ['nome' => 'FULANO', 'nascimento' => '07/08/1980', 'enderecos' => ['RUA X, CAMPO GRANDE-MS 79040040']],
        'cadastro_pf' => ['nome' => 'FULANO DE TAL', 'situacao_cadastral' => 'REGULAR', 'falecido' => false],
    ]);

    $pedido = relJobRodar($pedido);

    expect($pedido->etapa)->toBe('principal')
        ->and($pedido->ufs)->toBe(['MS'])
        ->and($pedido->dados_identificacao['nome'])->toBe('FULANO DE TAL');
});

it('processos rodam só onde a certidão do TJ não saiu negativa', function (string $status, bool $roda) {
    $pedido = relJobPedido([
        'etapa' => 'processos',
        'composicao' => ['principal' => ['SP' => ['certidao_tjsp_civel', 'certidao_tjsp_falencias', 'certidao_trf']]],
        'dados_identificacao' => ['uf' => 'SP'],
    ]);
    relJobLote($pedido, 'principal', [
        'certidao_tjsp_civel' => ['status' => $status],
        'certidao_tjsp_falencias' => ['status' => 'Negativa'],
        'certidao_trf' => ['status' => 'Negativa'],
    ]);

    $pedido = relJobRodar($pedido);

    if ($roda) {
        expect($pedido->composicao['processos'])->toBe(['SP' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']])
            ->and($pedido->lotesDa('processos'))->toHaveCount(1);
    } else {
        expect($pedido->composicao['processos'])->toBe([])
            ->and($pedido->etapa)->toBe('montagem');
    }
})->with([
    'positiva' => ['Positiva', true],
    'negativa' => ['Negativa', false],
]);

it('expande até 20 páginas por tribunal e registra o que sobrou', function () {
    $pedido = relJobPedido([
        'etapa' => 'processos',
        'composicao' => ['principal' => ['SP' => []], 'processos' => ['SP' => ['tjsp_esaj_primeiro_grau']]],
    ]);
    relJobLote($pedido, 'processos', [
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'registros' => [['processo' => '1']], 'pagina_atual' => 1, 'total_paginas' => 50, 'total_registros' => 25],
    ]);

    $pedido = relJobRodar($pedido);

    expect($pedido->composicao['paginacao']['tjsp_esaj_primeiro_grau'])
        ->toMatchArray(['total_paginas' => 50, 'buscadas_ate' => 20, 'restantes' => 30])
        ->and($pedido->lotesDa('expansao'))->toHaveCount(1);
    Bus::assertDispatched(ExpandirPaginasJob::class, fn ($job) => $job->paginas === range(2, 20) && $job->precoPagina === 0.0);
});

it('etapa além do limite antigo espera a consulta e só avança após a resposta', function () {
    config()->set('relatorios.etapa_timeout_min', 30);
    $pedido = relJobPedido(['etapa' => 'principal', 'etapa_iniciada_em' => now()->subMinutes(31), 'composicao' => ['principal' => ['SP' => ['ceis']]]]);
    $lote = relJobLote($pedido, 'principal', []);
    $lote->update(['status' => ConsultaLote::STATUS_PROCESSANDO]);

    $esperando = relJobRodar($pedido);
    expect($esperando->etapa)->toBe('principal')
        ->and($esperando->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO)
        ->and($esperando->estornado_em)->toBeNull();
    Bus::assertDispatched(GerarRelatorioJob::class, fn ($job) => $job->delay !== null);

    $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    expect(relJobRodar($pedido)->etapa)->toBe('processos');
});

it('nenhum tipo monta PDF enquanto a certidão do lote fechado está em emissão', function (string $tipo) {
    $pedido = relJobPedido(['tipo' => $tipo, 'etapa' => 'montagem', 'etapa_iniciada_em' => now()->subDays(2)]);
    $lote = relJobLote($pedido, 'principal', ['certidao_tjms' => ['status_consulta' => 'EM_EMISSAO', 'comprovante_pendente' => true]]);
    $certidao = App\Models\CertidaoPedido::create([
        'user_id' => $pedido->user_id, 'consulta_lote_id' => $lote->id, 'tipo' => 'certidao_tjms',
        'alvo_tipo' => $pedido->alvo_tipo, 'alvo_documento' => $pedido->documento,
        'slug_obter' => 'teste', 'estado' => App\Models\CertidaoPedido::PROCESSANDO, 'correlacao' => [], 'solicitado_em' => now()->subDays(2),
    ]);
    $esperando = relJobRodar($pedido);
    expect($esperando->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO)
        ->and($esperando->arquivo_path)->toBeNull()->and($esperando->concluido_em)->toBeNull()
        ->and($esperando->estornado_em)->toBeNull();
    Bus::assertDispatched(GerarRelatorioJob::class, fn ($job) => $job->delay !== null);

    $certidao->update(['estado' => App\Models\CertidaoPedido::DISPONIVEL]);
    expect(app(App\Services\Relatorios\LoteRelatorio::class)->fechados([$lote->id]))->toBeFalse();
    $certidao->update(['estado' => App\Models\CertidaoPedido::BAIXADA]);
    $lote->resultados()->first()->update(['resultado_dados' => ['certidao_tjms' => ['status' => 'Negativa', 'comprovante_pendente' => false]]]);
    expect(app(App\Services\Relatorios\LoteRelatorio::class)->fechados([$lote->id]))->toBeTrue();
    $classe = match ($tipo) {
        'bens' => App\Services\Relatorios\MontarRelatorioBens::class,
        'inquilino' => App\Services\Relatorios\MontarRelatorioInquilino::class,
        'imovel' => App\Services\Relatorios\MontarRelatorioImovel::class,
        default => App\Services\Relatorios\MontarRelatorio::class,
    };
    $montagem = Mockery::mock($classe);
    $montagem->shouldReceive('gerar')->once()->withArgs(fn ($p) => $p->id === $pedido->id);
    app()->instance($classe, $montagem);
    relJobRodar($pedido);
})->with(['essencial', 'completo', 'bens', 'inquilino', 'imovel']);

it('certidão emitida depois do limite permite decidir processos com o resultado final', function () {
    $pedido = relJobPedido(['etapa' => 'principal', 'etapa_iniciada_em' => now()->subDays(2), 'ufs' => ['SP'],
        'composicao' => ['principal' => ['SP' => ['certidao_tjsp_civel', 'certidao_tjsp_falencias']]]]);
    $lote = relJobLote($pedido, 'principal', ['certidao_tjsp_civel' => ['status_consulta' => 'EM_EMISSAO']]);
    expect(relJobRodar($pedido)->etapa)->toBe('principal');
    $lote->resultados()->first()->update(['resultado_dados' => [
        'certidao_tjsp_civel' => ['status' => 'Negativa'], 'certidao_tjsp_falencias' => ['status' => 'Negativa'],
    ]]);
    $pedido = relJobRodar($pedido);
    expect($pedido->etapa)->toBe('processos');
    $pedido = relJobRodar($pedido);
    expect($pedido->etapa)->toBe('montagem')->and($pedido->composicao['processos'])->toBe([]);
});

it('aguarda o reteste diferido e aceita a falha terminal sem esperar para sempre', function () {
    $pedido = relJobPedido(['etapa' => 'principal', 'composicao' => ['principal' => []]]);
    $lote = relJobLote($pedido, 'principal', []);
    $pendencia = App\Models\ConsultaPendencia::create([
        'user_id' => $pedido->user_id, 'referencia_id' => $lote->id, 'tipo' => App\Models\ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'fonte' => 'certidao_tjms', 'alvo_tipo' => $pedido->alvo_tipo, 'alvo_id' => $pedido->alvo_id,
        'status' => App\Models\ConsultaPendencia::STATUS_AGUARDANDO, 'valor_retido' => 0,
    ]);
    expect(relJobRodar($pedido)->etapa)->toBe('principal');
    $pendencia->update(['status' => App\Models\ConsultaPendencia::STATUS_ESTORNADA]);
    expect(relJobRodar($pedido)->etapa)->toBe('processos');
});

// Protesto: o resumo sem datas (R$ 0,28) roda sempre; a consulta com datas (R$ 1,80) só quando ele
// dá positivo — nada consta é cobrado pela Sollos (2026-10-07).
it('busca as datas do protesto só quando o resumo deu positivo', function (string $status, bool $busca) {
    $pedido = relJobPedido([
        'etapa' => 'processos',
        'composicao' => ['principal' => ['SP' => ['protestos_resumo', 'certidao_tjsp_civel']]],
        'dados_identificacao' => ['uf' => 'SP'],
    ]);
    relJobLote($pedido, 'principal', [
        'protestos_resumo' => ['status' => $status, 'nada_consta' => $status === 'Negativa', 'total_titulos' => $status === 'Positiva' ? 7 : 0],
        'certidao_tjsp_civel' => ['status' => 'Negativa'],
    ]);

    $pedido = relJobRodar($pedido);
    $pedidas = array_merge(...array_values($pedido->composicao['processos'] ?: [[]]));

    expect(in_array('protestos', $pedidas, true))->toBe($busca);
})->with([
    'positivo busca as datas' => ['Positiva', true],
    'nada consta não busca' => ['Negativa', false],
]);

// Trilha do passo 4: o motivo de cada abertura é gravado junto do mapa de processos.
it('grava por que a etapa de processos abriu cada UF', function () {
    // O TRF4 do PR fica fora de `todasAsChavesDoR1()`; aqui ele precisa contar como disponível.
    $composicao = app(ComposicaoEssencial::class)->comDisponiveis(array_merge(todasAsChavesDoR1(), config('relatorios.trf_processos.PR')));
    app()->instance(ComposicaoEssencial::class, $composicao);
    $pedido = relJobPedido([
        'etapa' => 'processos',
        'ufs' => ['SP', 'PR'],
        'composicao' => ['principal' => [
            'SP' => ['certidao_tjsp_civel', 'certidao_tjsp_falencias', 'certidao_trf', 'protestos_resumo'],
        ]],
        'dados_identificacao' => ['uf' => 'SP'],
    ]);
    relJobLote($pedido, 'principal', [
        'certidao_tjsp_civel' => ['status' => 'Positiva'],
        'certidao_tjsp_falencias' => ['status' => 'Negativa'],
        'certidao_trf' => ['status' => 'Positiva'],
        'protestos_resumo' => ['status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => 2],
    ]);

    $motivo = relJobRodar($pedido)->composicao['processos_motivo'];

    expect($motivo)
        ->toContain(['uf' => 'SP', 'tipo' => 'certidao', 'fontes' => ['certidao_tjsp_civel'], 'situacoes' => ['positiva']])
        ->toContain(['uf' => 'PR', 'tipo' => 'sem_certidao'])
        ->toContain(['uf' => null, 'tipo' => 'federal', 'fontes' => ['certidao_trf'], 'situacoes' => ['positiva']])
        ->toContain(['uf' => 'SP', 'tipo' => 'protestos', 'fontes' => ['protestos_resumo'], 'situacoes' => ['positiva']])
        ->toHaveCount(4);
});

it('grava motivo vazio quando todas as certidões saem negativas', function () {
    $pedido = relJobPedido([
        'etapa' => 'processos',
        'composicao' => ['principal' => ['SP' => ['certidao_tjsp_civel', 'certidao_tjsp_falencias']]],
        'dados_identificacao' => ['uf' => 'SP'],
    ]);
    relJobLote($pedido, 'principal', [
        'certidao_tjsp_civel' => ['status' => 'Negativa'],
        'certidao_tjsp_falencias' => ['status' => 'Negativa'],
    ]);

    expect(relJobRodar($pedido)->composicao['processos_motivo'])->toBe([]);
});
