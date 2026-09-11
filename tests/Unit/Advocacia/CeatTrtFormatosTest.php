<?php

use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;

/**
 * 🔴 A CEAT tem MAIS DE DOIS formatos de resposta, e ler só alguns devolve bloco com buraco sobre um
 * `200`. O docblock de `mapearSucesso` conhecia dois (família TRT2 e PJe); a medição TRT a TRT de
 * 2026-09-11 achou os outros, e em quatro deles o normalizador perdia campo de certidão:
 *
 *   TRT1  · `data_expedicao` + `data_validade` + `numero_certidao` → perdia emissão e VALIDADE
 *   TRT7  · `data_hora_emissao` + `data_hora_validade` + `processos[]` → perdia emissão, validade
 *           e, num alvo positivo, a LISTA de processos (`processos`/`quantidade_processos`)
 *   TRT10 · `certidao_codigo` + `normalizado_expedicao` → perdia código e emissão
 *   TRT17 · `codigo_autenticidade` → perdia o código da certidão
 *
 * Validade perdida é a pior das quatro: é ela que alimenta o alerta de vencimento da certidão.
 *
 * Fixtures = respostas REAIS dessa medição (CNPJ da empresa própria), com o link temporário do
 * comprovante trocado por placeholder que preserva a extensão e o eco de params removido do header.
 */
function ceatFixture(string $arquivo): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/Consultas/ceat/{$arquivo}")), true);
}

dataset('ceat_formatos_medidos', [
    'TRT1 · certidão simples em PDF' => ['trt1_200.json', '209100/2026', '10/09/2026', '10/10/2026'],
    'TRT4 · PJe em HTML' => ['trt4_200.json', '107.721.659.951', '10/09/2026', null],
    'TRT6 · PJe com ações e nomes associados' => ['trt6_200.json', '96.331.728.226', '10/09/2026', null],
    'TRT7 · formato próprio em PDF' => ['trt7_200.json', '46288', '10/09/2026', '10/10/2026'],
    'TRT10 · família TRT2 com chaves curtas' => ['trt10_200.json', '101.678.416.022', '10/09/2026', null],
    'TRT11 · miolo aninhado em detalhes_certidao, PDF' => ['trt11_200.json', '709779', '10/09/2026', null],
    'TRT17 · família TRT2 com código de autenticidade' => ['trt17_200.json', '88.282.112.048', '10/09/2026', null],
]);

test('CEAT: cada formato medido entrega veredito, código, emissão e validade', function (string $arquivo, string $codigo, string $emissao, ?string $validade) {
    $bloco = (new CeatTrtFonte)->normalizar(ceatFixture($arquivo), 'sucesso')['ceat_trt'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['certidao_codigo'])->toBe($codigo)
        ->and($bloco['emissao_data'])->toBe($emissao)
        ->and($bloco['data_validade'])->toBe($validade);
})->with('ceat_formatos_medidos');

/**
 * Rede para o formato que ainda não chegou: em vez de listar nomes de chave (o erro que deixou
 * os quatro buracos passarem), olha o SIGNIFICADO pelo nome — o que fala de emissão, validade,
 * código ou processo tem de aparecer no bloco. Fixture nova entra aqui sem editar o teste.
 */
test('CEAT: nenhuma resposta medida tem campo de certidão que o normalizador ignora', function () {
    foreach (glob(base_path('tests/Fixtures/Consultas/ceat/*.json')) as $caminho) {
        $raw = json_decode((string) file_get_contents($caminho), true);
        $bloco = (new CeatTrtFonte)->normalizar($raw, 'sucesso')['ceat_trt'];
        $nome = basename($caminho);

        // Achata um nível: o TRT11 aninha o miolo em `detalhes_certidao`, e olhar só o topo deixaria o
        // formato aninhado passar sem conferência.
        $d0 = $raw['data'][0];
        foreach ($raw['data'][0] as $chave => $valor) {
            if (is_array($valor) && ! array_is_list($valor)) {
                foreach ($valor as $sub => $subValor) {
                    $d0["{$chave}.{$sub}"] = $subValor;
                }
            }
        }

        $escalar = fn (string $padrao) => collect($d0)->contains(
            fn ($valor, $chave) => preg_match($padrao, (string) $chave) === 1 && is_scalar($valor) && trim((string) $valor) !== '',
        );
        // Só LISTA conta como processos: `processos_encontrados_cpf_cnpj` é um objeto, e confundi-lo com
        // lista acusaria processo perdido em toda certidão negativa da família TRT2.
        $lista = fn (string $padrao) => collect($d0)->contains(
            fn ($valor, $chave) => preg_match($padrao, (string) $chave) === 1 && is_array($valor) && array_is_list($valor) && $valor !== [],
        );

        expect($bloco['status'])->not->toBeNull("{$nome}: 200 sem veredito");

        if ($escalar('/emiss|expedi/')) {
            expect($bloco['emissao_data'])->not->toBeNull("{$nome}: emissão perdida");
        }
        if ($escalar('/validade/')) {
            expect($bloco['data_validade'])->not->toBeNull("{$nome}: validade perdida");
        }
        if ($escalar('/(^|\.)(codigo_|numero_certidao$|certidao_codigo$)/')) {
            expect($bloco['certidao_codigo'])->not->toBeNull("{$nome}: código da certidão perdido");
        }
        if ($lista('/processos|acoes_trabalhistas/')) {
            expect($bloco['processos_cnpj'])->not->toBe([], "{$nome}: lista de processos perdida");
        }
    }
});
