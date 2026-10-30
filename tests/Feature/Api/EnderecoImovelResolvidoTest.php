<?php

use App\Models\CartorioServentia;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoRegistradoresCertidao;
use App\Services\Api\EspecificacaoRegistradoresMatricula;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\SaldoService;
use App\Support\Api\CamposDeAlvo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Endereçamento do pedido registral pela API: CNS, CNM ou cidade de serventia única, resolvidos
 * UMA vez no {@see CamposDeAlvo}, que é por onde o orçamento e o endpoint que cobra leem o alvo.
 *
 * 🔴 O que estes testes protegem é dinheiro de terceiro: o emolumento sai da nossa conta no portal
 * e ato registral NÃO ESTORNA. Endereçamento incerto tem de virar recusa de graça, com o motivo e
 * os candidatos que o cliente copia — nunca um pedido chutado na serventia errada.
 *
 * ⚠️ Nenhum teste aqui pode encostar na rede: a cotação de emolumento (`CotacaoRiDigital`) sai
 * para o portal do ONR. Por isso a prova da resolução é feita sobre o alvo que os dois controllers
 * montam (mesmo precedente de `ConsultaApiTest`), e os testes HTTP ficam nos caminhos que morrem
 * antes do gate de rede da matriz.
 */
function contaEnderecoImovel(): array
{
    // Admin: a certidão de inteiro teor é só de teste interno desde 2026-10-16 (`somenteAdmin`).
    $owner = User::factory()->create(['empresa' => 'Endereço do Imóvel', 'is_admin' => true]);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    // `participantes.cliente_id` é NOT NULL e o middleware que cria a empresa própria é do `web`.
    Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Parceiro RI',
        'razao_social' => 'Parceiro RI',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    // Saldo de COMPRA: é o que libera as fontes de emolumento (`ExigeDeposito`) e o que torna
    // "nenhuma transação nova" uma asserção de dinheiro, não de conta vazia.
    app(SaldoService::class)->add($owner, 500.0, type: 'purchase', description: 'Teste');

    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', [
        'consultas:certidao-inteiro-teor',
    ])['texto'];

    return [$owner, $texto];
}

/** Linha medida da tabela de serventias; os defaults são Niterói/RJ no serviço de matrícula. */
function linhaEnderecoServentia(array $sobrepor = []): array
{
    return array_merge([
        'servico' => 'matricula',
        'uf' => 'RJ',
        'municipio' => 'NITERÓI',
        'municipio_slug' => 'niteroi',
        'opcao_cidade' => 'NITERÓI',
        'cidade_base_slug' => 'niteroi',
        'ordinal' => 1,
        'nome' => 'Registro de Imóveis',
        'enderecavel' => true,
        'id_cidade_portal' => 3303302,
        'id_portal' => 1,
        'atende' => true,
        'cns' => null,
        'medido_em' => '2026-10-29',
    ], $sobrepor);
}

/** Duas serventias endereçáveis, a 1ª com CNS lido — o caso de endereçamento por CNS. */
function semearEnderecoDourados(string $servico = 'matricula'): void
{
    foreach ([[1, '062661'], [2, null]] as [$ordinal, $cns]) {
        CartorioServentia::create(linhaEnderecoServentia([
            'servico' => $servico,
            'uf' => 'MS',
            'municipio' => 'DOURADOS',
            'municipio_slug' => 'dourados',
            'opcao_cidade' => 'DOURADOS',
            'cidade_base_slug' => 'dourados',
            'ordinal' => $ordinal,
            'nome' => $ordinal.'º Ofício de Registro de Imóveis de Dourados',
            'cns' => $cns,
            'id_cidade_portal' => 5003702,
            'id_portal' => $ordinal,
        ]));
    }
}

/**
 * As oito `opcao_cidade` reais de Niterói, duas delas "2º RI": é a grafia composta que as separa,
 * e é por isso que o candidato precisa carregar o `imovel_municipio` exato.
 *
 * Semeado nos DOIS serviços porque a cobertura da certidão contém a da matrícula: o alvo é montado
 * aqui com a spec da visualização e o POST vai na certidão, e serventia medida só num deles faria
 * os dois caminhos darem motivos diferentes para o mesmo imóvel.
 */
function semearEnderecoNiteroi(): void
{
    $opcoes = [
        ['NITERÓI - 14º REGISTRO DE IMÓVEIS DA 5º CIRCUNSCRIÇÃO', 14],
        ['NITERÓI - 15º REGISTRO DE IMÓVEIS DA 6º CIRCUNSCRIÇÃO', 15],
        ['NITERÓI - 16º REGISTRO DE IMÓVEIS DA 7º CIRCUNSCRIÇÃO', 16],
        ['NITERÓI - 2º REGISTRO DE IMÓVEIS DA 1º CIRCUNSCRIÇÃO', 2],
        ['NITERÓI - 2º REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO (ANTIGO 6°RGI DE NITERÓI)', 2],
        ['NITERÓI - 4º REGISTRO DE IMÓVEIS (ANTIGO 18°RGI DE NITERÓI)', 4],
        ['NITERÓI - 7º REGISTRO DE IMÓVEIS', 7],
        ['NITERÓI - 9º REGISTRO DE IMÓVEIS DA 3º CIRCUNSCRIÇÃO', 9],
    ];

    foreach (['matricula', 'certidao'] as $servico) {
        foreach ($opcoes as $i => [$opcao, $ordinal]) {
            CartorioServentia::create(linhaEnderecoServentia([
                'servico' => $servico,
                'opcao_cidade' => $opcao,
                'ordinal' => $ordinal,
                'nome' => $ordinal.'º Registro de Imóveis de Niterói',
                'id_portal' => $i + 1,
            ]));
        }
    }
}

/** O alvo como os DOIS controllers o montam, para o slug pedido. */
function alvoEnderecoDe(array $payload, string $slug = 'visualizacao-matricula', string $caminho = '/v1/consultas'): array
{
    $spec = app(CatalogoApisProprias::class)->porSlug($slug);

    return CamposDeAlvo::daRequisicao(Request::create("{$caminho}/{$slug}", 'POST', $payload), $spec);
}

beforeEach(function () {
    // 🔴 A rede é proibida aqui: a cotação de emolumento fala com o portal do ONR. Isto transforma
    // qualquer escape em erro de teste, e a cotação entra como duplo.
    Http::preventStrayRequests();
    Bus::fake();

    // A certidão responde pelo caminho PRÓPRIO (protocolo por robô). Sem este bloco a fonte não
    // fica `pronta()`, a matriz excluiria por INDISPONÍVEL, e o `602` destes testes passaria pelo
    // motivo errado — recusa de fonte desligada em vez de recusa de endereçamento.
    config([
        'rpa.ativo' => true,
        'rpa.token' => 'token-de-teste',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.certidao' => true,
        'consultas.registradores.direta.certidao.somente_admin' => false,
        'consultas.registradores.direta.certidao.limite_pedidos' => -1,
        'advocacia.fontes_publicas_liberadas' => ['registradores_certidao_direta'],
    ]);

    $cotacao = $this->mock(CotacaoRiDigital::class);
    $cotacao->shouldReceive('municipios')->andReturn(['NITERÓI', 'DOURADOS']);
    $cotacao->shouldReceive('municipioParecido')->andReturnNull();
    $cotacao->shouldReceive('emolumento')->andReturn(34.65);
    $cotacao->shouldReceive('cotacao')->andReturn(['valor' => 34.65, 'prazo' => '4 HORA(S) ÚTIL(EIS)']);
    $this->mock(CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturnNull();
});

it('orçamento e execução resolvem o MESMO alvo a partir do CNS', function () {
    semearEnderecoDourados();

    $payload = ['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '19097', 'imovel_cns' => '062661'];

    $orcado = alvoEnderecoDe($payload, caminho: '/v1/orcamento');
    $executado = alvoEnderecoDe($payload);

    expect($orcado['imovel_cartorio'])->toBe('1')
        ->and($orcado['imovel_municipio'])->toBe('DOURADOS')
        ->and($orcado['imovel_uf'])->toBe('MS')
        ->and($orcado['imovel_matricula'])->toBe('19097')
        ->and($orcado)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA)
        // Um ponto só de resolução: orçar num alvo diferente do executado é orçar outra coisa.
        ->and($executado)->toBe($orcado);
});

it('o serviço vem da chaveFonte, não de lista à mão', function () {
    // Serventia medida SÓ para matrícula: a certidão não pode herdar o endereçamento dela.
    semearEnderecoDourados();

    $payload = ['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '19097', 'imovel_cns' => '062661'];

    expect(alvoEnderecoDe($payload, 'visualizacao-matricula')['imovel_cartorio'])->toBe('1');

    $certidao = alvoEnderecoDe($payload, 'certidao-inteiro-teor');

    expect($certidao['imovel_cartorio'])->toBe('')
        ->and($certidao[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'])->toContain('CNS');
});

it('não resolve serventia em API que não é do RI Digital', function () {
    semearEnderecoNiteroi();

    $alvo = alvoEnderecoDe(
        ['cpf_cnpj' => '19131243000197', 'imovel_municipio' => 'niteroi', 'imovel_uf' => 'RJ'],
        'pesquisa-previa-bens',
    );

    expect($alvo)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA)
        ->and($alvo['imovel_cartorio'])->toBe('');
});

it('aceita o contrato antigo sem base medida', function () {
    // Tabela vazia de propósito: integração que já funciona não pode depender de medição nova.
    expect(CartorioServentia::count())->toBe(0);

    $alvo = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ]);

    expect($alvo)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA)
        ->and($alvo['imovel_cartorio'])->toBe('1')
        // Nada de reescrever a grafia de quem já endereçava sozinho.
        ->and($alvo['imovel_municipio'])->toBe('Taquaritinga')
        ->and($alvo['imovel_matricula'])->toBe('21916');
});

it('recusa sem cobrar quando a cidade é ambígua, devolvendo os candidatos no motivo', function () {
    semearEnderecoNiteroi();
    [, $texto] = contaEnderecoImovel();
    $antes = SaldoTransacao::count();

    $payload = [
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '1234',
        'imovel_municipio' => 'niteroi',
        'imovel_uf' => 'rj',
    ];

    $indefinida = alvoEnderecoDe($payload)[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA];

    expect($indefinida['motivo'])->toContain('serventias endereçáveis')
        // Os candidatos viajam DENTRO do motivo: o `ProcessarConsultaJob` persiste só o `_motivo`,
        // e um array estruturado morreria antes de o cliente ver.
        ->toContain('imovel_cartorio=2')
        ->toContain('NITERÓI - 2º REGISTRO DE IMÓVEIS DA 1º CIRCUNSCRIÇÃO')
        ->toContain('NITERÓI - 2º REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO (ANTIGO 6°RGI DE NITERÓI)');

    expect(substr_count($indefinida['motivo'], 'imovel_cartorio='))->toBe(8);

    // E o cliente recebe ISSO, não "faltou um campo": a recusa da fonte
    // (`FonteRecusaDefinitiva`) é consultada pela matriz ANTES de `requisitos_alvo`, então o motivo
    // e os candidatos chegam em `errors[]`. Dinheiro: `602`, `billable:false`, zero transação.
    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/certidao-inteiro-teor', $payload);

    $errors = implode("\n", (array) $r->json('errors'));

    expect($r->json('code'))->toBe(602)
        ->and($r->json('header.billable'))->toBeFalse()
        ->and($errors)->toContain('serventias endereçáveis')
        ->and($errors)->toContain('imovel_cartorio=2')
        ->and($errors)->toContain('NITERÓI - 2º REGISTRO DE IMÓVEIS DA 1º CIRCUNSCRIÇÃO')
        // "Campo obrigatório ausente" é a frase do `FALTA_DADO`, que esta ordem derrotou.
        ->and($errors)->not->toContain('Campo obrigatório ausente')
        ->and(SaldoTransacao::count())->toBe($antes);
});

it('a recusa da fonte vence o FALTA_DADO na matriz, e o motivo é o do resolvedor', function () {
    semearEnderecoNiteroi();

    $alvo = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '1234',
        'imovel_municipio' => 'niteroi',
        'imovel_uf' => 'rj',
    ], 'certidao-inteiro-teor') + ['tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197'];

    // `Modo::OFERTA` julga entrada faltando (é onde o `FALTA_DADO` morderia) e NÃO sai para a rede.
    $matriz = app(AplicabilidadeMatriz::class)->montar(['registradores_certidao'], [$alvo], Modo::OFERTA);
    $exclusao = $matriz->exclusoesDe($alvo)['registradores_certidao'] ?? [];

    expect($matriz->fontesDe($alvo))->toBe([])
        // 🔴 `FORA_DE_COBERTURA`, não `FALTA_DADO`: o `imovel_cartorio` vazio é campo que NÓS
        // deveríamos ter derivado, então "falta um campo seu" seria falso.
        ->and($exclusao['motivo'] ?? null)->toBe(Matriz::FORA_DE_COBERTURA)
        ->and($exclusao['campos'] ?? null)->toBe([])
        ->and($exclusao['detalhe'] ?? '')->toContain('serventias endereçáveis')
        ->and($exclusao['detalhe'] ?? '')->toContain('imovel_cartorio=2');
});

it('a contradição CNM × CNS com os quatro campos preenchidos não vende nem estorna', function () {
    semearEnderecoDourados();
    [, $texto] = contaEnderecoImovel();
    $antes = SaldoTransacao::count();

    // 🔴 O caso que até 29/10/2026 era aceito, DEBITADO e estornado pelo job: com os quatro campos
    // preenchidos, nada em `requisitos_alvo` falta e a cotação cota. Quem recusa agora é o gate de
    // venda da fonte, antes do débito — "não vendemos" em vez de "vendemos e devolvemos".
    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/certidao-inteiro-teor', [
            'cpf_cnpj' => '19131243000197',
            'imovel_matricula' => '062661.2.0019097-45',
            'imovel_cns' => '123456',
            'imovel_cartorio' => '1',
            'imovel_municipio' => 'DOURADOS',
            'imovel_uf' => 'MS',
        ]);

    expect($r->json('code'))->toBe(602)
        ->and($r->json('header.billable'))->toBeFalse()
        ->and($r->json('header.price'))->toBe(0.0)
        ->and(implode("\n", (array) $r->json('errors')))->toContain('CNM')
        // Nem transação, nem lote: a venda não aconteceu.
        ->and(SaldoTransacao::count())->toBe($antes)
        ->and(ConsultaLote::count())->toBe(0);
});

it('normaliza o CNM para a matrícula curta quando é o CNM que endereça', function () {
    semearEnderecoDourados();

    // Sozinho, o CNM endereça pela própria serventia (precedência do resolvedor).
    $pelaCnm = alvoEnderecoDe(['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '062661.2.0019097-45']);

    expect($pelaCnm['imovel_matricula'])->toBe('19097')
        ->and($pelaCnm['imovel_cartorio'])->toBe('1');

    // Com o `imovel_cns` IGUAL ao do CNM a serventia é a mesma por construção, então encurtar é
    // seguro — e necessário: os 16 dígitos seriam recusados pela origem, FATURADO.
    $comCns = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '062661.2.0019097-45',
        'imovel_cns' => '062661',
    ]);

    expect($comCns['imovel_matricula'])->toBe('19097')
        ->and($comCns['imovel_cartorio'])->toBe('1')
        ->and($comCns)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA);

    // E com o cartório do payload CONFIRMADO pelo catálogo como a serventia daquele CNS (ordinal 1
    // de Dourados é justamente a de CNS 062661): endereçamento do cliente, matrícula encurtada.
    $confirmado = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '062661.2.0019097-45',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'DOURADOS',
        'imovel_uf' => 'MS',
    ]);

    expect($confirmado['imovel_matricula'])->toBe('19097')
        ->and($confirmado['imovel_cartorio'])->toBe('1')
        ->and($confirmado)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA);
});

it('não reescreve a matrícula de quem endereçou pelo trio: zeros à esquerda são contrato', function () {
    semearEnderecoDourados();

    // 🔴 `21916` preenchido com zeros até 16 casas é payload LEGÍTIMO — a spec publica "zeros à
    // esquerda são aceitos" — e lido como CNM viraria "serventia 000000, matrícula 219": o
    // emolumento pago por OUTRO documento, na serventia certa, sem nada a jusante perceber
    // (`matriculaDe()` repassa verbatim, `pedidoVigente` não casa, `precoPara` cota normal).
    $alvo = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '0000000000021916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'DOURADOS',
        'imovel_uf' => 'MS',
    ]);

    expect($alvo['imovel_matricula'])->toBe('0000000000021916')
        ->and($alvo['imovel_cartorio'])->toBe('1')
        ->and($alvo)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA);
});

it('recusa o CNM cujo CNS o catálogo não confirma como o cartório enviado', function () {
    // Os dois serviços: o alvo é montado com a spec da visualização e o POST vai na certidão.
    semearEnderecoDourados();
    semearEnderecoDourados('certidao');
    [, $texto] = contaEnderecoImovel();
    $antes = SaldoTransacao::count();

    // 🔴 CNM da serventia de CNS 062661 (ordinal 1) com `imovel_cartorio=2`: o número local do CNM
    // plausivelmente EXISTE no cartório vizinho, então encurtar aqui pagaria um ato na serventia
    // errada — a mesma falha que a contradição CNM × CNS recusa um campo ao lado. Mandar os 16
    // dígitos também não serve: a origem recusa com `607` FATURADO. Só resta a recusa de graça.
    $payload = [
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '062661.2.0019097-45',
        'imovel_cartorio' => '2',
        'imovel_municipio' => 'DOURADOS',
        'imovel_uf' => 'MS',
    ];

    $alvo = alvoEnderecoDe($payload);

    expect($alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'])
        ->toContain('CNM')->toContain('062661')
        // A matrícula NÃO é reescrita: alvo recusado não ganha campo pela metade.
        ->and($alvo['imovel_matricula'])->toBe('062661.2.0019097-45');

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/certidao-inteiro-teor', $payload);

    expect($r->json('code'))->toBe(602)
        ->and($r->json('header.billable'))->toBeFalse()
        ->and(SaldoTransacao::count())->toBe($antes)
        ->and(ConsultaLote::count())->toBe(0);
});

it('recusa o CNS de outra UF, sem pagar emolumento de outro estado', function () {
    // Serventia de Dourados/MS com CNS lido; o cliente escreveu SP. Nos dois serviços, porque o
    // alvo é montado com a spec da visualização e o POST vai na certidão.
    semearEnderecoDourados();
    semearEnderecoDourados('certidao');
    [, $texto] = contaEnderecoImovel();
    $antes = SaldoTransacao::count();

    // 🔴 `porCns()` é nacional (não filtra UF) e `enderecar()` SOBRESCREVE o `imovel_uf` com o da
    // serventia: um dígito trocado que caia numa serventia real de outro estado pagaria lá, com
    // tabela de emolumento diferente, contra o que o cliente escreveu. Discordância, não
    // preferência — recusa de graça.
    $payload = [
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '19097',
        'imovel_cns' => '062661',
        'imovel_uf' => 'SP',
    ];

    $alvo = alvoEnderecoDe($payload);

    expect($alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'])
        ->toContain('MS')->toContain('SP')
        // Nada endereçado: o UF do cliente fica como veio, sem a troca silenciosa.
        ->and($alvo['imovel_uf'])->toBe('SP')
        ->and($alvo['imovel_cartorio'])->toBe('');

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/certidao-inteiro-teor', $payload);

    expect($r->json('code'))->toBe(602)
        ->and(SaldoTransacao::count())->toBe($antes)
        ->and(ConsultaLote::count())->toBe(0);
});

it('recusa o CNS que contradiz o cartório enviado, em vez de ignorar o CNS', function () {
    semearEnderecoDourados();
    [, $texto] = contaEnderecoImovel();
    $antes = SaldoTransacao::count();

    // 🔴 O payload que a própria doc facilitava: trio de Taquaritinga/SP + CNS de Dourados/MS. A
    // precedência 1 vencia em SILÊNCIO, o CNS era ignorado e o ato saía pago em Taquaritinga —
    // enquanto quem chamou mandou um CNS de Dourados e podia muito bem achar que ele decidia.
    $payload = [
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
        'imovel_cns' => '062661',
    ];

    $alvo = alvoEnderecoDe($payload);

    expect($alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'])
        ->toContain('imovel_cns')->toContain('062661')->toContain('imovel_cartorio')
        // Nada endereçado e nada reescrito: o alvo volta como veio.
        ->and($alvo['imovel_municipio'])->toBe('Taquaritinga')
        ->and($alvo['imovel_matricula'])->toBe('21916');

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/certidao-inteiro-teor', $payload);

    expect($r->json('code'))->toBe(602)
        ->and($r->json('header.billable'))->toBeFalse()
        ->and(SaldoTransacao::count())->toBe($antes)
        ->and(ConsultaLote::count())->toBe(0);
});

it('recusa o CNS cujo município enviado é de outra serventia, mesmo sem UF', function () {
    semearEnderecoDourados();

    // 🔴 `enderecar()` sobrescreve `imovel_municipio` com o da serventia: sem esta recusa,
    // "Taquaritinga" virava "DOURADOS" em silêncio. A regra de UF não pega este caso — a UF nem
    // foi enviada —, e o município trocado paga em cidade que o cliente não pediu.
    $alvo = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cns' => '062661',
        'imovel_municipio' => 'Taquaritinga',
    ]);

    expect($alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'])
        ->toContain('DOURADOS')->toContain('Taquaritinga')
        ->and($alvo['imovel_municipio'])->toBe('Taquaritinga')
        ->and($alvo['imovel_cartorio'])->toBe('');
});

it('CNS com o município que bate endereça normalmente', function () {
    semearEnderecoDourados();

    // O mesmo campo preenchido com a grafia MEDIDA não contradiz nada — e é o que o
    // `GET /v1/cartorios` entrega para copiar.
    $alvo = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '19097',
        'imovel_cns' => '062661',
        'imovel_municipio' => 'DOURADOS',
    ]);

    expect($alvo['imovel_cartorio'])->toBe('1')
        ->and($alvo['imovel_uf'])->toBe('MS')
        ->and($alvo)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA);
});

it('CNS sem UF enviada endereça normalmente — ausência não contradiz', function () {
    semearEnderecoDourados();

    $alvo = alvoEnderecoDe([
        'cpf_cnpj' => '19131243000197',
        'imovel_matricula' => '19097',
        'imovel_cns' => '062661',
    ]);

    expect($alvo['imovel_uf'])->toBe('MS')
        ->and($alvo['imovel_cartorio'])->toBe('1')
        ->and($alvo)->not->toHaveKey(ResolvedorEnderecoImovel::CHAVE_INDEFINIDA);
});

it('recusa o CNM que contradiz o imovel_cns, sem reescrever a matrícula', function () {
    semearEnderecoDourados();
    [, $texto] = contaEnderecoImovel();
    $antes = SaldoTransacao::count();

    $payload = [
        'cpf_cnpj' => '19131243000197',
        // CNM da serventia 062661; o CNS enviado é outro. Normalizar às cegas mandaria uma
        // matrícula curta de cara verdadeira para a serventia ERRADA — ato pago sem volta.
        'imovel_matricula' => '062661.2.0019097-45',
        'imovel_cns' => '123456',
    ];

    $alvo = alvoEnderecoDe($payload);

    expect($alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'])
        ->toContain('CNM')->toContain('062661')->toContain('123456');

    expect($alvo['imovel_matricula'])->toBe('062661.2.0019097-45')
        ->and($alvo['imovel_cartorio'])->toBe('');

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/consultas/certidao-inteiro-teor', $payload);

    expect($r->json('code'))->toBe(602)
        ->and(SaldoTransacao::count())->toBe($antes);
});

it('as duas fontes recusam a serventia indefinida antes de cotar, com o motivo do resolvedor', function (string $classe) {
    $alvo = [
        'imovel_matricula' => '1234',
        // Os quatro campos preenchidos: sem a ordem certa em `motivoIndisponivel()`, a mensagem
        // genérica de "informe cartório, município, UF" venceria e a cotação sairia para a rede.
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'DOURADOS',
        'imovel_uf' => 'MS',
        ResolvedorEnderecoImovel::CHAVE_INDEFINIDA => [
            'motivo' => 'Motivo cravado do resolvedor.',
            'candidatos' => [],
        ],
    ];

    $fonte = app($classe);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toBe('Motivo cravado do resolvedor.');
})->with([RegistradoresMatriculaFonte::class, RegistradoresCertidaoFonte::class]);

it('publica imovel_cns como opcional e imovel_cartorio como não obrigatório', function (string $classe) {
    $p = collect(app($classe)->parametros())->keyBy('nome');

    expect($p['imovel_cns']['obrigatorio'])->toBeFalse()
        ->and($p['imovel_cns']['tipo'])->toBe('string(6)')
        ->and($p['imovel_cartorio']['obrigatorio'])->toBeFalse()
        // A descrição aponta o localizador gratuito — sem ele, achar o número vira tentativa paga.
        ->and($p['imovel_cartorio']['descricao'])->toContain('/v1/cartorios')
        // O número da matrícula (ou o CNM) continua obrigatório: é o que se pede ao cartório.
        ->and($p['imovel_matricula']['obrigatorio'])->toBeTrue();

    $notas = collect(app($classe)->notas());

    expect($notas->pluck('titulo')->implode(' | '))->toContain('Quatro maneiras de endereçar');
})->with([EspecificacaoRegistradoresMatricula::class, EspecificacaoRegistradoresCertidao::class]);
