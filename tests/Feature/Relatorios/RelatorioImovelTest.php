<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ConferenciaVendedor;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\SemaforoImovel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md §9). Sem chamada paga:
 * catálogo, fonte de matrícula, leitor de IA e lotes são falsos.
 */

// CPF 529.982.247-25 e 111.444.777-35 e CNPJ 11.222.333/0001-81 têm DV válido.
const R2_CPF = '52998224725';
const R2_CPF2 = '11144477735';
const R2_CNPJ = '11222333000181';

if (! function_exists('r2Catalogo')) {
    function r2Catalogo(?array $disponiveis = null): void
    {
        $disponiveis ??= ['cnd_federal', 'cndt', 'certidao_trf', 'protestos_resumo', 'pgfn_devedores', 'ceis', 'tjsp_esaj_primeiro_grau',
            'geosampa_tombamento', 'geosampa_desapropriacao', 'geosampa_melhoramento_viario', 'geosampa_areas_contaminadas',
            'geosampa_imovel_notificado', 'pref_sp_valor_referencia', 'pref_sp_multas_unai'];
        $cat = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
        $cat->shouldReceive('aceitaTipo')->andReturn(true);
        $cat->shouldReceive('fonteDe')->andReturn(null);
        app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $cat);
    }

    /** Resultado com a matrícula arquivada no disco do dono (acervo). */
    function r2Acervo(User $dono): ConsultaResultado
    {
        $path = "comprovantes/{$dono->id}/2026/10/Registradores Matricula 555__".uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 matrícula '.uniqid());
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-'.uniqid()]);

        return ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path,
                'matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']],
            'consultado_em' => now(),
        ]);
    }

    function r2Leitor(string $status, ?array $leitura = null): void
    {
        $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
        $leitor->shouldReceive('ler')->andReturn(['status' => $status, 'leitura' => $leitura, 'recusados' => 0,
            'motivo' => $status === 'concluida' ? null : 'Ilegível.', 'medicao' => ['modelo' => 't', 'tokens_entrada' => 1, 'tokens_saida' => 1, 'custo_reais' => 0.01, 'segundos' => 1]]);
        app()->instance(LeituraMatricula::class, $leitor);
    }

    /** Lotes falsos: criam o registro e não chamam o motor. */
    function r2Lotes(): void
    {
        $lotes = Mockery::mock(LoteRelatorio::class);
        $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) {
            $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-l-'.uniqid(), 'fontes_selecionadas' => $fontes]);
            $l = (array) $pedido->lotes;
            $l[$etapa][] = $lote->id;
            $pedido->update(['lotes' => $l]);

            return $lote;
        });
        $lotes->shouldReceive('fechados')->andReturn(true);
        app()->instance(LoteRelatorio::class, $lotes);
    }

    function r2Dados(array $sobrepor = []): array
    {
        return array_replace(['vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], 'aceite' => 1], $sobrepor);
    }
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('relatorios.imovel.liberado_para', 'admin');
    r2Catalogo();
});

// ── Conferência vendedor × matrícula ──────────────────────────────────────────────────────────

it('confere por CPF, por nome completo, e nunca por nome parecido', function () {
    $c = new ConferenciaVendedor;

    expect($c->conferir([['documento' => R2_CPF, 'nome' => 'QUALQUER']], [['nome' => 'MARIA', 'documento' => R2_CPF]])['vendedores'][0]['resultado'])->toBe('confere')
        ->and($c->conferir([['documento' => R2_CPF, 'nome' => 'José da Silva']], [['nome' => 'JOSE DA SILVA', 'documento' => null]])['vendedores'][0])->toMatchArray(['resultado' => 'confere', 'por' => 'nome'])
        ->and($c->conferir([['documento' => R2_CPF, 'nome' => 'JOSE DA SILVA']], [['nome' => 'JOSE SILVA', 'documento' => null]])['vendedores'][0]['resultado'])->toBe('nao_confere')
        ->and($c->conferir([['documento' => R2_CPF, 'nome' => 'JOSE']], [])['vendedores'][0]['resultado'])->toBe('nao_verificavel');
});

it('nome que difere em até 2 letras e sem documento não acusa: fica não verificável', function () {
    $r = (new ConferenciaVendedor)->conferir([['documento' => R2_CPF, 'nome' => 'JOSENI APARECIDA DA SILVA']], [['nome' => 'JOSELI APARECIDA DA SILVA', 'documento' => null]]);

    expect($r['vendedores'][0])->toMatchArray(['resultado' => 'nao_verificavel', 'por' => 'nome_parecido']);
});

it('dono atual com documento não informado como vendedor vira alerta', function () {
    $r = (new ConferenciaVendedor)->conferir([['documento' => R2_CPF, 'nome' => 'MARIA']], [
        ['nome' => 'MARIA', 'documento' => R2_CPF], ['nome' => 'JOAO CONJUGE', 'documento' => R2_CPF2],
    ]);

    expect($r['nao_informados'])->toBe([['documento' => R2_CPF2, 'nome' => 'JOAO CONJUGE']]);
});

// ── Semáforo ─────────────────────────────────────────────────────────────────────────────────

it('cada gatilho vermelho acende sozinho', function (array $f) {
    expect((new SemaforoImovel)->avaliar(['leitura_status' => 'concluida'] + $f)['cor'])->toBe('vermelho');
})->with([
    'vendedor não confere' => [['conferencia' => ['vendedores' => [['nome' => 'X', 'resultado' => 'nao_confere']], 'nao_informados' => []]]],
    'penhora' => [['onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'Av.3']]]],
    'indisponibilidade' => [['onus_vigentes' => [['tipo' => 'indisponibilidade', 'ato' => 'Av.4']]]],
    'inalienabilidade' => [['onus_vigentes' => [['tipo' => 'inalienabilidade', 'ato' => 'R.2']]]],
    'tombamento' => [['prefeitura' => [['chave' => 'geosampa_tombamento', 'situacao' => 'positiva']]]],
    'desapropriação' => [['prefeitura' => [['chave' => 'geosampa_desapropriacao', 'situacao' => 'positiva']]]],
    'vendedor vermelho no R1' => [['vendedores_cor' => [['nome' => 'X', 'cor' => 'vermelho']]]],
]);

it('cada gatilho amarelo acende sozinho', function (array $f) {
    expect((new SemaforoImovel)->avaliar($f + ['leitura_status' => 'concluida'])['cor'])->toBe('amarelo');
})->with([
    'hipoteca' => [['onus_vigentes' => [['tipo' => 'hipoteca', 'ato' => 'R.5']]]],
    'alienação fiduciária' => [['onus_vigentes' => [['tipo' => 'alienacao_fiduciaria', 'ato' => 'R.6']]]],
    'usufruto' => [['onus_vigentes' => [['tipo' => 'usufruto', 'ato' => 'R.7']]]],
    'vendedor não verificável' => [['conferencia' => ['vendedores' => [['nome' => 'X', 'resultado' => 'nao_verificavel']], 'nao_informados' => []]]],
    'dono não informado' => [['conferencia' => ['vendedores' => [], 'nao_informados' => [['nome' => 'Y', 'documento' => R2_CPF2]]]]],
    'ação anterior à venda' => [['donos_acao_anterior' => [['nome' => 'Z']]]],
    'área contaminada' => [['prefeitura' => [['chave' => 'geosampa_areas_contaminadas', 'situacao' => 'positiva']]]],
    'leitura ilegível' => [['leitura_status' => 'ilegivel']],
    'campos recusados' => [['recusados' => 2]],
    'vendedor amarelo no R1' => [['vendedores_cor' => [['nome' => 'X', 'cor' => 'amarelo']]]],
    'fonte sem resposta' => [['sem_resposta' => ['CNDT']]],
    'IPTU com débito' => [['prefeitura' => [['chave' => 'cnd_imovel_municipal', 'situacao' => 'positiva']]]],
    'inscrição do IPTU não encontrada' => [['prefeitura' => [['chave' => 'cnd_imovel_municipal', 'situacao' => 'nao_encontrada']]]],
]);

it('IPTU não encontrado diz para conferir a inscrição; IPTU negativo não acende nada', function () {
    $nao = (new SemaforoImovel)->avaliar(['leitura_status' => 'concluida', 'prefeitura' => [['chave' => 'cnd_imovel_municipal', 'situacao' => 'nao_encontrada']]]);
    $neg = (new SemaforoImovel)->avaliar(['leitura_status' => 'concluida', 'prefeitura' => [['chave' => 'cnd_imovel_municipal', 'situacao' => 'negativa']]]);

    expect(collect($nao['gatilhos'])->pluck('texto')->implode(' '))->toContain('inscrição do IPTU não encontrada')
        ->and($neg['cor'])->toBe('verde');
});

it('tudo limpo é verde, e o verde não diz "livre"', function () {
    $r = (new SemaforoImovel)->avaliar(['leitura_status' => 'concluida', 'conferencia' => ['vendedores' => [['nome' => 'X', 'resultado' => 'confere']], 'nao_informados' => []]]);

    expect($r['cor'])->toBe('verde')->and(mb_strtolower($r['texto']))->not->toContain('livre')
        ->and(mb_strtolower(app(App\Services\Relatorios\LeituraRelatorio::class)->porRegraImovel(['semaforo' => $r])))->not->toContain('livre');
});

// ── Donos anteriores ─────────────────────────────────────────────────────────────────────────

it('donos anteriores: só os últimos 5 anos, no máximo 2, e CPF inválido não consulta', function () {
    $t = fn (string $data, string $doc, string $nome) => ['ato' => 'R.'.rand(1, 99), 'data' => $data, 'transmitentes' => [['nome' => $nome, 'documento' => $doc]]];
    $leitura = ['cadeia' => [
        $t('01/01/2019', R2_CNPJ, 'ANTIGA LTDA'),
        $t('01/01/2022', R2_CPF, 'PRIMEIRO'),
        $t('01/01/2023', R2_CPF2, 'SEGUNDO'),
        $t('01/01/2024', '12345678901', 'DV ERRADO'),
        $t('01/06/2024', R2_CNPJ, 'TERCEIRO LTDA'),
    ]];

    $r = app(ComposicaoImovel::class)->donosAnteriores($leitura, [], CarbonImmutable::create(2026, 10, 8));

    expect(array_column($r['consultar'], 'nome'))->toBe(['TERCEIRO LTDA', 'SEGUNDO'])
        ->and(array_column($r['sem_documento'], 'nome'))->toBe(['DV ERRADO']);
});

it('processo distribuído antes da transmissão é marcado; depois, não', function () {
    $montar = app(MontarRelatorioImovel::class);
    $metodo = new ReflectionMethod($montar, 'processos');
    $leitor = Mockery::mock(App\Services\Relatorios\LeitorResultados::class)->makePartial();
    $leitor->shouldReceive('registros')->andReturn([
        ['processo' => '0001', 'distribuicao' => '10/02/2020 às 10:00'],
        ['processo' => '0002', 'distribuicao' => '10/02/2023'],
    ]);
    $prop = new ReflectionProperty($montar, 'leitor');
    $prop->setValue($montar, $leitor);

    $r = $metodo->invoke($montar, ['x' => ['chave' => 'x', 'rotulo' => 'TJ', 'grupo' => 'processos']], [], '01/01/2022');

    expect(array_column($r, 'anterior_transmissao'))->toBe([true, false]);
});

// ── Prefeitura ───────────────────────────────────────────────────────────────────────────────

it('prefeitura: SP capital com SQL compõe as 7 fontes; outras cidades, nenhuma', function () {
    $c = app(ComposicaoImovel::class);

    expect($c->prefeitura('SP', 'São Paulo', '00112233445'))->toHaveCount(7)
        ->and($c->prefeitura('SP', 'Campinas', '00112233445'))->toBe([])
        ->and($c->prefeitura('MS', 'Campo Grande', '00112233445'))->toBe([])
        ->and($c->prefeitura('SP', 'São Paulo', null))->toBe([]);
});

// ── Vendedor ─────────────────────────────────────────────────────────────────────────────────

it('vendedor PF leva estadual, criminal federal e CEAT no lote da UF do imóvel; PJ não muda', function () {
    r2Catalogo(['cnd_federal', 'cndt', 'certidao_trf', 'cnd_estadual', 'certidao_trf_criminal', 'ceat_trt', 'crf_fgts']);
    $c = app(ComposicaoImovel::class);

    $pf = $c->vendedor('PF', 'ES', 'MG');
    $pj = $c->vendedor('PJ', 'ES');

    expect($pf['ES'])->toContain('cnd_federal', 'cnd_estadual', 'certidao_trf_criminal', 'ceat_trt')
        ->and($pf['MG'] ?? [])->not->toContain('cnd_estadual')
        ->and($pj['ES'])->toContain('cnd_estadual', 'ceat_trt')
        ->and($pj['ES'])->not->toContain('certidao_trf_criminal');
});

it('extra do vendedor fora do ar some sem quebrar', function () {
    $pf = app(ComposicaoImovel::class)->vendedor('PF', 'ES');

    expect($pf['ES'])->toContain('cnd_federal')
        ->and($pf['ES'])->not->toContain('cnd_estadual')
        ->and($pf['ES'])->not->toContain('certidao_trf_criminal')
        ->and($pf['ES'])->not->toContain('ceat_trt');
});

// ── Pedido e dinheiro ────────────────────────────────────────────────────────────────────────

it('matrícula do acervo não cobra emolumento e o débito é único', function () {
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $acervo = r2Acervo($dono);
    $dados = r2Dados(['acervo_resultado_id' => $acervo->id]);

    $p1 = app(PedidoRelatorioImovel::class)->abrir($dono, $dono, $dados);
    $p2 = app(PedidoRelatorioImovel::class)->abrir($dono, $dono, $dados);

    expect($p2->id)->toBe($p1->id)
        ->and((float) data_get($p1->composicao, 'preco.emolumento'))->toBe(0.0)
        ->and((float) $p1->preco_cobrado)->toBe(129.0)
        ->and((float) $dono->fresh()->credits)->toBe(371.0)
        ->and($p1->tipo)->toBe('imovel')
        ->and(data_get($p1->composicao, 'opcoes.imovel.matricula'))->toBe('555');
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
});

it('matrícula nova soma o emolumento cotado; venda bloqueada não debita', function () {
    Bus::fake([GerarRelatorioJob::class]);
    $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
    $fonte->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => 44.10]]);
    $fonte->shouldReceive('motivoVendaBloqueada')->andReturn(null, 'Esta matrícula já foi pedida nesta plataforma.');
    $original = app(FonteRegistry::class);
    $reg = Mockery::mock(FonteRegistry::class);
    $reg->shouldReceive('get')->andReturnUsing(fn ($c) => $c === 'registradores_matricula' ? $fonte : $original->get($c));
    app()->instance(FonteRegistry::class, $reg);

    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $imovel = ['imovel' => ['matricula' => '777', 'cartorio' => '2', 'municipio' => 'São Paulo', 'uf' => 'SP']];

    $orc = app(PedidoRelatorioImovel::class)->orcar($dono, r2Dados($imovel));
    expect($orc['preco']['total'])->toBe(173.1)->and($orc['preco']['emolumento'])->toBe(44.1);

    app(PedidoRelatorioImovel::class)->abrir($dono, $dono, r2Dados($imovel));
    $antes = (float) $dono->fresh()->credits;

    $outro = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    expect(fn () => app(PedidoRelatorioImovel::class)->abrir($outro, $outro, r2Dados($imovel)))
        ->toThrow(RuntimeException::class, 'já foi pedida');
    expect($antes)->toBe(326.9)->and((float) $outro->fresh()->credits)->toBe(500.0);
});

it('cartório sem cotação não abre pedido', function () {
    $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
    $fonte->shouldReceive('contextoPedido')->andReturn([]);
    $reg = Mockery::mock(FonteRegistry::class);
    $reg->shouldReceive('get')->andReturnUsing(fn ($c) => $c === 'registradores_matricula' ? $fonte : null);
    app()->instance(FonteRegistry::class, $reg);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    expect(fn () => app(PedidoRelatorioImovel::class)->orcar($dono, r2Dados(['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'X', 'uf' => 'MS']])))
        ->toThrow(RuntimeException::class, 'cotar');
});

it('matrícula que não chegou estorna o relatório inteiro', function () {
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_ERRO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-e']);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_ERRO,
        'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Cartório recusou'],
            '_fontes_meta' => ['registradores_matricula' => ['billable' => false, 'status' => 'fatal']]], 'consultado_em' => now()]);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO, 'etapa_iniciada_em' => now(),
        'preco_cobrado' => 173.10, 'lotes' => ['identificacao' => [$lote->id]],
        'composicao' => ['opcoes' => ['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'X', 'uf' => 'MS'], 'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'M']]]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);

    expect($pedido->fresh()->status)->toBe('falhou')->and((float) $dono->fresh()->credits)->toBe(173.1)
        ->and($pedido->fresh()->erro)->toContain('Cartório recusou');
});

it('leitura ilegível: o relatório segue, devolve R$ 14,90 e o total não devolve de novo', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Leitor('ilegivel');
    r2Lotes();
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $acervo = r2Acervo($dono);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 129,
        'composicao' => ['documento' => ['path' => LeituraMatriculaServiceDoc($acervo), 'resultado_id' => $acervo->id],
            'opcoes' => ['imovel' => ['matricula' => '555', 'uf' => 'MS', 'municipio' => 'Campo Grande'], 'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA']]]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->etapa)->toBe('processos')
        ->and((float) data_get($pedido->composicao, 'estornos_ufs.leitura'))->toBe(14.9)
        ->and((float) $dono->fresh()->credits)->toBe(14.9)
        ->and(MatriculaLeitura::first()->valor_cobrado)->toEqual('0.00')
        ->and(data_get($pedido->composicao, 'pessoas.0.papel'))->toBe('vendedor');

    app(App\Services\Relatorios\RelatorioPedidoService::class)->estornarTotal($pedido, 'teste');
    expect((float) $dono->fresh()->credits)->toBe(129.0);
});

it('montagem gera PDF com a seção de ônus e checklist de IPTU fora de SP', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $acervo = r2Acervo($dono);
    $leitura = MatriculaLeitura::create(['account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id,
        'user_id' => $dono->id, 'arquivo_path' => LeituraMatriculaServiceDoc($acervo), 'arquivo_sha256' => str_repeat('b', 64), 'status' => 'concluida', 'origem' => 'relatorio',
        'leitura' => ['imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [['nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'ato' => 'R.2']], 'cadeia' => [],
            'onus_vigentes' => [['ato' => 'Av.3', 'tipo' => 'penhora', 'credor' => 'BANCO X']], 'onus_cancelados' => []], 'alertas' => []]);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'nome_informado' => 'MARIA DA SILVA',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 129,
        'composicao' => ['leitura_id' => $leitura->id, 'documento' => ['path' => $leitura->arquivo_path],
            'conferencia' => (new ConferenciaVendedor)->conferir([['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], $leitura->leitura['proprietarios_atuais']),
            'pessoas' => [], 'opcoes' => ['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]]]);

    $montar = app(MontarRelatorioImovel::class);
    $dados = $montar->dados($pedido);
    $montar->gerar($pedido);
    $pedido->refresh();

    expect($dados['semaforo']['cor'])->toBe('vermelho')
        ->and(collect($dados['checklist'])->pluck(0)->implode(' '))->toContain('IPTU')
        ->and($dados['prefeitura'])->toBe([])
        ->and($pedido->status)->toBe('pronto')
        ->and(strlen((string) Storage::disk('local')->get($pedido->arquivo_path)))->toBeGreaterThan(1000);
});

// ── Certidão de IPTU do imóvel (28/11/2026) ─────────────────────────────────────────────────

it('R2 leva a certidão de IPTU da cidade escolhida, sem mudar o preço', function () {
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $acervo = r2Acervo($dono);

    $p = app(PedidoRelatorioImovel::class)->abrir($dono, $dono, r2Dados([
        'acervo_resultado_id' => $acervo->id, 'iptu_prefeitura' => 'mg:belo-horizonte', 'iptu_inscricao' => '122085 005 0018',
    ]));

    expect(data_get($p->composicao, 'opcoes.iptu'))->toBe(['prefeitura' => 'mg:belo-horizonte', 'inscricao' => '122085 005 0018'])
        ->and((float) $p->preco_cobrado)->toBe(129.0);
});

it('inscrição fora do formato da cidade é recusada antes de cobrar', function () {
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $acervo = r2Acervo($dono);

    expect(fn () => app(PedidoRelatorioImovel::class)->abrir($dono, $dono, r2Dados([
        'acervo_resultado_id' => $acervo->id, 'iptu_prefeitura' => 'mg:belo-horizonte', 'iptu_inscricao' => '12345',
    ])))->toThrow(RuntimeException::class, 'formato usado pela Prefeitura de Belo Horizonte');

    expect((float) $dono->fresh()->credits)->toBe(500.0);
    Bus::assertNotDispatched(GerarRelatorioJob::class);
});

it('cidade fechada é recusada na validação do pedido', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $this->actingAs($dono)->postJson(route('app.relatorios.imovel.orcamento'), r2Dados(['iptu_prefeitura' => 'es:cariacica', 'iptu_inscricao' => '0123456']))
        ->assertStatus(422)->assertJsonValidationErrors(['iptu_prefeitura']);
});

it('SP capital com SQL: a certidão de IPTU entra sozinha quando SP está aberta', function () {
    $pedido = app(PedidoRelatorioImovel::class);

    // Aberta em 29/11/2026; com a cidade fechada o R2 não pede a certidão.
    config()->set('consultas.cnd_imovel_municipal.municipios.sp:sao-paulo.ativo', false);
    expect($pedido->iptu([], 'SP', '00107103931'))->toBeNull();

    config()->set('consultas.cnd_imovel_municipal.municipios.sp:sao-paulo.ativo', true);

    expect($pedido->iptu([], 'SP', '00107103931'))->toBe(['prefeitura' => 'sp:sao-paulo', 'inscricao' => '00107103931'])
        ->and($pedido->iptu([], 'MS', null))->toBeNull();
});

it('não-admin vê "Em breve" e recebe 403 no pedido', function () {
    $user = User::factory()->create(['is_admin' => false, 'credits' => 500]);

    $this->actingAs($user);
    $html = view('autenticado.relatorios._imovel', ['parte' => 'card'])->render();
    expect($html)->toContain('Disponível em breve')->not->toContain('rel-novo-imovel');

    $this->postJson('/app/relatorios/imovel', r2Dados())->assertForbidden();
    $this->postJson('/app/relatorios/imovel/orcamento', r2Dados())->assertForbidden();
});

it('admin vê o card e o formulário', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin);

    expect(view('autenticado.relatorios._imovel', ['parte' => 'card'])->render())->toContain('rel-novo-imovel')
        ->and(view('autenticado.relatorios._imovel', ['parte' => 'form'])->render())->toContain('rel-imovel-form');
});

it('o formulário oferece a certidão de IPTU só das cidades abertas', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $html = view('autenticado.relatorios._imovel', ['parte' => 'form'])->render();

    expect($html)->toContain('id="rel-imovel-iptu-cidade"')
        ->toContain('<option value="mg:belo-horizonte">Belo Horizonte/MG</option>')
        ->toContain('id="rel-imovel-iptu-inscricao"')
        ->not->toContain('value="es:cariacica"');
});

if (! function_exists('LeituraMatriculaServiceDoc')) {
    function LeituraMatriculaServiceDoc(ConsultaResultado $r): string
    {
        return App\Services\Cartorio\LeituraMatriculaService::documentoDoResultado($r)['path'];
    }
}

it('atraso e resposta ambígua conservam o pedido sem estornar nem repetir o ato', function (string $situacao) {
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_ERRO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-atraso']);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_ERRO,
        'resultado_dados' => ['registradores_matricula' => ['status_consulta' => $situacao]], 'consultado_em' => now()]);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO, 'etapa_iniciada_em' => now()->subHours(2),
        'preco_cobrado' => 173.10, 'lotes' => ['identificacao' => [$lote->id]],
        'composicao' => ['preco' => ['emolumento' => 44.10], 'opcoes' => ['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'X', 'uf' => 'MS']]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);

    expect($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO)
        ->and($pedido->fresh()->estornado_em)->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(0.0)
        ->and(data_get($pedido->fresh()->composicao, 'documento_reconciliacao'))->toBeTrue()
        ->and(ConsultaLote::where('user_id', $dono->id)->count())->toBe(1);
    $tela = app(App\Services\Relatorios\RelatorioPedidoService::class)->paraTela($pedido->fresh());
    expect($tela['rotulo'])->toContain('cartório')->and($tela['mensagem_andamento'])->toContain('sem repetir');
    Bus::assertDispatched(GerarRelatorioJob::class);

    app(App\Services\Relatorios\RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');
    app(App\Services\Relatorios\RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');
    expect((float) $dono->fresh()->credits)->toBe(129.0)
        ->and($pedido->fresh()->estornado_em)->toBeNull()
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_parciais.servico_imovel'))->toBe(129.0)
        ->and(data_get($pedido->fresh()->composicao, 'estorno_reconciliacao.motivo'))->toBe('falha interna');
})->with(['EM_EMISSAO', 'INDISPONIVEL']);

it('ledger de pagamento prevalece sobre erro marcado como não faturável', function () {
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_ERRO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-pago']);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_ERRO,
        'resultado_dados' => ['_fontes_meta' => ['registradores_matricula' => ['billable' => false, 'status' => 'fatal']]], 'consultado_em' => now()]);
    App\Models\ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'ri/vm/pedido/teste', 'fonte_chave' => 'registradores_matricula',
        'custo_reais' => 44.10, 'billable' => true, 'consulta_lote_id' => $lote->id, 'origem' => 'consulta', 'created_at' => now()]);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO, 'etapa_iniciada_em' => now()->subHours(2),
        'preco_cobrado' => 173.10, 'lotes' => ['identificacao' => [$lote->id]], 'composicao' => []]);

    expect(app(App\Services\Relatorios\PagamentoCartorioRelatorio::class)->naoFoiPago($pedido))->toBeFalse();
    app(ExecutarRelatorioImovel::class)->executar($pedido);
    expect((float) $dono->fresh()->credits)->toBe(0.0)->and($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO);
});

it('R2 usa desconto da escada com piso tributado só no serviço e preserva emolumento', function () {
    $user = User::factory()->create();
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan([
        'codigo' => 'corporativo', 'capabilities' => ['escada_ordinarias' => true, 'desconto_relatorios_pct' => 80],
    ]));
    $ent->shouldReceive('margemAvulsa')->andReturnNull();
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    config(['advocacia.custo_impostos_taxas_pct' => 15, 'advocacia.custo_proprio.cnd_federal' => 30]);
    $orcamento = app(App\Services\Relatorios\PrecoRelatorioImovel::class)->precificar($user, [['tipo_pessoa' => 'PF']], 'MS', false, 44.10);
    expect($orcamento['desconto_pct'])->toBe(80.0)->and($orcamento['regra'])->toBe('desconto_com_piso')
        ->and($orcamento['nosso'])->toBeGreaterThanOrEqual(App\Support\Planos\EscadaPlanos::comImpostos($orcamento['custo_estimado']))
        ->and($orcamento['emolumento'])->toBe(44.1)->and($orcamento['total'])->toBe(round($orcamento['nosso'] + 44.1, 2));
});

function r2PedidoParaReconcil(): array
{
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_ERRO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-reconcil']);
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_ERRO,
        'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'EM_EMISSAO']], 'consultado_em' => now()]);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_FALHOU, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
        'preco_cobrado' => 173.10, 'lotes' => ['identificacao' => [$lote->id]], 'composicao' => ['preco' => ['emolumento' => 44.10]]]);
    app(App\Services\Relatorios\RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');

    return [$dono, $pedido->fresh(), $resultado];
}

it('reconcilia não pagamento comprovado depois do estorno do serviço sem duplicar saldo', function () {
    [$dono, $pedido, $resultado] = r2PedidoParaReconcil();
    $resultado->update(['resultado_dados' => ['_fontes_meta' => ['registradores_matricula' => ['billable' => false, 'status' => 'fatal']]]]);
    $reconciliacao = app(App\Services\Relatorios\ReconciliacaoRelatorioImovel::class);
    expect($reconciliacao->reconciliar($pedido))->toBe('estornado');
    expect($reconciliacao->reconciliar($pedido))->toBe('sem_pendencia');
    expect((float) $dono->fresh()->credits)->toBe(173.1)->and($pedido->fresh()->estornado_em)->not->toBeNull();
});

it('entrega matrícula tardia já paga sem refazer relatório ou recobrar serviço', function () {
    Bus::fake();
    [$dono, $pedido, $resultado] = r2PedidoParaReconcil();
    $path = "comprovantes/{$dono->id}/matricula-tardia.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 documento original');
    $resultado->update(['resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]]]);
    $reconciliacao = app(App\Services\Relatorios\ReconciliacaoRelatorioImovel::class);
    expect($reconciliacao->reconciliar($pedido))->toBe('documento_entregue');
    expect($reconciliacao->reconciliar($pedido))->toBe('sem_pendencia');
    expect((float) $dono->fresh()->credits)->toBe(129.0)->and($pedido->fresh()->status)->toBe(RelatorioPedido::STATUS_FALHOU)
        ->and(data_get($pedido->fresh()->composicao, 'documento_tardio.resultado_id'))->toBe($resultado->id);
    $url = app(App\Services\Relatorios\RelatorioPedidoService::class)->paraTela($pedido->fresh())['matricula_url'];
    $this->actingAs($dono)->get($url)->assertOk();
    $outro = User::factory()->create(['is_admin' => true]);
    $this->actingAs($outro)->get($url)->assertNotFound();
    Bus::assertNothingDispatched();
});

it('arquivo ausente ou de outra conta nunca encerra a reconciliação', function (string $arquivo) {
    [$dono, $pedido, $resultado] = r2PedidoParaReconcil();
    $path = $arquivo === 'outra_conta' ? 'comprovantes/99999999/tardia.pdf' : "comprovantes/{$dono->id}/inexistente.pdf";
    if ($arquivo === 'outra_conta') {
        Storage::disk('local')->put($path, '%PDF-1.4');
    }
    $resultado->update(['resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]]]);
    expect(app(App\Services\Relatorios\ReconciliacaoRelatorioImovel::class)->reconciliar($pedido))->toBe('aguardando_evidencia')
        ->and(data_get($pedido->fresh()->composicao, 'cartorio_reconciliado_em'))->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(129.0);
})->with(['ausente', 'outra_conta']);

it('intenção falhada sem prova de recusa antes do ato continua exigindo intervenção', function () {
    [$dono, $pedido, $resultado] = r2PedidoParaReconcil();
    App\Models\CertidaoPedido::create(['user_id' => $dono->id, 'alvo_tipo' => 'participante', 'alvo_documento' => R2_CPF, 'tipo' => 'registradores_matricula',
        'estado' => 'falhou', 'consulta_lote_id' => $resultado->consulta_lote_id, 'correlacao' => ['vm_fase' => 'envio'], 'solicitado_em' => now()]);
    expect(app(App\Services\Relatorios\ReconciliacaoRelatorioImovel::class)->reconciliar($pedido))->toBe('intervencao')
        ->and($pedido->fresh()->estornado_em)->toBeNull()->and((float) $dono->fresh()->credits)->toBe(129.0);
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();
    expect((float) $dono->fresh()->credits)->toBe(129.0);
});

it('comprovante de reembolso paga só o valor real uma vez e entrega tardia não recobra', function () {
    [$dono, $pedido, $resultado] = r2PedidoParaReconcil();
    $reconciliacao = app(App\Services\Relatorios\ReconciliacaoRelatorioImovel::class);
    $comprovante = "comprovantes/{$dono->id}/reembolso.pdf";
    Storage::disk('local')->put($comprovante, '%PDF-1.4 recibo de reembolso');
    $reconciliacao->registrarReembolso($pedido, $dono, 44.10, $comprovante);
    $reconciliacao->registrarReembolso($pedido, $dono, 44.10, $comprovante);
    expect((float) $dono->fresh()->credits)->toBe(173.1)->and($pedido->fresh()->estornado_em)->not->toBeNull();
    expect(fn () => $reconciliacao->registrarReembolso($pedido, $dono, 10, $comprovante))
        ->toThrow(RuntimeException::class, 'outro valor');
    $path = "comprovantes/{$dono->id}/original-apos-reembolso.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 documento');
    $resultado->update(['resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]]]);
    $this->artisan('relatorios:reconciliar-cartorio')->assertSuccessful();
    expect(data_get($pedido->fresh()->composicao, 'cartorio_reconciliacao'))->toBe('documento_apos_estorno')
        ->and((float) $dono->fresh()->credits)->toBe(173.1);
});

it('reembolso parcial não encerra pendência e rejeita valor acima do restante', function () {
    [$dono, $pedido] = r2PedidoParaReconcil();
    $reconciliacao = app(App\Services\Relatorios\ReconciliacaoRelatorioImovel::class);
    $comprovante = "comprovantes/{$dono->id}/reembolso-parcial.pdf";
    Storage::disk('local')->put($comprovante, '%PDF-1.4 recibo parcial');
    $reconciliacao->registrarReembolso($pedido, $dono, 10, $comprovante);
    expect((float) $dono->fresh()->credits)->toBe(139.0)->and($pedido->fresh()->estornado_em)->toBeNull();
    $outro = "comprovantes/{$dono->id}/outro-recibo.pdf";
    Storage::disk('local')->put($outro, '%PDF-1.4 outro recibo');
    expect(fn () => $reconciliacao->registrarReembolso($pedido, $dono, 35, $outro))->toThrow(RuntimeException::class, 'excede');
    $naoAdmin = User::factory()->create(['is_admin' => false]);
    expect(fn () => $reconciliacao->registrarReembolso($pedido, $naoAdmin, 1, $outro))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect((float) $dono->fresh()->credits)->toBe(139.0);
});

it('reserva operacional entra no piso da escada sem dar desconto ao emolumento', function () {
    $user = User::factory()->create();
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan([
        'codigo' => 'corporativo', 'capabilities' => ['escada_ordinarias' => true, 'desconto_relatorios_pct' => 80],
    ]));
    $ent->shouldReceive('margemAvulsa')->andReturnNull();
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    $precos = app(App\Services\Relatorios\PrecoRelatorioImovel::class);
    $antes = $precos->precificar($user, [['tipo_pessoa' => 'PF']], 'MS', false, 44.1);
    expect($antes['reserva_operacional']['estimativa_completa'])->toBeFalse()
        ->and($antes['reserva_operacional']['custos_pendentes'])->toContain('armazenamento');
    config(['relatorios.reserva_operacional.imovel' => ['ia_texto' => 1, 'processamento' => 100, 'armazenamento' => 2, 'backups' => 0.5]]);
    $depois = $precos->precificar($user, [['tipo_pessoa' => 'PF']], 'MS', false, 44.1);
    expect($depois['reserva_operacional']['estimativa_completa'])->toBeFalse()
        ->and($depois['reserva_operacional']['custos_pendentes'])->toContain('ia_matricula_modelo_atual')
        ->and($depois['nosso'])->toBeGreaterThan($antes['nosso'])
        ->and($depois['emolumento'])->toBe(44.1)
        ->and($depois['nosso'])->toBeGreaterThanOrEqual(App\Support\Planos\EscadaPlanos::comImpostos($depois['custo_estimado']));
});

// ── Certidão de IPTU na execução e na montagem (28/11/2026) ───────────────────────────────────

/** Pedido do R2 em montagem com a matrícula lida e um lote da prefeitura com estes resultados. */
function r2PedidoComPrefeitura(User $dono, array $fontes, array $resultadoDados, array $opcoesExtra = []): RelatorioPedido
{
    $acervo = r2Acervo($dono);
    $leitura = MatriculaLeitura::create(['account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id,
        'user_id' => $dono->id, 'arquivo_path' => LeituraMatriculaServiceDoc($acervo), 'arquivo_sha256' => str_repeat('c', 64), 'status' => 'concluida', 'origem' => 'relatorio',
        'leitura' => ['imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [['nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'ato' => 'R.2']], 'cadeia' => [],
            'onus_vigentes' => [], 'onus_cancelados' => []], 'alertas' => []]);
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-pref-'.uniqid()]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => $resultadoDados, 'consultado_em' => now()]);

    return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'nome_informado' => 'MARIA DA SILVA',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 129,
        'composicao' => ['leitura_id' => $leitura->id, 'documento' => ['path' => $leitura->arquivo_path],
            'conferencia' => (new ConferenciaVendedor)->conferir([['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], $leitura->leitura['proprietarios_atuais']),
            'pessoas' => [], 'prefeitura_lotes' => ['fontes' => $fontes, 'lotes' => [$lote->id]],
            'opcoes' => ['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']] + $opcoesExtra]]);
}

it('só o bloco de SP (sem certidão de IPTU) mantém o item de IPTU no checklist', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = r2PedidoComPrefeitura($dono, ['geosampa_tombamento'], ['geosampa_tombamento' => ['status_consulta' => 'SUCESSO', 'tombado' => false]]);

    expect(collect(app(MontarRelatorioImovel::class)->dados($pedido)['checklist'])->pluck(0)->implode(' '))->toContain('IPTU');
});

it('certidão de IPTU negativa sai do checklist e entra como anexo', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pdf = "comprovantes/{$dono->id}/2026/11/iptu_".uniqid().'.pdf';
    Storage::disk('local')->put($pdf, '%PDF-1.4 certidão de IPTU');
    $pedido = r2PedidoComPrefeitura($dono, ['cnd_imovel_municipal'], [
        'cnd_imovel_municipal' => ['status' => 'Negativa', 'emitida' => true, 'municipio' => 'Belo Horizonte', 'uf' => 'MG', 'comprovante_arquivo' => $pdf,
            'mensagem' => 'Certidão negativa do imóvel na Prefeitura de Belo Horizonte: não constam débitos do imóvel.'],
        '_fontes_meta' => ['cnd_imovel_municipal' => ['status' => 'sucesso']],
    ], ['iptu' => ['prefeitura' => 'mg:belo-horizonte', 'inscricao' => '122085 005 0018']]);

    $dados = app(MontarRelatorioImovel::class)->dados($pedido);

    expect(collect($dados['checklist'])->pluck(0)->implode(' '))->not->toContain('IPTU')
        ->and(collect($dados['prefeitura'])->firstWhere('chave', 'cnd_imovel_municipal')['situacao'])->toBe('negativa')
        ->and($dados['iptu_documento']['path'] ?? null)->toBe($pdf);
});

it('o relatório pronto guarda se a certidão de IPTU veio negativa, para a tela da Ficha usar a mesma lista do PDF', function (array $bloco, bool $negativa) {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = r2PedidoComPrefeitura($dono, ['cnd_imovel_municipal'], [
        'cnd_imovel_municipal' => $bloco + ['municipio' => 'Belo Horizonte', 'uf' => 'MG'],
        '_fontes_meta' => ['cnd_imovel_municipal' => ['status' => 'sucesso']],
    ], ['iptu' => ['prefeitura' => 'mg:belo-horizonte', 'inscricao' => '122085 005 0018']]);
    app(MontarRelatorioImovel::class)->gerar($pedido);

    expect($pedido->fresh()->status)->toBe('pronto')->and($pedido->fresh()->achados['iptu_negativa'])->toBe($negativa);
})->with([
    'negativa' => [['status' => 'Negativa', 'emitida' => true], true],
    'positiva' => [['status' => 'Positiva', 'emitida' => true], false],
]);

it('certidão de IPTU positiva ou inscrição não encontrada mantêm o item e pintam amarelo', function (array $bloco, string $situacao) {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = r2PedidoComPrefeitura($dono, ['cnd_imovel_municipal'], [
        'cnd_imovel_municipal' => $bloco + ['municipio' => 'Belo Horizonte', 'uf' => 'MG'],
        '_fontes_meta' => ['cnd_imovel_municipal' => ['status' => $situacao === 'nao_encontrada' ? 'nao_encontrado' : 'sucesso']],
    ], ['iptu' => ['prefeitura' => 'mg:belo-horizonte', 'inscricao' => '122085 005 0018']]);

    $dados = app(MontarRelatorioImovel::class)->dados($pedido);

    expect(collect($dados['checklist'])->pluck(0)->implode(' '))->toContain('IPTU')
        ->and(collect($dados['prefeitura'])->firstWhere('chave', 'cnd_imovel_municipal')['situacao'])->toBe($situacao)
        ->and($dados['semaforo']['cor'])->toBe('amarelo');
})->with([
    'positiva' => [['status' => 'Positiva', 'emitida' => true], 'positiva'],
    'recusa por débito' => [['status' => 'Positiva', 'emitida' => false], 'positiva'],
    'não encontrada' => [['status' => 'NAO_ENCONTRADA'], 'nao_encontrada'],
]);

it('pedido com IPTU abre o lote da prefeitura com a cidade e a inscrição', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Catalogo(['cnd_federal', 'cndt', 'cnd_imovel_municipal']);
    r2Leitor('concluida', ['imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [['nome' => 'MARIA', 'documento' => R2_CPF, 'ato' => 'R.2']],
        'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []]);
    $abertos = [];
    $lotes = Mockery::mock(LoteRelatorio::class);
    $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) use (&$abertos) {
        $abertos[] = ['alvo' => $alvo, 'fontes' => $fontes];
        $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-l-'.uniqid(), 'fontes_selecionadas' => $fontes]);
        $l = (array) $pedido->lotes;
        $l[$etapa][] = $lote->id;
        $pedido->update(['lotes' => $l]);

        return $lote;
    });
    $lotes->shouldReceive('fechados')->andReturn(true);
    app()->instance(LoteRelatorio::class, $lotes);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $acervo = r2Acervo($dono);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 129,
        'composicao' => ['documento' => ['path' => LeituraMatriculaServiceDoc($acervo), 'resultado_id' => $acervo->id],
            'opcoes' => ['imovel' => ['matricula' => '555', 'uf' => 'MG', 'municipio' => 'Belo Horizonte'], 'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA']],
                'iptu' => ['prefeitura' => 'mg:belo-horizonte', 'inscricao' => '122085 005 0018']]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);

    $iptu = collect($abertos)->first(fn ($a) => in_array('cnd_imovel_municipal', $a['fontes'], true));
    expect($iptu)->not->toBeNull()
        ->and($iptu['alvo'])->toMatchArray(['imovel_prefeitura' => 'mg:belo-horizonte', 'inscricao_imobiliaria' => '122085 005 0018'])
        ->and(data_get($pedido->fresh()->composicao, 'prefeitura_lotes.fontes'))->toContain('cnd_imovel_municipal');
});

// ── Pronto para anunciar: versão leve do R2 (Felipe, 01/12/2026: R$ 59 + cartório) ────────────

it('anunciar: o dono leva só processos e não há consulta de donos anteriores', function () {
    Bus::fake([GerarRelatorioJob::class]);
    r2Catalogo(['cnd_federal', 'cndt', 'cnd_estadual', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'trf6_eproc_processos', 'trf6_eproc_segundo_grau']);
    r2Leitor('concluida', ['imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [['nome' => 'MARIA', 'documento' => R2_CPF, 'ato' => 'R.2']],
        'cadeia' => [['ato' => 'R.2', 'data' => now()->subYear()->format('d/m/Y'), 'transmitentes' => [['nome' => 'ANTERIOR', 'documento' => R2_CPF2]]]],
        'onus_vigentes' => [], 'onus_cancelados' => []]);
    $abertos = [];
    $lotes = Mockery::mock(LoteRelatorio::class);
    $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) use (&$abertos) {
        $abertos[] = ['documento' => $alvo['documento'] ?? null, 'fontes' => $fontes];
        $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-a-'.uniqid(), 'fontes_selecionadas' => $fontes]);
        $l = (array) $pedido->lotes;
        $l[$etapa][] = $lote->id;
        $pedido->update(['lotes' => $l]);

        return $lote;
    });
    $lotes->shouldReceive('fechados')->andReturn(true);
    app()->instance(LoteRelatorio::class, $lotes);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $acervo = r2Acervo($dono);
    $pedido = RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 59,
        'composicao' => ['documento' => ['path' => LeituraMatriculaServiceDoc($acervo), 'resultado_id' => $acervo->id],
            'opcoes' => ['modo' => 'anunciar', 'imovel' => ['matricula' => '555', 'uf' => 'MG', 'municipio' => 'Belo Horizonte'], 'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA']]]]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);

    $fontes = collect($abertos)->pluck('fontes')->flatten()->all();
    expect($fontes)->toContain('tjmg_eproc_primeiro_grau')->not->toContain('cnd_federal')->not->toContain('cndt')->not->toContain('cnd_estadual')
        ->and(collect(data_get($pedido->fresh()->composicao, 'pessoas'))->pluck('papel')->unique()->values()->all())->toBe(['vendedor']);
});

it('anunciar custa R$ 59 mais o cartório, sem extra por dono; compra segue R$ 129 mais R$ 29 por vendedor', function () {
    $user = User::factory()->create();
    $precos = app(App\Services\Relatorios\PrecoRelatorioImovel::class);

    $anunciar = $precos->precificar($user, [['tipo_pessoa' => 'PF'], ['tipo_pessoa' => 'PF']], 'MS', false, 44.10, 'anunciar');
    $compra = $precos->precificar($user, [['tipo_pessoa' => 'PF'], ['tipo_pessoa' => 'PF']], 'MS', false, 44.10);

    expect($anunciar['nosso'])->toBe(59.0)->and($anunciar['total'])->toBe(103.1)
        ->and($compra['bruto'])->toBe(158.0);
});

it('o custo estimado do anunciar não conta donos anteriores', function () {
    r2Catalogo(['cnd_federal', 'tjmg_eproc_primeiro_grau', 'trf6_eproc_processos']);
    $c = app(ComposicaoImovel::class);

    expect($c->todasDoPedido([['tipo_pessoa' => 'PF']], 'MG', false, 'anunciar'))->toBe(array_merge(...array_values($c->pessoa('anunciar', 'PF', 'MG'))))
        ->and(count($c->todasDoPedido([['tipo_pessoa' => 'PF']], 'MG', false)))->toBeGreaterThan(count($c->vendedor('PF', 'MG')));
});

it('anunciar só promete os blocos que consulta: nada de entrega parcial falsa', function () {
    r2Catalogo(['cnd_federal', 'cndt', 'tjmg_eproc_primeiro_grau', 'trf6_eproc_processos']);
    $opcoes = ['imovel' => ['uf' => 'MG'], 'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF']]];
    $cobertura = app(App\Services\Relatorios\CoberturaRelatorio::class);

    $anunciar = collect($cobertura->planejar('imovel', 'PF', ['MG'], 'MG', R2_CPF, $opcoes + ['modo' => 'anunciar'])['blocos'])->pluck('fontes')->flatten()->all();
    $compra = collect($cobertura->planejar('imovel', 'PF', ['MG'], 'MG', R2_CPF, $opcoes)['blocos'])->pluck('fontes')->flatten()->all();

    expect($anunciar)->not->toContain('cnd_federal')->not->toContain('cndt')->toContain('tjmg_eproc_primeiro_grau')
        ->and($compra)->toContain('cnd_federal');
});

it('compra e anunciar do mesmo imóvel e dono são pedidos diferentes, e o orçamento guarda o modo', function () {
    config()->set('relatorios.imovel.liberado_para', 'admin');
    Bus::fake([GerarRelatorioJob::class]);
    $dono = User::factory()->create(['is_admin' => true]);
    app(App\Services\SaldoService::class)->add($dono, 1000, 'purchase', 'teste');
    $acervo = r2Acervo($dono);
    $svc = app(PedidoRelatorioImovel::class);
    $dados = ['vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], 'acervo_resultado_id' => $acervo->id];

    $compra = $svc->abrir($dono, $dono, $dados);
    $anunciar = $svc->abrir($dono, $dono, $dados + ['modo' => 'anunciar']);
    $deNovo = $svc->abrir($dono, $dono, $dados + ['modo' => 'anunciar']);

    expect($anunciar->id)->not->toBe($compra->id)->and($deNovo->id)->toBe($anunciar->id)
        ->and(data_get($anunciar->composicao, 'opcoes.modo'))->toBe('anunciar')->and(data_get($compra->composicao, 'opcoes.modo'))->toBe('compra')
        ->and((float) $anunciar->preco_cobrado)->toBeLessThan((float) $compra->preco_cobrado);
    expect(fn () => $svc->orcar($dono, $dados + ['modo' => 'qualquer']))->toThrow(RuntimeException::class);
});

it('o PDF do anunciar tem título, checklist próprios e não fala de donos anteriores', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = r2PedidoComPrefeitura($dono, [], [], ['modo' => 'anunciar']);
    $dados = app(MontarRelatorioImovel::class)->dados($pedido);
    $html = view('reports.relatorio.imovel', $dados + ['coberturaEntrega' => []])->render();

    expect($html)->toContain('PRONTO PARA ANUNCIAR')->toContain('Antes de anunciar')->not->toContain('Donos anteriores')->not->toContain('COMPRA DE IMÓVEL')
        ->not->toContain('Vendedor')->not->toContain('vendedor')->not->toContain('antes de assinar')->toContain('Donos conferidos')
        ->and(collect($dados['checklist'])->pluck(0)->implode(' '))->not->toContain('CNIB');
});
