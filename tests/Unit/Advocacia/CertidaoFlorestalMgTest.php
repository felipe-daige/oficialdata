<?php

use App\Services\Consultas\Assistido\AtendimentoAssistidoProvider;
use App\Services\Consultas\Fontes\Advocacia\CertidaoFlorestalMgFonte;
use App\Support\CertidaoBadge;

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_florestal_mg']);
    config()->set('advocacia.florestal_mg.dae_ufemg', 124);
    config()->set('advocacia.florestal_mg.ufemg_valor', 5.5310);
    config()->set('advocacia.florestal_mg.margem_piso_reais', 40.0);
});

$mg = fn () => ['tipo_pessoa' => 'PJ', 'documento' => '19131243000197', 'cnpj' => '19131243000197', 'razao_social' => 'ACME', 'uf' => 'MG', 'municipio' => 'Piumhi'];

test('🔴 sem DAE configurada NÃO vende e NÃO cobra', function () {
    // Repasse com custo desconhecido é apostar dinheiro nosso: `precoPara` devolve null e o
    // catálogo trata como indisponível, em vez de cair no preço de tabela.
    config()->set('advocacia.florestal_mg.dae_ufemg', 0);
    $fonte = new CertidaoFlorestalMgFonte;

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->precoPara(['uf' => 'MG']))->toBeNull()
        // Nem chega a executar: `aplicavelPara` barra antes.
        ->and($fonte->aplicavelPara(['uf' => 'MG']))->toBeFalse();

    config()->set('advocacia.florestal_mg.dae_ufemg', 124);
    expect((new CertidaoFlorestalMgFonte)->pronta())->toBeTrue();

    // E o gate de liberação pública continua valendo por cima.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new CertidaoFlorestalMgFonte)->pronta())->toBeFalse();
});

test('💰 preço = DAE + margem da MESMA escada do ONR', function () {
    config()->set('advocacia.florestal_mg.dae_ufemg', 124);
    config()->set('advocacia.florestal_mg.ufemg_valor', 5.5310);
    config()->set('advocacia.florestal_mg.margem_piso_reais', 0); // isola o percentual

    $fonte = new CertidaoFlorestalMgFonte;
    $dae = round(124 * 5.5310, 2);

    // Sem comprador conhecido, a margem é a mais CARA (25%) — capability ausente nunca vira
    // desconto por acidente, mesma regra do MargemOnrResolver.
    expect($fonte->precoPara([]))->toBe(round($dae * 1.25, 2))
        // O piso da vitrine é honesto: é o que o visitante sem plano pagaria.
        ->and($fonte->precoReferencia())->toBe(round($dae * 1.25, 2));
});

test('🔴 a DAE é guardada em UFEMG, não em reais — a unidade muda de valor todo ano', function () {
    // Gravar R$ significa vender pelo preço do ano passado a partir de janeiro, calado.
    config()->set('advocacia.florestal_mg.dae_ufemg', 100);
    config()->set('advocacia.florestal_mg.margem_piso_reais', 0);

    config()->set('advocacia.florestal_mg.ufemg_valor', 5.5310);
    $antes = (new CertidaoFlorestalMgFonte)->precoPara([]);

    // Reajuste anual da SEF-MG: só o valor da unidade muda, e o preço acompanha sozinho.
    config()->set('advocacia.florestal_mg.ufemg_valor', 5.8000);
    $depois = (new CertidaoFlorestalMgFonte)->precoPara([]);

    expect($depois)->toBeGreaterThan($antes);
});

test('🔴 o PISO garante que a margem pague o trabalho humano', function () {
    // No ONR o custo marginal é ~zero (RPA); aqui cada pedido é alguém abrindo o SEI. Sobre taxa
    // pequena, 5% viram centavos.
    config()->set('advocacia.florestal_mg.dae_ufemg', 2); // taxa minúscula
    config()->set('advocacia.florestal_mg.ufemg_valor', 5.5310);
    config()->set('advocacia.florestal_mg.margem_piso_reais', 40.0);

    $dae = round(2 * 5.5310, 2);
    expect((new CertidaoFlorestalMgFonte)->precoPara([]))->toBe(round($dae + 40.0, 2));

    // Quando o percentual supera o piso, o piso SOME — é rede, não pedágio.
    config()->set('advocacia.florestal_mg.dae_ufemg', 1000);
    $daeGrande = round(1000 * 5.5310, 2);
    expect((new CertidaoFlorestalMgFonte)->precoPara([]))->toBe(round($daeGrande * 1.25, 2));
});

test('🔴 o escopo é a ATIVIDADE em MG, não a sede do alvo — alvo de fora COMPRA', function () use ($mg) {
    // Decisão do dono (2026-08-31). A Portaria IEF 114/2017 obriga quem explora, transporta ou
    // consome produto florestal EM MINAS: a serraria paulista com pátio em MG precisa da certidão
    // tanto quanto a mineira. O gate antigo lia a UF da SEDE e escondia a venda de quem tinha a
    // obrigação de verdade.
    $fonte = new CertidaoFlorestalMgFonte;

    expect($fonte->aplicavelPara($mg()))->toBeTrue()
        ->and($fonte->aplicavelPara(['uf' => 'SP']))->toBeTrue()
        ->and($fonte->aplicavelPara([]))->toBeTrue();

    // O único gate que sobra é o do dinheiro: sem DAE não há preço, e repasse sem custo conhecido
    // não se vende.
    config()->set('advocacia.florestal_mg.dae_ufemg', 0);
    expect((new CertidaoFlorestalMgFonte)->aplicavelPara($mg()))->toBeFalse()
        ->and((new CertidaoFlorestalMgFonte)->motivoIndisponivel($mg()))->toContain('DAE');
});

test('a vitrine AVISA o alvo de fora de MG, em vez de esconder a fonte', function () {
    // Quem informa passa a ser a tela, antes do pagamento: `uf_escopo` desenha o aviso e
    // `uf_escopo_bloqueia = false` escolhe o verbo. Sem a frase própria, o texto genérico diria
    // "pode não haver o que encontrar" — que descreve fonte de lista, não requerimento pago.
    $meta = (array) config('advocacia.catalogo_fontes.certidao_florestal_mg');

    expect($meta['uf_escopo'])->toBe(['MG'])
        ->and($meta['uf_escopo_bloqueia'])->toBeFalse()
        ->and($meta['uf_escopo_aviso'])->toContain('atividade florestal em Minas Gerais')
        // Texto de "em implantação" ao lado de um botão que cobra é mentira na tela.
        ->and($meta['motivo_manutencao'] ?? null)->toBeNull();
});

test('a etapa 1 NÃO chama origem e não gera despesa de provedor', function () use ($mg) {
    $fonte = new CertidaoFlorestalMgFonte;
    expect($fonte->provider())->toBe('assistido');

    $resp = (new AtendimentoAssistidoProvider)->consultar($fonte->slug(), $fonte->params($mg()));

    expect($resp->status)->toBe('sucesso')
        // Não houve chamada externa: marcar billable poria despesa inexistente no consumo.
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.0)
        ->and($resp->raw['data'][0]['protocolo_interno'])->toStartWith('AS-');
});

test('pedido aceito nasce "Em andamento" e promete o prazo do ÓRGÃO, não o nosso', function () {
    $fonte = new CertidaoFlorestalMgFonte;
    $raw = (new AtendimentoAssistidoProvider)->consultar($fonte->slug(), [])->raw;

    $bloco = $fonte->normalizar($raw, 'sucesso')['certidao_florestal_mg'];

    expect($bloco['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['certidao_codigo'])->toBeNull()
        ->and($bloco['mensagem'])->toContain('Meus Arquivos')
        // 🔴 O prazo continua sendo o do art. 12 — 30 dias, do IEF, e encurtá-lo para parecer
        // melhor seria prometer pelo órgão. O que mudou em 2026-08-31 é ONDE ele é dito: o card
        // ganhou painel de acompanhamento com a DATA em que o prazo termina, quanto já correu e o
        // marco do estorno. Repetir "em até 30 dias" na mensagem seria a mesma informação duas
        // vezes, e a pior das duas — quem espera quer a data, não a régua.
        ->and($fonte->prazoEmailDias())->toBe(30)
        ->and($bloco['mensagem'])->not->toContain('30 dias');
});

test('correlaciona o e-mail por órgão + documento (o endereço único desambigua)', function () use ($mg) {
    $fonte = new CertidaoFlorestalMgFonte;

    $c = $fonte->correlacaoEmail($mg(), ['protocolo_interno' => 'AS-XYZ']);
    expect($c['orgao'])->toBe('ief_mg')
        ->and($c['documento'])->toBe('19131243000197')
        ->and($c['protocolo'])->toBe('AS-XYZ');

    // Sem documento não há como casar — melhor não criar pedido do que casar errado.
    expect($fonte->correlacaoEmail(['uf' => 'MG'], []))->toBe([]);
});

test('🔴 as TRÊS modalidades da portaria, e "positiva com efeitos" é REGULAR', function () {
    // Art. 5º: Negativa · Positiva · Positiva com efeitos de negativa (débito não vencido, em
    // análise, com exigibilidade suspensa...). Ler a terceira como irregular marcaria como
    // devedor quem está em dia.
    expect(CertidaoBadge::classificar(['status' => 'Negativa'], true)['label'])->toBe('Regular')
        ->and(CertidaoBadge::classificar(['status' => 'Positiva com efeitos de negativa'], true)['label'])->toBe('Regular')
        ->and(CertidaoBadge::classificar(['status' => 'Positiva'], true)['label'])->toBe('Irregular');
});

test('o prazo de entrega é o da portaria e sai do config', function () {
    expect((new CertidaoFlorestalMgFonte)->prazoEmailDias())->toBe(30);

    config()->set('advocacia.florestal_mg.prazo_dias', 45);
    expect((new CertidaoFlorestalMgFonte)->prazoEmailDias())->toBe(45);
});

test('a fonte está registrada nos 4 pontos que a fazem APARECER depois de cobrar', function () {
    // Sem estes registros a fonte cobra e não aparece no detalhe (project-fonte-dado-sem-veredito).
    $presenter = new ReflectionClass(\App\Services\Consultas\ResultadoDetalhePresenter::class);

    expect($presenter->getConstant('ORDEM'))->toContain('certidao_florestal_mg')
        ->and(array_keys($presenter->getConstant('SIGLAS')))->toContain('certidao_florestal_mg')
        ->and(array_keys($presenter->getConstant('ORGAO')))->toContain('certidao_florestal_mg')
        // E na VITRINE, que é quem responde "o cliente consegue comprar".
        ->and(config('advocacia.grupos.ambiental.fontes'))->toContain('certidao_florestal_mg')
        ->and(config('consultas.fonte_nome.certidao_florestal_mg'))->not->toBeEmpty();
});

test('🔴 a tela do operador vem DENTRO do layout autenticado, não como fragmento', function () {
    // Devolver `view($parcial)` direto entrega HTML sem `<html>`, sem CSS e sem sidebar — a tela
    // chega ao operador como texto cru. Foi o defeito da primeira versão, achado ao RENDERIZAR
    // (o teste de texto passava, porque o conteúdo estava lá; o que faltava era a moldura).
    $controller = new ReflectionClass(\App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController::class);

    expect($controller->getConstant('AUTH_LAYOUT_VIEW'))->toBe('autenticado.layouts.app')
        // O ramo AJAX existe porque a navegação SPA pede o fragmento.
        ->and($controller->getTraitNames())->toContain(\App\Http\Controllers\Concerns\RespondeAjax::class);
});
