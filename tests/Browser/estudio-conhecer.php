<?php

use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
require 'tests/Feature/Relatorios/apoio-conhecer.php';

if (! $app->environment('testing') || ! preg_match('/^oficialdata_test_wt_[a-z0-9_]+$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Exige o banco de teste da worktree.');
}

// Pedidos fictícios, servidos pelo Laravel de verdade por stdin e stdout. Nenhuma origem é consultada.
Http::preventStrayRequests();
Bus::fake();
Storage::fake('local');
Carbon::setTestNow('2026-12-29 12:00:00');
config(['consultas.ofac_sancoes_provider' => 'listas_publicas', 'relatorios.liberado_para' => 'todos', 'relatorios.conhecer.liberado_para' => 'ninguem', 'cache.default' => 'array']);
$app->bind(ThrottleRequests::class, fn () => new class
{
    public function handle($pedido, Closure $seguir)
    {
        return $seguir($pedido);
    }
});

// Neste ambiente várias fontes estão sem credencial. Aqui o cenário é o do ar inteiro: nenhuma conta como fora do ar.
$app->bind(App\Services\Relatorios\Conhecer\ComposicaoConhecer::class, fn ($app) => new class($app->make(App\Services\Relatorios\ComposicaoEssencial::class), $app->make(App\Services\Api\EspecificacaoBuscaProcessualNacional::class)) extends App\Services\Relatorios\Conhecer\ComposicaoConhecer
{
    public function indisponiveis(): array
    {
        return [];
    }
});

const NOME_LONGO = 'HORIZONTE ALIMENTOS E DISTRIBUICAO DE BEBIDAS DO CENTRO OESTE LTDA';

/** Um processo com os campos que o tribunal costuma mandar. */
function processo(int $n, string $valor, string $autor, string $reu, string $data): array
{
    return ['processo' => sprintf('%07d-11.2026.8.26.0100', $n), 'classe' => 'Execução de Título Extrajudicial', 'assunto' => 'Compra e Venda', 'valor' => $valor,
        'distribuicao' => $data, 'vara' => '3ª Vara Cível, São Paulo', 'situacao' => 'Em Andamento',
        'partes' => "Exequente: {$autor}; Executado: {$reu}", 'ultima_movimentacao' => 'Juiz mandou citar a parte'];
}

function pedidoDaTela(User $user, string $cenario): RelatorioPedido
{
    $erro = fn (string $chave) => [$chave => null, '_fontes_erro' => [$chave => ['origem' => 'provedor', 'status' => 'erro']]];
    $positiva = fn (array $registros) => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => count($registros), 'registros' => $registros];
    $ident = ['nome' => 'HORIZONTE ALIMENTOS LTDA', 'situacao' => 'ATIVA', 'uf' => 'SP', 'data_inicio_atividade' => '2016-03-01'];
    $qsa = ['razao_social' => 'HORIZONTE ALIMENTOS LTDA', 'data_inicio_atividade' => '2016-03-01', 'qsa' => [
        ['nome' => 'MOURA HOLDING LTDA', 'cpf_cnpj' => '11222333000181', 'qualificacao' => 'Sócio', 'data_entrada' => '2019-05-10', 'tipo' => 'PJ'],
        ['nome' => 'BEATRIZ PRADO', 'cpf_cnpj' => '***.982.247-**', 'qualificacao' => 'Sócio-Administrador', 'data_entrada' => '2016-03-01', 'tipo' => 'PF']]];
    $cadeia = ['pessoas' => [
        ['nome' => 'RICARDO MOURA', 'tipo' => 'PF', 'mascara' => '***.456.789-**', 'qualificacao' => 'Sócio-Administrador', 'entrada' => '2018-02-01', 'caminho' => ['HORIZONTE ALIMENTOS LTDA', 'MOURA HOLDING LTDA'], 'nivel' => 2],
        ['nome' => 'BEATRIZ PRADO', 'tipo' => 'PF', 'mascara' => '***.982.247-**', 'qualificacao' => 'Sócio-Administrador', 'entrada' => '2016-03-01', 'caminho' => ['HORIZONTE ALIMENTOS LTDA'], 'nivel' => 1]],
        'empresas' => [['nome' => 'MOURA HOLDING LTDA', 'cnpj' => '11222333000181', 'nivel' => 1]], 'completa' => true, 'motivo' => null, 'cortada' => false, 'consultado_em' => '2026-12-29T13:05:00+00:00'];
    $pep = ['achados' => [['nome' => 'RICARDO MOURA', 'lista' => 'pep', 'dados' => ['nome' => 'RICARDO MOURA', 'cpf' => '***.456.789-**', 'funcao' => 'Vereador', 'orgao' => 'Câmara Municipal de São Paulo', 'inicio' => '2021-01-01', 'fim' => '2024-12-31']]], 'sem_resposta' => [], 'nao_procurados' => []];
    $esaj = 'tjsp_esaj_primeiro_grau';

    // O que a espera promete é a mesma lista que a etapa grava.
    $processos = app(App\Services\Relatorios\Conhecer\ComposicaoConhecer::class)->processos('SP', 'PJ');
    $credito = fn (array $bloco) => crePedido('PJ', $qsa + ['credito_score_pj' => $bloco + ['score' => 512, 'score_faixa' => 'Regular']],
        ['cadeia' => $cadeia, 'opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => true], 'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj']]], $ident);
    $empresa = fn (string $nome, string $cnpj, int $nivel) => ['nome' => $nome, 'cnpj' => $cnpj, 'nivel' => $nivel, 'situacao' => 'ATIVA'];
    $joao = fn (string $mascara) => ['nome' => 'JOAO DA SILVA', 'mascara' => $mascara] + $cadeia['pessoas'][1];

    $brasil = function (array $lista) use ($positiva, $esaj) {
        $faltam = array_slice(array_values(array_diff($lista, [$esaj])), -8);

        return [$esaj => $positiva([processo(1, 'R$ 84.200,00', 'DISTRIBUIDORA EXEMPLO LTDA', 'HORIZONTE ALIMENTOS LTDA', '02/09/2026')]),
            '_fontes_erro' => array_fill_keys($faltam, ['origem' => 'provedor', 'status' => 'erro'])] + array_fill_keys($faltam, null) + array_fill_keys($lista, ['status' => 'Negativa', 'nada_consta' => true]);
    };
    $pedido = match ($cenario) {
        'espera' => crePedido('PJ', $qsa + array_fill_keys($processos, ['status' => 'Negativa', 'nada_consta' => true]), ['cadeia' => $cadeia, 'processos' => ['BR' => $processos]], $ident),
        // Brasil todo: um tribunal com processo, quatro sem resposta e o resto sem processo.
        'brasil' => crePedido('PJ', $qsa + $brasil($processos), ['cadeia' => $cadeia, 'processos' => ['BR' => $processos],
            'fora_do_alcance' => app(App\Services\Relatorios\Conhecer\ComposicaoConhecer::class)->foraDoAlcance($processos, 'PJ', 0)], $ident),
        'credito-indefinido' => $credito(['status' => 'Indeterminado']),
        'credito-limpo' => $credito(['status' => 'Negativa', 'nada_consta' => true]),
        'credito-registros' => $credito(['status' => 'Positiva', 'nada_consta' => false, 'registros' => [['informante' => 'BANCO EXEMPLO', 'valor' => 'R$ 100,00']]]),
        'credito-completo' => crePedido('PJ', $qsa + [
            'credito_score_pj' => ['status' => 'Positiva', 'score' => 138, 'registros' => [
                ['informante' => 'BANCO EXEMPLO S.A.', 'valor' => 49001.86, 'data_debito' => '15/10/2024'], ['informante' => 'FORNECEDOR MODELO LTDA', 'valor' => 10322, 'data_debito' => '10/10/2024']]],
            'serasa' => ['status' => 'Positiva', 'score' => 2, 'registros' => [['informante' => 'BANCO EXEMPLO S.A.', 'valor' => 49001, 'data_debito' => '15/10/2024']]],
            'quod_restritivo_acoes' => ['status' => 'Negativa', 'negativacoes' => ['quantidade' => 0, 'itens' => []]],
            'protestos' => ['status' => 'Positiva', 'total_registros' => 2, 'valor_total' => 'R$ 18.816,60']],
            ['cadeia' => $cadeia, 'opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito_completo' => true],
                'preco' => ['credito_por_alvo' => [['credito_score_pj' => 9.9, 'serasa' => 9.9, 'quod_restritivo_acoes' => 2.99, 'protestos' => 4.9]]],
                'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj', 'serasa', 'quod_restritivo_acoes', 'protestos']]], $ident),
        'sem-socios' => crePedido('PJ', $qsa, ['cadeia' => ['pessoas' => [], 'empresas' => [], 'completa' => false, 'falhou' => true, 'cortada' => false, 'motivo' => 'A busca dos sócios não respondeu', 'consultado_em' => null]], $ident),
        // Pedido de antes de a empresa guardar o caminho dela, e dois sócios com o mesmo nome.
        'indireta' => crePedido('PJ', $qsa, ['cadeia' => ['pessoas' => [$joao('***.111.111-**'), $joao('***.222.222-**')],
            'empresas' => [$empresa('MOURA HOLDING LTDA', '11222333000181', 1), $empresa('GAMA HOLDING LTDA', '11444777000161', 2)]] + $cadeia], $ident),
        'direta' => crePedido('PJ', $qsa, ['cadeia' => ['pessoas' => [], 'empresas' => [$empresa('MOURA HOLDING LTDA', '11222333000181', 1),
            ['caminho' => ['HORIZONTE ALIMENTOS LTDA', 'MOURA HOLDING LTDA']] + $empresa('GAMA HOLDING LTDA', '11444777000161', 2)]] + $cadeia], $ident),
        'so-socio' => crePedido('PJ', $qsa + $erro('ofac_sancoes'), ['cadeia' => $cadeia, 'listas_socios' => ['achados' => [
            ['nome' => 'RICARDO MOURA', 'lista' => 'ofac', 'dados' => ['nome' => 'RICARDO MOURA', 'programa' => 'SDN']]], 'sem_resposta' => [], 'nao_procurados' => []]], $ident),
        'nada', 'falhou' => crePedido('PJ', $qsa, ['cadeia' => $cadeia], $ident),
        'conferir' => crePedido('PJ', $qsa + $erro('cadin_nacional') + [$esaj => $positiva([
            processo(1, 'R$ 84.200,00', 'DISTRIBUIDORA EXEMPLO LTDA', 'HORIZONTE ALIMENTOS LTDA', '02/09/2026'),
            processo(2, 'R$ 12.200,00', 'TRANSPORTES EXEMPLO <b>LTDA</b>', 'HORIZONTE ALIMENTOS LTDA', '14/03/2025'),
            processo(3, 'R$ 31.000,00', 'HORIZONTE ALIMENTOS LTDA', 'MERCADO EXEMPLO LTDA', '20/01/2026')])], ['cadeia' => $cadeia, 'listas_socios' => $pep], $ident),
        'muitos' => crePedido('PJ', ['razao_social' => NOME_LONGO, $esaj => ['total_registros' => 1962] + $positiva(array_map(
            fn (int $i) => processo($i, 'R$ 1.000,00', 'CREDORA EXEMPLO LTDA', NOME_LONGO, '02/09/2026'), range(1, 100)))],
            ['cadeia' => ['completa' => false, 'cortada' => true, 'motivo' => 'A cadeia tem mais empresas do que o relatório consulta'] + $cadeia], ['nome' => NOME_LONGO] + $ident),
        'parar' => crePedido('PJ', $qsa + ['ceis' => $positiva([['nome_informado' => 'HORIZONTE ALIMENTOS LTDA', 'orgao_sancionador' => 'Prefeitura de Exemplo', 'tipo' => 'Declaração de Inidoneidade', 'uf' => 'SP', 'data_inicio' => '01/02/2025', 'data_termino' => '01/02/2028']])], ['cadeia' => $cadeia], $ident),
        'falta' => crePedido('PJ', $qsa + $erro('cadin_nacional'), ['cadeia' => $cadeia], $ident),
        'pessoa' => crePedido('PF', ['pgfn_devedores' => ['total_divida' => 1240] + $positiva([['descricao' => 'Imposto de Renda Pessoa Física', 'total' => 1240, 'situacao' => 'Ativa']]),
            'participacao_societaria' => ['status' => 'Positiva', 'nada_consta' => false,
                'participacoes' => [['razao_social' => 'TELES COMERCIO LTDA', 'cnpj' => '11222333000181', 'qualificacao' => 'Sócio-Administrador', 'data_entrada' => '2019-05-10', 'situacao_cadastral' => 'ATIVA']],
                'encerradas' => [['razao_social' => 'ANDRADE SERVICOS LTDA', 'cnpj' => '11444777000161', 'qualificacao' => 'Sócio', 'data_entrada' => '2021-08-02', 'situacao_cadastral' => 'BAIXADA']]]], [],
            ['nome' => 'MARINA TELES ANDRADE', 'situacao' => 'REGULAR', 'uf' => 'SP', 'nascimento_iso' => '1980-08-07', 'nascimento_confirmado' => true, 'falecido' => false]),
        'pessoa-limpa', 'nascimento', 'espera-pessoa' => crePedido('PF', [], [], ['nome' => 'MARINA TELES ANDRADE', 'situacao' => 'REGULAR', 'uf' => 'SP', 'nascimento_iso' => null, 'nascimento_confirmado' => $cenario !== 'nascimento', 'falecido' => false]),
    };
    $pedido->update(['user_id' => $user->id, 'arquivo_path' => "relatorios/{$user->id}/r.pdf"]);
    Storage::disk('local')->put($pedido->arquivo_path, '%PDF-1.4 exemplo');
    ConsultaLote::whereIn('id', $pedido->todosLotes())->update(['user_id' => $user->id]);
    $linha = ConsultaLote::find($pedido->todosLotes()[0])->resultados()->first();
    Storage::disk('local')->put("comprovantes/{$user->id}/cndt.pdf", app('dompdf.wrapper')->loadHTML('<p>Certidão</p>')->output());
    $dados = $linha->resultado_dados;
    $dados['cndt']['comprovante_arquivo'] = "comprovantes/{$user->id}/cndt.pdf";
    $linha->update(['resultado_dados' => $dados]);
    if ($cenario === 'falhou') {
        $pedido->update(['status' => 'falhou', 'erro' => 'SQLSTATE interno', 'estornado_em' => now(), 'arquivo_path' => null]);
    }
    if ($cenario === 'nascimento') {
        $pedido->update(['status' => 'aguardando_dados', 'etapa' => 'identificacao', 'arquivo_path' => null]);
    }

    return $pedido->fresh();
}

/** Põe o pedido num ponto do caminho: as fontes de `$respondidas` já responderam e as outras do lote ainda correm. */
function avancar(RelatorioPedido $pedido, string $etapa, array $respondidas): void
{
    static $inteiros = [];
    $lote = ConsultaLote::find($pedido->todosLotes()[0]);
    $linha = $lote->resultados()->first();
    $inteiro = $inteiros[$pedido->id] ??= ['dados' => $linha->resultado_dados, 'comp' => $pedido->composicao];
    if ($etapa === 'pronto') {
        $linha->update(['status' => 'sucesso', 'resultado_dados' => $inteiro['dados']]);
        $lote->update(['status' => 'concluido']);
        $pedido->update(['status' => 'pronto', 'etapa' => 'montagem', 'composicao' => $inteiro['comp']]);

        return;
    }
    $previstas = array_merge(...array_values($inteiro['comp']['principal']), ...($etapa === 'principal' ? [] : array_values($inteiro['comp']['processos'])));
    // `principais`: tudo menos os tribunais, que ainda respondem.
    $respondidas = match ($respondidas) {
        ['todas'] => $previstas,
        ['principais'] => [...array_merge(...array_values($inteiro['comp']['principal'])), 'tjsp_esaj_primeiro_grau'],
        default => $respondidas,
    };
    $meta = [];
    foreach ($respondidas as $i => $chave) {
        $meta[$chave] = ['status' => 'sucesso', 'em' => now()->addSeconds($i)->toIso8601String()];
    }
    $lote->update(['status' => count($respondidas) === count($previstas) ? 'concluido' : 'processando', 'fontes_selecionadas' => $previstas]);
    $linha->update(['status' => 'processando', 'resultado_dados' => array_diff_key($inteiro['dados'], array_flip([...$previstas, '_fontes_meta']))
        + array_intersect_key($inteiro['dados'], array_flip($respondidas)) + ['_fontes_meta' => $meta]]);
    $locais = $etapa === 'principal' ? ['processos', 'listas', 'listas_socios', 'cadeia'] : [];
    $pedido->update(['status' => 'processando', 'etapa' => $etapa, 'lotes' => ['principal' => [$lote->id]] + ($locais ? [] : ['processos' => [$lote->id]]),
        'composicao' => array_diff_key($inteiro['comp'], array_flip($locais))]);
}

DB::beginTransaction();
try {
    $app->instance('request', Request::create('/'));
    app(SubscriptionPlanSeeder::class)->run();
    // O Estúdio é de administrador, e o portão do Conhecer está fechado até para ele: só o que já foi pedido abre.
    $user = User::factory()->create(['is_admin' => true]);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($user);

    echo "pronto\n";
    while (($linha = fgets(STDIN)) !== false) {
        [$metodo, $url, $campos] = json_decode($linha, true, flags: JSON_THROW_ON_ERROR);
        Cache::flush();
        if ($metodo === 'pedido') {
            echo json_encode(['id' => pedidoDaTela($user, $url)->id])."\n";

            continue;
        }
        if ($metodo === 'avancar') {
            avancar(RelatorioPedido::findOrFail((int) $url), $campos['etapa'], $campos['respondidas'] ?? []);
            echo "{}\n";

            continue;
        }
        if (! preg_match('#^/app/relatorios/(historico\?estudio=1|\d+/(resultado(\?(estudio|previa)=1)?|comprovante/[a-z0-9_]+|gaveta-processo\?chave=[\w%.-]+|dados))$#D', $url)) {
            throw new RuntimeException("Requisição inesperada $metodo $url");
        }
        $html = $campos['html'] ?? false;
        unset($campos['html']);
        $request = Request::create($url, $metodo, $campos, server: ['HTTP_ACCEPT' => $html ? 'text/html' : 'application/json']);
        $app->instance('request', $request);
        auth()->setUser($user->fresh());
        $response = $kernel->handle($request);
        echo json_encode(['status' => $response->getStatusCode(), 'tipo' => $response->headers->get('Content-Type'), 'body' => base64_encode($response->getContent())], JSON_THROW_ON_ERROR)."\n";
        $kernel->terminate($request, $response);
    }
    Http::assertNothingSent();
} finally {
    DB::rollBack(0);
}
