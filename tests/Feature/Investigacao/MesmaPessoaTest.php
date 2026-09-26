<?php

use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A mesma pessoa entrando duas vezes por caminhos diferentes.
 *
 * Medido na investigação 4 (2026-08-26): a Receita publica a sócia como `LENITA DE CAMPOS` e o
 * agregador devolve a mãe como `LENITA ATANAZIO DE CAMPOS`. Uma mulher, dois nós — e o da mãe era
 * beco sem saída, porque parente sem CPF não se consulta. As relações dela ficavam partidas: a
 * maternidade num nó, a sociedade no outro.
 */
function contextoMesmaPessoa(): array
{
    $user = User::factory()->create(['is_admin' => true]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Caso Lenita',
        'alvo_tipo' => 'documento',
        'alvo_documento' => '01540022838',
    ]);

    return [$user, $investigacao];
}

/**
 * Os dois nós do caso, do jeito que a derivação os entrega ao passo de identidade.
 *
 * @return array<string, array<string, mixed>>
 */
function nosMesmaPessoa(string $nomeCitado = 'LENITA ATANAZIO DE CAMPOS', string $nomeComCpf = 'LENITA DE CAMPOS'): array
{
    return [
        'info_pessoa_relacionada_x' => [
            'id' => 'info_pessoa_relacionada_x', 'estado' => 'informacao',
            'tipo_informacao' => 'pessoa_relacionada', 'documento' => null,
            'rotulo' => $nomeCitado, 'sub' => 'Mãe', 'meta' => [], 'nivel' => 1,
            'mascara' => null, 'tipo_pessoa' => null, 'alvo' => null, 'bem' => null,
        ],
        'pf_16823362987' => [
            'id' => 'pf_16823362987', 'estado' => 'consultavel', 'tipo_informacao' => null,
            'documento' => '16823362987', 'rotulo' => $nomeComCpf,
            'sub' => '168.233.629-87', 'meta' => [], 'nivel' => 1,
            'mascara' => null, 'tipo_pessoa' => 'PF', 'alvo' => null, 'bem' => null,
        ],
    ];
}

function chamarPrivado(string $metodo, array $args): mixed
{
    $reflexao = new ReflectionMethod(GrafoService::class, $metodo);
    $reflexao->setAccessible(true);

    return $reflexao->invokeArgs(app(GrafoService::class), $args);
}

function declararCitada(User $user, Investigacao $investigacao, string $nome, string $documento, string $decisao = IdentidadeDeclarada::CONFIRMADA): IdentidadeDeclarada
{
    return IdentidadeDeclarada::create([
        'user_id' => $user->id,
        'mascara' => IdentidadeDeclarada::CITADA,
        'nome_canonico' => NomeCanonico::normalizar($nome),
        'documento' => $documento,
        'decisao' => $decisao,
        'investigacao_id' => $investigacao->id,
    ]);
}

it('a declaração de pessoa citada carrega o sentinela, nunca uma máscara', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    declararCitada($user, $investigacao, 'LENITA ATANAZIO DE CAMPOS', '16823362987');

    [$nos, $renomeados] = chamarPrivado('fundirPessoasCitadas', [$user->id, $investigacao->id, nosMesmaPessoa()]);

    expect($renomeados)->toBe(['info_pessoa_relacionada_x' => 'pf_16823362987'])
        ->and($nos)->not->toHaveKey('info_pessoa_relacionada_x')
        // O card fica com o nome mais completo das duas origens, e o outro não some.
        ->and($nos['pf_16823362987']['rotulo'])->toBe('LENITA ATANAZIO DE CAMPOS')
        ->and($nos['pf_16823362987']['meta']['tambem_aparece_como'])->toBe('LENITA DE CAMPOS')
        // O nome veio do AGREGADOR: rotulá-lo "Nome na Receita" seria procedência falsa.
        ->and($nos['pf_16823362987']['meta'])->not->toHaveKey('nome_origem');
});

/**
 * O caso Lenita pelo lado do QSA: a Receita publica a sócia MASCARADA, e o CPF inteiro dela já
 * está no quadro porque o agregador a trouxe como mãe da investigada.
 *
 * @return array{0: array<string, array<string,mixed>>, 1: array<string, array<string,mixed>>}
 */
function quadroSociaMascarada(string $nomeSocia = 'LENITA DE CAMPOS', string $nomeMae = 'LENITA ATANAZIO DE CAMPOS', bool $mesmaEmpresa = false): array
{
    $mascara = ParticipacaoSocietaria::mascara('16823362987');
    $socia = app(GrafoService::class)->idMascarado($mascara, $nomeSocia);

    $nos = [
        $socia => [
            'id' => $socia, 'estado' => GrafoService::NO_INCOMPLETO, 'tipo_informacao' => null,
            'documento' => null, 'rotulo' => $nomeSocia, 'sub' => 'CPF '.$mascara,
            'meta' => ['qualificacao' => 'Sócio-Administrador'], 'nivel' => 2,
            'mascara' => $mascara, 'tipo_pessoa' => 'PF', 'alvo' => null, 'bem' => null,
        ],
        'pf_16823362987' => nosMesmaPessoa(nomeComCpf: $nomeMae)['pf_16823362987'],
        'pj_45675379000178' => [
            'id' => 'pj_45675379000178', 'estado' => 'consultavel', 'documento' => '45675379000178',
            'rotulo' => 'DEVECCHI & CAMPOS LTDA', 'meta' => [], 'mascara' => null, 'tipo_pessoa' => 'PJ',
        ],
    ];

    $arestas = [
        'a1' => ['id' => 'a1', 'de' => $socia, 'para' => 'pj_45675379000178', 'vinculo' => 'socio'],
    ];

    if ($mesmaEmpresa) {
        $arestas['a2'] = ['id' => 'a2', 'de' => 'pf_16823362987', 'para' => 'pj_45675379000178', 'vinculo' => 'socio'];
    }

    return [$nos, $arestas];
}

it('identifica sozinho a sócia mascarada cujo CPF já está no quadro com nome compatível', function () {
    [$nos, $arestas] = quadroSociaMascarada();
    $socia = array_key_first($nos);

    [$nos, $renomeados] = chamarPrivado('promoverPeloQuadro', [$nos, $arestas, []]);

    expect($renomeados)->toBe([$socia => 'pf_16823362987'])
        ->and($nos)->not->toHaveKey($socia)
        ->and($nos['pf_16823362987']['identificacao']['origem'])->toBe('automatica')
        ->and($nos['pf_16823362987']['identificacao']['no_id'])->toBe($socia)
        ->and($nos['pf_16823362987']['identificacao']['nome'])->toBe('LENITA DE CAMPOS')
        ->and($nos['pf_16823362987']['rotulo'])->toBe('LENITA ATANAZIO DE CAMPOS')
        ->and($nos['pf_16823362987']['meta']['nome_origem'])->toBe('LENITA DE CAMPOS')
        ->and($nos['pf_16823362987']['meta']['tambem_aparece_como'])->toBe('LENITA DE CAMPOS');
});

it('identifica pela mesma sociedade mesmo quando o cadastro abrevia o nome a um token', function () {
    // "Lucia" não passa em `abreviacao()` (um nome só casaria com toda Lucia do país). O que
    // decide aqui é a SOCIEDADE: a base da Receita já aponta este CPF como sócio da empresa.
    [$nos, $arestas] = quadroSociaMascarada('LENITA ATANAZIO DE CAMPOS', 'Lenita', mesmaEmpresa: true);

    [$nos, $renomeados] = chamarPrivado('promoverPeloQuadro', [$nos, $arestas, []]);

    expect($renomeados)->toHaveCount(1)
        ->and($nos['pf_16823362987']['rotulo'])->toBe('LENITA ATANAZIO DE CAMPOS')
        ->and($nos['pf_16823362987']['meta']['tambem_aparece_como'])->toBe('Lenita');
});

it('não identifica sozinho quando só a máscara bate', function () {
    // Nome incompatível e nenhuma sociedade em comum: sobra ~1 em 1.000, e a tela pergunta.
    [$nos, $arestas] = quadroSociaMascarada('LENITA DE CAMPOS', 'MARIA SOUZA');

    [$nos, $renomeados] = chamarPrivado('promoverPeloQuadro', [$nos, $arestas, []]);

    expect($renomeados)->toBe([])
        ->and($nos['pf_16823362987'])->not->toHaveKey('identificacao');
});

it('não identifica sozinho quando dois CPFs do quadro têm a mesma máscara', function () {
    [$nos, $arestas] = quadroSociaMascarada();
    $nos['pf_99923362930'] = ['id' => 'pf_99923362930', 'documento' => '99923362930', 'rotulo' => 'LENITA DE CAMPOS']
        + $nos['pf_16823362987'];

    [, $renomeados] = chamarPrivado('promoverPeloQuadro', [$nos, $arestas, []]);

    expect($renomeados)->toBe([]);
});

it('não identifica sozinho o CPF que o usuário já recusou para aquela sócia', function () {
    [$nos, $arestas] = quadroSociaMascarada();
    $socia = $nos[array_key_first($nos)];
    $chave = $socia['mascara'].'|'.NomeCanonico::normalizar($socia['rotulo']);

    [, $renomeados] = chamarPrivado('promoverPeloQuadro', [$nos, $arestas, [$chave => ['16823362987']]]);

    expect($renomeados)->toBe([]);
});

it('declaração de sócio mascarado não funde citação homônima', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    // 🔴 O fluxo do sócio mascarado grava a máscara que a RECEITA publicou. Ela é evidência de
    // origem e vale só lá: sem o sentinela separando as duas populações, confirmar uma sócia
    // fundia, sozinha e em silêncio, qualquer citação com o mesmo nome — em qualquer quadro.
    IdentidadeDeclarada::create([
        'user_id' => $user->id,
        'mascara' => ParticipacaoSocietaria::mascara('16823362987'),
        'nome_canonico' => NomeCanonico::normalizar('LENITA ATANAZIO DE CAMPOS'),
        'documento' => '16823362987',
        'decisao' => IdentidadeDeclarada::CONFIRMADA,
        'investigacao_id' => $investigacao->id,
    ]);

    [$nos, $renomeados] = chamarPrivado('fundirPessoasCitadas', [$user->id, $investigacao->id, nosMesmaPessoa()]);

    expect($renomeados)->toBe([])
        ->and($nos['pf_16823362987']['meta'])->not->toHaveKey('mesma_pessoa');
});

it('nome com dois CPFs confirmados não funde nada', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    // Duas homônimas, cada uma reconhecida no seu quadro. Deixar a última linha gravada vencer é
    // escolher no escuro entre duas — o mesmo que a sugestão se recusa a fazer ao perguntar.
    declararCitada($user, $investigacao, 'LENITA ATANAZIO DE CAMPOS', '16823362987');
    declararCitada($user, $investigacao, 'LENITA ATANAZIO DE CAMPOS', '01540022838');

    [$nos, $renomeados] = chamarPrivado('fundirPessoasCitadas', [$user->id, $investigacao->id, nosMesmaPessoa()]);

    expect($renomeados)->toBe([])
        ->and($nos)->toHaveKey('info_pessoa_relacionada_x');
});

it('o endpoint recusa CPF que a derivação não sugeriu', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    // Sem o nó e sem a sugestão, o par vindo do navegador não vale nada — senão este endpoint
    // viraria "cole este nome neste CPF".
    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/mesma-pessoa", [
            'no_id' => 'info_pessoa_relacionada_naoexiste',
            'documento' => '16823362987',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'Este nó não tem essa sugestão de identidade.');

    expect(IdentidadeDeclarada::count())->toBe(0);
});

it('o endpoint recusa CPF inválido antes de olhar o nó', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/mesma-pessoa", [
            'no_id' => 'info_pessoa_relacionada_qualquer',
            'documento' => '11111111111',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'CPF inválido.');
});

it('a fusão não vale para investigação de outro usuário', function () {
    [, $investigacao] = contextoMesmaPessoa();
    $intruso = User::factory()->create(['is_admin' => true]);

    $this->actingAs($intruso)
        ->postJson("/app/investigacao/{$investigacao->id}/mesma-pessoa", [
            'no_id' => 'info_pessoa_relacionada_x',
            'documento' => '16823362987',
        ])
        ->assertStatus(404);
});

it('a fusão é do ator, o mesmo escopo que o grafo lê', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    declararCitada($user, $investigacao, 'LENITA ATANAZIO DE CAMPOS', '16823362987');

    // `GrafoService::fundirPessoasCitadas` consulta com `doUsuario($userId)`, e o userId que chega
    // é o do ATOR. Gravar sob outro id faria a fusão sumir do canvas sem ninguém entender.
    [, $doAtor] = chamarPrivado('fundirPessoasCitadas', [$user->id, $investigacao->id, nosMesmaPessoa()]);
    [, $deOutro] = chamarPrivado('fundirPessoasCitadas', [$user->id + 999, $investigacao->id, nosMesmaPessoa()]);

    expect($doAtor)->toHaveCount(1)
        ->and($deOutro)->toBe([]);
});

it('a pergunta aparece nos DOIS cards, e os dois declaram a mesma coisa', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    [$saida, $arestas] = chamarPrivado('sugerirPessoaJaNoQuadro', [$user->id, $investigacao->id, nosMesmaPessoa(), []]);

    // 🔴 A hipótese é simétrica: marcar só o lado citado deixava a linha tracejada chegar num card
    // que não falava dela, e metade dos cliques possíveis não existia.
    expect($saida['info_pessoa_relacionada_x']['pede_acao'])->toBe('mesma_pessoa')
        ->and($saida['pf_16823362987']['pede_acao'])->toBe('mesma_pessoa');

    // Cada card mostra o OUTRO lado — e o que identifica o outro muda de natureza: um tem CPF, o
    // outro é uma citação sem documento, identificada pela relação.
    expect($saida['info_pessoa_relacionada_x']['sugestoes_pessoa'][0]['nome'])->toBe('LENITA DE CAMPOS')
        ->and($saida['info_pessoa_relacionada_x']['sugestoes_pessoa'][0]['sub'])->toBe('168.233.629-87')
        ->and($saida['pf_16823362987']['sugestoes_pessoa'][0]['nome'])->toBe('LENITA ATANAZIO DE CAMPOS')
        ->and($saida['pf_16823362987']['sugestoes_pessoa'][0]['sub'])->toBe('Mãe');

    // 🔴 Os dois declaram a MESMA coisa: é o que deixa o endpoint tratar as duas direções com um
    // caminho só. Usar o rótulo do card onde se clicou gravaria sob a chave errada, e a fusão não
    // aconteceria ao reabrir o quadro.
    foreach (['info_pessoa_relacionada_x', 'pf_16823362987'] as $id) {
        expect($saida[$id]['sugestoes_pessoa'][0]['nome_citado'])->toBe('LENITA ATANAZIO DE CAMPOS')
            ->and($saida[$id]['sugestoes_pessoa'][0]['documento'])->toBe('16823362987');
    }

    // Uma linha só entre os dois, tracejada.
    expect($arestas)->toHaveCount(1)
        ->and(reset($arestas)['hipotese'])->toBeTrue()
        ->and(reset($arestas)['vinculo'])->toBe('possivel_mesma_pessoa');
});

it('"não é ela" não volta a perguntar na próxima abertura', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    declararCitada($user, $investigacao, 'LENITA ATANAZIO DE CAMPOS', '16823362987', IdentidadeDeclarada::RECUSADA);

    [$saida, $arestas] = chamarPrivado('sugerirPessoaJaNoQuadro', [$user->id, $investigacao->id, nosMesmaPessoa(), []]);

    expect($saida['info_pessoa_relacionada_x'])->not->toHaveKey('sugestoes_pessoa')
        ->and($saida['info_pessoa_relacionada_x'])->not->toHaveKey('pede_acao')
        ->and($saida['pf_16823362987'])->not->toHaveKey('pede_acao')
        ->and($arestas)->toBe([]);
});

it('parente já desenhado não é sugerido como a mesma pessoa', function () {
    [$user, $investigacao] = contextoMesmaPessoa();

    // 🔴 Pai e filho de nome IDÊNTICO — o normal no Brasil, sem `JUNIOR` nenhum. `NomeCompativel`
    // casa os dois, e sem esta trava o card oferecia fundir a pessoa com o próprio pai: a aresta
    // `pai_informado` passava a sair e chegar no mesmo nó.
    $nos = nosMesmaPessoa('ANTONIO CARLOS FERREIRA', 'ANTONIO CARLOS FERREIRA');
    $arestas = ['e_pai' => [
        'id' => 'e_pai', 'de' => 'pf_16823362987', 'para' => 'info_pessoa_relacionada_x',
        'vinculo' => 'pai_informado',
    ]];

    [$saida, $saidaArestas] = chamarPrivado('sugerirPessoaJaNoQuadro', [$user->id, $investigacao->id, $nos, $arestas]);

    expect($saida['info_pessoa_relacionada_x'])->not->toHaveKey('sugestoes_pessoa')
        ->and($saida['pf_16823362987'])->not->toHaveKey('pede_acao')
        ->and($saidaArestas)->toHaveCount(1);
});

it('fusão que junta as duas pontas de uma linha não deixa laço', function () {
    $arestas = ['e_pai' => [
        'id' => 'e_pai', 'de' => 'pf_16823362987', 'para' => 'info_pessoa_relacionada_x',
        'vinculo' => 'pai_informado',
    ]];

    $saida = chamarPrivado('reapontarArestas', [
        $arestas,
        ['info_pessoa_relacionada_x' => 'pf_16823362987'],
    ]);

    // "Pai informado" saindo e chegando na mesma pessoa não é relação: é ruído que o quadro
    // desenharia como fato.
    expect($saida)->toBe([]);
});

// 🔴 A declaração do sócio mascarado atravessa quadros porque a máscara publicada viaja com ela e
// é reconferida do outro lado. Aqui o que sustenta a resposta é o NOME, que não é chave: valer em
// todo quadro faria "esta mãe é aquele CPF", dita uma vez, fundir um homônimo do outro lado do
// acervo sem ninguém perguntar.
it('a fusão de citada não atravessa investigações', function () {
    [$user, $investigacao] = contextoMesmaPessoa();
    $outra = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Outro caso',
        'alvo_tipo' => 'documento',
        'alvo_documento' => '16823362987',
    ]);

    declararCitada($user, $investigacao, 'LENITA ATANAZIO DE CAMPOS', '16823362987');

    [, $noQuadroDela] = chamarPrivado('fundirPessoasCitadas', [$user->id, $investigacao->id, nosMesmaPessoa()]);
    [, $noOutroQuadro] = chamarPrivado('fundirPessoasCitadas', [$user->id, $outra->id, nosMesmaPessoa()]);
    // Prévia fora de qualquer quadro (`derivarLocalMascarado`) não lê declaração de citada nenhuma.
    [, $semQuadro] = chamarPrivado('fundirPessoasCitadas', [$user->id, null, nosMesmaPessoa()]);

    expect($noQuadroDela)->toHaveCount(1)
        ->and($noOutroQuadro)->toBe([])
        ->and($semQuadro)->toBe([]);
});

// 🔴 Nome não é chave: o pai de um alvo e o pai homônimo de outro viravam UM nó, e o quadro
// afirmava que os dois alvos são irmãos. O id agora carrega a origem da citação.
it('citação homônima de alvos diferentes não vira um nó só', function () {
    $grafo = app(GrafoService::class);

    expect($grafo->idInformacao('pessoa_relacionada', 'MARIA DE SOUZA|pf_16823362987'))
        ->not->toBe($grafo->idInformacao('pessoa_relacionada', 'MARIA DE SOUZA|pf_01540022838'))
        // Mesma origem, mesmo nome: continua sendo um nó só.
        ->and($grafo->idInformacao('pessoa_relacionada', 'MARIA DE SOUZA|pf_16823362987'))
        ->toBe($grafo->idInformacao('pessoa_relacionada', 'MARIA DE SOUZA|pf_16823362987'));
});
