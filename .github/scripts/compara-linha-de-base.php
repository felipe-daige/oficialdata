<?php

/**
 * Compara o resultado do Pest (JUnit) com a linha de base de falhas conhecidas.
 *
 * Uso: php compara-linha-de-base.php <junit.xml> <linha-de-base.txt>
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
[$script, $junit, $arquivoBase] = $argv + [null, null, null];
$resumo = getenv('GITHUB_STEP_SUMMARY') ?: 'php://stdout';

if (! $junit || ! is_file($junit)) {
    fwrite(STDERR, "::error::JUnit não encontrado ($junit) — a suíte não rodou.\n");
    exit(1);
}

// O JUnit do Pest sai com UTF-8 inválido (o nome do teste é cortado no meio de um acento:
// "certid\xC3") e com mensagens de falha de vários MB (HTML de tela inteira). Sem `mb_scrub` e
// LIBXML_PARSEHUGE o arquivo inteiro é recusado — medido no ensaio de 13/10/2026.
$xml = simplexml_load_string(mb_scrub((string) file_get_contents($junit), 'UTF-8'), 'SimpleXMLElement', LIBXML_PARSEHUGE);
if ($xml === false) {
    fwrite(STDERR, "::error::JUnit ilegível ($junit).\n");
    exit(1);
}

$total = 0;
$falhas = [];
foreach ($xml->xpath('//testcase') as $caso) {
    $total++;
    if (isset($caso->failure) || isset($caso->error)) {
        $falhas[] = trim((string) $caso['class']).'::'.trim((string) $caso['name']);
    }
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
