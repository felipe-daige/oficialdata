<?php

namespace App\Services\Consultas\SajCertidoes;

use App\Services\Consultas\Inbox\CertidaoPdf;
use App\Support\Documento;

/**
 * Leitura da certidão de distribuição que o SAJ entrega em `sco/realizarDownload.do`.
 *
 * 🔴 **É a única conferência de NATUREZA que existe nesta família.** A revenda devolvia só
 * `certidao_codigo` e `conseguiu_emitir_certidao_negativa`, sem dizer QUAL certidão voltou — o
 * buraco que fez o TJMG entregar cível por criminal em 2026-08-28. O PDF diz, por extenso, que
 * registros pesquisou ("PEDIDOS DE FALÊNCIA…", "AÇÕES CRIMINAIS"…), e é daqui que a fonte confere.
 *
 * Medido nos PDFs reais de 2026-09-11 (pedidos 100278979, 99947788, 100242980, 100243044): o
 * gerador escreve WinAnsi em streams `FlateDecode`, sem ToUnicode, e quebra o texto em operadores
 * com espaço entre eles — por isso "EXTRAJUDICIAIS ," com espaço antes da vírgula. A extração
 * reusa `Inbox\CertidaoPdf`, que lê literal por literal sem dependência nova.
 *
 * ⚠️ **Nenhuma certidão POSITIVA foi vista.** "NADA CONSTAR" vira `true`; a ausência da frase NÃO
 * vira `false` — acusaria o alvo com base num layout que ninguém conferiu (o erro do
 * `certidao_tcu` em 2026-07-29). Sem a frase, `nadaConsta()` é `null`.
 */
final class CertidaoSajPdf
{
    private const MESES = [
        'janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5,
        'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10,
        'novembro' => 11, 'dezembro' => 12,
    ];

    private string $texto;

    public function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public static function de(string $pdf): self
    {
        $bruto = CertidaoPdf::de($pdf)->texto();

        // O gerador escreve byte único (WinAnsi). Reconverter o que já é UTF-8 viraria mojibake.
        return new self(mb_check_encoding($bruto, 'UTF-8')
            ? $bruto
            : (string) mb_convert_encoding($bruto, 'UTF-8', 'Windows-1252'));
    }

    public function numeroCertidao(): ?string
    {
        return $this->capturar('/CERTID\S*O\s+N\S*\s*:\s*(\d+)/u');
    }

    /** Número do pedido sem os zeros à esquerda que o cabeçalho imprime (`0100278979`). */
    public function numeroPedido(): ?string
    {
        $numero = $this->capturar('/\b\d{2}\/\d{2}\/\d{4}\s+(\d{8,12})\b/u')
            ?? $this->capturar('/\b(\d{8,12})\s+PEDIDO\s+N/u');

        return $numero === null ? null : (ltrim($numero, '0') ?: null);
    }

    /**
     * O que a certidão pesquisou, na grafia do documento — é a natureza dela.
     *
     * A frase termina de um jeito em cada tribunal: o TJSP emenda *", anteriores a DD/MM/AAAA"* e o
     * TJMS *", na base de dados do sistema… até a data de DD/MM/AAAA"* (certidão 596652).
     */
    public function registros(): ?string
    {
        // O TJAL fecha a frase em *"…do Estado de Alagoas, anteriores, verifiquei"* — sem data
        // depois de "anteriores" (certidão 4944163). Sem esta alternativa o campo vinha nulo.
        return $this->capturar('/registros\s+de\s+distribui\S+\s+de\s+(.+?)\s*,\s*(?:anteriores\s+a\b|anteriores\s*,|na\s+base\s+de\s+dados\b)/u');
    }

    /** Até quando o acervo do tribunal foi pesquisado, nas duas grafias medidas. */
    public function dataBase(): ?string
    {
        return $this->capturar('/anteriores\s+a\s+(\d{2}\/\d{2}\/\d{4})/u')
            ?? $this->capturar('/at[ée]\s+a\s+data\s+de\s+(\d{2}\/\d{2}\/\d{4})/u');
    }

    /**
     * Validade que o PRÓPRIO documento declara, em dias, ou `null` quando ele não declara.
     *
     * O TJMS imprime *"com validade de 30 dias"*; o TJSP não declara validade nenhuma. Prazo chutado
     * vira alerta de vencimento falso, então só o que está escrito conta.
     */
    public function validadeDias(): ?int
    {
        // TJMS: "com validade de 30 dias". TJAL: "sua validade é de 30 dias" — o "é" fazia o
        // padrão falhar, e a certidão de 30 dias entrava no acervo SEM vencimento.
        $dias = $this->capturar('/validade\s+(?:é\s+)?de\s+(\d{1,3})\s+dias/iu');

        return $dias === null ? null : (int) $dias;
    }

    /** Data do fecho ("São Paulo, 10 de setembro de 2026."), em `d/m/Y`. */
    public function emissao(): ?string
    {
        // O TJAL emenda a hora ao fecho: "Maceió, sábado, 12 de setembro de 2026 às 09h56min."
        if (! preg_match('/,\s*(\d{1,2})\s+de\s+(\p{L}+)\s+de\s+(\d{4})(?:\s+às\s+\d{1,2}h\d{1,2}min)?\s*\./u', $this->texto, $m)) {
            return null;
        }

        $mes = self::MESES[mb_strtolower($m[2])] ?? null;

        return $mes === null ? null : sprintf('%02d/%02d/%04d', (int) $m[1], $mes, (int) $m[3]);
    }

    /** Documento do pesquisado, lido depois do veredito — o RG que vem antes do CPF não conta. */
    public function documento(): ?string
    {
        // O verbo muda de tribunal, e o RADICAL junto: o TJSP certifica em 3ª pessoa ("verificou") e o
        // TJMS em 1ª ("veri-fi-quei"). O que importa é ler DEPOIS do veredito, onde está o pesquisado.
        $corpo = preg_match('/verifi(?:cou|quei)/u', $this->texto, $v, PREG_OFFSET_CAPTURE) === 1
            ? mb_strcut($this->texto, $v[0][1])
            : '';

        if (! preg_match('/\b(?:CNPJ|CPF)\s*:\s*([0-9A-Z][0-9A-Z.\/-]{10,19})/u', $corpo, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]) ?: null;
    }

    public function nadaConsta(): ?bool
    {
        // 🔴 Três grafias medidas para a MESMA coisa: o TJSP "verificou NADA CONSTAR", o TJMS
        // "verifiquei NADA CONSTAR" e o TJAL "verifiquei NÃO CONSTAR" (certidão 4944163). Sem a
        // terceira, uma certidão NEGATIVA do TJAL voltava sem veredito.
        return preg_match('/verifi(?:cou|quei)\s+N(?:ADA|ÃO)\s+CONSTAR/u', $this->texto) === 1 ? true : null;
    }

    /**
     * A natureza que o PRÓPRIO corpo da certidão declara — *"a pesquisa acima refere-se a AÇÕES
     * CÍVEIS…"*.
     *
     * 🔴 Existe porque no TJAL o `registros()` é IGUAL nos três modelos ("feitos do Estado de
     * Alagoas"): só esta frase separa a cível da criminal e da falência. Sem ela, pedir uma e
     * receber outra passaria despercebido — que é exatamente o que a conferência de natureza
     * existe para impedir.
     */
    public function refereSe(): ?string
    {
        return $this->capturar('/refere-se\s+a\s+(.+?)\s*(?:em\s+andamento|nas\s+unidades|,\s*com\s+as|\.)/u');
    }

    private function capturar(string $padrao): ?string
    {
        return preg_match($padrao, $this->texto, $m) ? trim($m[1]) : null;
    }
}
