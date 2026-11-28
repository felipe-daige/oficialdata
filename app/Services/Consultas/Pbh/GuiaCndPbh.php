<?php

namespace App\Services\Consultas\Pbh;

/**
 * Leitura da guia que o CNDOnline da PBH abre depois da pesquisa (`/CNDOnline/guiaCND.xhtml`):
 * "DOCUMENTO AUXILIAR DA CERTIDÃO DE QUITAÇÃO DE IPTU/TAXAS IMOBILIARIAS".
 *
 * Medida em 27/11/2026 (nº 40.206.248). A própria guia diz ser a representação gráfica da
 * certidão, obtida no Portal da PBH pela autenticação dos registros de acesso (código de controle).
 * Os rótulos vêm sem acento em parte ("Codigo de Controle", "Indice cadastral"): as expressões
 * aceitam as duas grafias.
 */
final class GuiaCndPbh
{
    private function __construct(private string $texto) {}

    public static function deHtml(string $html): self
    {
        $semCodigo = preg_replace('/<(script|style)\b[\s\S]*?<\/\1>/i', ' ', $html) ?? $html;
        // Tag vira espaço: `strip_tags` colaria células vizinhas ("IDJEGININJDocumento").
        $texto = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $semCodigo) ?? $semCodigo, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return new self(trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto));
    }

    public function texto(): string
    {
        return $this->texto;
    }

    public function ehGuia(): bool
    {
        return preg_match('/DOCUMENTO AUXILIAR DA CERTID[ÃA]O/iu', $this->texto) === 1;
    }

    /**
     * A certidão de fato: a página da opção "Autenticação" (`guiaCND2.xhtml`), medida em
     * 28/11/2026, "CONFIRMAÇÃO DE AUTENTICIDADE" seguida de "CERTIDÃO DE QUITAÇÃO" (imóvel regular)
     * ou "CERTIDÃO POSITIVA DE DEBITOS" (com débito), sem o aviso de documento auxiliar.
     */
    public function autenticada(): bool
    {
        return preg_match('/CONFIRMA[ÇC][ÃA]O DE AUTENTICIDADE/iu', $this->texto) === 1
            && preg_match('/CERTID[ÃA]O (DE QUITA[ÇC][ÃA]O|POSITIVA)/iu', $this->texto) === 1;
    }

    /**
     * Débito do imóvel (medido em 28/11/2026, índice de edital do TJMG): "CERTIDÃO POSITIVA DE
     * DEBITOS" e "CERTIFICAMOS QUE CONSTA(M) ... DEBITOS", com a tabela de pendências.
     */
    public function positiva(): bool
    {
        return preg_match('/CERTID[ÃA]O POSITIVA/iu', $this->texto) === 1
            && preg_match('/CONSTA\(?M?\)?\s+PARA O CONTRIBUINTE[^.]*D[ÉE]BITOS/iu', $this->texto) === 1;
    }

    /** Não medido: só vale se a própria PBH escrever "efeito(s) de negativa". */
    public function positivaComEfeitoDeNegativa(): bool
    {
        return $this->positiva() && preg_match('/EFEITOS? DE NEGATIVA/iu', $this->texto) === 1;
    }

    /** Status no vocabulário da fonte; o que o texto não afirma fica `null` (INDETERMINADO). */
    public function status(): ?string
    {
        return match (true) {
            $this->regular() => 'Negativa',
            $this->positivaComEfeitoDeNegativa() => 'Positiva com efeito de negativa',
            $this->positiva() => 'Positiva',
            default => null,
        };
    }

    public function exercicio(): ?string
    {
        return $this->capturar('/Exerc[íi]cio:\s*(\d{4})/iu');
    }

    public function numero(): ?string
    {
        return $this->capturar('/Certid[ãa]o\s+n[ºo°]\s*([0-9][0-9.]*)/iu');
    }

    public function codigoControle(): ?string
    {
        return $this->capturar('/C[óo]digo de Controle:\s*([A-Z0-9]+)/iu');
    }

    public function emissao(): ?string
    {
        return $this->capturar('/Emiss[ãa]o em:\s*(\d{2}\/\d{2}\/\d{4})/iu');
    }

    public function validade(): ?string
    {
        return $this->capturar('/Validade:\s*(\d{2}\/\d{2}\/\d{4})/iu');
    }

    /** Como impresso: `122085 005 0018`. */
    public function indice(): ?string
    {
        return $this->capturar('/[ÍI]ndice cadastral do IPTU:\s*([0-9A-Z][0-9A-Z ]*?[0-9])(?=\s+[A-Za-zÀ-ú])/iu');
    }

    /** Só a frase que certifica a quitação vale como regular; o resto não é suposto. */
    public function regular(): bool
    {
        return preg_match('/encontra-se regular\b/iu', $this->texto) === 1;
    }

    private function capturar(string $regex): ?string
    {
        return preg_match($regex, $this->texto, $m) === 1 ? trim($m[1]) : null;
    }
}
