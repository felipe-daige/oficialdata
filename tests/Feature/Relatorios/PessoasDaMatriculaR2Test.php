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

it('modo anunciar, escritura e vigia não chamam o plano', function (string $modo) {
    r2Leitor('concluida', pmLeitura(['onus_vigentes' => pmPenhora()]));
    $abertos = [];
    pmR2Lotes($abertos);
    $pedido = pmPedido($this->dono, modo: $modo);

    app(ExecutarRelatorioImovel::class)->executar($pedido);
    $comp = (array) $pedido->fresh()->composicao;

    expect(collect($comp['pessoas'] ?? [])->pluck('papel')->unique()->values()->all())->not->toContain('co_dono')->not->toContain('conjuge')
        ->and(collect($abertos)->pluck('documento')->all())->not->toContain(R2_CPF2)->not->toContain(PM_CPF3)
        ->and($comp)->not->toHaveKey('pessoas_fora')->not->toHaveKey('processos_onus');
    Bus::assertNotDispatched(ConsultarProcessosOnusJob::class);
})->with(['anunciar', 'escritura', 'vigia']);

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
