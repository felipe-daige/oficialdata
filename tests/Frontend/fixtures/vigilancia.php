<?php

// Fixture da revisão visual de /app/vigilancia: banco de teste isolado, transação revertida,
// rede bloqueada e fila falsa. Nenhuma chamada paga, assinatura real ou débito.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! in_array(config('database.connections.pgsql.database'), ['oficialdata_test', 'oficialdata_test_vigilancia_preco_20261018'], true) || ! app()->environment('testing')) {
    throw new RuntimeException('Exige ambiente e banco isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true, 'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'fixture', 'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
        // Em produção o TJSP sai por robô próprio (custo 0) e entra na cota semanal; o custo do
        // catálogo de teste passa do teto, então o teto sobe para reproduzir a produção.
        'planos.custo_max_parte_verificacao' => 99]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    $entrar = function (App\Models\User $user) use ($app) {
        $app['auth']->setUser($user);
        $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
        $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
        $ctx = new App\Support\AccountContext($user, $user, $account, $member);
        $app->instance(App\Support\AccountContext::class, $ctx);
        Illuminate\Support\Facades\View::share('accountContext', $ctx);
        Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    };
    $render = function (string $path, bool $fragmento = false) use ($app) {
        $req = Illuminate\Http\Request::create('https://processos.test'.$path);
        $req->setLaravelSession(app('session')->driver());
        if ($fragmento) {
            $req->headers->set('X-Requested-With', 'XMLHttpRequest');
        }
        $app->instance('request', $req);
        $r = app(App\Http\Controllers\Dashboard\VigilanciaController::class)->index($req);

        return $r instanceof Illuminate\View\View ? $r->render() : $r->getContent();
    };
    $novoUsuario = function (string $nome, string $plano) {
        // Cadastro completo: sem a faixa "complete seu cadastro" na topbar, como o usuário comum.
        $user = App\Models\User::factory()->create(['name' => $nome, 'sobrenome' => 'Fixture', 'telefone' => '11987654321', 'cpf' => '52998224725', 'credits' => 12.5]);
        App\Models\AccountSubscription::create(['user_id' => $user->id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', $plano)->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);

        return $user;
    };

    // ── Carteira cheia: nomes longos, estados distintos, cota parcialmente usada ──
    $user = $novoUsuario('Revisão vigilância', 'escritorio');
    $entrar($user);
    $nomes = ['Aurora Comércio, Importação e Participações Societárias de Longo Prazo Ltda.', 'Boreal Engenharia S.A.', 'Construtora Vale do Sul Ltda.',
        'Instituto Nova Era', 'Marina Costa', 'Grupo Alvorada Holding', 'Clínica Vida Mais', 'Comercial Ribeiro'];
    $clientes = [];
    foreach (range(1, 28) as $i) {
        $nome = $nomes[$i - 1] ?? 'Cliente sintético '.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $clientes[] = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => $nome, 'razao_social' => $nome,
            'documento' => $i === 5 ? '52998224725' : str_pad((string) (11222333000100 + $i * 7919), 14, '0', STR_PAD_LEFT),
            'tipo_pessoa' => $i === 5 ? 'PF' : 'PJ']);
    }
    $v = fn ($c, $t, $g, $extra = []) => App\Models\VigilanciaParte::create(array_merge(['user_id' => $user->id, 'cliente_id' => $c->id,
        'tribunal' => $t, 'grau' => $g, 'preco_mensal' => 2, 'frequencia_dias' => 7, 'status' => 'ativa'], $extra));
    $v($clientes[0], '8.26', 1, ['ultima_varredura_em' => now()->subHours(3), 'inclusa_plano' => true, 'preco_mensal' => 0]);
    $v($clientes[0], '8.26', 2, ['ultima_varredura_em' => now()->subHours(3), 'frequencia_dias' => 1, 'preco_mensal' => 7]);
    $v($clientes[1], '8.26', 1, ['pausada_motivo' => 'saldo', 'ultima_varredura_em' => now()->subDays(9), 'status' => 'pausada']);
    $v($clientes[2], '8.26', 1, app(App\Services\Monitoramento\VigilanciaPartes::class)->novaCobrancaPorVerificacao()
        ? ['cobranca_por_verificacao' => true, 'preco_mensal' => 15.60] : []);
    $v($clientes[3], '8.05', 1, ['pausada_motivo' => 'cobertura', 'ultima_varredura_em' => now()->subDays(2)]);
    $v($clientes[4], '8.26', 2, ['ultima_varredura_em' => now()->subDay(), 'frequencia_dias' => 30, 'preco_mensal' => 1]);
    foreach (array_slice($clientes, 5, 7) as $c) {
        $v($c, '8.26', 1, ['ultima_varredura_em' => now()->subDays(1)]);
    }
    foreach ([['10007440420268260022', '1000744-04.2026.8.26.0022', 1, 'Ação de cobrança', 'Contrato de prestação de serviços', true],
        ['21567891220238260000', '2156789-12.2023.8.26.0000', 2, 'Apelação cível', 'Tributário', false],
        ['10011223320258260100', '1001122-33.2025.8.26.0100', 1, 'Execução de título extrajudicial', null, false]] as [$cnj, $fmt, $grau, $classe, $assunto, $mon]) {
        App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $clientes[0]->id, 'numero_cnj' => $cnj, 'numero_formatado' => $fmt,
            'tribunal' => '8.26', 'grau' => $grau, 'classe' => $classe, 'assunto' => $assunto, 'monitorado' => $mon, 'primeira_vez_em' => now()->subDays($grau * 3)]);
    }

    $out = [
        'usuario' => $user->id,
        'clientes' => array_map(fn ($c) => 'cliente:'.$c->id, $clientes),
        'cheia' => $render('/app/vigilancia'),
        'fragmento' => $render('/app/vigilancia', true),
    ];
    $previa = app(App\Services\Monitoramento\PreviaVigilancia::class);
    $out['previa'] = $previa->emitir($user, ['alvos' => ['cliente:'.$clientes[0]->id, 'cliente:'.$clientes[12]->id], 'destinos' => ['8.26|1', '8.26|2'], 'frequencia_dias' => 7]);

    // ── Carteira vazia, sem cota: só clientes ──
    $vazio = $novoUsuario('Revisão vazia', 'free');
    $entrar($vazio);
    App\Models\Cliente::create(['user_id' => $vazio->id, 'nome' => 'Primeiro Cliente Ltda.', 'razao_social' => 'Primeiro Cliente Ltda.', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $out['vazia'] = $render('/app/vigilancia');

    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
