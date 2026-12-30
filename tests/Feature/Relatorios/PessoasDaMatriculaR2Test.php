<?php

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\ProcessoDoOnus;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Posso comprar? consulta quem a matrícula mostra e o pedido não informou (co-dono, cônjuge) e lê o
 * processo da penhora (docs/superpowers/specs/2026-12-14-pessoas-da-matricula-design.md, local).
 * Sem chamada paga: leitor, lotes e processo são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

// 123.456.789-09 tem DV válido.
const PM_CPF3 = '12345678909';

if (! function_exists('pmR2Lotes')) {
    /** Lotes falsos que anotam o alvo de cada abertura. */
    function pmR2Lotes(array &$abertos): void
    {
        $lotes = Mockery::mock(LoteRelatorio::class);
        $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) use (&$abertos) {
            $abertos[] = ['documento' => $alvo['documento'] ?? null, 'uf' => $alvo['uf'] ?? null, 'fontes' => $fontes];
            $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'pm-'.uniqid(), 'fontes_selecionadas' => $fontes]);
            $l = (array) $pedido->lotes;
            $l[$etapa][] = $lote->id;
            $pedido->update(['lotes' => $l]);

            return $lote;
        });
        $lotes->shouldReceive('fechados')->andReturn(true);
        app()->instance(LoteRelatorio::class, $lotes);
    }

    function pmLeitura(array $sobrepor = []): array
    {
        return array_replace(['versao_esquema' => LeituraMatricula::VERSAO_ESQUEMA, 'imovel' => ['matricula' => '555'],
            'proprietarios_atuais' => [
                ['nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'fracao' => '50%', 'ato' => 'R.4', 'regime_bens' => 'comunhão parcial de bens',
                    'conjuge' => ['nome' => 'JOAO PRADO', 'documento' => PM_CPF3, 'documento_ilegivel' => false]],
                ['nome' => 'PEDRO LIMA', 'documento' => R2_CPF2, 'fracao' => '50%', 'ato' => 'R.4', 'conjuge' => null],
            ],
            'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []], $sobrepor);
    }

    function pmPedido(User $dono, string $etapa = RelatorioPedido::ETAPA_PRINCIPAL, array $comp = [], ?string $modo = null): RelatorioPedido
    {
        $acervo = r2Acervo($dono);
        $opcoes = array_filter(['modo' => $modo, 'imovel' => ['matricula' => '555', 'uf' => 'MS', 'municipio' => 'Campo Grande'],
            'vendedores' => [['documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'nome' => 'MARIA DA SILVA']]]);

        return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
            'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => $etapa, 'etapa_iniciada_em' => now(), 'preco_cobrado' => 129,
            'composicao' => array_replace(['documento' => ['path' => LeituraMatriculaService::documentoDoResultado($acervo)['path'], 'resultado_id' => $acervo->id],
                'opcoes' => $opcoes], $comp)]);
    }

    function pmPenhora(): array
    {
        return [['ato' => 'Av.5', 'tipo' => 'penhora', 'processo' => '0001234-56.2019.8.12.0001', 'credor' => 'BANCO X', 'trecho' => 'Av.5 penhora']];
    }
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('relatorios.imovel.liberado_para', 'admin');
    r2Catalogo();
    Bus::fake([GerarRelatorioJob::class, ConsultarProcessosOnusJob::class]);
    $this->dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
});

it('matrícula com co-dono e cônjuge em comunhão abre um lote de vendedor para cada um, com papel e vínculo', function () {
    r2Leitor('concluida', pmLeitura());
    $abertos = [];
    pmR2Lotes($abertos);
    $pedido = pmPedido($this->dono);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $comp = (array) $pedido->fresh()->composicao;
    $pessoas = collect($comp['pessoas']);
    $fontesPf = app(ComposicaoImovel::class)->pessoa('compra', 'PF', 'MS')['MS'];

    expect($pessoas->map(fn ($p) => [$p['papel'], $p['origem'], $p['documento']])->all())->toBe([
        ['vendedor', 'informado', R2_CPF], ['co_dono', 'matricula', R2_CPF2], ['conjuge', 'matricula', PM_CPF3],
    ])
        ->and($pessoas->firstWhere('papel', 'co_dono'))->toMatchArray(['vinculo' => '50% do imóvel', 'ato' => 'R.4', 'nome' => 'PEDRO LIMA', 'tipo_pessoa' => 'PF'])
        ->and($pessoas->firstWhere('papel', 'conjuge')['vinculo'])->toBe('cônjuge de MARIA DA SILVA')
        ->and($pessoas->firstWhere('papel', 'conjuge')['fontes'])->toBe(['MS' => $fontesPf])
        ->and(collect($abertos)->where('documento', PM_CPF3)->pluck('uf')->all())->toBe(['MS'])
        ->and(collect($abertos)->where('documento', R2_CPF2)->first()['fontes'])->toBe($fontesPf)
        ->and($comp['pessoas_fora'])->toBe([])
        ->and($comp['processos_onus'])->toBe([])
        ->and($comp['processos_onus_status'])->toBe('pronto');
    Bus::assertNotDispatched(ConsultarProcessosOnusJob::class);
});

it('Anunciar: depois da leitura abre o co-dono e o cônjuge com o pacote do anunciar e lê o processo da penhora', function () {
    r2Catalogo(['tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau', 'protestos', 'registradores_matricula']);
    r2Leitor('concluida', pmLeitura(['onus_vigentes' => pmPenhora()]));
    $abertos = [];
    pmR2Lotes($abertos);
    $pedido = pmPedido($this->dono, modo: 'anunciar');
    $pacote = app(App\Services\Relatorios\ComposicaoImovel::class)->pessoa('anunciar', 'PF', 'MS');

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $comp = (array) $pedido->fresh()->composicao;
    $pessoas = collect($comp['pessoas']);

    expect($pacote)->not->toBe([])
        ->and($pessoas->pluck('papel')->all())->toBe(['vendedor', 'co_dono', 'conjuge'])
        ->and($pessoas->firstWhere('papel', 'conjuge')['fontes'])->toBe($pacote)
        ->and($comp['processos_onus_status'])->toBe('pendente');
    Bus::assertDispatched(ConsultarProcessosOnusJob::class, fn ($j) => $j->pedidoId === $pedido->id);
});

it('Anunciar: o PDF e o semáforo falam dos processos do outro dono, sem prometer certidão', function () {
    $opcoes = ['modo' => 'anunciar', 'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']]];
    $pedido = pmMontagem($this->dono, pmLeitura(), ['pessoas' => [pmVendedor(), pmCoDono()], 'opcoes' => $opcoes]);

    $dados = app(App\Services\Relatorios\MontarRelatorioImovel::class)->dados($pedido);
    $textos = collect($dados['semaforo']['gatilhos'])->pluck('texto');
    $html = view('reports.relatorio.imovel', $dados + ['coberturaEntrega' => []])->render();

    expect($textos)->toContain('PEDRO LIMA consta como dono na matrícula e não foi informado como vendedor. Consultamos os processos dele mesmo assim.')
        ->and($html)->toContain('Consultamos as mesmas fontes do dono, no estado do imóvel.')
        ->toContain('Consultamos os processos dele (seção Outros donos e cônjuge).')
        ->not->toContain('—');
});

it('Vigia: depois da leitura abre o co-dono e o cônjuge com o pacote do vigia e lê o processo da penhora', function () {
    r2Catalogo(['tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau', 'protestos', 'registradores_matricula']);
    r2Leitor('concluida', pmLeitura(['onus_vigentes' => pmPenhora()]));
    $abertos = [];
    pmR2Lotes($abertos);
    $pedido = pmPedido($this->dono, modo: 'vigia');
    $pacote = app(App\Services\Relatorios\ComposicaoImovel::class)->pessoa('vigia', 'PF', 'MS');

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $comp = (array) $pedido->fresh()->composicao;
    $pessoas = collect($comp['pessoas']);

    expect($pacote)->not->toBe([])
        ->and($pessoas->pluck('papel')->all())->toBe(['vendedor', 'co_dono', 'conjuge'])
        ->and($pessoas->firstWhere('papel', 'conjuge')['fontes'])->toBe($pacote)
        ->and($pessoas->firstWhere('papel', 'co_dono')['origem'])->toBe('matricula')
        ->and(collect($abertos)->pluck('documento')->all())->toBe([R2_CPF, R2_CPF2, PM_CPF3])
        ->and($comp['processos_onus_status'])->toBe('pendente');
    Bus::assertDispatched(ConsultarProcessosOnusJob::class, fn ($j) => $j->pedidoId === $pedido->id && $j->caminho === 'processos_onus');
});

it('modo vigia: vendedor digitado a mais (paga R$ 19) não come vaga de achado', function () {
    $docs = ['52998224725', '11144477735', '39053344705', '12345678909'];
    $leitura = ['proprietarios_atuais' => [['nome' => 'A', 'documento' => $docs[0]], ['nome' => 'NOVA', 'documento' => '98765432100']], 'onus_vigentes' => []];
    $informados = array_map(fn ($d) => ['documento' => $d, 'nome' => 'V'.$d], $docs);

    expect(array_column((new App\Services\Relatorios\PessoasDaMatricula)->planejar($leitura, $informados, 'vigia')['pessoas'], 'nome'))->toBe(['NOVA']);
});

it('Kit: depois da leitura abre o co-dono e o cônjuge com o pacote do Kit, sem tocar nos vendedores já abertos', function () {
    r2Leitor('concluida', pmLeitura(['onus_vigentes' => pmPenhora()]));
    $abertos = [];
    pmR2Lotes($abertos);
    $vendedor = ['papel' => 'vendedor', 'origem' => 'informado', 'indice' => 0, 'documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF',
        'fontes' => ['MS' => ['cndt']], 'lotes' => [777]];
    $pedido = pmPedido($this->dono, comp: ['pessoas' => [$vendedor]], modo: 'escritura');
    $pacote = app(App\Services\Relatorios\ComposicaoImovel::class)->pessoa('escritura', 'PF', 'MS');

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $comp = (array) $pedido->fresh()->composicao;
    $pessoas = collect($comp['pessoas']);

    expect($pacote)->not->toBe([])
        ->and($pessoas->pluck('papel')->all())->toBe(['vendedor', 'co_dono', 'conjuge'])
        ->and($pessoas->first())->toEqual($vendedor)
        ->and($pessoas->firstWhere('papel', 'conjuge')['fontes'])->toBe($pacote)
        ->and($pessoas->firstWhere('papel', 'co_dono'))->toMatchArray(['origem' => 'matricula', 'vinculo' => '50% do imóvel', 'documento' => R2_CPF2])
        ->and(collect($abertos)->pluck('documento')->all())->toBe([R2_CPF2, PM_CPF3])
        ->and(collect($abertos)->first()['fontes'])->toBe(array_merge(...array_values($pacote)))
        ->and($comp['pessoas_fora'])->toBe([])
        ->and($comp['processos_onus_status'])->toBe('pendente')
        ->and($comp['processos_onus'][0])->toMatchArray(['numero' => '00012345620198120001', 'pendente' => true]);
    Bus::assertDispatched(ConsultarProcessosOnusJob::class, fn ($j) => $j->pedidoId === $pedido->id && $j->caminho === 'processos_onus');
});

it('penhora com número CNJ dispara o job e a etapa só avança com processos_onus_status pronto', function () {
    r2Leitor('concluida', pmLeitura(['onus_vigentes' => pmPenhora()]));
    $abertos = [];
    pmR2Lotes($abertos);
    $pedido = pmPedido($this->dono);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS)
        ->and(data_get($pedido->composicao, 'processos_onus_status'))->toBe('pendente')
        ->and(data_get($pedido->composicao, 'processos_onus.0'))->toMatchArray(['numero' => '00012345620198120001', 'ato' => 'Av.5',
            'tipo_onus' => 'penhora', 'credor' => 'BANCO X', 'consultado' => false, 'pendente' => true]);
    Bus::assertDispatched(ConsultarProcessosOnusJob::class, fn ($j) => $j->pedidoId === $pedido->id);

    // Lotes fechados, processo pendente: não avança.
    app(ExecutarRelatorioImovel::class)->executar($pedido);
    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS);

    $processo = Mockery::mock(ProcessoDoOnus::class);
    $processo->shouldReceive('consultar')->once()->with('00012345620198120001')->andReturn(['numero' => '00012345620198120001', 'tribunal' => '8.12',
        'consultado' => true, 'motivo' => null, 'classe' => 'Execução', 'situacao' => 'arquivado', 'valor' => 1000.0, 'partes' => ['BANCO X'],
        'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Arquivado Definitivamente']]);
    (new ConsultarProcessosOnusJob($pedido->id))->handle($processo);
    // Idempotente: rodar de novo não consulta outra vez (o mock aceita uma chamada só).
    (new ConsultarProcessosOnusJob($pedido->id))->handle($processo);

    $comp = (array) $pedido->fresh()->composicao;
    expect($comp['processos_onus_status'])->toBe('pronto')
        ->and($comp['processos_onus'][0])->toMatchArray(['consultado' => true, 'situacao' => 'arquivado', 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X'])
        ->and($comp['processos_onus'][0])->not->toHaveKey('pendente');

    app(ExecutarRelatorioImovel::class)->executar($pedido->fresh());
    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_MONTAGEM);
});

it('job dos processos que não termina em processos_onus_timeout_min: o que faltou vira sem_resposta e o relatório segue', function () {
    r2Lotes();
    config()->set('relatorios.imovel.processos_onus_timeout_min', 20);
    $pedido = pmPedido($this->dono, RelatorioPedido::ETAPA_PROCESSOS, ['processos_onus_status' => 'pendente', 'processos_onus' => [
        ['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => true, 'motivo' => null, 'situacao' => 'em_andamento', 'ato' => 'Av.5'],
        ['numero' => '00099995620198120001', 'tribunal' => '8.12', 'consultado' => false, 'motivo' => null, 'situacao' => null, 'ato' => 'Av.6', 'pendente' => true],
    ]]);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS);

    $pedido->update(['etapa_iniciada_em' => now()->subMinutes(21)]);
    app(ExecutarRelatorioImovel::class)->executar($pedido->fresh());
    $pedido->refresh();

    expect($pedido->etapa)->toBe(RelatorioPedido::ETAPA_MONTAGEM)
        ->and(data_get($pedido->composicao, 'processos_onus_status'))->toBe('pronto')
        ->and(data_get($pedido->composicao, 'processos_onus.0.situacao'))->toBe('em_andamento')
        ->and(data_get($pedido->composicao, 'processos_onus.1'))->toMatchArray(['consultado' => false, 'motivo' => 'sem_resposta'])
        ->and(data_get($pedido->composicao, 'processos_onus.1'))->not->toHaveKey('pendente');
});

it('leitura do acervo sem versao_esquema é relida sem cobrar; releitura que falha mantém a antiga', function () {
    $owner = $this->dono;
    $accountId = (int) app(App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account_id;
    $antiga = ['imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [['nome' => 'MARIA DA SILVA', 'documento' => R2_CPF, 'ato' => 'R.4']],
        'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []];
    $linha = MatriculaLeitura::create(['account_id' => $accountId, 'user_id' => $owner->id, 'arquivo_path' => 'comprovantes/x.pdf', 'arquivo_sha256' => str_repeat('a', 64),
        'status' => MatriculaLeitura::STATUS_CONCLUIDA, 'leitura' => $antiga, 'alertas' => [], 'valor_cobrado' => 14.90, 'saldo_transacao_id' => 987,
        'origem' => 'resultado']);

    r2Leitor('falhou');
    $mantida = app(LeituraMatriculaService::class)->atualizarEsquema($linha->fresh());
    expect($mantida->status)->toBe(MatriculaLeitura::STATUS_CONCLUIDA)
        ->and($mantida->fresh()->leitura)->toEqual($antiga);

    r2Leitor('concluida', pmLeitura());
    $nova = app(LeituraMatriculaService::class)->atualizarEsquema($linha->fresh())->fresh();
    expect($nova->leitura['proprietarios_atuais'][0]['conjuge']['nome'])->toBe('JOAO PRADO')
        ->and($nova->leitura['versao_esquema'])->toBe(LeituraMatricula::VERSAO_ESQUEMA)
        ->and((float) $nova->valor_cobrado)->toBe(14.9)
        ->and((int) $nova->saldo_transacao_id)->toBe(987)
        ->and($nova->estornado_em)->toBeNull()
        ->and($nova->origem)->toBe('resultado');

    // Já na versão nova: não chama o leitor de novo.
    $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
    $leitor->shouldNotReceive('ler');
    app()->instance(LeituraMatricula::class, $leitor);
    expect(app(LeituraMatriculaService::class)->atualizarEsquema($nova)->id)->toBe($nova->id);
});

// ── Montagem: semáforo, PDF e achados ─────────────────────────────────────────────────────────

if (! function_exists('pmMontagem')) {
    /** Pedido na montagem com leitura concluída; o semáforo R1 fica vermelho para quem tem a fonte `marcador_vermelho`. */
    function pmMontagem(User $dono, array $leitura, array $comp): RelatorioPedido
    {
        $r1 = Mockery::mock(App\Services\Relatorios\Semaforo::class)->makePartial();
        $r1->shouldReceive('avaliar')->andReturnUsing(fn (array $linhas) => in_array('marcador_vermelho', array_column($linhas, 'chave'), true)
            ? ['cor' => 'vermelho', 'gatilhos' => [], 'texto' => null] : ['cor' => 'verde', 'gatilhos' => [], 'texto' => null]);
        app()->instance(App\Services\Relatorios\Semaforo::class, $r1);

        $acervo = r2Acervo($dono);
        $linha = MatriculaLeitura::create(['account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id,
            'user_id' => $dono->id, 'arquivo_path' => LeituraMatriculaService::documentoDoResultado($acervo)['path'], 'arquivo_sha256' => str_repeat('c', 64),
            'status' => 'concluida', 'origem' => 'relatorio', 'leitura' => $leitura, 'alertas' => []]);
        $vendedores = [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']];

        return RelatorioPedido::create(['user_id' => $dono->id, 'tipo' => 'imovel', 'documento' => R2_CPF, 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'nome_informado' => 'MARIA DA SILVA',
            'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 129,
            'composicao' => array_replace(['leitura_id' => $linha->id, 'documento' => ['path' => $linha->arquivo_path],
                'conferencia' => (new App\Services\Relatorios\ConferenciaVendedor)->conferir($vendedores, $leitura['proprietarios_atuais']),
                'pessoas' => [pmVendedor()],
                'pessoas_fora' => [], 'processos_onus' => [], 'processos_onus_status' => 'pronto',
                'opcoes' => ['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'], 'vendedores' => $vendedores]], $comp)]);
    }

    function pmVendedor(): array
    {
        return ['papel' => 'vendedor', 'origem' => 'informado', 'indice' => 0, 'documento' => R2_CPF, 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF',
            'fontes' => ['MS' => ['cnd_federal']], 'lotes' => []];
    }

    function pmCoDono(array $fontes = ['cnd_federal']): array
    {
        return ['papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel', 'ato' => 'R.4', 'documento' => R2_CPF2, 'nome' => 'PEDRO LIMA',
            'tipo_pessoa' => 'PF', 'fontes' => ['MS' => $fontes], 'lotes' => []];
    }
}

it('co-dono e cônjuge consultados entram no semáforo como vendedores; vermelho de um deixa o relatório vermelho', function () {
    $leitura = pmLeitura();
    $pedido = pmMontagem($this->dono, $leitura, ['pessoas' => [pmVendedor(), pmCoDono(['marcador_vermelho']),
        ['papel' => 'conjuge', 'origem' => 'matricula', 'vinculo' => 'cônjuge de MARIA DA SILVA', 'ato' => 'R.4', 'documento' => PM_CPF3, 'nome' => 'JOAO PRADO',
            'tipo_pessoa' => 'PF', 'fontes' => ['MS' => ['cnd_federal']], 'lotes' => []]]]);

    $dados = app(App\Services\Relatorios\MontarRelatorioImovel::class)->dados($pedido);
    $textos = array_column($dados['semaforo']['gatilhos'], 'texto');

    expect($dados['semaforo']['cor'])->toBe('vermelho')
        ->and($textos)->toContain('Outro dono PEDRO LIMA: alto risco nas certidões e processos.')
        ->and($textos)->toContain('PEDRO LIMA consta como dono na matrícula e não foi informado como vendedor. Consultamos as certidões e os processos dele mesmo assim.')
        ->and(collect($dados['achadosMatricula'])->pluck('papel')->all())->toBe(['co_dono', 'conjuge'])
        ->and($dados['vendedores'])->toHaveCount(1)
        ->and($dados['donos'])->toBe([]);
});

it('PDF mostra "Achado na matrícula", o vínculo e quem ficou de fora com o motivo em palavras', function () {
    $pedido = pmMontagem($this->dono, pmLeitura(), [
        'pessoas' => [pmVendedor(), pmCoDono()],
        'pessoas_fora' => [
            ['nome' => 'JOAO PRADO', 'documento' => PM_CPF3, 'papel' => 'conjuge', 'vinculo' => 'cônjuge de MARIA DA SILVA', 'motivo' => 'separacao_de_bens'],
            ['nome' => 'ANA COSTA', 'documento' => null, 'papel' => 'co_dono', 'vinculo' => 'também é dono', 'motivo' => 'sem_documento'],
            ['nome' => 'LUIS COSTA', 'documento' => R2_CNPJ, 'papel' => 'co_dono', 'vinculo' => 'também é dono', 'motivo' => 'acima_do_limite'],
        ]]);

    $html = view('reports.relatorio.imovel', app(App\Services\Relatorios\MontarRelatorioImovel::class)->dados($pedido) + ['coberturaEntrega' => []])->render();

    expect($html)->toContain('Achado na matrícula')->toContain('50% do imóvel')->toContain('PEDRO LIMA')
        ->toContain('Casamento com separação de bens: pode não precisar assinar')
        ->toContain('CPF ou CNPJ ilegível na matrícula')
        ->toContain('Acima do limite de 3 pessoas por pedido')
        ->toContain('Consultamos as certidões e os processos dele')
        ->not->toContain('Inclua como vendedor')
        ->not->toContain('—');
});

it('penhora com processo arquivado continua vermelha e o texto manda pedir a baixa no cartório', function () {
    $leitura = pmLeitura(['onus_vigentes' => pmPenhora()]);
    $pedido = pmMontagem($this->dono, $leitura, ['processos_onus' => [
        ['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução de Título Extrajudicial',
            'situacao' => 'arquivado', 'valor' => 15000.5, 'partes' => ['BANCO X', 'MARIA DA SILVA'],
            'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Arquivado Definitivamente'], 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X'],
    ]]);

    $dados = app(App\Services\Relatorios\MontarRelatorioImovel::class)->dados($pedido);
    $textos = array_column($dados['semaforo']['gatilhos'], 'texto');
    $html = view('reports.relatorio.imovel', $dados + ['coberturaEntrega' => []])->render();

    expect($dados['semaforo']['cor'])->toBe('vermelho')
        ->and($textos)->toContain('O processo 0001234-56.2019.8.12.0001 terminou, mas a penhora continua registrada na matrícula. Peça a baixa no cartório antes da escritura.')
        ->and($textos)->not->toContain('Penhora em vigor (Av.5).')
        ->and($html)->toContain('Processos dos ônus')->toContain('TJMS')->toContain('Arquivado')->toContain('Arquivado Definitivamente');
});

it('achados.pessoas e achados.processos_onus saem no formato do contrato e nunca levam path de arquivo', function () {
    $processo = ['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => false, 'motivo' => 'sem_resposta', 'classe' => null, 'situacao' => null,
        'valor' => null, 'partes' => [], 'ultima_movimentacao' => null, 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X'];
    $pedido = pmMontagem($this->dono, pmLeitura(['onus_vigentes' => pmPenhora()]), [
        'pessoas' => [pmVendedor(), pmCoDono()],
        'pessoas_fora' => [['nome' => 'JOAO PRADO', 'documento' => PM_CPF3, 'papel' => 'conjuge', 'vinculo' => 'cônjuge de MARIA DA SILVA', 'motivo' => 'separacao_de_bens']],
        'donos_sem_documento' => [['nome' => 'ANTIGO DONO', 'ato' => 'R.2', 'data' => '10/03/2023']],
        'processos_onus' => [$processo],
    ]);

    app(App\Services\Relatorios\MontarRelatorioImovel::class)->gerar($pedido);
    $achados = (array) $pedido->fresh()->achados;
    $pessoas = collect($achados['pessoas']);

    // jsonb não guarda a ordem das chaves: compara o conjunto.
    $chaves = fn (array $a) => collect(array_keys($a))->sort()->values()->all();
    expect($pessoas->map($chaves)->unique()->values()->all())
        ->toBe([$chaves(array_flip(['documento', 'nome', 'tipo_pessoa', 'papel', 'origem', 'vinculo', 'consultada', 'motivo', 'fontes', 'processos', 'protestos']))])
        ->and($pessoas->map(fn ($p) => [$p['papel'], $p['origem'], $p['consultada'], $p['motivo']])->all())->toBe([
            ['vendedor', 'informado', true, null], ['co_dono', 'matricula', true, null],
            ['conjuge', 'matricula', false, 'separacao_de_bens'], ['dono_anterior', 'matricula', false, 'sem_documento'],
        ])
        ->and($chaves($pessoas->first()['fontes'][0]))->toBe($chaves(array_flip(['chave', 'rotulo', 'grupo', 'situacao', 'status_texto', 'detalhe'])))
        ->and($achados['processos_onus'])->toEqual([$processo])
        ->and(json_encode($achados))->not->toContain('path')->not->toContain('comprovante');
});
