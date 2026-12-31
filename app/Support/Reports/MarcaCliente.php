<?php

namespace App\Support\Reports;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Marca da imobiliária no PDF da Ficha (plano pago): a logo dela no topo de cada página e o contato no fim.
 * A Ficha manda nome, contato e a logo em base64 no pedido; aqui a logo é refeita em PNG (o que não for
 * imagem de verdade para aqui) e guardada pelo próprio conteúdo, então a mesma logo em mil pedidos é um
 * arquivo só. O PDF lê o arquivo; se ele sumir, sai o nome no lugar.
 */
final class MarcaCliente
{
    /** @var array{nome: string, contato: ?string, logo: ?string, largura: int, altura: int}|null */
    public readonly ?array $cabecalho;

    /** @param  array{nome: string, contato?: ?string, logo?: ?string}  $dados  Marca já guardada por guardar(). */
    public function __construct(array $dados = [])
    {
        $this->cabecalho = self::paraPdf($dados);
    }

    /** O maior tamanho guardado, em pixels. A logo cabe nisto sem deformar. */
    public const LARGURA_MAX = 600;

    public const ALTURA_MAX = 200;

    /** O espaço do cabeçalho do PDF, em pixels: a logo é desenhada dentro dele, na proporção dela. */
    private const CAIXA = [170, 42];

    private const PASTA = 'relatorios/marcas';

    /** `marca_cliente` no pedido da API (relatório e consulta de pessoa). */
    public const REGRAS = [
        'marca_cliente' => ['sometimes', 'array'], 'marca_cliente.nome' => ['required_with:marca_cliente', 'string', 'max:80'],
        'marca_cliente.contato' => ['nullable', 'string', 'max:120'], 'marca_cliente.logo' => ['nullable', 'string', 'max:3000000'],
    ];

    /** O contato em HTML, com o celular abrindo o WhatsApp e o telefone fixo abrindo a ligação. O texto fica como o cliente escreveu. */
    public static function contatoHtml(string $contato): string
    {
        return (string) preg_replace_callback('/(?<![\d.\/-])(?:\+?55[\s-]?)?\(?([1-9]\d)\)?[\s.-]?(9\d{4}|[2-5]\d{3})[\s.-]?(\d{4})(?![\d.\/-]*\d)/', function (array $m) {
            $numero = '55'.$m[1].$m[2].$m[3];

            return '<a href="'.(strlen($m[2]) === 5 ? 'https://wa.me/'.$numero : 'tel:+'.$numero).'" style="color:#215386;">'.$m[0].'</a>';
        }, e($contato));
    }

    /**
     * @param  array{nome: string, contato?: ?string, logo?: ?string}  $dados  logo em base64
     * @return array{nome: string, contato: ?string, logo: ?string}
     *
     * @throws RuntimeException mensagem pronta para o cliente
     */
    public static function guardar(array $dados): array
    {
        $logo = null;
        if (filled($dados['logo'] ?? null)) {
            $bruto = base64_decode((string) $dados['logo'], true);
            $png = self::png($bruto === false ? '' : $bruto);
            $logo = self::PASTA.'/'.hash('sha256', $png).'.png';
            Storage::disk('local')->put($logo, $png);
        }

        return ['nome' => trim((string) $dados['nome']), 'contato' => trim((string) ($dados['contato'] ?? '')) ?: null, 'logo' => $logo];
    }

    /**
     * A imagem refeita em PNG, no tamanho máximo. Só PNG, JPG e WebP; qualquer outra coisa (SVG, PDF, texto) é recusada.
     *
     * @throws RuntimeException
     */
    public static function png(string $binario, int $larguraMax = self::LARGURA_MAX, int $alturaMax = self::ALTURA_MAX): string
    {
        $info = $binario === '' ? false : @getimagesizefromstring($binario);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $info[0] < 1 || $info[1] < 1) {
            throw new RuntimeException('A logo precisa ser uma imagem PNG, JPG ou WebP.');
        }
        if ($info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('A logo é grande demais. Envie uma imagem menor.');
        }
        $origem = @imagecreatefromstring($binario);
        if ($origem === false) {
            throw new RuntimeException('Não conseguimos ler a logo. Envie outra imagem.');
        }
        $escala = min(1, $larguraMax / $info[0], $alturaMax / $info[1]);
        [$l, $a] = [max(1, (int) round($info[0] * $escala)), max(1, (int) round($info[1] * $escala))];
        $destino = imagecreatetruecolor($l, $a);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 255, 255, 255, 127));
        imagecopyresampled($destino, $origem, 0, 0, 0, 0, $l, $a, $info[0], $info[1]);
        ob_start();
        imagepng($destino, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * A marca pronta para o PDF, ou null quando não houver nome. A logo vira data URI no tamanho da caixa do cabeçalho.
     *
     * @return array{nome: string, contato: ?string, logo: ?string, largura: int, altura: int}|null
     */
    public static function paraPdf(mixed $marca): ?array
    {
        if (! is_array($marca) || trim((string) ($marca['nome'] ?? '')) === '') {
            return null;
        }
        $logo = null;
        [$l, $a] = [0, 0];
        $caminho = (string) ($marca['logo'] ?? '');
        if ($caminho !== '' && str_starts_with($caminho, self::PASTA.'/') && Storage::disk('local')->exists($caminho)) {
            $png = (string) Storage::disk('local')->get($caminho);
            $info = @getimagesizefromstring($png);
            if ($info !== false) {
                $escala = min(self::CAIXA[0] / $info[0], self::CAIXA[1] / $info[1]);
                [$l, $a] = [max(1, (int) round($info[0] * $escala)), max(1, (int) round($info[1] * $escala))];
                $logo = 'data:image/png;base64,'.base64_encode($png);
            }
        }

        return ['nome' => trim((string) $marca['nome']), 'contato' => trim((string) ($marca['contato'] ?? '')) ?: null, 'logo' => $logo, 'largura' => $l, 'altura' => $a];
    }
}
