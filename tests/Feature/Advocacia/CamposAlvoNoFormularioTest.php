<?php

use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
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

/**
 * O bug do lote 704 (2026-09-21): `certidao_tjsp_criminal` cobrou R$ 1,00 de um CPF sem RG nem
 * CIN, a fonte descobriu a falta DEPOIS de debitar (dentro do job) e o valor foi estornado em
 * seguida — o cliente não perdeu dinheiro, mas esperou o lote fechar para saber o que já era
 * sabido no clique de "Executar". `requisitos_pf`, sendo uma lista única (E), não sabia expressar
 * o OU exclusivo (RG × CIN) que a origem exige, e por isso a matriz nunca reprovava a célula.
 */
it('trava certidao_tjsp_criminal e NÃO cobra quando o alvo PF não tem RG nem CIN', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsp_criminal']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    $user = User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => '85567990510',
        'razao_social' => 'DIEGO DE MAGALHAES SIMAS', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['certidao_tjsp_criminal'],
        'participante_ids' => [$participanteId],
        'tab_id' => 'tab-doc-identidade',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $participanteId,
            'genero' => 'MASCULINO', 'nome_mae' => 'SOLANGE CRISTINA DE MAGALHAES SIMAS',
            'birthdate' => '1993-11-19',
            // `rg` e `cin_expedicao` propositalmente ausentes — é exatamente o lote 704.
        ]],
    ])->assertStatus(422);

    $erro = (string) $resposta->json('error');
    expect($erro)->toContain('RG (ou expedição da CIN)')
        // A chave sintética nunca aparece crua — mesma regra dos requisitos comuns.
        ->and($erro)->not->toContain('documento_identidade_pf');

    Bus::assertNothingDispatched();
    expect(DB::table('consulta_lotes')->where('user_id', $user->id)->exists())->toBeFalse();
});

it('tem rótulo para todo campo exigido de alvo ou de PF', function () {
    $rotulos = config('advocacia.rotulos_campos');

    $exigidos = collect(config('advocacia.requisitos_alvo'))
        ->merge(config('advocacia.requisitos_pf'))
        // Grupos alternativos (RG × CIN): cada grupo é uma LISTA de campos, então achatar duas
        // vezes — sem isto um campo novo dentro de um grupo passaria sem input nem rótulo.
        ->merge(collect(config('advocacia.requisitos_pf_alternativos'))->flatten(1))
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

it('tem rótulo para a chave sintética do documento de identidade PF', function () {
    // `documento_identidade_pf` não é campo de formulário — é o rótulo do GRUPO alternativo
    // inteiro, usado quando NENHUM ramo (RG ou CIN) está completo. Sem rótulo, a mensagem de
    // exclusão da matriz mostraria a chave crua ao usuário.
    expect(config('advocacia.requisitos_pf_alternativos'))->not->toBeEmpty();
    test()->assertArrayHasKey('documento_identidade_pf', config('advocacia.rotulos_campos'));
});

/**
 * O modal nunca pedia RG pra TJSP Criminal — `requisitos_pf` (a lista que a tela lê pra desenhar
 * `*` e travar o Executar) nunca incluiu `rg`/`cin_expedicao`, porque é um OU exclusivo que uma
 * lista E não expressa. Resultado: usuário preenchia gênero/mãe/nascimento (que SÃO pedidos),
 * confirmava, era cobrado, e só no card do resultado lia uma frase pedindo um campo que nunca viu
 * na tela (lote 704, 2026-09-21). Estes testes travam a EXPOSIÇÃO ao JS e o USO no gate do botão.
 */
it('expõe requisitos_pf_alternativos no catálogo e no atributo data- do checkbox', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos();
    $fonte = collect($catalogo)->flatMap(fn ($g) => $g['fontes'])->firstWhere('chave', 'certidao_tjsp_criminal');

    expect($fonte)->not->toBeNull()
        ->and($fonte['requisitos_pf_alternativos'])->toBe([['rg'], ['cin_expedicao']]);

    $html = $this->actingAs($this->user)->get('/app/consultas')->assertOk()->getContent();
    expect($html)->toContain('data-requisitos-pf-alternativos');
});

it('o JS trava o Executar (dadosPfCompletos) e a janela de pendências pelo grupo de documento', function () {
    $js = jsConsultaFontes();

    expect($js)->toContain('function gruposDocumentoDoAlvo(')
        ->toContain('function fontesComDocumentoPendente(')
        ->toContain('function documentoIdentidadeSatisfeito(');

    // `dadosPfCompletos` é o gate LITERAL do `btnExecutar.disabled` — sem chamar aqui, o botão
    // liberaria a execução mesmo com o documento de identidade faltando. Janela fixa (não busca
    // pelo próximo "function ", que casaria com o `function (chave)` anônimo de dentro do corpo).
    $inicioGate = strpos($js, 'function dadosPfCompletos()');
    expect($inicioGate)->not->toBeFalse();
    expect(substr($js, $inicioGate, 400))->toContain('documentoIdentidadeSatisfeito(alvo)');

    // A janela sequencial de pendências (`pendenciasDoAlvo`) precisa da MESMA trava — é o que a
    // decide abrir de novo pro alvo, e por isso o comentário do arquivo já diz "mesma lista de
    // dadosPfCompletos". Divergindo, o botão fica desabilitado sem nenhum alvo pendente na fila.
    $inicioPend = strpos($js, 'function pendenciasDoAlvo(');
    expect($inicioPend)->not->toBeFalse();
    expect(substr($js, $inicioPend, 600))->toContain('documentoIdentidadeSatisfeito(a)');

    // Rótulo humano da chave sintética — mesma grafia do backend, senão as duas telas discordam
    // do nome do mesmo requisito.
    expect($js)->toContain("if (chave === 'documento_identidade_pf') return 'RG (ou expedição da CIN)';");
});

it('cada fonte marcada julga o PRÓPRIO grupo de documento, nunca a união com outra fonte', function () {
    // Regressão do bug óbvio de implementar isto errado: se TJSP (RG sozinho) e antecedentes_sp
    // (RG completo: 3 campos) estão marcadas juntas e o usuário só tem `rg`, o TJSP fica
    // satisfeito mas antecedentes_sp NÃO — satisfazer por união deixaria a segunda cobrar sem
    // aviso, o mesmo defeito que este arquivo inteiro existe para fechar.
    $js = jsConsultaFontes();
    $inicio = strpos($js, 'function fontesComDocumentoPendente(');
    $fim = strpos($js, 'function ', $inicio + 1);
    $corpo = substr($js, $inicio, $fim - $inicio);

    expect($corpo)->toContain('fontesMarcadas().forEach')
        // Cada checkbox é testado com O SEU PRÓPRIO `grupos` (variável local por iteração do
        // forEach) — não existe um acumulador `gruposUniao` nem `some()` fora do loop por fonte.
        ->not->toContain('gruposUniao');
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
    // `uf` é também dado da PESSOA (lido antes do laço, desde 05/09/2026); o laço o reescreve com o
    // mesmo valor quando a fonte o pede como campo de alvo.
    foreach (collect(config('advocacia.requisitos_alvo'))->flatten()->unique()->reject(fn ($c) => $c === 'uf') as $campo) {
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

    // O handler cresceu (limite de fontes, pendências e Pix vêm antes): lê o corpo inteiro dele.
    $ini = (int) strpos($js, "btnExecutar.addEventListener('click'");
    $executar = substr($js, $ini, (int) strpos($js, 'enviarConsulta(fontes, participanteIds, clienteIds, dadosPf);', $ini) - $ini);
    expect($executar)->toContain('montarAlvosPayload()');
});
