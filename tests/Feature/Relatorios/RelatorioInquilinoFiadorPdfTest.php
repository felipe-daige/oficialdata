<?php

use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Relatorios\ExecutarFiadorLocacao;
use App\Services\Relatorios\LeituraRelatorio;
use App\Services\Relatorios\MontarRelatorioInquilino;
use App\Support\Reports\AnexosPdf;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FiadorTeste;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R4 com fiador, Task 4: montagem e PDF (docs/produtos/relatorios/r4-inquilino.md). Sem chamada
 * paga: lotes gravados como o motor gravaria, leitura da matrícula já pronta.
 */

const FIADOR_FRASE_SUGESTAO = 'Fiança com ressalvas: resolva os pontos do fiador ou peça seguro-fiança ou caução.';

beforeEach(function () {
    Storage::fake('local');
    config()->set('services.gemini.key', '');
    FiadorTeste::catalogo();
    // Sem pymupdf no teste: a cópia sem o requerente "falha" e o relatório sai sem o anexo.
    $sem = Mockery::mock(DocumentoSemRequerente::class);
    $sem->shouldReceive('paraEntrega')->andReturn(null);
    app()->instance(DocumentoSemRequerente::class, $sem);
});

if (! function_exists('fiadorPedidoMontado')) {
    /** Inquilino limpo (verde) e fiador dono do imóvel com o cônjuge e uma hipoteca (amarelo). */
    function fiadorPedidoMontado(bool $comFiador = true): RelatorioPedido
    {
        $dono = User::factory()->create(['is_admin' => true]);
        $pedido = FiadorTeste::pedidoR4($dono, [
            'principal' => ['MS' => ['credito_score_pf', 'renda_presumida', 'pgfn_devedores']],
            'processos' => ['MS' => ['tjms_esaj_primeiro_grau']],
        ], etapa: RelatorioPedido::ETAPA_MONTAGEM, comFiador: $comFiador);
        $pedido->update(['dados_identificacao' => ['nome' => 'MARIA INQUILINA', 'uf' => 'MS', 'nascimento_confirmado' => true, 'situacao' => 'REGULAR']]);
        $limpo = fn (array $chaves) => array_fill_keys($chaves, ['status' => 'Negativa', 'nada_consta' => true]);
        FiadorTeste::lote($pedido, 'principal', [
            'credito_score_pf' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'score' => 780],
            'renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false, 'classe_economica' => 'B', 'renda_presumida' => 'R$ 10.000,00'],
            '_fontes_meta' => array_fill_keys(['credito_score_pf', 'renda_presumida', 'pgfn_devedores'], ['status' => 'sucesso']),
        ] + $limpo(['pgfn_devedores']));
        FiadorTeste::lote($pedido, 'processos', ['tjms_esaj_primeiro_grau' => ['status' => 'Negativa', 'total_registros' => 0, 'processos' => []],
            '_fontes_meta' => ['tjms_esaj_primeiro_grau' => ['status' => 'sucesso']]]);
        if (! $comFiador) {
            return $pedido->fresh();
        }

        $matricula = FiadorTeste::loteMatricula($dono, pdf: true);
        $path = data_get(ConsultaResultado::where('consulta_lote_id', $matricula->id)->first()->resultado_dados, 'registradores_matricula.comprovante_arquivo');
        $leitura = MatriculaLeitura::create(['account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id,
            'user_id' => $dono->id, 'arquivo_path' => $path, 'arquivo_sha256' => str_repeat('f', 64), 'status' => 'concluida', 'origem' => 'relatorio',
            'leitura' => ['imovel' => ['matricula' => '555'], 'proprietarios_atuais' => [
                ['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR, 'ato' => 'R.2'],
                ['nome' => 'ANA CONJUGE DA SILVA', 'documento' => FiadorTeste::CONJUGE, 'ato' => 'R.2'],
            ], 'cadeia' => [], 'onus_vigentes' => [['ato' => 'R.6', 'tipo' => 'hipoteca', 'credor' => 'BANCO Y']], 'onus_cancelados' => []], 'alertas' => []]);
        FiadorTeste::lote($pedido, ExecutarFiadorLocacao::LOTES_PESSOA, [
            'cadastro_quod' => ['status' => 'Positiva', 'registros' => [['tipo' => 'Telefone', 'contato' => '(67) 98888-7777'],
                ['tipo' => 'Endereço', 'contato' => 'RUA DO FIADOR SECRETA, 10'], ['tipo' => 'E-mail', 'contato' => 'fiador@segredo.test']]],
            'credito_score_pf' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'score' => 720],
            'renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false, 'classe_economica' => 'A', 'renda_presumida' => 'R$ 15.000,00', 'profissao' => 'PROFISSAO SECRETA'],
            'tjms_esaj_primeiro_grau' => ['status' => 'Negativa', 'total_registros' => 0, 'processos' => []],
            '_fontes_meta' => array_fill_keys(['credito_score_pf', 'renda_presumida', 'pgfn_devedores', 'tjms_esaj_primeiro_grau'], ['status' => 'sucesso']),
        ] + $limpo(['pgfn_devedores']));
        $pedido->refresh();
        $comp = (array) $pedido->composicao;
        $comp['fiador'] = ['estado' => ExecutarFiadorLocacao::ESTADO_PRONTO, 'iniciado_em' => now()->toIso8601String(), 'leitura_id' => $leitura->id,
            'documento' => ['path' => $path, 'resultado_id' => 1],
            'fontes' => ['MS' => ['credito_score_pf', 'renda_presumida', 'pgfn_devedores', 'tjms_esaj_primeiro_grau']]];
        $lotes = (array) $pedido->lotes;
        $lotes[ExecutarFiadorLocacao::LOTES_MATRICULA] = [$matricula->id];
        $pedido->update(['composicao' => $comp, 'lotes' => $lotes]);

        return $pedido->fresh();
    }
}

it('PDF com fiador mostra imóvel conferido, ônus, quem assina e a sugestão', function () {
    $dados = app(MontarRelatorioInquilino::class)->dados(fiadorPedidoMontado());

    expect($dados['parecer']['cor'])->toBe('verde')
        ->and($dados['fiador']['parecer']['cor'])->toBe('amarelo')
        ->and($dados['fiador']['donos'])->toBe(['JOAO FIADOR DA SILVA', 'ANA CONJUGE DA SILVA'])
        ->and($dados['garantia'])->toBe(FIADOR_FRASE_SUGESTAO);

    $html = view('reports.relatorio.inquilino', $dados)->render();
    expect($html)->toContain('Fiador')->toContain('Matrícula 555')->toContain('Fiador com ressalvas')
        ->toContain('só a parte do fiador responde pela dívida')->toContain('ANA CONJUGE DA SILVA')->toContain('Hipoteca')
        ->toContain('Sugestão de garantia')->toContain(FIADOR_FRASE_SUGESTAO)
        ->not->toContain('98888-7777')->not->toContain('RUA DO FIADOR SECRETA')->not->toContain('fiador@segredo.test')
        ->not->toContain('PROFISSAO SECRETA')->not->toContain('—');
});

it('fiador pessoa física leva o aviso da autorização do cônjuge; PJ não', function () {
    $dados = app(MontarRelatorioInquilino::class)->dados(fiadorPedidoMontado());
    $aviso = 'Fiador casado: a fiança só vale com a autorização do cônjuge, salvo no regime de separação absoluta de bens (Código Civil, art. 1.647, III).';

    expect(App\Services\Relatorios\ParecerFiador::AVISO_CONJUGE)->toBe($aviso)
        ->and(view('reports.relatorio.inquilino', $dados)->render())->toContain($aviso);
    $dados['fiador']['tipo_pessoa'] = 'PJ';
    expect(view('reports.relatorio.inquilino', $dados)->render())->not->toContain('autorização do cônjuge');
});

it('pedido da Ficha leva a marca e o número da Ficha, e o fiador em conferência não fala em saldo', function () {
    $pedido = fiadorPedidoMontado();
    $comp = (array) $pedido->composicao;
    $comp['marca'] = App\Support\Reports\MarcaPdf::FICHA;
    $comp['ficha_pedido'] = 77;
    $comp['fiador']['estado'] = ExecutarFiadorLocacao::ESTADO_CONFERENCIA;
    $pedido->update(['composicao' => $comp]);

    $dados = app(MontarRelatorioInquilino::class)->dados($pedido->fresh());
    $html = view('reports.relatorio.inquilino', $dados)->render();
    $textos = collect($dados['fiador']['parecer']['gatilhos'])->pluck('texto')->implode(' ');

    expect($dados['marcaPdf']->ficha)->toBeTrue()
        ->and($html)->toContain('Pedido #77')->toContain($dados['marcaPdf']->nome)->not->toContain('saldo')
        ->and($textos)->toContain('A matrícula do imóvel do fiador ainda não chegou: nossa equipe confere com o cartório e responde pelo e-mail do seu pedido.');
});

it('sem fiador o PDF não tem a seção', function () {
    $dados = app(MontarRelatorioInquilino::class)->dados(fiadorPedidoMontado(false));
    $html = view('reports.relatorio.inquilino', $dados)->render();

    expect($dados['fiador'])->toBeNull()
        ->and($html)->not->toContain('Sugestão de garantia')->not->toContain('Parecer do fiador');
});

it('achados guardam fiador e garantia e o semáforo continua o do inquilino', function () {
    $pedido = fiadorPedidoMontado();

    app(MontarRelatorioInquilino::class)->gerar($pedido);
    $pronto = $pedido->fresh();

    expect($pronto->status)->toBe('pronto')
        ->and($pronto->semaforo)->toBe('verde')
        ->and(data_get($pronto->achados, 'parecer.cor'))->toBe('verde')
        ->and(data_get($pronto->achados, 'fiador.cor'))->toBe('amarelo')
        ->and(data_get($pronto->achados, 'fiador.rotulo'))->toBe('Fiador com ressalvas')
        ->and(collect(data_get($pronto->achados, 'fiador.gatilhos'))->pluck('texto')->implode(' '))->toContain('só a parte do fiador responde pela dívida')
        ->and(data_get($pronto->achados, 'garantia'))->toBe(FIADOR_FRASE_SUGESTAO)
        ->and($pronto->leitura_ia)->toContain('Fiador: Fiador com ressalvas.');
});

it('sem fiador os achados não mudam', function () {
    $pedido = fiadorPedidoMontado(false);

    app(MontarRelatorioInquilino::class)->gerar($pedido);

    // `pessoas` (15/12/2026) leva só o inquilino quando não há fiador.
    expect(array_keys((array) $pedido->fresh()->achados))->toEqualCanonicalizing(['parecer', 'aluguel', 'pessoas', 'conta'])
        ->and(collect(data_get($pedido->fresh()->achados, 'pessoas'))->pluck('papel')->all())->toBe(['inquilino']);
});

it('a matrícula do fiador entra anexa, sem o requerente, e o PDF cresce em páginas', function () {
    if (! AnexosPdf::disponivel()) {
        $this->markTestSkipped('poppler-utils ausente neste container');
    }
    $pedido = fiadorPedidoMontado();
    $path = data_get($pedido->composicao, 'fiador.documento.path');
    Storage::disk('local')->put($path, Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>MATRICULA DO FIADOR p1</p><div style="page-break-before:always">MATRICULA DO FIADOR p2</div>')->output());

    app(MontarRelatorioInquilino::class)->gerar($pedido);
    $semAnexo = (int) $pedido->fresh()->paginas;

    $copia = tempnam(sys_get_temp_dir(), 'fiador').'.pdf';
    $sem = Mockery::mock(DocumentoSemRequerente::class);
    $sem->shouldReceive('paraEntrega')->once()->with(Storage::disk('local')->path($path), 'registradores_matricula')
        ->andReturnUsing(function () use ($copia, $path) {
            copy(Storage::disk('local')->path($path), $copia);

            return $copia;
        });
    app()->instance(DocumentoSemRequerente::class, $sem);
    app(MontarRelatorioInquilino::class)->gerar($pedido->fresh());

    $arquivo = tempnam(sys_get_temp_dir(), 'r4');
    file_put_contents($arquivo, Storage::disk('local')->get($pedido->fresh()->arquivo_path));
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);

    expect((int) $pedido->fresh()->paginas)->toBe($semAnexo + 2)
        ->and($texto)->toContain('MATRICULA DO FIADOR p2')
        ->and(file_exists($copia))->toBeFalse();
});

it('leitura por regra cita o fiador', function () {
    $texto = app(LeituraRelatorio::class)->porRegra(['tipo' => 'inquilino', 'alvo' => ['nome' => 'Fulano'],
        'parecer' => ['cor' => 'verde', 'rotulo' => 'Aprovar', 'gatilhos' => []],
        'fiador' => ['rotulo' => 'Fiador confirmado', 'gatilhos' => []]]);

    expect($texto)->toContain('Fiador: Fiador confirmado.')
        ->and(app(LeituraRelatorio::class)->porRegra(['tipo' => 'inquilino', 'alvo' => ['nome' => 'Fulano'],
            'parecer' => ['cor' => 'verde', 'rotulo' => 'Aprovar', 'gatilhos' => []]]))->not->toContain('Fiador:');
});

if (! function_exists('fiadorQuod')) {
    /** Troca o cadastro do bureau gravado no lote da pessoa do fiador. */
    function fiadorQuod(RelatorioPedido $pedido, array $quod): void
    {
        $r = ConsultaResultado::whereIn('consulta_lote_id', $pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA))->firstOrFail();
        $dados = (array) $r->resultado_dados;
        $dados['cadastro_quod'] = array_merge((array) ($dados['cadastro_quod'] ?? []), $quod);
        $r->update(['resultado_dados' => $dados]);
    }
}

it('o fiador é conferido na matrícula pelo nome que a base dá ao CPF, não pelo digitado', function () {
    $pedido = fiadorPedidoMontado();
    MatriculaLeitura::find(data_get($pedido->composicao, 'fiador.leitura_id'))->update(['leitura' => ['imovel' => ['matricula' => '555'],
        'proprietarios_atuais' => [['nome' => 'JOAO FIADOR DA SILVA', 'ato' => 'R.2']], 'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []]]);
    fiadorQuod($pedido, ['nome' => 'PEDRO OUTRO NOME']);

    $fiador = app(MontarRelatorioInquilino::class)->dados($pedido->fresh())['fiador'];

    expect($fiador['parecer']['cor'])->toBe('vermelho')
        ->and(collect($fiador['parecer']['gatilhos'])->pluck('texto')->implode(' '))->toContain('não consta como dono atual');
});

it('CPF do fiador irregular na base acende o parecer do fiador', function () {
    $pedido = fiadorPedidoMontado();
    fiadorQuod($pedido, ['nome' => 'JOAO FIADOR DA SILVA', 'situacao_origem' => 'CANCELADA']);

    $fiador = app(MontarRelatorioInquilino::class)->dados($pedido->fresh())['fiador'];

    expect($fiador['parecer']['cor'])->toBe('vermelho')
        ->and(collect($fiador['parecer']['gatilhos'])->pluck('texto')->implode(' '))->toContain('Fiador: Situação cadastral irregular');
});

/*
 * Pessoas da matrícula no fiador (14/12/2026): a montagem lê a outorga na qualificação do fiador, avalia
 * quem a matrícula mostrou e grava pessoas e processos no formato do R2.
 */
if (! function_exists('fpmCasado')) {
    /** A leitura do fixture com o fiador casado em comunhão com ANA, que também é dona. */
    function fpmCasado(RelatorioPedido $pedido): void
    {
        $leitura = MatriculaLeitura::find(data_get($pedido->composicao, 'fiador.leitura_id'));
        $l = (array) $leitura->leitura;
        $l['proprietarios_atuais'][0] += ['estado_civil' => 'casado', 'regime_bens' => 'comunhão parcial de bens',
            'conjuge' => ['nome' => 'ANA CONJUGE DA SILVA', 'documento' => FiadorTeste::CONJUGE, 'documento_ilegivel' => false]];
        $leitura->update(['leitura' => $l]);
    }
}

it('fiador casado na matrícula acende a assinatura do cônjuge, sem repetir a cônjuge como outro dono', function () {
    $pedido = fiadorPedidoMontado();
    fpmCasado($pedido);

    $gatilhos = collect(app(MontarRelatorioInquilino::class)->dados($pedido->fresh())['fiador']['parecer']['gatilhos'])->pluck('texto');

    expect($gatilhos)->toContain('O fiador é casado com ANA CONJUGE DA SILVA: o cônjuge precisa assinar a fiança junto, senão a garantia não vale (Súmula 332 do STJ).')
        ->and($gatilhos->implode(' '))->not->toContain('só a parte do fiador');
});

it('fiador pessoa jurídica nunca leva o gatilho do cônjuge', function () {
    $pedido = fiadorPedidoMontado();
    fpmCasado($pedido);
    $comp = (array) $pedido->fresh()->composicao;
    data_set($comp, 'opcoes.fiador.tipo_pessoa', 'PJ');
    $pedido->update(['composicao' => $comp]);

    $gatilhos = collect(app(MontarRelatorioInquilino::class)->dados($pedido->fresh())['fiador']['parecer']['gatilhos'])->pluck('texto')->implode(' ');

    expect($gatilhos)->not->toContain('O fiador é casado');
});

it('achados.pessoas traz o inquilino e o fiador com as fontes, no formato do R2 (página Pessoas da Ficha)', function () {
    $pedido = fiadorPedidoMontado();

    app(MontarRelatorioInquilino::class)->gerar($pedido->fresh());
    $pessoas = collect(data_get($pedido->fresh()->achados, 'pessoas'));
    $chaves = fn (array $a) => collect(array_keys($a))->sort()->values()->all();

    expect($pessoas->map(fn ($p) => [$p['papel'], $p['documento'], $p['origem'], $p['consultada']])->all())
        ->toBe([['inquilino', $pedido->documento, 'informado', true], ['fiador', FiadorTeste::FIADOR, 'informado', true]])
        ->and($pessoas->map($chaves)->unique()->values()->all())
        ->toBe([$chaves(array_flip(['documento', 'nome', 'tipo_pessoa', 'papel', 'origem', 'vinculo', 'consultada', 'motivo', 'fontes', 'processos', 'protestos']))])
        ->and(collect($pessoas[0]['fontes'])->pluck('grupo', 'chave')->all())->toMatchArray(['pgfn_devedores' => 'divida', 'tjms_esaj_primeiro_grau' => 'processos'])
        ->and($pessoas[0]['nome'])->toBe('MARIA INQUILINA')
        ->and(json_encode($pessoas->all()))->not->toContain('lotes');
});

it('achados.fiador grava pessoas e processos dos ônus no formato do R2, sem lote nem arquivo', function () {
    $pedido = fiadorPedidoMontado();
    $lote = FiadorTeste::lote($pedido, ExecutarFiadorLocacao::LOTES_PESSOAS_MATRICULA, [
        'protestos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2, 'comprovante_arquivo' => 'comprovantes/x/segredo.pdf'],
        '_fontes_meta' => ['protestos' => ['status' => 'sucesso']],
    ]);
    $processo = ['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução', 'situacao' => 'em_andamento',
        'valor' => 1000.0, 'partes' => ['BANCO X'], 'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Juntada'], 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X'];
    $comp = (array) $pedido->fresh()->composicao;
    $comp['fiador'] += [
        'pessoas' => [['papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel', 'ato' => 'R.2', 'documento' => '12345678909', 'nome' => 'PEDRO IRMAO',
            'tipo_pessoa' => 'PF', 'fontes' => ['MS' => ['protestos']], 'lotes' => [$lote->id]]],
        'pessoas_fora' => [['nome' => 'LUCIA SEM CPF', 'documento' => null, 'papel' => 'co_dono', 'vinculo' => 'também é dono', 'motivo' => 'sem_documento']],
        'processos_onus' => [$processo], 'processos_onus_status' => 'pronto', 'pessoas_iniciado_em' => now()->toIso8601String(),
    ];
    $pedido->update(['composicao' => $comp]);

    app(MontarRelatorioInquilino::class)->gerar($pedido->fresh());
    $achados = (array) $pedido->fresh()->achados;
    $pessoas = collect(data_get($achados, 'fiador.pessoas'));
    $chaves = fn (array $a) => collect(array_keys($a))->sort()->values()->all();

    expect($pessoas->map($chaves)->unique()->values()->all())
        ->toBe([$chaves(array_flip(['documento', 'nome', 'tipo_pessoa', 'papel', 'origem', 'vinculo', 'consultada', 'motivo', 'fontes', 'processos', 'protestos']))])
        ->and($pessoas->map(fn ($p) => [$p['papel'], $p['consultada'], $p['motivo']])->all())->toBe([['co_dono', true, null], ['co_dono', false, 'sem_documento']])
        ->and(data_get($achados, 'fiador.processos_onus'))->toEqual([$processo])
        ->and(collect(data_get($achados, 'fiador.gatilhos'))->pluck('texto')->implode(' '))->toContain('Outro dono PEDRO IRMAO')
        ->and(json_encode($achados))->not->toContain('segredo.pdf')->not->toContain('"lotes"');
});

if (! function_exists('fpmComAchados')) {
    /** O fixture com PEDRO (outro dono consultado), LUCIA (sem CPF) e a penhora do Av.5 lida no TJMS. */
    function fpmComAchados(RelatorioPedido $pedido): void
    {
        $lote = FiadorTeste::lote($pedido, ExecutarFiadorLocacao::LOTES_PESSOAS_MATRICULA, [
            'protestos' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0], '_fontes_meta' => ['protestos' => ['status' => 'sucesso']],
        ]);
        $comp = (array) $pedido->fresh()->composicao;
        $comp['fiador'] += [
            'pessoas' => [['papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel', 'ato' => 'R.2', 'documento' => '12345678909', 'nome' => 'PEDRO IRMAO',
                'tipo_pessoa' => 'PF', 'fontes' => ['MS' => ['protestos']], 'lotes' => [$lote->id]]],
            'pessoas_fora' => [['nome' => 'LUCIA SEM CPF', 'documento' => null, 'papel' => 'co_dono', 'vinculo' => 'também é dono', 'motivo' => 'sem_documento']],
            'processos_onus' => [['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução Fiscal',
                'situacao' => 'em_andamento', 'valor' => 1000.0, 'partes' => ['BANCO X'], 'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Juntada de petição'],
                'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X']],
            'processos_onus_status' => 'pronto', 'pessoas_iniciado_em' => now()->toIso8601String(),
        ];
        $pedido->update(['composicao' => $comp]);
    }
}

it('PDF do fiador mostra cônjuge e outros donos, quem ficou de fora e os processos dos ônus', function () {
    $pedido = fiadorPedidoMontado();
    fpmComAchados($pedido);

    $html = view('reports.relatorio.inquilino', app(MontarRelatorioInquilino::class)->dados($pedido->fresh()))->render();

    expect($html)->toContain('Cônjuge e outros donos')->toContain('Achado na matrícula')->toContain('PEDRO IRMAO')->toContain('50% do imóvel')
        ->toContain('LUCIA SEM CPF')->toContain('CPF ou CNPJ ilegível na matrícula')
        ->toContain('Processos dos ônus')->toContain('0001234-56.2019.8.12.0001')->toContain('TJMS')->toContain('Em andamento')->toContain('Juntada de petição')
        ->not->toContain('—');
});

it('fiador casado: o PDF diz quem assina a fiança e tira o aviso genérico', function () {
    $pedido = fiadorPedidoMontado();
    fpmCasado($pedido);

    $html = view('reports.relatorio.inquilino', app(MontarRelatorioInquilino::class)->dados($pedido->fresh()))->render();

    expect($html)->toContain('Assinatura do cônjuge')->toContain('Precisa assinar a fiança: ANA CONJUGE DA SILVA')
        ->not->toContain(App\Services\Relatorios\ParecerFiador::AVISO_CONJUGE)
        // A cônjuge também é dona: a linha "Outros donos" não diz que só a parte do fiador responde.
        ->not->toContain('só a parte do fiador');
});

it('outro dono: o PDF não diz mais que ele assina a fiança', function () {
    $html = view('reports.relatorio.inquilino', app(MontarRelatorioInquilino::class)->dados(fiadorPedidoMontado()))->render();

    expect($html)->toContain('Outros donos')->toContain('ANA CONJUGE DA SILVA')->not->toContain('Precisa assinar a fiança');
});
