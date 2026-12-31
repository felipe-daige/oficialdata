<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A busca digitada do catálogo — o campo em que o cliente escreve o PROBLEMA e espera achar a
 * consulta.
 *
 * O catálogo passou de ~85 para ~112 fontes, e o nome de cada uma é o que o ÓRGÃO deu:
 * "CEAT — Ações Trabalhistas", "SIGEF", "CENPROT". Quem procura digita outra coisa — "processo
 * trabalhista", "fazenda", "protesto" — ou digita certo e erra uma letra. Enquanto o índice era
 * nome + descrição + categoria, a busca só servia a quem já sabia o nome da fonte; e quem já sabe
 * o nome não precisa de busca.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    $this->user = User::factory()->create();
});

function indiceDeBusca(string $html): array
{
    preg_match_all('~data-busca="([^"]*)"~', $html, $m);

    return $m[1];
}

function cardDe(array $indice, string $chave): string
{
    foreach ($indice as $texto) {
        if (str_contains($texto, ' '.$chave.' ')) {
            return $texto;
        }
    }

    return '';
}

it('indexa o ÓRGÃO por extenso, a UF de escopo e os sinônimos — não só o nome do card', function () {
    $html = test()->actingAs(test()->user)->get('/app/consultas')->assertOk()->getContent();
    $indice = indiceDeBusca($html);

    expect($indice)->not->toBeEmpty();

    // O nome do card traz a sigla ("IEF-MG"); quem procura digita "meio ambiente" — que só existe
    // no nome do órgão — ou "madeira", que não existe em lugar nenhum sem os sinônimos.
    $florestal = cardDe($indice, 'certidao_florestal_mg');
    expect($florestal)->toContain('meio ambiente')
        ->and($florestal)->toContain('madeira')
        // A UF entra para "MG" achar as fontes de Minas.
        ->and($florestal)->toContain(' mg');

    // Ninguém procura "histórico veicular": procura o carro.
    expect(cardDe($indice, 'historico_veicular'))->toContain('carro');
    expect(cardDe($indice, 'ceat_trt'))->toContain('processo trabalhista');
    expect(cardDe($indice, 'bcb_valores_receber'))->toContain('dinheiro esquecido');
});

it('🔴 todo sinônimo aponta para uma fonte que existe no catálogo', function () {
    // Sem esta trava a lista apodrece calada: fonte renomeada ou aposentada deixa um verbete órfão,
    // e ninguém descobre — o sintoma é uma busca que não acha, que é o estado normal de quem
    // digitou errado.
    $catalogo = app(CatalogoFontesAvulsas::class);
    $existentes = [];
    foreach ((array) config('advocacia.grupos') as $grupo) {
        foreach ((array) ($grupo['fontes'] ?? []) as $chave) {
            $existentes[$chave] = true;
        }
    }

    // Fonte construída e DESLIGADA (o eproc do TJRS, sem porta desde 11/2026) continua registrada e
    // sai da vitrine só enquanto o gate estiver fechado: o verbete dela não é órfão, volta a valer
    // quando ela abrir. Órfão é o que aponta para chave que não existe mais no registro.
    $registradas = app(\App\Services\Consultas\FonteRegistry::class)->todas();
    $orfaos = array_values(array_filter(
        array_keys((array) config('advocacia.busca_sinonimos')),
        fn (string $chave) => ! isset($existentes[$chave]) && ! isset($registradas[$chave]),
    ));

    expect($orfaos)->toBe([])
        ->and(count((array) config('advocacia.busca_sinonimos')))->toBeGreaterThan(50);
});

it('tolera erro de digitação, mas SÓ quando a busca exata não achou nada', function () {
    $js = (string) file_get_contents(public_path('js/catalogo-fontes.js'));

    // A tolerância é a exceção, não a regra: aproximar sempre encheria o resultado de vizinhos de
    // quem digitou certo, e empurraria para baixo o card que a pessoa procurava.
    expect($js)->toContain('function casaAproximado(')
        ->toContain('function distancia(')
        // Cada degrau da escada é condicionado ao ZERO do anterior — se um destes `if` virar
        // incondicional, o degrau de cima deixa de mandar.
        ->toMatch('/if \(visiveis \+ visiveisRestritas === 0 && termos\.length\) \{\s*\n\s*varrer\(\'amplo\'\);/')
        ->toMatch('/if \(visiveis \+ visiveisRestritas === 0 && termos\.length\) \{\s*\n\s*varrer\(\'aproximado\'\);/')
        // Palavra curta não tem tolerância: com 3 letras, tudo se parece com tudo.
        ->toContain('if (termo.length < 4) return 0;');
});

it('separa o índice em DOIS: o que identifica a fonte e o que ela só menciona', function () {
    // O índice único era o motivo de a busca responder demais: "cadastro" trazia 21 das 112
    // fontes, e 12 delas só porque a frase da descrição ou o rótulo da categoria ("Pessoa
    // física") tinham a palavra. Quem procura uma consulta procura pelo NOME dela.
    $html = test()->actingAs(test()->user)->get('/app/consultas')->assertOk()->getContent();

    preg_match('~data-busca="([^"]*)"\s+data-busca-extra="([^"]*)"~', $html, $m);
    expect($m)->not->toBeEmpty();

    // Um card conhecido: a CND Municipal carrega a lista de cidades da cobertura.
    preg_match_all('~data-busca="([^"]*)"\s+data-busca-extra="([^"]*)"~', $html, $todos, PREG_SET_ORDER);
    $municipal = collect($todos)->first(fn (array $c) => str_contains($c[1], 'cnd_municipal'));
    expect($municipal)->not->toBeNull();

    // FORTE: nome, chave, órgão, UF e sinônimos — nada de prosa.
    expect($municipal[1])->toContain('cnd_municipal')
        ->and($municipal[1])->not->toContain('piumhi')
        // "Certidões" é o rótulo da CATEGORIA: no índice forte ele faria a categoria inteira
        // responder a uma palavra que não é o nome de nenhuma das fontes.
        ->and($municipal[1])->not->toContain('pessoa juridica');

    // FRACO: a cobertura continua buscável — só que um degrau abaixo, quando o nome não respondeu.
    expect($municipal[2])->toContain('piumhi');
});

it('casa INÍCIO de palavra, nunca o meio dela', function () {
    // Substring cru fazia "ativa" responder por dentro de "negativa" e "administrativa" — 18
    // cards para um termo que ninguém digitou. Prefixo mantém "trabalh" achando "trabalhista".
    $js = (string) file_get_contents(public_path('js/catalogo-fontes.js'));

    expect($js)->toContain("new RegExp('(^|[^a-z0-9])' + escapar(termo))")
        ->and($js)->not->toContain('return function (texto) { return texto.indexOf(termo) !== -1; };');
});

it('deixa a palavra em digitação ser um começo — "cnd f" acha a CND Federal', function () {
    // Sigla de 1–2 letras exige palavra inteira ("sp" é a UF, não o começo de "SPU"). Mas em
    // "cnd f" o "f" não é sigla: é a palavra que está SENDO escrita, e a regra dura fazia a CND
    // Federal sumir da tela na tecla seguinte à que já tinha acertado.
    $js = (string) file_get_contents(public_path('js/catalogo-fontes.js'));

    expect($js)->toContain('function casadorExato(termo, prefixoCurto)')
        ->toContain('if (termo.length > 2 || prefixoCurto) {')
        // A soltura é só para a ÚLTIMA palavra de uma busca de VÁRIOS termos: o primeiro termo já
        // estreitou o catálogo. Termo curto sozinho continua exigindo palavra inteira no 1º passe.
        ->toContain('return casadorExato(termo, i === ultimo && termos.length > 1);')
        // E vale contra o índice de identidade, nunca contra o de menção — a descrição não pode
        // responder a uma letra solta.
        ->toContain('if (casa[i](texto) || (extra && casadores[i](extra))) return true;');
});

it('avisa na tela quando o resultado é aproximado', function () {
    // "jucep" trazendo JUCESP sem explicação lê como bug — parece que a busca ignorou o que foi
    // digitado.
    $html = test()->actingAs(test()->user)->get('/app/consultas')->assertOk()->getContent();

    expect($html)->toContain('id="consulta-filtro-aproximado"');
    expect((string) file_get_contents(public_path('js/catalogo-fontes.js')))
        ->toContain('mostrando o que mais se parece');
});

it('mantém todas as fontes do catálogo dentro de alguma categoria', function () {
    // `advocacia.grupos` é a AUTORIDADE da vitrine: fonte pronta e precificada que não está em
    // grupo nenhum simplesmente não existe para o cliente — cobra por API e some da tela.
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    $emGrupo = [];
    foreach ((array) config('advocacia.grupos') as $grupo) {
        foreach ((array) ($grupo['fontes'] ?? []) as $chave) {
            $emGrupo[$chave] = true;
        }
    }

    $fora = [];
    foreach ($registry->todas() as $chave => $fonte) {
        if (isset($emGrupo[$chave]) || ! $fonte->pronta()) {
            continue;
        }

        // Caminho DIRETO não tem card: o cliente compra a vendida e o `CaminhoDiretoResolver`
        // troca a instância por baixo — dois cards seriam o mesmo produto duas vezes. Derivado do
        // mapa, não de lista à mão.
        if (in_array($chave, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS, true)) {
            continue;
        }

        // 🔴 Fonte que NÃO busca por documento não precisa de card, e isso é DERIVADO — não uma
        // lista à mão. A vitrine vende por CPF/CNPJ: quem só aceita número de processo (as 44 da
        // Justiça do Trabalho, medido — sem login a origem devolve `400 SJT-004`) serve o
        // monitoramento de processo já conhecido, não a prospecção. Enquanto isso era lista fixa,
        // eram 44 linhas que ninguém conseguia manter e que escondiam as exceções de verdade.
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteProcessual
            && ! $fonte->aceitaBuscaPorDocumento()) {
            continue;
        }

        // Consulta vendida por grau (Felipe, 01/12/2026; TJMT e TJGO): a combinada sai da vitrine e segue
        // pronta para o monitoramento, a vigilância e a carteira OAB, que leem os dois graus numa chamada.
        // Só vale com as DUAS por grau na vitrine: sem uma delas, o tribunal teria sumido da venda.
        if (isset($emGrupo[$chave.'_primeiro_grau'], $emGrupo[$chave.'_segundo_grau'])) {
            continue;
        }

        // Fonte que só existe dentro de um produto composto (a CEAT por TRT da busca nacional da
        // API) não se vende sozinha e não tem card: também derivado, pela interface.
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteForaDoCatalogo) {
            continue;
        }

        $fora[] = $chave;
    }

    // As exceções são deliberadas e documentadas: duas são CAMINHOS de execução de outra fonte
    // (a CND municipal/estadual direta), a JUCESP simples foi absorvida pela completa, e as duas
    // processuais últimas entraram pelo monitoramento, não pela venda à la carte.
    //
    // `tjsp_esaj_primeiro_grau` fica fora da vitrine de propósito: ela lê o MESMO acervo que
    // `tjsp_primeiro_grau` já vende, só que direto do e-SAJ e por R$ 0,00. Publicá-la criaria
    // duas linhas "TJSP 1º grau" na tela, indistinguíveis para o cliente. Ela existe para o
    // `TribunalRouter` escolher a origem barata por baixo — trocar o custo do que já se vende,
    // não vender de novo.
    // `analise_fiscal` entrou na lista em 2026-09-03 pelo mesmo motivo da `cnd_municipal_direta`:
    // virou chave LEGADA quando o raio-X tributário voltou para o `cadastro` grátis. Continua no
    // registry (5 lotes e 3 kits a carregam) e fora da prateleira.
    expect(array_values(array_diff($fora, [
        'cnd_municipal_direta', 'cnd_estadual_direta_mg', 'jucesp_ficha', 'trt_processos',
        'analise_fiscal',
        // Caminhos de execução de outra fonte: o cliente compra a VENDIDA e o
        // `CaminhoDiretoResolver` troca a instância por baixo. Card próprio desenharia duas linhas
        // do MESMO produto, indistinguíveis para quem olha.
        'jucesp_nire_socio_direta',
        'certidao_tjsp_falencias_direta', 'certidao_tjsp_inventarios_direta', 'certidao_tjsp_civel_direta',
        'certidao_tjsp_criminal_direta', 'certidao_tjsp_execucao_penal_direta', 'certidao_tjms_direta',
        'certidao_trf_direta', 'certidao_trf_criminal_direta',
        // Complemento por número: o DataJud confere UM processo, não descobre acervo de parte.
        'datajud_historico',
        // Ficou fora da vitrine quando o TRF6 ainda tinha card pela leitura do PJe (dois cards
        // "TRF6" fariam o cliente escolher entre sistemas que não sabe distinguir). Aquela saiu do
        // projeto em 2026-09-14; este é hoje a única cobertura do tribunal.
        'trf6_eproc_processos',
    ])))->toBe([]);
});
