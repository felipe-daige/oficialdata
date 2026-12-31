<?php

use App\Models\ConsultaPauta;
use App\Models\ConsultaPautaPergunta;
use App\Models\User;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function roteiroRequest(): Request
{
    $user = User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('roteiro-test');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function roteiroChamar(array $args): array
{
    return app(FerramentasAssistente::class)->executar('roteiro_consulta', $args, roteiroRequest());
}

beforeEach(function () {
    // Skynet, robôs e revendas prontos como em produção: o phpunit os trava desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
    ligarRevendasTeste();
    $this->seed(ConsultaPerguntaSeeder::class);
});

it('devolve o roteiro da intenção cruzando grupos, com o que depende do estado', function () {
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => '']);

    expect(collect($r['perguntas'])->pluck('pergunta'))
        ->toContain('quem_e', 'empresas_do_socio', 'imoveis_no_nome', 'como_paga', 'capacidade_de_pagar')
        ->and($r['pendente_de_uf'])->not->toBeEmpty()
        ->and($r['observacao'])->toContain('Nada foi consultado')
        ->and($r['orientacao'])->toContain('PERGUNTE em que estado')
        ->and($r['orientacao'])->not->toContain('sem preço e sem botão');
});

it('sem o estado, o turno é só a pergunta da UF; com ele, nomes e clique de consultar', function () {
    $semUf = (string) roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PJ', 'uf' => ''])['orientacao'];
    $comUf = (string) roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PJ', 'uf' => 'SP'])['orientacao'];

    // Turno real de 12/11/2026 (clique em "Futuro sócio"): sem a UF o texto listava fontes, indisponíveis,
    // não aplicáveis e relatório, e mandava clicar em consultar junto da pergunta do estado.
    expect($semUf)->toContain('PERGUNTE em que estado')
        ->and($semUf)->toContain('Sem nome de fonte')
        ->and($semUf)->toContain('"Futuro sócio"')
        ->and($semUf)->not->toContain('cite PELO NOME')
        ->and($semUf)->not->toContain('clicar em consultar')
        ->and($comUf)->toContain('cite PELO NOME')
        ->and($comUf)->toContain('clicar em consultar')
        ->and($comUf)->not->toContain('PERGUNTE');
});

it('os exemplos de fonte só trazem o que entrega para aquele tipo de alvo, cada um com o estado', function () {
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'SP']);
    $exemplos = collect($r['perguntas'])->flatMap(fn ($p) => $p['fontes']);

    // O pedido real de 09/11/2026 era um CPF, e saíam `cadastro` (cadastral de CNPJ),
    // `credito_score_pj`, `certidao_tcu` (não existe para PF) e `cenprot_sp_protestos` (retirada).
    expect($exemplos)->not->toBeEmpty()
        ->and($exemplos->pluck('chave')->all())->not->toContain('cadastro')
        ->and($exemplos->pluck('chave')->all())->not->toContain('credito_score_pj')
        ->and($exemplos->pluck('chave')->all())->not->toContain('certidao_tcu')
        ->and($exemplos->pluck('chave')->all())->not->toContain('cenprot_sp_protestos');

    foreach ($exemplos as $f) {
        // Linha da VITRINE: é o nome e o preço que a tela desenha e que o modelo cita.
        expect($f)->toHaveKeys(['chave', 'nome', 'estado', 'preco'])
            ->and($f['nome'])->not->toBe($f['chave'])
            ->and($f['estado'])->toBeIn(['disponivel', 'orcamento']);
    }
    foreach ($r['perguntas'] as $p) {
        expect(count($p['fontes']))->toBeLessThanOrEqual(5);
    }
    // Nenhuma fonte se repete entre perguntas: duas caixas da mesma fonte confundem a cesta.
    expect($exemplos->pluck('chave')->duplicates()->all())->toBe([]);
});

it('com a UF resolve a pergunta do estado e nada fica pendente', function () {
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'sp']);

    expect(collect($r['perguntas'])->pluck('pergunta'))->toContain('processos_tjsp')
        ->and($r['pendente_de_uf'])->toBe([])
        ->and($r['uf'])->toBe('SP');
});

it('limita as fontes de exemplo por pergunta e a quantidade de perguntas', function () {
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'SP']);

    foreach ($r['perguntas'] as $p) {
        expect(count($p['fontes']))->toBeLessThanOrEqual(5);
    }
    expect(count($r['perguntas']))->toBeLessThanOrEqual(20)
        ->and(collect($r['perguntas'])->sum(fn ($p) => count($p['fontes'])))->toBeLessThanOrEqual(40);
});

/*
 * 🔴 `fontes_entregam` é o número que a tela usa para dizer "e outras N" — e ele não tinha asserção
 * que pudesse falhar. A antiga comparava `fontes_entregam >= count(fontes)`, verdade por
 * construção: `fontes` nasce do mesmo `$entregam`, sempre cortado para baixo pelo teto de 5 por
 * pergunta, pelo teto de 40 do roteiro e pela deduplicação entre perguntas. Passaria com o campo
 * errado, com o campo zerado e até com o campo contando outra coisa.
 *
 * O que prende aqui é a IDENTIDADE na primeira pergunta e o CORTE declarado:
 *
 *   1. Na primeira pergunta nada foi visto antes, então `ja_acima` não existe e o único corte
 *      possível é o teto: `count(fontes) === min(5, fontes_entregam)`, exato.
 *   2. Existe pergunta em que a DEDUPE cortou (`ja_acima > 0`) — e ali a conta fecha exata:
 *      `mostradas + ja_acima === fontes_entregam`. É esta linha que mata a troca de significado:
 *      medido em 2026-11-11, "onde_esta" mostra 3 de 4 porque 1 já apareceu em "quem_e"; se o campo
 *      passasse a contar as MOSTRADAS, daria 3 e o teste cai.
 *   3. Em toda pergunta que NÃO bateu o teto de 5, a identidade vale; batendo o teto, `fontes_entregam`
 *      tem de ser ao menos 5. (Hoje nenhuma bate: a maior entrega 4 — a parte do teto fica escrita
 *      para quando o catálogo crescer.)
 */
it('fontes_entregam conta o que ENTREGA, não o que a tela mostra', function () {
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'SP']);
    $primeira = $r['perguntas'][0];

    expect($primeira)->not->toHaveKey('ja_acima')
        ->and(count($primeira['fontes']))->toBe(min(5, $primeira['fontes_entregam']));

    $deduplicada = collect($r['perguntas'])->first(fn ($p) => ($p['ja_acima'] ?? 0) > 0);
    expect($deduplicada)->not->toBeNull()
        ->and(count($deduplicada['fontes']) + $deduplicada['ja_acima'])->toBe($deduplicada['fontes_entregam']);

    foreach ($r['perguntas'] as $p) {
        count($p['fontes']) < 5
            ? expect(count($p['fontes']) + ($p['ja_acima'] ?? 0))->toBe($p['fontes_entregam'])
            : expect($p['fontes_entregam'])->toBeGreaterThanOrEqual(5);
    }
});

it('mantém os três estados separados, cada um com a sua frase', function () {
    // Com a UF dita: sem ela o turno é só a pergunta do estado, e as frases dos estados ficam para depois.
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PJ', 'uf' => 'SP']);

    expect($r)->toHaveKeys(['perguntas', 'sem_entrega', 'nao_se_aplica', 'pendente_de_uf'])
        ->and(collect($r['nao_se_aplica'])->pluck('pergunta'))->toContain('empresas_do_socio')
        ->and(collect($r['perguntas'])->pluck('pergunta'))->not->toContain('empresas_do_socio')
        ->and($r['orientacao'])->toContain('não se aplica')->toContain('depende do estado')
        // Não aplicável fica no cartão: no texto só se perguntarem (turno real de 12/11/2026).
        ->and($r['orientacao'])->toContain('nao_se_aplica = NÃO mencione no texto');
});

it('lista as pautas quando nenhuma foi escolhida', function () {
    $r = roteiroChamar(['pauta' => '', 'tipo_pessoa' => 'PF', 'uf' => '']);

    expect(collect($r['pautas'])->pluck('chave'))->toContain('socio_futuro', 'execucao');
});

it('recusa pauta inexistente dizendo quais existem', function () {
    $r = roteiroChamar(['pauta' => 'nao_existe', 'tipo_pessoa' => 'PF', 'uf' => '']);

    expect($r['erro'])->not->toBeNull()->and($r['pautas_validas'])->toContain('socio_futuro');
});

it('UF inventada pelo modelo vira erro de validação, nunca 500', function () {
    roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'ZZ']);
})->throws(ValidationException::class);

function roteiroSaida(array $chamadas): array
{
    return ['status' => 'completed', 'output' => array_map(fn ($a) => ['type' => 'function_call',
        'call_id' => 'r-'.md5(json_encode($a)), 'name' => 'roteiro_consulta', 'arguments' => json_encode($a)], $chamadas)];
}

it('recusa o mesmo roteiro repetido sem executar, e deixa passar o mesmo com UF preenchida', function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    $ator = User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    $ctx = new ContextoTurno($ator, $ator, app(HistoricoConversa::class)->abrir($ator));
    $sem = ['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => ''];

    $fim = ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]];
    Http::fake(['*/responses' => Http::sequence()
        ->push(roteiroSaida([$sem]))->push($fim)
        ->push(roteiroSaida([$sem, [...$sem, 'uf' => 'SP']]))->push($fim)]);
    $primeiro = app(ConversaAssistente::class)->responder($ctx, 'pedido');
    expect($primeiro['resultados'])->toHaveCount(1);

    // 2º turno da mesma conversa: o mesmo roteiro cai fora; com uf é outro cartão e passa.
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    $segundo = app(ConversaAssistente::class)->responder($ctx, 'e em SP');

    expect($segundo['resultados'])->toHaveCount(1)
        ->and($segundo['resultados'][0]['resultado']['uf'])->toBe('SP');
    Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'ja_na_tela')
        && str_contains((string) $req->body(), 'roteiro:socio_futuro:PF:'));
});

it('nem o prompt nem a orientação mandam abrir a pergunta: essa tela não existe para o cliente', function () {
    $prompt = (string) (new ReflectionClass(ConversaAssistente::class))->getConstant('INSTRUCOES');
    $orientacao = (string) roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'SP'])['orientacao'];

    foreach ([$prompt, $orientacao] as $texto) {
        expect($texto)->not->toContain('abre a pergunta')
            ->and($texto)->not->toContain('abrir a pergunta');
    }

    expect($prompt)->toContain('chame roteiro_consulta')
        ->and($prompt)->toContain('cite PELO NOME as 3 a 5 fontes mais fortes')
        ->and($prompt)->toContain('clicar em consultar')
        ->and($prompt)->not->toContain('é só o MAPA')
        // Teto subiu de 5411 para 6200 em 10 e 11/11/2026: entraram a consulta pelo chat (preparar_consulta)
        // e para 6700 em 12/11/2026: entrou o canal API (catalogo_apis / pedir_acesso_api).
        // e para 9000 em 18/11/2026 (decisão do Felipe): o prompt já estava em 8421 com roteiros e cálculos;
        // ~2,1 mil tokens custam ~R$ 0,001 por turno no gpt-6-luna, e enxugar exigiria turno pago de prova.
        // e a leitura/organização de pastas de processos.
        // O detalhe da ferramenta mora na descrição dela, não aqui; o teto segue prendendo o inchaço.
        ->and(mb_strlen($prompt))->toBeLessThan(9000)
        ->and($orientacao)->toContain('cite PELO NOME');
});

it('pauta longa corta em 12 por lista e conta o que omitiu, inclusive pendente_de_uf', function () {
    $p = ConsultaPauta::create(['chave' => 'teste_longa', 'rotulo' => 'L', 'texto' => 't', 'ordem' => 97, 'ativo' => true]);
    foreach (range(1, 14) as $i) {
        ConsultaPautaPergunta::create(['pauta_id' => $p->id, 'pergunta_chave' => 'sumida_'.$i, 'ordem' => $i]);
        ConsultaPautaPergunta::create(['pauta_id' => $p->id, 'pergunta_chave' => 'tribunal_'.$i.'_{uf}', 'ordem' => 20 + $i]);
    }

    $r = roteiroChamar(['pauta' => 'teste_longa', 'tipo_pessoa' => 'PF', 'uf' => '']);

    expect($r['sem_entrega'])->toHaveCount(12)
        ->and($r['pendente_de_uf'])->toHaveCount(12)
        ->and($r['omitidas'])->toEqual(['sem_entrega' => 2, 'pendente_de_uf' => 2])
        ->and($r['orientacao'])->toContain('não couberam');
});

it('o roteiro de futuro sócio NOMEIA as fontes que o dono do produto pediu, com preço e marcação', function () {
    // 10/11/2026: o cartão saiu só com rótulo de pergunta e "5 fontes entregam" — sem nome, sem preço,
    // sem caixa e sem botão. O que vende é o nome da fonte.
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => '']);
    $fontes = collect($r['perguntas'])->flatMap(fn ($p) => $p['fontes'])->keyBy('chave');

    expect($fontes->keys()->all())
        ->toContain('investigativa_cpf', 'participacao_societaria', 'renda_presumida', 'cadastro_quod', 'credito_score_pf');
    expect($fontes['investigativa_cpf']['nome'])->toContain('parentes')
        ->and($fontes['investigativa_cpf'])->toHaveKey('preco')
        ->and($fontes['investigativa_cpf']['marcada'] ?? false)->toBeTrue();
});

it('fonte cara aparece pelo nome mas NÃO vem marcada, e fonte de um estado não vem marcada sem a UF', function () {
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => '']);
    $fontes = collect($r['perguntas'])->flatMap(fn ($p) => $p['fontes'])->keyBy('chave');

    expect($fontes->has('pesquisa_previa_bens'))->toBeTrue()
        ->and($fontes['pesquisa_previa_bens']['marcada'] ?? false)->toBeFalse();
    foreach ($fontes as $f) {
        if (! empty($f['uf_escopo'])) {
            expect($f['marcada'] ?? false)->toBeFalse("{$f['chave']} é de um estado e veio marcada sem UF");
        }
    }
});

it('o schema da ferramenta só deixa o modelo mandar pauta que existe', function () {
    $c = new ReflectionClass(ConversaAssistente::class);
    $m = $c->getMethod('pautasValidas');
    $m->setAccessible(true);
    $validas = $m->invoke(app(ConversaAssistente::class));

    expect($validas)->toContain('', 'socio_futuro', 'execucao')
        ->and($validas)->not->toContain('futuro_socio');
});

it('a pauta de futuro sócio pergunta pela justiça antes de saber o estado', function () {
    // Sem o bloco judicial nacional, o roteiro sem UF não trazia NENHUMA busca judicial, e criminal não
    // entrava nem depois. Cada pergunta cai em exatamente uma das listas — nunca some.
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => '']);
    $todas = collect($r['perguntas'])->pluck('pergunta')
        ->merge(collect($r['sem_entrega'])->pluck('pergunta'))
        ->merge(collect($r['nao_se_aplica'])->pluck('pergunta'));

    expect($todas->all())->toContain('ficha_criminal', 'certidoes_trf_criminal', 'certidoes_stj_geral', 'processos_administrativos')
        ->and($r['pendente_de_uf'])->toContain('certidoes_{uf}_criminal', 'certidoes_{uf}_civel', 'processos_{uf}');
});

it('o roteiro oferece o relatório de pedido único como segundo caminho, dizendo o que ele cobre', function () {
    config(['relatorios.liberado_para' => 'todos']);
    // Com a UF: sem ela o turno é só a pergunta do estado, e o relatório vem na resposta seguinte.
    $r = roteiroChamar(['pauta' => 'socio_futuro', 'tipo_pessoa' => 'PF', 'uf' => 'SP']);

    expect($r['relatorio']['url'])->toBe('/app/relatorios')
        ->and($r['relatorio']['texto'])->toContain('num pedido só')
        ->and(collect($r['relatorio']['precos'])->pluck('preco', 'nome')->all())->toBe([
            'Essencial' => (float) config('relatorios.precos.essencial'),
            'Completo' => (float) config('relatorios.precos.completo'),
        ])
        ->and($r['orientacao'])->toContain('PEDIDO ÚNICO');
});

it('pauta sem relatório correspondente não inventa um', function () {
    $r = roteiroChamar(['pauta' => 'imovel_rural', 'tipo_pessoa' => 'PF', 'uf' => 'SP']);

    expect($r)->not->toHaveKey('relatorio')
        ->and($r['orientacao'])->not->toContain('PEDIDO ÚNICO');
});

it('a demanda de processos tem pauta própria: tribunal do estado primeiro, justiça nacional e relatório', function () {
    // "Fulano tem processo?" era a pergunta mais comum sem pauta: caía no catálogo por grupo.
    config(['relatorios.liberado_para' => 'todos']);
    $semUf = roteiroChamar(['pauta' => 'processos_do_alvo', 'tipo_pessoa' => 'PF', 'uf' => '']);
    $comUf = roteiroChamar(['pauta' => 'processos_do_alvo', 'tipo_pessoa' => 'PF', 'uf' => 'SP']);

    // Sem a UF, o tribunal do estado fica PENDENTE (é o gancho para perguntar o estado), nunca some.
    expect($semUf['pendente_de_uf'])->toBe(['processos_{uf}', 'certidoes_{uf}_civel', 'certidoes_{uf}_criminal'])
        ->and($semUf['orientacao'])->toContain('PROCESSOS')->toContain('PERGUNTE')
        ->and($semUf['relatorio']['url'])->toBe('/app/relatorios');
    // Com a UF, o tribunal do estado abre a lista, antes de qualquer pergunta nacional.
    expect($comUf['pendente_de_uf'])->toBe([])
        ->and($comUf['perguntas'][0]['pergunta'])->toBe('processos_tjsp')
        ->and(collect($comUf['perguntas'][0]['fontes'])->pluck('nome')->implode(' '))->toContain('grau');
});

it('o prompt trata "fulano tem processo?" como pedido de intenção', function () {
    $prompt = (string) (new ReflectionClass(ConversaAssistente::class))->getConstant('INSTRUCOES');

    expect($prompt)->toContain('"fulano tem processo?"')
        ->and(mb_strlen($prompt))->toBeLessThan(9000);
});
