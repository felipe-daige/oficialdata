<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\RedeOficialPresenter;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\CoberturaRelatorio;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\Conhecer\CadeiaSocietaria;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;
use App\Services\Relatorios\Conhecer\ListasConhecer;
use App\Services\Relatorios\LeituraRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\Relatorios\TrilhaRelatorio;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * As etapas do Conhecer depois da identificação. Lotes simulados; as listas e a cadeia são dublês
 * porque o banco `rfb` do contêiner de teste é o de PRODUÇÃO e a ficha cadastral vai à rede.
 */
function cexPedido(array $extra = [], array $opcoes = []): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, 100);
    $tipo = $extra['tipo_pessoa'] ?? 'PJ';
    $doc = $tipo === 'PJ' ? '00000000000191' : '52998224725';
    $alvo = app(AlvoRelatorio::class)->resolver($user, $doc, $tipo, null, 'Análise de risco de contrato.');

    return RelatorioPedido::create(array_replace_recursive([
        'user_id' => $user->id, 'documento' => $doc, 'tipo_pessoa' => $tipo, 'tipo' => 'essencial', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco de contrato.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 39,
        'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'],
        'dados_identificacao' => ['nome' => $tipo === 'PJ' ? 'ALFA COMERCIO LTDA' : 'FULANO DE TAL', 'uf' => 'SP',
            'situacao' => $tipo === 'PJ' ? 'ATIVA' : 'REGULAR', 'nascimento_confirmado' => true],
        'composicao' => ['opcoes' => $opcoes + ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => false]],
    ], $extra));
}

function cexRodar(RelatorioPedido $pedido): RelatorioPedido
{
    app()->call([new GerarRelatorioJob($pedido->id), 'handle']);

    return $pedido->fresh();
}

/** Lote fechado com o resultado dado, registrado na etapa. */
function cexLote(RelatorioPedido $pedido, string $etapa, array $dados): ConsultaLote
{
    $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => []]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id,
        'participante_id' => $pedido->alvo_tipo === 'participante' ? $pedido->alvo_id : null,
        'cliente_id' => $pedido->alvo_tipo === 'cliente' ? $pedido->alvo_id : null,
        'alvo_tipo' => $pedido->alvo_tipo, 'resultado_dados' => $dados, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now()]);
    $lotes = (array) $pedido->lotes;
    $lotes[$etapa][] = $lote->id;
    $pedido->update(['lotes' => $lotes]);

    return $lote;
}

function cexFechar(RelatorioPedido $pedido): void
{
    ConsultaLote::whereIn('id', $pedido->todosLotes())->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
}

/** Listas que respondem sem achado e cadeia fechada. */
function cexBuscasLocais(?Closure $listas = null, ?Closure $cadeia = null): void
{
    $l = Mockery::mock(ListasConhecer::class);
    if ($listas !== null) {
        $listas($l);
    } else {
        $l->shouldReceive('doAlvo')->once()->andReturn(['ue_sancoes' => ['status' => 'Negativa', 'nada_consta' => true],
            'uk_sancoes' => ['status' => 'Negativa', 'nada_consta' => true], 'pep_cgu' => ['status' => 'Negativa', 'nada_consta' => true]]);
        $l->shouldReceive('dosSocios')->andReturn(['achados' => [], 'sem_resposta' => [], 'nao_procurados' => []]);
        $l->shouldReceive('versoes')->andReturn(['pep' => '2026-11', 'ofac' => '2026-12-20']);
    }
    app()->instance(ListasConhecer::class, $l);

    $c = Mockery::mock(CadeiaSocietaria::class);
    if ($cadeia !== null) {
        $cadeia($c);
    } else {
        $c->shouldReceive('montar')->andReturn(['pessoas' => [['nome' => 'MARIA SOUZA', 'tipo' => 'PF', 'mascara' => '***.456.789-**',
            'qualificacao' => 'Sócio-Administrador', 'entrada' => '2016-03-01', 'caminho' => ['ALFA COMERCIO LTDA'], 'nivel' => 1]],
            'empresas' => [], 'completa' => true, 'motivo' => null, 'cortada' => false, 'consultado_em' => now()->toIso8601String()]);
    }
    app()->instance(CadeiaSocietaria::class, $c);
}

/** Pedido com crédito, pronto e com a promessa de cobertura: só o bloco de crédito e um que respondeu. */
function cexComCredito(array $credito, float $cobrado, float $bruto = 54.0, string $tipo = 'PJ', array $comp = []): RelatorioPedido
{
    $chave = $tipo === 'PJ' ? 'credito_score_pj' : 'credito_score_pf';
    $doc = $tipo === 'PJ' ? '00000000000191' : '52998224725';
    $pedido = cexPedido(['tipo_pessoa' => $tipo, 'status' => RelatorioPedido::STATUS_PRONTO, 'preco_cobrado' => $cobrado,
        'composicao' => array_replace_recursive(['preco' => ['total' => $cobrado, 'bruto' => $bruto],
            'cobertura_prometida' => ['versao' => 1, 'blocos' => [
                ['id' => $doc.'|divida|', 'documento' => $doc, 'rotulo' => 'Dívidas', 'fontes' => ['pgfn_devedores']],
                ['id' => $doc.'|credito|', 'documento' => $doc, 'rotulo' => 'Crédito', 'fontes' => $tipo === 'PJ' ? [$chave] : [$chave, 'renda_presumida']],
            ]]], $comp)], ['credito' => true]);
    cexLote($pedido, 'principal', ['pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true]] + $credito);

    return $pedido->fresh();
}

function cexSaldo(RelatorioPedido $pedido): float
{
    return round(app(SaldoService::class)->getBalance(User::find($pedido->user_id)), 2);
}

beforeEach(function () {
    Bus::fake();
    Storage::fake('local');
    config()->set('services.gemini.key', '');
    config()->set('relatorios.conhecer.precos', ['base' => 39.00, 'credito' => 15.00]);
    $mapas = [...array_column(config('relatorios.tj'), 'processos'), ...array_values(config('relatorios.trf_processos')),
        ...array_values(config('relatorios.imovel.vigia.processos')), ...array_values(config('relatorios.imovel.vigia.trf_processos'))];
    $this->noAr = array_values(array_unique(array_merge(['cadastro', 'investigativa_cpf', 'participacao_societaria', 'pgfn_devedores',
        'cadin_nacional', 'cndt', 'ceis', 'cnep', 'cepim', 'leniencia', 'improbidade', 'ceaf', 'tcu_cnp', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado',
        'tcu_contas_irregulares', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks'], ...$mapas)));
    // Instância nova a cada resolução, como em produção: `indisponiveis` é acumulado nela.
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class, [app(\App\Services\Consultas\FonteRegistry::class)])->makePartial();
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    app()->bind(ComposicaoEssencial::class, fn () => (new ComposicaoEssencial($catalogo))->comDisponiveis($this->noAr));
});

it('abre um lote principal com a composição do Conhecer e dois de processos no Brasil todo, sem depender de certidão', function () {
    cexBuscasLocais();
    $c = app(ComposicaoConhecer::class);
    $pedido = cexRodar(cexPedido());

    expect($pedido->lotesDa('principal'))->toHaveCount(1)
        ->and($pedido->composicao['principal'])->toBe(['SP' => $c->principal('PJ', false)])
        ->and($pedido->etapa)->toBe('principal');

    cexFechar($pedido);
    $pedido = cexRodar($pedido);
    expect($pedido->etapa)->toBe('processos');
    $pedido = cexRodar($pedido);

    $lotes = ConsultaLote::whereIn('id', $pedido->lotesDa('processos'))->get();
    expect($lotes)->toHaveCount(2)
        ->and($pedido->composicao['processos'])->toBe(['BR' => $c->processos('SP', 'PJ')])
        ->and($pedido->composicao['fora_do_alcance'])->not->toBeEmpty()
        // Dívidas, sanções e sócios já estão prontos enquanto os tribunais respondem.
        ->and($pedido->composicao)->toHaveKeys(['listas', 'listas_socios', 'cadeia'])
        ->and($lotes->pluck('resultado_resumo.teto_custo')->unique()->all())->toEqual([3]);
    // Um tribunal que estoura não pode deixar o lote aberto para sempre: a cadeia fecha no erro também.
    Bus::assertBatched(fn ($b) => str_contains($b->name, '-processos-') && $b->queue() === 'api-busca' && $b->catchCallbacks() !== []);
});

it('com dois pedidos procurando processos, o terceiro espera sem abrir lote e entra quando um termina', function () {
    cexBuscasLocais();
    $ocupados = collect([1, 2])->map(function () {
        $outro = cexPedido(['etapa' => 'processos', 'composicao' => ['processos' => ['BR' => ['tjsp_esaj_primeiro_grau']], 'processos_lotes' => [['tjsp_esaj_primeiro_grau']]]]);
        cexLote($outro, 'processos', [])->update(['status' => ConsultaLote::STATUS_PROCESSANDO]);

        return $outro->fresh();
    });
    $pedido = cexRodar(cexPedido(['etapa' => 'processos']));
    expect($pedido->lotesDa('processos'))->toBe([])->and($pedido->etapa)->toBe('processos')->and($pedido->status)->toBe('processando');

    cexFechar($ocupados[0]);
    expect(cexRodar($pedido)->lotesDa('processos'))->toHaveCount(2);
});

it('job morto entre os dois lotes de processos retoma do segundo', function () {
    cexBuscasLocais();
    $pedido = cexPedido(['etapa' => 'processos', 'composicao' => ['processos' => ['BR' => ['tjsp_esaj_primeiro_grau', 'tjmg_pje_primeiro_grau']],
        'processos_lotes' => [['tjsp_esaj_primeiro_grau'], ['tjmg_pje_primeiro_grau']]]]);
    $primeiro = cexLote($pedido, 'processos', []);

    $pedido = cexRodar($pedido->fresh());
    expect($pedido->lotesDa('processos'))->toHaveCount(2)->and($pedido->lotesDa('processos')[0])->toBe($primeiro->id)->and($pedido->etapa)->toBe('processos');
});

it('pedido aberto antes do Brasil todo termina com os tribunais que já tinha', function () {
    cexBuscasLocais();
    $pedido = cexRodar(cexPedido(['etapa' => 'processos', 'composicao' => ['processos' => ['SP' => ['tjsp_esaj_primeiro_grau', 'trf3_pje_primeiro_grau']]]]));

    expect($pedido->lotesDa('processos'))->toHaveCount(1)->and($pedido->composicao['processos'])->toBe(['SP' => ['tjsp_esaj_primeiro_grau', 'trf3_pje_primeiro_grau']]);
    cexFechar($pedido);
    expect(cexRodar($pedido)->etapa)->toBe('montagem');
});

it('avisa por e-mail quem pediu o Conhecer, e só ele', function (string $modelo, int $avisos) {
    Illuminate\Support\Facades\Notification::fake();
    $pedido = cexPedido(['etapa' => 'montagem', 'composicao' => ['principal' => ['SP' => ['cndt']], 'processos' => []]], ['modelo' => $modelo]);
    cexLote($pedido, 'principal', ['razao_social' => 'ALFA COMERCIO LTDA', 'cndt' => ['status' => 'Negativa']]);
    app(MontarRelatorio::class)->gerar($pedido->fresh());

    Illuminate\Support\Facades\Notification::assertSentTimes(App\Notifications\RelatorioProntoNotification::class, $avisos);
    if ($avisos) {
        $email = (string) (new App\Notifications\RelatorioProntoNotification($pedido->fresh()))->toMail($pedido->user)->render();
        expect($email)->toContain("/app/relatorios/{$pedido->id}/resultado", 'Conhecer Empresa')->not->toContain('00000000000191', '—');
    }
})->with([['conhecer', 1], ['outro', 0]]);

it('retomar o job não abre lote repetido', function () {
    cexBuscasLocais();
    $pedido = cexRodar(cexRodar(cexPedido()));
    expect($pedido->lotesDa('principal'))->toHaveCount(1);

    cexFechar($pedido);
    $pedido = cexRodar(cexRodar(cexRodar($pedido)));
    expect($pedido->lotesDa('processos'))->toHaveCount(2)
        ->and(ConsultaLote::count())->toBe(3)
        ->and((float) ConsultaLote::sum('creditos_cobrados'))->toBe(0.0);
});

it('CPF sem data confirmada e com a Receita fora do ar segue, sem pedir a data', function () {
    $pedido = cexPedido(['tipo_pessoa' => 'PF', 'etapa' => 'identificacao', 'dados_identificacao' => null]);
    $pedido->update(['dados_identificacao' => null]);
    cexLote($pedido, 'identificacao', ['investigativa_cpf' => ['nome' => 'FULANO DE TAL', 'nascimento' => '']]);

    $pedido = cexRodar($pedido);

    expect($pedido->status)->toBe('processando')->and($pedido->etapa)->toBe('principal')
        ->and($pedido->dados_identificacao['nascimento_confirmado'])->toBeFalse()
        ->and($pedido->dados_identificacao['uf'])->toBe('SP');
});

it('Receita fora do ar com a data conhecida não diz que falta a data', function () {
    cexBuscasLocais();
    $this->noAr = array_values(array_diff($this->noAr, ['cadastro_pf']));
    $pedido = cexPedido(['tipo_pessoa' => 'PF', 'etapa' => 'identificacao']);
    $pedido->update(['dados_identificacao' => null]);
    cexLote($pedido, 'identificacao', ['investigativa_cpf' => ['nome' => 'FULANO DE TAL', 'nascimento' => '07/08/1980']]);
    $pedido = cexRodar($pedido);
    expect($pedido->dados_identificacao['nascimento_iso'])->toBe('1980-08-07')->and($pedido->dados_identificacao)->not->toHaveKey('confirmacoes');

    // Principal, processos e montagem: até o fim pelo job, sem escrever nada na composição.
    foreach (range(1, 6) as $_) {
        if ($pedido->status === 'pronto') {
            break;
        }
        cexFechar($pedido);
        $pedido = cexRodar($pedido);
    }
    $r = app(\App\Services\Relatorios\Conhecer\ResultadoConhecer::class)->montar($pedido);

    expect($pedido->status)->toBe('pronto')
        ->and(collect($r['fontes'])->firstWhere('chave', 'cadastro_pf'))->toMatchArray(['rotulo' => 'Não Consultado', 'motivo' => 'A fonte estava fora do ar no momento do pedido.'])
        ->and($r['resposta']['codigo'])->toBe('falta');
});

it('CPF que nem a base privada conhece também segue', function () {
    $pedido = cexPedido(['tipo_pessoa' => 'PF', 'etapa' => 'identificacao']);
    $pedido->update(['dados_identificacao' => null]);
    cexLote($pedido, 'identificacao', ['_fontes_erro' => ['investigativa_cpf' => ['status' => 'fatal']]]);

    expect(cexRodar($pedido)->etapa)->toBe('principal');
});

it('pessoa sem UF conhecida também procura no Brasil todo', function () {
    cexBuscasLocais();
    $pedido = cexPedido(['tipo_pessoa' => 'PF', 'dados_identificacao' => ['uf' => null]]);
    $pedido->update(['ufs' => []]);
    $pedido = cexRodar($pedido);
    expect($pedido->lotesDa('principal'))->toHaveCount(1);

    cexFechar($pedido);
    $pedido = cexRodar(cexRodar($pedido));

    expect($pedido->lotesDa('processos'))->toHaveCount(2)->and($pedido->composicao['processos']['BR'])->toContain('tjsp_esaj_primeiro_grau');
});

it('a montagem grava as buscas locais uma vez, usa a resposta do Conhecer e não chama a leitura por IA', function () {
    cexBuscasLocais();
    $leitura = Mockery::mock(LeituraRelatorio::class);
    $leitura->shouldNotReceive('escrever');
    app()->instance(LeituraRelatorio::class, $leitura);
    $pedido = cexPedido(['etapa' => 'montagem', 'composicao' => ['principal' => ['SP' => ['cndt']], 'processos' => []]]);
    // O R1 daria amarelo por outro motivo; aqui o que vale é a falta da CNDT.
    cexLote($pedido, 'principal', ['razao_social' => 'ALFA COMERCIO LTDA', 'situacao_cadastral' => 'ATIVA', 'qsa' => [],
        '_fontes_erro' => ['cndt' => ['status' => 'fatal']]]);

    $pedido = cexRodar($pedido);

    expect($pedido->status)->toBe('pronto')
        ->and($pedido->semaforo)->toBe('amarelo')
        ->and($pedido->achados['resposta'])->toBe('falta')
        ->and($pedido->achados['rotulo'])->toBe('Falta Resposta')
        ->and(array_column($pedido->achados['motivos'], 'chave'))->toContain('cndt')
        ->and($pedido->leitura_ia)->toBe('')
        ->and($pedido->composicao)->toHaveKeys(['listas', 'listas_socios', 'listas_versoes', 'cadeia']);
    Storage::disk('local')->assertExists($pedido->arquivo_path);
});

it('retomar na montagem não refaz a busca local já gravada', function () {
    // `once()` em doAlvo e montar: a segunda ida falha o teste.
    cexBuscasLocais(cadeia: fn ($c) => $c->shouldReceive('montar')->once()->andReturn(['pessoas' => [], 'empresas' => [], 'completa' => false,
        'motivo' => 'A Receita não informa sócios desta empresa', 'cortada' => false, 'consultado_em' => now()->toIso8601String()]));
    $montar = Mockery::mock(MontarRelatorio::class);
    $montar->shouldReceive('gerar')->twice();
    app()->instance(MontarRelatorio::class, $montar);
    $pedido = cexPedido(['etapa' => 'montagem', 'composicao' => ['principal' => ['SP' => ['cndt']], 'processos' => []]]);
    cexLote($pedido, 'principal', ['cndt' => ['status' => 'Negativa']]);

    $antes = cexRodar($pedido)->composicao;

    expect(cexRodar($pedido)->composicao)->toEqual($antes);
});

it('os sócios vão para as listas com a máscara, e a sócia empresa como empresa', function () {
    $recebido = null;
    cexBuscasLocais(function ($l) use (&$recebido) {
        $l->shouldReceive('doAlvo')->andReturn([]);
        $l->shouldReceive('versoes')->andReturn([]);
        $l->shouldReceive('dosSocios')->once()->andReturnUsing(function (array $p) use (&$recebido) {
            $recebido = $p;

            return ['achados' => [], 'sem_resposta' => [], 'nao_procurados' => []];
        });
    }, fn ($c) => $c->shouldReceive('montar')->andReturn([
        'pessoas' => [['nome' => 'MARIA SOUZA', 'tipo' => 'PF', 'mascara' => '***.456.789-**', 'qualificacao' => null, 'entrada' => null, 'caminho' => [], 'nivel' => 2]],
        'empresas' => [['cnpj' => '11222333000181', 'nome' => 'BETA HOLDING LTDA', 'nivel' => 1, 'situacao' => 'ATIVA']],
        'completa' => true, 'motivo' => null, 'cortada' => false, 'consultado_em' => now()->toIso8601String()]));
    app()->instance(MontarRelatorio::class, tap(Mockery::mock(MontarRelatorio::class), fn ($m) => $m->shouldReceive('gerar')));

    cexRodar(cexPedido(['etapa' => 'montagem']));

    expect($recebido)->toBe([['nome' => 'MARIA SOUZA', 'mascara' => '***.456.789-**', 'tipo' => 'PF'],
        ['nome' => 'BETA HOLDING LTDA', 'mascara' => null, 'tipo' => 'PJ']]);
});

it('exceção na cadeia ou nas listas não para o relatório nem sai como limpa', function () {
    Exceptions::fake();
    cexBuscasLocais(function ($l) {
        foreach (['doAlvo', 'dosSocios', 'versoes'] as $m) {
            $l->shouldReceive($m)->andThrow(new RuntimeException('caiu'));
        }
    }, fn ($c) => $c->shouldReceive('montar')->once()->andThrow(new RuntimeException('caiu')));
    $pedido = cexPedido(['etapa' => 'montagem', 'composicao' => ['principal' => ['SP' => ['cndt']], 'processos' => []]]);
    cexLote($pedido, 'principal', ['razao_social' => 'ALFA COMERCIO LTDA', 'situacao_cadastral' => 'ATIVA', 'cndt' => ['status' => 'Negativa']]);

    $pedido = cexRodar($pedido);
    $partes = collect(app(\App\Services\Relatorios\Conhecer\ResultadoConhecer::class)->montar($pedido)['partes'])->keyBy('chave');

    expect($pedido->status)->toBe('pronto')->and($pedido->semaforo)->not->toBe('verde')
        ->and($pedido->composicao['cadeia']['completa'])->toBeFalse()
        ->and($pedido->composicao['listas_socios']['sem_resposta'])->toBe(['pep', 'ofac', 'onu', 'ue', 'uk'])
        ->and($partes['vinculos'])->toMatchArray(['tom' => 'sem', 'resposta' => 'Sem Resposta'])
        ->and($partes['integridade']['tom'])->toBe('sem');
    Exceptions::assertReported(RuntimeException::class);
});

it('o R1 continua na máquina dele', function () {
    $pedido = cexPedido(['composicao' => ['opcoes' => ['modelo' => null]]]);
    $this->mock(\App\Services\Relatorios\Conhecer\ExecutarRelatorioConhecer::class)->shouldNotReceive('executar');
    $pedido = cexRodar($pedido);

    expect($pedido->composicao['principal']['SP'])->toContain('pgfn_devedores')
        ->and($pedido->composicao)->toHaveKey('ufs_sem_cobertura');
});

it('a trilha diz a parte de cada origem só no Conhecer', function (string $modelo, bool $tem) {
    $pedido = cexPedido(['composicao' => ['opcoes' => ['modelo' => $modelo]]]);
    $lote = cexLote($pedido, 'principal', ['cndt' => ['status' => 'Negativa']]);
    $presenter = Mockery::mock(RedeOficialPresenter::class);
    $presenter->shouldReceive('snapshot')->andReturn(['alvos' => [['fontes' => array_map(fn ($c) => ['chave' => $c, 'executada' => $c, 'nome' => $c,
        'sigla' => '', 'estado' => 'recebida', 'desfecho' => 'sucesso', 'label' => '', 'em' => null], ['cndt', 'fonte_que_nao_existe'])]]]);
    app()->instance(RedeOficialPresenter::class, $presenter);

    $origens = app(TrilhaRelatorio::class)->calcular($pedido->fresh())['etapas'][1]['origens'];

    $tem ? expect(array_column($origens, 'parte'))->toBe(['trabalhista', null]) : expect($origens[0])->not->toHaveKey('parte');
})->with([['conhecer', true], ['outro', false]]);

// ── Crédito pedido e não entregue ───────────────────────────────────────────────────────────────

it('score sem resposta devolve o crédito, com a cobertura já descontada, e uma vez só', function () {
    // Dois blocos, um ausente: a cobertura devolve 54 / 2 = 27, que já passa dos R$ 15 do crédito.
    $pedido = cexComCredito(['_fontes_erro' => ['credito_score_pj' => ['status' => 'fatal']]], 54);
    app(CoberturaRelatorio::class)->compensar($pedido);
    app(CoberturaRelatorio::class)->compensar($pedido->fresh());
    expect(cexSaldo($pedido))->toBe(127.0)->and($pedido->fresh()->composicao['estornos_parciais'])->toBe(['cobertura' => 27]);
});

it('devolve a diferença quando a cobertura devolveu menos que o crédito, uma vez só', function () {
    $doc = '00000000000191';
    $blocos = array_map(fn ($i) => ['id' => $doc.'|b'.$i.'|', 'documento' => $doc, 'rotulo' => 'B', 'fontes' => ['pgfn_devedores']], range(1, 8));
    $pedido = cexComCredito([], 54);
    $comp = $pedido->composicao;
    $comp['cobertura_prometida']['blocos'] = [...$blocos, $comp['cobertura_prometida']['blocos'][1]];
    $pedido->update(['composicao' => $comp]);

    // Nove blocos, um ausente: cobertura 54 / 9 = 6. Faltam 9 para os 15 pagos pelo crédito.
    foreach (range(1, 3) as $_) {
        app(CoberturaRelatorio::class)->compensar($pedido->fresh());
    }

    expect(cexSaldo($pedido))->toBe(115.0)
        ->and($pedido->fresh()->devolvido())->toBe(15.0)
        ->and($pedido->fresh()->composicao['estornos_parciais'])->toEqual(['cobertura' => 6, 'credito' => 9]);
});

it('o crédito volta pelo que foi pago depois do desconto do plano', function () {
    // PF: a renda respondeu, então a cobertura não devolve o bloco. 27 * 15 / 54 = 7,50.
    $pedido = cexComCredito(['renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false]], 27, tipo: 'PF');
    app(CoberturaRelatorio::class)->compensar($pedido);

    expect(cexSaldo($pedido))->toBe(107.5);
});

it('devolve pelo preço gravado no pedido, não pelo de hoje', function (array $preco, float $saldo) {
    config()->set('relatorios.conhecer.precos.credito', 27.00);
    $pedido = cexComCredito(['renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false]], 54, tipo: 'PF', comp: ['preco' => $preco]);
    app(CoberturaRelatorio::class)->compensar($pedido);

    expect(cexSaldo($pedido))->toBe($saldo);
})->with(['gravado' => [['credito' => 15.0], 115.0], 'pedido antigo' => [[], 127.0]]);

it('nunca devolve mais do que foi pago', function () {
    $pedido = cexComCredito(['renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false]], 54, tipo: 'PF',
        comp: ['estornos_parciais' => ['outro' => 50]]);
    app(CoberturaRelatorio::class)->compensar($pedido);

    expect(cexSaldo($pedido))->toBe(104.0)->and($pedido->fresh()->devolvido())->toBe(54.0);
});

it('score entregue não devolve nada', function (array $bloco) {
    $pedido = cexComCredito(['credito_score_pj' => $bloco, 'renda_presumida' => []], 54);
    $pedido->update(['composicao' => array_replace($pedido->composicao, ['cobertura_prometida' => ['versao' => 1,
        'blocos' => [$pedido->composicao['cobertura_prometida']['blocos'][0]]]])]);
    app(CoberturaRelatorio::class)->compensar($pedido);

    expect(cexSaldo($pedido))->toBe(100.0)->and($pedido->fresh()->composicao)->not->toHaveKey('estornos_parciais');
})->with([[['status' => 'Negativa', 'nada_consta' => true, 'score' => 700]], [['status' => 'Positiva', 'nada_consta' => false]],
    // O número do score chegou, só a lista de negativações não.
    [['status' => 'INDETERMINADO', 'score' => 512]]]);

it('pedido isento, gratuito ou sem crédito não recebe saldo', function (float $cobrado, array $comp) {
    $pedido = cexComCredito(['renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false]], $cobrado, tipo: 'PF', comp: $comp);
    app(CoberturaRelatorio::class)->compensar($pedido);

    expect(cexSaldo($pedido))->toBe(100.0);
})->with(['isento' => [54, ['isento' => true]], 'gratuito' => [0, []], 'sem crédito' => [39, ['opcoes' => ['credito' => false]]]]);

it('R1 com o score fora do ar não ganha a devolução do Conhecer', function () {
    $pedido = cexComCredito(['renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false]], 54, tipo: 'PF', comp: ['opcoes' => ['modelo' => null]]);
    app(CoberturaRelatorio::class)->compensar($pedido);

    expect(cexSaldo($pedido))->toBe(100.0);
});
