<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\Bem;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O documento que uma fonte NOMEIA cruzado com o cadastro do usuário.
 *
 * 🔴 É a mesma lacuna da placa (2026-09-04), uma camada antes: `titular_telefone` devolve o CPF do
 * titular da linha e `titular_email` devolve uma lista de cadastros — e os dois só eram impressos.
 * Ninguém perguntava se aquele documento já é cliente, participante ou empresa própria de quem
 * está consultando, que é a pergunta que decide a diligência.
 *
 * ⚠️ **O selo diz QUEM é, nunca o quanto vale.** A força de cada afirmação continua vindo do
 * rótulo em volta: "CPF/CNPJ do titular" é a origem nomeando UMA pessoa; "Pessoas ligadas a este
 * e-mail" é uma lista sem método declarado, que o smoke de 2026-08-27 provou trazer quem não é
 * titular. Um selo igual nos dois seria a tela achatando essa diferença.
 */
function cruzResultado(User $user, Participante $alvo, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
}

function cruzAlvo(User $user, string $documento, string $nome = 'ALVO'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => $nome,
    ]);
}

/** @return array<string,string> label => valor, de todos os itens de um bloco. */
function itensDoBloco(array $blocos, string $chave): array
{
    $bloco = collect($blocos)->firstWhere('chave', $chave);

    return collect($bloco['itens'] ?? [])
        ->filter(fn ($i) => $i['valor'] !== null)
        ->mapWithKeys(fn ($i) => [$i['label'] => $i['valor']])
        ->all();
}

it('reconhece o titular do telefone como participante do usuario', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($user, '52998224725', 'MARIA TITULAR');

    $resultado = cruzResultado($user, $alvo, [
        'titular_telefone' => [
            'status' => 'OK',
            'telefone' => '11987654321',
            'titular_nome' => 'MARIA T',
            'titular_documento' => '52998224725',
        ],
    ]);

    $itens = itensDoBloco(app(ResultadoDetalhePresenter::class)->blocos($resultado), 'titular_telefone');

    expect($itens)->toHaveKey('No seu cadastro');
    expect($itens['No seu cadastro'])->toContain('MARIA TITULAR');
    expect($itens['No seu cadastro'])->toContain('participante');
});

it('reconhece a empresa propria como titular do telefone', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'razao_social' => 'MINHA EMPRESA LTDA',
        'is_empresa_propria' => true,
    ]);

    $resultado = cruzResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'OK', 'titular_documento' => '11222333000181'],
    ]);

    $itens = itensDoBloco(app(ResultadoDetalhePresenter::class)->blocos($resultado), 'titular_telefone');

    expect($itens['No seu cadastro'])->toContain('sua empresa');
});

it('nao cruza titular que pertence ao cadastro de outro usuario', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($outro, '52998224725', 'MARIA DE OUTRA CONTA');

    $resultado = cruzResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'OK', 'titular_documento' => '52998224725'],
    ]);

    $itens = itensDoBloco(app(ResultadoDetalhePresenter::class)->blocos($resultado), 'titular_telefone');

    expect($itens)->not->toHaveKey('No seu cadastro');
});

it('marca na LISTA do e-mail quem ja e do cadastro, sem promover ninguem a titular', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($user, '52998224725', 'MARIA LISTADA');

    $resultado = cruzResultado($user, $alvo, [
        'titular_email' => [
            'status' => 'OK',
            'candidatos' => [
                ['nome' => 'JOAO QUALQUER', 'documento' => '39053344705'],
                ['nome' => 'MARIA L', 'documento' => '52998224725'],
            ],
        ],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->firstWhere('chave', 'titular_email');
    $linhas = $bloco['listas'][0]['linhas'];

    expect($linhas[1])->toContain('MARIA LISTADA');
    // 🔴 A lista continua sendo lista: nenhum candidato vira "titular" por estar no cadastro.
    expect(implode(' ', $linhas))->not->toContain('Titular');
    expect($linhas[0])->not->toContain('No seu cadastro');
});

it('nao cruza o proprio alvo da consulta — o card ja e dele', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735', 'ALVO DA CONSULTA');

    $resultado = cruzResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'OK', 'titular_documento' => '11144477735'],
    ]);

    $itens = itensDoBloco(app(ResultadoDetalhePresenter::class)->blocos($resultado), 'titular_telefone');

    expect($itens)->not->toHaveKey('No seu cadastro');
});

it('reconhece o parente como cadastro do usuario na ficha investigativa', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($user, '52998224725', 'IRMA CADASTRADA');

    $resultado = cruzResultado($user, $alvo, [
        'investigativa_cpf' => [
            'status' => 'Positiva',
            'nome' => 'ALVO',
            'parentes' => [['nome' => 'IRMA C', 'cpf' => '52998224725', 'parentesco' => 'IRMAO']],
        ],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->firstWhere('chave', 'investigativa_cpf');
    $texto = json_encode($bloco, JSON_UNESCAPED_UNICODE);

    expect($texto)->toContain('IRMA CADASTRADA');
});

it('desenha o parente que ja e cadastro do usuario com a identidade dele no canvas', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    $irma = cruzAlvo($user, '52998224725', 'IRMA CADASTRADA');

    cruzResultado($user, $alvo, [
        'investigativa_cpf' => [
            'status' => 'Positiva',
            'nome' => 'ALVO',
            'parentes' => [['nome' => 'IRMA C', 'cpf' => '52998224725', 'parentesco' => 'IRMAO']],
        ],
    ]);

    $rede = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($user->id, '11144477735');
    $no = collect($rede['nos'])->firstWhere('id', 'pf_52998224725');

    expect($no)->not->toBeNull();
    // Sem `alvo`, o card do próprio cliente de quem consulta desenhava como um desconhecido.
    expect($no['alvo']['id'])->toBe($irma->id);
    expect($no['rotulo'])->toBe('IRMA CADASTRADA');
});

it('nao repete o nome quando o cadastro chama a pessoa do mesmo jeito que a base', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($user, '52998224725', 'MARIA APARECIDA SILVA');

    $resultado = cruzResultado($user, $alvo, [
        'titular_telefone' => [
            'status' => 'OK',
            'titular_nome' => 'Maria Aparecida Silva',
            'titular_documento' => '52998224725',
        ],
    ]);

    $itens = itensDoBloco(app(ResultadoDetalhePresenter::class)->blocos($resultado), 'titular_telefone');

    // Só o papel: o nome já está na linha de cima, e repeti-lo gasta metade do campo à toa.
    expect($itens['No seu cadastro'])->toBe('seu participante');
});

it('mostra o nome do cadastro quando a base abrevia', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($user, '52998224725', 'MARIA APARECIDA SILVA');

    $resultado = cruzResultado($user, $alvo, [
        'titular_telefone' => [
            'status' => 'OK',
            'titular_nome' => 'MARIA A S',
            'titular_documento' => '52998224725',
        ],
    ]);

    $itens = itensDoBloco(app(ResultadoDetalhePresenter::class)->blocos($resultado), 'titular_telefone');

    expect($itens['No seu cadastro'])->toBe('MARIA APARECIDA SILVA (seu participante)');
});

it('desenha o titular do telefone como pessoa, pendurada no NUMERO e nao no alvo', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    $titular = cruzAlvo($user, '52998224725', 'MARIA TITULAR');

    cruzResultado($user, $alvo, [
        'titular_telefone' => [
            'status' => 'OK',
            'telefone' => '67981625058',
            'titular_nome' => 'MARIA T',
            'titular_documento' => '52998224725',
        ],
    ]);

    $rede = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($user->id, '11144477735');
    $noTitular = collect($rede['nos'])->firstWhere('id', 'pf_52998224725');

    expect($noTitular)->not->toBeNull();
    expect($noTitular['alvo']['id'])->toBe($titular->id);

    // 🔴 A aresta sai do NÚMERO. A busca reversa não diz que a linha é do alvo da ficha — ela só
    // foi cobrada nela. Ligar alvo → titular afirmaria uma relação que a origem nunca declarou.
    $aresta = collect($rede['arestas'])->firstWhere('para', 'pf_52998224725');
    expect($aresta['de'])->toStartWith('info_telefone_');
    expect($aresta['confianca'])->toBe(Bem::CONFIANCA_INDICIO);

    // E o vínculo do alvo com o número é PROVENIÊNCIA: "foi consultado aqui", não "é o telefone dele".
    $doAlvo = collect($rede['arestas'])->first(fn ($a) => $a['para'] === $aresta['de'] && $a['de'] === 'pf_11144477735');
    expect($doAlvo['proveniencia'])->toBeTrue();
});

it('desenha os candidatos do e-mail como HIPOTESE, nunca como titular', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');
    cruzAlvo($user, '52998224725', 'MARIA LISTADA');

    cruzResultado($user, $alvo, [
        // 🔴 O endereço consultado NÃO vive no bloco: a fonte só devolve a lista. Ele fica em
        // `_alvo_contexto`, que é o requisito declarado desta fonte.
        '_alvo_contexto' => ['email' => 'alvo@example.test'],
        'titular_email' => [
            'status' => 'OK',
            'candidatos' => [
                ['nome' => 'JOAO QUALQUER', 'documento' => '39053344705'],
                ['nome' => 'MARIA L', 'documento' => '52998224725'],
            ],
        ],
    ]);

    $rede = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($user->id, '11144477735');

    $ids = array_column($rede['nos'], 'id');
    expect($ids)->toContain('pf_52998224725');
    expect($ids)->toContain('pf_39053344705');

    // 🔴 Tracejada: a origem associa sem dizer como, e o smoke de 2026-08-27 devolveu para um
    // endereço pessoal conhecido alguém que NÃO é o titular. Linha cheia leria como fato.
    foreach (['pf_52998224725', 'pf_39053344705'] as $id) {
        $aresta = collect($rede['arestas'])->firstWhere('para', $id);
        expect($aresta['hipotese'])->toBeTrue();
        expect($aresta['de'])->toStartWith('info_email_');
    }
});

it('desenha TODAS as buscas de telefone pagas do alvo, nao so a mais recente', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11144477735');

    // 🔴 Três consultas, três números, três titulares. A pergunta desta fonte é o CONTATO, não o
    // documento: ficar na mais recente engoliria duas consultas PAGAS sem dizer nada na tela.
    // Medido em produção 2026-09-04 no cliente 512, que tinha exatamente este cenário.
    foreach ([
        ['67999844366', '78738733153'],
        ['67993254105', '01340960109'],
        ['67996725360', '58046100153'],
    ] as [$telefone, $titular]) {
        cruzResultado($user, $alvo, [
            'titular_telefone' => [
                'status' => 'Positiva',
                'telefone' => $telefone,
                'titular_documento' => $titular,
            ],
        ]);
    }

    $rede = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($user->id, '11144477735');
    $ids = array_column($rede['nos'], 'id');

    foreach (['pf_78738733153', 'pf_01340960109', 'pf_58046100153'] as $id) {
        expect($ids)->toContain($id);
    }

    expect(collect($rede['nos'])->where('tipo_informacao', 'telefone')->count())->toBe(3);
});

/**
 * A busca por NOME é onde o selo mais decide, e era exatamente onde ele nunca acendia.
 *
 * 🔴 `carregarCruzamento` lia `busca_cpf_por_nome.documento` — chave que a fonte nunca gravou (ela
 * devolve `candidatos`). Homônimo é o caso NORMAL desta busca: entre onze CPFs indistinguíveis, o
 * que já é gente do usuário é justamente o que ele reconhece, e sem o selo a escolha era no chute.
 */
it('marca na lista da busca por nome o candidato que ja e do cadastro', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11222333000181', 'EMPRESA INVESTIGADA');
    cruzAlvo($user, '52998224725', 'MARIA DE SOUZA LIMA');

    $resultado = cruzResultado($user, $alvo, [
        'busca_cpf_por_nome' => [
            'status' => 'Positiva',
            'total_registros' => 2,
            'candidatos' => [
                ['cpf' => '52998224725', 'cpf_formatado' => '529.982.247-25', 'nome' => 'MARIA DE SOUZA LIMA'],
                ['cpf' => '11144477735', 'cpf_formatado' => '111.444.777-35', 'nome' => 'MARIA DE SOUZA'],
            ],
        ],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))
        ->firstWhere('chave', 'busca_cpf_por_nome');
    $linhas = $bloco['listas'][0]['linhas'];

    expect($linhas[0])->toContain('No seu cadastro: seu participante')
        // Nome repetido é ruído: quando o nome da origem bate com o do cadastro, só o PAPEL é novo.
        ->and($linhas[1])->not->toContain('No seu cadastro');
});

/**
 * A SAÍDA do CPF descoberto. Sem ela o achado morria na tela e o usuário o recadastrava à mão em
 * outra aba — redigitando o CPF que a origem já tinha devolvido.
 *
 * ⚠️ Quem já é gente do usuário não vira botão: ele tem ficha, e oferecer "guardar" ali convidaria
 * à duplicata que a invariante de identidade proíbe.
 */
it('oferece guardar so os candidatos que ainda nao estao no cadastro', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11222333000181', 'EMPRESA INVESTIGADA');
    cruzAlvo($user, '52998224725', 'MARIA DE SOUZA LIMA');

    $resultado = cruzResultado($user, $alvo, [
        'busca_cpf_por_nome' => [
            'status' => 'Positiva',
            'candidatos' => [
                ['cpf' => '52998224725', 'cpf_formatado' => '529.982.247-25', 'nome' => 'MARIA DE SOUZA LIMA'],
                ['cpf' => '11144477735', 'cpf_formatado' => '111.444.777-35', 'nome' => 'MARIA DE SOUZA', 'nascimento' => '04/03/1980'],
            ],
        ],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))
        ->firstWhere('chave', 'busca_cpf_por_nome');
    $acoes = $bloco['acoes_cadastro'];

    expect($acoes['itens'])->toHaveCount(1)
        ->and($acoes['itens'][0]['documento'])->toBe('11144477735')
        ->and($acoes['itens'][0]['detalhe'])->toContain('04/03/1980')
        // Participante alvo empresta o cliente dele: é sob quem o descoberto fica arquivado.
        ->and($acoes['cliente_id'])->toBe(donoTeste($user->id));
});

it('nao oferece guardar quando todo candidato ja e do cadastro', function () {
    $user = User::factory()->create();
    $alvo = cruzAlvo($user, '11222333000181', 'EMPRESA INVESTIGADA');
    cruzAlvo($user, '52998224725', 'MARIA DE SOUZA LIMA');

    $resultado = cruzResultado($user, $alvo, [
        'busca_cpf_por_nome' => [
            'status' => 'Positiva',
            'candidatos' => [['cpf' => '52998224725', 'cpf_formatado' => '529.982.247-25', 'nome' => 'MARIA DE SOUZA LIMA']],
        ],
    ]);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))
        ->firstWhere('chave', 'busca_cpf_por_nome');

    expect($bloco['acoes_cadastro'])->toBeNull();
});
