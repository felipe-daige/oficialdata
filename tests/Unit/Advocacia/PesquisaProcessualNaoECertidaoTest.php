<?php

use App\Models\ConsultaResultado;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * Guarda da separação entre PESQUISA processual e CERTIDÃO.
 *
 * Origem: o usuário 533 comprou `tjsp_primeiro_grau` (lote 324, 2026-08-17) esperando a certidão do
 * TJSP e recebeu o espelho da tela do e-SAJ — que é o que a fonte entrega. Quatro superfícies
 * diziam "certidão" sobre ela (grupo, badge, fita da tabela e botão do arquivo). Estes testes
 * travam as quatro, e travam também a `certidao_tjsp`: visível para quem a procura, nunca vendável
 * enquanto a etapa 2 estiver fora do ar na origem.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

function resultadoProcessual(array $dados): ConsultaResultado
{
    $r = new ConsultaResultado;
    $r->status = ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = $dados;
    $r->id = 1216;

    return $r;
}

test('o card da pesquisa processual avisa que nao e certidao e nomeia o arquivo pelo que ele e', function () {
    // Payload real do lote 324 (usuário 533): nenhum processo, comprovante = print do e-SAJ.
    // 🔴 O exemplar de 1º grau é `tjsp_esaj_primeiro_grau`, o NOSSO. A paga `tjsp_primeiro_grau`
    // saiu da prateleira em 2026-09-03 (21× menos movimentação pelo mesmo preço) e, fora do grupo
    // `processual`, o presenter volta a rotular "Regular" — que é justamente o vocabulário de
    // certidão que este arquivo existe para impedir. O 2º grau segue sendo o pago.
    $resultado = resultadoProcessual([
        'tjsp_esaj_primeiro_grau' => [
            'status' => 'Negativa',
            'mensagem' => 'Nada consta para este documento.',
            'registros' => [],
            'nada_consta' => true,
            'total_registros' => 0,
            'comprovante_arquivo' => 'comprovantes/533/2026/08/Tjsp Esaj Primeiro Grau.pdf',
        ],
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado);
    $b = collect($blocos)->firstWhere('chave', 'tjsp_esaj_primeiro_grau');

    expect($b)->not->toBeNull()
        // Badge diz o ACHADO, não a regularidade: "Regular" aqui lia como certidão negativa.
        ->and($b['badge']['label'])->toBe('Sem processos')
        ->and($b['comprovante_rotulo'])->toBe('Ver espelho da consulta')
        ->and($b['nota'])->toContain('não uma certidão')
        ->and($b['nota'])->toContain('fé pública');
});

test('a fita da tabela mostra o achado da pesquisa, nao o vocabulario de certidao', function () {
    $strip = app(ResultadoDetalhePresenter::class)->certidoes(resultadoProcessual([
        'tjsp_esaj_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0],
        'tjsp_segundo_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 3],
    ]));
    $por = collect($strip)->keyBy('chave');

    expect($por['tjsp_esaj_primeiro_grau']['label'])->toBe('Sem processos')
        ->and($por['tjsp_esaj_primeiro_grau']['descricao'])->toContain('não certidão')
        ->and($por['tjsp_segundo_grau']['label'])->toBe('3 processos');
});

test('consulta que NAO concluiu mantem o rotulo original — nao inventa "sem processos"', function () {
    // 🔴 A regressão que a suíte pegou: `Indeterminada` virando "Sem processos" afirmaria um achado
    // que ninguém fez. Vale para toda fonte do grupo processual, não só o TJSP.
    $strip = app(ResultadoDetalhePresenter::class)->certidoes(resultadoProcessual([
        'tjsp_esaj_primeiro_grau' => ['status' => 'Indeterminada', 'total_registros' => 0],
    ]));

    expect(collect($strip)->firstWhere('chave', 'tjsp_esaj_primeiro_grau')['label'])
        ->not->toBe('Sem processos');
});

test('toda fonte do grupo processual carrega o chip "Nao e certidao"', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Acumula e compara de uma vez: `toContain` por fonte falharia na primeira e esconderia as
    // demais, e o segundo argumento dele é outro valor esperado, não mensagem de erro.
    $semAviso = [];
    foreach ((array) config('advocacia.grupos.processual.fontes', []) as $chave) {
        if (! in_array('Não é certidão', array_column($catalogo->especificidades($chave), 'rotulo'), true)) {
            $semAviso[] = $chave;
        }
    }

    expect($semAviso)->toBe([]);

    // 🔴 E ganha o PRIMEIRO slot do rodapé do card. O card mostra UM chip e joga o resto num
    // "+N" que é `span` e não abre nada: com peso empatado, `CPF indisponível` (declarado antes)
    // roubava a vaga e o aviso sumia — medido no card do TJRJ/eproc em 2026-08-19.
    $perdeuAVaga = [];
    foreach ((array) config('advocacia.grupos.processual.fontes', []) as $chave) {
        $chips = collect($catalogo->especificidades($chave))->sortByDesc('peso')->values();
        if (($chips[0]['rotulo'] ?? null) !== 'Não é certidão') {
            $perdeuAVaga[] = $chave;
        }
    }

    expect($perdeuAVaga)->toBe([]);

    // O grupo se anuncia como PESQUISA: "Consultas processuais" ao lado de "Certidões judiciais"
    // não marcava a diferença para quem procura documento.
    expect(config('advocacia.grupos.processual.label'))->toBe('Pesquisa processual');
});

test('as DUAS civeis de 1º grau do TJSP convivem, e o rotulo diz qual e qual', function () {
    // 🔄 DECISÃO REVISTA DUAS VEZES, e a segunda revisão desfez um erro nosso.
    //
    // 1) Até 2026-08-30 a `certidao_tjsp` ficava visível em manutenção: sem ela, quem procurasse a
    //    certidão do TJSP não achava NADA com esse nome e comprava a pesquisa processual — foi o
    //    que houve com o usuário 533, a origem deste arquivo.
    // 2) Em 2026-08-30 ela SAIU, por duas razões. A primeira era boa (a etapa 2 estava `615` na
    //    origem: cobraria o pedido sem entregar). A segunda era FALSA — a de que a
    //    `certidao_tjsp_civel` "entrega o mesmo documento".
    // 3) Em 2026-09-10 as duas razões caíram. A etapa 2 voltou (medida em `608`, erro de negócio,
    //    em 2026-09-08) e o acervo cível do TJSP mostrou-se PARTIDO EM DOIS: `certidao_tjsp` é o
    //    **eproc**, `certidao_tjsp_civel` é o **SAJ**, e o tribunal manda somar as duas desde
    //    31/03/2025. Enquanto esta ficou fora, vendemos meia resposta sem o cliente saber.
    //
    // O invariante que o teste protege é o mesmo desde o usuário 533 — quem procura certidão do
    // TJSP acha certidão, e sabe qual está comprando. O que mudou é que agora são DUAS, e o teste
    // trava justamente o que impede a confusão: elas coexistem e os rótulos as distinguem.
    $catalogo = app(CatalogoFontesAvulsas::class);
    $judicial = collect($catalogo->grupos()['judicial']['fontes'])->keyBy('chave');

    expect($judicial)->toHaveKey('certidao_tjsp')
        ->and($judicial)->toHaveKey('certidao_tjsp_civel');

    $eproc = (string) $judicial['certidao_tjsp']['nome'];
    $saj = (string) $judicial['certidao_tjsp_civel']['nome'];

    expect($eproc)->not->toBe($saj)
        ->and(mb_strtolower($eproc))->toContain('eproc')
        ->and(mb_strtolower($saj))->toContain('saj');

    // A do SAJ não depende de credencial e segue vendável. A do eproc exige login do solicitante:
    // sem ele fica INDISPONÍVEL em vez de cobrar — por isso `selecionavel` dela não é asserção
    // deste teste, e sim de `TjspPedidoCertidaoFonteTest`.
    expect($judicial['certidao_tjsp_civel']['selecionavel'])->toBeTrue()
        ->and($catalogo->chavesDisponiveis())->toContain('certidao_tjsp_civel');
});

test('a distincao pesquisa x certidao e a TELA; o preco segue a categoria', function () {
    // Decisão do dono do produto (2026-08-19): baixar o preço da pesquisa foi tentado e revertido.
    // Preço não é o canal de aviso — quem lê "R$ 0,50" não conclui "isto não é certidão", só
    // conclui "é mais barato". O que separa os dois produtos é o que a tela diz: grupo próprio,
    // chip no card, aviso no carrinho e vocabulário do resultado. Este teste existe para que
    // ninguém "conserte" a clareza mexendo na tabela de preços de novo.
    $catalogo = app(CatalogoFontesAvulsas::class);

    // 2026-10-06: o Felipe decidiu preço por CATEGORIA no Gratuito depois de comparar com os
    // concorrentes — processos R$ 3,90, certidões R$ 4,90. A tela continua sendo o canal de
    // aviso; a diferença de preço é de mercado, não de comunicação.
    expect($catalogo->precoDe('tjsp_esaj_primeiro_grau'))->toBe(3.90)
        ->and($catalogo->precoDe('certidao_mpf'))->toBe(4.90)
        ->and($catalogo->precoDe('certidao_tjsp'))->toBe(4.90);
});

test('certidao_tjsp declara esfera assim que o mapa de esferas existir', function () {
    // 🔴 Guard de PENDÊNCIA ENTRE FRENTES, não de regra de negócio.
    //
    // `certidao_tjsp` entrou no catálogo por causa desta mudança (antes ela não era publicada), e o
    // mapa `advocacia.esferas` — que alimenta o filtro Federais/Estaduais/Municipais da vitrine — é
    // de outra frente, ainda não commitada em 2026-08-19. A linha `'certidao_tjsp' => 'estadual'`
    // vive hoje só na árvore de trabalho: some se aquela frente for reconstruída a partir do HEAD.
    //
    // Sem esta asserção o sintoma seria mudo: a fonte continua no catálogo e simplesmente NÃO
    // aparece em nenhum dos filtros de esfera — some da vitrine para quem filtra por Estaduais, que
    // é como uma due diligence é montada.
    //
    // `skip` quando o mapa não existe: num checkout limpo do HEAD não há mapa, não há filtro e não
    // há o que garantir. Quando a outra frente landar, este teste passa a cobrar a linha.
    $mapa = (array) config('advocacia.esferas', []);

    expect($mapa['certidao_tjsp'] ?? null)->toBe('estadual');
})->skip(
    fn () => (array) config('advocacia.esferas', []) === [],
    'O mapa advocacia.esferas ainda não existe neste checkout — nada a garantir.',
);
