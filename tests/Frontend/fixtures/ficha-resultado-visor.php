<?php

/*
 * A tela do resultado da certidão com o visor e a marca (16/12/2026), para conferir o desenho no navegador:
 *   cp <um PDF de certidão da Ficha> tests/Frontend/fixtures/.visor-fixture.pdf   (fora do git)
 *   scripts/agente/container php tests/Frontend/fixtures/ficha-resultado-visor.php > visor.json
 * As páginas viram data: na própria página (o navegador das fotos não fala com o servidor). Tudo numa transação desfeita.
 */
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test')) {
    throw new RuntimeException('Exige banco isolado');
}
config(['app.ficha_url' => 'https://fichadoimovel.com.br', 'app.ficha_compra' => true, 'app.papel' => 'ficha', 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok']);

use App\Models\FichaPedido;
use App\Support\Ficha\PaginasPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

view()->share('errors', new Illuminate\Support\ViewErrorBag);
DB::beginTransaction();
register_shutdown_function(fn () => DB::rollBack());
(new Database\Seeders\SubscriptionPlanSeeder)->run();
Storage::disk('local')->put('ficha/pdfs/visor-fixture.pdf', (string) file_get_contents(base_path('tests/Frontend/fixtures/.visor-fixture.pdf')));

$saida = [];
foreach (['sem-marca' => [null, false], 'com-marca' => ['ficha_corretor', false], 'pronto' => ['ficha_corretor', true]] as $caso => [$plano, $pronto]) {
    $u = App\Models\User::factory()->create(['origem_cadastro' => 'ficha', 'name' => 'Marina', 'sobrenome' => 'Prado', 'email' => $caso.'@exemplo.com.br', 'credits' => 20]);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    if ($plano !== null) {
        $pl = App\Models\SubscriptionPlan::where('codigo', $plano)->firstOrFail();
        App\Models\AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $pl->id, 'status' => 'ativa', 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0,
            'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_'.$u->id, 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
        app(App\Services\Ficha\MarcaImobiliaria::class)->salvar($u, ['nome' => 'Casa Alta Imóveis', 'contato' => 'CRECI 1234-J · (67) 99999-0000'], null);
    }
    $p = FichaPedido::create(['token' => Str::random(40), 'produto' => 'documento-certidao-trabalhista', 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => FichaPedido::PRONTO,
        'valor' => 4.9, 'protocolo_oficialdata' => 900, 'arquivo_path' => 'ficha/pdfs/visor-fixture.pdf', 'pdf_expira_em' => now()->addMonths(6), 'pago_em' => now(),
        'dados' => ['tipo' => 'documento', 'documento' => 'certidao-trabalhista', 'uf' => 'MS', 'pessoa' => ['documento' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'],
            'motor' => ['resultado' => ['pessoas' => [['documento' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA', 'papel' => 'pessoa', 'consultada' => true,
                'fontes' => [['chave' => 'cndt', 'rotulo' => 'CNDT (débitos trabalhistas)', 'grupo' => 'trabalhista', 'situacao' => 'negativa',
                    'status_texto' => 'Código 108191047/2026 · emitida em 16/12/2026 · vale até 14/06/2027']], 'processos' => [], 'protestos' => []]]]]]]);
    if ($pronto) {
        Storage::disk('local')->put('ficha/pdfs/visor-marca.pdf', 'x');
        $p->alterarDados(fn (array $d) => $d + ['marca_pdf' => ['arquivo' => 'ficha/pdfs/visor-marca.pdf', 'versao' => app(App\Services\Ficha\MarcaImobiliaria::class)->da($u)['versao'], 'pago' => 0]]);
    }
    Illuminate\Support\Facades\Auth::guard('web')->setUser($u);
    // As rotas da Ficha dependem do host da configuração do boot: chama o controller direto, como a rota faria.
    app()->instance('request', Illuminate\Http\Request::create('https://fichadoimovel.com.br/app/pedido/'.$p->codigo()));
    $html = app(App\Http\Controllers\Ficha\CompraFichaController::class)->pedidoDaConta($p->codigo())->getContent();
    foreach (PaginasPdf::de($p) as $pg) {
        $png = Storage::disk('local')->get(PaginasPdf::imagem($p, $pg['n']));
        $html = preg_replace('#https://fichadoimovel\.com\.br/pedidos/'.$p->token.'/pagina/'.$pg['n'].'\?v=[a-f0-9]+#', 'data:image/png;base64,'.base64_encode($png), $html);
    }
    $saida['visor-'.$caso] = ['html' => $html, 'andamento' => []];
}
// A página do QR: código bom e código que não confere.
config(['app.papel' => '']);
foreach (['ok' => App\Support\Documento\Conferencia::codigo('rel', '48E52573148D'), 'nao' => 'rel-48E52573148D-20261216-0000000000'] as $caso => $codigo) {
    app()->instance('request', Illuminate\Http\Request::create('https://fichadoimovel.com.br/v/'.$codigo));
    $saida['conferencia-'.$caso] = ['html' => app(App\Http\Controllers\Ficha\ConferenciaFichaController::class)($codigo)->getContent(), 'andamento' => []];
}
echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
