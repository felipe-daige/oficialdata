<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use App\Support\Bem;

/**
 * Pastas de folhas no canvas (docs/produtos/investigacao/README.md §22).
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. 🔴 **valor com dois donos NUNCA entra numa pasta** — o telefone compartilhado entre mãe e
 *    filho é o achado que justifica existir um canvas; escondê-lo apaga a resposta;
 * 2. 🔴 **sociedade e administração jamais viram pasta** — um sócio pendurado numa empresa só
 *    também é folha de grau 1, e recolhê-lo seria esconder o objeto do produto;
 * 3. a pasta fechada não deixa os itens no payload, e aberta reancora as linhas neles;
 * 4. o card fixado à mão e o removido do quadro continuam fora da pasta.
 *
 * `agruparFolhas()` é função pura sobre a rede derivada: nada aqui toca banco nem origem externa.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function grafoParaAgrupar(): GrafoService
{
    return app(GrafoService::class);
}

/** @return array<string,mixed> */
function noFolha(string $id, string $tipo, string $valor): array
{
    return [
        'id' => $id,
        'estado' => GrafoService::NO_INFORMACAO,
        'nivel' => 1,
        'documento' => null,
        'mascara' => null,
        'tipo_pessoa' => null,
        'tipo_informacao' => $tipo,
        'rotulo' => ucfirst($tipo),
        'sub' => $valor,
        'alvo' => null,
        'bem' => null,
        'meta' => [],
    ];
}

/** @return array<string,mixed> */
function arestaFolha(string $de, string $para, string $vinculo, ?string $confianca = null): array
{
    return [
        'id' => 'e_'.$de.'__'.$para.'__'.$vinculo,
        'de' => $de,
        'para' => $para,
        'vinculo' => $vinculo,
        'vinculo_rotulo' => 'Telefone associado',
        'confianca' => $confianca ?? Bem::CONFIANCA_INDICIO,
        'origem' => 'investigativa_cpf',
        'rotulo' => 'Telefone associado',
    ];
}

/**
 * Uma raiz com `$quantos` telefones pendurados.
 *
 * @return array{raiz: string, nos: list<array<string,mixed>>, arestas: list<array<string,mixed>>, truncado: bool}
 */
function redeComTelefones(int $quantos): array
{
    $nos = [[
        'id' => 'p_raiz', 'estado' => GrafoService::NO_RAIZ, 'nivel' => 0, 'documento' => '01234567890',
        'mascara' => null, 'tipo_pessoa' => 'PF', 'rotulo' => 'Alvo', 'sub' => null,
        'alvo' => null, 'bem' => null, 'meta' => [],
    ]];
    $arestas = [];

    for ($i = 1; $i <= $quantos; $i++) {
        $nos[] = noFolha('info_telefone_'.$i, 'telefone', '(67) 9999-000'.$i);
        $arestas[] = arestaFolha('p_raiz', 'info_telefone_'.$i, 'telefone_investigativo');
    }

    return ['raiz' => 'p_raiz', 'nos' => $nos, 'arestas' => $arestas, 'truncado' => false];
}

it('recolhe as folhas repetidas numa pasta fechada', function () {
    $saida = grafoParaAgrupar()->agruparFolhas(redeComTelefones(10), []);
    $porEstado = collect($saida['nos'])->groupBy('estado');

    // Fechada, a pasta NÃO deixa os itens no payload: eles viajam dentro dela.
    expect($porEstado->get(GrafoService::NO_INFORMACAO))->toBeNull()
        ->and($porEstado->get(GrafoService::NO_GRUPO))->toHaveCount(1);

    $pasta = collect($saida['nos'])->firstWhere('estado', GrafoService::NO_GRUPO);

    expect($pasta['rotulo'])->toBe('Telefones')
        ->and($pasta['sub'])->toBe('10 números')
        ->and($pasta['grupo']['total'])->toBe(10)
        ->and($pasta['grupo']['aberto'])->toBeFalse()
        ->and($pasta['grupo']['itens'])->toHaveCount(10)
        // Uma linha só sai da raiz: a que vai para a pasta.
        ->and($saida['arestas'])->toHaveCount(1)
        ->and($saida['arestas'][0]['para'])->toBe($pasta['id']);
});

it('deixa poucas folhas soltas, porque três cards não são bagunça', function () {
    $saida = grafoParaAgrupar()->agruparFolhas(redeComTelefones(3), []);

    expect(collect($saida['nos'])->where('estado', GrafoService::NO_GRUPO))->toHaveCount(0)
        ->and(collect($saida['nos'])->where('estado', GrafoService::NO_INFORMACAO))->toHaveCount(3);
});

it('mantém o atalho de titularidade no telefone solto e na lista da pasta fechada', function () {
    foreach ([1, 6] as $quantos) {
        $saida = grafoParaAgrupar()->agruparFolhas(redeComTelefones($quantos), []);
        $pasta = collect($saida['nos'])->firstWhere('estado', GrafoService::NO_GRUPO);
        $telefone = $pasta ? $pasta['grupo']['itens'][0]
            : collect($saida['nos'])->firstWhere('estado', GrafoService::NO_INFORMACAO);

        expect($telefone['titularidade_url'])
            ->toBe('/app/consultas?fonte=titular_telefone&documento=01234567890&telefone=67999990001');
    }
});

it('🔴 nunca recolhe o valor que tem dois donos', function () {
    $rede = redeComTelefones(6);
    // O sexto telefone ganha um SEGUNDO dono — é a coincidência que a tela existe para mostrar.
    $rede['nos'][] = [
        'id' => 'p_socia', 'estado' => GrafoService::NO_CONSULTAVEL, 'nivel' => 1,
        'documento' => '98765432100', 'mascara' => null, 'tipo_pessoa' => 'PF',
        'rotulo' => 'Sócia', 'sub' => null, 'alvo' => null, 'bem' => null, 'meta' => [],
    ];
    $rede['arestas'][] = arestaFolha('p_socia', 'info_telefone_6', 'telefone_investigativo');

    $saida = grafoParaAgrupar()->agruparFolhas($rede, []);
    $soltos = collect($saida['nos'])->where('estado', GrafoService::NO_INFORMACAO)->pluck('id');

    expect($soltos->all())->toBe(['info_telefone_6'])
        ->and(collect($saida['nos'])->firstWhere('estado', GrafoService::NO_GRUPO)['grupo']['total'])->toBe(5)
        // As DUAS linhas do telefone compartilhado continuam desenhadas.
        ->and(collect($saida['arestas'])->where('para', 'info_telefone_6'))->toHaveCount(2);
});

it('🔴 não recolhe sócio nem administrador', function () {
    $nos = [[
        'id' => 'p_raiz', 'estado' => GrafoService::NO_RAIZ, 'nivel' => 0, 'documento' => '01234567890',
        'mascara' => null, 'tipo_pessoa' => 'PF', 'rotulo' => 'Alvo', 'sub' => null,
        'alvo' => null, 'bem' => null, 'meta' => [],
    ]];
    $arestas = [];

    // Cinco empresas com UMA ligação cada: são folhas de grau 1 tanto quanto um telefone.
    foreach (range(1, 5) as $i) {
        $nos[] = [
            'id' => 'p_emp'.$i, 'estado' => GrafoService::NO_CONSULTAVEL, 'nivel' => 1,
            'documento' => '1234567800019'.$i, 'mascara' => null, 'tipo_pessoa' => 'PJ',
            'rotulo' => 'Empresa '.$i, 'sub' => null, 'alvo' => null, 'bem' => null, 'meta' => [],
        ];
        $arestas[] = arestaFolha('p_raiz', 'p_emp'.$i, $i > 3 ? 'administrador' : 'socio', Bem::CONFIANCA_REGISTRO_OFICIAL);
    }

    $saida = grafoParaAgrupar()->agruparFolhas(
        ['raiz' => 'p_raiz', 'nos' => $nos, 'arestas' => $arestas, 'truncado' => false],
        [],
    );

    expect(collect($saida['nos'])->where('estado', GrafoService::NO_GRUPO))->toHaveCount(0)
        ->and($saida['nos'])->toHaveCount(6)
        ->and($saida['arestas'])->toHaveCount(5);
});

it('abre a pasta e reancora as linhas nela', function () {
    $grafo = grafoParaAgrupar();
    $pastaId = $grafo->idGrupo('p_raiz', 'telefone');
    $saida = $grafo->agruparFolhas(redeComTelefones(10), [$pastaId]);

    expect(collect($saida['nos'])->where('estado', GrafoService::NO_INFORMACAO))->toHaveCount(10)
        ->and(collect($saida['nos'])->firstWhere('id', $pastaId)['grupo']['aberto'])->toBeTrue()
        // A raiz continua com UMA linha (para a pasta); os itens penduram na pasta, não nela.
        ->and(collect($saida['arestas'])->where('de', 'p_raiz'))->toHaveCount(1)
        ->and(collect($saida['arestas'])->where('de', $pastaId))->toHaveCount(10);
});

it('deixa fora o card que a pessoa fixou ou removeu', function () {
    $saida = grafoParaAgrupar()->agruparFolhas(
        redeComTelefones(10),
        [],
        ['info_telefone_2', 'info_telefone_7'],
    );

    expect(collect($saida['nos'])->where('estado', GrafoService::NO_INFORMACAO)->pluck('id')->all())
        ->toBe(['info_telefone_2', 'info_telefone_7'])
        ->and(collect($saida['nos'])->firstWhere('estado', GrafoService::NO_GRUPO)['grupo']['total'])->toBe(8);
});

it('🔴 a linha da pasta carrega a evidência mais fraca dela', function () {
    $rede = redeComTelefones(5);
    // Um dos cinco é telefone publicado na Receita (cadastro oficial); os outros são pista.
    $rede['arestas'][0] = arestaFolha('p_raiz', 'info_telefone_1', 'contato_telefonico', Bem::CONFIANCA_REGISTRO_OFICIAL);

    $saida = grafoParaAgrupar()->agruparFolhas($rede, []);

    // Pintar a linha de cadastro oficial faria uma pasta de um dado oficial e quatro pistas se
    // apresentar inteira como cadastro.
    expect($saida['arestas'][0]['confianca'])->toBe(Bem::CONFIANCA_INDICIO);
});

it('recolhe as matrículas do ONR pelo OBJETO, não pelo vínculo', function () {
    // A pesquisa prévia grava vínculo INDETERMINADO de propósito (não afirma o papel do alvo na
    // matrícula). Lendo o vínculo, as 18 matrículas cairiam fora de qualquer família.
    $nos = [[
        'id' => 'p_raiz', 'estado' => GrafoService::NO_RAIZ, 'nivel' => 0, 'documento' => '01234567890',
        'mascara' => null, 'tipo_pessoa' => 'PF', 'rotulo' => 'Alvo', 'sub' => null,
        'alvo' => null, 'bem' => null, 'meta' => [],
    ]];
    $arestas = [];

    foreach (range(1, 18) as $i) {
        $nos[] = [
            'id' => 'bem_'.$i, 'estado' => GrafoService::NO_BEM, 'nivel' => 1, 'documento' => null,
            'mascara' => null, 'tipo_pessoa' => null, 'rotulo' => 'Matrícula '.$i,
            'sub' => 'Dourados — 1ª circunscrição', 'alvo' => null,
            'bem' => ['tipo' => Bem::TIPO_IMOVEL_URBANO, 'tipo_rotulo' => 'Imóvel urbano'], 'meta' => [],
        ];
        $arestas[] = arestaFolha('p_raiz', 'bem_'.$i, Bem::VINCULO_INDETERMINADO);
    }

    $saida = grafoParaAgrupar()->agruparFolhas(
        ['raiz' => 'p_raiz', 'nos' => $nos, 'arestas' => $arestas, 'truncado' => false],
        [],
    );
    $pasta = collect($saida['nos'])->firstWhere('estado', GrafoService::NO_GRUPO);

    expect($pasta['rotulo'])->toBe('Imóveis')
        ->and($pasta['sub'])->toBe('18 matrículas')
        // O card da pasta mostra o que identifica cada matrícula, não o rótulo genérico do tipo.
        ->and($pasta['grupo']['itens'][0]['rotulo'])->toBe('Matrícula 1');
});

/**
 * Uma ficha investigativa real, do tamanho que a origem entrega: 10 telefones, 5 e-mails e 6
 * endereços num CPF só. É o volume que motivou a pasta.
 */
function investigacaoComFichaInvestigativa(User $user): Investigacao
{
    config()->set('rfb.enriquecimento_max', 0);

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '52998224725',
        'razao_social' => 'PESSOA TESTE',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => ['investigativa_cpf'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 't',
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            'investigativa_cpf' => [
                'status' => 'Positiva',
                'nome' => 'PESSOA TESTE',
                'telefones' => collect(range(1, 10))->map(fn ($i) => [
                    'numero' => '6799990'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'tipo' => 'proprietario',
                ])->all(),
                'emails' => collect(range(1, 5))->map(fn ($i) => 'pessoa'.$i.'@example.test')->all(),
                'enderecos' => [
                    'R HAYEL BON FAKER, 2277 -  - JD S PEDRO, DOURADOS-MS 79810050',
                    'R ZERBINI, 906 - RES SALVATOR C 2 - CH CACHOEIRA, CAMPO GRANDE-MS 79040040',
                    'R DA PAZ, 129 - AP 75 - CENTRO, CAMPO GRANDE-MS 79002190',
                    'AV MARCELINO PIRES, 973 -  - CENTRO, DOURADOS-MS 79800002',
                    'R SOITI NAKATA, 279 -  - GUIRAY, IVINHEMA-MS 79740000',
                    'R IZZAT BUSSUAN, 430 -  - JD ITAIPU, DOURADOS-MS 79824150',
                ],
            ],
        ],
    ]);

    return Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Rede de teste',
        'alvo_documento' => '52998224725',
    ]);
}

it('a ficha investigativa chega ao quadro em três pastas, não em vinte e um cards', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $investigacao = investigacaoComFichaInvestigativa($user);

    $grafo = app(GrafoService::class)->montarInvestigacao($user->id, $investigacao);
    $pastas = collect($grafo['nos'])->where('estado', GrafoService::NO_GRUPO);

    expect($pastas->pluck('sub')->sort()->values()->all())
        ->toBe(['10 números', '5 e-mails', '6 locais'])
        // Nenhuma folha solta: as 21 estão dentro das três pastas.
        ->and(collect($grafo['nos'])->where('estado', GrafoService::NO_INFORMACAO))->toHaveCount(0);
});

it('🔴 o endereço da fonte investigativa passa a ter prévia de mapa', function () {
    // O defeito relatado: no MESMO quadro, o "Endereço cadastral" da RFB mostrava a fachada e os
    // seis endereços da ficha investigativa mostravam texto. A causa era esta — sem as partes,
    // `PreviaLocalizacao::preparar()` nunca era chamada e o nó nascia sem token.
    config()->set('mapas.ativo', true);
    config()->set('mapas.chave_web', 'chave-de-teste');

    $user = User::factory()->create(['is_admin' => true]);
    $investigacao = investigacaoComFichaInvestigativa($user);

    $pasta = collect(app(GrafoService::class)->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('tipo_informacao', 'localizacao');

    expect($pasta['previa']['token'] ?? null)->toBeString()
        // A linha do card já sai legível, no mesmo formato que a RFB escreve.
        ->and($pasta['grupo']['itens'][0]['rotulo'])
        ->toBe('Rua Hayel Bon Faker, 2277, Jardim S Pedro — Dourados/MS — 79810050')
        ->and($pasta['grupo']['itens'][0]['previa']['token'] ?? null)->toBeString();
});

it('abre e fecha a pasta pelo endpoint, sem cobrar nada', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $investigacao = investigacaoComFichaInvestigativa($user);
    $servico = app(GrafoService::class);

    $pasta = collect($servico->montarInvestigacao($user->id, $investigacao)['nos'])
        ->firstWhere('tipo_informacao', 'telefone');

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/informacoes/expandir", ['no_id' => $pasta['id']])
        ->assertOk()
        ->assertJson(['success' => true, 'aberta' => true]);

    expect(collect($servico->montarInvestigacao($user->id, $investigacao->fresh())['nos'])
        ->where('tipo_informacao', 'telefone')
        ->where('estado', GrafoService::NO_INFORMACAO))->toHaveCount(10);

    // O mesmo POST fecha: é interruptor, não escrita irreversível.
    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/informacoes/expandir", ['no_id' => $pasta['id']])
        ->assertOk()
        ->assertJson(['success' => true, 'aberta' => false]);
});

it('recusa id de pasta que não existe nesta investigação', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $investigacao = investigacaoComFichaInvestigativa($user);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/informacoes/expandir", [
            'no_id' => 'grp_'.str_repeat('a', 14),
        ])
        ->assertStatus(422);

    expect($investigacao->fresh()->expansoesInformacoes())->toBe([]);
});
