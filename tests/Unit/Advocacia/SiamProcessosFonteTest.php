<?php

use App\Services\Consultas\Fontes\Advocacia\SiamProcessosFonte;
use App\Services\Consultas\Providers\SiamProvider;
use App\Services\Consultas\Siam\ProcessoParser;
use Illuminate\Support\Facades\Http;

/**
 * SIAM/MG — processos ambientais de Minas. Contrato medido em 2026-08-24 (R$ 0, HTTP direto).
 *
 * Cada caso aqui é uma armadilha MEDIDA na origem, não hipótese:
 *   1. o HTML é **ISO-8859-1 sem declarar charset** e a querystring dos links vem com espaço e
 *      acento CRUS (`nome_empreendedor=VALE S.A`, `nom_municipio=BARÃO DE COCAIS`);
 *   2. a busca casa documento por **SUBSTRING** — `11111111111` traz cadastro de 14 dígitos junto;
 *   3. o mesmo documento responde por DOIS caminhos com conjuntos diferentes (empreendedor ×
 *      empreendimento: 44 e 50 processos na VALE), e o processo comum aos dois não pode duplicar;
 *   4. zero resultado é `200` limpo com `Total de Registros: 0` — negativa legítima, nunca erro;
 *   5. página irreconhecível NÃO pode virar "nada consta": é fonte ambiental, e inventar ausência
 *      de processo é o erro do `certidao_tcu` com o sinal invertido.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['siam_processos']);
    config()->set('consultas.providers.siam.base_url', 'https://siam.test/siam/processo');
    config()->set('consultas.providers.siam.pausa_ms', 0);
    config()->set('consultas.providers.siam.max_empreendedores', 6);
});

/** latin1: é como a origem responde, sem declarar charset. */
function siamLatin1(string $html): string
{
    return mb_convert_encoding($html, 'ISO-8859-1', 'UTF-8');
}

/**
 * Etapa 1. `$extra` simula o cadastro homônimo que o LIKE da origem traz junto — documento
 * PARECIDO, pessoa outra.
 */
function siamListaHtml(int $total = 1, bool $extra = false): string
{
    $linha = fn (string $doc, string $cod, string $nome, string $municipio) => '<tr><td><a href="../processo/'
        ."processo_emprto_emprdor.jsp?pageheader=null&cod_empreendedor={$cod}&nome_empreendedor={$nome}"
        ."&cpf_cnpj_emprdor={$doc}&nom_municipio={$municipio}\">{$doc}</a></td>"
        ."<td>{$nome}</td><td>{$municipio}</td></tr>";

    $linhas = $linha('33592510000154', '503736', 'VALE S.A', 'BARÃO DE COCAIS');
    if ($extra) {
        // 13 dígitos: documento guardado em campo numérico, como a origem realmente tem.
        $linhas .= $linha('3359251000015', '847037', 'OUTRA EMPRESA - ERRADO', 'SERRANA');
    }

    return siamLatin1(
        '<html><body>'.siamScriptDaOrigem()
        .'<span class="UptInputHeader"> Total de Registros: '.$total.'</span>'
        .'<table class="OraTable"><thead><tr><td class="OraTableColumnHeader">CPF\CNPJ Empreendedor</td>'
        .'<td class="OraTableColumnHeader">Empreendedor</td><td class="OraTableColumnHeader">Município</td></tr>'
        .'</thead><tbody>'.$linhas.'</tbody></table></body></html>',
    );
}

/**
 * O JavaScript que o JSP serve ANTES da tabela. Está no fixture de propósito: o `i<clen` faz
 * `strip_tags()` ler `<clen ...` como abertura de tag e engolir o documento até o próximo `>` —
 * foi o que fez a busca da VALE, com a página inteira na mão, voltar "não reconhecida".
 */
function siamScriptDaOrigem(): string
{
    return '<script language="javascript">function validaCpfCnpj(cpfcnpj) { '
        .'for (var i=0; i<cpfcnpj.length; i++) { if (clen > 11) { return validaCNPJ(cpfcnpj); } } }</script>';
}

/** Etapa 2 (vale para os dois caminhos: a tela de processos é a mesma). */
function siamProcessosHtml(array $processos, int $total = 1): string
{
    $linhas = '';
    foreach ($processos as [$numero, $cod, $empreendimento, $quantidade]) {
        $linhas .= "<tr class=\"OraTableCellText\"><td><a href=\"javascript:escolheEmprto({$cod})\">{$numero}</a></td>"
            ."<td>VALE S.A</td><td>{$empreendimento}</td><td>{$quantidade}</td></tr>";
    }

    return siamLatin1(
        '<html><body>'.siamScriptDaOrigem()
        .'<span class="UptInputHeader"> Total de Registros: '.$total.'</span>'
        .'<table class="OraTable"><thead><tr><td class="OraTableColumnHeader">Processo Tecnico</td>'
        .'<td class="OraTableColumnHeader">Empreendedor</td><td class="OraTableColumnHeader">Empreendimento</td>'
        .'<td class="OraTableColumnHeader">Total de Processos</td></tr></thead>'
        .'<tbody>'.$linhas.'</tbody></table></body></html>',
    );
}

/** Página que a origem devolve quando não achou nada: `200` limpo, tabela montada, contagem zero. */
function siamZeroHtml(): string
{
    return siamLatin1(
        '<html><body><span class="UptInputHeader"> Total de Registros: 0</span>'
        .'<table class="OraTable"><tbody><tr><td>Nenhum registro selecionado</td></tr></tbody></table></body></html>',
    );
}

/**
 * Encaminha cada URL para a resposta certa. Os dois caminhos batem no MESMO jsp — o que os separa
 * é `cod_empreendedor` (etapa 2 do empreendedor) contra `cpf_cnpj_emp` (empreendimento direto).
 */
function siamFake(string $lista, string $etapa2, string $empreendimento): void
{
    Http::fake(function ($request) use ($lista, $etapa2, $empreendimento) {
        $url = $request->url();

        return match (true) {
            str_contains($url, 'index.jsp') => Http::response($lista),
            str_contains($url, 'cpf_cnpj_emp=') => Http::response($empreendimento),
            default => Http::response($etapa2),
        };
    });
}

it('lê a querystring latin1 com espaço e acento crus', function () {
    $empreendedores = (new ProcessoParser)->empreendedores(siamListaHtml());

    expect($empreendedores)->toHaveCount(1)
        ->and($empreendedores[0]['nome'])->toBe('VALE S.A')
        // 🔴 A regressão que o espaço causava: cortar o href no primeiro branco perdia
        // `nom_municipio` e `cod_empreendedor` de toda cidade de nome composto.
        ->and($empreendedores[0]['municipio'])->toBe('BARÃO DE COCAIS')
        ->and($empreendedores[0]['cod_empreendedor'])->toBe('503736')
        ->and($empreendedores[0]['documento'])->toBe('33592510000154');
});

it('separa linha de processo de cabeçalho pela forma do número, não pela posição', function () {
    $processos = (new ProcessoParser)->processos(siamProcessosHtml([['10807/2012', '692037', 'VALE S.A', '40']]));

    expect($processos)->toHaveCount(1)
        ->and($processos[0])->toMatchArray([
            'processo' => '10807/2012',
            'empreendimento' => 'VALE S.A',
            'total_processos' => '40',
            'cod_empreendimento' => '692037',
        ]);
});

it('sem a contagem declarada a página não é reconhecida', function () {
    // `Total de Registros: N` é o único juiz de "achou nada". Sem a frase, o layout mudou.
    expect((new ProcessoParser)->totalRegistros('<html><body>oops</body></html>'))->toBeNull()
        ->and((new ProcessoParser)->totalRegistros(siamZeroHtml()))->toBe(0);
});

it('acha a contagem apesar do JavaScript com `<` e dos bytes latin1', function () {
    // 🔴 A regressão real: `strip_tags()` engolia a página a partir do `i<clen` do script, e
    // `preg_match` com `/u` sobre os bytes ISO-8859-1 devolvia `false` em silêncio. Cada um
    // sozinho já transformava consulta com 44 processos em "origem não reconhecida" — e daí em
    // `retry`, numa fonte que estava respondendo perfeitamente.
    expect((new ProcessoParser)->totalRegistros(siamListaHtml()))->toBe(1)
        ->and((new ProcessoParser)->totalRegistros(siamProcessosHtml([['10807/2012', '692037', 'VALE S.A', '40']])))->toBe(1);
});

it('descarta o cadastro de documento apenas parecido que o LIKE da origem traz junto', function () {
    siamFake(
        siamListaHtml(total: 2, extra: true),
        siamProcessosHtml([['10807/2012', '692037', 'VALE S.A', '40']]),
        siamZeroHtml(),
    );

    $fonte = new SiamProcessosFonte;
    $resposta = (new SiamProvider)->consultar($fonte->slug(), ['documento' => '33592510000154']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['siam_processos'];

    // 🔴 Atribuir ao alvo o processo ambiental de um terceiro é pior do que não achar nada.
    expect($resposta->raw['total_empreendedores'])->toBe(1)
        ->and($resposta->raw['descartados_por_documento'])->toBe(1)
        // A etapa 2 do homônimo nem chega a ser aberta.
        ->and($bloco['mensagem'])->toContain('apenas parecido');

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'cod_empreendedor=847037'));
});

it('une os dois papéis sem duplicar o processo comum aos dois', function () {
    siamFake(
        siamListaHtml(),
        siamProcessosHtml([
            ['10807/2012', '692037', 'VALE S.A', '40'],
            ['03796/2004', '503431', 'CVRD - MINA DE ALEGRIA', '33'],
        ], total: 2),
        // O caminho do empreendimento repete o 10807/2012 e traz um que o outro não tem.
        siamProcessosHtml([
            ['10807/2012', '692037', 'VALE S.A', '40'],
            ['03951/2004', '503586', 'CVRD - COMPLEXO INDUSTRIAL', '20'],
        ], total: 2),
    );

    $fonte = new SiamProcessosFonte;
    $resposta = (new SiamProvider)->consultar($fonte->slug(), ['documento' => '33592510000154']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['siam_processos'];

    expect($resposta->status)->toBe('sucesso')
        // Origem gratuita: nunca faturada, e o preço é zero — não é omissão, é declaração.
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    // 3 processos distintos, não 4: o 10807/2012 aparece nos dois caminhos e vira UMA linha.
    expect($bloco['total_processos'])->toBe(3)
        ->and($bloco['status_consulta'])->toBe('SUCESSO');

    $porProcesso = collect($bloco['registros'])->keyBy('processo');

    expect($porProcesso['10807/2012']['papel'])->toBe('Empreendedor e empreendimento')
        // O município vem do cadastro do empreendedor, que só a etapa 2 conhece — a linha unida
        // não pode perder o que o outro caminho não tinha.
        ->and($porProcesso['10807/2012']['municipio'])->toBe('BARÃO DE COCAIS')
        ->and($porProcesso['03796/2004']['papel'])->toBe('Empreendedor')
        ->and($porProcesso['03951/2004']['papel'])->toBe('Empreendimento')
        ->and($porProcesso['03951/2004']['processos_vinculados'])->toBe('20');
});

it('zero nos dois caminhos é negativa legítima, e sem afirmar regularidade', function () {
    siamFake(siamZeroHtml(), siamZeroHtml(), siamZeroHtml());

    $fonte = new SiamProcessosFonte;
    $resposta = (new SiamProvider)->consultar($fonte->slug(), ['documento' => '98765432109876']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['siam_processos'];

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['registros'])->toBe([])
        // 🔴 Dizer "regular" aqui inverteria o sentido: quem não consta pode simplesmente não
        // exercer atividade sujeita a licenciamento — ou estar operando sem ela.
        ->and($bloco['mensagem'])->toContain('não atesta regularidade');
});

it('página irreconhecível nos dois caminhos vira retry, nunca nada consta', function () {
    Http::fake(['*' => Http::response('<html><body>oops</body></html>')]);

    $resposta = (new SiamProvider)->consultar('siam/processos', ['documento' => '33592510000154']);

    expect($resposta->status)->toBe('retry')
        ->and((new SiamProcessosFonte)->normalizar($resposta->raw, $resposta->status))->toBe([]);
});

it('um caminho fora do ar não apaga o outro, e o resultado avisa que pode faltar coisa', function () {
    Http::fake(function ($request) {
        return str_contains($request->url(), 'index.jsp')
            ? Http::response('erro', 500)
            : Http::response(siamProcessosHtml([['10807/2012', '692037', 'VALE S.A', '40']]));
    });

    $fonte = new SiamProcessosFonte;
    $resposta = (new SiamProvider)->consultar($fonte->slug(), ['documento' => '33592510000154']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['siam_processos'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['total_processos'])->toBe(1)
        // Relação parcial que se anuncia parcial. Silêncio aqui viraria "só tem isto".
        ->and($bloco['mensagem'])->toContain('pode estar incompleta');
});

it('zero em um caminho e falha no outro nao comprovam ausencia ambiental', function () {
    Http::fake(fn ($request) => str_contains($request->url(), 'index.jsp')
        ? Http::response(siamZeroHtml()) : Http::response('<h1>Manutencao</h1>', 503));
    $r = (new SiamProvider)->consultar('siam/processos', ['documento' => '33592510000154']);
    expect($r->status)->toBe('retry');
});

it('não abre a etapa 2 além do teto, e marca quem ficou de fora', function () {
    config()->set('consultas.providers.siam.max_empreendedores', 0);
    siamFake(siamListaHtml(), siamProcessosHtml([['10807/2012', '692037', 'VALE S.A', '40']]), siamZeroHtml());

    $fonte = new SiamProcessosFonte;
    $resposta = (new SiamProvider)->consultar($fonte->slug(), ['documento' => '33592510000154']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['siam_processos'];

    // O cadastro continua na relação — o teto corta o DETALHE, não a existência.
    expect($bloco['total_empreendedores'])->toBe(1)
        ->and($bloco['registros'][0]['situacao'])->toBe('Detalhamento não aberto (limite da consulta)');

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'cod_empreendedor='));
});

it('aceita CPF sem gate de env, ao contrário da CETESB', function () {
    config()->set('advocacia.fontes_pf_liberadas', []);

    // O formulário da origem valida CPF num ramo próprio, e a chamada não custa nada — não há
    // capacidade teórica a proteger com gate.
    expect((new SiamProcessosFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

it('sem documento a fonte se recusa em vez de chamar a origem à toa', function () {
    $fonte = new SiamProcessosFonte;

    expect($fonte->aplicavelPara(['documento' => '']))->toBeFalse()
        ->and($fonte->aplicavelPara(['cpf' => '123.456.789-09']))->toBeTrue()
        ->and($fonte->params(['cnpj' => '33.592.510/0001-54'])['documento'])->toBe('33592510000154');
});
