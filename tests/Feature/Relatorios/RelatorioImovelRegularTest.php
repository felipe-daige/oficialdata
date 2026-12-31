<?php

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ConferenciaVendedor;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\PedidoRelatorioImovel;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * "Meu imóvel está regular?" (modo `regular`, 22/12/2026) e o CIB nos relatórios do imóvel.
 * Sem chamada paga: catálogo, leitor de IA e lotes são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

if (! function_exists('regLotes')) {
    /** Lotes falsos que guardam o alvo inteiro de cada abertura. */
    function regLotes(array &$abertos): void
    {
        $lotes = Mockery::mock(LoteRelatorio::class);
        $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) use (&$abertos) {
            $abertos[] = ['alvo' => $alvo, 'fontes' => $fontes];
            $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'reg-'.uniqid(), 'fontes_selecionadas' => $fontes]);
            $l = (array) $pedido->lotes;
            $l[$etapa][] = $lote->id;
            $pedido->update(['lotes' => $l]);

            return $lote;
        });
        $lotes->shouldReceive('fechados')->andReturn(true);
        app()->instance(LoteRelatorio::class, $lotes);
    }

    function regPedido(User $dono, string $modo, array $opcoes = [], array $comp = [], string $etapa = RelatorioPedido::ETAPA_PRINCIPAL): RelatorioPedido
    {
        $acervo = r2Acervo($dono);

        return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'nome_informado' => 'MARIA DA SILVA',
            'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => $etapa, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 59,
            'composicao' => array_replace(['documento' => ['path' => LeituraMatriculaService::documentoDoResultado($acervo)['path'], 'resultado_id' => $acervo->id],
                'opcoes' => array_replace(['modo' => $modo, 'imovel' => ['matricula' => '555', 'cartorio' => '1', 'uf' => 'MS', 'municipio' => 'Dourados'],
                    'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA']]], $opcoes)], $comp)]);
    }

    function regLeitura(array $imovel = []): array
    {
        return ['versao_esquema' => LeituraMatricula::VERSAO_ATUAL,
            'imovel' => array_replace(['matricula' => '555', 'cartorio' => '1º RI', 'endereco' => 'Rua Hayel Bon Faker, nº 1200', 'tipo' => 'casa',
                'area_terreno' => '360,00 m²', 'area_construida' => '120,00 m²'], $imovel),
            'proprietarios_atuais' => [['nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'fracao' => '100%', 'ato' => 'R.4', 'conjuge' => null],
                ['nome' => 'PEDRO LIMA', 'documento' => R2_CPF2, 'fracao' => '50%', 'ato' => 'R.4', 'conjuge' => null]],
            'cadeia' => [['ato' => 'R.2', 'data' => '10/05/2023', 'forma' => 'compra_e_venda', 'transmitentes' => [['nome' => 'JOSE ANTIGO', 'documento' => PM_CPF3_REG]], 'adquirentes' => []]],
            'onus_vigentes' => [], 'onus_cancelados' => []];
    }

    /** Lote de prefeitura com o CIB respondido, como o `cib_imovel` devolve. */
    function regLoteCib(User $dono, array $bloco): int
    {
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'reg-cib-'.uniqid(), 'fontes_selecionadas' => ['cib_imovel']]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => ['cib_imovel' => $bloco], 'consultado_em' => now()]);

        return $lote->id;
    }
}

// 123.456.789-09 tem DV válido.
if (! defined('PM_CPF3_REG')) {
    define('PM_CPF3_REG', '12345678909');
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('relatorios.imovel.liberado_para', 'admin');
    r2Catalogo(['cnd_federal', 'cndt', 'protestos', 'tjms_esaj_primeiro_grau', 'cib_imovel', 'registradores_matricula']);
    Bus::fake([GerarRelatorioJob::class, ConsultarProcessosOnusJob::class]);
    $this->dono = User::factory()->create(['is_admin' => true, 'credits' => 500]);
});

// ── Pedido e preço ─────────────────────────────────────────────────────────────────────────────

it('Meu imóvel está regular? custa R$ 59 mais o cartório, guarda o CIB e não consulta certidão de ninguém', function () {
    $acervo = r2Acervo($this->dono);

    $p = app(PedidoRelatorioImovel::class)->abrir($this->dono, $this->dono, r2Dados(['modo' => 'regular', 'acervo_resultado_id' => $acervo->id, 'cib' => 'vq9gcfq-1']));

    expect((float) $p->preco_cobrado)->toBe(59.0)
        ->and(data_get($p->composicao, 'opcoes.modo'))->toBe('regular')
        ->and(data_get($p->composicao, 'opcoes.cib'))->toBe(['cib' => 'VQ9GCFQ1'])
        ->and($p->finalidade)->toBe(config('relatorios.imovel.finalidade_regular'))
        ->and(PedidoRelatorioImovel::rotulo('regular'))->toBe('Relatório Meu imóvel está regular?')
        ->and(app(ComposicaoImovel::class)->pessoa('regular', 'PF', 'MS'))->toBe([])
        ->and((float) $this->dono->fresh()->credits)->toBe(441.0);
});

it('Meu imóvel está regular? sem CIB e sem inscrição recusa antes de cobrar; CIB com tamanho errado também', function () {
    $acervo = r2Acervo($this->dono);
    $pedido = app(PedidoRelatorioImovel::class);

    expect(fn () => $pedido->abrir($this->dono, $this->dono, r2Dados(['modo' => 'regular', 'acervo_resultado_id' => $acervo->id])))
        ->toThrow(RuntimeException::class, 'Informe o CIB ou a inscrição do IPTU do imóvel.')
        ->and(fn () => $pedido->abrir($this->dono, $this->dono, r2Dados(['modo' => 'regular', 'acervo_resultado_id' => $acervo->id, 'cib' => 'VQ9GCF'])))
        ->toThrow(RuntimeException::class, 'CIB inválido');

    expect((float) $this->dono->fresh()->credits)->toBe(500.0);
    Bus::assertNotDispatched(GerarRelatorioJob::class);
});

it('Posso comprar? com a inscrição leva o CIB pela cidade da matrícula, sem mudar o preço; o vigia não leva', function () {
    $acervo = r2Acervo($this->dono);
    $pedido = app(PedidoRelatorioImovel::class);

    $compra = $pedido->abrir($this->dono, $this->dono, r2Dados(['acervo_resultado_id' => $acervo->id, 'cib_inscricao' => ' 10001 ']));
    $imovel = ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'];

    expect(data_get($compra->composicao, 'opcoes.cib'))->toBe(['municipio' => 'Campo Grande', 'uf' => 'MS', 'inscricao' => '10001'])
        ->and((float) $compra->preco_cobrado)->toBe(129.0)
        // Sem inscrição própria do CIB, vale a do IPTU; o vigia não leva CIB (nem IPTU).
        ->and($pedido->cib([], $imovel, ['prefeitura' => 'ms:campo-grande', 'inscricao' => '123'], 'compra'))->toBe(['municipio' => 'Campo Grande', 'uf' => 'MS', 'inscricao' => '123'])
        ->and($pedido->cib(['cib' => 'VQ9GCFQ1'], $imovel, null, 'vigia'))->toBeNull()
        ->and($pedido->cib([], $imovel, null, 'compra'))->toBeNull();
});

// ── Execução ───────────────────────────────────────────────────────────────────────────────────

it('regular: só o lote do CIB, sem vendedor, co-dono nem dono anterior', function () {
    r2Leitor('concluida', regLeitura());
    $abertos = [];
    regLotes($abertos);
    $pedido = regPedido($this->dono, 'regular', ['cib' => ['cib' => 'XPG0S4F5']]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $comp = (array) $pedido->fresh()->composicao;

    expect($abertos)->toHaveCount(1)
        ->and($abertos[0]['fontes'])->toBe(['cib_imovel'])
        ->and($abertos[0]['alvo'])->toMatchArray(['cib' => 'XPG0S4F5'])
        ->and($comp['cib_lotes']['fontes'])->toBe(['cib_imovel'])
        ->and(collect($comp['pessoas'])->pluck('papel')->all())->toBe(['vendedor'])
        ->and($comp['pessoas'][0]['lotes'])->toBe([])
        ->and($comp['conferencia']['vendedores'][0]['resultado'])->toBe(ConferenciaVendedor::CONFERE)
        ->and($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS);
    Bus::assertNotDispatched(ConsultarProcessosOnusJob::class);
});

it('Posso comprar? com inscrição abre o CIB num lote próprio, pela cidade, UF e inscrição', function () {
    r2Leitor('concluida', regLeitura());
    $abertos = [];
    regLotes($abertos);
    $pedido = regPedido($this->dono, 'compra', ['cib' => ['municipio' => 'Dourados', 'uf' => 'MS', 'inscricao' => '10001']]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $cib = collect($abertos)->first(fn ($a) => $a['fontes'] === ['cib_imovel']);

    expect($cib)->not->toBeNull()
        ->and($cib['alvo'])->toMatchArray(['imovel_municipio' => 'Dourados', 'imovel_uf' => 'MS', 'inscricao_imobiliaria' => '10001'])
        ->and(collect($abertos)->filter(fn ($a) => in_array('cnd_federal', $a['fontes'], true)))->not->toBeEmpty();
});

// ── Montagem ───────────────────────────────────────────────────────────────────────────────────

it('regular: monta as conferências do CIB, acende amarelo pela obra sem averbar e gera o PDF', function () {
    $account = app(App\Services\Accounts\AccountService::class)->ensureForOwner($this->dono)->account_id;
    $pedido = regPedido($this->dono, 'regular', ['cib' => ['cib' => 'XPG0S4F5']], etapa: RelatorioPedido::ETAPA_MONTAGEM);
    $leitura = MatriculaLeitura::create(['account_id' => $account, 'user_id' => $this->dono->id, 'arquivo_path' => data_get($pedido->composicao, 'documento.path'),
        'arquivo_sha256' => str_repeat('c', 64), 'status' => 'concluida', 'origem' => 'relatorio', 'alertas' => [],
        'leitura' => regLeitura(['area_construida' => '120,00 m²'])]);
    $comp = (array) $pedido->composicao;
    $comp['leitura_id'] = $leitura->id;
    $comp['conferencia'] = (new ConferenciaVendedor)->conferir([['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], [$leitura->leitura['proprietarios_atuais'][0]]);
    $comp['pessoas'] = [];
    $comp['cib_lotes'] = ['fontes' => ['cib_imovel'], 'lotes' => [regLoteCib($this->dono, [
        'status_consulta' => 'SUCESSO', 'cib' => 'XPG0S4F-5', 'situacao' => 'Ativo', 'municipio' => 'Dourados', 'uf' => 'MS',
        'logradouro' => 'Rua Hayel Bon Faker', 'numero' => '1200', 'endereco' => 'Rua Hayel Bon Faker, 1200, Centro',
        'tipo_imovel' => 'Predial', 'tipologia' => 'Casa', 'area_terreno' => 360.0, 'area_construida' => 178.9])]];
    $pedido->update(['composicao' => $comp]);

    $montar = app(MontarRelatorioImovel::class);
    $dados = $montar->dados($pedido->fresh());
    $montar->gerar($pedido->fresh());
    $pedido->refresh();
    $itens = collect($dados['conferenciaCib']['itens'])->keyBy('chave');

    expect($dados['cib']['cib'])->toBe('XPG0S4F-5')
        ->and($itens['cib']['cor'])->toBe('verde')
        ->and($itens['area_construida']['cor'])->toBe('amarelo')
        ->and($dados['semaforo']['cor'])->toBe('amarelo')
        ->and(collect($dados['semaforo']['gatilhos'])->pluck('texto')->implode(' '))->toContain('sem averbar')
        ->and($dados['semaforo']['rotulo'])->toBe('Regular, com acertos')
        ->and($pedido->status)->toBe('pronto')
        ->and(data_get($pedido->achados, 'conferencia_cib.itens.2.chave'))->toBe('area_construida')
        ->and(strlen((string) Storage::disk('local')->get($pedido->arquivo_path)))->toBeGreaterThan(1000);
});

it('regular sem CIB achado: um passo na prefeitura, e o verde do resto continua', function () {
    $account = app(App\Services\Accounts\AccountService::class)->ensureForOwner($this->dono)->account_id;
    $pedido = regPedido($this->dono, 'regular', ['cib' => ['municipio' => 'Dourados', 'uf' => 'MS', 'inscricao' => '99999']], etapa: RelatorioPedido::ETAPA_MONTAGEM);
    $leitura = MatriculaLeitura::create(['account_id' => $account, 'user_id' => $this->dono->id, 'arquivo_path' => data_get($pedido->composicao, 'documento.path'),
        'arquivo_sha256' => str_repeat('d', 64), 'status' => 'concluida', 'origem' => 'relatorio', 'alertas' => [], 'leitura' => regLeitura()]);
    $comp = (array) $pedido->composicao;
    $comp['leitura_id'] = $leitura->id;
    $comp['conferencia'] = (new ConferenciaVendedor)->conferir([['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], [$leitura->leitura['proprietarios_atuais'][0]]);
    $comp['pessoas'] = [];
    $comp['cib_lotes'] = ['fontes' => ['cib_imovel'], 'lotes' => [regLoteCib($this->dono, ['status_consulta' => 'NAO_ENCONTRADO'])]];
    $pedido->update(['composicao' => $comp]);

    $dados = app(MontarRelatorioImovel::class)->dados($pedido->fresh());

    expect($dados['conferenciaCib']['itens'])->toHaveCount(1)
        ->and($dados['conferenciaCib']['itens'][0]['acao']['onde'])->toBe('Prefeitura de Dourados')
        ->and($dados['semaforo']['cor'])->toBe('amarelo');
});

it('leitura de versão 2: o regular relê para ter as áreas; os outros relatórios usam como está, sem IA', function () {
    $account = app(App\Services\Accounts\AccountService::class)->ensureForOwner($this->dono)->account_id;
    $antiga = fn () => MatriculaLeitura::create(['account_id' => $account, 'user_id' => $this->dono->id, 'arquivo_path' => 'comprovantes/x-'.uniqid().'.pdf',
        'arquivo_sha256' => hash('sha256', uniqid('', true)), 'status' => 'concluida', 'origem' => 'relatorio', 'alertas' => [],
        'leitura' => ['versao_esquema' => 2, 'imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [], 'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []]]);
    $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
    $leitor->shouldReceive('ler')->once()->andReturn(['status' => 'concluida', 'leitura' => regLeitura(), 'recusados' => 0, 'motivo' => null,
        'medicao' => ['modelo' => 't', 'tokens_entrada' => 1, 'tokens_saida' => 1, 'custo_reais' => 0.01, 'segundos' => 1]]);
    app()->instance(LeituraMatricula::class, $leitor);
    $servico = app(LeituraMatriculaService::class);

    $mantida = $servico->atualizarEsquema($antiga());
    $relida = $servico->atualizarEsquema($antiga(), false, LeituraMatricula::VERSAO_ATUAL);

    expect($mantida->leitura['versao_esquema'])->toBe(2)
        ->and($relida->fresh()->leitura['imovel']['area_construida'])->toBe('120,00 m²');
});
