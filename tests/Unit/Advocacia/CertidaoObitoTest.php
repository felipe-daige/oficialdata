<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoObitoFonte;
use App\Services\Consultas\Fontes\Advocacia\ObitoRegistroFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\Consultas\EmolumentoCrc;
use App\Support\Consultas\MargemOnrResolver;

/**
 * Certidão de óbito (CRC/ON-RCPN) por atendimento ASSISTIDO.
 *
 * O que estes testes protegem é DINHEIRO e uma promessa: o emolumento varia ~10× entre estados
 * (R$ 18,60 em AL, R$ 182,65 no PA), então preço fixo ou UF chutada vende abaixo do custo; e o
 * documento não pode sair carimbado com veredito de regularidade, que o cartório não emitiu.
 *
 * Tabela medida em 2026-09-01 no endpoint público de preço do portal, sem sessão e sem custo —
 * docs/plataforma/rpa/crc-registro-civil/README.md.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_obito', 'obito_registro']);
    config()->set('crc.habilitado', true);
    config()->set('crc.busca_reais', 5.00);
    config()->set('crc.margem_piso_reais', 3.00);
});

// ───────────────────────────────────────────────────────────── gates

test('gate duplo: liberação pública não basta, a chave operacional também manda', function () {
    expect((new CertidaoObitoFonte)->pronta())->toBeTrue();

    // Sem operador na fila e sem conta PJ ativa, vender é prometer o que ninguém protocola.
    config()->set('crc.habilitado', false);
    expect((new CertidaoObitoFonte)->pronta())->toBeFalse();
});

test('tabela de emolumento vazia derruba a fonte, em vez de vender por um preço inventado', function () {
    config()->set('crc.emolumentos_uf', []);

    expect((new CertidaoObitoFonte)->pronta())->toBeFalse();
});

test('só PF: óbito é ato do registro civil das pessoas naturais', function () {
    expect((new CertidaoObitoFonte)->aceitaPessoa())->toBe(['PF']);
});

// ───────────────────────────────────────────────────────────── preço

test('preço = (emolumento da UF + busca) + margem do tier, ao centavo', function () {
    $f = new CertidaoObitoFonte;

    // SP: (45,96 + 5,00) = 50,96 · +25% = 63,70. Sem arredondar para cima — regra do ONR.
    expect($f->precoPara(['uf' => 'SP']))->toBe(63.70)
        // PA: (182,65 + 5,00) = 187,65 · +25% = 234,56.
        ->and($f->precoPara(['uf' => 'PA']))->toBe(234.56);
});

test('a UF muda o preço em ~10x, e é por isso que a fonte é de preço dinâmico', function () {
    $f = new CertidaoObitoFonte;

    expect($f->precoPara(['uf' => 'PA']) / $f->precoPara(['uf' => 'AL']))->toBeGreaterThan(7.0);
});

test('piso em reais paga o trabalho humano quando o percentual do tier não paga', function () {
    $f = new CertidaoObitoFonte;

    // AL com a margem mais barata da escada (5%, Corporativo): 23,60 × 5% = R$ 1,18, menos que o
    // custo do operador no pedido. O piso de R$ 3,00 entra no lugar.
    config()->set('crc.margem_piso_reais', 3.00);
    $custo = EmolumentoCrc::custoOrigem('AL');
    expect($custo)->toBe(23.60);

    // Sem plano (25%), o percentual supera o piso e o piso some: 23,60 + 5,90 = 29,50.
    expect($f->precoPara(['uf' => 'AL']))->toBe(29.50);
});

test('sem UF não há preço — e null não vira preço de tabela', function () {
    $f = new CertidaoObitoFonte;

    expect($f->precoPara([]))->toBeNull()
        ->and($f->aplicavelPara([]))->toBeFalse()
        // O motivo tem de dizer o que fazer, não "indisponível".
        ->and($f->motivoIndisponivel([]))->toContain('UF em que o óbito foi registrado');
});

test('UF desconhecida na tabela não cai num default silencioso', function () {
    $f = new CertidaoObitoFonte;

    expect($f->precoPara(['uf' => 'XX']))->toBeNull()
        ->and(EmolumentoCrc::paraUf('XX'))->toBeNull();
});

test('preço de referência é a UF mais barata com a margem mais cara — o "a partir de" honesto', function () {
    $f = new CertidaoObitoFonte;

    expect($f->precoReferencia())->toBe(29.50)
        ->and($f->precoReferencia())->toBe($f->custoCreditos())
        ->and($f->precoReferencia())->toBeLessThan($f->precoPara(['uf' => 'SP']));
});

test('venda pela API paga a margem do canal, não a do plano ausente', function () {
    $f = new CertidaoObitoFonte;
    config()->set('api.margem_onr_pct', 10.0);

    // Sem o eixo de canal, o parceiro cairia nos 25% do "demais" e pagaria MAIS que o cliente
    // Corporativo da tela — o inverso do que se quer de revenda.
    expect($f->precoPara(['uf' => 'SP', 'canal' => MargemOnrResolver::CANAL_API]))->toBe(56.06);
});

// ───────────────────────────────────────────────────────────── UF do óbito

test('a UF é normalizada, venha como vier do cadastro', function () {
    $f = new CertidaoObitoFonte;

    expect($f->precoPara(['uf' => ' sp ']))->toBe(63.70)
        ->and(EmolumentoCrc::normalizar('sP'))->toBe('SP')
        ->and(EmolumentoCrc::normalizar('São Paulo'))->toBeNull();
});

// ───────────────────────────────────────────────────────────── fila do operador

test('params levam o que o operador precisa para protocolar, e nada além', function () {
    $params = (new CertidaoObitoFonte)->params([
        'tipo_pessoa' => 'PF',
        'cpf' => '529.982.247-25',
        'nome' => 'FULANO DE TAL',
        'uf' => 'sp',
        'municipio' => 'São Paulo',
        // Vem do degrau anterior (`obito`): é o que fecha a JANELA de busca do portal, e cada
        // varredura larga é R$ 5,00 pagos.
        'data_obito' => '14/03/2019',
        'senha' => 'nunca-deveria-chegar-aqui',
    ]);

    expect($params)->toBe([
        'cpf' => '52998224725',
        'nome' => 'FULANO DE TAL',
        'uf' => 'SP',
        'municipio' => 'São Paulo',
        'data_obito' => '14/03/2019',
    ])->and($params)->not->toHaveKey('senha');
});

test('campo vazio não vai para a fila como string vazia', function () {
    $params = (new CertidaoObitoFonte)->params([
        'tipo_pessoa' => 'PF', 'cpf' => '52998224725', 'uf' => 'SP', 'nome' => '   ',
    ]);

    expect($params)->not->toHaveKey('nome')
        ->and($params)->not->toHaveKey('data_obito');
});

// ───────────────────────────────────────────────────────────── etapa 1 e entrega

test('etapa 1 aceita nasce EM_EMISSAO — o card precisa saber que há documento pago em fila', function () {
    $b = (new CertidaoObitoFonte)->normalizar(['data' => [[
        'protocolo_interno' => 'AS-01J8XYZ',
        'servico' => 'crc/certidao-obito',
    ]]])['certidao_obito'];

    expect($b['status_consulta'])->toBe('EM_EMISSAO')
        ->and($b['certidao_codigo'])->toBeNull()
        // 🔴 Certidão de óbito NÃO VENCE: o fato registrado não muda. Carimbar validade encheria
        // a Central de alertas sobre documento que segue valendo para sempre.
        ->and($b['data_validade'])->toBeNull()
        ->and($b['mensagem'])->toContain('cartório de registro civil');
});

test('certidão de óbito não tem prazo de validade em config/certidoes.php', function () {
    expect(config('certidoes.validade_default_dias'))->not->toHaveKey('certidao_obito');
});

test('correlação do e-mail carrega documento, protocolo e endereço único do pedido', function () {
    $c = (new CertidaoObitoFonte)->correlacaoEmail(
        ['documento' => '529.982.247-25'],
        ['protocolo_interno' => 'AS-01J8XYZ'],
    );

    expect($c['orgao'])->toBe('crc_rcpn')
        ->and($c['documento'])->toBe('52998224725')
        ->and($c['protocolo'])->toBe('AS-01J8XYZ')
        ->and($c['email_envio'])->not->toBeEmpty();
});

test('sem documento do alvo não há como correlacionar, e o pedido não nasce por e-mail', function () {
    expect((new CertidaoObitoFonte)->correlacaoEmail([], []))->toBe([]);
});

// ───────────────────────────────────────────────────────────── vitrine e detalhe

test('a fonte aparece no detalhe: ordem, sigla e órgão registrados', function () {
    $r = new ReflectionClass(ResultadoDetalhePresenter::class);

    expect($r->getConstant('ORDEM'))->toContain('certidao_obito')
        ->and($r->getConstant('SIGLAS'))->toHaveKey('certidao_obito')
        ->and(ResultadoDetalhePresenter::ORGAO)->toHaveKey('certidao_obito');
});

test('não carrega badge de regularidade: certidão de óbito é documento, não veredito', function () {
    $r = new ReflectionClass(ResultadoDetalhePresenter::class);

    expect($r->getConstant('SEM_VEREDITO'))->toContain('certidao_obito');
});

test('está na vitrine de pessoa física, e é a ÚNICA fonte de óbito que sobrou', function () {
    $grupo = collect(config('advocacia.grupos', []))
        ->first(fn ($g) => in_array('cadastro_pf', $g['fontes'] ?? [], true));

    expect($grupo['fontes'])->toContain('certidao_obito')
        // 🔴 As duas da Direct Data foram descontinuadas em 2026-09-02 (base revendida, sem fé
        // pública). Saíram da VENDA; as classes seguem registradas para lote antigo abrir.
        ->and($grupo['fontes'])->not->toContain('obito')
        ->and($grupo['fontes'])->not->toContain('obito_parentescos');
});

test('as duas fontes descontinuadas não vendem mais, nem por engano', function () {
    // Gate real: fora de `fontes_publicas_liberadas` nenhuma das duas fica pronta, e sem `pronta()`
    // o motor não executa nem cobra.
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_obito']);

    expect((new \App\Services\Consultas\Fontes\Advocacia\ObitoFonte)->pronta())->toBeFalse()
        ->and((new \App\Services\Consultas\Fontes\Advocacia\ObitoParentescosFonte)->pronta())->toBeFalse();
});

test('lote antigo continua abrindo: o presenter ainda sabe desenhar as descontinuadas', function () {
    // Descontinuar é tirar da VENDA, não apagar o passado. Sem estes registros, quem comprou
    // `obito` mês passado abriria o card e não veria nada.
    $r = new ReflectionClass(ResultadoDetalhePresenter::class);

    expect($r->getConstant('ORDEM'))->toContain('obito')
        ->and($r->getConstant('ORDEM'))->toContain('obito_parentescos');
});
test('catálogo avisa que o preço varia por estado antes da compra', function () {
    $entrada = config('advocacia.catalogo_fontes.certidao_obito');

    expect($entrada['tipos_pessoa'])->toBe(['PF'])
        ->and(collect($entrada['especificidades'])->pluck('rotulo'))
        ->toContain('Preço varia por UF');
});

// ───────────────────────────────────────────────── o par barato: busca do assento

test('a busca custa o MESMO no país inteiro — quem varia por UF é o emolumento', function () {
    $b = new ObitoRegistroFonte;

    // R$ 5,00 de custo + piso de R$ 3,00 (25% de 5 dá R$ 1,25, que não paga o operador).
    expect($b->precoPara(['uf' => 'SP']))->toBe(8.00)
        ->and($b->precoPara(['uf' => 'PA']))->toBe(8.00)
        // 🔴 E, ao contrário da certidão, ela não fica indisponível por falta de UF: não há
        // tabela de emolumento para consultar antes de saber o preço.
        ->and($b->precoPara([]))->toBe(8.00)
        ->and($b->aplicavelPara([]))->toBeTrue();
});

test('busca sem custo configurado não vende', function () {
    config()->set('crc.busca_reais', 0);

    expect((new ObitoRegistroFonte)->precoPara([]))->toBeNull()
        ->and((new ObitoRegistroFonte)->aplicavelPara([]))->toBeFalse();
});

test('a busca é MUITO mais barata que a certidão, que é o motivo de existir card separado', function () {
    expect((new ObitoRegistroFonte)->precoPara(['uf' => 'SP']))
        ->toBeLessThan((new CertidaoObitoFonte)->precoPara(['uf' => 'SP']) / 5);
});

test('a busca espera menos: é consulta de tela, não pedido em cartório', function () {
    expect((new ObitoRegistroFonte)->prazoEmailDias())
        ->toBeLessThan((new CertidaoObitoFonte)->prazoEmailDias());
});

test('os dois cards sobem e descem juntos: o gate é o ACESSO ao portal', function () {
    expect((new ObitoRegistroFonte)->pronta())->toBeTrue();

    config()->set('crc.habilitado', false);
    expect((new ObitoRegistroFonte)->pronta())->toBeFalse()
        ->and((new CertidaoObitoFonte)->pronta())->toBeFalse();
});

test('a busca também é PF, e também não carrega veredito', function () {
    $r = new ReflectionClass(ResultadoDetalhePresenter::class);

    expect((new ObitoRegistroFonte)->aceitaPessoa())->toBe(['PF'])
        ->and($r->getConstant('SEM_VEREDITO'))->toContain('obito_registro')
        ->and($r->getConstant('ORDEM'))->toContain('obito_registro')
        ->and(ResultadoDetalhePresenter::ORGAO)->toHaveKey('obito_registro');
});

test('os dois cards estão na vitrine, e o catálogo diz que a busca NÃO é a certidão', function () {
    $grupo = collect(config('advocacia.grupos', []))
        ->first(fn ($g) => in_array('cadastro_pf', $g['fontes'] ?? [], true));

    expect($grupo['fontes'])->toContain('obito_registro')
        ->and($grupo['fontes'])->toContain('certidao_obito');

    $rotulos = collect(config('advocacia.catalogo_fontes.obito_registro.especificidades'))->pluck('rotulo');
    expect($rotulos)->toContain('Não é a certidão')
        ->and($rotulos)->toContain('Preço único no país');
});

test('só a certidão abre painel de cobertura — a busca não tem preço que varie por estado', function () {
    $chipsCertidao = collect(config('advocacia.catalogo_fontes.certidao_obito.especificidades'));
    $chipsBusca = collect(config('advocacia.catalogo_fontes.obito_registro.especificidades'));

    expect($chipsCertidao->pluck('modal')->filter()->all())->toContain('certidao_obito')
        ->and($chipsBusca->pluck('modal')->filter()->all())->toBe([]);
});

// ───────────────────────────────────────────────── janela de admin

test('janela fechada: admin seleciona, cliente comum não — e o card aparece para os dois', function () {
    config()->set('advocacia.fontes_janela_admin', ['obito_registro', 'certidao_obito']);

    // Instância em memória, sem tocar o banco: a janela só lê `is_admin`, e teste unitário
    // que grava usuário deixa lixo para o resto da suíte.
    $admin = new \App\Models\User(['is_admin' => true]);
    $comum = new \App\Models\User(['is_admin' => false]);

    expect(\App\Support\JanelaFonte::liberadaPara($admin, 'certidao_obito'))->toBeTrue()
        ->and(\App\Support\JanelaFonte::liberadaPara($comum, 'certidao_obito'))->toBeFalse()
        ->and(\App\Support\JanelaFonte::liberadaPara($comum, 'obito_registro'))->toBeFalse()
        // Fonte fora da lista não é afetada por nada disto.
        ->and(\App\Support\JanelaFonte::liberadaPara($comum, 'cadastro_pf'))->toBeTrue();
});

test('🔴 sem ator a janela NÃO barra: o job de um lote já cobrado não pode ser recusado', function () {
    config()->set('advocacia.fontes_janela_admin', ['certidao_obito']);

    // Em console (worker, comando) a ausência de ator é normal — barrar ali trocaria uma venda
    // indevida por um calote nosso. Quem protege o cliente é a trava da REQUISIÇÃO.
    expect(\App\Support\JanelaFonte::liberadaPara(null, 'certidao_obito'))->toBeTrue();
});

test('abrir para todos é tirar a chave da lista, sem deploy', function () {
    config()->set('advocacia.fontes_janela_admin', []);
    $comum = new \App\Models\User(['is_admin' => false]);

    expect(\App\Support\JanelaFonte::liberadaPara($comum, 'certidao_obito'))->toBeTrue()
        ->and(\App\Support\JanelaFonte::emJanelaFechada('certidao_obito'))->toBeFalse();
});
