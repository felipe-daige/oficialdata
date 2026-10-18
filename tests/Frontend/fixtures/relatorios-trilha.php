<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
// Peças reais do Blade para o módulo da trilha: contornos IBGE e molde do cartão de espera.
$saida = [
    'mapa' => view('autenticado.relatorios._mapa-ufs')->render(),
    'molde' => Illuminate\Support\Facades\Blade::render('<x-progresso-card-molde />'),
];

// Modo tela: pedido real gravado só dentro de uma transação revertida, trilha montada pelo
// TrilhaRelatorio e pelo RedeOficialPresenter de verdade, layout renderizado com ele selecionado.
if (getenv('TRILHA_TELA') === '1') {
    Illuminate\Support\Facades\DB::beginTransaction();
    try {
        $user = App\Models\User::factory()->create(['is_admin' => true, 'name' => 'Teste trilha']);
        $app['auth']->setUser($user);
        Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
        $modelo = App\Models\RelatorioPedido::create([
            'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'tipo' => 'essencial',
            'ufs' => ['SP', 'MS'], 'finalidade' => 'Análise de risco.', 'status' => 'processando',
            'etapa' => 'principal', 'preco_cobrado' => 39, 'nome_informado' => 'Empresa de demonstração',
        ]);
        $lote = App\Models\ConsultaLote::create([
            'user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'origem' => App\Models\ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => ['cndt', 'certidao_tjsp_civel'],
        ]);
        $atributo = app(App\Services\Consultas\FonteRegistry::class)->get('cndt')->fornece()[0];
        App\Models\ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'status' => 'pendente',
            'resultado_dados' => ['_alvo_contexto' => ['uf' => 'SP'], $atributo => ['status' => 'Negativa'],
                '_fontes_meta' => ['cndt' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]]],
        ]);
        $modelo->update(['lotes' => ['principal' => [$lote->id]]]);
        if (getenv('TRILHA_ACHADOS') === '1') {
            $lote->update(['status' => 'concluido', 'fontes_selecionadas' => ['cadin_nacional', 'certidao_trf']]);
            $resultado = App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->firstOrFail();
            $resultado->update(['status' => 'sucesso', 'resultado_dados' => [
                '_alvo_contexto' => ['uf' => 'MS'],
                'cadin_nacional' => ['status' => 'Positiva', 'valor_total' => 'R$ 6.011,53', 'mensagem' => 'Uma inscrição em dívida ativa.',
                    'origem_base' => 'Base agregada privada; não é certidão.', 'registros' => [['inscricao' => '1322400449884', 'situacao' => 'Em cobrança']]],
                'certidao_trf' => ['status' => 'INDETERMINADO', 'mensagem' => 'TRF4 não emitiu a certidão.'],
                '_fontes_meta' => ['cadin_nacional' => ['status' => 'sucesso', 'em' => now()->toIso8601String()], 'certidao_trf' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]],
            ]]);
            $modelo->update(['status' => 'pronto', 'semaforo' => 'amarelo', 'arquivo_path' => 'arquivos/teste.pdf', 'concluido_em' => now()]);
        }
        $servico = app(App\Services\Relatorios\RelatorioPedidoService::class);
        $pedido = $servico->paraTela($modelo->fresh());
        $pedidoComTrilha = $pedido + ['trilha' => app(App\Services\Relatorios\TrilhaRelatorio::class)->calcular($modelo->fresh())];
        $outroModelo = (new App\Models\RelatorioPedido)->forceFill([
            'id' => $modelo->id + 1000, 'user_id' => $user->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF',
            'tipo' => 'essencial', 'ufs' => ['DF'], 'status' => 'processando', 'etapa' => 'identificacao',
            'nome_informado' => 'Pessoa de demonstração', 'preco_cobrado' => 39, 'created_at' => now(),
        ]);
        $outro = $servico->paraTela($outroModelo);
        $cobertura = array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['PF' => [], 'PJ' => []]);
        $dados = ['liberado' => true, 'completoLiberado' => true, 'bensLiberado' => true, 'inquilinoLiberado' => true, 'imovelLiberado' => true,
            'inquilinoPrecos' => config('relatorios.inquilino.precos'), 'descoberta' => [], 'historico' => [$pedido, $outro],
            'cobertura' => $cobertura, 'ufs' => array_keys($cobertura), 'precoBase' => 39, 'precoCompleto' => 69, 'precoUfExtra' => 9.9,
            'finalidadeMin' => 10, 'observacoesCobertura' => (array) config('relatorios.observacoes_tj', []), 'pedidoSelecionado' => $pedidoComTrilha];
        $saida += [
            'pedido' => $pedido, 'pedidoComTrilha' => $pedidoComTrilha, 'outro' => $outro,
            'relatorios' => view('autenticado.relatorios.index', $dados)->render(),
            'layout' => view('autenticado.layouts.app', array_merge(['initialView' => 'autenticado.relatorios.index'], $dados))->render(),
        ];
    } finally {
        Illuminate\Support\Facades\DB::rollBack();
    }
}
echo json_encode($saida);
