<?php

$app = require __DIR__.'/bootstrap.php';
// Limpeza estritamente restrita às contas sintéticas identificadas no manifest desta execução.
$manifest = json_decode(file_get_contents(storage_path('admin-e2e-manifest.json')), true, 512, JSON_THROW_ON_ERROR);
DB::transaction(function () use ($manifest) {
    foreach ($manifest['cases'] as $case) {
        $user = App\Models\User::findOrFail($case['user']);
        if (! str_ends_with($user->email, '@admin-e2e.example')) {
            throw new RuntimeException('Fixture não identificada');
        }
        $user->forceFill(['trial_used' => false, 'trial_started_at' => null, 'trial_expires_at' => null, 'trial_source' => null, 'credits' => 0])->save();
        App\Models\TrialQualificacao::where('id', $case['trial'])->where('user_id', $user->id)->update(['status' => 'respondido', 'valor_atendimento' => null, 'concluido_por' => null, 'concluido_em' => null]);
        App\Models\AdminActionLog::where('target_user_id', $user->id)->where('acao', 'trial_aprovar')->delete();
        $pendingIds = [$case['retestar'], $case['liberar'], $case['estornar']];
        App\Models\ConsultaPendencia::where('user_id', $user->id)->whereIn('id', $pendingIds)->update(['status' => 'aguardando', 'encerrada_em' => null, 'motivo_encerramento' => null, 'proximo_reteste_em' => null]);
        DB::table('credit_transactions')->where('user_id', $user->id)->where('source_type', App\Models\ConsultaPendencia::class)->whereIn('source_id', $pendingIds)->delete();
        App\Models\CertidaoEmailQuarentena::whereIn('id', [$case['quarentena_casar'], $case['quarentena_descartar']])->update(['resolvido_em' => null, 'resolvido_pedido_id' => null]);
        App\Models\CertidaoPedido::whereIn('id', [$case['pedido_casar'], $case['pedido_assistido']])->update(['estado' => 'solicitada', 'status_certidao' => null, 'concluido_em' => null, 'correlacao' => '{}']);
    }
});
echo "Casos sintéticos reinicializados em banco E2E verificado.\n";
