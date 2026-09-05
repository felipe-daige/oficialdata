<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\DataBr;

/**
 * JUCESP — Ficha cadastral COMPLETA (`jucesponline.sp.gov.br`, `ResultadoBusca.aspx?IDProduto=2`).
 *
 * É a `jucesp_ficha` **mais o histórico**: além do quadro societário atual, devolve
 * `arquivamentos[]` — a linha do tempo dos atos registrados na Junta, cada um com `numdoc`, a
 * `sessao` (data do registro) e os `eventos[]` tipificados (`admissao`, `retirada`,
 * `redistribuicao-capital`, `alteracao-endereco-sede`, `alteracao-nome-empresarial`,
 * `alteracao-dados-cadastrais`) — e `procuradores[]`.
 *
 * **Por que isso é um produto diferente e não um upgrade da ficha:** a ficha responde "quem é sócio
 * hoje"; o histórico responde "quem ERA sócio e quando saiu". Numa execução, a data em que o sócio
 * se retirou é o que separa fraude à execução de saída regular — e é dado que a ficha simples não
 * tem. O mesmo vale para redistribuição de capital antes de uma dívida.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-30 — nenhuma chamada externa:
 * - params: credencial (ver base) + `cnpj` **ou** `nire` **ou** `name`;
 * - `200` em `data[0]`: tudo o que a ficha tem + `arquivamentos[]{numdoc, sessao, texto, eventos[]}`
 *   + `procuradores[]` + `empresa.data_emissao`;
 * - `611` e `612` **billable**; `price` do exemplo `"0.2"` (o custo real sai do smoke, como na ficha,
 *   que ecoava placeholder e cobrou R$ 0,26).
 *
 * 🔴 **LGPD — o `cutis` está em TRÊS lugares aqui, não em um.** `participantes[]`, `procuradores[]`
 * **e** `arquivamentos[].eventos[].campos_extraidos` (o exemplo do painel mostra `"cutis": "BRANCA"`
 * dentro de um evento de alteração cadastral). Por isso a allowlist mora na base e é aplicada
 * também dentro do evento — e por isso o `texto` bruto de arquivamento e de evento é descartado:
 * ele repete a cláusula inteira em prosa, com o sensível dentro.
 */
class JucespCompletaFonte extends JucespFonteBase
{
    /** Teto de atos guardados. Empresa antiga passa de 100 arquivamentos e o card não é um livro. */
    private const MAX_ARQUIVAMENTOS = 60;

    public function chave(): string
    {
        return 'jucesp_completa';
    }

    /**
     * SP-only, e por natureza da BASE: a JUCESP é o registro das empresas arquivadas EM São Paulo.
     * Empresa com sede em outra UF nunca teve ato lá, então a origem responde `612` ("nada
     * encontrado") — que é **billable**. Sem este gate, o cliente pagava para receber um vazio que
     * não significa nada sobre a empresa (aconteceu com um CNPJ de MS na vitrine).
     *
     * Filial paulista de matriz de fora continua atendida: a filial tem CNPJ próprio, e é a UF
     * DELE que o cadastro injeta.
     *
     * Sem UF (a RFB não respondeu) também recusa, sem cobrar — mesma regra da CEAT e do TJMS. Em
     * alvo PJ isso é raro: o cadastro grátis é a 1ª fonte de todo lote e grava a UF autoritativa.
     * Recusar sem dado custa uma consulta adiada; chutar custa dinheiro que não volta.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === 'SP';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf === '') {
            return 'A ficha da JUCESP só existe para empresa registrada em São Paulo, e a UF da sede '
                .'não veio no cadastro deste CNPJ. Nada foi cobrado.';
        }

        return 'A JUCESP é a Junta Comercial de São Paulo e só tem os atos de empresa registrada em SP — '
            ."esta é de {$uf}. Nada foi cobrado. Os atos dela estão na Junta Comercial do estado de origem.";
    }

    public function slug(): string
    {
        return 'junta-comercial/sp/completa';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.jucesp_completa', 1.50);
    }

    /**
     * Ficha completa que veio SÓ com histórico (sem quadro societário) ainda é entrega — o
     * arquivamento é o dado exclusivo desta fonte.
     */
    protected function camposDeFicha(): array
    {
        return array_merge(parent::camposDeFicha(), ['arquivamentos', 'procuradores']);
    }

    protected function mapearSucesso(array $data): array
    {
        $bloco = $this->mapearFicha($data);

        $arquivamentos = $this->arquivamentos($data);
        $procuradores = $this->pessoas($data, 'procuradores');

        if ($arquivamentos !== []) {
            $bloco['arquivamentos'] = $arquivamentos;
            $bloco['dados']['total_arquivamentos'] = count($arquivamentos);

            $ultima = $this->ultimaSessao($arquivamentos);
            if ($ultima !== null) {
                $bloco['dados']['ultimo_arquivamento'] = $ultima;
            }
        }

        if ($procuradores !== []) {
            $bloco['procuradores'] = $procuradores;
            $bloco['dados']['total_procuradores'] = count($procuradores);
        }

        // `data_emissao` só existe na completa: é quando a Junta emitiu ESTE documento.
        $emissao = (is_array($data['empresa'] ?? null) ? $data['empresa']['data_emissao'] ?? null : null);
        if (is_string($emissao) && trim($emissao) !== '') {
            $bloco['documentos']['data_emissao'] = trim($emissao);
        }

        return $bloco;
    }

    /**
     * Histórico de atos. Cada arquivamento guarda a identificação do documento, a data da sessão e os
     * eventos tipificados; o `texto` bruto (do ato e de cada evento) fica FORA — é a cláusula em
     * prosa, e ela repete `cutis`, RG e endereço residencial que a allowlist acabou de tirar.
     *
     * @return list<array<string,mixed>>
     */
    private function arquivamentos(array $data): array
    {
        $brutos = is_array($data['arquivamentos'] ?? null) ? $data['arquivamentos'] : [];

        $atos = [];
        foreach ($brutos as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $ato = array_filter([
                'numdoc' => $bruto['numdoc'] ?? null,
                'sessao' => $bruto['sessao'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $eventos = $this->eventos($bruto);
            if ($eventos !== []) {
                $ato['eventos'] = $eventos;
                // Tipos do ato em uma linha: é o que responde "o que mudou nesta sessão?" sem abrir
                // cada evento. `admissao`/`retirada` viram "admissao, retirada".
                $ato['tipos'] = implode(', ', array_values(array_unique(array_filter(
                    array_map(fn ($e) => $e['tipo'] ?? null, $eventos),
                    fn ($v) => is_string($v) && $v !== '',
                ))));
            }

            if ($ato !== []) {
                $atos[] = $ato;
            }

            if (count($atos) >= self::MAX_ARQUIVAMENTOS) {
                break;
            }
        }

        return $atos;
    }

    /**
     * Eventos de um arquivamento. `campos_extraidos` tem formatos DIFERENTES conforme o `tipo`, e o
     * campo `nome` **não guarda sempre um nome de pessoa** — o smoke de 2026-07-30 provou:
     *
     * - `alteracao-endereco-sede` → `nome` traz o **ENDEREÇO** ("RODOVIA SP 613, KM 25 FAZENDA SANTA
     *   RITA, S/N, … TEODORO SAMPAIO - SP, CEP 19280-000.");
     * - `alteracao-nome-empresarial` → `nome` traz a **razão social nova** ("ACP FABRICACAO E
     *   COMERCIALIZACAO DE ACUCAR E ALCOOL LTDA.");
     * - `admissao`/`retirada`/`redistribuicao-capital`/`alteracao-dados-cadastrais` → aí sim é a
     *   pessoa, com CPF, participação e o `cutis` que a allowlist derruba.
     *
     * Sem essa classificação a linha do histórico saía "22/07/2005 · alteracao-endereco-sede ·
     * RODOVIA SP 613, KM 25 …" como se um sócio chamado "Rodovia SP 613" tivesse entrado na empresa.
     * O docblock anterior supunha que `nome` fosse sempre a razão social — a suposição estava errada
     * nos dois sentidos.
     *
     * @return list<array<string,mixed>>
     */
    private function eventos(array $arquivamento): array
    {
        $brutos = is_array($arquivamento['eventos'] ?? null) ? $arquivamento['eventos'] : [];

        $eventos = [];
        foreach ($brutos as $bruto) {
            if (! is_array($bruto)) {
                continue;
            }

            $tipo = trim((string) ($bruto['tipo'] ?? ''));
            $evento = $tipo === '' ? [] : ['tipo' => $tipo];

            $campos = is_array($bruto['campos_extraidos'] ?? null) ? $bruto['campos_extraidos'] : [];
            $valor = trim((string) ($campos['nome'] ?? ''));

            if (str_contains($tipo, 'endereco') && $valor !== '') {
                $evento['endereco_informado'] = $valor;
            } elseif (str_contains($tipo, 'nome-empresarial') && $valor !== '') {
                $evento['nome_empresarial'] = $valor;
            } else {
                $evento += $this->pessoa($bruto);
            }

            if ($evento !== []) {
                $eventos[] = $evento;
            }
        }

        return $eventos;
    }

    /**
     * Data do arquivamento mais recente. **Não é o último item do array** — a origem devolve em ordem
     * cronológica no exemplo, mas ordem não é contrato, e "último ato registrado" sai errado por uma
     * reordenação da origem. `DataBr::parse` porque a sessão vem em `d/m/Y` e o parse padrão do
     * Carbon leria `m/d/Y` (o bug de [[project-databr-parse-icone-painel]]).
     */
    private function ultimaSessao(array $arquivamentos): ?string
    {
        $maior = null;
        $maiorTexto = null;

        foreach ($arquivamentos as $ato) {
            $texto = trim((string) ($ato['sessao'] ?? ''));
            $data = DataBr::parse($texto !== '' ? $texto : null);

            if ($data !== null && ($maior === null || $data->greaterThan($maior))) {
                $maior = $data;
                $maiorTexto = $texto;
            }
        }

        return $maiorTexto;
    }
}
