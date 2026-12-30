<?php

use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! $app->environment('testing') || ! preg_match('/^oficialdata_test_wt_[a-z0-9_]+$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Exige o banco de teste da worktree.');
}

// Só desenha a tela para o Chromium. Os cliques que cobram são respondidos por estudio-planos.mjs.
Http::preventStrayRequests();
DB::beginTransaction();
(new SubscriptionPlanSeeder)->run();
$telas = [];
foreach (['gratuito' => false, 'assinante' => true] as $nome => $assina) {
    $user = User::factory()->create(['is_admin' => true, 'cpf' => $assina ? '52998224725' : null, 'cnpj' => null]);
    if ($assina) {
        $cartao = CartaoSalvo::create(['user_id' => $user->id, 'asaas_customer_id' => 'cus_teste', 'asaas_card_token' => 'tok_teste', 'bandeira' => 'visa', 'final' => '4821', 'origem' => CartaoSalvo::ORIGEM_DEPOSITO, 'status' => CartaoSalvo::STATUS_ATIVO, 'ativado_em' => now()]);
        AccountSubscription::create([
            'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'profissional')->value('id'), 'status' => 'ativa',
            'ciclo' => 'mensal', 'iniciada_em' => now(), 'renova_em' => now()->addDays(12), 'asaas_subscription_id' => 'sub_teste', 'cartao_salvo_id' => $cartao->id,
        ]);
    }
    $request = Request::create('/app/planos?estudio=1');
    $app->instance('request', $request);
    auth()->setUser($user);
    $resposta = $kernel->handle($request);
    if ($resposta->getStatusCode() !== 200) {
        throw new RuntimeException('Planos respondeu '.$resposta->getStatusCode());
    }
    $telas[$nome] = $resposta->getContent();
}
DB::rollBack();
echo "\n@@".base64_encode(json_encode($telas))."\n";
