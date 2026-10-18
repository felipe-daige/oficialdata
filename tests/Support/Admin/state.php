<?php

$app = require __DIR__.'/bootstrap.php';
$result = [
    'trials' => App\Models\TrialQualificacao::with('user:id,credits,trial_started_at,trial_expires_at')->get()->map(fn ($q) => ['id' => $q->id, 'status' => $q->status, 'user' => $q->user_id, 'credits' => $q->user?->credits, 'start' => $q->user?->trial_started_at, 'end' => $q->user?->trial_expires_at])->all(),
    'pendencias' => App\Models\ConsultaPendencia::get(['id', 'user_id', 'fonte', 'status', 'valor_retido', 'proximo_reteste_em'])->toArray(),
    'tarefas' => App\Models\AdminPendencia::get(['id', 'titulo', 'status', 'resolvido_por'])->toArray(),
    'logs' => App\Models\AdminActionLog::get(['id', 'target_user_id', 'acao'])->toArray(),
    'refunds' => Illuminate\Support\Facades\DB::table('credit_transactions')->where('type', 'consulta_refund')->select('user_id', 'amount', 'source_id')->get()->all(),
    'messages' => App\Models\WhatsappMensagem::where('from_me', true)->get(['id', 'corpo', 'enviada_por'])->toArray(),
];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
