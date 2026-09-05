<?php

use App\Models\Investigacao;
use App\Services\Investigacao\LeituraAssistida;
use Illuminate\Support\Facades\Http;

/**
 * A trava do §5.3 do plano: o modelo redige, o acervo é que afirma.
 *
 * O que se testa aqui não é a qualidade do texto — é a garantia de que número que não está no
 * dossiê não chega ao papel. Num documento que vai a juízo, uma matrícula inventada é pior que
 * bloco de leitura nenhum.
 */
function dossieDeTeste(): array
{
    return [
        'investigacao' => new Investigacao([
            'nome' => 'Caso de teste',
            'alvo_nome' => 'FULANO DE TAL',
            'alvo_documento' => '01073199185',
            'finalidade_lgpd' => 'EXECUCAO',
        ]),
        'arestas' => [[
            'de' => 'FULANO DE TAL',
            'documento' => '01073199185',
            'total' => 1,
            'grupos' => [[
                'vinculo' => 'Sócio', 'confianca' => 'Cadastro oficial', 'fonte' => 'Receita',
                'explicacao' => '', 'quantos' => 1, 'itens' => ['ACME LTDA 26.407.350/0001-60'], 'desde' => null,
            ]],
        ]],
        'fichas' => [[
            'documento' => '01073199185',
            'documento_formatado' => '010.731.991-85',
            'rotulo' => 'FULANO DE TAL',
            'raiz' => true,
            'peso' => 'completa',
            'bens' => [['identificador' => 'Matrícula 74922', 'confianca' => 'INDICIO']],
            'ficha_cadastral' => ['capital_social' => 90000],
            'totais' => ['bens' => 1, 'processos' => 0, 'consultas' => 1],
        ]],
        'totais' => ['documentos' => 1, 'bens' => 1, 'gasto' => 3.6],
        'emitidoEm' => '27/08/2026 21:00',
    ];
}

function respostaGemini(array $conteudo): void
{
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
        'candidates' => [['content' => ['parts' => [['text' => json_encode($conteudo)]]]]],
        'usageMetadata' => ['totalTokenCount' => 1234],
    ])]);
}

beforeEach(function () {
    config(['services.gemini.key' => 'chave-de-teste', 'services.gemini.model' => 'gemini-3.6-flash']);
});

it('imprime a leitura que só cita número do próprio dossiê', function () {
    respostaGemini([
        'sumario' => 'O alvo 010.731.991-85 é sócio da ACME LTDA (26.407.350/0001-60) e há apontamento da matrícula 74922.',
        'rede' => 'A rede tem 1 empresa e 2 documentos.',
        'diligencia' => [['passo' => 'Pedir certidão da matrícula 74922', 'porque' => 'O ONR devolve apontamento, não propriedade.']],
        'hipoteses' => [],
    ]);

    $leitura = app(LeituraAssistida::class)->paraDossie(dossieDeTeste());

    expect($leitura)->not->toBeNull()
        ->and($leitura['sumario'])->toContain('74922')
        ->and($leitura['diligencia'])->toHaveCount(1)
        ->and($leitura['recusados'])->toBe([])
        ->and($leitura['modelo'])->toBe('gemini-3.6-flash');
});

// 🔴 O caso que justifica a trava inteira: matrícula que ninguém consultou, escrita com a mesma
// confiança do resto do parágrafo.
it('derruba o campo que cita matrícula que não está no acervo', function () {
    respostaGemini([
        'sumario' => 'O alvo é titular das matrículas 74922 e 88888 em Dourados.',
        'rede' => 'A rede gira em torno de uma empresa.',
        'diligencia' => [],
        'hipoteses' => [],
    ]);

    $leitura = app(LeituraAssistida::class)->paraDossie(dossieDeTeste());

    expect($leitura)->not->toBeNull()
        ->and($leitura)->not->toHaveKey('sumario')
        ->and($leitura['rede'])->toContain('empresa')
        ->and($leitura['recusados'])->toContain('sumario');
});

// A máscara é o mesmo problema com outra roupa: o CPF cheio não está no payload, então completá-lo
// cai na trava sem precisar de regra própria.
it('derruba o texto que completa CPF mascarado', function () {
    respostaGemini([
        'sumario' => 'O sócio ***387.331** é, na verdade, o CPF 78738733153.',
        'rede' => 'Rede pequena.',
        'diligencia' => [],
        'hipoteses' => [],
    ]);

    expect(app(LeituraAssistida::class)->paraDossie(dossieDeTeste())['recusados'])->toContain('sumario');
});

// 🔴 Valor com separador quebrado por não-dígito vira 90 · 000 · 00 — três pedaços curtos que
// passariam por uma conferência de sequência. Capital social inventado decide se vale penhorar.
it('aceita o valor do acervo escrito na grafia brasileira', function () {
    respostaGemini([
        'sumario' => 'A empresa tem capital social de R$ 90.000,00.',
        'rede' => 'Rede pequena.',
        'diligencia' => [],
        'hipoteses' => [],
    ]);

    expect(app(LeituraAssistida::class)->paraDossie(dossieDeTeste()))->toHaveKey('sumario');
});

it('derruba o valor que o acervo não tem', function () {
    respostaGemini([
        'sumario' => 'A empresa tem capital social de R$ 4.750.000,00.',
        'rede' => 'Rede pequena.',
        'diligencia' => [],
        'hipoteses' => [],
    ]);

    expect(app(LeituraAssistida::class)->paraDossie(dossieDeTeste())['recusados'])->toContain('sumario');
});

// A trava não pode derrubar prosa correta, senão vira ruído e ninguém a leva a sério.
it('não confunde ordinal de prosa com citação de número', function () {
    respostaGemini([
        'sumario' => 'São 3 empresas, 2 imóveis e 1 veículo, em 4 municípios.',
        'rede' => 'Rede pequena.',
        'diligencia' => [],
        'hipoteses' => [],
    ]);

    expect(app(LeituraAssistida::class)->paraDossie(dossieDeTeste())['recusados'])->toBe([]);
});

// Hipótese sem ressalva não chega ao papel — e o item inteiro cai, não só o campo que falta.
it('derruba a hipótese que cita número estranho, sem levar as outras junto', function () {
    respostaGemini([
        'sumario' => 'Sumário limpo.',
        'rede' => 'Rede pequena.',
        'diligencia' => [],
        'hipoteses' => [
            ['hipotese' => 'Blindagem via matrícula 99999', 'base' => 'Inventada', 'nao_afirma' => 'Nada prova intenção.'],
            ['hipotese' => 'Concentração no imóvel 74922', 'base' => 'Apontamento do ONR', 'nao_afirma' => 'Apontamento não é propriedade.'],
        ],
    ]);

    $leitura = app(LeituraAssistida::class)->paraDossie(dossieDeTeste());

    expect($leitura['hipoteses'])->toHaveCount(1)
        ->and($leitura['hipoteses'][0]['hipotese'])->toContain('74922')
        ->and($leitura['recusados'])->toContain('hipoteses');
});

it('devolve nulo sem chave, para o dossiê sair inteiro sem o bloco', function () {
    config(['services.gemini.key' => '']);

    expect(app(LeituraAssistida::class)->paraDossie(dossieDeTeste()))->toBeNull();
});

it('devolve nulo quando o modelo cai, em vez de derrubar o relatório', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'high demand']], 503)]);

    expect(app(LeituraAssistida::class)->paraDossie(dossieDeTeste()))->toBeNull();
});
