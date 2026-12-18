<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * As páginas do PDF do pedido como imagem, para o visor da tela do resultado (Felipe, 16/12/2026: "o modo de visão de PDF
 * deve ser melhorado pra desktop e mobile"). O visor do navegador é grande, muda de um aparelho para outro e, em muitos
 * celulares, nem mostra PDF dentro da página; a imagem mostra igual em todos.
 *
 * Cada página é do relatório da Ficha (tem o rodapé de autenticidade) ou do documento original do órgão, que vem atrás.
 * As imagens ficam guardadas ao lado do PDF e somem com ele (`PedidoFichaService` no vencimento).
 */
final class PaginasPdf
{
    /** Largura da imagem: nítida numa tela de 2x com a folha a 700 px. */
    private const LARGURA = 1400;

    /** @return list<array{n: int, tipo: string, registros?: array}> `tipo` é `ficha` ou `original` */
    public static function de(FichaPedido $p): array
    {
        $pdf = (string) $p->pdf();
        $disco = Storage::disk('local');
        if ($pdf === '' || ! $disco->exists($pdf)) {
            return [];
        }
        $sancoes = $p->produto === 'documento-sancoes';
        $meta = self::pasta($p, $pdf).($sancoes ? '/paginas-v2.json' : '/paginas.json');
        if ($disco->exists($meta) && is_array($lista = json_decode((string) $disco->get($meta), true))) {
            return $lista;
        }
        $texto = Process::timeout(30)->run(['pdftotext', ...($sancoes ? ['-layout'] : []), '-enc', 'UTF-8', $disco->path($pdf), '-']);
        if (! $texto->successful()) {
            return [];
        }
        // O pdftotext fecha cada página com uma quebra de página.
        $paginas = explode("\f", $texto->output());
        array_pop($paginas);
        // O relatório vem inteiro na frente e acaba na página do validador; o que vem depois é o que os órgãos emitiram. Página
        // a página não dá: a primeira folha de um laudo longo não tem marca nenhuma no texto (16/12/2026, pedido 8).
        $paginas = array_values($paginas);
        $fim = null;
        foreach ($paginas as $i => $conteudo) {
            if (preg_match('#(?:oficialdata|fichadoimovel)\.com\.br/v/#', $conteudo) === 1) {
                $fim = $i;
            }
        }
        $lista = [];
        foreach ($paginas as $i => $conteudo) {
            $nossa = $fim !== null ? $i <= $fim : preg_match('#Ficha do Im[oó]vel|Conferido pela#u', $conteudo) === 1;
            $lista[] = ['n' => $i + 1, 'tipo' => $nossa ? 'ficha' : 'original'];
        }
        if ($sancoes && $fim !== null) {
            foreach (array_slice($paginas, 0, $fim + 1) as $i => $pagina) {
                if (str_contains($pagina, 'Comprovantes de consulta')) {
                    $lista[$i]['registros'] = self::registros($pagina);
                }
            }
        }
        if ($lista !== []) {
            $disco->put($meta, (string) json_encode($lista));
        }

        return $lista;
    }

    /** Só usa horários identificados no quadro da Ficha. Não atribui a hora de emissão às consultas antigas. */
    private static function registros(string $pagina): array
    {
        $chaves = ['CEIS' => 'ceis', 'CNEP' => 'cnep', 'CNJ' => 'improbidade', 'MTE' => 'sit_trabalho_escravo',
            'OFAC' => 'ofac_sancoes', 'ONU' => 'onu_sancoes'];
        $quadro = explode('Comprovantes de consulta', $pagina, 2)[1];
        $linhas = preg_split('/(?=^\h*(?:CEIS|CNEP|CNJ|MTE|OFAC|ONU)\b)/m', $quadro);
        $registros = [];
        foreach ($linhas as $linha) {
            if (preg_match('/^\h*(\w+)\b/', $linha, $nome) && isset($chaves[$nome[1]])) {
                preg_match('~\b\d{2}/\d{2}/\d{4}\h+\d{2}:\d{2}:\d{2}\b(?!:)~', $linha, $hora);
                $registros[$chaves[$nome[1]]] = ['hora' => str_contains($linha, 'Sem horário registrado') ? null : ($hora[0] ?? null), 'anexo' => str_contains($linha, 'Documento em anexo')];
            }
        }

        return $registros;
    }

    /** O caminho da imagem da página `n`, feita na primeira vez que alguém pede; null se a página não existe. */
    public static function imagem(FichaPedido $p, int $n): ?string
    {
        $pdf = (string) $p->pdf();
        $disco = Storage::disk('local');
        if ($n < 1 || $n > count(self::de($p))) {
            return null;
        }
        $png = self::pasta($p, $pdf).'/p-'.$n.'.png';
        if (! $disco->exists($png)) {
            $disco->makeDirectory(dirname($png));
            $feito = Process::timeout(60)->run(['pdftoppm', '-f', (string) $n, '-l', (string) $n, '-png', '-scale-to-x', (string) self::LARGURA,
                '-scale-to-y', '-1', '-singlefile', $disco->path($pdf), $disco->path(substr($png, 0, -4))]);
            if (! $feito->successful() || ! $disco->exists($png)) {
                return null;
            }
        }

        return $png;
    }

    /** Apaga as imagens do pedido (o PDF venceu). */
    public static function apagar(FichaPedido $p): void
    {
        foreach (Storage::disk('local')->directories('ficha/paginas') as $pasta) {
            if (str_starts_with(basename($pasta), $p->id.'-')) {
                Storage::disk('local')->deleteDirectory($pasta);
            }
        }
    }

    /** Uma pasta por PDF: um PDF novo do mesmo pedido não reaproveita imagem velha. */
    private static function pasta(FichaPedido $p, string $pdf): string
    {
        return 'ficha/paginas/'.$p->id.'-'.substr(sha1($pdf), 0, 12);
    }
}
