<?php

use App\Jobs\ProcessarTurnoAssistenteJob;
use App\Models\AssistenteConversa;
use App\Models\AssistentePedido;
use App\Models\EventoUso;
use App\Models\User;
use App\Services\Assistente\CanalTurno;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use App\Services\Assistente\RegistrarPedido;
use App\Support\Assistente\MascararDocumento;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function corpusAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function corpusConversa(): AssistenteConversa
{
    return app(HistoricoConversa::class)->abrir(corpusAtor());
}

function corpusTexto(string $texto, array $antes = []): array
{
    return ['status' => 'completed', 'output' => [...$antes, ['content' => [['type' => 'output_text', 'text' => $texto]]]]];
}

function corpusChamada(string $nome, array $args = []): array
{
    return ['type' => 'function_call', 'call_id' => 'c-'.$nome, 'name' => $nome, 'arguments' => json_encode((object) $args)];
}

beforeEach(function () {
    // Skynet, robôs e revendas prontos como em produção: o phpunit os trava desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
    ligarRevendasTeste();
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
});

it('mascara CPF e CNPJ em qualquer grafia', function () {
    expect(MascararDocumento::aplicar('veja 11.222.333/0001-44 e 529.982.247-25'))
        ->toBe('veja [CNPJ] e [CPF]');
});

it('mascara cada forma de documento sem deixar um dígito para trás', function (string $entrada, string $esperado) {
    expect(MascararDocumento::aplicar($entrada))->toBe($esperado);
})->with([
    'cnpj pontuado' => ['a 11.222.333/0001-44 b', 'a [CNPJ] b'],
    'cnpj só dígitos' => ['a 11222333000144 b', 'a [CNPJ] b'],
    'cnpj com zeros à esquerda' => ['00.000.000/0001-91', '[CNPJ]'],
    'cnpj alfanumérico pontuado' => ['00.000.000/E08G-14', '[CNPJ]'],
    'cnpj alfanumérico sem pontuação' => ['cnpj 00000000E08G14', 'cnpj [CNPJ]'],
    'cnpj alfanumérico minúsculo' => ['00000000e08g14', '[CNPJ]'],
    'cnpj alfanumérico de 12 posições só letras, DV válido' => ['ABCDEFGHIJKL80', '[CNPJ]'],
    'cnpj colado no rótulo' => ['CNPJ11222333000144', 'CNPJ[CNPJ]'],
    'cnpj alfanumérico colado no rótulo' => ['CNPJ00000000E08G14', 'CNPJ[CNPJ]'],
    'cnpj com espaços' => ['11 222 333 0001 44', '[CNPJ]'],
    'cpf pontuado' => ['529.982.247-25', '[CPF]'],
    'cpf só dígitos' => ['cpf 52998224725', 'cpf [CPF]'],
    'cpf com zeros à esquerda' => ['001.234.567-89', '[CPF]'],
    'cpf com espaços' => ['529 982 247 25', '[CPF]'],
    'cnpj alfanumérico com espaços' => ['00 000 000 E08G 14', '[CNPJ]'],
    'cpf com espaço não separável' => ["529.982.247\u{00A0}25", '[CPF]'],
    'cnpj com espaço não separável' => ["11.222.333/0001\u{00A0}44", '[CNPJ]'],
    'cpf quebrado em linha' => ["529.982.247\n25", '[CPF]'],
    'cnpj quebrado em linha' => ["11 222 333\n0001 44", '[CNPJ]'],
    'cpf com espaço ao redor do hífen' => ['529.982.247 - 25', '[CPF]'],
    'cnpj com espaço ao redor do hífen' => ['11.222.333/0001 - 44', '[CNPJ]'],
    'cnpj com espaço ao redor da barra' => ['CNPJ 11.222.333 / 0001-44', 'CNPJ [CNPJ]'],
    'cpf com espaço depois dos pontos' => ['529. 982. 247- 25', '[CPF]'],
    'cpf com en-dash' => ["529.982.247\u{2013}25", '[CPF]'],
    'cpf com hífen unicode U+2010' => ["529.982.247\u{2010}25", '[CPF]'],
    'cpf com hífen inseparável U+2011' => ["529.982.247\u{2011}25", '[CPF]'],
    'cnpj com en-dash' => ["11.222.333/0001\u{2013}44", '[CNPJ]'],
    'cpf com barras' => ['529/982/247-25', '[CPF]'],
    'e-mail simples' => ['fale com joao.silva+x@empresa.com.br ok', 'fale com [EMAIL] ok'],
    'e-mail com dígitos de documento' => ['52998224725@gmail.com', '[EMAIL]'],
    'e-mail e cpf juntos' => ['a@b.com e 52998224725', '[EMAIL] e [CPF]'],
    'vários na mesma frase' => ['52998224725, 11222333000144 e 00000000E08G14', '[CPF], [CNPJ] e [CNPJ]'],
]);

it('preserva o que não é documento', function (string $texto) {
    expect(MascararDocumento::aplicar($texto))->toBe($texto);
})->with([
    'número CNJ pontuado' => ['processo 1234567-89.2024.8.26.0100 parado'],
    'número CNJ sem pontuação' => ['processo 12345678920248260100'],
    'valor em reais' => ['dívida de R$ 1.234.567,89 hoje'],
    'data' => ['audiência em 12/11/2026'],
    'CNJ pontuado com zeros' => ['0001234-56.2024.8.26.0100'],
    'valor grande' => ['R$ 12.345.678,90'],
    'valor de bilhão' => ['R$ 1.000.000.000,00'],
    'data e hora' => ['12/11/2026 10:30'],
    'OAB' => ['OAB/SP 123.456'],
    'endereço com CEP' => ['Rua X, 1234, 12345-678'],
    'RG' => ['RG 12.345.678-9'],
    'telefone com DDD' => ['(67) 99984-4366'],
    'arroba solta' => ['me segue @usuario ou a @ b'],
    'arroba sem domínio válido' => ['fulano@localhost e x@y'],
    'palavra longa' => ['inconstitucionalidade'],
    'faixa de valores' => ['R$ 1.000 - 2.000'],
    'faixa de meses' => ['01/2024 - 12/2024'],
    'item de numeração' => ['3.2.1 - objeto'],
    'lei com hífen' => ['lei 8.666 - 93'],
]);

it('grava o pedido sem documento em claro', function () {
    $conversa = corpusConversa();
    app(RegistrarPedido::class)->registrar($conversa, 'essa 11.222.333/0001-44 e golpe?', ['intencao' => 'idoneidade']);

    $pedido = AssistentePedido::first();
    expect($pedido->texto_mascarado)->toBe('essa [CNPJ] e golpe?')
        ->and($pedido->texto_mascarado)->not->toContain('11.222.333')
        ->and($pedido->intencao)->toBe('idoneidade')
        ->and($pedido->conversa_id)->toBe($conversa->id)
        ->and($pedido->ator_id)->toBe(1)
        ->and($pedido->converteu)->toBeFalse();
});

it('guarda lacunas, custo e duração', function () {
    app(RegistrarPedido::class)->registrar(corpusConversa(), 'quero uma certidão', [
        'intencao' => 'certidao', 'produto' => 'Certidões', 'lacunas' => ['sem_ferramenta'],
        'converteu' => false, 'desistiu' => true, 'custo_centavos' => 12, 'duracao_ms' => 840,
    ]);

    $p = AssistentePedido::first();
    expect($p->lacunas)->toBe(['sem_ferramenta'])->and($p->desistiu)->toBeTrue()
        ->and($p->custo_centavos)->toBe(12)->and($p->duracao_ms)->toBe(840)->and($p->produto)->toBe('Certidões');
});

it('nunca lanca quando a escrita falha', function () {
    AssistentePedido::creating(fn () => throw new RuntimeException('tabela indisponível'));

    $pedido = app(RegistrarPedido::class)->registrar(corpusConversa(), 'oi 529.982.247-25', ['intencao' => 'x']);

    expect($pedido->exists)->toBeFalse()->and(AssistentePedido::count())->toBe(0);
});

it('nunca lanca com dados malformados', function () {
    $pedido = app(RegistrarPedido::class)->registrar(corpusConversa(), 'oi', ['intencao' => ['array'], 'lacunas' => 'texto']);

    expect($pedido->exists)->toBeFalse();
});

it('registra o evento de funil em eventos_uso sem documento no contexto', function () {
    $antes = EventoUso::where('tipo', 'assistente_pedido')->count();
    app(RegistrarPedido::class)->registrar(corpusConversa(), 'essa 11.222.333/0001-44 e golpe?', [
        'intencao' => 'idoneidade', 'lacunas' => ['sem_ferramenta'], 'converteu' => false, 'duracao_ms' => 500,
    ]);

    $evento = EventoUso::where('tipo', 'assistente_pedido')->orderByDesc('id')->first();
    expect(EventoUso::where('tipo', 'assistente_pedido')->count())->toBe($antes + 1)
        ->and($evento->user_id)->toBe(1)
        ->and($evento->duracao_ms)->toBe(500)
        ->and($evento->contexto['intencao'])->toBe('idoneidade')
        ->and($evento->contexto['lacunas'])->toBe(['sem_ferramenta'])
        ->and(json_encode($evento->contexto))->not->toContain('11.222')->not->toContain('golpe');
});

it('o turno registra o pedido mascarado ao terminar', function () {
    Http::fake(['*/responses' => Http::response(corpusTexto('não sei dizer'))]);
    $conversa = corpusConversa();

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't1', 'essa 11.222.333/0001-44 é idônea?');

    $p = AssistentePedido::where('conversa_id', $conversa->id)->sole();
    expect($p->texto_mascarado)->toBe('essa [CNPJ] é idônea?')
        ->and($p->intencao)->toBe('conversa_livre')
        ->and($p->lacunas)->toBe(['sem_ferramenta'])
        ->and($p->converteu)->toBeFalse()->and($p->desistiu)->toBeFalse()
        ->and($p->duracao_ms)->toBeInt();
});

it('o turno com ferramenta de dados conta como convertido', function () {
    Http::fake(['*/responses' => Http::sequence()
        ->push(corpusTexto('x', [corpusChamada('contexto_conta')]))
        ->push(corpusTexto('você tem 3 clientes'))]);
    $conversa = corpusConversa();

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't2', 'resume meu acervo');

    $p = AssistentePedido::where('conversa_id', $conversa->id)->sole();
    expect($p->intencao)->toBe('conta')->and($p->converteu)->toBeTrue()->and($p->lacunas)->toBe([]);
});

it('o encaminhamento para tela é lacuna e não conversão', function () {
    Http::fake(['*/responses' => Http::sequence()
        ->push(corpusTexto('x', [corpusChamada('abrir_tela', ['tela' => array_key_first(App\Services\Assistente\FerramentasAssistente::DESTINOS)])]))
        ->push(corpusTexto('abra a tela'))]);
    $conversa = corpusConversa();

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't3', 'quero consultar');

    $p = AssistentePedido::where('conversa_id', $conversa->id)->sole();
    expect($p->intencao)->toBe('navegacao')->and($p->converteu)->toBeFalse()
        ->and($p->lacunas[0])->toStartWith('encaminhou_tela:')->and($p->produto)->not->toBeNull();
});

it('o turno que falha vira desistência registrada', function () {
    Http::fake(['*/responses' => Http::response(['erro' => 'x'], 500)]);
    $conversa = corpusConversa();

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't4', 'quero um relatório');

    $p = AssistentePedido::where('conversa_id', $conversa->id)->sole();
    expect($p->desistiu)->toBeTrue()->and($p->converteu)->toBeFalse()->and($p->lacunas)->toContain('falha');
});

it('falha na escrita do corpus não derruba o turno', function () {
    AssistentePedido::creating(fn () => throw new RuntimeException('banco caiu'));
    Http::fake(['*/responses' => Http::response(corpusTexto('tudo certo'))]);
    $conversa = corpusConversa();

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't5', 'oi');

    $lido = (new CanalTurno($conversa->id, 't5'))->ler(0);
    expect($lido['erro'])->toBeNull()->and($lido['encerrado'])->toBeTrue()->and($lido['texto'])->toBe('tudo certo')
        ->and(AssistentePedido::count())->toBe(0);
});

it('a poda diária apaga pedido velho e preserva o recente', function () {
    $conversa = corpusConversa();
    $velho = app(RegistrarPedido::class)->registrar($conversa, 'antigo', []);
    $novo = app(RegistrarPedido::class)->registrar($conversa, 'recente', []);
    AssistentePedido::whereKey($velho->id)->update(['created_at' => now()->subDays(200)]);
    config(['assistente.pedidos_retencao_dias' => 180]);

    $this->artisan('analista:podar-eventos')->assertSuccessful();

    expect(AssistentePedido::whereKey($velho->id)->exists())->toBeFalse()
        ->and(AssistentePedido::whereKey($novo->id)->exists())->toBeTrue();
});

it('retenção configurada em 0 poda para 1 dia e não guarda para sempre', function () {
    $conversa = corpusConversa();
    $velho = app(RegistrarPedido::class)->registrar($conversa, 'de ontem', []);
    $novo = app(RegistrarPedido::class)->registrar($conversa, 'de agora', []);
    AssistentePedido::whereKey($velho->id)->update(['created_at' => now()->subDays(2)]);
    config(['assistente.pedidos_retencao_dias' => 0]);

    $this->artisan('analista:podar-eventos')->assertSuccessful();

    expect(AssistentePedido::whereKey($velho->id)->exists())->toBeFalse()
        ->and(AssistentePedido::whereKey($novo->id)->exists())->toBeTrue();
});

it('lista pedidos agrupados por intencao somente para admin', function () {
    $conversa = corpusConversa();
    $r = app(RegistrarPedido::class);
    $r->registrar($conversa, 'consulta a empresa 11.222.333/0001-44', ['intencao' => 'idoneidade', 'lacunas' => ['sem_ferramenta']]);
    $r->registrar($conversa, 'outra empresa', ['intencao' => 'idoneidade', 'lacunas' => ['sem_ferramenta'], 'converteu' => true]);
    $r->registrar($conversa, 'calcula meu custo', ['intencao' => 'calculo_custo', 'converteu' => true]);

    $comum = User::factory()->create(['is_admin' => false]);
    $this->actingAs($comum)->get('/app/admin/assistente/pedidos')->assertForbidden();

    $admin = User::factory()->create(['is_admin' => true]);
    // A conversa do fixture é de admin (piloto): por padrão a tela só conta clientes, então inclui a equipe.
    $resposta = $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'clara-pedidos', 'equipe' => 1]))->assertOk();
    $resposta->assertSee('idoneidade')->assertSee('calculo_custo')
        ->assertSee('consulta a empresa [CNPJ]')->assertDontSee('11.222.333')
        ->assertSee('sem_ferramenta');
});

it('pedido de diligência de sócio resolve pela pauta, com patrimônio e crédito', function () {
    $this->seed(Database\Seeders\ConsultaPerguntaSeeder::class);
    Http::fake(['*/responses' => Http::sequence()
        ->push(corpusTexto('', [corpusChamada('roteiro_consulta', ['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => ''])]))
        ->push(corpusTexto('Comece por quem ele é, empresas, imóveis e crédito. Em que estado ele mora?'))]);
    $ator = corpusAtor();
    $contexto = new App\Services\Assistente\ContextoTurno($ator, $ator, corpusConversa());

    $r = app(App\Services\Assistente\ConversaAssistente::class)->responder($contexto,
        'To cogitando botar um cara de sócio na minha empresa e queria dar uma vasculhada na vida dele só que não sei o que consultar pra isso.');
    $roteiro = collect($r['resultados'])->firstWhere('ferramenta', 'roteiro_consulta')['resultado'];

    expect(collect($roteiro['perguntas'])->pluck('pergunta'))
        ->toContain('empresas_do_socio', 'imoveis_no_nome', 'como_paga', 'capacidade_de_pagar')
        ->and(collect($r['resultados'])->pluck('ferramenta')->all())->not->toContain('catalogo_fontes');
});
