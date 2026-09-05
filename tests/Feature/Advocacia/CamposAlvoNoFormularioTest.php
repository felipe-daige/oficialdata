<?php

use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O bug que este arquivo guarda: a tela desenhava os 4 campos do imóvel, o usuário preenchia os 4,
 * e o POST saía sem eles — o handler do "Executar" montava o payload a partir de uma SEGUNDA lista
 * de campos escrita à mão, que nunca recebeu os `imovel_*`. O backend via alvo vazio e devolvia
 * "Complete os dados do alvo antes de consultar", apontando campos que estavam preenchidos na tela.
 *
 * São dois defeitos independentes, e os dois têm teste aqui:
 *   1. os campos não chegavam ao servidor (payload derivado de lista paralela);
 *   2. a mensagem nomeava a CHAVE interna (`imovel_matricula`), que não aparece em rótulo nenhum.
 */
beforeEach(function () {
    Bus::fake();
    Http::preventStrayRequests();

    [$this->loteId, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = User::findOrFail($userId);
});

function jsConsultaFontes(): string
{
    return (string) file_get_contents(public_path('js/consulta-fontes.js'));
}

/**
 * 🔴 `CAMPOS_ALVO` mora em `campos-consulta.js`, NÃO em `consulta-fontes.js`.
 *
 * O registro dos campos foi extraído para um arquivo próprio quando o drawer do canvas
 * (`investigacao.js`) virou o segundo consumidor do mesmo formulário — `consulta-fontes.js` só
 * consome via `window.CamposConsulta`. Enquanto este helper apontava para o arquivo errado, o teste
 * abaixo ficava vermelho por endereço, e o guarda que existe para pegar "campo exigido sem input"
 * não protegia ninguém: qualquer fonte nova com campo novo passaria batida.
 */
function jsCamposConsulta(): string
{
    return (string) file_get_contents(public_path('js/campos-consulta.js'));
}

it('nomeia o campo faltante com o rótulo da tela, não com a chave interna', function () {
    // A fonte só é selecionável com gate aberto E credencial configurada — sem os dois o executar
    // para antes em "Fontes indisponíveis" e o teste não chegaria a exercitar a mensagem.
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    config()->set('consultas.registradores.login', 'teste@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo-de-teste');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['registradores_matricula'],
        'participante_ids' => [$this->participanteId],
        'tab_id' => 'tab-rotulos',
    ])->assertStatus(422);

    $erro = (string) $resposta->json('error');

    // O usuário nunca vê "imovel_matricula" em lugar nenhum: ler isso num erro não diz onde clicar.
    foreach (['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'] as $chave) {
        expect($erro)->not->toContain($chave);
    }

    foreach (['Nº da matrícula (ou CNM)', 'Cartório (nº do RI)', 'Município do cartório', 'UF do cartório'] as $rotulo) {
        expect($erro)->toContain($rotulo);
    }
});

it('tem rótulo para todo campo exigido de alvo ou de PF', function () {
    $rotulos = config('advocacia.rotulos_campos');

    $exigidos = collect(config('advocacia.requisitos_alvo'))
        ->merge(config('advocacia.requisitos_pf'))
        ->flatten()
        ->unique();

    foreach ($exigidos as $campo) {
        test()->assertArrayHasKey(
            $campo,
            $rotulos,
            "Campo `{$campo}` é exigido mas não tem rótulo em advocacia.rotulos_campos — ".
            'a mensagem de validação mostraria a chave crua ao usuário.',
        );
    }
});

it('desenha na tela um input para todo campo de requisitos_alvo', function () {
    $js = jsCamposConsulta();

    foreach (collect(config('advocacia.requisitos_alvo'))->flatten()->unique() as $campo) {
        test()->assertStringContainsString(
            "chave: '{$campo}'",
            $js,
            "Campo `{$campo}` é exigido mas não está em CAMPOS_ALVO — a fonte ficaria INDISPONÍVEL ".
            'sem que exista input para preencher.',
        );
    }
});

it('desenha um input para todo campo de escopo territorial', function () {
    // Mesmo guarda do teste acima, do outro lado: campo de escopo declarado no PHP sem entrada em
    // `CAMPOS_ALVO` nunca aparece na tela, e o usuário fica sem como escolher — foi exatamente o
    // estado da comarca do TJMG, que a fonte exigia e a tela não pedia, deixando a certidão
    // indisponível em todo município que não fosse sede de comarca.
    $js = jsCamposConsulta();

    foreach (\App\Support\EscopoConsulta::TODOS as $campo) {
        test()->assertStringContainsString(
            "chave: '{$campo}'",
            $js,
            "Campo de escopo `{$campo}` não tem input em CAMPOS_ALVO — a tela não teria onde escolhê-lo.",
        );
    }
});

it('serve à tela o rol de comarcas do TJMG, e marca a comarca como escopo da fonte', function () {
    // Duas metades do mesmo campo, e nenhuma sozinha resolve: a fonte precisa DECLARAR que honra o
    // escopo `comarca` (senão o `<select>` nunca é desenhado) e a tela precisa SERVIR as 298
    // opções reais (senão ele nasce vazio). O rol vem de `ComarcaTjmg`, que é o `<select>` do
    // próprio RUPE — escrever a lista no JS a deixaria envelhecer sozinha.
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjmg_civel', 'certidao_tjmg_criminal']);
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'test-token');

    $html = $this->actingAs($this->user)->get('/app/consultas')->assertOk()->getContent();

    expect($html)->toContain('id="fontes-opcoes-escopo"')
        ->toContain('belo-horizonte')
        ->toContain('BELO HORIZONTE');

    // A fonte anuncia o campo no próprio checkbox — é dele que o JS lê `escopoTerritorial`.
    expect(\App\Support\EscopoConsulta::campos('certidao_tjmg_civel'))->toBe(['comarca']);
});

it('🔴 preenche a comarca também para cidade que NÃO é sede — o usuário não precisa saber qual é', function () {
    // A tela sabia casar nome de cidade com nome de comarca, o que acerta as 298 SEDES e deixa as
    // outras 556 cidades com um campo obrigatório em branco e uma lista de 298 nomes para
    // adivinhar — enquanto `ComarcaTjmg::resolver` tinha a resposta o tempo todo, no servidor.
    // Agora o mapa viaja para o cliente e as duas pontas dão a MESMA comarca.
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjmg_civel']);
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'test-token');

    $html = $this->actingAs($this->user)->get('/app/consultas')->assertOk()->getContent();

    expect($html)->toContain('id="fontes-comarca-por-municipio"');

    preg_match('~id="fontes-comarca-por-municipio">(.*?)</script>~s', $html, $m);
    $mapa = json_decode(html_entity_decode($m[1] ?? '{}'), true);

    // Acaiaca não é sede: responde em Ponte Nova. É o caso que a tela errava.
    expect($mapa['acaiaca'] ?? null)->toBe('ponte-nova')
        ->and(\App\Support\ComarcaTjmg::resolver('Acaiaca')['slug'] ?? null)->toBe('ponte-nova')
        // Sede não viaja: a sugestão por nome já acerta, e repetir as 298 seria peso à toa.
        ->and($mapa)->not->toHaveKey('ponte-nova')
        ->and(count($mapa))->toBeGreaterThan(500);

    // E o JS consulta o mapa ANTES de tentar casar por nome.
    $js = jsConsultaFontes();
    expect($js)->toContain('COMARCA_POR_MUNICIPIO')
        ->toContain('fontes-comarca-por-municipio');
});

it('monta o payload dos alvos a partir de CAMPOS_ALVO, sem lista paralela', function () {
    $js = jsConsultaFontes();

    $inicio = strpos($js, 'function montarAlvosPayload()');
    expect($inicio)->not->toBeFalse('O construtor único do payload sumiu — sem ele, cada chamador '
        .'volta a escrever a própria lista de campos.');

    $fim = strpos($js, 'function atualizarResumo()', (int) $inicio);
    $construtor = substr($js, (int) $inicio, (int) $fim - (int) $inicio);

    // A garantia é estrutural, não por campo: derivando do MESMO array que desenha os inputs, um
    // campo novo não tem como ser esquecido no POST — que foi exatamente o defeito original.
    expect($construtor)->toContain('CAMPOS_ALVO.forEach');

    // E a lista paralela não pode voltar: nenhum campo de alvo hardcoded dentro do construtor.
    foreach (collect(config('advocacia.requisitos_alvo'))->flatten()->unique() as $campo) {
        test()->assertStringNotContainsString(
            "{$campo}: (a.dadosPf",
            $construtor,
            "Campo `{$campo}` voltou a ser copiado à mão no payload — use o laço sobre CAMPOS_ALVO.",
        );
    }
});

/**
 * Quem MOSTRA o preço e quem COBRA precisam enxergar o mesmo alvo.
 *
 * Enquanto o preview mandava só `fontes` + `quantidade`, o servidor não tinha como cotar o cartório
 * e devolvia o piso da vitrine: a tela prometia R$ 31,00 e o executar debitava R$ 44,00.
 */
it('preview de preço e executar mandam o MESMO payload de alvo', function () {
    $js = jsConsultaFontes();

    // O preview monta o payload no CHAMADOR (`conferirCustoNoServidor` é debounced, para não
    // estourar o `throttle:60,1` a cada tecla) e o repassa como argumento — por isso a asserção
    // olha a chamada e o corpo do fetch, não só a vizinhança do `fetch`.
    $preview = substr($js, (int) strpos($js, 'conferirCustoNoServidor('), 700);
    expect($preview)->toContain('montarAlvosPayload().dadosPf');

    $corpoPreview = substr($js, (int) strpos($js, "fetch('/app/consulta/nova/fontes/calcular-custo'"), 700);
    expect($corpoPreview)->toContain('dados_pf');

    $executar = substr($js, (int) strpos($js, "btnExecutar.addEventListener('click'"), 700);
    expect($executar)->toContain('montarAlvosPayload()');
});
