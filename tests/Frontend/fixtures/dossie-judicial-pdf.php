<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco e ambiente isolados.');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'fixture-sem-rede',
    'advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'certidao_stj', 'certidao_tjsp_civel'],
    'advocacia.fontes_em_manutencao' => [], 'consultas.fontes_pausadas' => []]);
config()->set('varredura_judicial.fontes', array_intersect_key(config('varredura_judicial.fontes'), array_flip(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])));
Illuminate\Support\Facades\DB::beginTransaction();
try {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = App\Models\User::factory()->create(['is_admin' => true, 'name' => 'Revisão sintética', 'credits' => 1000]);
    Illuminate\Support\Facades\Auth::setUser($user);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'nome' => 'Empresa fictícia · amostra']);
    $saida = storage_path('app/evidencias/dossie-judicial-amostras-20261102');
    Illuminate\Support\Facades\File::ensureDirectoryExists($saida);
    $report = [];
    foreach (App\Services\Relatorios\DossieJudicial::CLASSES as $classe => $config) {
        $dados = ['classe' => $classe, 'documento' => $cliente->documento, 'nome' => $cliente->nome,
            'ufs' => ['GO', 'SP'], 'esferas' => ['estadual', 'superiores'], 'finalidade' => 'Amostra sintética sem consulta externa'];
        $oferta = app(App\Services\Relatorios\DossieJudicial::class)->compor($user, $dados);
        $pedido = App\Models\RelatorioPedido::create(['user_id' => $user->id, 'ator_user_id' => $user->id,
            'tipo' => App\Services\Relatorios\DossieJudicial::tipo($classe), 'documento' => $cliente->documento,
            'tipo_pessoa' => 'PJ', 'nome_informado' => $cliente->nome, 'ufs' => $dados['ufs'], 'finalidade' => $dados['finalidade'],
            'alvo_tipo' => 'cliente', 'alvo_id' => $cliente->id, 'composicao' => ['judicial' => $oferta], 'preco_cobrado' => 0]);
        $lotes = [];
        foreach ($oferta['lotes'] as $grupo => $fontes) {
            $etapa = str_starts_with($grupo, 'certidoes') ? 'principal' : 'processos';
            $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'fontes_selecionadas' => $fontes,
                'status' => 'concluido', 'total_participantes' => 1, 'origem' => 'relatorio', 'creditos_cobrados' => 0]);
            $lotes[$etapa][] = $lote->id;
            $resposta = ['_fontes_meta' => []];
            foreach ($fontes as $chave) {
                if ($chave === 'certidao_stj') {
                    continue;
                }
                $resposta[$chave] = str_starts_with($chave, 'tjsp_')
                    ? ['status' => 'Positiva', 'total_registros' => 2, 'tem_mais_paginas' => true,
                        'mensagem' => 'Amostra fictícia: relação parcial, páginas adicionais não contratadas.',
                        'registros' => [['processo' => '10007440420268260022', 'instancia' => '1º grau', 'situacao' => 'Em andamento', 'parte_consultada_polo' => 'Ré'],
                            ['processo' => '10036434720248260344', 'situacao' => 'Arquivado', 'parte_consultada_polo' => 'Autora']]]
                    : ['status' => 'Negativa'];
                $resposta['_fontes_meta'][$chave] = ['status' => 'sucesso', 'em' => now()->toIso8601String()];
            }
            App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'cliente', 'cliente_id' => $cliente->id,
                'alvo_documento' => $cliente->documento, 'status' => 'sucesso', 'resultado_dados' => $resposta]);
        }
        $pedido->update(['lotes' => $lotes]);
        $payload = app(App\Services\Relatorios\MontarDossieJudicial::class)->dados($pedido);
        $pdf = App\Support\PdfReport::render('reports.judicial.dossie', $payload)->output();
        file_put_contents($saida.'/'.$classe.'.pdf', $pdf);
        $report[$classe] = ['paginas' => App\Support\Reports\AnexosPdf::contar($pdf), 'fontes' => count($payload['linhas']), 'processos' => count($payload['numeros'])];
    }
    if (Illuminate\Support\Facades\Http::recorded()->isNotEmpty()) {
        throw new RuntimeException('HTTP externo inesperado.');
    }
    file_put_contents($saida.'/report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode(['diretorio' => $saida, 'amostras' => $report], JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
