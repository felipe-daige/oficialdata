<?php

use App\Jobs\ProcessarTurnoAssistenteJob;
use App\Models\AdminActionLog;
use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use App\Support\Assistente\CustoModelo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function convAdminResposta(string $texto, int $entrada, int $saida, array $antes = []): array
{
    return ['status' => 'completed', 'usage' => ['input_tokens' => $entrada, 'output_tokens' => $saida],
        'output' => [...$antes, ['content' => [['type' => 'output_text', 'text' => $texto]]]]];
}

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1,
        'assistente.modelo' => 'gpt-6-luna',
        'cartorio.leitura_matricula.precos_usd' => ['gpt-6-luna' => [0.10, 0.50]],
        'cartorio.leitura_matricula.cambio_usd_brl' => 5.0]);
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['is_admin' => true]);
    RateLimiter::clear(PoliticaUso::chaveMensagens($this->admin->id));
});

it('calcula o custo em reais pela tabela do modelo e devolve null para modelo sem preço', function () {
    // 1M entrada × 0,10 + 1M saída × 0,50 = US$ 0,60 → R$ 3,00 com câmbio 5.
    expect(CustoModelo::reais('gpt-6-luna', 1_000_000, 1_000_000))->toBe(3.0)
        ->and(CustoModelo::reais('modelo-desconhecido', 10, 10))->toBeNull();
});

it('grava tokens, custo e duracao do turno na mensagem da resposta e no ledger de provedor', function () {
    Http::fake(['*/responses' => Http::sequence()
        ->push(convAdminResposta('', 2000, 100, [['type' => 'function_call', 'call_id' => 'c1', 'name' => 'contexto_conta', 'arguments' => '{}']]))
        ->push(convAdminResposta('pronto', 3000, 200))]);
    $conversa = app(HistoricoConversa::class)->abrir($this->admin);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, $this->admin->id, 't-custo', 'oi');

    $resposta = AssistenteMensagem::where('conversa_id', $conversa->id)->where('papel', 'assistente')->sole();
    $esperado = CustoModelo::reais('gpt-6-luna', 5000, 300);
    expect($resposta->tokens_entrada)->toBe(5000)->and($resposta->tokens_saida)->toBe(300)
        ->and($resposta->rodadas)->toBe(2)->and($resposta->modelo)->toBe('gpt-6-luna')
        ->and((float) $resposta->custo_reais)->toBe($esperado)
        ->and($resposta->duracao_ms)->toBeGreaterThanOrEqual(0);
    $ledger = ProvedorCusto::where('provedor', 'openai')->where('fonte_chave', 'assistente')->latest('id')->first();
    // O ledger guarda 4 casas (numeric 10,4); a mensagem guarda 6.
    expect($ledger)->not->toBeNull()->and((float) $ledger->custo_reais)->toBe(round($esperado, 4))
        ->and($ledger->origem)->toBe('assistente');
});

it('grava o custo mesmo quando o turno falha depois de gastar tokens', function () {
    Http::fake(['*/responses' => Http::response(['status' => 'incomplete', 'usage' => ['input_tokens' => 4000, 'output_tokens' => 50], 'output' => []])]);
    $conversa = app(HistoricoConversa::class)->abrir($this->admin);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, $this->admin->id, 't-falha', 'oi');

    $resposta = AssistenteMensagem::where('conversa_id', $conversa->id)->where('papel', 'assistente')->sole();
    expect($resposta->incompleta)->toBeTrue()->and($resposta->tokens_entrada)->toBe(4000)
        ->and((float) $resposta->custo_reais)->toBe(CustoModelo::reais('gpt-6-luna', 4000, 50));
});

it('barra quem nao e admin nas duas telas', function () {
    $cliente = User::factory()->create(['is_admin' => false]);
    $conversa = app(HistoricoConversa::class)->abrir($this->admin);

    $this->actingAs($cliente)->get('/app/admin/assistente/conversas')->assertForbidden();
    $this->actingAs($cliente)->get('/app/admin/assistente/conversas/'.$conversa->id)->assertForbidden();
});

it('lista conversas de qualquer conta com turnos, custo e quem falou', function () {
    $cliente = User::factory()->create(['name' => 'Cliente Piloto Zeta']);
    $conversa = AssistenteConversa::create(['user_id' => $cliente->id, 'ator_id' => $cliente->id, 'titulo' => 'Conversa do cliente']);
    $conversa->mensagens()->create(['papel' => 'usuario', 'texto' => 'quanto custa?']);
    $conversa->mensagens()->create(['papel' => 'assistente', 'texto' => 'R$ 1', 'tokens_entrada' => 100, 'tokens_saida' => 10, 'custo_reais' => 0.0123]);

    $r = $this->actingAs($this->admin)->get(route('app.admin.sistema', ['gaveta' => 'clara', 'dias' => 7]));

    $r->assertOk()->assertSee('Cliente Piloto Zeta')->assertSee('Conversa do cliente')->assertSee('0,0123');
});

it('abre a transcricao com pergunta, resposta e ferramentas, e registra a leitura na trilha', function () {
    $cliente = User::factory()->create();
    $conversa = AssistenteConversa::create(['user_id' => $cliente->id, 'ator_id' => $cliente->id, 'titulo' => 'Teste',
        'arquivada_em' => now()]);
    $conversa->mensagens()->create(['papel' => 'usuario', 'texto' => 'meus processos mexeram?']);
    $conversa->mensagens()->create(['papel' => 'assistente', 'texto' => 'Três processos se movimentaram.',
        'payload' => [['ferramenta' => 'processos_movimentados', 'status' => 'ok', 'resultado' => ['total' => 3]]],
        'tokens_entrada' => 900, 'tokens_saida' => 80, 'custo_reais' => 0.004, 'incompleta' => true]);

    $r = $this->actingAs($this->admin)->get(route('app.admin.sistema', ['conversa' => $conversa->id]));

    $r->assertOk()->assertSee('meus processos mexeram?')->assertSee('Três processos se movimentaram.')
        ->assertSee('processos_movimentados')->assertSee('Arquivada pela pessoa')->assertSee('Incompleta');
    expect(AdminActionLog::where('admin_user_id', $this->admin->id)->where('acao', 'ver_conversa_assistente')
        ->where('target_user_id', $cliente->id)->exists())->toBeTrue();
});

it('mostra o atalho do painel de uso na barra da Clara so para admin', function () {
    $this->actingAs($this->admin)->get('/app/assistente')->assertOk()
        ->assertSee('data-uso-admin', false)->assertSee(route('app.admin.sistema', ['gaveta' => 'clara']), false);

    // Cliente ainda não abre a Clara (piloto); renderiza a view direto para provar que, quando abrir,
    // o atalho não vaza para quem não é admin.
    $cliente = User::factory()->create(['is_admin' => false]);
    app()->forgetInstance(\App\Support\AccountContext::class); // o request anterior deixou o admin como ator
    $this->actingAs($cliente);
    $html = view('autenticado.assistente.index', ['mensagens' => [], 'conversaId' => null, 'conversaTitulo' => null])->render();
    expect($html)->toContain('data-assistente')->not->toContain('data-uso-admin');
});

it('avisa no chat quem processa o texto e que a equipe pode ler, com link para a politica', function () {
    $this->actingAs($this->admin)->get('/app/assistente')->assertOk()
        ->assertSee('data-aviso-ia', false)->assertSee('enviadas à OpenAI')->assertSee('cada leitura fica registrada')
        ->assertSee('/privacidade#assistente-ia', false);
});

it('so mostra o item 9 da Clara na politica quando a versao 1.2 for publicada', function () {
    config(['legal.privacy_version' => '1.1']);
    $this->get('/privacidade')->assertOk()->assertDontSee('Assistente de IA (Clara)')->assertDontSee('provedores de inteligência artificial');

    config(['legal.privacy_version' => '1.2']);
    $this->get('/privacidade')->assertOk()->assertSee('9. Assistente de IA (Clara)')->assertSee('id="assistente-ia"', false)
        ->assertSee('analytics, provedores de inteligência artificial ou parceiros');
});
