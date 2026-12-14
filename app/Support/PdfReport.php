<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPDF;
use Illuminate\Support\Facades\File;

final class PdfReport
{
    /**
     * O parametro $orientacao fica por compatibilidade; a regra atual e todo PDF em A4 retrato.
     */
    public static function render(string $view, array $dados = [], string $orientacao = 'portrait'): DomPDF
    {
        return self::comFontes(Pdf::loadView($view, $dados)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isPhpEnabled' => true,          // habilita o script de numeração de página
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,      // logo é base64, sem remoto
                'defaultFont' => 'DejaVu Sans',
            ]));
    }

    /**
     * A exceção da regra acima: A4 DEITADO.
     *
     * Existe para a apresentação do dossiê, que é a única peça do sistema feita para ser projetada
     * e não lida na mão — slide em retrato desperdiça metade da tela e obriga a diminuir o corpo
     * exatamente onde ele precisa ser grande. Relatório continua retrato; quem quiser deitar um
     * relatório está resolvendo o problema errado.
     */
    public static function renderPaisagem(string $view, array $dados = []): DomPDF
    {
        return self::comFontes(Pdf::loadView($view, $dados)
            ->setPaper('a4', 'landscape')
            ->setOptions([
                'isPhpEnabled' => true,
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
            ]));
    }

    /**
     * Libera a Inter (`public/binary_files/fonts/`, declarada por `ParecerPdf::fontesCss()`).
     *
     * 🔴 O `setOptions` acima SUBSTITUI as opções do config, não mescla: o chroot vira
     * `vendor/dompdf/dompdf` e o diretório de fontes vira `vendor/.../lib/fonts`, que o www-data
     * não grava. Sem estes três ajustes a @font-face é recusada em silêncio e o PDF sai em
     * DejaVu/Helvetica. O cache das fontes registradas fica em `storage/fonts`, volume
     * compartilhado por app, worker e scheduler. As DejaVu continuam resolvendo.
     */
    private static function comFontes(DomPDF $pdf): DomPDF
    {
        $cache = storage_path('fonts');
        File::ensureDirectoryExists($cache);

        $opcoes = $pdf->getDomPDF()->getOptions();
        $opcoes->setChroot([...(array) $opcoes->getChroot(), public_path('binary_files/fonts')]);
        $opcoes->setFontDir($cache);
        $opcoes->setFontCache($cache);

        // O FontMetrics nasce no construtor do Dompdf, com as opções ANTIGAS. Sem recriá-lo, o
        // PRIMEIRO PDF de cada processo perdia a terceira família registrada (InterXB caía para
        // Inter-Regular) e só os seguintes saíam certos — medido em 2026-10-07.
        $dom = $pdf->getDomPDF();
        $dom->setFontMetrics(new \Dompdf\FontMetrics($dom->getCanvas(), $opcoes));

        return $pdf;
    }

    /**
     * Protege o PDF com senha de abertura (padrão do dompdf: RC4 do PDF 1.4).
     *
     * ⚠️ **Ordem importa.** O `setEncryption` do CPDF só afeta objetos escritos DEPOIS dele, então
     * é preciso `render()` antes e `output()` depois — nesta ordem. Chamar antes do render devolve
     * um PDF que abre sem senha nenhuma, silenciosamente.
     *
     * A senha de DONO é aleatória e descartada: quem recebe consegue abrir e imprimir com a senha
     * de usuário, mas não remover a proteção nem alterar permissões. Guardar uma senha de dono fixa
     * só criaria um segredo a mais para vazar, sem ganho — a proteção que importa é a de abertura.
     *
     * Não é sigilo forte (o RC4 do PDF 1.4 é quebrável com força bruta offline): serve para o
     * relatório não abrir sozinho num e-mail encaminhado por engano, não para resistir a ataque.
     */
    public static function protegerComSenha(DomPDF $pdf, string $senha): DomPDF
    {
        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->get_cpdf()->setEncryption(
            $senha,
            'dono-'.bin2hex(random_bytes(16)),
            ['print'],
        );

        return $pdf;
    }

    /**
     * Hash curto de integridade sobre os identificadores do documento (não os bytes do PDF
     * nem o timestamp de emissão) → mesmo documento ⇒ mesmo hash. Prova anti-adulteração no rodapé.
     */
    public static function hashDocumento(int|string|null ...$partes): string
    {
        $base = implode('|', array_map(static fn ($p) => (string) $p, $partes));

        return strtoupper(substr(hash('sha256', $base), 0, 12));
    }

    /**
     * Identificador de origem do relatório no rodapé: o domínio da marca (não a razão social
     * do escritório). Views podem sobrescrever via @yield('rodape_emissor').
     */
    public static function emissor(): string
    {
        return Marca::dominio();
    }

    /**
     * Tile navy fechado (símbolo já sobre o fundo). Continua exposto porque é o fallback de
     * qualquer superfície que não consiga desenhar a caixa da marca por conta própria.
     */
    public static function logoDataUri(): string
    {
        return self::arquivoLogoDataUri('oficialdata-icon-512.png');
    }

    /**
     * Símbolo branco com fundo transparente — a peça que o lockup da web (`x-brand-lockup`)
     * põe DENTRO da caixa navy. O PDF desenha a mesma caixa em CSS, então precisa do símbolo
     * solto; usar o tile fechado aqui empilharia dois fundos e devolveria um quadrado dentro
     * de um quadrado arredondado.
     */
    public static function simboloDataUri(): string
    {
        return self::arquivoLogoDataUri('oficialdata-symbol-white.png');
    }

    /**
     * Logo inteiro da Ficha do Imóvel (marca-texto limão + "do imóvel" em verde), fundo transparente,
     * 465 x 112 para sair nítido a 116 x 28 no cabeçalho (`MarcaPdf`). Diferente da OficialData, a Ficha não
     * usa a caixa com símbolo: o logo dela já é o nome.
     */
    public static function logoFichaDataUri(): string
    {
        return self::arquivoLogoDataUri('ficha-logo.png');
    }

    /**
     * `public/binary_files/` É bind-mount desde 2026-08-20 (app, worker e scheduler, `:ro`) —
     * antes vinha só da imagem, e os PNGs da OficialData, que existiam apenas no host, davam 404
     * no favicon/sidebar/OG e entravam no PDF como data URI VAZIO. Trocar a marca hoje é trocar o
     * arquivo no host; num processo longo (`queue:work`) ainda exige `queue:restart`, porque o
     * `$cache` estático abaixo é por processo.
     */
    private static function arquivoLogoDataUri(string $arquivo): string
    {
        static $cache = [];
        if (isset($cache[$arquivo])) {
            return $cache[$arquivo];
        }
        $path = public_path('binary_files/logo/'.$arquivo);
        $bin = is_file($path) ? (string) file_get_contents($path) : '';

        return $cache[$arquivo] = 'data:image/png;base64,'.base64_encode($bin);
    }
}
