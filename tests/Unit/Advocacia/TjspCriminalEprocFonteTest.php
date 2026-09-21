<?php

use App\Services\Consultas\Fontes\Advocacia\TjspCertidaoCivelSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalEprocFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspPedidoCertidaoFonte;
use App\Support\JanelaFonte;

/**
 * A52/A118 — certidão criminal de 1º grau no **eproc** do TJSP.
 *
 * O que estes testes protegem, em ordem de dinheiro perdido se quebrarem:
 *  1. `instancia` NÃO pode sair no pedido criminal (a origem não publica o param → `607` billable);
 *  2. a fonte NÃO pode escapar da janela de admin antes de alguém abrir o PDF (venderia, no pior
 *     caso, o mesmo documento que a `certidao_tjsp_criminal` já entrega);
 *  3. ela não pode colidir com a irmã do SAJ em chave, slug ou rótulo.
 */
beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.tjsp.finalidade', 'Confirmação');
    config()->set('advocacia.tjsp.pais', 'Brasil');
    config()->set('consultas.govbr.login_cpf', '11144477735');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

$pj = fn () => [
    'tipo_pessoa' => 'PJ', 'documento' => '19131243000197', 'cnpj' => '19131243000197',
    'razao_social' => 'ACME LTDA', 'uf' => 'SP', 'municipio' => 'SÃO PAULO',
];
$pf = fn () => [
    'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'cpf' => '11144477735',
    'nome' => 'FULANO DE TAL',
];

test('o pedido criminal sai SEM instancia, em PJ e em PF', function () use ($pj, $pf) {
    // 🔴 O param não existe no endpoint criminal (§4.6, medido em 2026-09-08/09). Mandá-lo assim
    // mesmo arrisca `607`, que é BILLABLE — a origem cobra a recusa. Herdar o `instancia=1` da mãe
    // é exatamente o que aconteceria sem o `null` de `instancia()`.
    expect((new TjspCriminalEprocFonte)->params($pj()))->not->toHaveKey('instancia')
        ->and((new TjspCriminalEprocFonte)->params($pf()))->not->toHaveKey('instancia');
});

test('o config de instancia da mae NAO vaza para a criminal', function () use ($pj) {
    // A mãe lê `advocacia.tjsp.instancia`. Se a criminal herdasse a leitura, mexer no env do cível
    // passaria a mandar um param inexistente no pedido criminal — sem erro nosso aparecer.
    config()->set('advocacia.tjsp.instancia', '2');

    expect((new TjspCriminalEprocFonte)->params($pj()))->not->toHaveKey('instancia')
        ->and((new TjspPedidoCertidaoFonte)->params($pj())['instancia'])->toBe('2')
        ->and((new TjspCertidaoCivelSegundoGrauFonte)->params($pj())['instancia'])->toBe('2');
});

test('a mae continua mandando instancia=1 explicita', function () use ($pj, $pf) {
    // Regressão do hook: extrair `instancia()` não pode ter tornado o param opcional no cível.
    expect((new TjspPedidoCertidaoFonte)->params($pj())['instancia'])->toBe('1')
        ->and((new TjspPedidoCertidaoFonte)->params($pf())['instancia'])->toBe('1');
});

test('a irma de 2º grau crava instancia=2 mesmo com o config em 1', function () use ($pj) {
    config()->set('advocacia.tjsp.instancia', '1');

    expect((new TjspCertidaoCivelSegundoGrauFonte)->params($pj())['instancia'])->toBe('2');
});

test('eproc criminal e SAJ criminal sao fontes DIFERENTES', function () {
    $eproc = new TjspCriminalEprocFonte;
    $saj = new TjspCriminalFonte;

    expect($eproc->chave())->toBe('certidao_tjsp_criminal_eproc')
        ->and($saj->chave())->toBe('certidao_tjsp_criminal')
        ->and($eproc->slug())->toBe('tribunal/tjsp/pedido-criminal')
        ->and($saj->slug())->toBe('tribunal/tjsp/pedido-certidao')
        ->and($eproc->slugObter([]))->not->toBe($saj->slugObter([]));
});

test('a etapa 2 sai por config — provada em 2026-09-10, e a origem ja trocou de comportamento antes', function () {
    // ✅ `obter-cert-1grau` colheu o pedido criminal 2515707 na PRIMEIRA conferência. Continua
    // saindo por config porque o MESMO endpoint ficou `615` de 2026-08-01 a 2026-09-08: origem que
    // já caiu uma vez volta a cair, e trocar o slug tem de ser 1 env.
    expect((new TjspCriminalEprocFonte)->slugObter([]))->toBe('tribunal/tjsp/obter-cert-1grau');

    config()->set('advocacia.tjsp.slug_obter_criminal', 'tribunal/tjsp/obter-certidao');

    expect((new TjspCriminalEprocFonte)->slugObter([]))->toBe('tribunal/tjsp/obter-certidao');
});

test('o rotulo de venda distingue o eproc do SAJ', function () {
    $eproc = (string) config('consultas.fonte_nome.certidao_tjsp_criminal_eproc');
    $saj = (string) config('consultas.fonte_nome.certidao_tjsp_criminal');

    expect($eproc)->not->toBe($saj)
        ->and(mb_strtolower($eproc))->toContain('eproc');
});

test('estar na janela NAO impede o admin de executar: `pronta()` segue true', function () {
    // 🔴 As duas listas fazem coisas diferentes e a fonte precisa das DUAS.
    // `FonteGovBrInfoSimples::pronta()` exige `fontes_publicas_liberadas` — sem ela nem o admin
    // roda, e a janela viraria "invisível", que é o estado que ela existe para evitar. Quem segura
    // a VENDA é `fontes_janela_admin`, e ela não passa por `pronta()`.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('advocacia.fontes_janela_admin', ['certidao_tjsp_criminal_eproc']);

    expect((array) config('advocacia.fontes_publicas_liberadas'))->toContain('certidao_tjsp_criminal_eproc')
        ->and((new TjspCriminalEprocFonte)->pronta())->toBeTrue()
        ->and(JanelaFonte::emJanelaFechada('certidao_tjsp_criminal_eproc'))->toBeTrue();
});

test('na janela, so o admin seleciona a fonte', function () {
    // ⚠️ O `set` explícito é deliberado: ler a lista REAL faria um toggle de produção decidir o
    // veredito do teste ([[project-teste-dispara-rpa-producao]]) — e o dia em que a janela abrir,
    // que é o desfecho DESEJADO, a suíte ficaria vermelha por isso. Quem registra a decisão de
    // nascer fechada é o default de `config/advocacia.php` e o `.env`, não este arquivo.
    config()->set('advocacia.fontes_janela_admin', ['certidao_tjsp_criminal_eproc']);

    $admin = new \App\Models\User(['is_admin' => true]);
    $comum = new \App\Models\User(['is_admin' => false]);

    expect(JanelaFonte::liberadaPara($admin, 'certidao_tjsp_criminal_eproc'))->toBeTrue()
        ->and(JanelaFonte::liberadaPara($comum, 'certidao_tjsp_criminal_eproc'))->toBeFalse()
        // A irmã do SAJ, que JÁ vende, não pode ter sido arrastada para a janela.
        ->and(JanelaFonte::liberadaPara($comum, 'certidao_tjsp_criminal'))->toBeTrue();
});

test('sem credencial do solicitante a fonte fica INDISPONIVEL, nunca cobrando', function () use ($pj) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    $fonte = new TjspCriminalEprocFonte;

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->aplicavelPara($pj()))->toBeFalse();
});

test('a fonte declara o preco da certidao de tribunal', function () {
    // ⚠️ Este teste dizia "o preço é o de 2 etapas, não o da criminal de 2º grau" e travava
    // R$ 2,00, porque a de 2º grau sai por requerimento GRATUITO ao DEPRO enquanto esta paga
    // pedido + conferências na InfoSimples. Com a certidão de tribunal unificada em R$ 1,00
    // (2026-09-20) os dois números convergiram e a distinção deixou de existir no preço — o que
    // continua valendo é a fonte DECLARAR o seu, em vez de herdar default em silêncio.
    expect((new TjspCriminalEprocFonte)->custoCreditos())->toBe(1.00);
});

test('o preco de VENDA tem linha propria e acompanha a irma civel', function () {
    // 🔴 Este teste existe porque o defeito ACONTECEU nesta fonte, e só apareceu ao renderizar o
    // card: `consultas.fontes.*` alimenta `custoCreditos()`, mas quem o card lê é
    // `advocacia.precos` ([[feedback-preco-venda-nao-e-chave-de-execucao]]). Sem a linha, a fonte
    // declarava R$ 2,00 e ANUNCIAVA R$ 1,00 — metade, sobre um ciclo que custa R$ 0,46 no provedor.
    // ⚠️ Hoje a linha vale o mesmo que o default (R$ 1,00 desde 2026-09-20), então ela não corrige
    // mais nada sozinha — o que ela guarda é o PAR: se a cível mudar, esta tem de mudar junto, e a
    // asserção abaixo é que impede as duas de divergirem em silêncio de novo.
    expect((array) config('advocacia.precos'))->toHaveKey('certidao_tjsp_criminal_eproc')
        ->and(config('advocacia.precos.certidao_tjsp_criminal_eproc'))->toBe(1.00)
        // O mesmo número da irmã cível do eproc: mesmo portal, mesmo par pedido→obter, mesmo custo.
        ->and(config('advocacia.precos.certidao_tjsp_criminal_eproc'))
        ->toBe(config('advocacia.precos.certidao_tjsp'));
});

test('o custo do CICLO e o MEDIDO, nao o estimado por simetria', function () {
    // 🔴 R$ 0,28 (`pedido-criminal`) + R$ 0,24 (`obter-cert-1grau`), medidos no ledger
    // `provedor_custos` #978/#979 em 2026-09-10. O piso do Corporativo (R$ 0,40) fica ABAIXO disso:
    // sem esta linha o tier de topo vende no prejuízo.
    //
    // ⚠️ **Este teste dizia "o cível custa MENOS" até 2026-09-14, e a afirmação era falsa.** Ela
    // vinha do comentário antigo do config ("`pedido-civel` R$ 0,26 + R$ 0,20"), que nunca foi
    // medido. O ledger desmente sem variância nenhuma: `tribunal/tjsp/pedido-civel` custa **R$ 0,28**
    // (#932 e #966, as duas `200 sucesso`) — o MESMO que o criminal —, e o `obter-cert-1grau` que
    // fecha os dois ciclos custa R$ 0,24. Os três produtos da família custam R$ 0,52.
    //
    // A intenção original do teste fica de pé, e é por isso que ele continua aqui: número de custo
    // sai do LEDGER, nunca de simetria — só que a simetria errada, desta vez, era a do cível.
    $ciclo = (array) config('advocacia.custo_provedor_ciclo');

    // 🟢 0,52 → 0,28 em 2026-09-18: a CONFERÊNCIA saiu da revenda (pendência #38). O
    // `obter-cert-1grau` de R$ 0,24 deixou de ser chamado — o PDF vem de
    // `certidoes.tjsp.jus.br/certidao/download`, HTTP público e gratuito, provado nos três pedidos
    // 2502822/2515707/2488753. Sobra o `pedido-*` de R$ 0,28, ainda da revenda porque protocolar
    // exige conta GOV.BR prata/ouro. O princípio do teste não mudou: o número sai do LEDGER.
    expect($ciclo['certidao_tjsp_criminal_eproc'])->toBe(0.28)
        ->and($ciclo['certidao_tjsp'])->toBe(0.28)
        // A gêmea de 2º grau faz as MESMAS chamadas (mesma classe, só `instancia=2`).
        ->and($ciclo['certidao_tjsp_civel_2grau'])->toBe(0.28);
});

test('a fonte SAIU da janela — a entrega foi provada ponta a ponta', function () {
    // ✅ Certidão 2515707, PDF aberto: *"no sistema eproc"* + *"Necessário complementar com a
    // Certidão de Distribuição de Ações Criminais SAJ SGC"*. O critério de saída da janela era
    // exatamente este, e o ramo alternativo (repetir o SAJ ⇒ apagar a fonte) foi descartado.
    expect(JanelaFonte::emJanelaFechada('certidao_tjsp_criminal_eproc'))->toBeFalse();
});

test('os dois cards criminais de 1º grau apontam um para o outro', function () {
    // 🔴 O comprador vê dois cards de "criminal do TJSP". Sem a especificidade recíproca ele escolhe
    // UM e leva metade do acervo achando que levou tudo — foi o que aconteceu no par CÍVEL e custou
    // 6 semanas de vitrine. O tribunal manda somar, e o texto está impresso nos dois PDFs.
    $rotulos = fn (string $chave) => array_column(
        (array) config("advocacia.catalogo_fontes.{$chave}.especificidades", []), 'rotulo'
    );

    expect($rotulos('certidao_tjsp_criminal_eproc'))->toContain('Complementa a do SAJ')
        ->and($rotulos('certidao_tjsp_criminal'))->toContain('Complementa a eproc');
});

test('o card leva a marca do TJSP', function () {
    // Também achado só ao renderizar: `orgaos.por_fonte` não aparece em nenhuma busca por
    // "plugar fonte nova", e sem a linha o card sai sem o brasão enquanto as 7 irmãs o têm.
    expect(config('orgaos.por_fonte.certidao_tjsp_criminal_eproc'))->toBe('tjsp')
        // A irmã de 2º grau nasceu no mesmo dia com o mesmo buraco; corrigida junto.
        ->and(config('orgaos.por_fonte.certidao_tjsp_criminal_2grau'))->toBe('tjsp');
});
