<?php

use App\Http\Controllers\Api\AsaasValidacaoSaqueController;
use App\Http\Controllers\Api\DataReceiverController;
use App\Http\Controllers\Api\MercadoPagoWebhookController;
use App\Http\Controllers\Api\RpaJuntasSessaoController;
use App\Http\Controllers\Api\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

// ============================================
// Health Check (sem autenticação)
// ============================================
Route::get('/health', [DataReceiverController::class, 'health'])
    ->name('api.health');

// A extração EFD roda 100% no Laravel (ProcessarEfdImportacaoJob) — os webhooks de entrada
// do n8n (progresso/notas/divergência/finalizar) foram removidos.

// ============================================
// Mercado Pago — webhook de pagamentos
// ============================================

// Sem auth de sessão: valida assinatura HMAC x-signature internamente.
// Nunca movimenta saldo pelo corpo; consulta a API do MP e libera saldo idempotentemente.
Route::post('/mercado-pago/webhook', MercadoPagoWebhookController::class)
    ->name('api.mercadopago.webhook');

// Alias para o webhook de TESTE configurado no painel MP (URL com /teste/).
// Mesmo controller, mesma validação HMAC — atende test mode e produção.
Route::post('/teste/mercado-pago/webhook', MercadoPagoWebhookController::class)
    ->name('api.mercadopago.webhook.teste');

// ============================================
// WhatsApp (Evolution) — webhook de mensagens
// ============================================

// Sem auth de sessão: segredo opaco no path, `hash_equals` no controller.
Route::post('/whatsapp/webhook/{secret}', WhatsappWebhookController::class)
    ->name('api.whatsapp.webhook');

// ============================================
// RPA — relato do keep-alive das sessões das juntas
// ============================================

// Canal INTERNO: o rpa-1 chama pela rede do compose (http://app/api/...), com o RPA_TOKEN como
// Bearer (`hash_equals` no controller). Quem decide avisar o operador é o Laravel.
Route::post('/rpa/juntas/sessao', RpaJuntasSessaoController::class)
    ->middleware('throttle:60,1')
    ->name('api.rpa.juntas.sessao');

// ============================================
// Asaas — validação de saque (antes de qualquer dinheiro sair da conta PJ)
// ============================================

// Sem auth de sessão: token no header `asaas-access-token`, `hash_equals` no controller.
// Default é RECUSAR; só aprova o QR de guia que o PagadorGuiaPix autorizou.
Route::post('/asaas/validacao-saque', AsaasValidacaoSaqueController::class)
    ->middleware('throttle:120,1')
    ->name('api.asaas.validacao-saque');

// Asaas — recebimento (cobranças e assinaturas). Token no header `asaas-access-token`; a cobrança é
// relida na API antes de mexer em plano ou saldo.
Route::post('/asaas/webhook', \App\Http\Controllers\Api\AsaasWebhookController::class)
    ->middleware('throttle:240,1')
    ->name('api.asaas.webhook');
