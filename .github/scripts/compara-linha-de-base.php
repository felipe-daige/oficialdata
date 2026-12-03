<?php

/**
 * Compara o resultado do Pest (JUnit) com a linha de base de falhas conhecidas.
 *
 * Uso: php compara-linha-de-base.php <junit.xml> <linha-de-base.txt> [pasta-das-partes]
 *
 * Em paralelo cada processo grava o próprio JUnit na pasta das partes (`--tmp-dir`) e o paratest
 * junta tudo no fim. A junção dele recusa UTF-8 inválido, e o Pest corta o nome da SUÍTE com dataset
 * no meio do acento (`Str::beforeLast` acha a posição em caracteres e corta em bytes: "it lê a
 * certid\xC3"); o nome do teste, que é o que a linha de base usa, sai inteiro. Quando a junção falha
 * as partes ficam na pasta, e são elas que este script lê (03/12/2026). Precisa haver uma parte
 * inteira por processo (`PEST_PROCESSOS`): faltou uma, o processo morreu e levou os testes dele.
 *
 * - Falha NOVA (não está na linha de base) → sai 1. É o que o CI existe para pegar.
 * - Falha que SAIU da linha de base → aviso para enxugar o arquivo (não falha).
 * - Sem arquivo de linha de base → qualquer falha sai 1.
 * - JUnit ausente ou com menos de 1.000 testes → sai 1: a suíte não carregou (foi o caso do
 *   "Cannot redeclare" de 12/10/2026, quando o pest morria antes do primeiro teste).
 *
 * Grava `falhas-atuais.txt` ao lado do JUnit, no formato da linha de base, para que atualizar a
 * linha de base seja copiar o artefato.
 */
[$script, $junit, $arquivoBase, $pastaPartes] = $argv + [null, null, null, null];
$resumo = getenv('GITHUB_STEP_SUMMARY') ?: 'php://stdout';

$arquivos = $junit && is_file($junit) ? [$junit] : [];
if (! $arquivos && $pastaPartes) {
    $arquivos = array_values(array_filter(glob($pastaPartes.'/*_junit') ?: [], fn ($f) => filesize($f) > 0));
    $processos = (int) (getenv('PEST_PROCESSOS') ?: 1);
    if ($arquivos && count($arquivos) !== $processos) {
        fwrite(STDERR, '::error::'.count($arquivos)." parte(s) de JUnit para $processos processos: algum processo morreu. Ver pest.txt.\n");
        exit(1);
    }
}
if (! $arquivos) {
    fwrite(STDERR, "::error::JUnit não encontrado ($junit) — a suíte não rodou.\n");
    exit(1);
}

// O JUnit do Pest sai com UTF-8 inválido (o nome do teste é cortado no meio de um acento:
// "certid\xC3") e com mensagens de falha de vários MB (HTML de tela inteira). Sem `mb_scrub` e
// LIBXML_PARSEHUGE o arquivo inteiro é recusado — medido no ensaio de 13/10/2026.
$total = 0;
$falhas = [];
foreach ($arquivos as $arquivo) {
    $xml = simplexml_load_string(mb_scrub((string) file_get_contents($arquivo), 'UTF-8'), 'SimpleXMLElement', LIBXML_PARSEHUGE);
    if ($xml === false) {
        fwrite(STDERR, "::error::JUnit ilegível ($arquivo).\n");
        exit(1);
    }
    foreach ($xml->xpath('//testcase') as $caso) {
        $total++;
        if (isset($caso->failure) || isset($caso->error)) {
            $falhas[] = trim((string) $caso['class']).'::'.trim((string) $caso['name']);
        }
    }
    unset($xml);
}
$falhas = array_values(array_unique($falhas));
sort($falhas);

file_put_contents(dirname($junit).'/falhas-atuais.txt', implode("\n", $falhas)."\n");

$minimo = (int) (getenv('PEST_MINIMO_TESTES') ?: 1000);
if ($total < $minimo) {
    fwrite(STDERR, "::error::Só $total testes no JUnit (mínimo $minimo) — a suíte não carregou inteira.\n");
    exit(1);
}

$base = [];
if ($arquivoBase && is_file($arquivoBase)) {
    foreach (file($arquivoBase, FILE_IGNORE_NEW_LINES) as $linha) {
        $linha = trim($linha);
        if ($linha !== '' && ! str_starts_with($linha, '#')) {
            $base[$linha] = true;
        }
    }
}

$novas = array_values(array_filter($falhas, fn ($f) => ! isset($base[$f])));
$saram = array_values(array_diff(array_keys($base), $falhas));

$md = "### Pest\n\n| | |\n|---|---|\n";
$md .= "| Testes | $total |\n| Falhando agora | ".count($falhas)." |\n";
$md .= '| Na linha de base | '.count($base)." |\n| **Falhas novas** | **".count($novas)."** |\n";
$md .= '| Saíram da linha de base | '.count($saram)." |\n\n";
if (! $base) {
    $md .= '_Sem `tests/linha-de-base.txt`: toda falha conta como nova. Para criar a linha de base, '
        ."baixe o artefato `pest-relatorio` e copie `falhas-atuais.txt`._\n\n";
}
foreach ([['Falhas novas', $novas], ['Saíram da linha de base (enxugar o arquivo)', $saram]] as [$titulo, $lista]) {
    if ($lista) {
        $md .= "<details><summary>$titulo (".count($lista).")</summary>\n\n```\n"
            .implode("\n", array_slice($lista, 0, 300))."\n```\n</details>\n\n";
    }
}
file_put_contents($resumo, $md, FILE_APPEND);

foreach ($saram as $f) {
    echo "::notice::saiu da linha de base: $f\n";
}
if ($novas) {
    echo '::error::'.count($novas)." falha(s) nova(s) fora da linha de base.\n";
    exit(1);
}
echo "ok: nenhuma falha nova ($total testes, ".count($falhas)." conhecidas)\n";
