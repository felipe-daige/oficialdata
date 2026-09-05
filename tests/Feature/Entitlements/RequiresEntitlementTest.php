<?php

use App\Http\Middleware\RequiresEntitlement;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);

    // Rota-sonda só pra exercitar o middleware isoladamente — o gate NÃO é
    // cabeado a uma feature ao vivo nesta fundação (isso é Fase 5, quando
    // assinaturas forem atribuíveis via billing).
    // `agenda_ics`: capability booleana que ainda separa Free de tier pago (o clearance em lote
    // passou a ser de todos em 2026-08-17 e não serve mais como sonda de gate).
    Route::middleware(RequiresEntitlement::class.':agenda_ics')
        ->get('/_test/entitlement-probe', fn () => response()->json(['ok' => true]));
});

it('bloqueia com 403 quando o plano não tem a capability (Free)', function () {
    $user = User::factory()->create();

    actingAs($user)->getJson('/_test/entitlement-probe')->assertStatus(403);
});

it('libera quando o plano tem a capability (Profissional)', function () {
    $user = User::factory()->create();
    $plano = SubscriptionPlan::where('codigo', 'profissional')->first();
    AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $plano->id,
        'status' => 'ativa', 'ciclo' => 'mensal',
    ]);

    actingAs($user)->getJson('/_test/entitlement-probe')->assertOk();
});
