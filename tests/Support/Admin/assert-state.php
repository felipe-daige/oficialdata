<?php

$app = require __DIR__.'/bootstrap.php';
$manifest = json_decode(file_get_contents(storage_path('admin-e2e-manifest.json')), true, flags: JSON_THROW_ON_ERROR);
$checks = [];
$check = function (bool $ok, string $name) use (&$checks): void {
    $checks[] = ['name' => $name, 'passed' => $ok];
    if (! $ok) {
        throw new RuntimeException('Estado persistido divergente: '.$name);
    }
};
foreach ($manifest['cases'] as $case => $ids) {
    $user = App\Models\User::findOrFail($ids['user']);
    $trial = App\Models\TrialQualificacao::findOrFail($ids['trial']);
    $check($trial->status === 'concluido', $case.': trial aprovado');
    $check($user->trial_started_at->diffInSeconds($user->trial_expires_at) === 604800.0, $case.': sete dias');
    $check(App\Models\AdminActionLog::where('target_user_id', $user->id)->where('acao', 'trial_aprovar')->count() === 1, $case.': aprovação única');
    $refunds = DB::table('credit_transactions')->where('user_id', $user->id)->where('type', 'consulta_refund')->get();
    $check($refunds->count() === 1 && (float) $refunds->sum('amount') === 6.0 && (float) $user->credits === 6.0, $case.': saldo vem apenas do estorno único');
    $check(! DB::table('credit_transactions')->where('user_id', $user->id)->where('amount', '>', 0)->where('type', '!=', 'consulta_refund')->exists(), $case.': nenhum bônus de trial');
    $check(App\Models\ConsultaPendencia::findOrFail($ids['retestar'])->proximo_reteste_em !== null, $case.': reteste agendado');
    $check(App\Models\ConsultaPendencia::findOrFail($ids['liberar'])->status === 'cancelada', $case.': liberação persistida');
    $check(App\Models\ConsultaPendencia::findOrFail($ids['estornar'])->status === 'estornada', $case.': estorno persistido');
    $q = App\Models\CertidaoEmailQuarentena::findOrFail($ids['quarentena_casar']);
    $check($q->resolvido_em !== null && (int) $q->resolvido_pedido_id === $ids['pedido_casar'], $case.': documento casado ao pedido escolhido');
    $q = App\Models\CertidaoEmailQuarentena::findOrFail($ids['quarentena_descartar']);
    $check($q->resolvido_em !== null && $q->resolvido_pedido_id === null, $case.': descarte sem vínculo inventado');
    $check(App\Models\CertidaoPedido::findOrFail($ids['pedido_assistido'])->estado === App\Models\CertidaoPedido::BAIXADA, $case.': entrega assistida arquivada');
}
echo json_encode(['total' => count($checks), 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
