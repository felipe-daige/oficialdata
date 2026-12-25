<?php

use App\Jobs\Relatorios\ConsultarProcessosOnusJob;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Cartorio\ServentiaPorCns;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ConferenciaVendedor;
use App\Services\Relatorios\ExecutarRelatorioImovel;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\SemaforoImovel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

const TERRA_CAR = 'MS-5002704-0123456789ABCDEF0123456789ABCDEF';
const TERRA_CCIR = ['codigo_imovel' => '1234567890123', 'uf_sede' => 'MS', 'municipio_sede' => 'Campo Grande'];
const TERRA_PERGUNTAS = ['dono', 'onus', 'ambiental', 'garantias', 'papeis', 'vendedor', 'divisa'];

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    Storage::fake('local');
    Bus::fake([GerarRelatorioJob::class, ConsultarProcessosOnusJob::class]);
    r2Catalogo(['registradores_matricula', 'protestos', ...ComposicaoImovel::VENDEDOR_TERRA]);
    config(['relatorios.imovel.liberado_para' => 'admin', 'relatorios.terra.adicional' => 0, 'relatorios.terra.contas' => []]);
});

it('compõe a matrícula e os vendedores da compra e acrescenta as consultas rurais quando informadas', function (array $extras, array $esperadas, string $documento) {
    $owner = User::factory()->create(['is_admin' => true, 'credits' => 500]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    config(['relatorios.terra.contas' => [$conta->id]]);
    $acervo = r2Acervo($owner);
    r2Leitor('concluida', [
        'versao_esquema' => LeituraMatricula::VERSAO_ATUAL, 'imovel' => ['matricula' => '555'],
        'proprietarios_atuais' => [['documento' => $documento, 'nome' => 'MARIA DA SILVA']],
        'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => [],
    ]);
    r2Lotes();

    $pedido = app(PedidoRelatorioImovel::class)->abrir($owner, $owner, r2Dados([
        'modo' => 'terra', 'car' => strtolower(TERRA_CAR), 'acervo_resultado_id' => $acervo->id,
        'vendedores' => [['documento' => $documento, 'nome' => 'MARIA DA SILVA']],
    ] + $extras));
    $opcoes = $pedido->composicao['opcoes'];
    $composicao = app(ComposicaoImovel::class);
    $tipo = $pedido->tipo_pessoa;
    $compra = $composicao->pessoa('compra', $tipo, 'MS')['MS'];
    $rural = $composicao->pessoa('terra', $tipo, 'MS')['MS'];
    expect($opcoes['car'])->toBe(TERRA_CAR)
        ->and($rural)->toBe(array_values(array_unique([...$compra, ...ComposicaoImovel::VENDEDOR_TERRA])))
        ->and($composicao->alvosTerra($opcoes, $tipo))->toBe($esperadas);

    $executor = app(ExecutarRelatorioImovel::class);
    $executor->executar($pedido->refresh());
    expect($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PRINCIPAL);
    $executor->executar($pedido->refresh());
    $lotes = $pedido->fresh()->lotesDa(RelatorioPedido::ETAPA_PROCESSOS);
    $pedido->update(['etapa' => RelatorioPedido::ETAPA_PRINCIPAL]);
    $executor->executar($pedido->refresh());
    $composicaoGravada = $pedido->fresh()->composicao;
    expect(array_keys($composicaoGravada['terra_lotes']))->toEqualCanonicalizing(array_keys($esperadas))
        ->and($composicaoGravada['conferencia']['vendedores'][0]['resultado'])->toBe(ConferenciaVendedor::CONFERE)
        ->and($pedido->fresh()->etapa)->toBe(RelatorioPedido::ETAPA_PROCESSOS)
        ->and($pedido->fresh()->lotesDa(RelatorioPedido::ETAPA_PROCESSOS))->toBe($lotes);
    Http::assertNothingSent();
})->with([
    'só CAR' => [[], [
        'mapa_propriedade' => ['fontes' => ['mapa_propriedade'], 'campos' => ['car' => TERRA_CAR]],
    ], R2_CPF],
    'CAR, NIRF e CCIR de PJ' => [['nirf' => '01234567', 'ccir' => TERRA_CCIR], [
        'mapa_propriedade' => ['fontes' => ['mapa_propriedade'], 'campos' => ['car' => TERRA_CAR]],
        'nirf_imovel_direta' => ['fontes' => ['nirf_imovel_direta'], 'campos' => ['nirf' => '01234567']],
        'sncr_ccir' => ['fontes' => ['cadastro', 'sncr_ccir'], 'campos' => TERRA_CCIR],
    ], R2_CNPJ],
]);

it('valida os dados rurais antes de cotar a matrícula', function (array $extras, string $erro) {
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    config(['relatorios.terra.contas' => [$conta->id]]);

    expect(fn () => app(PedidoRelatorioImovel::class)->orcar($owner, r2Dados($extras + ['modo' => 'terra', 'car' => TERRA_CAR])))
        ->toThrow(RuntimeException::class, $erro);
    Http::assertNothingSent();
})->with([
    'CAR ausente' => [['car' => null], 'Informe um CAR válido'],
    'CAR com hash curto' => [['car' => 'MS-5002704-01234567'], 'Informe um CAR válido'],
    'NIRF com letra' => [['nirf' => 'X1234567'], 'Informe o NIRF com 8 dígitos.'],
    'CCIR sem município' => [['ccir' => ['codigo_imovel' => '123', 'uf_sede' => 'MS']], 'informe o código do imóvel, a UF e o município'],
]);

function terraSemApontamentos(): array
{
    $linhas = [];
    foreach (['ambiental_documento' => 'ambiental', 'ibama_debitos' => 'divida', 'sit_trabalho_escravo' => 'sancao', 'tjms' => 'processos', 'protestos' => 'protesto'] as $chave => $grupo) {
        $linhas[$chave] = ['chave' => $chave, 'grupo' => $grupo, 'situacao' => LeitorResultados::NEGATIVA];
    }

    return [
        'modo' => 'terra',
        'leitura_status' => LeituraMatricula::STATUS_CONCLUIDA,
        'conferencia' => ['vendedores' => [['nome' => 'Maria da Silva', 'resultado' => ConferenciaVendedor::CONFERE]]],
        'vendedores' => [['nome' => 'Maria da Silva', 'linhas' => $linhas]],
        'mapa_bruto' => [
            'imovel' => ['situacao_car' => 'AT'],
            'temas' => array_fill_keys(['embargos', 'terras_indigenas', 'ucs', 'prodes', 'supressao', 'credito', 'cars', 'sigef'], ['faltantes' => []]),
        ],
        'imovel' => ['matricula' => '555', 'cartorio' => '1', 'uf' => 'MS', 'municipio' => 'Campo Grande'],
    ];
}

it('acende a regra rural e inclui o passo antes de assinar', function (array $fatos, string $chave, string $cor, string $texto) {
    $parecer = (new SemaforoImovel)->avaliar(array_replace_recursive(terraSemApontamentos(), $fatos));

    expect($parecer['cor'])->toBe($cor)
        ->and($parecer['gatilhos'])->toHaveCount(1)
        ->and(array_column($parecer['perguntas'], 'chave'))->toBe(TERRA_PERGUNTAS)
        ->and(collect($parecer['perguntas'])->keyBy('chave')[$chave])->toMatchArray(['cor' => $cor])
        ->and(collect($parecer['perguntas'])->keyBy('chave')[$chave]['resposta'])->toContain($texto)
        ->and($parecer['antes_de_assinar'])->toHaveCount(1);
})->with([
    'embargo do Ibama' => [['mapa_bruto' => ['temas' => ['embargos' => ['total' => 1, 'feicoes' => [['orgao' => 'Ibama']]]]]], 'ambiental', 'vermelho', 'embargo'],
    'embargo do ICMBio' => [['mapa_bruto' => ['temas' => ['embargos' => ['total' => 1, 'feicoes' => [['orgao' => 'ICMBio']]]]]], 'ambiental', 'vermelho', 'embargo'],
    'terra indígena' => [['mapa_bruto' => ['temas' => ['terras_indigenas' => ['total' => 1]]]], 'ambiental', 'vermelho', 'terra indígena'],
    'proteção integral' => [['mapa_bruto' => ['temas' => ['ucs' => ['feicoes' => [['grupo' => 'Proteção Integral']]]]]], 'ambiental', 'vermelho', 'proteção integral'],
    'trabalho escravo' => [['vendedores' => [['nome' => 'Maria da Silva', 'linhas' => ['sit_trabalho_escravo' => ['grupo' => 'sancao', 'situacao' => LeitorResultados::POSITIVA]]]]], 'vendedor', 'vermelho', 'trabalho escravo'],
    'CNIB' => [['onus_vigentes' => [['tipo' => 'indisponibilidade']]], 'onus', 'vermelho', 'Indisponibilidade'],
    'penhora' => [['onus_vigentes' => [['tipo' => 'penhora']]], 'onus', 'vermelho', 'Penhora'],
    'dono divergente' => [['conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_CONFERE, 'nome' => 'Maria da Silva']]]], 'dono', 'vermelho', 'não confere'],
    'desmatamento após o marco' => [['mapa_bruto' => ['temas' => ['prodes' => ['anos' => [2009 => []]], 'supressao' => ['feicoes' => [], 'faltantes' => []]]]], 'ambiental', 'amarelo', '22/07/2008'],
    'hipoteca' => [['onus_vigentes' => [['tipo' => 'hipoteca']]], 'garantias', 'amarelo', 'Hipoteca'],
    'cédula' => [['onus_vigentes' => [['tipo' => 'outro', 'trecho' => 'Cédula de crédito rural']]], 'garantias', 'amarelo', 'Cédula de crédito'],
    'crédito a vencer' => [['mapa_bruto' => ['temas' => ['credito' => ['a_vencer' => 1]]]], 'garantias', 'amarelo', 'Sicor'],
    'outro CAR' => [['mapa_bruto' => ['temas' => ['cars' => ['total' => 1]]]], 'divisa', 'amarelo', 'Outro CAR'],
    'outra parcela' => [['imovel' => ['matricula' => '555'], 'mapa' => ['temas' => ['sigef' => ['itens' => [['matricula' => '1234', 'cartorio' => ['cartorio' => 1, 'uf' => 'MS', 'cidade' => 'Campo Grande']]]]]]], 'divisa', 'amarelo', 'SIGEF'],
    'processo' => [['vendedores_cor' => [['nome' => 'Maria da Silva', 'cor' => 'amarelo']], 'vendedores' => [['nome' => 'Maria da Silva', 'linhas' => [['grupo' => 'processos', 'situacao' => LeitorResultados::POSITIVA, 'rotulo' => 'TJMS']]]]], 'vendedor', 'amarelo', 'Processo'],
    'protesto' => [['vendedores_cor' => [['nome' => 'Maria da Silva', 'cor' => 'amarelo']], 'vendedores' => [['nome' => 'Maria da Silva', 'linhas' => [['grupo' => 'protesto', 'situacao' => LeitorResultados::POSITIVA, 'rotulo' => 'Protestos']]]]], 'vendedor', 'amarelo', 'Protesto'],
    'CAR cancelado' => [['mapa_bruto' => ['imovel' => ['situacao_car' => 'CA']]], 'papeis', 'amarelo', 'cancelado'],
    'CAR pendente' => [['mapa_bruto' => ['imovel' => ['situacao_car' => 'PE']]], 'papeis', 'amarelo', 'pendente'],
]);

it('combina a régua de compra com a confirmação das perguntas', function (array $fatos, string $cor, string $pergunta, string $corPergunta, string $gatilho) {
    $fatos = array_replace_recursive(terraSemApontamentos(), $fatos);
    $semaforo = new SemaforoImovel;
    $base = $semaforo->avaliar(['modo' => 'compra'] + $fatos);
    $terra = $semaforo->avaliar($fatos);
    $resposta = collect($terra['perguntas'])->firstWhere('chave', $pergunta);

    expect($terra['cor'])->toBe($cor)
        ->and($terra['texto'])->toBeNull()
        ->and($resposta['cor'])->toBe($corPergunta)
        ->and(implode(' ', array_column($terra['gatilhos'], 'texto')))->toContain($gatilho)
        ->and(count($terra['antes_de_assinar']))->toBe(count($terra['gatilhos']));
    foreach ($base['gatilhos'] as $item) {
        expect($terra['gatilhos'])->toContain($item);
    }
    if ($corPergunta === 'cinza') {
        $confirmacao = 'Não deu para confirmar: '.$resposta['pergunta'];
        expect($terra['gatilhos'])->toContain(['cor' => 'amarelo', 'texto' => $confirmacao])
            ->and($terra['antes_de_assinar'])->toContain($confirmacao);
    }
})->with([
    'leitura falhou' => [['leitura_status' => LeituraMatricula::STATUS_FALHOU], 'amarelo', 'onus', 'cinza', 'A leitura automática da matrícula não pôde ser feita'],
    'leitura incompleta' => [['recusados' => 1], 'amarelo', 'garantias', 'cinza', 'A leitura deixou campos em branco'],
    'mapa sem resposta' => [['mapa_bruto' => null], 'amarelo', 'ambiental', 'cinza', 'Não deu para confirmar: Tem problema ambiental?'],
    'fonte sem resposta' => [['sem_resposta' => ['Certidão estadual']], 'amarelo', 'vendedor', 'verde', 'Certidão estadual: a fonte não respondeu.'],
    'arresto' => [['onus_vigentes' => [['tipo' => 'arresto', 'ato' => 'R.5']]], 'vermelho', 'onus', 'vermelho', 'Arresto em vigor (R.5)'],
    'sequestro' => [['onus_vigentes' => [['tipo' => 'sequestro']]], 'vermelho', 'onus', 'vermelho', 'Sequestro em vigor'],
    'inalienabilidade' => [['onus_vigentes' => [['tipo' => 'inalienabilidade']]], 'vermelho', 'onus', 'vermelho', 'inalienabilidade'],
    'compromisso registrado' => [['onus_vigentes' => [['tipo' => 'compromisso_compra_venda']]], 'vermelho', 'onus', 'vermelho', 'Compromisso'],
    'usufruto' => [['onus_vigentes' => [['tipo' => 'usufruto']]], 'amarelo', 'onus', 'amarelo', 'Usufruto em vigor'],
    'alienação fiduciária' => [['onus_vigentes' => [['tipo' => 'alienacao_fiduciaria']]], 'amarelo', 'garantias', 'amarelo', 'Alienação fiduciária em vigor'],
    'titular falecido' => [['alertas_leitura' => [['codigo' => 'titular_falecido', 'texto' => 'O titular faleceu.']]], 'vermelho', 'onus', 'vermelho', 'O titular faleceu.'],
    'venda após constrição' => [['alertas_leitura' => [['codigo' => 'venda_apos_constricao', 'texto' => 'A venda ocorreu após a constrição.']]], 'vermelho', 'onus', 'vermelho', 'A venda ocorreu após a constrição.'],
    'consolidação fiduciária' => [['alertas_leitura' => [['codigo' => 'consolidacao_fiduciaria', 'texto' => 'A garantia foi consolidada.']]], 'amarelo', 'garantias', 'amarelo', 'A garantia foi consolidada.'],
    'vendedor não verificável' => [['conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_VERIFICAVEL]]]], 'amarelo', 'dono', 'amarelo', 'Não foi possível conferir o vendedor'],
    'proprietário não informado' => [['conferencia' => ['nao_informados' => [['nome' => 'José']]]], 'amarelo', 'dono', 'amarelo', 'José consta como dono'],
    'vendedor com certidão vermelha' => [['vendedores_cor' => [['nome' => 'Maria da Silva', 'cor' => 'vermelho']]], 'vermelho', 'vendedor', 'vermelho', 'alto risco nas certidões e processos'],
    'vendedor com certidão amarela' => [['vendedores_cor' => [['nome' => 'Maria da Silva', 'cor' => 'amarelo']]], 'amarelo', 'vendedor', 'amarelo', 'pontos de atenção nas certidões e processos'],
    'ação antes da transmissão' => [['donos_acao_anterior' => [['nome' => 'José']]], 'amarelo', 'vendedor', 'verde', 'Ação contra José já existia'],
    'penhora com processo arquivado' => [['onus_vigentes' => [['tipo' => 'penhora', 'processo' => '00011122220268000000']], 'processos_onus' => [['numero' => '00011122220268000000', 'situacao' => 'arquivado', 'consultado' => true]]], 'vermelho', 'onus', 'vermelho', 'a penhora continua registrada na matrícula'],
]);

it('fica verde com tudo limpo e mantém papéis opcionais e divisa sem cartório em cinza', function (array $mapa, string $corDivisa) {
    $parecer = (new SemaforoImovel)->avaliar(['mapa' => $mapa] + terraSemApontamentos());
    $perguntas = array_column($parecer['perguntas'], 'cor', 'chave');

    expect($parecer['cor'])->toBe('verde')
        ->and($parecer['texto'])->toBe(SemaforoImovel::TEXTO_VERDE)
        ->and($parecer['gatilhos'])->toBe([])
        ->and($parecer['antes_de_assinar'])->toBe([])
        ->and($perguntas['papeis'])->toBe('cinza')
        ->and($perguntas['divisa'])->toBe($corDivisa);
})->with([
    'apenas documentos opcionais ausentes' => [[], 'verde'],
    'parcela sem cartório conhecido' => [['temas' => ['sigef' => ['itens' => [['matricula' => '1234']]]]], 'cinza'],
]);

it('soma embargo e penhora uma vez cada', function () {
    $parecer = (new SemaforoImovel)->avaliar(array_replace_recursive(terraSemApontamentos(), [
        'mapa_bruto' => ['temas' => ['embargos' => ['total' => 1]]],
        'onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'R.5']],
    ]));

    expect($parecer['gatilhos'])->toBe([
        ['cor' => 'vermelho', 'texto' => 'Penhora em vigor (R.5).'],
        ['cor' => 'vermelho', 'texto' => 'Há embargo ambiental na área.'],
    ])->and($parecer['antes_de_assinar'])->toHaveCount(2);
});

it('conserva sinais confirmados em consulta parcial e deixa cinza quando não há resposta', function () {
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    $pedido = RelatorioPedido::create([
        'user_id' => $owner->id, 'account_id' => $conta->id, 'tipo' => 'imovel', 'tipo_pessoa' => 'PF',
        'finalidade' => 'Avaliar a compra da propriedade rural', 'documento' => R2_CPF, 'nome_informado' => 'MARIA DA SILVA', 'status' => 'processando', 'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 129,
        'composicao' => ['leitura_guardada' => '', 'opcoes' => ['modo' => 'terra', 'car' => TERRA_CAR, 'nirf' => '01234567',
            'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]],
    ]);
    r2Lotes();
    $consulta = fn ($chave) => app(App\Services\Relatorios\LoteRelatorio::class)->abrir($pedido, [], [$chave], RelatorioPedido::ETAPA_PROCESSOS)->id;
    $mapa = $consulta('mapa_propriedade');
    $cafir = $consulta('nirf_imovel_direta');
    $pedido->update(['composicao' => $pedido->composicao + ['terra_lotes' => ['mapa_propriedade' => $mapa, 'nirf_imovel_direta' => $cafir]]]);
    ConsultaResultado::create([
        'consulta_lote_id' => $cafir, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['nirf_imovel_direta' => ['status' => 'INDETERMINADO']], 'consultado_em' => now(),
    ]);

    $montar = app(MontarRelatorioImovel::class);
    $dados = $montar->dados($pedido);
    expect($dados['semaforo']['cor'])->toBe('amarelo')
        ->and($dados['terra']['mapa'])->toBeNull()
        ->and($dados['terra']['papeis']['cafir']['situacao'])->toBe('sem_resposta')
        ->and($dados['terra']['papeis']['ccir']['situacao'])->toBe('nao_informado')
        ->and(array_unique(array_column($dados['terra']['perguntas'], 'cor')))->toBe(['cinza'])
        ->and($dados['terra']['antes_de_assinar'])->toContain('Não deu para confirmar: A terra tem ônus ou bloqueio?');

    $cartorios = Mockery::mock(ServentiaPorCns::class);
    $cartorios->shouldReceive('resolver')->with('012345')->andReturn(['nome' => '1º RI de Campo Grande', 'cidade' => 'Campo Grande', 'uf' => 'MS', 'cartorio' => 1]);
    app()->instance(ServentiaPorCns::class, $cartorios);
    $poligono = ['type' => 'Polygon', 'coordinates' => [[[-54.1, -20.1], [-54.2, -20.1], [-54.2, -20.2], [-54.1, -20.1]]]];
    ConsultaResultado::create([
        'consulta_lote_id' => $mapa, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['mapa_propriedade' => [
            'imovel' => ['car' => TERRA_CAR, 'geometria' => $poligono, 'municipio' => 'Campo Grande'],
            'parcial' => true,
            'temas' => [
                'embargos' => ['total' => 1, 'faltantes' => ['Camada indisponível']],
                'sigef' => ['total' => 1, 'feicoes' => [['matricula' => '555', 'cns' => '012345']]],
                'prodes' => ['total' => 1, 'feicoes' => [['ano' => 2020, 'geometria' => $poligono]]],
            ],
        ]], 'consultado_em' => now(),
    ]);

    $montar->gerar($pedido);
    $pedido->refresh();
    expect($pedido->status)->toBe('pronto')
        ->and($pedido->semaforo)->toBe('vermelho')
        ->and(data_get($pedido->achados, 'terra.mapa.temas.sigef.itens.0.cartorio.nome'))->toBe('1º RI de Campo Grande')
        ->and(data_get($pedido->achados, 'terra.mapa.manchas.0'))->toHaveCount(4)
        ->and(data_get($pedido->achados, 'terra.perguntas.2.cor'))->toBe('vermelho')
        ->and(data_get($pedido->achados, 'terra.antes_de_assinar'))->toContain('Confirme o embargo e as condições de liberação com o órgão ambiental.')
        ->and(Storage::disk('local')->get($pedido->arquivo_path))->toStartWith('%PDF-');
    $arquivo = Storage::disk('local')->path($pedido->arquivo_path);
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    expect($texto)->toContain('A terra', 'Campo Grande', 'Papéis do imóvel', 'Sete perguntas sobre a compra', 'Antes de assinar');
    Http::assertNothingSent();
});
