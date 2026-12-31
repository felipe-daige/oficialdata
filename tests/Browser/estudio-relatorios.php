<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\SaldoService;
use App\Support\Kyc\ComposicaoKycEmpresa;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
require 'tests/Support/KycFontesFalsas.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! $app->environment('testing') || ! preg_match('/^oficialdata_test_wt_[a-z0-9_]+$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Exige o banco de teste da worktree.');
}

// Alimenta o Chromium pelo stdin/stdout, sem porta HTTP, robô ou consulta paga: as fontes do KYC são de mentira
// e os jobs do lote ficam presos no Bus falso.
Http::preventStrayRequests();
Bus::fake();
Carbon::setTestNow('2026-12-24 12:00:00');
config([
    'consultas.infosimples_ativo' => true,
    'consultas.providers.infosimples.token' => 'fixture',
    'advocacia.custo_provedor.pgfn_devedores' => 0,
    // Como no phpunit.xml: a pausa operacional de produção não esconde as fontes de mentira.
    'consultas.provedores_ativos.infosimples' => true,
    'consultas.fontes_pausadas' => [],
    'relatorios.liberado_para' => 'todos',
]);
$registroReal = $app->make(FonteRegistry::class);
registrarFontesKyc();
$registroFalso = $app->make(FonteRegistry::class);

/** Respostas de uma empresa já checada; `$falta` tira a fonte, como quando ela não respondeu. */
function dadosDaEmpresa(string $nome, array $apontamentos = [], array $falta = []): array
{
    $negativo = ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []];
    $dados = [
        'razao_social' => $nome, 'situacao_cadastral' => 'ATIVA', 'data_inicio_atividade' => '12/03/2011',
        'pgfn_devedores' => $negativo,
        'quod_restritivo_acoes' => ['status' => 'Negativa', 'nada_consta' => true],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '20/06/2027'],
        '_fontes_meta' => array_fill_keys(ComposicaoKycEmpresa::fontes(), ['consultado_em' => now()->toIso8601String()]),
    ];
    foreach (PdpjProcessosFonte::chaves() as $chave) {
        $dados[$chave] = $negativo;
    }
    if (in_array('dividas', $apontamentos, true)) {
        $dados['pgfn_devedores'] = ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2, 'total_divida' => 48210.37,
            'registros' => [['descricao' => 'IRPJ, Lucro Presumido', 'total' => 31877.12], ['descricao' => 'COFINS', 'total' => 16333.25]]];
    }
    if (in_array('cobrancas', $apontamentos, true)) {
        $dados['quod_restritivo_acoes'] = ['status' => 'Positiva', 'nada_consta' => false,
            'negativacoes' => ['quantidade' => 1, 'itens' => [['valor' => 1840.5, 'credor' => 'BANCO DO NORDESTE', 'ocorrido_em' => '03/09/2026']]]];
    }
    if (in_array('processos', $apontamentos, true)) {
        $dados['pdpj_processos_tjsp'] = ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'registros' => [[
            'processo' => '1004512-33.2026.8.26.0100', 'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL', 'distribuicao' => '2026-08-14',
        ]]];
    }
    foreach ($falta as $chave) {
        unset($dados[$chave], $dados['_fontes_meta'][$chave]);
    }

    return $dados;
}

/** @param  list<array{0: string, 1: string, 2: array<string, mixed>|null}>  $empresas  CNPJ, nome e respostas (null = ainda checando) */
function loteDaTela(User $admin, Cliente $cliente, array $empresas, string $status, Carbon $quando, float $devolvido = 0): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $admin->id, 'status' => $status, 'total_participantes' => count($empresas),
        'creditos_cobrados' => 2.90 * count($empresas), 'tab_id' => (string) Str::uuid(),
        'resultado_resumo' => ['kyc' => ['partes' => ['dividas', 'cobrancas', 'trabalhista', 'processos'], 'pacotes' => count($empresas)]],
    ]);
    $lote->forceFill(['created_at' => $quando, 'updated_at' => $quando])->save();
    foreach ($empresas as $i => [$cnpj, $nome, $dados]) {
        $participante = Participante::create(['user_id' => $admin->id, 'cliente_id' => $cliente->id, 'documento' => $cnpj, 'razao_social' => $nome]);
        $lote->participantes()->attach($participante->id);
        $resultado = ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id, 'alvo_documento' => $cnpj,
            'status' => $dados === null ? ConsultaResultado::STATUS_PENDENTE : ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => $dados ?? ['_fontes_meta' => []],
        ]);
        $resultado->forceFill(['consultado_em' => $dados === null ? null : $quando->copy()->addSeconds(48 + 31 * $i)])->save();
    }
    if ($devolvido > 0) {
        app(SaldoService::class)->add($admin, $devolvido, type: 'consulta_refund', description: 'Fonte sem resposta', source: $lote);
    }

    return $lote;
}

/** O catálogo do Conhecer sem credencial paga. */
function composicaoFalsa(bool $credito): ComposicaoEssencial
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull();

    return (new ComposicaoEssencial($catalogo))->comDisponiveis(array_merge(['cadastro', 'cadastro_quod', 'pgfn_devedores', 'cadin_nacional', 'cndt', 'ceis', 'cnep',
        'improbidade', 'tcu_cnp', 'ofac_sancoes', 'onu_sancoes'], $credito ? ['credito_score_pf', 'credito_score_pj', 'renda_presumida'] : []));
}

/** A Receita de mentira: uma empresa sem endereço, uma que não existe e as outras em Minas. */
$fichas = Mockery::mock(FichaCadastralPublica::class);
$fichas->shouldReceive('consultar')->andReturnUsing(fn (string $cnpj) => match ($cnpj) {
    '07526557000100' => ['status' => 'nao_encontrado'],
    default => ['status' => 'sucesso', 'dados' => ['razao_social' => 'HORIZONTE ALIMENTOS E DISTRIBUICAO DE BEBIDAS DO CENTRO OESTE LTDA', 'situacao_cadastral' => 'ATIVA',
        'endereco' => $cnpj === '06990590000123' ? [] : ['uf' => 'MG', 'municipio' => 'BELO HORIZONTE']]],
});
$fichas->shouldReceive('respostasDeMuitas')->andReturnUsing(fn (array $cnpjs) => collect($cnpjs)->mapWithKeys(fn ($c) => [$c => $fichas->consultar($c)])->all());
$app->instance(FichaCadastralPublica::class, $fichas);

// Os quatro cenários rodam em segundos com a mesma conta. O limite de pedidos é do Pest.
$app->bind(ThrottleRequests::class, fn () => new class
{
    public function handle($pedido, Closure $seguir)
    {
        return $seguir($pedido);
    }
});

DB::beginTransaction();
try {
    $app->instance('request', Request::create('/'));
    app(SubscriptionPlanSeeder::class)->run();
    $admin = User::factory()->create(['is_admin' => true, 'cpf' => null, 'cnpj' => null]);
    app(AccountService::class)->ensureForOwner($admin);
    $cliente = Cliente::create([
        'user_id' => $admin->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Escritório', 'razao_social' => 'Escritório', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    app(SaldoService::class)->add($admin, 1000, type: 'purchase', description: 'Fixture');

    foreach ([
        ['Mariana Costa Prado', '52998224725', 'PF', 'completo', 'pronto', 'vermelho', 89, 26],
        ['Horizonte Logística LTDA', '11444777000161', 'PJ', 'essencial', 'pronto', 'verde', 39, 120],
        ['Rafael Almeida Souza', '39053344705', 'PF', 'bens', 'processando', null, 129, 1],
        ['Carla Mendes Rocha', '15350946056', 'PF', 'inquilino', 'pronto', 'amarelo', 29, 200],
    ] as [$nome, $documento, $pessoa, $tipo, $status, $semaforo, $preco, $horas]) {
        $pedido = (new RelatorioPedido)->forceFill([
            'user_id' => $admin->id, 'documento' => $documento, 'tipo_pessoa' => $pessoa, 'tipo' => $tipo, 'ufs' => ['SP'],
            'finalidade' => 'Análise antes de fechar o contrato.', 'status' => $status, 'semaforo' => $semaforo,
            'preco_cobrado' => $preco, 'nome_informado' => $nome,
        ]);
        $pedido->save();
        $pedido->forceFill(['created_at' => now()->subHours($horas)])->save();
    }

    // A lista de fichas da conta, da mais nova para a mais antiga. A primeira já tem um Conhecer aberto.
    foreach ([['19131243000197', 'CONSTRUTORA MODELO SA'], ['60316817000103', 'TRANSPORTES FICTICIOS LTDA'], ['11144477735', 'MARINA EXEMPLO DA SILVA'],
        ['00360305000104', 'MERCADO AMOSTRA LTDA'], ['39053344705', 'PAULO FICTICIO'], ['15350946056', 'CARLA MENDES ROCHA'], ['11444777000161', 'HORIZONTE LOGISTICA LTDA']] as $i => [$documento, $nome]) {
        DB::table('pessoas')->updateOrInsert(['user_id' => $admin->id, 'documento' => $documento], ['nome' => $nome, 'created_at' => now()->subHours($i)]);
    }
    RelatorioPedido::create(['user_id' => $admin->id, 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'tipo' => 'essencial', 'ufs' => [], 'finalidade' => 'Cadastro Novo',
        'status' => 'processando', 'preco_cobrado' => 39, 'nome_informado' => 'Construtora Modelo SA',
        'composicao' => ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => false]]])->forceFill(['created_at' => now()->subHours(300)])->save();

    loteDaTela($admin, $cliente, [
        ['11222333000181', 'ATLAS COMERCIO DE ALIMENTOS LTDA', dadosDaEmpresa('ATLAS COMERCIO DE ALIMENTOS LTDA', ['dividas', 'cobrancas', 'processos'])],
        ['06990590000123', 'LIMA DISTRIBUIDORA DE BEBIDAS LTDA', dadosDaEmpresa('LIMA DISTRIBUIDORA DE BEBIDAS LTDA')],
        ['45997418000153', 'NORTE SERVICOS DE ENGENHARIA LTDA', dadosDaEmpresa('NORTE SERVICOS DE ENGENHARIA LTDA', falta: ['quod_restritivo_acoes'])],
    ], ConsultaLote::STATUS_CONCLUIDO, now()->subHours(3), 0.74);
    loteDaTela($admin, $cliente, [
        ['33000167000101', 'SOL VAREJO E COMERCIO ME', dadosDaEmpresa('SOL VAREJO E COMERCIO ME')],
        ['60701190000104', 'VALE AGRO PARTICIPACOES SA', null],
    ], ConsultaLote::STATUS_PROCESSANDO, now()->subMinutes(2));
    loteDaTela($admin, $cliente, [
        ['07526557000100', 'PRADO TRANSPORTES LTDA', dadosDaEmpresa('PRADO TRANSPORTES LTDA')],
    ], ConsultaLote::STATUS_CONCLUIDO, now()->subDays(4));

    echo "pronto\n";
    while (($linha = fgets(STDIN)) !== false) {
        [$metodo, $url, $campos, $portao] = json_decode($linha, true, flags: JSON_THROW_ON_ERROR);
        if ($metodo === 'reiniciar') {
            // Cada combinação de tamanho e tema começa com os mesmos pedidos.
            DB::rollBack(1);
            DB::beginTransaction();
            echo "{}\n";

            continue;
        }
        if ($metodo === 'contar') {
            echo json_encode(['lotes' => ConsultaLote::where('user_id', $admin->id)->count()], JSON_THROW_ON_ERROR)."\n";

            continue;
        }
        // `ninguem` é a página de hoje; `sem-credito` é o Conhecer aberto com a fonte de crédito fora do ar.
        // `preco-novo` é a tabela que subiu depois de a pessoa ver o preço.
        // O Crédito Completo do admin precisa das quatro fontes prontas; as credenciais são falsas e o HTTP está travado.
        config(['consultas.sollos_ativo' => $portao !== 'sem-credito', 'consultas.providers.sollos.token' => 'teste-sintetico',
            'advocacia.fontes_publicas_liberadas' => [...config('advocacia.fontes_publicas_liberadas'), 'protestos'], 'advocacia.fontes_em_manutencao' => [], 'advocacia.fontes_exigem_deposito' => [],
            'relatorios.conhecer.liberado_para' => $portao === 'ninguem' ? 'ninguem' : 'admin',
            'relatorios.conhecer.precos.base' => $portao === 'preco-novo' ? 45.00 : 39.00]);
        $app->instance(FonteRegistry::class, $portao === 'ninguem' ? $registroFalso : $registroReal);
        $portao === 'ninguem' ? $app->forgetInstance(ComposicaoEssencial::class)
            : $app->instance(ComposicaoEssencial::class, composicaoFalsa($portao !== 'sem-credito'));
        // A rota guarda o controller do pedido anterior, com as fontes do outro portão.
        foreach ($app['router']->getRoutes() as $rota) {
            $rota->flushController();
        }
        $html = $metodo === 'GET' && (str_starts_with($url, '/app/relatorios/historico?estudio=1')
            || preg_match('#^/app/consultas/kyc-empresa/\d+(\?empresa=[pcr]\d+)?$#D', $url));
        $permitido = $html || ($metodo === 'GET' && str_starts_with($url, '/app/investigacao/estudio/consultas/fichas?')) || ($metodo === 'POST' && in_array($url, ['/app/consultas/kyc-empresa/cotar', '/app/consultas/kyc-empresa/executar',
            '/app/relatorios/orcamento', '/app/relatorios', '/app/relatorios/varios/orcamento', '/app/relatorios/varios', '/app/investigacao/estudio/consultas/alvos'], true));
        if (! $permitido) {
            throw new RuntimeException("Requisição inesperada $metodo $url");
        }
        if ($metodo === 'POST') {
            // Um pedido por instante: a lista ordena pela data, e o id de tabelas diferentes não desempata.
            Carbon::setTestNow(now()->addSecond());
        }
        $request = Request::create($url, $metodo, $campos, server: ['HTTP_ACCEPT' => $html ? 'text/html' : 'application/json']);
        $app->instance('request', $request);
        auth()->setUser($admin);
        $response = $kernel->handle($request);
        echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getContent()], JSON_THROW_ON_ERROR)."\n";
        $kernel->terminate($request, $response);
    }
    Http::assertNothingSent();
} finally {
    DB::rollBack(0);
}
