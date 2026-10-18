<?php

use App\Models\User;
use App\Services\Accounts\AccountService;

Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => Database\Seeders\SubscriptionPlanSeeder::class]);
$passwordFile = storage_path('admin-e2e-password');
if (! is_file($passwordFile)) {
    file_put_contents($passwordFile, bin2hex(random_bytes(24)));
    chmod($passwordFile, 0600);
}
$password = file_get_contents($passwordFile);
file_put_contents(storage_path('admin-e2e-credentials.json'), json_encode(['email' => 'admin@admin-e2e.example', 'password' => $password]));
chmod(storage_path('admin-e2e-credentials.json'), 0600);
foreach (['admin', 'comum', 'marketing', 'revogado', 'titular', 'membro', 'semuso'] as $role) {
    $user = User::firstOrCreate(['email' => $role.'@admin-e2e.example'], [
        'name' => ucfirst($role), 'sobrenome' => 'Sintético', 'telefone' => '(11) 99999-9999',
        'password' => $password, 'is_admin' => $role === 'admin',
        'perfil' => in_array($role, ['marketing', 'revogado']) ? 'marketing' : 'cliente',
        'email_verified_at' => now(), 'terms_version' => config('legal.terms_version'),
        'privacy_version' => config('legal.privacy_version'),
    ]);
    $user->forceFill(['password' => $password])->save();
    app(AccountService::class)->ensureForOwner($user);
}
$owner = User::where('email', 'titular@admin-e2e.example')->firstOrFail();
$member = User::where('email', 'membro@admin-e2e.example')->firstOrFail();
$account = $owner->ownedAccount()->firstOrFail();
$owner->forceFill(['credits' => 420, 'empresa' => 'Aurora Consultoria e Participações Sintéticas de Nome Muito Extenso'])->save();
$account->update(['nome' => $owner->empresa]);
App\Models\AccountMember::where('user_id', $member->id)->update(['account_id' => $account->id, 'papel' => 'operador']);
App\Models\WhatsappAgente::updateOrCreate(['user_id' => User::where('email', 'revogado@admin-e2e.example')->value('id')], ['ativo' => false]);
App\Models\TrialQualificacao::firstOrCreate(['user_id' => $owner->id], ['account_id' => $account->id, 'status' => 'respondido', 'respostas' => ['decisor' => 'eu', 'prazo_decisao' => 'este_mes', 'resolver_agora' => 'Acompanhar documentos sintéticos.'], 'valor_formulario' => 0]);
App\Models\AdminPendencia::firstOrCreate(['titulo' => 'Revisar contrato sintético'], ['status' => 'aberta', 'nota' => 'Aceite sintético', 'lembrar_em' => now()->subDay(), 'criado_por' => 1]);
App\Models\ConsultaPendencia::firstOrCreate(['user_id' => $owner->id, 'fonte' => 'cnd_federal'], ['status' => 'aguardando', 'valor_retido' => 6, 'alvo_documento' => '00000000000191', 'ultima_mensagem' => 'Origem sintética indisponível']);
Illuminate\Support\Facades\Storage::disk('local')->put('admin-e2e/anexo.pdf', "%PDF-1.4\n% Documento sintético E2E\n%%EOF");
App\Models\CertidaoEmailQuarentena::firstOrCreate(['message_id' => 'admin-e2e-documento'], ['remetente' => 'sistema@cjf.jus.br', 'assunto' => 'Certidão sintética', 'resumo' => 'Documento sintético', 'anexo_path' => 'admin-e2e/anexo.pdf', 'motivo' => 'sem_match', 'recebido_em' => now()]);
App\Models\ProvedorPedidoRepresado::firstOrCreate(['user_id' => $owner->id, 'descricao' => 'Pedido sintético aguardando crédito'], ['provedor' => 'ri_digital', 'operacao' => 'registradores_certidao', 'referencia_tipo' => 'fixture', 'referencia_id' => 1, 'payload' => [], 'status' => 'aguardando_credito', 'custo_estimado' => 10]);
App\Models\MovimentacaoRotulo::firstOrCreate(['rotulo' => 'Ato sintético E2E'], ['tier' => 'relevante', 'origem' => 'desconhecido', 'primeiro_visto_em' => now()]);
App\Models\ConsultaPublicaRemocao::firstOrCreate(['solicitante_email' => 'lgpd@admin-e2e.example'], ['cnpj' => '00000000000191', 'nome_socio' => 'Pessoa sintética', 'nome_canonico' => 'PESSOA SINTETICA', 'solicitante_nome' => 'Pessoa sintética', 'relacao' => 'titular', 'status' => 'pendente']);
App\Models\CartorioDocumentoPedido::firstOrCreate(['user_id' => $owner->id, 'matricula' => '1234'], ['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Cidade sintética', 'municipio_slug' => 'cidade-sintetica', 'cartorio' => 1, 'origem' => 'protocolo', 'numero_pedido' => 'SINTETICO-1', 'observado_em' => now()]);
$cliente = App\Models\Cliente::firstOrCreate(['user_id' => $owner->id, 'documento' => '00000000000191'], ['razao_social' => 'Empresa sintética', 'tipo_pessoa' => 'PJ']);
App\Models\CertidaoPedido::firstOrCreate(['user_id' => $owner->id, 'tipo' => 'certidao_florestal_mg'], ['cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '00000000000191', 'entrega' => 'email', 'estado' => 'solicitada', 'solicitado_em' => now(), 'correlacao' => []]);
$conversa = App\Models\WhatsappConversa::firstOrCreate(['remote_jid' => '5511999991234@s.whatsapp.net'], ['instance' => 'admin-e2e', 'telefone_e164' => '11999991234', 'nome_perfil' => 'Contato sintético', 'status' => 'aberta', 'nao_lidas' => 1, 'ultima_mensagem_preview' => 'Preciso conferir meu documento sintético.', 'ultima_mensagem_em' => now()]);
App\Models\WhatsappMensagem::firstOrCreate(['remote_message_id' => 'admin-e2e-msg1'], ['whatsapp_conversa_id' => $conversa->id, 'direcao' => 'entrada', 'tipo' => 'text', 'corpo' => 'Preciso conferir meu documento sintético.', 'status_entrega' => 'recebida']);
$manifest = ['titular' => $owner->id, 'conta' => $account->id, 'membro' => $member->id, 'conversa' => $conversa->id, 'cases' => []];
$outra = App\Models\WhatsappConversa::firstOrCreate(['remote_jid' => '5511999994321@s.whatsapp.net'], ['instance' => 'admin-e2e', 'telefone_e164' => '11999994321', 'nome_perfil' => 'Outro contato sintético', 'status' => 'aberta', 'nao_lidas' => 0, 'ultima_mensagem_em' => now()]);
$manifest['outra_conversa'] = $outra->id;
foreach (['1440-light', '390-light', '1440-dark', '390-dark'] as $case) {
    $target = User::firstOrCreate(['email' => 'trial-'.$case.'@admin-e2e.example'], ['name' => 'Trial '.$case, 'sobrenome' => 'Sintético', 'telefone' => '11999991234', 'password' => $password, 'email_verified_at' => now(), 'terms_version' => config('legal.terms_version'), 'privacy_version' => config('legal.privacy_version')]);
    $accountCase = app(AccountService::class)->ensureForOwner($target)->account;
    $trial = App\Models\TrialQualificacao::firstOrCreate(['user_id' => $target->id], ['account_id' => $accountCase->id, 'status' => 'respondido', 'respostas' => ['decisor' => 'eu', 'prazo_decisao' => 'este_mes'], 'valor_formulario' => 0]);
    $manifest['cases'][$case] = ['user' => $target->id, 'trial' => $trial->id];
    $clienteCase = App\Models\Cliente::firstOrCreate(['user_id' => $target->id, 'documento' => '00000000000191'], ['razao_social' => 'Empresa E2E '.$case, 'tipo_pessoa' => 'PJ']);
    foreach (['casar' => 'certidao_trf', 'assistido' => 'certidao_florestal_mg'] as $tipoCase => $fonteCase) {
        $pedidoCase = App\Models\CertidaoPedido::firstOrCreate(['user_id' => $target->id, 'tipo' => $fonteCase], ['cliente_id' => $clienteCase->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '00000000000191', 'entrega' => 'email', 'estado' => 'solicitada', 'solicitado_em' => now(), 'correlacao' => []]);
        $manifest['cases'][$case]['pedido_'.$tipoCase] = $pedidoCase->id;
    }
    foreach (['casar', 'descartar'] as $tipoCase) {
        $quarentenaCase = App\Models\CertidaoEmailQuarentena::firstOrCreate(['message_id' => 'admin-e2e-'.$case.'-'.$tipoCase], ['remetente' => 'sistema@cjf.jus.br', 'assunto' => 'Certidão E2E '.$case.' '.$tipoCase, 'resumo' => 'Documento sintético', 'anexo_path' => 'admin-e2e/anexo.pdf', 'motivo' => 'sem_match', 'recebido_em' => now()]);
        $manifest['cases'][$case]['quarentena_'.$tipoCase] = $quarentenaCase->id;
    }
    foreach (['retestar', 'liberar', 'estornar'] as $action) {
        $pending = App\Models\ConsultaPendencia::firstOrCreate(['user_id' => $target->id, 'fonte' => 'e2e_'.$action], ['status' => 'aguardando', 'valor_retido' => 6]);
        $manifest['cases'][$case][$action] = $pending->id;
    }
}
file_put_contents(storage_path('admin-e2e-manifest.json'), json_encode($manifest));
echo "Fixtures sintéticas prontas.\n";
(new Database\Seeders\PlanoPersonalizadoSeeder)->run();
$acordoUser = User::firstOrCreate(['email' => 'acordo@admin-e2e.example'], ['name' => 'Acordo Sintético', 'sobrenome' => 'E2E', 'telefone' => '11999991234', 'password' => $password, 'email_verified_at' => now(), 'terms_version' => config('legal.terms_version'), 'privacy_version' => config('legal.privacy_version')]);
app(AccountService::class)->ensureForOwner($acordoUser);
App\Models\AccountSubscription::firstOrCreate(['user_id' => $acordoUser->id], ['subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'personalizado')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(), 'acordo_personalizado' => ['rotulo' => 'Condição sintética', 'mensalidade_centavos' => 30000, 'cobranca' => 'administrativa', 'termina_em' => now()->addMonth()->toIso8601String()]]);
$kit = App\Models\ConsultaKit::firstOrCreate(['slug' => 'admin-e2e-kit'], ['nome' => 'Kit sintético', 'fontes' => ['cnd_federal'], 'desconto_percentual' => 0, 'ativo' => true, 'publico' => 'todos', 'sistema' => false]);
$manifest['acordo'] = $acordoUser->id;
$manifest['kit'] = $kit->id;
$manifest['plano'] = App\Models\SubscriptionPlan::where('codigo', 'essencial')->value('id');
file_put_contents(storage_path('admin-e2e-manifest.json'), json_encode($manifest));
