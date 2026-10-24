<?php

// Fixture da validação visual do acompanhamento da colagem (colagem-acompanhamento-visual.test.mjs):
// renderiza a página REAL (controller + layout) para três colagens sintéticas e devolve o HTML e o
// /status de cada uma. Banco de teste isolado e tudo dentro de uma transação desfeita no fim.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test') || ! app()->environment('testing')) {
    throw new RuntimeException('Exige ambiente e banco isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Revisão acompanhamento', 'is_admin' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $user->id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'essencial')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);

    $agora = now()->startOfSecond();
    $tribunais = [
        ['8.26', 'TJSP', '0100'], ['8.13', 'TJMG', '0024'], ['4.03', 'TRF3', '6100'], ['5.02', 'TRT2', '0034'],
        ['8.19', 'TJRJ', '0001'], ['8.16', 'TJPR', '0001'], ['8.21', 'TJRS', '0001'], ['8.05', 'TJBA', '0001'],
    ];
    $seq = 1000;
    $cnj = function (array $t) use (&$seq) {
        [$jtr, , $origem] = $t;
        $j = substr($jtr, 0, 1);
        $tr = substr($jtr, 2, 2);
        $base = str_pad((string) $seq++, 7, '0', STR_PAD_LEFT);
        $dv = str_pad((string) (98 - (int) bcmod($base.'2024'.$j.$tr.$origem.'00', '97')), 2, '0', STR_PAD_LEFT);

        return $base.$dv.'2024'.$j.$tr.$origem;
    };
    $progresso = app(App\Services\Monitoramento\ProgressoVarredura::class);
    $exec = function (App\Models\Processo $p, string $desfecho, $em, float $estornado = 0) {
        Illuminate\Support\Facades\DB::table('monitoramento_execucoes')->insert(['user_id' => $p->user_id, 'tipo' => 'processo', 'alvo_id' => $p->id,
            'alvo_rotulo' => $p->numero_formatado, 'desfecho' => $desfecho, 'novidades' => 0, 'valor_estornado' => $estornado, 'created_at' => $em]);
    };
    $polos = [['autor' => 'Aurora Comércio e Participações Ltda.', 'reu' => 'Banco Alfa S.A.'], ['autor' => 'Cooperativa Beta', 'reu' => 'Aurora Comércio e Participações Ltda.']];
    $classes = ['Procedimento Comum Cível', 'Execução de Título Extrajudicial', 'Ação Trabalhista - Rito Ordinário', 'Cumprimento de Sentença'];

    // Monta uma colagem: $plano = lista de [índice do tribunal, desfecho] — desfecho: pronto, nao_localizado,
    // fora_do_ar, consultando, registrando, fila, religado, ja, invalido, nao_atendido.
    $colagem = function (string $nome, array $plano, $confirmada) use ($user, $tribunais, $cnj, $progresso, $exec, $polos, $classes) {
        $gaveta = App\Models\ProcessoGaveta::create(['user_id' => $user->id, 'nome' => $nome, 'criado_por' => $user->id]);
        $itens = [];
        foreach ($plano as $k => [$ti, $desfecho]) {
            $t = $tribunais[$ti];
            $numero = $cnj($t);
            $item = ['numero' => $numero, 'numero_formatado' => App\Models\Processo::formatarNumero($numero), 'tribunal' => $t[1],
                'grupo' => 'buscar', 'motivo' => null, 'preco' => 1.2, 'situacao' => 'buscando', 'processo_id' => null, 'erro' => null];
            if (in_array($desfecho, ['invalido', 'nao_atendido'], true)) {
                $item = ['grupo' => $desfecho, 'situacao' => 'fora', 'tribunal' => $desfecho === 'invalido' ? null : 'TJAP', 'preco' => 0.0,
                    'motivo' => $desfecho === 'invalido' ? 'Número fora do padrão CNJ ou com dígito verificador errado.' : 'Tribunal sem consulta pública disponível.'] + $item;
                $itens[] = $item;

                continue;
            }
            $p = App\Models\Processo::create(['user_id' => $user->id, 'numero_cnj' => $numero, 'numero_formatado' => $item['numero_formatado'],
                'monitorado' => true, 'classe' => $classes[$k % 4], 'polos' => $polos[$k % 2]]);
            $gaveta->processos()->attach($p->id, ['created_at' => now()]);
            foreach (range(1, ($k % 5) * 7 + 3) as $m) {
                App\Models\ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => '2026-09-'.str_pad((string) (($m % 28) + 1), 2, '0', STR_PAD_LEFT),
                    'texto' => 'Movimento '.$m, 'hash' => App\Models\ProcessoMovimentacao::hashDe('2026-09-01', 'Movimento '.$m.$p->id), 'tier' => App\Models\ProcessoMovimentacao::TIER_RELEVANTE]);
            }
            $item['processo_id'] = $p->id;
            $quando = $confirmada->copy()->addSeconds(20 + $k * 11);
            match ($desfecho) {
                'pronto' => $exec($p, 'sem_novidade', $quando),
                'nao_localizado' => $exec($p, 'nao_localizado', $quando, 1.2),
                'fora_do_ar' => $exec($p, 'sem_resposta', $quando),
                'consultando' => $progresso->consultando(collect([$p]), $t[1]),
                'registrando' => $progresso->registrando(collect([$p])),
                'fila' => $progresso->fila(collect([$p])),
                default => null,
            };
            if ($desfecho === 'religado') {
                $item['situacao'] = 'religado';
                $item['grupo'] = 'religar';
            }
            if ($desfecho === 'ja') {
                $item['situacao'] = 'ja_monitorado';
                $item['grupo'] = 'monitorado';
            }
            $itens[] = $item;
        }

        return [$gaveta, App\Models\ProcessoColagem::create(['user_id' => $user->id, 'criado_por' => $user->id, 'gaveta_id' => $gaveta->id,
            'gaveta_nome' => $gaveta->nome, 'itens' => $itens, 'cobrado' => 30.0, 'confirmada_em' => $confirmada])];
    };

    // Em andamento: 5 tribunais, de tudo um pouco.
    [, $andando] = $colagem('Lista de 24/10/2026 14:32', [
        [0, 'consultando'], [0, 'registrando'], [0, 'pronto'], [0, 'pronto'], [0, 'nao_localizado'], [0, 'fila'],
        [1, 'consultando'], [1, 'pronto'], [1, 'fila'], [2, 'registrando'], [2, 'pronto'], [3, 'fora_do_ar'], [3, 'pronto'],
        [4, 'fila'], [4, 'fila'], [0, 'religado'], [0, 'ja'], [0, 'invalido'], [0, 'nao_atendido'],
    ], $agora->copy()->subMinutes(2)->subSeconds(14));

    // Concluída com 8 tribunais (mapa pagina) e alguns que não entraram.
    $plano = [];
    foreach (range(0, 7) as $ti) {
        $plano[] = [$ti, 'pronto'];
        $plano[] = [$ti, 'pronto'];
    }
    $plano[] = [0, 'nao_localizado'];
    $plano[] = [3, 'fora_do_ar'];
    $plano[] = [0, 'invalido'];
    [, $pronta] = $colagem('Carteira escritório out/26', $plano, $agora->copy()->subMinutes(30));

    // Concluída, gaveta excluída depois.
    [$gavetaApagada, $semGaveta] = $colagem('Lista antiga', [[0, 'pronto'], [1, 'pronto']], $agora->copy()->subDays(3));
    $gavetaApagada->delete();

    $controller = app(App\Http\Controllers\Dashboard\ProcessoColagensController::class);
    $out = [];
    foreach (['andando' => $andando, 'pronta' => $pronta, 'semgaveta' => $semGaveta] as $chave => $c) {
        $req = Illuminate\Http\Request::create('https://processos.test/app/processos/listas/'.$c->id);
        $req->setLaravelSession(app('session')->driver());
        $app->instance('request', $req);
        $out[$chave] = ['id' => $c->id, 'html' => $controller->show($req, $c->id)->render(),
            'status' => json_decode($controller->status($c->id)->getContent(), true)];
    }
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
