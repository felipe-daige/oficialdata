<?php

use App\Models\Cliente;
use App\Models\User;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/*
 * Conversa real de 20/11/2026 (conversa 37): "Quero consultar a CNDT do Felipe Daige" saiu certinha;
 * "Quais outras consultas você recomendaria" pintou o panorama, a lista de alvos com o MESMO Felipe,
 * um botão "Abrir consultas" e o grupo "Patrimônio e ativos" — com veículo por PLACA (ninguém falou de
 * placa) e uma fonte em manutenção —, recomendou "Participação societária" sem saber para que era a
 * consulta e perguntou o estado antes do objetivo. Estes testes travam cada uma dessas peças.
 */

uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function objtAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

/** Conversa nova com a CNDT de um cliente PF já preparada no turno anterior, como na conversa 37. */
function objtConversaComCndt(User $ator, int $clienteId = 512): App\Models\AssistenteConversa
{
    $historico = app(HistoricoConversa::class);
    $conversa = App\Models\AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    $historico->registrarUsuario($conversa, 'Quero consultar a CNDT do Felipe Daige');
    $historico->registrarAssistente($conversa, 'Recomendo a CNDT; deixei o pedido pronto.', [
        ['ferramenta' => 'buscar_alvo', 'resultado' => ['tipo' => 'alvos', 'alvos' => [
            ['tipo' => 'cliente', 'id' => $clienteId, 'nome' => 'FELIPE TESTE', 'documento' => '52998224725', 'tipo_pessoa' => 'PF']]]],
        ['ferramenta' => 'preparar_consulta', 'resultado' => ['tipo' => 'cesta_consulta', 'estado' => 'pronta',
            'alvo' => ['tipo' => 'cliente', 'id' => $clienteId, 'nome' => 'FELIPE TESTE', 'tipo_pessoa' => 'PF',
                'documento' => '529.982.247-25', 'novo' => false],
            'fontes' => [['chave' => 'cndt', 'nome' => 'CNDT (débitos trabalhistas)']]]],
    ]);

    return $conversa;
}

function objtSaida(string $nome, array $args, string $id = 'c1'): array
{
    return ['status' => 'completed', 'output' => [['type' => 'function_call', 'call_id' => $id,
        'name' => $nome, 'arguments' => json_encode($args)]]];
}

function objtFim(): array
{
    return ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]];
}

function objtPreparar(): void
{
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
}

/** Catálogo de mentira com um grupo só, para o filtro do cartão ter dente independente do registry. */
function objtComGrupo(array $fontes): void
{
    $falso = new class(app(App\Services\Consultas\FonteRegistry::class)) extends App\Services\Advocacia\CatalogoFontesAvulsas
    {
        public array $resposta = [];

        public function grupos(?string $tipoPessoa = null, ?int $userId = null, bool $comReservas = false): array
        {
            return $this->resposta;
        }
    };
    $falso->resposta = ['patrimonio' => ['label' => 'Patrimônio e ativos', 'fontes' => $fontes]];
    app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $falso);
}

function objtGrupoPatrimonio(): array
{
    return [
        ['chave' => 'bcb_valores_receber', 'nome' => 'Banco Central — Valores a Receber', 'estado' => 'disponivel', 'preco' => 2.99, 'requisitos_pf' => ['birthdate']],
        ['chave' => 'participacao_societaria', 'nome' => 'Participação societária', 'estado' => 'disponivel', 'preco' => 0.0],
        ['chave' => 'confirmacao_veicular', 'nome' => 'Proprietário do veículo (placa)', 'estado' => 'disponivel', 'preco' => 9.9, 'requisitos_alvo' => ['placa']],
        ['chave' => 'historico_veicular', 'nome' => 'Veículos por CPF/CNPJ', 'estado' => 'manutencao', 'preco' => 4.9],
    ];
}

it('o alvo em foco da conversa é o da última consulta preparada, com as fontes já pedidas', function () {
    $conversa = objtConversaComCndt(objtAtor());

    expect(app(HistoricoConversa::class)->alvoEmFoco($conversa))
        ->toBe(['tipo' => 'cliente', 'id' => 512, 'tipo_pessoa' => 'PF', 'fontes' => ['cndt']]);
});

it('sem consulta preparada, um alvo achado sozinho também fica em foco; vários, não', function () {
    $ator = objtAtor();
    $historico = app(HistoricoConversa::class);
    $um = App\Models\AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    $historico->registrarAssistente($um, 'achei', [['ferramenta' => 'buscar_alvo', 'resultado' => ['tipo' => 'alvos',
        'alvos' => [['tipo' => 'participante', 'id' => 9, 'nome' => 'X', 'documento' => '1', 'tipo_pessoa' => 'PJ']]]]]);
    $varios = App\Models\AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    $historico->registrarAssistente($varios, 'achei', [['ferramenta' => 'buscar_alvo', 'resultado' => ['tipo' => 'alvos',
        'alvos' => [['tipo' => 'cliente', 'id' => 1, 'tipo_pessoa' => 'PF'], ['tipo' => 'cliente', 'id' => 2, 'tipo_pessoa' => 'PF']]]]]);

    expect($historico->alvoEmFoco($um))->toBe(['tipo' => 'participante', 'id' => 9, 'tipo_pessoa' => 'PJ', 'fontes' => []])
        ->and($historico->alvoEmFoco($varios))->toBeNull();
});

it('o modelo recebe o alvo em foco nas instruções, sem o nome do alvo', function () {
    objtPreparar();
    $ator = objtAtor();
    $ctx = new ContextoTurno($ator, $ator, objtConversaComCndt($ator));
    Http::fake(['*/responses' => Http::sequence()->push(objtFim())]);

    app(ConversaAssistente::class)->responder($ctx, 'Quais outras consultas você recomendaria');

    Http::assertSent(function ($req) {
        $instrucoes = (string) ($req->data()['instructions'] ?? '');

        return str_contains($instrucoes, 'Alvo em foco') && str_contains($instrucoes, 'cliente:512 (PF)')
            && str_contains($instrucoes, 'cndt') && ! str_contains($instrucoes, 'FELIPE TESTE');
    });
});

it('busca de alvo que só devolve o alvo em foco não pinta cartão de novo', function () {
    objtPreparar();
    $ator = objtAtor();
    $cliente = Cliente::create(['user_id' => $ator->id, 'documento' => '52998224725', 'nome' => 'Felipe Em Foco', 'tipo_pessoa' => 'PF']);
    $ctx = new ContextoTurno($ator, $ator, objtConversaComCndt($ator, $cliente->id));
    Http::fake(['*/responses' => Http::sequence()
        ->push(objtSaida('buscar_alvo', ['busca' => 'Felipe Em Foco']))->push(objtFim())]);

    $r = app(ConversaAssistente::class)->responder($ctx, 'Quais outras consultas você recomendaria');

    expect(collect($r['resultados'])->pluck('ferramenta')->all())->not->toContain('buscar_alvo');
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'resolvido'));
});

it('sem objetivo dito, abrir grupo do catálogo para recomendar é recusado e manda ao roteiro', function () {
    objtPreparar();
    objtComGrupo(objtGrupoPatrimonio());
    $ator = objtAtor();
    $ctx = new ContextoTurno($ator, $ator, objtConversaComCndt($ator));
    Http::fake(['*/responses' => Http::sequence()
        ->push(objtSaida('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'patrimonio', 'uf' => '', 'destaque' => []]))
        ->push(objtFim())]);

    $r = app(ConversaAssistente::class)->responder($ctx, 'Quais outras consultas você recomendaria');

    expect($r['resultados'])->toBe([]);
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'roteiro_consulta')
        && str_contains((string) $req->body(), 'objetivo'));
});

it('a pessoa que nomeia o grupo, ou pede fonte pelo nome, abre o grupo mesmo sem objetivo', function (string $mensagem, array $destaque) {
    objtPreparar();
    objtComGrupo(objtGrupoPatrimonio());
    $ator = objtAtor();
    $ctx = new ContextoTurno($ator, $ator, objtConversaComCndt($ator));
    Http::fake(['*/responses' => Http::sequence()
        ->push(objtSaida('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'patrimonio', 'uf' => '', 'destaque' => $destaque]))
        ->push(objtFim())]);

    $r = app(ConversaAssistente::class)->responder($ctx, $mensagem);

    expect(collect($r['resultados'])->pluck('ferramenta')->all())->toContain('catalogo_fontes');
})->with([
    'grupo nomeado' => ['E de patrimônio, o que vocês têm?', []],
    'fonte pedida' => ['Consulta também a participação societária', ['participacao_societaria']],
]);

it('com o roteiro escolhido na tela, o objetivo já é conhecido e o grupo abre', function () {
    objtPreparar();
    objtComGrupo(objtGrupoPatrimonio());
    $ator = objtAtor();
    $conversa = objtConversaComCndt($ator);
    app(HistoricoConversa::class)->registrarAssistente($conversa, 'roteiro', [['ferramenta' => 'roteiro_consulta',
        'resultado' => ['tipo' => 'roteiro_consulta', 'pauta' => 'vendedor_imovel', 'tipo_pessoa' => 'PF', 'perguntas' => []]]]);
    Http::fake(['*/responses' => Http::sequence()
        ->push(objtSaida('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'patrimonio', 'uf' => '', 'destaque' => []]))
        ->push(objtFim())]);

    $r = app(ConversaAssistente::class)->responder(new ContextoTurno($ator, $ator, $conversa), 'e o que mais?');

    expect(collect($r['resultados'])->pluck('ferramenta')->all())->toContain('catalogo_fontes');
});

it('a lista de roteiros põe primeiro os que usam o já consultado e manda perguntar o objetivo', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    $ator = objtAtor();
    $ctx = new ContextoTurno($ator, $ator, objtConversaComCndt($ator));

    $r = app(FerramentasAssistente::class)->executar('roteiro_consulta', ['pauta' => '', 'tipo_pessoa' => 'PF', 'uf' => ''], $ctx);
    $marcas = collect($r['pautas'])->pluck('usa_o_ja_consultado', 'chave');

    // Todos os marcados vêm antes do primeiro não marcado.
    $primeiroSem = $marcas->values()->search(fn ($v) => $v !== true);
    expect($marcas['vendedor_imovel'] ?? null)->toBeTrue()
        ->and($marcas['imovel_rural'] ?? null)->toBeNull()
        ->and($marcas->values()->slice(0, $primeiroSem)->every(fn ($v) => $v === true))->toBeTrue()
        ->and($marcas->values()->slice($primeiroSem)->contains(true))->toBeFalse()
        ->and($r['ja_consultado'])->toBe(['CNDT (débitos trabalhistas)'])
        ->and($r['orientacao'])->toContain('hipótese')
        ->and($r['orientacao'])->toContain('PERGUNTE')
        ->and($r['orientacao'])->toContain('Vendedor de imóvel');
});

it('sem nada consultado, a lista de roteiros não inventa hipótese', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    $ator = objtAtor();
    $vazia = App\Models\AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);

    $r = app(FerramentasAssistente::class)->executar('roteiro_consulta', ['pauta' => '', 'tipo_pessoa' => 'PF', 'uf' => ''],
        new ContextoTurno($ator, $ator, $vazia));

    expect(collect($r['pautas'])->pluck('usa_o_ja_consultado')->filter()->all())->toBe([])
        ->and($r)->not->toHaveKey('ja_consultado')
        ->and($r['orientacao'])->not->toContain('hipótese');
});

it('botão de abrir Consultas sai quando outro cartão do turno já consulta', function () {
    $abrir = ['ferramenta' => 'abrir_tela', 'resultado' => ['url' => '/app/consultas', 'rotulo' => 'Abrir consultas']];
    $grupo = ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes', 'grupo' => 'patrimonio', 'fontes' => []]];
    $processos = ['ferramenta' => 'abrir_tela', 'resultado' => ['url' => '/app/processos', 'rotulo' => 'Abrir processos']];

    expect(ConversaAssistente::semCartoesRedundantes([$abrir, $grupo]))->toBe([$grupo])
        ->and(ConversaAssistente::semCartoesRedundantes([$processos, $grupo]))->toBe([$processos, $grupo])
        ->and(ConversaAssistente::semCartoesRedundantes([$abrir]))->toBe([$abrir]);
});

it('grupo do catálogo não oferece fonte que parte de placa nunca mencionada, nem fonte em manutenção', function () {
    objtComGrupo(objtGrupoPatrimonio());
    $ator = objtAtor();
    $ctx = new ContextoTurno($ator, $ator, objtConversaComCndt($ator), null, 'Quais outras consultas você recomendaria');

    $r = app(FerramentasAssistente::class)->executar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'patrimonio', 'uf' => '', 'destaque' => []], $ctx);
    $chaves = collect($r['fontes'])->pluck('chave')->all();

    // A data de nascimento é dado DA PESSOA: a fonte fica e o cartão pede o dado.
    expect($chaves)->toBe(['bcb_valores_receber', 'participacao_societaria'])
        ->and($r['por_identificador'])->toBe([['campo' => 'placa', 'rotulo' => 'placa', 'fontes' => 1]])
        ->and(collect($r['fora_de_venda'])->pluck('nome')->all())->toBe(['Veículos por CPF/CNPJ'])
        ->and($r['fontes_no_grupo'])->toBe(2);
});

it('a placa dita na conversa, ou a fonte pedida pelo nome, voltam ao cartão', function () {
    objtComGrupo(objtGrupoPatrimonio());
    $ator = objtAtor();
    $args = ['tipo_pessoa' => 'PF', 'grupo' => 'patrimonio', 'uf' => '', 'destaque' => []];
    $comPlaca = new ContextoTurno($ator, $ator, objtConversaComCndt($ator), null, 'quem é o dono da placa ABC1D23?');
    $pedidas = new ContextoTurno($ator, $ator, objtConversaComCndt($ator), null, 'consulta isso');

    $placa = app(FerramentasAssistente::class)->executar('catalogo_fontes', $args, $comPlaca);
    $destacadas = app(FerramentasAssistente::class)->executar('catalogo_fontes',
        [...$args, 'destaque' => ['confirmacao_veicular', 'historico_veicular']], $pedidas);

    expect(collect($placa['fontes'])->pluck('chave')->all())->toContain('confirmacao_veicular')
        ->and($placa)->not->toHaveKey('por_identificador')
        ->and(collect($destacadas['fontes'])->pluck('chave')->all())->toContain('confirmacao_veicular', 'historico_veicular');
});

it('o prompt separa objetivo de justificativa e não manda buscar alvo e abrir tela a cada recomendação', function () {
    $prompt = (new ReflectionClassConstant(ConversaAssistente::class, 'INSTRUCOES'))->getValue();

    expect($prompt)->toContain('Perguntar o OBJETIVO')
        ->and($prompt)->toContain('Alvo em foco')
        ->and($prompt)->not->toContain('buscar_alvo para ver se o alvo já está no acervo e abrir_tela da tela onde se contrata');
});
