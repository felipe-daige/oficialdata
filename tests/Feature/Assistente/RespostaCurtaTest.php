<?php

use App\Models\User;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\OrcamentoTurno;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

/**
 * O turno que responde "o que consulto para avaliar um sócio" abria o panorama MAIS quatro cartões
 * de detalhe de grupo: ~55 linhas de fonte na tela, com a mesma nota de rodapé cinco vezes. A
 * reclamação de 09/11/2026 foi exatamente essa, e o texto do modelo estava certo — o excesso era
 * dos cartões. O teto de UM detalhe por turno é o que segura isso, e o catálogo inteiro continua
 * alcançável pelo clique no panorama (`POST /app/assistente/catalogo`, sem turno de IA).
 */

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function curtaDono(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function curtaRequest(User $user): Request
{
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('curta-test');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

/**
 * Uma rodada em que o modelo pede DOIS grupos de uma vez (`parallel_tool_calls` é ligado) e uma
 * segunda rodada só com o texto final.
 */
function curtaFakeDoisGrupos(): void
{
    config(['services.openai.key' => 'fake-test-key', 'services.openai.base_url' => 'https://api.openai.com/v1']);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [
            ['type' => 'function_call', 'call_id' => 'g1', 'name' => 'catalogo_fontes',
                'arguments' => '{"tipo_pessoa":"PF","grupo":"judicial"}'],
            ['type' => 'function_call', 'call_id' => 'g2', 'name' => 'catalogo_fontes',
                'arguments' => '{"tipo_pessoa":"PF","grupo":"processual"}'],
        ]], 200)
        ->push(['status' => 'completed', 'output' => [
            ['content' => [['type' => 'output_text', 'text' => 'comece pela participação societária']]],
        ]], 200),
    ]);
}

/** O que o modelo recebeu como saída daquele `call_id` na última chamada enviada. */
function curtaSaidaDaChamada(string $callId): string
{
    $texto = '';
    Http::assertSent(function ($req) use ($callId, &$texto) {
        foreach ((array) ($req['input'] ?? []) as $item) {
            if (($item['type'] ?? '') === 'function_call_output' && ($item['call_id'] ?? '') === $callId) {
                $texto = (string) $item['output'];
            }
        }

        return true;
    });

    return $texto;
}

beforeEach(function () {
    config(['cache.default' => 'array']);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
});

it('turno pinta UM cartão de grupo, mesmo quando o modelo pede dois', function () {
    config(['assistente.catalogo_grupos_por_turno' => 1]);
    curtaFakeDoisGrupos();

    $resposta = app(ConversaAssistente::class)->responder(curtaRequest(curtaDono()), 'vasculhar a vida de um futuro sócio');

    $detalhes = array_values(array_filter($resposta['resultados'],
        fn ($r) => $r['ferramenta'] === 'catalogo_fontes' && isset($r['resultado']['grupo'])));

    expect($detalhes)->toHaveCount(1)
        ->and($detalhes[0]['resultado']['grupo'])->toBe('judicial')
        // O 2º `call_id` precisa de saída (a API exige), e ela diz o porquê — o modelo não fica
        // achando que a ferramenta falhou nem repete o pedido na rodada seguinte.
        ->and(curtaSaidaDaChamada('g2'))->toContain('Um grupo detalhado por turno')
        ->and(curtaSaidaDaChamada('g2'))->toContain('clicando');
});

/**
 * 🔴 A asserção acima só vale se for o TETO que a produz. Com o teto em 2, os mesmos dois pedidos
 * passam: prova que o corte vem da configuração, não de um acaso do fake ou da ordem das chamadas.
 */
it('com o teto em dois, os dois cartões passam', function () {
    config(['assistente.catalogo_grupos_por_turno' => 2]);
    curtaFakeDoisGrupos();

    $resposta = app(ConversaAssistente::class)->responder(curtaRequest(curtaDono()), 'vasculhar a vida de um futuro sócio');

    $detalhes = array_values(array_filter($resposta['resultados'],
        fn ($r) => $r['ferramenta'] === 'catalogo_fontes' && isset($r['resultado']['grupo'])));

    expect($detalhes)->toHaveCount(2);
});

it('grupo recusado pelo teto não gasta ferramenta do turno', function () {
    $orcamento = new OrcamentoTurno(3, 90, 6, 1);

    expect($orcamento->podeDetalharCatalogo())->toBeTrue()
        ->and($orcamento->podeDetalharCatalogo())->toBeFalse()
        // Recusar não é esgotar: o turno ainda pode buscar alvo e devolver o botão da tela.
        ->and($orcamento->ferramentasRestantes())->toBe(6)
        ->and($orcamento->esgotou())->toBeFalse();
});

it('panorama não é afetado pelo teto: ele é o que substitui os cartões', function () {
    config(['assistente.catalogo_grupos_por_turno' => 1]);
    config(['services.openai.key' => 'fake-test-key', 'services.openai.base_url' => 'https://api.openai.com/v1']);
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [
            ['type' => 'function_call', 'call_id' => 'p1', 'name' => 'catalogo_fontes', 'arguments' => '{"tipo_pessoa":"PF","grupo":""}'],
            ['type' => 'function_call', 'call_id' => 'p2', 'name' => 'catalogo_fontes', 'arguments' => '{"tipo_pessoa":"PJ","grupo":""}'],
        ]], 200)
        ->push(['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'pronto']]]]], 200),
    ]);

    $resposta = app(ConversaAssistente::class)->responder(curtaRequest(curtaDono()), 'o que existe para PF e PJ');

    expect($resposta['resultados'])->toHaveCount(2)
        ->and($resposta['resultados'][0]['resultado'])->toHaveKey('grupos')
        ->and($resposta['resultados'][1]['resultado'])->toHaveKey('grupos');
});

it('o prompt manda abrir um grupo por turno e apontar o clique do panorama', function () {
    $reflexo = new ReflectionClass(ConversaAssistente::class);
    $prompt = (string) $reflexo->getConstant('INSTRUCOES');

    expect($prompt)->toContain('UM detalhe de grupo por turno')
        ->and($prompt)->toContain('clicando no panorama');
});

it('clique no panorama abre o grupo sem turno de IA e sem gastar mensagem do dia', function () {
    $ator = curtaDono();
    RateLimiter::clear(PoliticaUso::chaveMensagens($ator->id));

    // `preventStrayRequests` do beforeEach é a prova de que nenhuma chamada ao provedor sai daqui.
    $resposta = $this->actingAs($ator)
        ->postJson('/app/assistente/catalogo', ['tipo_pessoa' => 'PF', 'grupo' => 'pessoa_fisica'])
        ->assertOk();

    expect($resposta->json('grupo'))->toBe('pessoa_fisica')
        ->and($resposta->json('fontes'))->toBeArray()->not->toBeEmpty()
        ->and($resposta->json('tipo'))->toBe('catalogo_fontes')
        // `orientacao` é ordem ao MODELO: a tela lia "Só ofereça fonte com estado disponivel"
        // como se fosse resposta ao usuário.
        ->and($resposta->json('orientacao'))->toBeNull()
        // Leitura de config não é mensagem: o teto diário continua intacto depois do clique.
        ->and(RateLimiter::attempts(PoliticaUso::chaveMensagens($ator->id)))->toBe(0);
});

it('clique no panorama exige tipo de pessoa e grupo', function () {
    $ator = curtaDono();

    $this->actingAs($ator)->postJson('/app/assistente/catalogo', ['tipo_pessoa' => 'PF'])
        ->assertStatus(422);
    $this->actingAs($ator)->postJson('/app/assistente/catalogo', ['tipo_pessoa' => 'XX', 'grupo' => 'pessoa_fisica'])
        ->assertStatus(422);
});

it('clique no panorama fora do piloto é 403', function () {
    config(['assistente.aberto_para_todos' => false]); // semântica do piloto (antes da abertura de 21/11/2026)
    $outro = User::factory()->create();

    $this->actingAs($outro)->postJson('/app/assistente/catalogo', ['tipo_pessoa' => 'PF', 'grupo' => 'pessoa_fisica'])
        ->assertStatus(403);
});
