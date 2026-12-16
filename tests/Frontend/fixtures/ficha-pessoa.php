<?php

/*
 * A página da pessoa da Ficha, com dados inventados, para conferir o desenho no navegador:
 *   scripts/agente/container php tests/Frontend/fixtures/ficha-pessoa.php > pessoa.json
 * Tudo dentro de uma transação desfeita no fim.
 */
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test')) {
    throw new RuntimeException('Exige banco isolado');
}
config()->set('app.ficha_url', 'https://fichadoimovel.com.br');
config()->set('app.ficha_compra', true);
app()->instance('ficha.consultas_pessoa', array_fill_keys(['processos', 'protestos', 'debitos-federais', 'certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal'], ['SP' => ['PF' => 4.9, 'PJ' => 4.9], 'MG' => ['PF' => 9.9, 'PJ' => 4.9]]));

use App\Models\FichaPedido;
use App\Support\Ficha\FichaDaPessoa;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
register_shutdown_function(fn () => DB::rollBack());
$conta = App\Models\User::factory()->create(['origem_cadastro' => 'ficha', 'name' => 'Marina', 'sobrenome' => 'Prado', 'email' => 'marina@exemplo.com.br']);
app(App\Services\Accounts\AccountService::class)->ensureForOwner($conta);
Illuminate\Support\Facades\Auth::setUser($conta);
$f = fn (string $chave, string $rotulo, string $grupo, string $sit) => ['chave' => $chave, 'rotulo' => $rotulo, 'grupo' => $grupo, 'tema' => App\Services\Relatorios\LeitorResultados::temaDe($grupo), 'situacao' => $sit, 'status_texto' => null];
$pedido = fn (string $doc, string $nome, string $produto, string $status, array $dados, int $dias = 0) => tap(FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => $produto, 'user_id' => $conta->id, 'autor_user_id' => $conta->id, 'status' => $status,
    'valor' => 129, 'emolumento' => 0, 'pago_em' => now(), 'arquivo_path' => $status === FichaPedido::PRONTO ? 'x.pdf' : null, 'avisado_pronto_em' => now(), 'dados' => $dados]), function ($p) use ($dias) {
        FichaPedido::whereKey($p->id)->update(['created_at' => now()->subDays($dias)]);
        app(App\Services\Ficha\PessoasFicha::class)->recolher($p->fresh());
    });
$imovel = ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Campinas', 'uf' => 'SP'];
$pj = '11222333000181';
$avulsa = fn (string $doc, string $nome, string $slug) => ['tipo' => 'documento', 'documento' => $slug, 'uf' => 'SP', 'pessoa' => ['documento' => $doc, 'nome' => $nome]];
$resultado = fn (string $doc, string $nome, string $papel, array $fontes, array $processos = [], array $protestos = []) => ['motor' => ['resultado' => ['pessoas' => [['documento' => $doc, 'nome' => $nome, 'papel' => $papel, 'origem' => 'informado', 'vinculo' => null, 'consultada' => true, 'fontes' => $fontes, 'processos' => $processos, 'protestos' => $protestos]]]]];

// 1. Uma certidão pronta e a busca de processos rodando: o caso do Felipe.
$pedido($pj, 'CONSTRUTORA EXEMPLO LTDA', 'documento-certidao-trabalhista', FichaPedido::PRONTO, $avulsa($pj, 'CONSTRUTORA EXEMPLO LTDA', 'certidao-trabalhista') + $resultado($pj, 'CONSTRUTORA EXEMPLO LTDA', 'pessoa', [$f('cndt', 'CNDT (débitos trabalhistas)', 'trabalhista', 'negativa')]), 1);
$pedido($pj, 'CONSTRUTORA EXEMPLO LTDA', 'documento-processos', FichaPedido::EM_PRODUCAO, $avulsa($pj, 'CONSTRUTORA EXEMPLO LTDA', 'processos'));
// 2. Tudo consultado, em dois pedidos, com muita fonte.
$maria = '11144477735';
$tribunais = [];
foreach (App\Support\Uf::TODAS as $i => $uf) {
    $sigla = $uf === 'DF' ? 'TJDFT' : 'TJ'.$uf;
    foreach ([1, 2] as $grau) {
        $tribunais[] = $f($sigla.$grau, "{$sigla} / eproc: Processos do {$grau}º grau (".App\Support\Uf::nome($uf).')', 'processos', $uf === 'SP' && $grau === 1 ? 'positiva' : (in_array($uf, ['BA', 'RN'], true) || ($uf === 'TO' && $grau === 2) ? 'nao_respondeu' : 'negativa'));
    }
}
foreach (range(1, 6) as $i) {
    $tribunais[] = $f('trf'.$i, "TRF{$i} / PJe: Processos do 1º grau", 'processos', $i === 6 ? 'nao_respondeu' : 'negativa');
}
foreach (range(1, 24) as $i) {
    $tribunais[] = $f('trt'.$i, "CEAT Digital: TRT{$i}", 'processos', $i === 9 ? 'nao_respondeu' : 'negativa');
}
shuffle($tribunais);
$pedido($maria, 'MARIA SOUZA PRADO', 'documento-processos', FichaPedido::PRONTO, $avulsa($maria, 'MARIA SOUZA PRADO', 'processos') + $resultado($maria, 'MARIA SOUZA PRADO', 'pessoa', $tribunais, array_map(fn ($i) => ['tribunal' => 'TJSP / eproc: Processos do 1º grau (São Paulo)', 'numero' => '1012345672025826'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'classe' => $i === 1 ? 'Execução de Título Extrajudicial' : 'Procedimento Comum Cível', 'distribuicao' => '12/03/2025'], range(1, 11))));
$pedido($maria, 'MARIA SOUZA PRADO', 'posso-comprar', FichaPedido::PRONTO, ['modo' => 'compra', 'imovel' => $imovel, 'vendedores' => [['documento' => $maria, 'nome' => 'MARIA SOUZA PRADO', 'nascimento' => '1971-03-14']]] + $resultado($maria, 'MARIA SOUZA PRADO', 'vendedor',
    [$f('protestos', 'Protestos (Cenprot Nacional)', 'protesto', 'positiva'), $f('pgfn', 'Dívida ativa da União', 'divida', 'negativa'), $f('cndt', 'CNDT (débitos trabalhistas)', 'trabalhista', 'negativa'), $f('tj', 'Certidão cível do TJSP', 'tj_civel', 'negativa'), $f('ceis', 'CEIS', 'sancao', 'negativa')], [], [['cartorio' => '1º Tabelião de Protesto', 'cidade' => 'Campinas', 'uf' => 'SP', 'data' => '02/02/2026', 'valor' => 12000]]), 4);
// 3. Achada na matrícula, nunca consultada.
$pedido('52998224725', 'JOÃO PRADO', 'documento-leitura-matricula', FichaPedido::PRONTO, ['tipo' => 'documento', 'documento' => 'leitura-matricula', 'leitura' => ['anexo' => 'x'], 'motor' => ['leitura' => ['estado' => 'concluida', 'imovel' => ['matricula' => '28.651'], 'donos' => [['nome' => 'JOÃO PRADO', 'documento' => '52998224725', 'fracao' => '50%', 'ato' => 'R.5']]]]], 2);

$saida = [];
foreach (['rodando' => $pj, 'completa' => $maria, 'achada' => '52998224725'] as $nome => $doc) {
    $p = App\Models\FichaPessoa::where('documento', $doc)->where('user_id', $conta->id)->sole();
    $ficha = FichaDaPessoa::ficha($conta, $p->id);
    $saida['pessoa-'.$nome] = ['html' => view('ficha.area.pessoa', ['titulo' => $ficha['nome'], 'descricao' => 'x', 'canonical' => 'x', 'privado' => true, 'p' => $ficha, 'errors' => new Illuminate\Support\ViewErrorBag])->render(),
        'andamento' => ['temas' => ['processos' => ['feitas' => 23, 'total' => 53]], 'pedidos' => (object) collect($ficha['onde'])->where('vivo', true)->mapWithKeys(fn ($o) => [$o['id'] => ['feitas' => 23, 'total' => 53]])->all(), 'marca' => $ficha['marca']]];
}
echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
