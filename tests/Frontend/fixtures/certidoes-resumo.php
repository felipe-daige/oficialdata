<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test_renovacao') {
    throw new RuntimeException('Exige banco isolado da renovação.');
}
Illuminate\Support\Facades\Notification::fake();
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Storage::fake('local');
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Marina Souza', 'is_admin' => true]);
    $app['auth']->setUser($user);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $alertas = [];
    foreach ([
        ['renovada', 'CNDT', 'Horizonte Comércio Ltda.', 'Negativa', 'Resultado: Negativa. Válida até 12/04/2027. Próxima renovação: 07/04/2027.', 'baixa'],
        ['apontamento_novo', 'Certidão cível', 'Horizonte Comércio Ltda.', 'Positiva', 'Resultado: Positiva. Próxima consulta: 16/11/2026.', 'alta'],
        ['falhou', 'CND Federal', 'Empresa com nome extenso para conferir a leitura no celular Ltda.', '', 'Não conseguimos consultar hoje. O valor voltou ao saldo. Tentamos de novo em 19/10.', 'baixa'],
        ['nao_renovada', 'CRF FGTS', 'Aurora Serviços Ltda.', '', 'Faltou saldo. Adicione saldo e religue o acompanhamento.', 'alta'],
    ] as $i => [$evento, $fonte, $alvo, $status, $mensagem, $severidade]) {
        $alertas[] = (new App\Models\Alerta)->forceFill([
            'id' => $i + 1, 'user_id' => $user->id, 'tipo' => $evento === 'nao_renovada' ? 'certidao_renovacao_pausada' : 'certidao_renovada',
            'titulo' => $fonte.' de '.$alvo, 'descricao' => $mensagem, 'severidade' => $severidade,
            'detalhes' => ['evento' => $evento, 'certidao_nome' => $fonte, 'alvo_nome' => $alvo,
                'certidao_status' => $status, 'mensagem' => $mensagem, 'arquivo_url' => 'https://exemplo.test/documento'],
        ]);
    }
    $docPath = "comprovantes/{$user->id}/2026/10/certidao-civel.pdf";
    Illuminate\Support\Facades\Storage::disk('local')->put($docPath,
        Barryvdh\DomPDF\Facade\Pdf::loadHTML('<h1>Certidão da fonte</h1><p>Documento sintético para teste.</p>')->output());
    $alertas[1]->detalhes = array_merge($alertas[1]->detalhes, ['arquivo_path' => $docPath]);
    $alertas[] = (new App\Models\Alerta)->forceFill([
        'id' => 5, 'tipo' => 'certidao_renovacao_prevista', 'severidade' => 'baixa',
        'titulo' => 'CRF FGTS de Horizonte', 'descricao' => 'Renovar em 04/11. R$ 0,98 por consulta.',
        'detalhes' => ['evento' => 'prevista', 'certidao_nome' => 'CRF FGTS', 'alvo_nome' => 'Horizonte Comércio Ltda.',
            'prevista_em' => '2026-11-04', 'mensagem' => 'Renovar em 04/11. R$ 0,98 por consulta.'],
    ]);
    $n = new App\Notifications\MonitoramentoDigestNotification($alertas);
    $mailMessage = $n->toMail($user);
    $mail = (string) $mailMessage->render();
    $segundoPath = "comprovantes/{$user->id}/2026/10/cndt.pdf";
    Illuminate\Support\Facades\Storage::disk('local')->put($segundoPath,
        Barryvdh\DomPDF\Facade\Pdf::loadHTML('<h1>CNDT</h1><p>Documento sintético para teste.</p>')->output());
    $pacote = app(App\Support\Monitoramento\AnexosCertidoes::class)->preparar([
        ['user_id' => $user->id, 'path' => $docPath, 'fonte' => 'Certidão cível', 'alvo' => 'Horizonte Comércio Ltda.', 'status' => 'Positiva'],
        ['user_id' => $user->id, 'path' => $segundoPath, 'fonte' => 'CNDT', 'alvo' => 'Aurora Serviços Ltda.', 'status' => 'Negativa'],
    ], $user->id);
    $mail = preg_replace_callback('/src="([^"]+)"/', function ($m) {
        $path = public_path(parse_url(html_entity_decode($m[1]), PHP_URL_PATH) ?: '');

        return is_file($path) ? 'src="data:image/png;base64,'.base64_encode(file_get_contents($path)).'"' : $m[0];
    }, $mail);
    $c = (new App\Models\Certidao)->forceFill([
        'id' => 1, 'user_id' => $user->id, 'tipo' => 'crf_fgts', 'status' => 'Regular',
        'alvo_documento' => '11222333000181', 'emitida_em' => '2026-10-05', 'valida_ate' => '2026-11-03',
    ]);
    $estado = ['certidao_id' => 1, 'ativa' => false, 'pausada' => false, 'elegivel' => true, 'prevista' => '04/11/2026'];
    $vencida = (clone $c)->forceFill(['id' => 2, 'valida_ate' => '2026-10-03']);
    $dados = [
        'certidoes' => new Illuminate\Pagination\LengthAwarePaginator([$c], 1, 50),
        'linhas' => collect([
            ['certidao' => $c, 'dias' => 17, 'alvo' => 'Horizonte Comércio Ltda.', 'pdf' => null, 'estado' => $estado],
            ['certidao' => $vencida, 'dias' => -14, 'alvo' => 'Aurora Serviços Ltda.', 'pdf' => null, 'estado' => array_merge($estado, ['certidao_id' => 2])],
        ]),
        'filtro' => 'todas', 'busca' => '',
    ];
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
    $css = implode("\n", array_map(fn ($p) => file_get_contents(public_path('build/'.$p)), $manifest['resources/css/app.css']['css'] ?? [$manifest['resources/css/app.css']['file']]));
    echo json_encode([
        'mail' => $mail, 'whatsapp' => $n->toWhatsapp($user)->texto,
        'anexos' => count($mailMessage->rawAttachments),
        'pacote_base64' => $pacote ? base64_encode(Illuminate\Support\Facades\Storage::disk('local')->get($pacote['path'])) : null,
        'vencimentos' => '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'.$css.'</style></head><body style="background:var(--ui-canvas)">'.view('autenticado.consulta.vencimentos', $dados)->render().'</body></html>',
        'previa' => ['fonte' => 'CRF FGTS', 'alvo' => 'Horizonte Comércio Ltda.', 'status' => 'Regular', 'valida_ate' => '03/11/2026',
            'data_prevista' => '04/11/2026', 'antecedencia' => -1, 'custo_label' => 'R$ 0,98 por consulta'],
    ]);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
