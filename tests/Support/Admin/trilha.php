<?php

// Também pode complementar uma fixture já preparada, sem reiniciar suas jornadas de escrita.
$app = require __DIR__.'/bootstrap.php';
$owner = App\Models\User::where('email', 'titular@admin-e2e.example')->firstOrFail();
$cliente = App\Models\Cliente::firstOrCreate(['user_id' => $owner->id, 'documento' => '00000000000191'], ['razao_social' => 'Empresa sintética E2E']);
$lote = App\Models\ConsultaLote::firstOrCreate(['user_id' => $owner->id, 'tab_id' => 'admin-e2e-trilha'], ['cliente_id' => $cliente->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['cnd_federal'], 'origem' => 'consultas', 'processado_em' => now()]);
App\Models\ConsultaResultado::updateOrCreate(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id], ['alvo_tipo' => 'cliente', 'alvo_documento' => '00000000000191', 'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => ['consultas_realizadas' => ['cnd_federal'], 'cnd_federal' => ['status' => 'Negativa'], '_fontes_meta' => ['cnd_federal' => ['codigo' => 200]]]]);
$path = storage_path('admin-e2e-manifest.json');
$manifest = json_decode(file_get_contents($path), true);
$manifest['lote'] = $lote->id;
file_put_contents($path, json_encode($manifest));
echo "Trilha sintética preparada.\n";
