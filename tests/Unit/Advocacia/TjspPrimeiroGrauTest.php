<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Monitoramento\TribunalRouter;

/**
 * TJSP 1º grau — a fonte que piscava, e as três peças que a devolveram à venda.
 *
 * 🔴 **A história, porque ela explica cada asserção abaixo.** Em 13/09 a fonte entrava e saía da
 * venda várias vezes por dia (10 corridas do canário PASSOU × 15 ORIGEM_SEM_RESPOSTA em 24 h) e saiu
 * de venda por decisão do Felipe. A causa foi medida em 14/09 e **não era a suspeita**: o domínio
 * resolve para 4 IPs e a hipótese era "um nó ruim" — mas o MESMO IP devolveu 81,9 s numa volta e
 * 0,05 s na seguinte. Não é o nó. Era **lentidão encostada no teto**: corrida verde custava 110–177 s
 * (o alvo que responde levava 44–58 s) contra um teto de 60 s.
 *
 * As três peças, e as três estão travadas aqui porque qualquer uma sozinha faz a fonte voltar a cair:
 *
 * 1. **teto de 120 s** no portal do TJSP (`esaj.portais.tjsp.timeout`);
 * 2. **aviso ao cliente** durante o processamento (`consultas.fontes_lentas`) — teto maior sem aviso
 *    é tela parada por 2 min, e o cliente fecha a página achando que travou;
 * 3. **alvos baratos no canário** — os antigos custavam 26–50 s CADA.
 *
 * ⚠️ E a explicação intuitiva do custo está ERRADA, por isso ela é asserção e não comentário: a USP
 * também bate no teto de 1000 processos e responde em 0,3 s; o INSS, com o mesmo teto, leva 26 s. O
 * custo está no ALVO, não no tamanho da relação.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // Declarada aqui de propósito: em produção estas chaves entram por
    // `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` no `.env`, e ler a lista efetiva faria o teste depender
    // do ambiente — foi por essa porta que o eproc do TJRJ entrou à venda sozinho.
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjsp_primeiro_grau', 'tjsp_segundo_grau',
    ]);
});

test('voltou à venda — nos três canais', function () {
    $router = app(TribunalRouter::class);
    $vendaveis = array_map(fn ($f) => $f->chave(), $router->fontesVendaveis());
    $porDocumento = array_map(fn ($f) => $f->chave(), $router->fontesPorDocumento());

    expect(CatalogoFontesAvulsas::emManutencao('tjsp_esaj_primeiro_grau'))->toBeFalse()
        ->and($vendaveis)->toContain('tjsp_esaj_primeiro_grau')
        ->and($porDocumento)->toContain('tjsp_esaj_primeiro_grau');
});

test('o card está selecionável e sem frase de manutenção sobrando', function () {
    $card = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->keyBy('chave')
        ->get('tjsp_esaj_primeiro_grau');

    expect($card)->not->toBeNull()
        ->and($card['em_manutencao'])->toBeFalse()
        ->and($card['selecionavel'])->toBeTrue()
        // A frase de manutenção foi REMOVIDA junto com a saída da lista. Se ficasse, voltaria a
        // aparecer sozinha no dia em que o breaker pausasse a fonte — dizendo a coisa errada.
        ->and($card['motivo_manutencao'])->toBeNull();
});

/**
 * 🔴 O invariante que vale para SEMPRE, esteja a fonte vendendo ou não.
 *
 * Foi o bug real de 13/09: pôr só `tjsp_esaj_primeiro_grau` em manutenção deixava a gêmea PAGA
 * (`tjsp_primeiro_grau`) vendável no `TribunalRouter` — e ela nem seria um fallback, porque o
 * `CaminhoDiretoResolver` troca a instância quando a nossa está `pronta()`, e manutenção comercial
 * não mexe em `pronta()`: a compra sairia pelo MESMO portal. Vale para qualquer par, não só este.
 */
test('🔴 o par vendida×direta anda junto: manutenção nunca vale para uma chave só', function (string $vendida, string $direta) {
    expect(CatalogoFontesAvulsas::emManutencao($vendida))
        ->toBe(
            CatalogoFontesAvulsas::emManutencao($direta),
            "`{$vendida}` e `{$direta}` são UM produto com duas chaves: pôr só uma em manutenção deixa a outra vendendo pela mesma origem."
        );
})->with(array_map(
    fn ($vendida, $direta) => [$vendida, $direta],
    array_keys(CaminhoDiretoResolver::CAMINHOS_DIRETOS),
    array_values(CaminhoDiretoResolver::CAMINHOS_DIRETOS),
));

test('peça 1 — o portal do TJSP espera 120 s, o dobro da pior medida serial', function () {
    // Cobra a CONFIG de produção, não o mecanismo: sem isto o conserto vira comentário.
    $config = (array) require base_path('config/consultas.php');
    $tjsp = $config['providers']['esaj']['portais']['tjsp'];

    expect($tjsp['timeout'] ?? 0)->toBeGreaterThanOrEqual(120)
        ->and(EsajProvider::timeoutDoPortal($tjsp))->toBe($tjsp['timeout']);
});

test('peça 2 — o cliente vê a espera EXPLICADA enquanto a consulta roda', function (string $chave) {
    $motivo = (string) config("consultas.fontes_lentas.{$chave}");

    expect($motivo)->not->toBe('', "A fonte `{$chave}` espera até 120 s e não avisa o cliente: a tela fica parada e ele fecha a página.");

    // 🔴 O front compõe "⏳ {Nome}: {motivo}. Estamos aguardando o órgão oficial — não feche a
    // página." (`updateAvisoLento`, public/js/consulta-lote.js). A frase tem de caber nessa costura:
    // minúscula no começo e sem ponto final, senão sai "TJSP: A busca... . Estamos aguardando".
    expect($motivo[0])->toBe(mb_strtolower($motivo[0]), 'o motivo entra no meio da frase — começa em minúscula')
        ->and(str_ends_with($motivo, '.'))->toBeFalse('o front já põe o ponto final');
})->with(['tjsp_esaj_primeiro_grau', 'tjsp_primeiro_grau']);

test('peça 3 — o canário vigia por alvos BARATOS, e o caro fica só de confirmação', function () {
    $config = (array) require base_path('config/consultas.php');
    $alvos = $config['canario_tribunal']['alvos']['tjsp_esaj_primeiro_grau'];

    // USP (autarquia estadual) e Metrô SP (empresa pública), medidos em 0,3 s contra 26 s do INSS.
    // Entidade pública de propósito: não é CPF de ninguém nem CNPJ de cliente, e as duas batem no
    // teto de 1000 processos — logo nunca ficam vazias, que é o falso positivo do canário.
    expect($alvos[0])->toBe('63025530000104', 'o primeiro alvo é o que roda todo dia: tem de ser o mais barato')
        ->and($alvos[1])->toBe('62070362000106')
        ->and($alvos)->not->toBe(['29979036000140', '60701190000104', '90400888000142'], 'os alvos caros voltaram');

    // O caro continua na lista, mas por último: se os dois rápidos voltarem vazios, ele diz se o
    // índice do portal caiu de verdade.
    expect($alvos)->toContain('29979036000140');
});

test('⚠️ o 2º grau segue por conta própria — não foi arrastado em nenhuma direção', function () {
    $vendaveis = array_map(fn ($f) => $f->chave(), app(TribunalRouter::class)->fontesVendaveis());

    expect(CatalogoFontesAvulsas::emManutencao('tjsp_esaj_segundo_grau'))->toBeFalse()
        ->and($vendaveis)->toContain('tjsp_esaj_segundo_grau')
        // O `cposg` passa nas mesmas corridas em que o 1º grau estourava, e herda o teto de 120 s do
        // portal — margem de sobra, sem precisar de aviso de lentidão.
        ->and(app(FonteRegistry::class)->get('tjsp_esaj_segundo_grau')?->pronta())->toBeTrue();
});

test('o 2º grau também vigia por alvos baratos — a mesma escolha do 1º', function () {
    // Consistência não é estética aqui: o canário roda de hora em hora, e o que degrada este portal
    // é a CONCORRÊNCIA (1 busca = 29 s, 4 simultâneas = 66 s). Alvo caro é carga que a gente escolhe
    // pôr na origem. Medido pelo caminho do PRODUTO (o `curl` cru não serve no `cposg`): USP 4,4 s /
    // Metrô 6,4 s / INSS 24,0 s, os três com acervo.
    $config = (array) require base_path('config/consultas.php');
    $alvos = $config['canario_tribunal']['alvos']['tjsp_esaj_segundo_grau'];

    expect($alvos[0])->toBe('63025530000104')
        ->and($alvos[1])->toBe('62070362000106')
        // O caro fica por último, como confirmação pesada — não como vigia do dia a dia.
        ->and($alvos[2])->toBe('29979036000140');
});
