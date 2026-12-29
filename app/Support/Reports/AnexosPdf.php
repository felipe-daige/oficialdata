<?php

namespace App\Support\Reports;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Junta os documentos oficiais ORIGINAIS (certidões e comprovantes arquivados) ao fim de um PDF
 * gerado pelo dompdf. O dompdf não incorpora PDF, e rasterizar a certidão perderia o texto e a
 * camada de validação dela; por isso a junção é por `pdfunite` (poppler-utils) e as páginas de
 * contagem por `pdfinfo`.
 *
 * 🔴 Depende do `poppler-utils` da IMAGEM. O Dockerfile já o instala, mas a imagem em produção
 * em 2026-10-07 era de 2026-09-06, anterior a ele: `disponivel()` falso, e quem chama declara
 * os documentos no índice sem anexá-los, em vez de quebrar a geração.
 */
final class AnexosPdf
{
    /** Relatórios só apresentam documentos da origem, inclusive via integração própria. */
    public static function daOrigem(array $bloco): bool
    {
        return empty($bloco['comprovante_sintetico']) && empty($bloco['comprovante_excluido_em']);
    }

    public static function disponivel(): bool
    {
        $finder = new ExecutableFinder;

        return $finder->find('pdfunite') !== null && $finder->find('pdfinfo') !== null;
    }

    /**
     * Caminho absoluto de um comprovante do usuário, ou null se não for um arquivo dele.
     * Mesma trava do `ComprovantesPdf`: só `comprovantes/{user_id}/...`, sem `..`.
     */
    public static function caminho(?string $relativo, int $userId): ?string
    {
        $relativo = trim((string) $relativo);
        if ($relativo === '' || str_contains($relativo, '..') || ! str_starts_with($relativo, "comprovantes/{$userId}/")) {
            return null;
        }
        if (strtolower(pathinfo($relativo, PATHINFO_EXTENSION)) !== 'pdf' || ! Storage::disk('local')->exists($relativo)) {
            return null;
        }

        return Storage::disk('local')->path($relativo);
    }

    /**
     * Quantas páginas o arquivo ocupa DEPOIS de passar pelo `pdfunite` — é assim que ele entra.
     * Contar o original pelo `pdfinfo` errava em PDF com xref quebrada: o comprovante da ONU
     * declarava 1 página e o `pdfunite` o reconstruía com 2, desalinhando o "N / total".
     */
    public static function paginas(string $caminho): ?int
    {
        if (! self::disponivel()) {
            return null;
        }
        $tmp = sys_get_temp_dir().'/anexo-'.bin2hex(random_bytes(6)).'.pdf';
        try {
            $unir = new Process(['pdfunite', $caminho, $tmp]);
            $unir->setTimeout(60);
            $unir->run();
            $alvo = $unir->isSuccessful() && is_file($tmp) ? $tmp : $caminho;

            $info = new Process(['pdfinfo', $alvo]);
            $info->setTimeout(30);
            $info->run();

            return $info->isSuccessful() && preg_match('/^Pages:\s+(\d+)/m', $info->getOutput(), $m) ? (int) $m[1] : null;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Páginas de um PDF em memória. Com o poppler, pelo `pdfinfo` (o que o leitor vê); sem ele,
     * pela contagem de objetos `/Page`, que basta para o PDF do dompdf mas superconta PDF juntado
     * com objeto de página órfão.
     */
    public static function contar(string $pdf): int
    {
        if (self::disponivel()) {
            $tmp = sys_get_temp_dir().'/contar-'.bin2hex(random_bytes(6)).'.pdf';
            file_put_contents($tmp, $pdf);
            try {
                $info = new Process(['pdfinfo', $tmp]);
                $info->setTimeout(30);
                $info->run();
                if ($info->isSuccessful() && preg_match('/^Pages:\s+(\d+)/m', $info->getOutput(), $m)) {
                    return (int) $m[1];
                }
            } finally {
                @unlink($tmp);
            }
        }

        return (int) preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    /**
     * O arquivo como o `pdfunite` aceita: o que ele recusa (protegido contra cópia, por exemplo) é regravado
     * pelo poppler em `$dir`; `null` se nem assim ou se algum passo não terminar em `$espera` segundos. `$limite`
     * fica só com as primeiras páginas. Quem não tolera perder o anexo usa `juntar`, que lança no tempo esgotado.
     */
    public static function aceito(string $arquivo, string $dir, ?int $limite = null, int $espera = 120): ?string
    {
        try {
            return self::conferido($arquivo, $dir, $limite, $espera);
        } catch (ProcessTimedOutException $e) {
            report($e);

            return null;
        }
    }

    private static function conferido(string $arquivo, string $dir, ?int $limite, int $espera): ?string
    {
        $rodar = function (array $comando) use ($espera): bool {
            $p = new Process($comando);
            $p->setTimeout($espera);
            $p->run();

            return $p->isSuccessful();
        };
        $teste = $dir.'/teste-'.bin2hex(random_bytes(6)).'.pdf';
        if (! $rodar(['pdfunite', $arquivo, $teste])) {
            $novo = $dir.'/novo-'.bin2hex(random_bytes(6)).'.pdf';
            if (! $rodar(['pdftocairo', '-pdf', $arquivo, $novo]) || ! is_file($novo) || ! $rodar(['pdfunite', $novo, $teste])) {
                return null;
            }
            $arquivo = $novo;
        }
        if ($limite === null || (self::paginas($arquivo) ?? 0) <= $limite) {
            return $arquivo;
        }
        $corte = $dir.'/corte-'.bin2hex(random_bytes(6));
        $rodar(['pdfseparate', '-f', '1', '-l', (string) $limite, $arquivo, $corte.'-%d.pdf']);
        $paginas = array_map(fn (int $n) => "{$corte}-{$n}.pdf", range(1, $limite));

        return array_filter($paginas, 'is_file') === $paginas && $rodar(['pdfunite', ...$paginas, $corte.'.pdf']) ? $corte.'.pdf' : $arquivo;
    }

    /**
     * Devolve o PDF principal seguido dos anexos, na ordem dada.
     *
     * Cada anexo é um caminho absoluto já validado por `caminho()`, ou
     * `['caminho' => ..., 'paginas' => N]` para entrar só com as N primeiras páginas (lista
     * pública inteira cuja íntegra fica em Meus Arquivos; ver `relatorios.anexos.limite_paginas`).
     *
     * Programa que não termina em `$espera` segundos lança: o relatório é refeito, nunca entregue sem o anexo.
     *
     * @param  list<string|array{caminho: string, paginas: ?int}>  $anexos
     */
    public static function juntar(string $principal, array $anexos, int $espera = 120): string
    {
        if ($anexos === [] || ! self::disponivel()) {
            return $principal;
        }

        $dir = sys_get_temp_dir().'/anexos-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700, true);
        try {
            file_put_contents($dir.'/principal.pdf', $principal);
            $arquivos = [];
            foreach ($anexos as $i => $anexo) {
                $caminho = is_array($anexo) ? $anexo['caminho'] : $anexo;
                $limite = is_array($anexo) ? ($anexo['paginas'] ?? null) : null;
                if ($limite === null) {
                    $arquivos[] = $caminho;

                    continue;
                }
                // pdfseparate grava uma página por arquivo: sep-{i}-1.pdf, sep-{i}-2.pdf...
                $sep = new Process(['pdfseparate', '-f', '1', '-l', (string) $limite, $caminho, $dir."/sep-{$i}-%d.pdf"]);
                $sep->setTimeout(60);
                $sep->run();
                $partes = [];
                for ($n = 1; $n <= $limite; $n++) {
                    if (is_file($dir."/sep-{$i}-{$n}.pdf")) {
                        $partes[] = $dir."/sep-{$i}-{$n}.pdf";
                    }
                }
                array_push($arquivos, ...($partes !== [] ? $partes : [$caminho]));
            }
            $p = new Process(['pdfunite', $dir.'/principal.pdf', ...$arquivos, $dir.'/final.pdf']);
            $p->setTimeout($espera);
            $p->run();
            if (! $p->isSuccessful() || ! is_file($dir.'/final.pdf')) {
                report(new \RuntimeException('pdfunite falhou: '.trim($p->getErrorOutput())));
                // Um arquivo protegido ou quebrado derruba a junção inteira. Refaz só ele; sem conserto, só ele fica de fora.
                $arquivos = array_values(array_filter(array_map(fn (string $a) => self::conferido($a, $dir, null, $espera), $arquivos)));
                if ($arquivos === []) {
                    return $principal;
                }
                $p = new Process(['pdfunite', $dir.'/principal.pdf', ...$arquivos, $dir.'/final.pdf']);
                $p->setTimeout($espera);
                $p->run();
                if (! $p->isSuccessful() || ! is_file($dir.'/final.pdf')) {
                    return $principal;
                }
            }

            return (string) file_get_contents($dir.'/final.pdf');
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }
    }
}
