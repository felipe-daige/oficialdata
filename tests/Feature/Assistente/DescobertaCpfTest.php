<?php

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\DescobertaCpf;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\actingAs;

/*
 * Conversa 49 (26/11/2026, Felipe): com o nome e o CPF parcial, a Clara montou o atalho para a
 * Investigação e parou: "não fez a consulta nem nada". Agora ela prepara a busca do CPF no próprio
 * chat (cartão com preço, finalidade e Confirmar), o clique executa pela mesma descoberta paga de
 * /app/consultas (`DescobrirAlvoRelatorio`) e os homônimos são filtrados pelos dígitos da máscara.
 */

uses(DatabaseTransactions::class);

const DCPF_PEDIDO = 'NOEMIA DE ARAÚJO SILVA, inscrita no CPF sob o nº ***.964.921-**';
const DCPF_FINALIDADE = 'Localizar a parte para citação no processo';

function dcpfAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function dcpfConversa(?User $ator = null): AssistenteConversa
{
    $ator ??= dcpfAtor();

    return AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
}

function dcpfContexto(string $mensagem = DCPF_PEDIDO, ?AssistenteConversa $conversa = null): ContextoTurno
{
    $ator = dcpfAtor();

    return new ContextoTurno($ator, $ator, $conversa ?? dcpfConversa($ator), null, $mensagem);
}

function dcpfCandidato(string $cpf, string $nascimento = '01/02/1970'): array
{
    return ['documento' => $cpf, 'documento_formatado' => App\Support\Cpf::formatar($cpf), 'nome' => 'NOEMIA DE ARAUJO SILVA',
        'nascimento' => $nascimento, 'sexo' => 'F', 'tipo_pessoa' => 'PF', 'origem' => 'Base privada · identificação sugerida'];
}

/** Descoberta de mentira: registra cada execução e devolve a resposta combinada. Nunca chama origem. */
function dcpfDescoberta(array $candidatos = [], bool $disponivel = true): object
{
    $falsa = new class extends DescobrirAlvoRelatorio
    {
        public array $chamadas = [];

        public array $resposta = [];

        public bool $disponivel = true;

        public function __construct() {}

        public function opcoes(User $owner): array
        {
            return ['PF' => ['disponivel' => $this->disponivel, 'preco' => 1.98], 'PJ' => ['disponivel' => false, 'preco' => 0]];
        }

        public function executar(User $owner, User $ator, array $dados, string $contexto = 'relatorios'): array
        {
            $this->chamadas[] = ['owner' => $owner->id, 'ator' => $ator->id, 'dados' => $dados, 'contexto' => $contexto];

            return $this->resposta;
        }
    };
    $falsa->disponivel = $disponivel;
    $falsa->resposta = ['success' => true, 'candidatos' => $candidatos, 'total_origem' => count($candidatos), 'preco' => 1.98];
    app()->instance(DescobrirAlvoRelatorio::class, $falsa);

    $catalogo = new class(app(App\Services\Consultas\FonteRegistry::class)) extends CatalogoFontesAvulsas
    {
        public function chavesDisponiveis(?string $tipoPessoa = null, ?int $userId = null): array
        {
            return ['busca_cpf_por_nome'];
        }
    };
    app()->instance(CatalogoFontesAvulsas::class, $catalogo);

    return $falsa;
}

function dcpfPreparar(array $args, ?ContextoTurno $ctx = null): array
{
    return app(FerramentasAssistente::class)->executar('descobrir_cpf', ['nome' => '', 'mascara' => '', ...$args], $ctx ?? dcpfContexto());
}

function dcpfOpenAi(): void
{
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
}

beforeEach(function () {
    // Skynet e robôs prontos como em produção: o phpunit trava os dois desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
    config(['cache.default' => 'array']);
});

it('prepara a busca com o nome e a máscara que a pessoa escreveu, sem buscar nem cobrar', function () {
    $falsa = dcpfDescoberta();

    $r = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**']);

    expect($r['tipo'])->toBe('descoberta_cpf')->and($r['estado'])->toBe('pronta')
        ->and($r['nome'])->toBe('Noemia de Araujo Silva')->and($r['mascara'])->toBe('***.964.921-**')
        ->and($r['preco'])->toBe(1.98)->and(strlen($r['confirmacao']))->toBe(48)
        ->and($r['observacao'])->toContain('Nada foi consultado')
        ->and($falsa->chamadas)->toBe([]);
});

it('nome que a pessoa não escreveu não vira busca; máscara inventada também não', function () {
    dcpfDescoberta();

    $semNome = dcpfPreparar(['nome' => 'Maria Inventada Souza', 'mascara' => '***.964.921-**']);
    $mascaraInventada = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.111.222-**']);

    expect($semNome['estado'])->toBe('falta_nome')->and($semNome)->not->toHaveKey('confirmacao')
        ->and($mascaraInventada['estado'])->toBe('erro')->and($mascaraInventada)->not->toHaveKey('confirmacao');
});

it('busca indisponível para a conta não oferece botão', function () {
    dcpfDescoberta(disponivel: false);

    $r = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**']);

    expect($r['estado'])->toBe('indisponivel')->and($r)->not->toHaveKey('confirmacao');
});

it('o clique busca uma vez, com nome e preço do servidor, e filtra os homônimos pelos dígitos', function () {
    $falsa = dcpfDescoberta([dcpfCandidato('52998224725', '03/03/1980'), dcpfCandidato('12396492152')]);
    $ctx = dcpfContexto();
    $token = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**'], $ctx)['confirmacao'];

    [$status, $r] = app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, DCPF_FINALIDADE);
    [, $replay] = app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, DCPF_FINALIDADE);

    expect($status)->toBe(200)->and($r['estado'])->toBe('concluida')
        ->and(collect($r['candidatos'])->pluck('documento_formatado')->all())->toBe(['123.964.921-52'])
        ->and($r['total_homonimos'])->toBe(2)->and($r['cobrado'])->toBe(1.98)
        ->and($falsa->chamadas)->toHaveCount(1)
        ->and($falsa->chamadas[0]['dados'])->toMatchArray(['nome' => 'Noemia de Araujo Silva', 'finalidade' => DCPF_FINALIDADE,
            'preco_confirmado' => 1.98, 'tipo_pessoa' => 'PF'])
        ->and($falsa->chamadas[0]['contexto'])->toBe('assistente')
        ->and($replay)->toBe($r);
});

it('o resultado fica na conversa: cartão no histórico e o CPF no texto que o modelo lê no turno seguinte', function () {
    dcpfDescoberta([dcpfCandidato('12396492152')]);
    $ctx = dcpfContexto();
    $historico = app(HistoricoConversa::class);
    $historico->registrarUsuario($ctx->conversa, DCPF_PEDIDO);
    $historico->registrarAssistente($ctx->conversa, 'Confira o cartão e confirme a busca.', []);
    $token = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**'], $ctx)['confirmacao'];

    app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, DCPF_FINALIDADE);

    $ultima = $ctx->conversa->mensagens()->orderByDesc('id')->first();
    $modelo = collect($historico->paraModelo($ctx->conversa))->pluck('content')->implode("\n");
    expect($ultima->papel)->toBe('assistente')
        ->and($ultima->texto)->toContain('123.964.921-52')
        ->and($ultima->payload[0]['ferramenta'])->toBe('descobrir_cpf')
        ->and($ultima->payload[0]['resultado']['estado'])->toBe('concluida')
        ->and($modelo)->toContain('123.964.921-52');
});

it('nenhum homônimo com os dígitos: diz isso e conta quantos tinham o nome', function () {
    dcpfDescoberta([dcpfCandidato('52998224725')]);
    $ctx = dcpfContexto();
    $token = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**'], $ctx)['confirmacao'];

    [, $r] = app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, DCPF_FINALIDADE);

    expect($r['candidatos'])->toBe([])->and($r['total_homonimos'])->toBe(1)
        ->and($r['texto'])->toContain('nenhuma')->and($r['texto'])->toContain('***.964.921-**');
});

it('finalidade curta não busca nem queima o pedido', function () {
    $falsa = dcpfDescoberta([dcpfCandidato('12396492152')]);
    $ctx = dcpfContexto();
    $token = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**'], $ctx)['confirmacao'];

    [$status] = app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, 'curta');
    [$depois] = app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, DCPF_FINALIDADE);

    expect($status)->toBe(422)->and($depois)->toBe(200)->and($falsa->chamadas)->toHaveCount(1);
});

it('busca que a origem não concluiu devolve o erro e não registra gasto do chat', function () {
    $falsa = dcpfDescoberta();
    $falsa->resposta = ['success' => false, 'error' => 'A origem não concluiu a busca. O valor foi estornado.', 'tentativa_finalizada' => true];
    $ctx = dcpfContexto();
    $token = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**'], $ctx)['confirmacao'];

    [$status, $r] = app(DescobertaCpf::class)->confirmar(dcpfAtor(), dcpfAtor(), $ctx->conversa, $token, DCPF_FINALIDADE);

    expect($status)->toBe(422)->and($r['message'])->toContain('estornado')
        ->and(app(PoliticaUso::class)->gastoDoDia(dcpfAtor(), 2))->toEqual(0.0);
});

it('a rota de confirmação executa pelo clique da pessoa', function () {
    config(['assistente.aberto_para_todos' => true]);
    dcpfDescoberta([dcpfCandidato('12396492152')]);
    $ator = dcpfAtor();
    $ctx = dcpfContexto();
    $token = dcpfPreparar(['nome' => 'Noemia de Araujo Silva', 'mascara' => '***.964.921-**'], $ctx)['confirmacao'];

    actingAs($ator)->postJson('/app/assistente/descoberta/confirmar', ['confirmacao' => $token,
        'finalidade' => DCPF_FINALIDADE, 'conversa_id' => $ctx->conversa->id])
        ->assertOk()->assertJsonPath('estado', 'concluida')->assertJsonPath('candidatos.0.documento_formatado', '123.964.921-52');
});

it('no turno, a ferramenta pinta o cartão com o botão e o modelo nunca recebe o token', function () {
    dcpfOpenAi();
    dcpfDescoberta();
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [['type' => 'function_call', 'call_id' => 'c1', 'name' => 'descobrir_cpf',
            'arguments' => json_encode(['nome' => 'NOEMIA DE ARAÚJO SILVA', 'mascara' => '***.964.921-**'])]]])
        ->push(['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'Confira e confirme.']]]]])]);

    $r = app(ConversaAssistente::class)->responder(dcpfContexto(), DCPF_PEDIDO);
    $token = $r['resultados'][0]['resultado']['confirmacao'];

    expect($r['resultados'][0]['ferramenta'])->toBe('descobrir_cpf')->and(strlen($token))->toBe(48);
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'descoberta_cpf') && ! str_contains((string) $req->body(), $token));
});

it('com CPF parcial na mensagem, o modelo é mandado à busca do CPF no chat', function () {
    dcpfOpenAi();
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]])]);

    app(ConversaAssistente::class)->responder(dcpfContexto(), DCPF_PEDIDO);

    Http::assertSent(fn ($req) => str_contains((string) ($req->data()['instructions'] ?? ''), 'descobrir_cpf'));
});

it('roteiro de localizar pessoa sem CPF manda achar o CPF pela busca no chat', function () {
    $this->seed(Database\Seeders\ConsultaPerguntaSeeder::class);
    $semCpf = app(FerramentasAssistente::class)->executar('roteiro_consulta',
        ['pauta' => 'localizar_pessoa', 'tipo_pessoa' => 'PF', 'uf' => ''], dcpfContexto('quero encontrar o cpf de uma pessoa'));
    $comCpf = app(FerramentasAssistente::class)->executar('roteiro_consulta',
        ['pauta' => 'localizar_pessoa', 'tipo_pessoa' => 'PF', 'uf' => ''], dcpfContexto('onde mora a pessoa do CPF 529.982.247-25?'));

    expect(array_column($semCpf['perguntas'], 'pergunta'))->toBe(['achar_cpf'])
        ->and($semCpf['orientacao'])->toContain('descobrir_cpf')
        ->and($comCpf['orientacao'])->not->toContain('descobrir_cpf');
});

it('prepara somente a descoberta ao receber o nome digitado na ficha', function () {
    $origem = dcpfDescoberta();
    $mensagem = 'Localizar CPF pelo nome: Maria dos Anjos';
    $ctx = dcpfContexto($mensagem);
    $resposta = app(ConversaAssistente::class)->responder($ctx, $mensagem);

    expect(array_column($resposta['resultados'], 'ferramenta'))->toBe(['descobrir_cpf'])
        ->and($resposta['resultados'][0]['resultado'])->toMatchArray(['estado' => 'pronta', 'nome' => 'Maria dos Anjos'])
        ->and($origem->chamadas)->toBeEmpty();
});
