<?php

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\CpfParcial;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\PoliticaUso;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    // Skynet e robôs prontos como em produção: o phpunit trava os dois desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
});

/*
 * Conversa 29 (23/11/2026): "quero encontrar o cpf de uma pessoa, só tenho uma parte" e, em seguida,
 * "NOEMIA DE ARAÚJO SILVA, inscrita no CPF sob o nº ***.964.921-**". A Clara abriu o roteiro com sete
 * fontes marcadas (~R$ 83), perguntou "nome, telefone ou e-mail?" e, com o nome e os seis dígitos na
 * mão, perguntou o ESTADO. O usuário desistiu. A Investigação já resolvia o caso: filtra os homônimos
 * pelos dígitos que a Receita publica e confirma sozinha quando sobra um.
 */

uses(DatabaseTransactions::class);

const CPFP_PEDIDO = 'NOEMIA DE ARAÚJO SILVA, inscrita no CPF sob o nº ***.964.921-**';

function cpfpAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function cpfpContexto(string $mensagem, ?User $ator = null): ContextoTurno
{
    $ator ??= cpfpAtor();
    $conversa = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);

    return new ContextoTurno($ator, $ator, $conversa, null, $mensagem);
}

function cpfpSaida(string $nome, array $args): array
{
    return ['status' => 'completed', 'output' => [['type' => 'function_call', 'call_id' => 'c1',
        'name' => $nome, 'arguments' => json_encode($args)]]];
}

function cpfpFim(): array
{
    return ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]];
}

function cpfpPreparar(): void
{
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
}

function cpfpAbrir(array $args, string $mensagem = CPFP_PEDIDO): array
{
    return app(FerramentasAssistente::class)->executar('abrir_tela',
        ['tela' => 'investigacao', 'documento' => '', 'nome' => '', ...$args], cpfpContexto($mensagem));
}

/** Chaves das fontes que o cartão do roteiro traz MARCADAS. */
function cpfpMarcadas(string $mensagem): array
{
    $r = app(FerramentasAssistente::class)->executar('roteiro_consulta',
        ['pauta' => 'localizar_pessoa', 'tipo_pessoa' => 'PF', 'uf' => ''], cpfpContexto($mensagem));

    return collect($r['perguntas'])->flatMap(fn ($q) => $q['fontes'])
        ->filter(fn ($f) => ! empty($f['marcada']))->pluck('chave')->values()->all();
}

it('acha a máscara da Receita no texto, em qualquer pontuação, e só com seis dígitos', function (string $texto, array $esperado) {
    expect(CpfParcial::mascaras($texto))->toBe($esperado);
})->with([
    'publicação' => [CPFP_PEDIDO, ['***964921**']],
    'sem pontuação' => ['cpf ***964921** dela', ['***964921**']],
    'duas pessoas' => ['***.964.921-** e ***.123.456-**', ['***964921**', '***123456**']],
    'repetida' => ['***.964.921-** ou ***964921**', ['***964921**']],
    'CPF inteiro' => ['529.982.247-25', []],
    'cinco dígitos' => ['***.96.921-**', []],
    'sem máscara' => ['só tenho uma parte do cpf', []],
]);

it('formata a máscara como a Receita publica', function () {
    expect(CpfParcial::formatada('***964921**'))->toBe('***.964.921-**');
});

it('com CPF parcial no pedido, o modelo é mandado à busca do CPF no chat e não ao estado', function () {
    cpfpPreparar();
    Http::fake(['*/responses' => Http::sequence()->push(cpfpFim())]);

    app(ConversaAssistente::class)->responder(cpfpContexto(CPFP_PEDIDO), CPFP_PEDIDO);

    Http::assertSent(function ($req) {
        $instrucoes = (string) ($req->data()['instructions'] ?? '');

        return str_contains($instrucoes, '***964921**') && str_contains($instrucoes, 'Chame descobrir_cpf')
            && str_contains($instrucoes, 'mascara') && str_contains($instrucoes, 'Não pergunte o estado');
    });
});

it('sem máscara no pedido, as instruções não ganham a orientação de CPF parcial', function () {
    cpfpPreparar();
    Http::fake(['*/responses' => Http::sequence()->push(cpfpFim())]);

    app(ConversaAssistente::class)->responder(cpfpContexto('quais processos eu tenho?'), 'quais processos eu tenho?');

    Http::assertSent(fn ($req) => ! str_contains((string) ($req->data()['instructions'] ?? ''), 'CPF PARCIAL')
        && ! str_contains((string) ($req->data()['instructions'] ?? ''), 'PARTE do CPF'));
});

it('quem diz ter só parte do CPF ouve o pedido certo: o nome completo e os dígitos que aparecem', function () {
    cpfpPreparar();
    Http::fake(['*/responses' => Http::sequence()->push(cpfpFim())]);
    $pedido = 'quero encontrar o cpf de uma pessoa, só tenho uma parte';

    app(ConversaAssistente::class)->responder(cpfpContexto($pedido), $pedido);

    Http::assertSent(function ($req) {
        $instrucoes = (string) ($req->data()['instructions'] ?? '');

        return str_contains($instrucoes, 'PARTE do CPF') && str_contains($instrucoes, 'nome civil completo')
            && str_contains($instrucoes, 'dígitos que aparecem');
    });
});

it('com CPF parcial no pedido, roteiro e catálogo são recusados antes de gastar ferramenta', function (string $ferramenta, array $args) {
    cpfpPreparar();
    $this->seed(ConsultaPerguntaSeeder::class);
    Http::fake(['*/responses' => Http::sequence()->push(cpfpSaida($ferramenta, $args))->push(cpfpFim())]);

    $r = app(ConversaAssistente::class)->responder(cpfpContexto(CPFP_PEDIDO), CPFP_PEDIDO);

    expect($r['resultados'])->toBe([]);
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'CPF parcial')
        && str_contains((string) $req->body(), 'Chame descobrir_cpf'));
})->with([
    'roteiro' => ['roteiro_consulta', ['pauta' => 'localizar_pessoa', 'tipo_pessoa' => 'PF', 'uf' => '']],
    'catálogo' => ['catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => '', 'uf' => '', 'destaque' => []]],
]);

it('abrir a Investigação leva máscara e nome ditos pela pessoa, sem dado pessoal na URL', function () {
    $r = cpfpAbrir(['documento' => '***.964.921-**', 'nome' => 'Noemia de Araujo Silva']);

    expect($r['url'])->toStartWith('/app/investigacao?preparo=')
        ->and($r['url'])->not->toContain('964')
        ->and(mb_strtoupper($r['url']))->not->toContain('NOEMIA')
        ->and($r['orientacao'])->toContain('homônimos');

    $token = substr($r['url'], strlen('/app/investigacao?preparo='));
    expect(Cache::get(CpfParcial::chavePreparo($token)))
        ->toBe(['dono_id' => cpfpAtor()->id, 'documento' => '***.964.921-**', 'nome' => 'Noemia de Araujo Silva']);
});

it('máscara que a pessoa não escreveu não vira botão', function () {
    $r = cpfpAbrir(['documento' => '***.111.222-**', 'nome' => 'Noemia de Araujo Silva']);

    expect($r)->not->toHaveKey('url')->and($r['erro'])->toContain('máscara');
});

it('botão recusado por máscara inventada não pinta caixa vazia; o modelo recebe o porquê', function () {
    cpfpPreparar();
    Http::fake(['*/responses' => Http::sequence()
        ->push(cpfpSaida('abrir_tela', ['tela' => 'investigacao', 'documento' => '***.111.222-**', 'nome' => '']))
        ->push(cpfpFim())]);

    $r = app(ConversaAssistente::class)->responder(cpfpContexto(CPFP_PEDIDO), CPFP_PEDIDO);

    expect($r['resultados'])->toBe([]);
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'nenhum bot'));
});

it('o turno com máscara e nome entrega o botão da Investigação preenchida', function () {
    cpfpPreparar();
    Http::fake(['*/responses' => Http::sequence()
        ->push(cpfpSaida('abrir_tela', ['tela' => 'investigacao', 'documento' => '***.964.921-**', 'nome' => 'NOEMIA DE ARAÚJO SILVA']))
        ->push(cpfpFim())]);

    $r = app(ConversaAssistente::class)->responder(cpfpContexto(CPFP_PEDIDO), CPFP_PEDIDO);

    expect($r['resultados'])->toHaveCount(1)
        ->and($r['resultados'][0]['resultado']['url'])->toStartWith('/app/investigacao?preparo=');
});

it('nome que a pessoa não escreveu fica de fora, e a tela pede o nome', function () {
    $r = cpfpAbrir(['documento' => '***.964.921-**', 'nome' => 'Maria Inventada Souza']);
    $token = substr($r['url'], strlen('/app/investigacao?preparo='));

    expect(Cache::get(CpfParcial::chavePreparo($token))['nome'])->toBe('')
        ->and($r['orientacao'])->toContain('nome civil completo');
});

it('abrir a Investigação sem máscara continua sendo o botão de sempre', function () {
    expect(cpfpAbrir([], 'abre a investigação')['url'])->toBe('/app/investigacao');
});

it('a tela da Investigação abre preenchida pelo preparo, só para a mesma conta', function () {
    $ator = cpfpAtor();
    $r = cpfpAbrir(['documento' => '***.964.921-**', 'nome' => 'Noemia de Araujo Silva']);

    actingAs($ator)->get($r['url'])->assertOk()
        ->assertSee('value="***.964.921-**"', false)
        ->assertSee('value="Noemia de Araujo Silva"', false);

    $outro = User::factory()->create(['is_admin' => true]);
    actingAs($outro)->get($r['url'])->assertOk()
        ->assertDontSee('***.964.921-**', false)
        ->assertDontSee('Noemia de Araujo Silva', false);
});

it('sem documento do alvo, o roteiro de localizar pessoa só marca o que acha o CPF', function () {
    $this->seed(ConsultaPerguntaSeeder::class);

    expect(cpfpMarcadas('quero encontrar o cpf de uma pessoa, só tenho uma parte'))->toBe(['busca_cpf_por_nome']);
});

it('com o CPF do alvo, fonte que parte de telefone ou e-mail só vem marcada se a pessoa os citou', function () {
    $this->seed(ConsultaPerguntaSeeder::class);

    $semContato = cpfpMarcadas('onde mora a pessoa do CPF 529.982.247-25?');
    $comTelefone = cpfpMarcadas('onde mora a pessoa do CPF 529.982.247-25? o telefone dela é (67) 99999-1234');

    expect($semContato)->toContain('investigativa_cpf')
        ->and($semContato)->not->toContain('titular_telefone')
        ->and($semContato)->not->toContain('titular_email')
        ->and($comTelefone)->toContain('titular_telefone');
});
