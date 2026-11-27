<?php

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\CpfParcial;
use App\Services\Assistente\DescobertaCpf;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/*
 * Conversa 51 (27/11/2026, Felipe): "quero encontrar o cpf de uma pessoa, só tenho uma parte"; a Clara
 * pediu nome e dígitos e a pessoa mandou nome + CPF COMPLETO. A Clara pulou a busca e foi direto ao
 * objetivo. O certo: oferecer conferir esse CPF pelo nome (a busca filtra pelos dígitos do meio e diz se
 * confere), e só DEPOIS perguntar o objetivo e indicar a consulta, o kit ou o relatório mais adequado.
 * CPFs sintéticos com DV válido e os mesmos dígitos do meio (964.921) da conversa.
 */

uses(DatabaseTransactions::class);

const CCO_QUER_ACHAR = 'quero encontrar o cpf de uma pessoa, só tenho uma parte';
const CCO_PEDIDO = 'Quero consultar a pessoa do CPF 111.964.921-82 (NOEMIA DE ARAUJO SILVA).';
const CCO_FINALIDADE = 'Localizar a parte para citação no processo';

function ccoAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

/** Conversa com o pedido de ACHAR o CPF e a resposta da Clara pedindo nome e dígitos. */
function ccoConversa(bool $pediuParaAchar = true): AssistenteConversa
{
    $ator = ccoAtor();
    $conversa = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'nonce' => Str::random(32)]);
    if ($pediuParaAchar) {
        $h = app(HistoricoConversa::class);
        $h->registrarUsuario($conversa, CCO_QUER_ACHAR);
        $h->registrarAssistente($conversa, 'Para localizar o CPF, informe o nome civil completo e os dígitos que você tem.', []);
    }

    return $conversa;
}

function ccoContexto(string $mensagem = CCO_PEDIDO, ?AssistenteConversa $conversa = null): ContextoTurno
{
    $ator = ccoAtor();

    return new ContextoTurno($ator, $ator, $conversa ?? ccoConversa(), null, $mensagem);
}

function ccoOpenAi(): void
{
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
}

function ccoFim(): array
{
    return ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]];
}

function ccoCandidato(string $cpf, string $nascimento = '18/11/1966'): array
{
    return ['documento' => $cpf, 'documento_formatado' => App\Support\Cpf::formatar($cpf), 'nome' => 'NOEMIA DE ARAUJO SILVA',
        'nascimento' => $nascimento, 'sexo' => 'F', 'tipo_pessoa' => 'PF', 'origem' => 'Base privada · identificação sugerida'];
}

/** Descoberta de mentira (nunca chama origem) e catálogo com a busca do CPF disponível. */
function ccoDescoberta(array $candidatos = []): object
{
    $falsa = new class extends DescobrirAlvoRelatorio
    {
        public array $chamadas = [];

        public array $resposta = [];

        public function __construct() {}

        public function opcoes(User $owner): array
        {
            return ['PF' => ['disponivel' => true, 'preco' => 1.98], 'PJ' => ['disponivel' => false, 'preco' => 0]];
        }

        public function executar(User $owner, User $ator, array $dados, string $contexto = 'relatorios'): array
        {
            $this->chamadas[] = $dados;

            return $this->resposta;
        }
    };
    $falsa->resposta = ['success' => true, 'candidatos' => $candidatos, 'total_origem' => count($candidatos), 'preco' => 1.98];
    app()->instance(DescobrirAlvoRelatorio::class, $falsa);
    app()->instance(CatalogoFontesAvulsas::class, new class(app(App\Services\Consultas\FonteRegistry::class)) extends CatalogoFontesAvulsas
    {
        public function chavesDisponiveis(?string $tipoPessoa = null, ?int $userId = null): array
        {
            return ['busca_cpf_por_nome'];
        }
    });

    return $falsa;
}

function ccoPreparar(array $args, ?ContextoTurno $ctx = null): array
{
    return app(FerramentasAssistente::class)->executar('descobrir_cpf', ['nome' => '', 'mascara' => '', ...$args], $ctx ?? ccoContexto());
}

/** Catálogo cujo `kits()` devolve só os kits dados: os reais dependem de fonte pronta no ambiente. */
function ccoKits(array $kits): void
{
    $catalogo = new class(app(App\Services\Consultas\FonteRegistry::class)) extends CatalogoFontesAvulsas
    {
        public array $kitsFalsos = [];

        public function kits(int $userId): array
        {
            return $this->kitsFalsos;
        }
    };
    $catalogo->kitsFalsos = $kits;
    app()->instance(CatalogoFontesAvulsas::class, $catalogo);
}

function ccoKit(string $slug, string $nome, float $total = 30.0): array
{
    return ['id' => 1, 'nome' => $nome, 'slug' => $slug, 'descricao' => 'Panorama pré-petição: certidões judiciais e protestos.',
        'desconto_percentual' => 15.0, 'preco_fixo' => null, 'fontes' => ['certidao_stj', 'certidao_trf', 'protestos'],
        'preco_bruto' => 35.0, 'preco_total' => $total, 'sistema' => false];
}

function ccoRoteiro(string $pauta, string $tipo = 'PF', string $uf = 'SP', string $mensagem = 'o CPF é 111.964.921-82'): array
{
    return app(FerramentasAssistente::class)->executar('roteiro_consulta',
        ['pauta' => $pauta, 'tipo_pessoa' => $tipo, 'uf' => $uf], ccoContexto($mensagem, ccoConversa(false)));
}

beforeEach(fn () => config(['cache.default' => 'array']));

// --- 1. CPF completo depois de pedir para achar o CPF: oferecer conferir pelo nome -----------------

it('quem pediu para achar o CPF e manda o CPF inteiro é levado a conferir pelo nome, sem o nome nas instruções', function () {
    ccoOpenAi();
    Http::fake(['*/responses' => Http::sequence()->push(ccoFim())]);

    app(ConversaAssistente::class)->responder(ccoContexto(), CCO_PEDIDO);

    Http::assertSent(function ($req) {
        $instrucoes = (string) ($req->data()['instructions'] ?? '');

        return str_contains($instrucoes, 'CPF COMPLETO') && str_contains($instrucoes, 'chame descobrir_cpf')
            && str_contains($instrucoes, 'mascara = o CPF inteiro')
            && str_contains($instrucoes, 'objetivo') && ! str_contains($instrucoes, 'NOEMIA');
    });
});

it('nesse turno o roteiro não abre: o passo é conferir o CPF', function () {
    ccoOpenAi();
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [['type' => 'function_call', 'call_id' => 'c1', 'name' => 'roteiro_consulta',
            'arguments' => json_encode(['pauta' => '', 'tipo_pessoa' => 'PF', 'uf' => ''])]]])
        ->push(ccoFim())]);

    $r = app(ConversaAssistente::class)->responder(ccoContexto(), CCO_PEDIDO);

    expect(collect($r['resultados'])->pluck('ferramenta')->all())->not->toContain('roteiro_consulta');
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'descobrir_cpf')
        && str_contains((string) $req->body(), 'function_call_output'));
});

it('CPF inteiro sem ter pedido para achá-lo segue o fluxo normal', function () {
    ccoOpenAi();
    Http::fake(['*/responses' => Http::sequence()->push(ccoFim())]);

    app(ConversaAssistente::class)->responder(ccoContexto(CCO_PEDIDO, ccoConversa(false)), CCO_PEDIDO);

    Http::assertSent(fn ($req) => ! str_contains((string) ($req->data()['instructions'] ?? ''), 'CPF COMPLETO'));
});

it('com a busca do CPF já na conversa, "Seguir com este CPF" vai ao objetivo, sem nova busca', function () {
    ccoOpenAi();
    Http::fake(['*/responses' => Http::sequence()->push(ccoFim())]);
    $conversa = ccoConversa();
    app(HistoricoConversa::class)->registrarAssistente($conversa, 'O CPF 111.964.921-82 confere.',
        [['ferramenta' => 'descobrir_cpf', 'resultado' => ['tipo' => 'descoberta_cpf', 'estado' => 'concluida']]]);

    app(ConversaAssistente::class)->responder(ccoContexto(CCO_PEDIDO, $conversa), CCO_PEDIDO);

    Http::assertSent(fn ($req) => ! str_contains((string) ($req->data()['instructions'] ?? ''), 'CPF COMPLETO'));
});

it('o pedido de achar o CPF é reconhecido com ou sem "parte"', function (string $texto, bool $esperado) {
    expect(CpfParcial::pedeParaAcharCpf($texto))->toBe($esperado);
})->with([
    'parte' => [CCO_QUER_ACHAR, true],
    'descobrir' => ['preciso descobrir o CPF dela', true],
    'qual o cpf' => ['qual o cpf da Noemia?', true],
    'consultar' => ['consultar o CPF 111.964.921-82', false],
    'qual consulta' => ['qual consulta faço com o CPF 111.964.921-82?', false],
    'busca do cpf' => ['quero a busca do CPF pelo nome', true],
    'parte do cpf' => ['tenho só parte do CPF dela', true],
    'parte contrária' => ['consultar a parte contrária, CPF 111.964.921-82', false],
    'processos' => ['quais processos eu tenho?', false],
]);

// --- 2. A ferramenta aceita o CPF inteiro para conferir ----------------------------------------------

it('prepara a conferência com o CPF inteiro que a pessoa escreveu, filtrando pelos dígitos do meio', function () {
    $falsa = ccoDescoberta();

    $r = ccoPreparar(['nome' => 'NOEMIA DE ARAUJO SILVA', 'mascara' => '111.964.921-82']);
    $inventado = ccoPreparar(['nome' => 'NOEMIA DE ARAUJO SILVA', 'mascara' => '222.964.921-34']);

    expect($r['estado'])->toBe('pronta')->and($r['mascara'])->toBe('***.964.921-**')
        ->and($r['cpf_informado'])->toBe('111.964.921-82')
        ->and($r['orientacao'])->toContain('confere')
        ->and($falsa->chamadas)->toBe([])
        ->and($inventado['estado'])->toBe('erro')->and($inventado)->not->toHaveKey('confirmacao');
});

it('o clique confere o CPF: o homônimo com os mesmos dígitos do meio não passa por ele', function () {
    ccoDescoberta([ccoCandidato('22296492134', '01/01/1990'), ccoCandidato('11196492182')]);
    $ctx = ccoContexto();
    $token = ccoPreparar(['nome' => 'NOEMIA DE ARAUJO SILVA', 'mascara' => '111.964.921-82'], $ctx)['confirmacao'];

    [$status, $r] = app(DescobertaCpf::class)->confirmar(ccoAtor(), ccoAtor(), $ctx->conversa, $token, CCO_FINALIDADE);

    expect($status)->toBe(200)->and($r['confere'])->toBeTrue()
        ->and(collect($r['candidatos'])->pluck('documento_formatado')->all())->toBe(['111.964.921-82'])
        ->and($r['texto'])->toContain('Confere')->toContain('111.964.921-82')->toContain('18/11/1966')
        ->and($r['texto'])->toContain('objetivo');
});

it('CPF que não aparece para o nome: diz que não confere e mostra quem tem os mesmos dígitos', function () {
    ccoDescoberta([ccoCandidato('22296492134', '01/01/1990')]);
    $ctx = ccoContexto();
    $token = ccoPreparar(['nome' => 'NOEMIA DE ARAUJO SILVA', 'mascara' => '111.964.921-82'], $ctx)['confirmacao'];

    [, $r] = app(DescobertaCpf::class)->confirmar(ccoAtor(), ccoAtor(), $ctx->conversa, $token, CCO_FINALIDADE);

    expect($r['confere'])->toBeFalse()
        ->and(collect($r['candidatos'])->pluck('documento_formatado')->all())->toBe(['222.964.921-34'])
        ->and($r['texto'])->toContain('não confere')->toContain('111.964.921-82');
});

// --- 3. Depois do objetivo: consulta, kit ou relatório ----------------------------------------------

it('o roteiro traz o kit da pauta e manda indicar o caminho mais adequado', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    ccoKits([ccoKit('contencioso', 'Kit Contencioso', 29.9), ccoKit('busca-de-bens', 'Busca de Bens')]);

    $r = ccoRoteiro('processos_do_alvo');

    expect($r['kit'])->toMatchArray(['nome' => 'Kit Contencioso', 'url' => '/app/consultas?kit=contencioso', 'preco' => 29.9,
        'texto' => 'Panorama pré-petição: certidões judiciais e protestos.', 'fontes' => 3])
        ->and($r['orientacao'])->toContain('campo kit')->toContain('mais adequado');
});

it('pauta sem kit correspondente, ou kit que a conta não vê, não inventa kit', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    ccoKits([ccoKit('busca-de-bens', 'Busca de Bens')]);

    $localizar = ccoRoteiro('localizar_pessoa');
    $processos = ccoRoteiro('processos_do_alvo');

    expect($localizar)->not->toHaveKey('kit')->and($localizar['orientacao'])->not->toContain('campo kit')
        ->and($processos)->not->toHaveKey('kit');
});

it('kit de pessoa física não vai para empresa', function () {
    $this->seed(ConsultaPerguntaSeeder::class);
    ccoKits([ccoKit('imobiliaria-locacao-inquilino', 'Locação: Inquilino')]);

    expect(ccoRoteiro('locatario', 'PF'))->toHaveKey('kit')
        ->and(ccoRoteiro('locatario', 'PJ', 'SP', 'o CNPJ é 11.222.333/0001-81'))->not->toHaveKey('kit');
});
