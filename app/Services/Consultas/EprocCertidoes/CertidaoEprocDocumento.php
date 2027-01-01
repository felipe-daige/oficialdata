<?php

namespace App\Services\Consultas\EprocCertidoes;

use App\Services\Consultas\Inbox\CertidaoPdf;
use App\Support\Documento;

/**
 * Leitura da certidão que `certidoes.tjsp.jus.br/certidao/download` entrega — o **eproc**, não o SAJ.
 *
 * Medido sobre os TRÊS PDFs reais de 2026-09-18, todos com o CNPJ da casa e todos negativos:
 * 2502822 (cível 1º grau), 2515707 (criminal) e 2488753 (cível 2º grau), guardados em
 * `tests/Fixtures/EprocCertidoes/`. Foram protocolados pela REVENDA e baixados por nós: é o mesmo
 * documento, e é isso que autoriza usá-los como contrato.
 *
 * 🔴 **Não é o irmão do {@see \App\Services\Consultas\SajCertidoes\CertidaoSajPdf}, é outro acervo.**
 * O TJSP roda dois sistemas que não se enxergam, e cada família de certidão responde por um. Os
 * PRÓPRIOS documentos mandam somar: *"Necessário complementar com a Certidão de Distribuição de
 * Ações Criminais SAJ SGC."* Reaproveitar o leitor do SAJ aqui não falharia — devolveria `null` em
 * tudo, e toda certidão sairia INDETERMINADA.
 *
 * ## 🔴 Três armadilhas que só os documentos reais contavam
 *
 * 1. **O 2º grau escreve o veredito com OUTRA fórmula.** O 1º grau certifica *"verificamos NADA
 *    CONSTAR em nome de"*; o 2º grau, *"veriﬁcou-se que NÃO CONSTA processo em andamento neste
 *    Tribunal em nome de"*. Um padrão só sobre o primeiro devolve INDETERMINADO em toda 2ª
 *    instância limpa — foi o que o TJMS fez em 2026-09-11 com uma certidão perfeita.
 * 2. **A ligadura tipográfica `ﬁ` (U+FB01) não é `f` seguido de `i`.** O gerador a usa em
 *    "veriﬁcou-se", "ﬁgura" e "conﬁrmação": `/verific/` NÃO casa com "veriﬁcou". É o caractere que
 *    separa ler o veredito de não ler nada. {@see self::normalizar()} desfaz as cinco ligaduras.
 * 3. **O documento traz a RAIZ do CNPJ, nunca o número inteiro** (*"Raiz do CNPJ: 63.112.970"*), e
 *    a certidão é emitida POR NOME. Comparar aquilo com o CNPJ do alvo acusaria divergência em
 *    TODA certidão de PJ — por isso {@see self::confereCom()}, que compara o que o documento de
 *    fato afirma.
 *
 * ⚠️ **Os 90 dias impressos NÃO são validade** — são o prazo em que a autenticidade pode ser
 * conferida no portal, contado da emissão. O eproc não declara vigência, e `validadeDias()` é nulo
 * de propósito: prazo chutado vira alerta de vencimento falso.
 *
 * ⚠️ **Nenhuma certidão POSITIVA do eproc foi vista.** "NADA CONSTAR"/"NÃO CONSTA" viram `true`, a
 * fórmula explícita de que CONSTA vira `false`, e tudo o mais devolve `null` — quem consome entrega
 * o PDF como INDETERMINADO em vez de afirmar o que não leu ([[feedback-flag-nada-consta-mente]]).
 */
final class CertidaoEprocDocumento
{
    /** Prazo de conferência de autenticidade que o rodapé imprime — não é validade. */
    public const CONFERENCIA_DIAS = 90;

    /** As ligaduras que o gerador do eproc emite. Sem desfazê-las, o veredito não é encontrado. */
    private const LIGADURAS = ['ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl'];

    private const MESES = [
        'janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5,
        'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10,
        'novembro' => 11, 'dezembro' => 12,
    ];

    private function __construct(private readonly string $texto) {}

    public static function de(string $pdf): self
    {
        return new self(self::normalizar(CertidaoPdf::de($pdf)->texto()));
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /**
     * O veredito, nas DUAS fórmulas medidas — ou `null` quando o modelo não foi reconhecido.
     *
     * A janela é curta de propósito: entre o verbo de certificação e o "em nome de" que abre a
     * qualificação. O documento inteiro contém "CONSTA" em outros lugares (o rodapé do criminal
     * diz *"ESTA CERTIDÃO NÃO VALE PARA FINS ELEITORAIS"*, e a cível fala de "feitos… cadastrados"),
     * e ler a palavra solta inverteria a certidão mais limpa.
     */
    public function nadaConsta(): ?bool
    {
        // TJSC (certidão 8170746, 01/01/2027). Só a negativa foi vista.
        if (($tjsc = $this->formulaTjsc()) !== null) {
            return preg_match('/^N[ÃA]O/iu', $tjsc[1]) === 1;
        }

        // 🔴 `\s*`, nunca `\s+`: o extrator junta sem espaço as linhas do mesmo stream, e a quebra do
        // criminal com SEEU (24/11/2026, pedido 3233867) entrega "em nomede:".
        if (! preg_match('/verific(?:amos|ou-se\s*que)\s*(.{0,80}?)\s*em\s*nome\s*de/iu', $this->texto, $m)) {
            return null;
        }

        $janela = mb_strtoupper($m[1]);

        if (preg_match('/\bN(?:ADA|ÃO)\s+CONSTA(?:R|M)?\b/u', $janela) === 1) {
            return true;
        }

        // "verificamos CONSTAR" / "verificou-se que CONSTA processo em andamento": positiva.
        return preg_match('/\bCONSTA(?:R|M)?\b/u', $janela) === 1 ? false : null;
    }

    /**
     * TJSC: "Certifica-se que, em consulta aos registros […], NÃO CONSTAM processos CÍVEIS em tramitação,
     * nesta instância, em relação a:". A frase inteira é exigida, e o `\s*` cobre linha colada do extrator.
     *
     * @return array<int, string>|null [1] fórmula do veredito, [2] natureza
     */
    private function formulaTjsc(): ?array
    {
        return preg_match('/Certifica-se\s*que,\s*em\s*consulta\s*aos\s*registros.{1,260}?solicitante,\s*((?:N[ÃA]O\s*)?CONSTAM)\s*processos\s*(\p{L}{4,20}?)\s*em\s*tramita\S{2,3}o,\s*nesta\s*inst\S{1,2}ncia,\s*em\s*rela\S{2,3}o\s*a\s*:/iu', $this->texto, $m) === 1 ? $m : null;
    }

    /** Número da certidão emitida (`2502822`). O TJSC escreve "CíVEL", que normalizar() parte em dois. */
    public function numeroCertidao(): ?string
    {
        return $this->capturar('/CERTID\S*O(?:\s+\S+(?:\s+VEL)?)?\s+N\S*\s*:\s*(\d+)/u');
    }

    /**
     * O que a certidão pesquisou, como o documento escreve — *"AÇÕES CÍVEIS EM GERAL"*.
     *
     * ⚠️ Só o 1º grau publica a frase; o 2º grau descreve as Seções em vez de nomear a natureza, e
     * ali `null` é a resposta honesta. Quem separa os dois produtos é {@see self::instancia()}.
     */
    public function registros(): ?string
    {
        if (($tjsc = $this->formulaTjsc()) !== null) {
            return mb_strtoupper($tjsc[2]);
        }

        // TJSP criminal por CPF (pedido 3233867, 24/11/2026): "AÇÕES CRIMINAIS – SISTEMA EPROC e EXECUÇÕES
        // CRIMINAIS - SISTEMA SEEU". Vem ANTES da fórmula antiga, que neste texto casaria o "no
        // sistema eproc" do rodapé e engoliria nome e CPF na natureza (que vai para a mensagem).
        if (preg_match('/registros\s+de\s+distribui\S+\s+de\s+(.{1,120}?)\s*[–-]\s*SISTEMA\s*EPROC(?:\s*e\s*(.{1,120}?)\s*[–-]\s*SISTEMA\s*SEEU)?/iu', $this->texto, $m)) {
            return trim($m[1]).' (eproc)'.(trim($m[2] ?? '') !== '' ? ' e '.trim($m[2]).' (SEEU)' : '');
        }

        // TJSP: "no sistema eproc". TJMS: "nos sistemas EPROC/SAJ" (23/11/2026), e a quebra de linha do
        // PDF dele cola "E EXTRAJUDICIAL".
        $registros = $this->capturar('/registros\s+de\s+distribui\S+\s+de\s+(.+?)\s*n(?:o|os)\s*sistemas?\s*eproc/iu');

        return $registros === null ? null : str_replace('EEXTRAJUDICIAL', 'E EXTRAJUDICIAL', $registros);
    }

    /** A instância que o cabeçalho declara — é ela que distingue os dois produtos cíveis. */
    public function instancia(): ?string
    {
        return $this->capturar('/(Comarcas\s+e\s+Turmas\s+Recursais\s*\(Primeiro\s+Grau\)|Tribunal\s+de\s+Justi\S+\s*\(Segundo\s+Grau\))/u');
    }

    public function ehSegundoGrau(): bool
    {
        return str_contains((string) $this->instancia(), 'Segundo Grau');
    }

    /** Data do fecho (*"Certidão emitida às 07:33 de 10/09/2026."*), em `d/m/Y`. */
    public function emissao(): ?string
    {
        return $this->capturar('/emitida\s+às\s+\d{1,2}:\d{2}\s+de\s+(\d{2}\/\d{2}\/\d{4})/u')
            ?? $this->porExtenso();
    }

    /**
     * O documento do pesquisado, como o PDF o imprime: a **raiz** do CNPJ (8 dígitos) para PJ, ou o
     * CPF quando houver. Use {@see self::confereCom()} para comparar com o alvo.
     */
    public function documento(): ?string
    {
        $raiz = $this->capturar('/Raiz\s+do\s+CNPJ\s*:\s*([0-9A-Z][0-9A-Z.\/-]{7,19})/u');

        if ($raiz !== null) {
            return Documento::normalizar($raiz) ?: null;
        }

        $cpf = $this->capturar('/\bCPF\s*:\s*(\d{3}\.\d{3}\.\d{3}-\d{2})/u');

        return $cpf === null ? null : (Documento::normalizar($cpf) ?: null);
    }

    /** O que `documento()` devolveu é raiz de CNPJ (8 posições), e não um documento inteiro? */
    public function documentoEhRaiz(): bool
    {
        return mb_strlen((string) $this->documento()) === 8;
    }

    /**
     * A certidão fala do alvo consultado?
     *
     * 🔴 Comparação por RAIZ quando é o que o documento traz. Exigir igualdade com o CNPJ inteiro
     * acusaria divergência em toda certidão de PJ do eproc — e divergência, nesta família, derruba
     * o veredito de uma certidão boa. Raiz que confere é o máximo que o documento afirma, e a
     * ressalva de que o tribunal não cruza NOME × CNPJ está impressa nele.
     */
    public function confereCom(string $alvo): bool
    {
        $meu = (string) $this->documento();
        $dele = Documento::normalizar($alvo);

        if ($meu === '' || $dele === '') {
            return false;
        }

        return $this->documentoEhRaiz() ? str_starts_with($dele, $meu) : $meu === $dele;
    }

    /** Nome/razão social do pesquisado, como a certidão o qualifica. */
    public function nome(): ?string
    {
        return $this->capturar('/\bNOME\s*:\s*(.+?)\s*(?:Raiz\s+do\s+CNPJ|CPF\s*:|País\s+endere)/u');
    }

    /** Quem consta como solicitante no rodapé — é o nome que vai IMPRESSO no documento do cliente. */
    public function solicitante(): ?string
    {
        return $this->capturar('/Solicitado\s+por\s*:\s*(.+?)\s*-\s*CPF\s*:/u');
    }

    /**
     * 🔴 `null` SEMPRE: o eproc não declara vigência. Os 90 dias que ele imprime são o prazo de
     * conferência de autenticidade ({@see self::conferenciaDias()}), que é outra coisa — e gravar
     * aquilo em `valida_ate` encheria o acervo de vencimento inventado.
     */
    public function validadeDias(): ?int
    {
        return null;
    }

    /** Por quantos dias a autenticidade pode ser conferida no portal, quando o rodapé declara. */
    public function conferenciaDias(): ?int
    {
        $dias = $this->capturar('/autenticidade.{0,80}?prazo\s+de\s+(\d{1,3})\s+dias/iu');

        return $dias === null ? null : (int) $dias;
    }

    /** Fecho por extenso, caso o gerador mude para a grafia do SAJ ("São Paulo, 10 de setembro…"). */
    private function porExtenso(): ?string
    {
        if (! preg_match('/,\s*(\d{1,2})\s+de\s+(\p{L}+)\s+de\s+(\d{4})/u', $this->texto, $m)) {
            return null;
        }

        $mes = self::MESES[mb_strtolower($m[2])] ?? null;

        return $mes === null ? null : sprintf('%02d/%02d/%04d', (int) $m[1], $mes, (int) $m[3]);
    }

    /**
     * Espaço único e ligaduras desfeitas.
     *
     * 🔴 O gerador NÃO separa os blocos com espaço (*"(Primeiro Grau)CERTIFICAMOS"*), então um
     * espaço é acrescentado onde uma minúscula encosta numa maiúscula — sem isso, padrões que
     * atravessam a emenda não casam. É acréscimo, nunca remoção: nada do texto se perde.
     */
    private static function normalizar(string $texto): string
    {
        $texto = strtr($texto, self::LIGADURAS);
        $texto = (string) preg_replace('/(\p{Ll}|\d|\))(\p{Lu})/u', '$1 $2', $texto);

        return trim((string) preg_replace('/\s+/u', ' ', $texto) ?? '');
    }

    private function capturar(string $padrao): ?string
    {
        return preg_match($padrao, $this->texto, $m) ? trim($m[1]) : null;
    }
}
