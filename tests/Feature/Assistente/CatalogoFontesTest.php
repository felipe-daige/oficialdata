<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Assistente\ClassificarTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function catDono(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function catRequest(User $user): Request
{
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('cat-test');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function catChamar(string $ferramenta, array $args, ?User $user = null): array
{
    return app(FerramentasAssistente::class)->executar($ferramenta, $args, catRequest($user ?? catDono()));
}

beforeEach(function () {
    config(['cache.default' => 'array']);
    // Catálogo é leitura de config + registry: nenhuma origem externa pode ser tocada aqui.
    Http::preventStrayRequests();
});

/**
 * Catálogo de mentira com os três estados que importam. Sem isto o teste do `em_breve` não teria
 * dente nenhum: a produção hoje tem ZERO fonte nesse estado, então a asserção passaria mesmo com o
 * filtro removido.
 */
function catComCatalogo(array $fontes): void
{
    $falso = new class(app(App\Services\Consultas\FonteRegistry::class)) extends App\Services\Advocacia\CatalogoFontesAvulsas
    {
        public array $resposta = [];

        public function grupos(?string $tipoPessoa = null, ?int $userId = null, bool $comReservas = false): array
        {
            return $this->resposta;
        }
    };
    $falso->resposta = ['teste' => ['label' => 'Grupo de teste', 'fontes' => $fontes]];
    app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $falso);
}

it('panorama conta os três estados e só dá exemplo do que entrega agora', function () {
    catComCatalogo([
        ['chave' => 'a', 'nome' => 'Entrega agora', 'estado' => 'disponivel', 'preco' => 1.5],
        ['chave' => 'b', 'nome' => 'Sem integracao', 'estado' => 'em_breve', 'preco' => 0.0],
        ['chave' => 'c', 'nome' => 'Origem parada', 'estado' => 'indisponivel', 'preco' => 2.0],
        ['chave' => 'd', 'nome' => 'Fora de venda', 'estado' => 'manutencao', 'preco' => 2.0],
    ]);

    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PJ', 'grupo' => '']);

    expect($saida['totais'])->toBe(['disponivel' => 1, 'sem_entregar_agora' => 2, 'em_breve' => 1])
        // 🔴 Exemplo é vitrine: fonte sem integração ou com origem parada não pode aparecer ali.
        ->and($saida['grupos'][0]['exemplos'])->toBe(['Entrega agora'])
        ->and($saida['grupos'][0]['disponivel'])->toBe(1)
        ->and($saida['grupos'][0]['em_breve'])->toBe(1);
});

it('panorama real da produção cabe no turno e nomeia os 12 grupos', function () {
    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PJ', 'grupo' => '']);

    expect($saida['tipo'])->toBe('catalogo_fontes')
        ->and($saida['tipo_pessoa'])->toBe('PJ')
        ->and($saida['grupos'])->toBeArray()->not->toBeEmpty()
        ->and($saida['totais'])->toHaveKeys(['disponivel', 'sem_entregar_agora', 'em_breve']);

    foreach ($saida['grupos'] as $grupo) {
        expect($grupo)->toHaveKeys(['grupo', 'label', 'disponivel', 'sem_entregar_agora', 'em_breve', 'exemplos'])
            ->and($grupo['exemplos'])->toBeArray()
            // Teto de 5 por grupo: o panorama inteiro chegava a 35 KB por chamada.
            ->and(count($grupo['exemplos']))->toBeLessThanOrEqual(5);
    }

    // Resultado de ferramenta volta como contexto PAGO em toda rodada seguinte do turno.
    expect(strlen(json_encode($saida, JSON_UNESCAPED_UNICODE)))->toBeLessThan(6000);
});

it('grupo grande corta pelo teto e mantém na frente o que entrega', function () {
    $fontes = [];
    for ($i = 0; $i < 45; $i++) {
        // Paradas primeiro na ENTRADA: só a ordenação do serviço pode trazer as boas para a frente.
        $fontes[] = ['chave' => 'parada'.$i, 'nome' => 'Parada '.$i, 'estado' => 'indisponivel', 'preco' => 1.0];
    }
    $fontes[] = ['chave' => 'boa', 'nome' => 'Entrega agora', 'estado' => 'disponivel', 'preco' => 1.0];
    catComCatalogo($fontes);

    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PJ', 'grupo' => 'teste']);

    expect($saida['fontes_no_grupo'])->toBe(46)
        ->and($saida['omitidas'])->toBe(6)
        ->and($saida['fontes'])->toHaveCount(40)
        ->and($saida['fontes'][0]['chave'])->toBe('boa')
        ->and($saida['orientacao'])->toContain('não couberam')
        // 🔴 O que a TELA mostra nao pode carregar ordem ao modelo: foi o bug relatado em 09/11,
        // quando "So ofereca fonte com estado disponivel" apareceu como mensagem ao usuario.
        ->and($saida['observacao'])->toBe('Nada foi consultado nem cobrado.');
});

it('detalhe de um grupo entrega requisito do alvo e o motivo de não vender', function () {
    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'pessoa_fisica']);

    expect($saida['grupo'])->toBe('pessoa_fisica')
        ->and($saida['fontes'])->toBeArray()->not->toBeEmpty();

    foreach ($saida['fontes'] as $fonte) {
        expect($fonte)->toHaveKeys(['chave', 'nome', 'estado', 'estado_label', 'preco']);
        // Fonte em manutenção tem de dizer POR QUE, senão o assistente inventa o motivo.
        if (($fonte['estado'] ?? '') === 'manutencao' && isset($fonte['motivo_manutencao'])) {
            expect($fonte['motivo_manutencao'])->not->toBe('');
        }
    }
});

it('grupo inexistente devolve os grupos válidos em vez de erro cego', function () {
    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PJ', 'grupo' => 'nao_existe']);

    // 20/11/2026: nos turnos #95–#101 o modelo recebeu o erro e DESISTIU ("não identifiquei a fonte").
    // Sem orientação o erro é beco: ela manda chamar de novo na mesma resposta com um grupo válido.
    expect($saida['erro'])->toContain('Grupo inexistente')
        ->and($saida['grupos_validos'])->toBeArray()->not->toBeEmpty()
        ->and($saida['orientacao'] ?? '')->toContain('grupos_validos');
});

it('fonte pedida pelo nome abre o grupo DELA quando o modelo erra o grupo', function () {
    // 20/11/2026: "consultar a CNDT" saiu com grupo inventado ("trabalhista"), o servidor devolveu erro
    // e o cartão pintou "0 fontes entregam agora". A CNDT mora em `fiscal`: o destaque decide o grupo.
    $falso = new class(app(App\Services\Consultas\FonteRegistry::class)) extends App\Services\Advocacia\CatalogoFontesAvulsas
    {
        public function grupos(?string $tipoPessoa = null, ?int $userId = null, bool $comReservas = false): array
        {
            return ['judicial' => ['label' => 'Judicial', 'fontes' => [['chave' => 'stj', 'nome' => 'STJ', 'estado' => 'disponivel', 'preco' => 1.0]]],
                'fiscal' => ['label' => 'Fiscal', 'fontes' => [['chave' => 'cnd', 'nome' => 'CND', 'estado' => 'disponivel', 'preco' => 1.0],
                    ['chave' => 'cndt', 'nome' => 'CNDT', 'estado' => 'disponivel', 'preco' => 1.0]]]];
        }
    };
    app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $falso);

    $inventado = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'trabalhista', 'uf' => '', 'destaque' => ['cndt']]);
    $errado = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'judicial', 'uf' => '', 'destaque' => ['cndt']]);

    expect($inventado)->not->toHaveKey('erro')
        ->and($inventado['grupo'])->toBe('fiscal')
        ->and($inventado['fontes'][0]['chave'])->toBe('cndt')
        ->and($inventado['fontes'][0]['marcada'] ?? false)->toBeTrue()
        ->and($errado['grupo'])->toBe('fiscal');

    // A chave é minúscula, mas o modelo escreve como a pessoa falou ("CNDT"): a comparação era estrita.
    $maiuscula = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'judicial', 'uf' => '', 'destaque' => ['CNDT']]);

    expect($maiuscula['grupo'])->toBe('fiscal')
        ->and($maiuscula['fontes'][0]['chave'])->toBe('cndt')
        ->and($maiuscula['fontes'][0]['marcada'] ?? false)->toBeTrue();
});

it('tipo de pessoa fora de PF/PJ é recusado na validação', function () {
    catChamar('catalogo_fontes', ['tipo_pessoa' => 'XX', 'grupo' => '']);
})->throws(ValidationException::class);

it('tipo de pessoa aceita minúscula sem virar erro de validação', function () {
    expect(catChamar('catalogo_fontes', ['tipo_pessoa' => 'pf', 'grupo' => ''])['tipo_pessoa'])->toBe('PF');
});

it('buscar alvo acha por dígitos do documento mesmo gravado com máscara', function () {
    $dono = catDono();
    Cliente::create(['user_id' => $dono->id, 'documento' => '12.345.678/0001-95',
        'nome' => 'Sócio Futuro Ltda', 'tipo_pessoa' => 'PJ']);

    $saida = catChamar('buscar_alvo', ['busca' => '12345678000195']);

    expect($saida['alvos'])->toHaveCount(1)
        ->and($saida['alvos'][0]['tipo'])->toBe('cliente')
        ->and($saida['alvos'][0]['nome'])->toBe('Sócio Futuro Ltda')
        ->and($saida['alvos'][0]['tipo_pessoa'])->toBe('PJ');
});

it('buscar alvo deduz PF pelo documento quando o cadastro não tem rótulo', function () {
    $dono = catDono();
    // `participantes.cliente_id` e NOT NULL: participante existe sempre sob um cliente.
    $cliente = Cliente::create(['user_id' => $dono->id, 'documento' => '12345678000195',
        'nome' => 'Carteira do Escritorio', 'tipo_pessoa' => 'PJ']);
    Participante::create(['user_id' => $dono->id, 'cliente_id' => $cliente->id,
        'documento' => '52998224725', 'razao_social' => 'Maria Candidata a Sócia']);

    $saida = catChamar('buscar_alvo', ['busca' => 'Candidata a Sócia']);

    expect($saida['alvos'])->toHaveCount(1)
        ->and($saida['alvos'][0]['tipo'])->toBe('participante')
        ->and($saida['alvos'][0]['tipo_pessoa'])->toBe('PF');
});

it('buscar alvo nunca devolve alvo de outra conta', function () {
    $dono = catDono();
    $outra = User::factory()->create();
    Cliente::create(['user_id' => $outra->id, 'documento' => '98765432000110',
        'nome' => 'Empresa Alheia', 'tipo_pessoa' => 'PJ']);

    $saida = catChamar('buscar_alvo', ['busca' => 'Empresa Alheia'], $dono);

    expect($saida['alvos'])->toBe([])
        ->and($saida['conclusao'])->toContain('Nenhum cliente ou participante');
});

it('tela atrás de gate fechado não vira botão', function () {
    config(['busca_bens.publica' => false]);
    $dono = catDono();
    $dono->forceFill(['is_admin' => false])->save();
    // Cliente comum só conversa com a Clara se a conta estiver na lista de piloto (18/11/2026).
    App\Models\Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta teste'])
        ->forceFill(['assistente_liberado_em' => now()])->save();
    $dono->unsetRelation('ownedAccount');

    $saida = catChamar('abrir_tela', ['tela' => 'investigacao'], $dono);

    expect($saida['indisponivel'] ?? false)->toBeTrue()
        ->and($saida)->not->toHaveKey('url');
});

it('tela sem gate continua devolvendo o botão', function () {
    $saida = catChamar('abrir_tela', ['tela' => 'consultas']);

    expect($saida['url'])->toBe('/app/consultas')
        ->and($saida['indisponivel'] ?? false)->toBeFalse();
});

it('turno que só leu o catálogo conta como entrega, não como lacuna', function () {
    $dados = ClassificarTurno::dados(['resultados' => [
        ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes']],
    ]], 1200);

    expect($dados['intencao'])->toBe('catalogo_fontes')
        ->and($dados['converteu'])->toBeTrue()
        ->and($dados['lacunas'])->not->toContain('sem_ferramenta');
});

it('prompt declara a consulta de terceiro como produto e proíbe a recusa moral', function () {
    $r = new ReflectionClass(\App\Services\Assistente\ConversaAssistente::class);
    $instrucoes = $r->getConstant('INSTRUCOES');

    expect($instrucoes)->toContain('catalogo_fontes')
        ->and($instrucoes)->toContain('atividade lícita')
        ->and($instrucoes)->toContain('não faça ressalva moral')
        ->and($instrucoes)->toContain('NUNCA é motivo para recusar o pedido inteiro');
});

it('nenhum texto de tela carrega ordem ao modelo', function () {
    $proibidas = ['Só ofereça', 'diga isso', 'Não repita', 'não repita', 'Chame de novo',
        'Diga isso', 'nunca pelo chat', 'Não descreva'];
    $saidas = [
        catChamar('catalogo_fontes', ['tipo_pessoa' => 'PJ', 'grupo' => '']),
        catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'pessoa_fisica']),
        catChamar('buscar_alvo', ['busca' => 'nada que exista']),
        catChamar('abrir_tela', ['tela' => 'consultas']),
    ];

    foreach ($saidas as $saida) {
        foreach ($proibidas as $frase) {
            expect((string) ($saida['observacao'] ?? ''))->not->toContain($frase);
        }
    }
});

it('a orientação chega ao modelo e NÃO chega à tela', function () {
    config(['services.openai.key' => 'fake-test-key', 'services.openai.base_url' => 'https://api.openai.com/v1']);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [[
            'type' => 'function_call', 'call_id' => 'c1', 'name' => 'catalogo_fontes',
            'arguments' => '{"tipo_pessoa":"PJ","grupo":""}',
        ]]], 200)
        ->push(['status' => 'completed', 'output' => [
            ['content' => [['type' => 'output_text', 'text' => 'pronto']]],
        ]], 200),
    ]);

    $resposta = app(ConversaAssistente::class)->responder(catRequest(catDono()), 'o que consulto para avaliar um sócio');

    // A TELA recebe o resultado sem a ordem ao modelo.
    expect($resposta['resultados'][0]['resultado'])->not->toHaveKey('orientacao')
        ->and($resposta['resultados'][0]['resultado'])->toHaveKey('grupos');

    // O MODELO recebe a ordem: tirá-la dos dois lados deixaria o assistente sem a regra.
    Http::assertSent(function ($req) {
        foreach ((array) ($req['input'] ?? []) as $item) {
            if (($item['type'] ?? '') === 'function_call_output' && str_contains((string) $item['output'], 'orientacao')) {
                return true;
            }
        }

        return false;
    });
});

it('UF recorta o grupo: fonte de outro estado sai da tela e entra na contagem', function () {
    catComCatalogo([
        ['chave' => 'nacional', 'nome' => 'Vale em todo o país', 'estado' => 'disponivel', 'preco' => 1.0],
        ['chave' => 'sp', 'nome' => 'Tribunal de SP', 'estado' => 'disponivel', 'preco' => 1.0, 'uf_escopo' => ['SP']],
        ['chave' => 'go', 'nome' => 'Tribunal de GO', 'estado' => 'disponivel', 'preco' => 1.0, 'uf_escopo' => ['GO']],
    ]);

    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'teste', 'uf' => 'SP']);

    expect($saida['uf'])->toBe('SP')
        ->and(array_column($saida['fontes'], 'chave'))->toBe(['nacional', 'sp'])
        ->and($saida['fontes_no_grupo'])->toBe(2)
        ->and($saida['outros_estados'])->toBe(1)
        // Com o estado dito, não há mais o que perguntar.
        ->and($saida)->not->toHaveKey('depende_da_uf')
        ->and($saida['orientacao'])->toContain('outros estados');
});

it('sem UF o grupo põe a cobertura nacional na frente e diz quantas dependem do estado', function () {
    catComCatalogo([
        ['chave' => 'sp', 'nome' => 'Tribunal de SP', 'estado' => 'disponivel', 'preco' => 1.0, 'uf_escopo' => ['SP']],
        ['chave' => 'nacional', 'nome' => 'Vale em todo o país', 'estado' => 'disponivel', 'preco' => 1.0],
        ['chave' => 'parada', 'nome' => 'Origem parada', 'estado' => 'indisponivel', 'preco' => 1.0],
    ]);

    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'teste', 'uf' => '']);

    // 🔴 Nacional primeiro: é o que se recomenda ANTES de saber onde o alvo vive, e foi a
    // reclamação de 09/11/2026 — a primeira resposta despejava tribunal de estado nenhum.
    expect(array_column($saida['fontes'], 'chave'))->toBe(['nacional', 'sp', 'parada'])
        ->and($saida['depende_da_uf'])->toBe(1)
        ->and($saida)->not->toHaveKey('uf')
        ->and($saida['orientacao'])->toContain('PERGUNTE')
        // A fonte com recorte DIZ quais estados: sem isto o modelo a oferece para qualquer alvo.
        ->and($saida['fontes'][1]['uf_escopo'])->toBe(['SP'])
        ->and($saida['fontes'][0])->not->toHaveKey('uf_escopo');
});

it('panorama com UF recorta a contagem e a conclusão nomeia o recorte', function () {
    catComCatalogo([
        ['chave' => 'nacional', 'nome' => 'Vale em todo o país', 'estado' => 'disponivel', 'preco' => 1.0],
        ['chave' => 'sp', 'nome' => 'Tribunal de SP', 'estado' => 'disponivel', 'preco' => 1.0, 'uf_escopo' => ['SP']],
        ['chave' => 'go', 'nome' => 'Tribunal de GO', 'estado' => 'disponivel', 'preco' => 1.0, 'uf_escopo' => ['GO']],
    ]);

    $comUf = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => '', 'uf' => 'SP']);
    $semUf = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => '', 'uf' => '']);

    expect($comUf['totais']['disponivel'])->toBe(2)
        ->and($comUf['grupos'][0]['outros_estados'])->toBe(1)
        ->and($comUf['conclusao'])->toContain('recorte SP')
        ->and($semUf['totais']['disponivel'])->toBe(3)
        ->and($semUf['depende_da_uf'])->toBe(2)
        ->and($semUf['grupos'][0]['depende_da_uf'])->toBe(2)
        // Exemplo é o que o modelo lê para escolher: nacional primeiro, estadual depois.
        ->and($semUf['grupos'][0]['exemplos'][0])->toBe('Vale em todo o país')
        ->and($semUf['orientacao'])->toContain('cobertura nacional');
});

it('UF minúscula vale e UF inexistente é recusada antes de montar o catálogo', function () {
    expect(catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => '', 'uf' => 'sp'])['uf'])->toBe('SP');

    catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => '', 'uf' => 'XX']);
})->throws(ValidationException::class);

it('certidões judiciais de PF encolhem de verdade quando o alvo é de São Paulo', function () {
    $sem = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'judicial', 'uf' => '']);
    $com = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'judicial', 'uf' => 'SP']);

    // O grupo real tem 89 fontes e 68 entregam: sem recorte, 42 são de tribunais que não julgam o
    // alvo. A asserção é relativa de propósito — o catálogo cresce toda semana.
    expect($com['fontes_no_grupo'])->toBeLessThan($sem['fontes_no_grupo'])
        ->and($com['outros_estados'])->toBeGreaterThan(10)
        ->and($sem['depende_da_uf'])->toBeGreaterThan(10);

    foreach ($com['fontes'] as $fonte) {
        if (isset($fonte['uf_escopo'])) {
            expect($fonte['uf_escopo'])->toContain('SP');
        }
    }
});

it('cartão já na tela não é pintado de novo e o modelo recebe o motivo', function () {
    config(['services.openai.key' => 'fake-test-key', 'services.openai.base_url' => 'https://api.openai.com/v1']);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    $historico = app(App\Services\Assistente\HistoricoConversa::class);
    $conversa = $historico->abrir(catDono());
    $historico->registrarUsuario($conversa, 'o que consulto para avaliar um sócio');
    $historico->registrarAssistente($conversa, 'veja o panorama', [['ferramenta' => 'catalogo_fontes',
        'resultado' => ['tipo' => 'catalogo_fontes', 'tipo_pessoa' => 'PF', 'grupos' => []]]]);

    expect($historico->cartoesCatalogo($conversa))->toBe(['PF::']);

    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [[
            'type' => 'function_call', 'call_id' => 'c1', 'name' => 'catalogo_fontes',
            'arguments' => '{"tipo_pessoa":"PF","grupo":"","uf":""}',
        ]]], 200)
        ->push(['status' => 'completed', 'output' => [
            ['content' => [['type' => 'output_text', 'text' => 'Em que estado ele mora?']]],
        ]], 200),
    ]);

    $resposta = app(ConversaAssistente::class)->responder(catRequest(catDono()), 'é de São Paulo');

    // 🔴 Nenhum cartão repetido na tela: era isto que devolvia o catálogo inteiro pela segunda vez.
    expect($resposta['resultados'])->toBe([])
        ->and($resposta['mensagem'])->toBe('Em que estado ele mora?');

    $pedidos = Http::recorded();
    expect($pedidos[0][0]['instructions'])->toContain('Já na tela')
        ->and(json_encode($pedidos[1][0]['input'], JSON_UNESCAPED_UNICODE))->toContain('já está na tela');
});

it('prompt manda recomendar cobertura nacional e perguntar o estado antes de abrir grupo estadual', function () {
    $instrucoes = (new ReflectionClass(ConversaAssistente::class))->getConstant('INSTRUCOES');

    expect($instrucoes)->toContain('cobertura NACIONAL')
        ->and($instrucoes)->toContain('em que estado o alvo mora')
        ->and($instrucoes)->toContain('nunca devolva o catálogo inteiro')
        ->and($instrucoes)->toContain('Já na tela');
});

it('buscar alvo casa por palavra: o nome do meio não esconde quem está no acervo', function () {
    $dono = catDono();
    Cliente::create(['user_id' => $dono->id, 'documento' => '52998224725',
        'nome' => 'FELÍPE DEVECCHI DAIGEZ', 'tipo_pessoa' => 'PF']);
    Cliente::create(['user_id' => $dono->id, 'documento' => '11144477735',
        'nome' => 'SAMIRA DEVECCHI DAIGEZ', 'tipo_pessoa' => 'PF']);

    $um = catChamar('buscar_alvo', ['busca' => 'Felipe Daigez']);
    $dois = catChamar('buscar_alvo', ['busca' => 'daigez']);

    expect(array_column($um['alvos'], 'nome'))->toBe(['FELÍPE DEVECCHI DAIGEZ'])
        ->and($um['orientacao'])->toContain('já vem escolhido')
        ->and($dois['alvos'])->toHaveCount(2)
        ->and($dois['orientacao'])->toContain('escolher o alvo no cartão');
});

it('buscar alvo de letras soltas não devolve o acervo inteiro', function () {
    $dono = catDono();
    Cliente::create(['user_id' => $dono->id, 'documento' => '52998224725',
        'nome' => 'Qualquer Pessoa', 'tipo_pessoa' => 'PF']);

    expect(catChamar('buscar_alvo', ['busca' => 'x y z'])['alvos'])->toBe([]);
});

it('fonte pedida pelo nome vem primeiro e marcada; parada nunca vem marcada', function () {
    catComCatalogo([
        ['chave' => 'cnd', 'nome' => 'CND', 'estado' => 'disponivel', 'preco' => 1.0],
        ['chave' => 'crf', 'nome' => 'CRF', 'estado' => 'disponivel', 'preco' => 1.0],
        ['chave' => 'cndt', 'nome' => 'CNDT', 'estado' => 'disponivel', 'preco' => 1.0],
        ['chave' => 'rfs', 'nome' => 'RFS', 'estado' => 'indisponivel', 'preco' => 1.0],
    ]);

    $saida = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'teste', 'uf' => '', 'destaque' => ['cndt', 'rfs']]);
    $sem = catChamar('catalogo_fontes', ['tipo_pessoa' => 'PF', 'grupo' => 'teste', 'uf' => '', 'destaque' => []]);

    expect($saida['fontes'][0]['chave'])->toBe('cndt')
        ->and($saida['fontes'][0]['marcada'] ?? false)->toBeTrue()
        ->and($saida['fontes'][0]['destaque'] ?? false)->toBeTrue()
        ->and($saida['fontes'][1]['chave'])->toBe('rfs')
        ->and($saida['fontes'][1])->not->toHaveKey('marcada')
        ->and(array_filter(array_column($sem['fontes'], 'marcada')))->toBe([]);
});

it('panorama sai da tela quando o mesmo turno abriu um grupo; sozinho, fica', function () {
    $panorama = ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes', 'grupos' => []]];
    $grupo = ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes', 'grupo' => 'fiscal', 'fontes' => []]];
    $alvos = ['ferramenta' => 'buscar_alvo', 'resultado' => ['tipo' => 'alvos', 'alvos' => []]];

    expect(ConversaAssistente::semCartoesRedundantes([$panorama, $alvos, $grupo]))->toBe([$alvos, $grupo])
        ->and(ConversaAssistente::semCartoesRedundantes([$panorama, $alvos]))->toBe([$panorama, $alvos]);
});

it('consulta pronta no mesmo turno tira da tela o catálogo e os alvos que levaram a ela', function () {
    // 20/11/2026 (#103): "consultar a CNDT" pintou alvos + grupo fiscal com cesta + consulta pronta. Eram
    // dois "Consultar" para o mesmo pedido, e o da cesta criava um segundo cartão pronto no fim do log.
    $alvos = ['ferramenta' => 'buscar_alvo', 'resultado' => ['tipo' => 'alvos', 'alvos' => [['id' => 512]]]];
    $grupo = ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes', 'grupo' => 'fiscal', 'fontes' => []]];
    $erro = ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes', 'erro' => 'Grupo inexistente para este tipo de pessoa.']];
    $pronta = ['ferramenta' => 'preparar_consulta', 'resultado' => ['tipo' => 'cesta_consulta', 'estado' => 'pronta']];
    $faltaAlvo = ['ferramenta' => 'preparar_consulta', 'resultado' => ['tipo' => 'cesta_consulta', 'estado' => 'falta_alvo']];

    expect(ConversaAssistente::semCartoesRedundantes([$alvos, $erro, $grupo, $pronta]))->toBe([$pronta])
        // Sem alvo resolvido, a lista de alvos é a escolha que falta: fica.
        ->and(ConversaAssistente::semCartoesRedundantes([$alvos, $grupo, $faltaAlvo]))->toBe([$alvos, $grupo, $faltaAlvo]);
});
