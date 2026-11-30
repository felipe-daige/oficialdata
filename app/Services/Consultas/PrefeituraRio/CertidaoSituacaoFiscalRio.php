<?php

namespace App\Services\Consultas\PrefeituraRio;

use Illuminate\Support\Carbon;

/**
 * Leitura da página que o portal do IPTU do Rio devolve depois do envio do formulário
 * (`/smf/iptucertfiscal/default.asp`): a "CERTIDÃO DE SITUAÇÃO FISCAL E ENFITÊUTICA DO IMÓVEL", ou
 * a tela de recusa com a frase em vermelho.
 *
 * Medida em 30/11/2026 com três emissões reais (inscrições de editais da JFRJ). A certidão SEMPRE
 * sai, com ou sem débito; o veredito vem dos quadros:
 *  - Quadro I: "NÃO HÁ DÉBITOS INSCRITOS EM DÍVIDA ATIVA" ou "DÉBITOS INSCRITOS EM DÍVIDA ATIVA",
 *    com a tabela e o "Total a pagar";
 *  - Quadro II: cotas do carnê ainda não inscritas, vencidas ou a vencer (cota, vencimento, valor
 *    histórico, valor a pagar); a cota quitada não é impressa;
 *  - Quadro III: informações complementares (guia inibida, débito da maior porção "MP=M/V");
 *  - Quadro IV: situação enfitêutica (foreiro ou não).
 * O portal serve ISO-8859-1; o texto aqui é sempre UTF-8.
 */
final class CertidaoSituacaoFiscalRio
{
    private function __construct(private string $html, private string $texto) {}

    public static function deHtml(string $html): self
    {
        $utf8 = mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
        $semCodigo = preg_replace('/<(script|style)\b[\s\S]*?<\/\1>/i', ' ', $utf8) ?? $utf8;
        // Tag vira espaço: `strip_tags` colaria células vizinhas.
        $texto = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $semCodigo) ?? $semCodigo, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return new self($utf8, trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $texto) ?? $texto));
    }

    /** O HTML em UTF-8, para virar PDF. */
    public function html(): string
    {
        return $this->html;
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /**
     * Imagens que a certidão carrega de `imagens/` (brasões e a CHANCELA `assinatura.png`, sem a
     * qual a própria certidão diz não valer), na ordem em que aparecem.
     *
     * @return list<string>
     */
    public function imagens(): array
    {
        preg_match_all('/<img\b[^>]*\bsrc="imagens\/([A-Za-z0-9_\-]+\.(?:png|jpe?g|gif))"/i', $this->html, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * O HTML pronto para virar PDF sem buscar nada de fora: o CSS do portal (`css/certidao.css`)
     * vai inline, as imagens viram `data:` (a que não veio sai da página), os botões da tela
     * ("Aguarde...", "Carregando...") e os scripts saem, e a margem é a que o portal recomenda
     * para imprimir (10 mm dos lados, 20 mm em cima e embaixo).
     *
     * @param  array<string, string>  $imagens  nome do arquivo em `imagens/` => bytes
     */
    public function htmlParaImpressao(?string $css, array $imagens): string
    {
        $html = preg_replace('/<script\b[\s\S]*?<\/script>/i', '', $this->html) ?? $this->html;
        $html = preg_replace('/<span class="nova"[\s\S]*?<\/span>/i', '', $html) ?? $html;
        $html = preg_replace('/charset=iso-8859-1/i', 'charset=utf-8', $html) ?? $html;

        $estilo = '@page { margin: 20mm 10mm; } '.trim(preg_replace('/<\/?style>/i', '', (string) $css) ?? '');
        $html = preg_replace_callback('/<link\b[^>]*certidao\.css[^>]*>/i', fn () => '<style>'.$estilo.'</style>', $html) ?? $html;

        return preg_replace_callback('/<img\b[^>]*\bsrc="imagens\/([^"]+)"[^>]*>/i', function (array $m) use ($imagens) {
            $bytes = $imagens[$m[1]] ?? null;

            if ($bytes === null || $bytes === '') {
                return '';
            }

            $tipo = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/png';

            return str_replace('src="imagens/'.$m[1].'"', 'src="data:'.$tipo.';base64,'.base64_encode($bytes).'"', $m[0]);
        }, $html) ?? $html;
    }

    public function ehCertidao(): bool
    {
        return preg_match('/CERTID[ÃA]O DE SITUA[ÇC][ÃA]O FISCAL E ENFIT[ÊE]UTICA DO IM[ÓO]VEL/u', $this->texto) === 1
            && preg_match('/N[ÚU]MERO DA CERTID[ÃA]O/u', $this->texto) === 1;
    }

    /** A frase em vermelho da tela de recusa ("Código digitado não confere!", "Sessão expirada!"). */
    public function mensagem(): ?string
    {
        if (preg_match('/<font[^>]*color="?red"?[^>]*>\s*<b>([\s\S]*?)<\/b>/i', $this->html, $m) !== 1) {
            return null;
        }

        $frase = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return $frase === '' ? null : $frase;
    }

    /** Como impresso: `00-9.237.754/2026-3`. É ele que o "Verificar Autenticidade" do portal pede. */
    public function numero(): ?string
    {
        return $this->capturar('/N[ÚU]MERO DA CERTID[ÃA]O\s+(\d[\d.\-\/]*\d)/u');
    }

    /** Cadastro Imobiliário Brasileiro, impresso como `CIB: VQ9GCFQ-1`. */
    public function cib(): ?string
    {
        return $this->capturar('/CIB:\s*([A-Z0-9]+-[A-Z0-9])/u');
    }

    /** Inscrição como impressa (`1721285-3`), seguida do código do logradouro (`06862-7`). */
    public function inscricao(): ?string
    {
        return $this->capturar('/\b(\d{7}-\d)\s+\d{5}-\d\b/u');
    }

    /** Data da certidão, entre o contribuinte e a folha (`30/11/2026 01/01`). */
    public function emissao(): ?string
    {
        return $this->capturar('/Folha\s.*?(\d{2}\/\d{2}\/\d{4})\s+\d{2}\/\d{2}\b/u');
    }

    /** Emissão + o prazo impresso nas observações ("PRAZO DE VALIDADE: 90 DIAS"). */
    public function validade(): ?string
    {
        $emissao = $this->dataDaEmissao();
        $dias = (int) ($this->capturar('/PRAZO DE VALIDADE:\s*(\d+)\s*DIAS/u') ?? 0);

        return $emissao === null || $dias <= 0 ? null : $emissao->copy()->addDays($dias)->format('d/m/Y');
    }

    public function dividaAtiva(): bool
    {
        $quadro = $this->quadro('QUADRO I - ', 'QUADRO II - ');

        return preg_match('/^QUADRO I - D[ÉE]BITOS INSCRITOS EM D[ÍI]VIDA ATIVA/u', $quadro) === 1;
    }

    private function semDividaAtiva(): bool
    {
        return preg_match('/^QUADRO I - N[ÃA]O H[ÁA] D[ÉE]BITOS INSCRITOS EM D[ÍI]VIDA ATIVA/u', $this->quadro('QUADRO I - ', 'QUADRO II - ')) === 1;
    }

    public function totalDividaAtiva(): ?string
    {
        return preg_match('/Total a pagar:\s*(\d[\d.]*,\d{2})/u', $this->quadro('QUADRO I - ', 'QUADRO II - '), $m) === 1 ? $m[1] : null;
    }

    /** Cotas impressas no Quadro II (a quitada não sai), vencidas ou a vencer. */
    public function cotasEmAberto(): int
    {
        return count($this->cotas());
    }

    /** Cotas do Quadro II com vencimento ANTES da data da certidão: débito vencido não inscrito. */
    public function cotasVencidas(): int
    {
        $emissao = $this->dataDaEmissao();

        if ($emissao === null) {
            return 0;
        }

        return count(array_filter($this->cotas(), fn (Carbon $vencimento) => $vencimento->lt($emissao)));
    }

    public function informacoesComplementares(): ?string
    {
        $conteudo = trim(preg_replace('/^QUADRO III - INFORMA[ÇC][ÕO]ES COMPLEMENTARES/u', '', $this->quadro('QUADRO III - ', 'QUADRO IV - ')) ?? '');

        return $conteudo === '' ? null : $conteudo;
    }

    public function situacaoEnfiteutica(): ?string
    {
        $conteudo = trim(preg_replace('/^QUADRO IV - SITUA[ÇC][ÃA]O ENFIT[ÊE]UTICA/u', '', $this->quadro('QUADRO IV - ', 'OBSERVAÇÕES:')) ?? '');

        return $conteudo === '' ? null : $conteudo;
    }

    /**
     * Status no vocabulário da fonte. Só o que os quadros afirmam: dívida ativa ou cota vencida dá
     * `Positiva`; os quatro quadros limpos dão `Negativa`. Cota só a vencer e informação
     * complementar ainda não foram medidas: ficam `null` (INDETERMINADO).
     */
    public function status(): ?string
    {
        if (! $this->ehCertidao()) {
            return null;
        }

        if ($this->dividaAtiva() || $this->cotasVencidas() > 0) {
            return 'Positiva';
        }

        if ($this->semDividaAtiva() && $this->cotasEmAberto() === 0 && $this->informacoesComplementares() === null) {
            return 'Negativa';
        }

        return null;
    }

    /** @return list<Carbon> vencimento de cada cota impressa no Quadro II */
    private function cotas(): array
    {
        preg_match_all('/\b\d{2} (\d{2}\/\d{2}\/\d{4}) \d[\d.]*,\d{2} \d[\d.]*,\d{2}\b/u', $this->quadro('QUADRO II - ', 'QUADRO III - '), $m);

        return array_values(array_filter(array_map(
            fn (string $data) => Carbon::createFromFormat('!d/m/Y', $data, 'America/Sao_Paulo') ?: null,
            $m[1],
        )));
    }

    private function dataDaEmissao(): ?Carbon
    {
        $emissao = $this->emissao();

        return $emissao === null ? null : (Carbon::createFromFormat('!d/m/Y', $emissao, 'America/Sao_Paulo') ?: null);
    }

    /** Trecho do texto do início de `$de` até antes de `$ate` (vazio se `$de` não aparece). */
    private function quadro(string $de, string $ate): string
    {
        $inicio = mb_strpos($this->texto, $de);

        if ($inicio === false) {
            return '';
        }

        $fim = mb_strpos($this->texto, $ate, $inicio + mb_strlen($de));

        return trim($fim === false ? mb_substr($this->texto, $inicio) : mb_substr($this->texto, $inicio, $fim - $inicio));
    }

    private function capturar(string $regex): ?string
    {
        return preg_match($regex, $this->texto, $m) === 1 ? trim($m[1]) : null;
    }
}
