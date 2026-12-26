<?php

use App\Models\AssistenteConversa;
use App\Models\AssistentePedido;
use App\Models\User;
use App\Services\Assistente\ClassificarTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\FerramentasAssistente;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/*
 * Conversa 46 (25/11/2026): conta nova pediu "contatos da BD", depois "emails da BD", depois
 * "BD juiz de fora, TI ou produção". A Clara perguntou duas vezes a mesma coisa, chamou o roteiro
 * `localizar_pessoa` (só PF) para uma empresa, recebeu erro seco e pediu "nome completo ou CNPJ"
 * sem dizer o que entregaria. O corpus ainda gravou o turno do erro como conversão.
 */
uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function contatoRequest(): Request
{
    $user = User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('contato-empresa-test');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function contatoChamar(string $ferramenta, array $args): array
{
    return app(FerramentasAssistente::class)->executar($ferramenta, $args, contatoRequest());
}

beforeEach(fn () => $this->seed(ConsultaPerguntaSeeder::class));

it('há roteiro de contato para empresa: o cadastro da Receita entrega, contato por setor é dito que não existe', function () {
    $r = contatoChamar('roteiro_consulta', ['pauta' => 'contato_empresa', 'tipo_pessoa' => 'PJ', 'uf' => '']);

    $contato = collect($r['perguntas'])->firstWhere('pergunta', 'contato_da_empresa');
    $setor = collect($r['sem_entrega'])->firstWhere('pergunta', 'contato_por_setor');

    expect($r)->not->toHaveKey('erro')
        ->and($contato)->not->toBeNull()
        ->and(collect($contato['fontes'])->pluck('chave'))->toContain('cadastro')
        ->and($setor)->not->toBeNull()
        ->and($setor['resposta'])->toContain('não existe em fonte oficial')
        ->and($setor['resposta'])->toContain('Receita');
});

it('pauta de PF pedida para empresa devolve o caminho de PJ, não só o erro', function () {
    $r = contatoChamar('roteiro_consulta', ['pauta' => 'localizar_pessoa', 'tipo_pessoa' => 'PJ', 'uf' => '']);

    // `erro` aparece no cartão quando o turno não traz roteiro nenhum (`semTropecos` no assistente.js): fala a
    // língua do cliente, sem chave técnica. A ordem ao modelo vai em `orientacao`, que a tela não pinta.
    expect($r['erro'])->toBe('O roteiro "Localizar pessoa" é só para pessoa física.')
        ->and($r['pautas_validas'])->toContain('contato_empresa')
        ->and($r['orientacao'])->toContain('contato_empresa')
        ->and($r['orientacao'])->toContain('chame roteiro_consulta de novo')
        ->and($r['orientacao'])->toContain('não fale do erro');
});

it('o schema do roteiro diz quais pautas valem só para PF e só para PJ', function () {
    $metodo = new ReflectionMethod(ConversaAssistente::class, 'ferramentas');
    $roteiro = collect($metodo->invoke(app(ConversaAssistente::class)))->firstWhere('name', 'roteiro_consulta');

    expect($roteiro['description'])->toContain('Só PF: localizar_pessoa')
        ->and($roteiro['description'])->toMatch('/Só PJ: [^.]*contato_empresa/');
});

it('alvo fora do acervo: pede o CNPJ dizendo o que ele destrava, porque empresa não se acha por nome', function () {
    $r = contatoChamar('buscar_alvo', ['busca' => 'BD Juiz de Fora']);

    expect($r['alvos'])->toBe([])
        ->and($r['orientacao'])->toContain('não existe busca de empresa por nome')
        ->and($r['orientacao'])->toContain('peça o CNPJ')
        ->and($r['orientacao'])->toContain('o que ele destrava')
        ->and($r['orientacao'])->toContain('nunca "razão social ou CNPJ"');
});

it('turno cuja ferramenta devolveu erro não conta como conversão', function () {
    $dados = ClassificarTurno::dados(['resultados' => [
        ['ferramenta' => 'roteiro_consulta', 'resultado' => ['tipo' => 'roteiro_consulta', 'erro' => 'Pauta só para PF.']],
    ]], 7644);

    expect($dados['converteu'])->toBeFalse()
        ->and($dados['lacunas'])->toContain('erro_ferramenta')
        ->and($dados['intencao'])->toBe('catalogo_fontes');
});

it('o prompt manda dizer o que não temos, não repetir pergunta e achar o alvo antes de pedir documento', function () {
    $prompt = (string) (new ReflectionClass(ConversaAssistente::class))->getConstant('INSTRUCOES');

    expect($prompt)->not->toContain('piloto privado')
        ->and($prompt)->toContain('FORA DO CATÁLOGO (contato de funcionário ou setor')
        ->and($prompt)->toContain('Não repita pergunta já respondida')
        ->and($prompt)->toContain('Esclarecer não começa por "Recomendo"')
        ->and($prompt)->toContain('Alvo dito só pelo nome: buscar_alvo antes de pedir documento');
});

it('o painel conta a conversa que parou sem resultado como lacuna', function () {
    $ator = User::factory()->create(['is_admin' => false]);
    $conversa = fn () => AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    [$parou, $resolveu, $emCurso] = [$conversa(), $conversa(), $conversa()];

    $pedido = fn ($conversa, bool $converteu, int $minutosAtras) => AssistentePedido::forceCreate([
        'conversa_id' => $conversa->id, 'user_id' => $ator->id, 'ator_id' => $ator->id,
        'texto_mascarado' => 'contatos da empresa', 'intencao' => 'conversa_livre', 'lacunas' => [],
        'converteu' => $converteu, 'desistiu' => false, 'created_at' => now()->subMinutes($minutosAtras),
    ]);
    // Parou: o último pedido não entregou e a pessoa não voltou em 30 min.
    $pedido($parou, true, 120);
    $pedido($parou, false, 90);
    // Resolveu: o último entregou, mesmo com um tropeço antes.
    $pedido($resolveu, false, 120);
    $pedido($resolveu, true, 90);
    // Em curso: ainda dentro da janela, a pessoa pode estar digitando.
    $pedido($emCurso, false, 5);

    $admin = User::factory()->create(['is_admin' => true]);
    $resposta = $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'clara-pedidos']))->assertOk();

    expect($resposta->viewData('claraPedidos')['lacunas'])->toContain(['lacuna' => 'parou_sem_resultado', 'total' => 1]);
});
