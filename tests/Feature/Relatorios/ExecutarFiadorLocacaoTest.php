<?php

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\ExecutarFiadorLocacao;
use App\Services\Relatorios\ExecutarRelatorioInquilino;
use App\Services\Relatorios\ProcessoDoOnus;
use App\Services\Relatorios\RelatorioPedidoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FiadorTeste;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R4 com fiador, Task 2: a matrícula e as consultas do fiador andam DENTRO do pedido do inquilino
 * (docs/produtos/relatorios/r4-inquilino.md). Sem chamada paga: lotes, leitor e catálogo falsos.
 */

beforeEach(function () {
    Bus::fake([GerarRelatorioJob::class]);
    Storage::fake('local');
    FiadorTeste::catalogo();
    FiadorTeste::lotes();
});

if (! function_exists('fiadorEstado')) {
    function fiadorEstado(RelatorioPedido $pedido): ?string
    {
        return data_get($pedido->fresh()->composicao, 'fiador.estado');
    }

    /** Pedido com o fiador já iniciado e a matrícula num lote próprio. */
    function fiadorEmDocumento(User $dono, $loteMatricula, array $fiador = []): RelatorioPedido
    {
        $pessoa = App\Models\ConsultaLote::create(['user_id' => $dono->id, 'status' => App\Models\ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'fiador-p-'.uniqid()]);

        return FiadorTeste::pedidoR4($dono,
            ['fiador' => $fiador + ['estado' => ExecutarFiadorLocacao::ESTADO_DOCUMENTO, 'iniciado_em' => now()->toIso8601String(), 'fontes' => ['MS' => ['credito_score_pf']]]],
            [ExecutarFiadorLocacao::LOTES_MATRICULA => [$loteMatricula->id], ExecutarFiadorLocacao::LOTES_PESSOA => [$pessoa->id]],
            RelatorioPedido::ETAPA_PROCESSOS);
    }
}

it('iniciar abre a matrícula e a pessoa do fiador uma vez só', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono);
    $fiador = app(ExecutarFiadorLocacao::class);

    $fiador->iniciar($pedido);
    $fiador->iniciar($pedido->fresh());
    $pedido->refresh();

    $matricula = App\Models\ConsultaLote::find($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA)[0]);
    $pessoa = App\Models\ConsultaLote::find($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA)[0]);
    expect($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA))->toHaveCount(1)
        ->and($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA))->toHaveCount(1)
        ->and($matricula->fontes_selecionadas)->toBe(['registradores_matricula'])
        ->and($pessoa->fontes_selecionadas)->toContain('credito_score_pf', 'renda_presumida', 'tjms_esaj_primeiro_grau')
        ->and(data_get($pedido->composicao, 'fiador.estado'))->toBe('documento')
        ->and(array_keys((array) data_get($pedido->composicao, 'fiador.fontes')))->toBe(['MS'])
        // Os lotes do fiador não entram nos do inquilino: o PDF dele lê só `todosLotes()`.
        ->and($pedido->todosLotes())->toBe([]);
});

it('pedido sem fiador não abre nada', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono, comFiador: false);

    app(ExecutarFiadorLocacao::class)->iniciar($pedido);

    expect($pedido->fresh()->lotes)->toBeEmpty()
        ->and(app(ExecutarFiadorLocacao::class)->avancar($pedido->fresh()))->toBeTrue();
});

it('matrícula entregue: pede a leitura e libera a montagem quando a pessoa fecha', function () {
    FiadorTeste::leitor('concluida', ['proprietarios_atuais' => [['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR, 'ato' => 'R.2']], 'onus_vigentes' => []]);
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();
    $comp = $pedido->fresh()->composicao;

    expect(data_get($comp, 'fiador.estado'))->toBe('pronto')
        ->and(data_get($comp, 'fiador.leitura_id'))->not->toBeNull()
        ->and(data_get($comp, 'fiador.documento.path'))->toStartWith("comprovantes/{$dono->id}/")
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});

it('pessoa do fiador em aberto segura a montagem até o teto', function () {
    FiadorTeste::leitor('concluida', ['proprietarios_atuais' => [], 'onus_vigentes' => []]);
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));
    $pessoa = $pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA);
    FiadorTeste::lotes(fn (array $ids) => $ids !== $pessoa);

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeFalse()
        ->and(fiadorEstado($pedido))->toBe('pronto');

    $this->travel(61)->minutes();
    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido->fresh()))->toBeTrue();
});

it('matrícula recusada sem ato devolve emolumento e leitura uma vez', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Cartório recusou'], ['billable' => false, 'status' => 'fatal']);
    $pedido = fiadorEmDocumento($dono, $lote);
    $fiador = app(ExecutarFiadorLocacao::class);

    expect($fiador->avancar($pedido))->toBeTrue();
    expect($fiador->avancar($pedido->fresh()))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('sem_matricula')
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_matricula'))->toBe(37.85)
        ->and((float) $dono->fresh()->credits)->toBe(37.85);
});

it('matrícula paga ainda em emissão no teto fica em conferência sem devolver', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']);
    ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'ri/vm/pedido/teste', 'fonte_chave' => 'registradores_matricula',
        'custo_reais' => 22.95, 'billable' => true, 'consulta_lote_id' => $lote->id, 'origem' => 'consulta', 'created_at' => now()]);
    $pedido = fiadorEmDocumento($dono, $lote);

    $this->travel(61)->minutes();
    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('conferencia')
        ->and(data_get($pedido->fresh()->composicao, 'estornos_ufs'))->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(0.0);
});

it('EM_EMISSAO antes do teto espera', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeFalse()
        ->and(fiadorEstado($pedido))->toBe('documento');
});

it('leitura ilegível devolve 14,90 e segue', function () {
    FiadorTeste::leitor('ilegivel');
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('pronto')
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_leitura'))->toBe(14.9)
        ->and((float) $dono->fresh()->credits)->toBe(14.9);
});

it('montagem do R4 espera o fiador', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']));
    $pedido->update(['composicao' => array_merge((array) $pedido->composicao, ['processos' => ['MS' => ['tjms_esaj_primeiro_grau']], 'paginacao' => []])]);

    app(ExecutarRelatorioInquilino::class)->executar($pedido->fresh());

    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS);
    Bus::assertDispatched(GerarRelatorioJob::class);
});

it('pedido sem fiador vai direto para a montagem', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono, ['processos' => ['MS' => ['tjms_esaj_primeiro_grau']], 'paginacao' => []], etapa: RelatorioPedido::ETAPA_PROCESSOS, comFiador: false);

    app(ExecutarRelatorioInquilino::class)->executar($pedido);

    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_MONTAGEM);
});

it('certidões do inquilino abrem também o fiador', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono);

    app(ExecutarRelatorioInquilino::class)->executar($pedido);
    $pedido->refresh();

    expect($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA))->toHaveCount(1)
        ->and($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA))->toHaveCount(1)
        ->and($pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL))->not->toBeEmpty();
});

it('falha interna com a matrícula do fiador paga devolve só a parte nossa', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'EM_EMISSAO']);
    ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'ri/vm/pedido/teste', 'fonte_chave' => 'registradores_matricula',
        'custo_reais' => 22.95, 'billable' => true, 'consulta_lote_id' => $lote->id, 'origem' => 'consulta', 'created_at' => now()]);
    $pedido = fiadorEmDocumento($dono, $lote);

    app(RelatorioPedidoService::class)->estornarTotal($pedido, 'falha interna');

    expect((float) $dono->fresh()->credits)->toBe(68.0)
        ->and($pedido->fresh()->erro)->toContain('em conferência');
});

it('falha antes da matrícula do fiador devolve tudo', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $pedido = FiadorTeste::pedidoR4($dono);

    app(RelatorioPedidoService::class)->estornarTotal($pedido, 'identificação não concluída');

    expect((float) $dono->fresh()->credits)->toBe(90.95);
});

it('a pessoa do fiador leva a identificação que o preço já cobra', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = FiadorTeste::pedidoR4($dono);

    app(ExecutarFiadorLocacao::class)->iniciar($pedido);
    $pessoa = App\Models\ConsultaLote::find($pedido->fresh()->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA)[0]);

    expect($pessoa->fontes_selecionadas)->toContain('cadastro_quod');
});

it('matrícula excluída na abertura do lote é prova de não pagamento', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = App\Models\ConsultaLote::create(['user_id' => $dono->id, 'status' => App\Models\ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'fiador-x-'.uniqid(), 'fontes_selecionadas' => []]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => App\Models\ConsultaResultado::STATUS_PENDENTE, 'consultado_em' => now(),
        'resultado_dados' => ['_fontes_excluidas' => ['registradores_matricula' => ['motivo' => 'fora_cobertura', 'detalhe' => 'x', 'campos' => []]]]]);
    $pedido = fiadorEmDocumento($dono, $lote);

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('sem_matricula')
        ->and((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_matricula'))->toBe(37.85);
});

it('matrícula carimbada fora do ar na execução é prova de não pagamento', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'INDISPONIVEL', 'mensagem' => 'fora do ar'],
        ['status' => 'nao_aplicavel', 'billable' => null, 'codigo' => null, 'custo' => 0]);
    $pedido = fiadorEmDocumento($dono, $lote);

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();

    expect(fiadorEstado($pedido))->toBe('sem_matricula')
        ->and((float) $dono->fresh()->credits)->toBe(37.85);
});

it('a leitura devolvida segue o desconto do plano', function () {
    $dono = User::factory()->create(['is_admin' => true, 'credits' => 0]);
    $lote = FiadorTeste::loteMatricula($dono, ['status_consulta' => 'INDISPONIVEL'], ['billable' => false, 'status' => 'fatal']);
    $pedido = fiadorEmDocumento($dono, $lote);
    $comp = (array) $pedido->composicao;
    $comp['preco'] = ['bruto' => 68.0, 'fiador_bruto' => 39.0, 'nosso' => 13.6, 'emolumentos' => FiadorTeste::EMOLUMENTO, 'total' => 36.55];
    $pedido->update(['composicao' => $comp, 'preco_cobrado' => 36.55]);

    app(ExecutarFiadorLocacao::class)->avancar($pedido->fresh());

    // 22,95 de cartório + 14,90 × (13,60 / 68,00) da leitura.
    expect((float) data_get($pedido->fresh()->composicao, 'estornos_ufs.fiador_matricula'))->toBe(25.93);
});

/*
 * Pessoas da matrícula no fiador (docs/superpowers/specs/2026-12-14-pessoas-fiador-design.md, local):
 * depois da leitura, o cônjuge do fiador e os outros donos são consultados com o pacote do vendedor do R2,
 * e o processo de cada ônus judicial é lido pelo número.
 */
const FP_IRMAO = '12345678909';

if (! function_exists('fpLeitura')) {
    /** Leitura v2: fiador casado em comunhão (cônjuge com CPF) e um irmão dono da outra metade. */
    function fpLeitura(array $troca = [], array $onus = []): array
    {
        return array_replace([
            'versao_esquema' => 2,
            'proprietarios_atuais' => [
                ['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR, 'fracao' => '50%', 'ato' => 'R.2', 'estado_civil' => 'casado',
                    'regime_bens' => 'comunhão parcial de bens', 'conjuge' => ['nome' => 'ANA CONJUGE DA SILVA', 'documento' => FiadorTeste::CONJUGE, 'documento_ilegivel' => false]],
                ['nome' => 'PEDRO IRMAO', 'documento' => FP_IRMAO, 'fracao' => '50%', 'ato' => 'R.2'],
            ],
            'onus_vigentes' => $onus,
        ], $troca);
    }

    function fpPenhora(): array
    {
        return [['ato' => 'Av.5', 'tipo' => 'penhora', 'credor' => 'BANCO X', 'processo' => '0001234-56.2019.8.12.0001']];
    }

    /** Pacote do vendedor do R2 para uma pessoa física no estado do imóvel do fiador (MS). */
    function fpPacote(): array
    {
        return array_merge(...array_values(app(App\Services\Relatorios\ComposicaoImovel::class)->pessoa('compra', 'PF', 'MS')));
    }
}

it('leitura com cônjuge e co-dono abre um lote por pessoa achada, com o pacote do vendedor do R2', function () {
    FiadorTeste::leitor('concluida', fpLeitura());
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    app(ExecutarFiadorLocacao::class)->avancar($pedido);
    $pedido->refresh();
    $pessoas = (array) data_get($pedido->composicao, 'fiador.pessoas');
    $lotes = $pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOAS_MATRICULA);

    expect(fpPacote())->not->toBe([])
        ->and(array_column($pessoas, 'papel'))->toBe(['co_dono', 'conjuge'])
        ->and(array_column($pessoas, 'documento'))->toBe([FP_IRMAO, FiadorTeste::CONJUGE])
        ->and($pessoas[1]['vinculo'])->toBe('cônjuge de JOAO FIADOR DA SILVA')
        ->and($lotes)->toHaveCount(2)
        ->and(App\Models\ConsultaLote::find($lotes[0])->fontes_selecionadas)->toBe(fpPacote())
        ->and(data_get($pedido->composicao, 'fiador.processos_onus_status'))->toBe('pronto')
        ->and(data_get($pedido->composicao, 'fiador.pessoas_fora'))->toBe([])
        // Os lotes achados não entram nos do inquilino nem nos da pessoa do fiador.
        ->and($pedido->todosLotes())->toBe([])
        ->and($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA))->toHaveCount(1);
});

it('fiador sem ninguém achado não abre lote e libera a montagem', function () {
    FiadorTeste::leitor('concluida', fpLeitura(['proprietarios_atuais' => [['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR, 'ato' => 'R.2', 'estado_civil' => 'solteiro']]]));
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeTrue();
    $pedido->refresh();

    expect($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOAS_MATRICULA))->toBe([])
        ->and(data_get($pedido->composicao, 'fiador.pessoas'))->toBe([])
        ->and(data_get($pedido->composicao, 'fiador.processos_onus_status'))->toBe('pronto');
});

it('penhora com número CNJ despacha o job dos processos no caminho do fiador e segura a montagem', function () {
    Bus::fake([GerarRelatorioJob::class, ConsultarProcessosOnusJob::class]);
    FiadorTeste::leitor('concluida', fpLeitura([], fpPenhora()));
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    expect(app(ExecutarFiadorLocacao::class)->avancar($pedido))->toBeFalse();
    $comp = $pedido->fresh()->composicao;

    Bus::assertDispatched(ConsultarProcessosOnusJob::class, fn ($j) => $j->pedidoId === $pedido->id && $j->caminho === 'fiador.processos_onus');
    expect(data_get($comp, 'fiador.processos_onus_status'))->toBe('pendente')
        ->and(data_get($comp, 'fiador.processos_onus.0'))->toMatchArray(['numero' => '00012345620198120001', 'tribunal' => '8.12', 'pendente' => true, 'ato' => 'Av.5', 'tipo_onus' => 'penhora'])
        ->and(data_get($comp, 'processos_onus'))->toBeNull();
});

it('pessoas achadas em aberto seguram a montagem até 20 min; depois liberam e o processo pendente vira sem_resposta', function () {
    Bus::fake([GerarRelatorioJob::class, ConsultarProcessosOnusJob::class]);
    FiadorTeste::leitor('concluida', fpLeitura([], fpPenhora()));
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));
    // Só os lotes abertos pelo fiador agora (os achados) ficam em aberto.
    FiadorTeste::lotes(fn (array $ids) => App\Models\ConsultaLote::whereIn('id', $ids)->where('tab_id', 'like', 'fiador-l-%')->doesntExist());
    $fiador = app(ExecutarFiadorLocacao::class);

    expect($fiador->avancar($pedido))->toBeFalse();
    $this->travel(19)->minutes();
    expect($fiador->avancar($pedido->fresh()))->toBeFalse();
    $this->travel(2)->minutes();
    expect($fiador->avancar($pedido->fresh()))->toBeTrue();

    $comp = $pedido->fresh()->composicao;
    expect(data_get($comp, 'fiador.processos_onus_status'))->toBe('pronto')
        ->and(data_get($comp, 'fiador.processos_onus.0'))->toMatchArray(['consultado' => false, 'motivo' => 'sem_resposta'])
        ->and(data_get($comp, 'fiador.processos_onus.0'))->not->toHaveKey('pendente');
});

it('leitura antiga, sem o cônjuge, é relida antes de planejar; a nova não', function (?int $versao, int $leituras) {
    $leitura = fpLeitura();
    if ($versao === null) {
        unset($leitura['versao_esquema']);
    }
    $leitor = Mockery::mock(App\Services\Cartorio\LeituraMatricula::class)->makePartial();
    $leitor->shouldReceive('ler')->times($leituras)->andReturn(['status' => 'concluida', 'leitura' => $leitura, 'recusados' => 0, 'motivo' => null,
        'medicao' => ['modelo' => 't', 'tokens_entrada' => 1, 'tokens_saida' => 1, 'custo_reais' => 0.01, 'segundos' => 1]]);
    app()->instance(App\Services\Cartorio\LeituraMatricula::class, $leitor);
    $dono = User::factory()->create(['is_admin' => true]);
    $pedido = fiadorEmDocumento($dono, FiadorTeste::loteMatricula($dono, pdf: true));

    app(ExecutarFiadorLocacao::class)->avancar($pedido);

    expect(data_get($pedido->fresh()->composicao, 'fiador.pessoas'))->toHaveCount(2);
})->with(['v1 do acervo' => [null, 2], 'v2' => [2, 1]]);

it('o job no caminho do fiador grava em composicao.fiador.processos_onus e marca pronto', function () {
    $dono = User::factory()->create(['is_admin' => true]);
    $pendente = ['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => false, 'motivo' => null, 'classe' => null, 'situacao' => null,
        'valor' => null, 'partes' => [], 'ultima_movimentacao' => null, 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X', 'pendente' => true];
    $pedido = FiadorTeste::pedidoR4($dono, ['fiador' => ['estado' => 'pronto', 'processos_onus' => [$pendente], 'processos_onus_status' => 'pendente']]);
    $processos = Mockery::mock(ProcessoDoOnus::class);
    $processos->shouldReceive('consultar')->once()->with('00012345620198120001')->andReturn(['numero' => '00012345620198120001', 'tribunal' => '8.12',
        'consultado' => true, 'motivo' => null, 'classe' => 'Execução', 'situacao' => 'arquivado', 'valor' => 1000.0, 'partes' => ['BANCO X'],
        'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Arquivado Definitivamente']]);

    (new ConsultarProcessosOnusJob($pedido->id, 'fiador.processos_onus'))->handle($processos);
    $comp = $pedido->fresh()->composicao;

    expect(data_get($comp, 'fiador.processos_onus_status'))->toBe('pronto')
        ->and(data_get($comp, 'fiador.processos_onus.0'))->toMatchArray(['consultado' => true, 'situacao' => 'arquivado', 'ato' => 'Av.5', 'credor' => 'BANCO X'])
        ->and(data_get($comp, 'fiador.processos_onus.0'))->not->toHaveKey('pendente')
        ->and(data_get($comp, 'processos_onus'))->toBeNull()
        ->and(data_get($comp, 'fiador.estado'))->toBe('pronto');
});
