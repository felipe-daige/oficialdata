<?php

namespace App\Services\Consultas\PrefeituraSp;

/**
 * Leitura da "Certidão Conjunta de Débitos de Tributos Imobiliários" da Prefeitura de São Paulo, a
 * partir do `pdftotext -layout` feito no nó de RPA (o parser PHP da casa não lê esse PDF do
 * ReportViewer). Medida em 27/11/2026: nº 0002665489-2026, SQL 001.071.0393-1, situação REGULAR.
 *
 * O nome do contribuinte vem "INFORMAÇÃO PROTEGIDA POR SIGILO FISCAL" e não é lido.
 */
final class CertidaoImovelSpDocumento
{
    private function __construct(private string $texto) {}

    public static function deTexto(string $texto): self
    {
        return new self($texto);
    }

    public function texto(): string
    {
        return $this->texto;
    }

    public function numero(): ?string
    {
        return $this->capturar('/Certid[ãa]o N[úu]mero:\s*([0-9][0-9-]*)/iu');
    }

    /** SQL impresso, só dígitos (`00107103931`). É ele que prova que o documento é do imóvel pedido. */
    public function sql(): ?string
    {
        $sql = $this->capturar('/N[úu]mero do Contribuinte:\s*([0-9][0-9.\s-]*[0-9])/iu');

        return $sql === null ? null : preg_replace('/\D/', '', $sql);
    }

    /** A data de "Liberação" é a da emissão. */
    public function emissao(): ?string
    {
        return $this->capturar('/Libera[çc][ãa]o:\s*(\d{2}\/\d{2}\/\d{4})/iu');
    }

    public function validade(): ?string
    {
        return $this->capturar('/Validade:\s*(\d{2}\/\d{2}\/\d{4})/iu');
    }

    public function codigoAutenticidade(): ?string
    {
        return $this->capturar('/C[óo]digo de autenticidade:\s*([A-Z0-9]+)/u');
    }

    /** A palavra depois de "até a presente data é:" (`REGULAR`), em maiúsculas. */
    public function situacao(): ?string
    {
        $situacao = $this->capturar('/presente data [ée]:\s*([A-ZÀ-Ú][A-ZÀ-Ú ,]*?)\s*\./u');

        return $situacao === null ? null : mb_strtoupper(trim($situacao));
    }

    private function capturar(string $regex): ?string
    {
        return preg_match($regex, $this->texto, $m) === 1 ? trim($m[1]) : null;
    }
}
