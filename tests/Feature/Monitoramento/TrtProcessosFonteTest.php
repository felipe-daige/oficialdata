<?php

use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\Advocacia\TrtProcessosFonte;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Consulta processual unificada da Justiça do Trabalho no monitoramento.
 *
 * Toda asserção de shape corre contra `tests/Fixtures/Consultas/trt_processos_200.json`, que é a
 * resposta CRUA do smoke pago de 2026-08-01 (R$ 0,20, processo 1000100-78.2019.5.02.0037, TRT2).
 * Reler a fixture é grátis; repetir a chamada custa outra consulta.
 *
 * Spec: docs/produtos/monitoramento-processos/expansao-tribunais.md
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['trt_processos']);
    config()->set('advocacia.trt_regioes_provadas', ['2']);

    $this->user = User::factory()->create();
    $this->raw = json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/trt_processos_200.json')),
        true,
    );
});

test('params manda so grau e numero_processo — documento da parte nao existe neste endpoint', function () {
    $params = (new TrtProcessosFonte)->params([
        'tipo_pessoa' => 'PJ',
        'cnpj' => '33000167000101',
        'documento' => '33000167000101',
        'processo' => '1000100-78.2019.5.02.0037',
        'grau' => 2,
    ]);

    // O `cnpj` do alvo NÃO pode vazar: param desconhecido devolve 606/607, e os dois são BILLABLE.
    expect($params)->toBe(['grau' => 2, 'numero_processo' => '10001007820195020037']);
});

test('sem numero de processo a fonte fica indisponivel em vez de queimar um 607 pago', function () {
    $fonte = new TrtProcessosFonte;

    expect($fonte->aplicavelPara(['cnpj' => '33000167000101']))->toBeFalse()
        ->and($fonte->aplicavelPara(['processo' => '1000100-78.2019.5.02.0037']))->toBeTrue()
        ->and($fonte->aceitaBuscaPorDocumento())->toBeFalse()
        ->and($fonte->aceitaNumeroProcesso())->toBeTrue();
});

test('cobertura declarada sai da config — regional sem smoke nao vira promessa', function () {
    $fonte = new TrtProcessosFonte;

    expect($fonte->tribunaisAtendidos())->toBe(['5.02']);

    // TRT3 (MG) e TRT23 (MT) não existem no catálogo InfoSimples: mesmo listados na env, não
    // podem virar cobertura declarada.
    config()->set('advocacia.trt_regioes_provadas', ['2', '3', '15', '23']);

    expect((new TrtProcessosFonte)->tribunaisAtendidos())->toBe(['5.02', '5.15']);
});

test('registro sai de `detalhes` achatado, com o grau vindo do echo do header', function () {
    $registros = (new TrtProcessosFonte)->registrosDe($this->raw);

    expect($registros)->toHaveCount(1);

    $registro = $registros[0];

    // O número vem PREFIXADO pela classe — comparar string crua não casaria com o acervo.
    expect($registro['processo'])->toBe('ACPCiv 1000100-78.2019.5.02.0037')
        ->and(Processo::normalizarNumero($registro['processo']))->toBe('10001007820195020037')
        ->and($registro['trt'])->toBe('TRT-2')
        ->and($registro['grau'])->toBe(1)
        ->and($registro['itens'])->toHaveCount(178);
});

test('200 sem os detalhes do processo nao vira registro vazio no acervo', function () {
    $fonte = new TrtProcessosFonte;

    expect($fonte->registrosDe(['data' => [['itens' => [], 'trt' => 'TRT-2']]]))->toBe([])
        ->and($fonte->registrosDe(['data' => []]))->toBe([]);
});

test('movimentacoes saem de `itens`, em ISO e da mais nova para a mais antiga', function () {
    $registro = (new TrtProcessosFonte)->registrosDe($this->raw)[0];
    $movs = (new TrtProcessosFonte)->movimentacoesDe($registro);

    expect($movs)->toHaveCount(178);

    // `29/09/2022 09:15` — com hora colada. Carbon leria 09/29 e quebraria; DataBr não.
    expect($movs[0]['data'])->toBe('2022-09-29')
        ->and($movs[0]['texto'])->toStartWith('Alterado o tipo de petição de Recurso Ordinário')
        ->and(end($movs)['data'])->toBe('2019-02-01')
        ->and(end($movs)['texto'])->toBe('Distribuído por sorteio');

    $datas = array_column($movs, 'data');
    $ordenadas = $datas;
    rsort($ordenadas);

    expect($datas)->toBe($ordenadas);
});

test('dados do processo traduzem classe do prefixo, assunto principal e valor numerico', function () {
    $fonte = new TrtProcessosFonte;
    $dados = $fonte->dadosProcessoDe($fonte->registrosDe($this->raw)[0]);

    expect($dados['classe'])->toBe('ACPCiv')
        ->and($dados['assunto'])->toBe('Reconhecimento de Relação de Emprego')
        ->and($dados['vara'])->toBe('37ª Vara do Trabalho de São Paulo')
        ->and($dados['valor_acao'])->toBe(24500000.0)
        ->and($dados['distribuicao_em'])->toStartWith('2019-02-01')
        ->and($dados['grau'])->toBe(1)
        ->and($dados['polos'])->toHaveKeys(['polo_ativo', 'polo_passivo'])
        // Intimação com data de ciência dispara prazo: dado pago que o resumo não pode descartar.
        ->and($dados['extras']['expedientes'])->toHaveCount(44);
});

test('o resumo persistido nao repete as 178 movimentacoes dentro do jsonb', function () {
    $bloco = (new TrtProcessosFonte)->normalizar($this->raw, 'sucesso')['trt_processos'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['tribunal'])->toBe('TRT-2')
        ->and($bloco['dados']['normalizado_valor_causa'])->toBe(24500000)
        ->and($bloco['mensagem'])->toContain('178 movimentação')
        ->and($bloco)->not->toHaveKey('itens')
        ->and($bloco['dados'])->not->toHaveKey('itens')
        // O endpoint devolve comprovante — a maioria das processuais não devolve nenhum.
        ->and($bloco['comprovante'])->toContain('infosimples-storage');
});

test('o roteador acha a fonte pelo segmento trabalhista do numero CNJ', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver('1000100-78.2019.5.02.0037')->chave())->toBe('trt_processos')
        ->and($router->cobre('1000100-78.2019.5.02.0037'))->toBeTrue()
        // TRT15 (Campinas) existe no endpoint, mas não tem smoke: recusa ANTES de cobrar.
        ->and($router->cobre('0010000-00.2024.5.15.0001'))->toBeFalse();
});

test('a varredura NAO tenta busca por documento numa fonte que so aceita numero', function () {
    $fake = new class($this->raw) implements ConsultaProvider
    {
        public array $chamadas = [];

        public function __construct(private array $raw) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = $params;

            return new RespostaProvider('sucesso', 200, $this->raw, null);
        }
    };

    app()->instance(ConsultaProvider::class, $fake);

    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'nome' => 'Cliente Litigante',
        'documento' => '33000167000101',
    ]);

    $processo = Processo::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'numero_cnj' => '10001007820195020037',
        'tribunal' => '5.02',
        'monitorado' => true,
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    // A parte EXISTE e tem documento — no e-SAJ isso viraria uma busca por CNPJ. Aqui devolveria
    // 607 cobrado, sem trazer processo nenhum. Uma chamada, por número.
    expect($fake->chamadas)->toHaveCount(1)
        ->and($fake->chamadas[0])->toBe(['grau' => 1, 'numero_processo' => '10001007820195020037'])
        ->and($fake->chamadas[0])->not->toHaveKey('cnpj');

    // 178 itens viram 160 linhas: a origem repete pares (data, título) idênticos — a mesma
    // publicação sai uma vez por parte/documento. O hash `(data, texto)` colapsa, e é o certo:
    // duas linhas indistinguíveis para o usuário virariam alerta em dobro.
    expect(ProcessoMovimentacao::where('processo_id', $processo->id)->count())->toBe(160)
        // Primeira captura é BASELINE: 160 movimentações não podem virar 160 alertas.
        ->and(ProcessoMovimentacao::where('processo_id', $processo->id)->whereNull('notificada_em')->count())
        ->toBe(0);
});
