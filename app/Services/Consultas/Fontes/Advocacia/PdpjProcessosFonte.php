<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemMovimentacoes;
use App\Services\Consultas\Pdpj\PdpjTransporte;

/**
 * Processos de UM tribunal estadual por CPF/CNPJ, pelo PDPJ (Portal de Serviços do CNJ) —
 * 18/11/2026. Porta para os tribunais sem busca por documento própria: ES, PI e RS, e AM e PR (a própria está fora da varredura)
 * ({@see self::TRIBUNAIS}). Provider e contrato: {@see \App\Services\Consultas\Providers\PdpjProvider}.
 *
 * Uma chave por tribunal (`pdpj_processos_<sigla>`), como a CEAT nacional por região: o plano da
 * busca nacional e a matriz da tela tratam cada tribunal como linha própria.
 *
 * 🔴 `FonteSemMovimentacoes`: o PDPJ dá a capa (classe, assunto, órgão, partes e o ÚLTIMO ato), não
 * a trilha. Serve à busca por documento e à vigilância da parte; o `TribunalRouter` não a elege para
 * monitorar processo por número, que promete avisar de movimentação.
 *
 * Depende da sessão gov.br do Chrome `govbr-recuperacao`, mantida (e relogada pelo certificado) pelo
 * keep-alive. Sessão caída = `pronta()` falsa = o tribunal sai do plano sozinho, sem cobrança. CNJ
 * com 503 e sessão válida (20/11/2026) NÃO tira do plano: a consulta falha como `retry`, sem cobrar.
 */
class PdpjProcessosFonte extends EsajProcessosFonteBase implements FonteSemMovimentacoes
{
    public const PREFIXO = 'pdpj_processos_';

    /**
     * sigla => [segmento CNJ, estado por extenso com preposição]. JTR do PDPJ em `consultas.providers.pdpj`.
     * Fora da Justiça Estadual (`3.` STJ, `4.` TRF) o 2º campo é o nome inteiro; o STJ responde pelo grau 3.
     *
     * As que não estão em {@see self::VITRINE} são RESERVA (18/11/2026, decisão do Felipe): sem card,
     * e a composição da varredura só as usa onde nenhuma fonte própria cobre o tribunal para o tipo de
     * pessoa ({@see \App\Services\Monitoramento\ComposicaoVarreduraJudicial}). Medido no mesmo dia:
     * os 27 TJs e TRF1–6 respondem só com o tribunal pedido pelo critério da tramitação.
     */
    public const TRIBUNAIS = [
        'tjes' => ['8.08', 'do Espírito Santo'],
        'tjpi' => ['8.18', 'do Piauí'],
        'tjrs' => ['8.21', 'do Rio Grande do Sul'],
        'tjam' => ['8.04', 'do Amazonas'],
        'tjpr' => ['8.16', 'do Paraná'],
        // STJ (18/11/2026): o filtro do PDPJ casa a TRAMITAÇÃO no STJ; o processo vem com a sigla da origem.
        'stj' => ['3.00', 'Superior Tribunal de Justiça'],
        // TSE e os três TJMs (21/11/2026): filtram pela tramitação como o STJ; os TREs NÃO (`404` com o
        // documento presente na tramitação do TRE). docs/provedores/cnj/smokes.md.
        'tse' => ['6.00', 'Tribunal Superior Eleitoral'],
        'tjmsp' => ['9.26', 'Tribunal de Justiça Militar do Estado de São Paulo'],
        'tjmmg' => ['9.13', 'Tribunal de Justiça Militar do Estado de Minas Gerais'],
        'tjmrs' => ['9.21', 'Tribunal de Justiça Militar do Estado do Rio Grande do Sul'],
        // Reservas (18/11/2026).
        'tjac' => ['8.01', 'do Acre'],
        'tjal' => ['8.02', 'de Alagoas'],
        'tjap' => ['8.03', 'do Amapá'],
        'tjba' => ['8.05', 'da Bahia'],
        'tjce' => ['8.06', 'do Ceará'],
        'tjdft' => ['8.07', 'do Distrito Federal e dos Territórios'],
        'tjgo' => ['8.09', 'de Goiás'],
        'tjma' => ['8.10', 'do Maranhão'],
        'tjmt' => ['8.11', 'de Mato Grosso'],
        'tjms' => ['8.12', 'de Mato Grosso do Sul'],
        'tjmg' => ['8.13', 'de Minas Gerais'],
        'tjpa' => ['8.14', 'do Pará'],
        'tjpb' => ['8.15', 'da Paraíba'],
        'tjpe' => ['8.17', 'de Pernambuco'],
        'tjrj' => ['8.19', 'do Rio de Janeiro'],
        'tjrn' => ['8.20', 'do Rio Grande do Norte'],
        'tjro' => ['8.22', 'de Rondônia'],
        'tjrr' => ['8.23', 'de Roraima'],
        'tjsc' => ['8.24', 'de Santa Catarina'],
        'tjse' => ['8.25', 'de Sergipe'],
        'tjsp' => ['8.26', 'de São Paulo'],
        'tjto' => ['8.27', 'do Tocantins'],
        'trf1' => ['4.01', 'Tribunal Regional Federal da 1ª Região'],
        'trf2' => ['4.02', 'Tribunal Regional Federal da 2ª Região'],
        'trf3' => ['4.03', 'Tribunal Regional Federal da 3ª Região'],
        'trf4' => ['4.04', 'Tribunal Regional Federal da 4ª Região'],
        'trf5' => ['4.05', 'Tribunal Regional Federal da 5ª Região'],
        'trf6' => ['4.06', 'Tribunal Regional Federal da 6ª Região'],
    ];

    /** Tribunais com card próprio: onde o PDPJ é a porta principal, não a reserva. */
    public const VITRINE = ['tjes', 'tjpi', 'tjrs', 'tjam', 'tjpr', 'stj', 'tse', 'tjmsp', 'tjmmg', 'tjmrs'];

    /**
     * Tribunais de card vendidos POR GRAU (02/12/2026, Felipe: consultas sempre separadas em 1º e 2º
     * grau, cada uma cobrada): as variantes `_g1`/`_g2` viram card. A combinada sai da vitrine e fica
     * só para a busca nacional (`advocacia.fontes_internas_busca_nacional`), que responde os dois graus
     * numa chamada. STJ e TSE ficam fora: respondem pelo grau 3.
     */
    public const VITRINE_POR_GRAU = ['tjes', 'tjpi', 'tjrs', 'tjam', 'tjpr', 'tjmsp', 'tjmmg', 'tjmrs'];

    /**
     * `$grau` (1 ou 2): variante da RESERVA por grau (18/11/2026) — entra só no grau que a fonte própria
     * do tribunal não cobre. O PDPJ não filtra por grau (o portal só tem tribunal, documento, OAB e
     * número), então o provider varre as páginas e guarda os processos com tramitação naquele grau.
     */
    public function __construct(
        private readonly string $sigla,
        private readonly ?int $grau = null,
        private readonly ?string $comoChave = null,
    ) {}

    /**
     * A mesma reserva rodando NO LUGAR de uma fonte própria fora do ar (18/11/2026): entrega e cobra
     * sob a chave vendida. Ver {@see \App\Services\Consultas\Pdpj\ReservaPdpj}.
     */
    public function substituindo(string $chaveVendida): self
    {
        return new self($this->sigla, $this->grau, $chaveVendida);
    }

    public function segmento(): string
    {
        return self::TRIBUNAIS[$this->sigla][0];
    }

    /** Chave da própria reserva, mesmo quando roda sob a chave de outra fonte. */
    public function chaveBase(): string
    {
        return self::PREFIXO.$this->sigla.($this->grau !== null ? '_g'.$this->grau : '');
    }

    /**
     * Toda fonte do PDPJ: uma por tribunal e, nas reservas de TJ/TRF e nos cards vendidos por grau,
     * uma por grau.
     *
     * @return list<self>
     */
    public static function instancias(): array
    {
        $out = array_map(fn (string $s) => new self($s), array_keys(self::TRIBUNAIS));
        foreach ([...self::siglasReservaPorGrau(), ...self::VITRINE_POR_GRAU] as $s) {
            $out[] = new self($s, 1);
            $out[] = new self($s, 2);
        }

        return $out;
    }

    /**
     * Chaves por grau dos cards (`pdpj_processos_tjes_g1`…).
     *
     * @return list<string>
     */
    public static function vitrinePorGrau(): array
    {
        return array_keys(self::porGrau(fn () => true, vitrine: true));
    }

    /** @return list<string> */
    public static function reservasPorGrau(): array
    {
        $out = [];
        foreach (self::siglasReservaPorGrau() as $s) {
            $out[] = self::PREFIXO.$s.'_g1';
            $out[] = self::PREFIXO.$s.'_g2';
        }

        return $out;
    }

    /** @return list<string> */
    private static function siglasReservaPorGrau(): array
    {
        return array_values(array_filter(
            array_diff(array_keys(self::TRIBUNAIS), self::VITRINE),
            fn (string $s) => ! str_starts_with(self::TRIBUNAIS[$s][0], '3.'),
        ));
    }

    /**
     * Mapa chave-por-grau → valor, para os cadastros em config (preço, nome, prova…) não repetirem
     * 72 linhas à mão. `$valor(sigla, grau)`. `$vitrine`: `null` = todas; `false` = só as reservas
     * (a prova da busca nacional, que não usa as de card); `true` = só as de card.
     *
     * @return array<string, mixed>
     */
    public static function porGrau(callable $valor, ?bool $vitrine = null): array
    {
        $siglas = match ($vitrine) {
            null => [...self::siglasReservaPorGrau(), ...self::VITRINE_POR_GRAU],
            false => self::siglasReservaPorGrau(),
            true => self::VITRINE_POR_GRAU,
        };
        $out = [];
        foreach ($siglas as $s) {
            foreach ([1, 2] as $g) {
                $out[self::PREFIXO.$s.'_g'.$g] = $valor($s, $g);
            }
        }

        return $out;
    }

    /** Justiça Estadual comum (`8.`) ou militar estadual (`9.`). */
    public static function estadual(string $sigla): bool
    {
        return str_starts_with(self::TRIBUNAIS[$sigla][0], '8.') || str_starts_with(self::TRIBUNAIS[$sigla][0], '9.');
    }

    public function grauReserva(): ?int
    {
        return $this->grau;
    }

    /** @return list<string> */
    public static function chaves(): array
    {
        return array_map(fn (string $s) => self::PREFIXO.$s, array_keys(self::TRIBUNAIS));
    }

    /** @return list<string> */
    public static function reservas(): array
    {
        return array_values(array_map(
            fn (string $s) => self::PREFIXO.$s,
            array_diff(array_keys(self::TRIBUNAIS), self::VITRINE),
        ));
    }

    /**
     * A reserva entra na busca por documento? Regra única do modal "Buscar processos" e da busca nacional:
     * sem própria, a reserva inteira; com a própria em um grau só, a `_gN` do grau que falta; nos tribunais
     * de `advocacia.pdpj_ao_lado_da_propria`, sempre a combinada e nunca as por grau.
     *
     * @param  list<int>|null  $proprios  graus cobertos por fonte própria; `null` = nenhuma no tribunal
     */
    public function cabeComoReserva(?array $proprios): bool
    {
        if (in_array($this->sigla, (array) config('advocacia.pdpj_ao_lado_da_propria', []), true)) {
            return $this->grau === null;
        }

        return $this->grau === null ? $proprios === null : $proprios !== null && ! in_array($this->grau, $proprios, true);
    }

    /** Reserva = tribunal sem card. A variante por grau de um tribunal de card é card (02/12/2026). */
    public function reserva(): bool
    {
        return ! in_array($this->sigla, self::VITRINE, true);
    }

    public function chave(): string
    {
        return $this->comoChave ?? $this->chaveBase();
    }

    public function provider(): string
    {
        return 'pdpj';
    }

    public function sistema(): string
    {
        return 'pdpj';
    }

    public function slug(): string
    {
        return 'pdpj/processos/'.$this->sigla.($this->grau !== null ? '/g'.$this->grau : '');
    }

    protected function tribunal(): string
    {
        return $this->sigla;
    }

    /** O PDPJ junta os graus numa linha por processo; o caderno só existe pela herança. */
    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return self::TRIBUNAIS[$this->sigla][1];
    }

    public function siglaCurta(): string
    {
        return strtoupper($this->sigla).'-PDPJ'.($this->grau !== null ? '-'.$this->grau : '');
    }

    public function origemPorExtenso(): string
    {
        $base = str_starts_with(self::TRIBUNAIS[$this->sigla][0], '8.')
            ? parent::origemPorExtenso()
            : 'O '.self::TRIBUNAIS[$this->sigla][1].' ('.strtoupper($this->sigla).')';

        return $base.', pelo Portal de Serviços do CNJ (PDPJ)';
    }

    /** Tribunal superior (STJ `3.00`, TSE `6.00`): responde pelo grau 3 do PDPJ. */
    private function superior(): bool
    {
        return in_array(self::TRIBUNAIS[$this->sigla][0], ['3.00', '6.00'], true);
    }

    public function tribunaisAtendidos(): array
    {
        return [self::TRIBUNAIS[$this->sigla][0]];
    }

    /** Um processo traz as tramitações de 1º e 2º grau juntas (medido no TJES em 18/11/2026); no STJ, o grau 3. */
    public function grausAtendidos(): array
    {
        return match (true) {
            $this->grau !== null => [$this->grau],
            $this->superior() => [3],
            default => [1, 2],
        };
    }

    /** Leitura da capa por número existe na origem, mas não foi homologada; descoberta só por documento. */
    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    /** CNPJ provado em 16/11 e 18/11/2026; CPF em laço fechado 15/15 em 18/11/2026. */
    public function aceitaPessoa(): array
    {
        return (array) config('consultas.providers.pdpj.pessoas', ['PJ']);
    }

    public function paginasPorChamada(): int
    {
        return 100;
    }

    public function paginaMaximaConsultavel(): ?int
    {
        return (int) config('consultas.providers.pdpj.pagina_maxima', 20);
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    /** Origem gratuita, sem captcha: R$ 0 nosso por chamada. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.pdpj.habilitado', false)
            && filled(config('consultas.providers.pdpj.tribunais.'.$this->sigla.'.jtr'))
            && in_array($this->chaveBase(), (array) config('advocacia.fontes_publicas_liberadas', []), true)
            // Sessão, não saúde do CNJ (20/11/2026): com 503 da origem o tribunal segue no plano e falha
            // como `retry` sem cobrança, em vez de sumir da resposta e da documentação.
            && app(PdpjTransporte::class)->sessaoValida();
    }

    public function aplicavelPara(array $alvo): bool
    {
        $documento = (string) ($this->params($alvo)['documento'] ?? '');
        $tipo = strlen($documento) === 11 ? 'PF' : (strlen($documento) === 14 ? 'PJ' : null);

        return $tipo !== null && in_array($tipo, $this->aceitaPessoa(), true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A busca pelo PDPJ precisa do CNPJ da parte'.(in_array('PF', $this->aceitaPessoa(), true) ? ' ou do CPF' : '').'.';
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['advogados', 'sistema_origem', 'identidade_confirmada', 'graus', 'sigiloso']);
    }

    /** Adoção explícita por grau, depois de conferir o contrato de tramitações e paginação. */
    public static function confereRelacaoPorGrau(string $sigla, ?int $grau): bool
    {
        return ($sigla === 'trf1' && $grau === 2) || ($sigla === 'tjpb' && ($grau === null || $grau === 1));
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $conferida = self::confereRelacaoPorGrau($this->sigla, $this->grau);
        // A API e o PDF leem a origem do bloco quando a chave continua sendo a do PJe vendido.
        $identificarGrau = $conferida || ($this->comoChave !== null && $this->grau !== null);
        $dados = $raw['data'][0] ?? [];
        $parcial = ! empty($dados['relacao_parcial']) || ! empty($dados['parcial'])
            || ($conferida && $this->grau === null && ($dados['total_encontrado'] ?? 0) > count((array) ($dados['processos'] ?? [])));
        // Também protege a releitura de uma resposta antiga, vazia ao atingir o teto.
        if ($identificarGrau && $parcial && empty($raw['data'][0]['processos'])) {
            $raw['data'][0]['parcial'] = true;
        }
        $out = parent::normalizar($raw, $status);
        if ($identificarGrau && isset($out[$this->chave()])) {
            $sigla = strtoupper($this->sigla);
            $bloco = &$out[$this->chave()];
            $bloco['sistema_origem'] = 'PDPJ';
            $graus = $this->grau === null ? '1º e 2º graus' : "{$this->grau}º grau";
            $bloco['origem_por_grau'] = "{$sigla}, {$graus} pelo PDPJ (CNJ)";
            $bloco['relacao_parcial'] = $bloco['relacao_limitada'] = $parcial;
            $bloco['mensagem'] .= " {$bloco['origem_por_grau']}. A busca inclui a capa e o último ato dos processos públicos."
                .($parcial ? ' Consulta parcial. Outros processos podem ter ficado fora da relação.' : '');

            return $out;
        }
        if (isset($out[$this->chave()]['mensagem'])) {
            $out[$this->chave()]['mensagem'] = trim($out[$this->chave()]['mensagem']
                .' Fonte: base nacional do CNJ (PDPJ), filtrada por este tribunal; cada processo mostra a situação e o último ato, não a trilha completa.'
                .' Processos em segredo de justiça não aparecem.');
            if ($this->grau !== null) {
                $outro = $this->grau === 1 ? 2 : 1;
                $out[$this->chave()]['mensagem'] .= $this->reserva()
                    ? " Só os processos com tramitação no {$this->grau}º grau."
                    : " Só os processos com tramitação no {$this->grau}º grau; o {$outro}º grau é outra consulta.";
                if (! empty($raw['data'][0]['relacao_parcial'])) {
                    $out[$this->chave()]['mensagem'] .= ' A relação do tribunal passa do limite pesquisado nesta chamada; processos além dele podem faltar.';
                    // Chave própria: `relacao_parcial` mudaria o que o monitoramento e os outros relatórios leem.
                    $out[$this->chave()]['varredura_cortada'] = true;
                }
            }
        }

        return $out;
    }
}
