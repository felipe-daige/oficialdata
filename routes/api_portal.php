<?php

use App\Http\Controllers\Dashboard\ApiTokenController;
use App\Http\Controllers\Dashboard\PagamentoAsaasController;
use App\Http\Controllers\Dashboard\PortalApiController;
use App\Http\Controllers\Dashboard\RecargaController;
use App\Http\Middleware\EnforceAccountAccess;
use App\Http\Middleware\EnsureNaoBloqueado;
use App\Http\Middleware\ImpersonacaoReadOnly;
use App\Http\Middleware\PortalApiAutenticado;
use App\Http\Middleware\RequireCurrentTerms;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\ResolveAccountContext;
use App\Support\Marca;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Incluído antes das rotas sem domínio. O grupo web vem de routes/web.php.
if (! Marca::temHostApi()) {
    return;
}

Route::domain(Marca::dominio())->middleware([
    'auth', EnsureNaoBloqueado::class, RequirePasswordChange::class,
    ResolveAccountContext::class, RequireCurrentTerms::class, ImpersonacaoReadOnly::class,
])->group(function () {
    Route::get('/app/api/conectar', [PortalApiController::class, 'autorizar'])->middleware('throttle:30,1')->name('app.api.conectar');
    Route::get('/app/espacos', [PortalApiController::class, 'espacos'])->name('app.espacos');
    Route::post('/app/espacos', [PortalApiController::class, 'escolher'])->name('app.espacos.escolher');
});

Route::domain(Marca::dominioApi())->name('portal.api.')->group(function () {
    Route::get('/entrar', [PortalApiController::class, 'entrar'])->middleware('throttle:30,1')->name('entrar');
    // O estado de 256+ bits guardado na sessão do navegador substitui CSRF SOMENTE nesta passagem.
    Route::post('/conectar', [PortalApiController::class, 'conectar'])
        ->withoutMiddleware(ValidateCsrfToken::class)->middleware('throttle:30,1')->name('conectar');
    Route::middleware([PortalApiAutenticado::class, ResolveAccountContext::class, ImpersonacaoReadOnly::class])->group(function () {
        Route::get('/', [PortalApiController::class, 'index'])->name('inicio');
        Route::get('/espacos', [PortalApiController::class, 'espacos'])->name('espacos');
        Route::post('/espacos', [PortalApiController::class, 'escolher'])->name('espacos.escolher');
        Route::post('/sair', [PortalApiController::class, 'sair'])->name('sair');
        Route::get('/catalogo', [PortalApiController::class, 'catalogo'])->name('catalogo');
        Route::get('/catalogo/{slug}', [PortalApiController::class, 'doc'])->where('slug', '[a-z0-9-]+')->name('doc');
        Route::get('/documentacao', [PortalApiController::class, 'documentacao'])->name('documentacao');
        Route::get('/documentacao/guia', [PortalApiController::class, 'guia'])->name('documentacao.guia');
        Route::get('/documentacao/{slug}', [PortalApiController::class, 'documentacaoFonte'])->where('slug', '[a-z0-9-]+')->name('documentacao.fonte');
        Route::get('/tokens', [PortalApiController::class, 'tokens'])->name('tokens');
        Route::post('/tokens', [PortalApiController::class, 'salvarToken'])->name('tokens.store');
        Route::delete('/tokens/{token}', [PortalApiController::class, 'revogarToken'])->whereNumber('token')->name('tokens.destroy');
        Route::post('/tokens/{token}/revelar', [ApiTokenController::class, 'revelar'])->whereNumber('token')
            ->middleware('throttle:6,1,revelar-token')->name('tokens.revelar');
        Route::get('/chamadas', [PortalApiController::class, 'chamadas'])->name('chamadas');
        // Financeiro canônico: mesmos controllers, autorização do titular e sessão deste host.
        Route::middleware(EnforceAccountAccess::class)->group(function () {
            Route::get('/saldo', [PortalApiController::class, 'saldo'])->name('saldo');
            Route::get('/checkout/{pacote}', [PortalApiController::class, 'checkout'])->name('checkout');
            Route::post('/pagamento/asaas', [PagamentoAsaasController::class, 'criar'])
                ->middleware('throttle:20,1')->name('pagamento.asaas.criar');
            Route::get('/pagamento/asaas/{pagamento}/status', [PagamentoAsaasController::class, 'status'])
                ->whereNumber('pagamento')->middleware('throttle:30,1')->name('pagamento.asaas.status');
            Route::post('/pagamento/meios/remover', [\App\Http\Controllers\Dashboard\MeiosPagamentoController::class, 'remover'])
                ->middleware('throttle:10,1')->name('pagamento.meios.remover');
            Route::post('/pagamento/meios/{cartao}/selecionar', [\App\Http\Controllers\Dashboard\MeiosPagamentoController::class, 'selecionar'])
                ->whereNumber('cartao')->middleware('throttle:10,1')->name('pagamento.meios.selecionar');
            Route::post('/recarga-automatica/saldo', [RecargaController::class, 'criarPorSaldo'])->name('recarga.criar-saldo');
            Route::post('/recarga-automatica/cancelar', [RecargaController::class, 'cancelar'])->name('recarga.cancelar');
            Route::post('/recarga-automatica/cartao', [RecargaController::class, 'trocarCartao'])->name('recarga.cartao.trocar');
            Route::post('/recarga-automatica/valores', [RecargaController::class, 'editarValores'])->name('recarga.valores');
        });
        Route::get('/suporte', [PortalApiController::class, 'suporte'])->name('suporte');
        Route::prefix('suporte/atendimentos')->name('atendimentos.')->controller(\App\Http\Controllers\Dashboard\AtendimentoController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{atendimento}', 'show')->whereNumber('atendimento')->name('show');
            Route::post('/{atendimento}/respostas', 'responder')->whereNumber('atendimento')->middleware('throttle:20,1,suporte-responder')->name('responder');
            Route::post('/{atendimento}/resolver', 'resolver')->whereNumber('atendimento')->name('resolver');
            Route::get('/{atendimento}/anexos/{mensagem}', 'anexo')->whereNumber(['atendimento', 'mensagem'])->name('anexo');
        });
        Route::post('/suporte', [PortalApiController::class, 'enviarSuporte'])->middleware('throttle:5,10')->name('suporte.store');
        Route::get('/webhook', [PortalApiController::class, 'webhook'])->name('webhook');
        Route::post('/webhook', [ApiTokenController::class, 'webhook'])->name('webhook.store');
        Route::post('/webhook/segredo/revelar', [ApiTokenController::class, 'revelarSegredoWebhook'])->name('webhook.segredo.revelar');
    });
});
