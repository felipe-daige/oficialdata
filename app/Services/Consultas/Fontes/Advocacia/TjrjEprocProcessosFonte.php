<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Support\DataBr;

/**
 * TJRJ — processos por parte no **eproc** (`tribunal/tjrj/processo-eproc`).
 *
 * É a segunda tentativa no maior acervo estadual depois do TJSP. A primeira
 * (`TjrjProcessosFonte`, slug `tribunal/tjrj/processo`) está **bloqueada na origem**: 12 smokes,
 * R$ 1,92, nenhum `200` — toda combinação em que a parte de fato litiga devolveu `600`. Detalhe
 * em `docs/provedores/infosimples/README.md` §4.6.1.
 *
 * **E funciona.** Dois smokes `200` em 2026-08-01, R$ 0,24 cada — o que a `/processo` não
 * conseguiu em 12 tentativas. São **acervos diferentes**, como no TRF2: o eproc é o sistema
 * eletrônico atual, a `/processo` bate no legado; uma chamada não enxerga a outra.
 *
 * ## O endpoint tem DOIS modos, e eles devolvem coisas diferentes
 *
 * **Por documento** (`cnpj`) → a RELAÇÃO. Light: `lista_processos[]` com **1000 itens**, nomes das
 * partes por extenso (`autor`, `reu`). ⚠️ Mas `assunto` e `ultimo_evento` vêm **vazios nos 1000**,
 * `lista_partes` vem vazia e o drill `processo` vem **`null`**. Ou seja: **a busca por parte não
 * traz movimentação nenhuma.** Serve para descobrir o que a parte tem, não para monitorar.
 *
 * **Por número** (`numero_processo`) → o DRILL. `lista_processos` volta vazia e `processo{}` traz
 * 11 campos: `numero_processo`, `data_autuacao` (`dd/mm/aaaa HH:MM:SS`), `situacao`, `classe_acao`,
 * `juiz`, `orgao_julgador{nome,email,telefone}` (**objeto, não string**), `assuntos[]`
 * (`codigo`, `descricao`, `principal: "Sim"|"Não"` — string, não bool),
 * `partes_representantes{papel: [[parte, advogado…]]}`, `processos_relacionados`,
 * `informacoes_adicionais` e **`eventos[]`** (`evento` nº, `data_hora`, `descricao`, `usuario`,
 * `documentos[]`) — as movimentações. É este modo que o monitoramento usa.
 *
 * ⚠️ **1000 é redondo demais para ser o acervo.** A Light tem mais que isso no TJRJ, e a resposta
 * não traz `total`, `paginas` nem `pagina_atual`. Trate como **teto silencioso da origem**: a
 * relação é uma amostra grande, não um censo. Nunca prometer completude a partir dela.
 *
 * ⚠️ Os **CNPJs das partes vêm mascarados** no drill (`"29.1**************"`); os nomes, não.
 *
 * **NASCE GATED** mesmo com os dois `200`: `pronta()` exige a chave em
 * `advocacia.fontes_publicas_liberadas`. Falta decidir o preço de venda (o custo real é R$ 0,24,
 * não os R$ 0,04 listados) e o que a tela promete sobre o teto de 1000.
 */
class TjrjEprocProcessosFonte extends FonteListaInfoSimples implements FonteAutoDescrita, FonteProcessual
{
    /**
     * 🔴 Estava caindo no default `cadastrais` por ausência em `consultas.fonte_etapa` — o mesmo
     * defeito que as três e-SAJ tinham antes de 2026-09-02. É pesquisa PROCESSUAL, e o grupo errado
     * lhe tirava o chip "Não é certidão" na vitrine e no Clearance.
     */
    public function grupoDaVitrine(): string
    {
        return 'processual';
    }

    public function siglaCurta(): string
    {
        return 'TJRJ-EPROC';
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal de Justiça do Rio de Janeiro (TJRJ — acervo eproc)';
    }

    // Aliases porque os dois métodos do trait viram ramo do contrato de DOIS modos deste
    // endpoint: `registrosDe()` precisa cair no drill quando a relação vem vazia, e
    // `dadosProcessoDe()` precisa tratar campos que o trait não conhece.
    use ProcessosDeRelacaoSimples {
        registrosDe as private registrosDeRelacao;
        dadosProcessoDe as private dadosProcessoPadrao;
    }
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'tjrj_eproc_processos';
    }

    public function slug(): string
    {
        return 'tribunal/tjrj/processo-eproc';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * ⚠️ **PF liberado em 2026-08-24 SEM smoke pago**, por decisão do Felipe, para teste manual na
     * tela. Não há corpo real de CPF observado nesta fonte: a primeira consulta PF de produção é
     * o teste, e ela cobra. Se o CPF voltar `606`/`607` de param, tirar a chave de
     * `ADVOCACIA_FONTES_PF_LIBERADAS` — é env, não deploy.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tjrj_eproc_processos', 1.00);
    }

    /** Justiça Estadual do Rio de Janeiro no CNJ: `J=8` (estadual), `TR=19` (RJ). */
    public function tribunaisAtendidos(): array
    {
        return ['8.19'];
    }

    /**
     * A doc pública não expõe param de instância. Declarar os dois graus seria prometer 2ª
     * instância que ninguém verificou — mesmo critério da `TjrjProcessosFonte`.
     */
    public function grausAtendidos(): array
    {
        return [1];
    }

    /**
     * PROVADO em 2026-08-01: `{"numero_processo": "30294723620248190038"}` sozinho devolve `200`,
     * R$ 0,24, com o drill `processo{}` preenchido e 9 `eventos`. Sem documento da parte junto.
     */
    public function aceitaNumeroProcesso(): bool
    {
        return true;
    }

    /** O modo publicado é a busca por parte — `cnpj`/`cpf` são params de primeira classe. */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function chaveParamProcesso(): string
    {
        return 'numero_processo';
    }

    public function chaveNumeroNoRegistro(): string
    {
        return 'numero_processo';
    }

    /** Medido: a relação da busca por documento chega em `lista_processos`. */
    protected function chavesLista(): array
    {
        return ['lista_processos'];
    }

    /**
     * `assunto` e `ultimo_evento` entram mesmo vindo **vazios nos 1000 registros** do smoke: são
     * os campos que a origem promete e podem passar a vir preenchidos sem aviso. Recortá-los fora
     * agora significaria descartar em silêncio dado pago no dia em que chegarem.
     */
    protected function camposResumo(): array
    {
        return ['numero_processo', 'autor', 'reu', 'assunto', 'ultimo_evento'];
    }

    /**
     * Os DOIS modos, num contrato só.
     *
     * Busca por documento devolve `lista_processos[]` e `processo: null`; busca por número devolve
     * o inverso. Sem este ramo o monitoramento — que consulta por número — receberia `[]` e
     * concluiria que o processo sumiu do acervo.
     *
     * @param  array<string,mixed>  $raw
     * @return list<array<string,mixed>>
     */
    public function registrosDe(array $raw): array
    {
        $registros = $this->registrosDeRelacao($raw);

        if ($registros !== []) {
            return $registros;
        }

        $processo = $raw['data'][0]['processo'] ?? null;

        if (! is_array($processo) || trim((string) ($processo['numero_processo'] ?? '')) === '') {
            return [];
        }

        return [$processo];
    }

    /**
     * Campos do drill que fogem do mapeamento padrão do trait.
     *
     * - `classe_acao` é a grafia daqui (o trait procura `classe`/`classe_processual`);
     * - `orgao_julgador` é **objeto** — jogado cru em `vara` viraria um array numa coluna de
     *   texto, então extraímos o `nome`;
     * - `assuntos[].principal` é a **string** `"Sim"`, não um booleano.
     *
     * @param  array<string,mixed>  $registro
     * @return array<string,mixed>
     */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = $this->dadosProcessoPadrao($registro);

        $dados['classe'] ??= $registro['classe_acao'] ?? null;

        if (is_array($registro['orgao_julgador'] ?? null)) {
            $dados['vara'] = $registro['orgao_julgador']['nome'] ?? null;
        }

        foreach ((array) ($registro['assuntos'] ?? []) as $assunto) {
            if (is_array($assunto) && strcasecmp((string) ($assunto['principal'] ?? ''), 'Sim') === 0) {
                $dados['assunto'] ??= $assunto['descricao'] ?? null;
                break;
            }
        }

        return array_filter($dados, fn ($v) => $v !== null);
    }

    /** A autuação é a data de referência do drill; a relação não traz data nenhuma. */
    protected function chavesDistribuicao(): array
    {
        return ['data_autuacao', 'distribuicao', 'data_distribuicao'];
    }

    /** Papéis do eproc — `partes_representantes` é um mapa por papel, não uma lista. */
    protected function chavesPolo(): array
    {
        return ['partes_representantes', 'autor', 'reu'];
    }

    /**
     * O documento é filtrado quando vazio: endereçar pelo NÚMERO é um modo legítimo deste
     * endpoint, e mandar `cnpj: ""` junto arriscaria um `607` **pago** por param inválido.
     */
    public function params(array $alvo): array
    {
        $params = array_filter(parent::params($alvo), fn ($v) => trim((string) $v) !== '');

        $processo = preg_replace('/\D/', '', (string) ($alvo['processo'] ?? ''));
        if ($processo !== '') {
            $params[$this->chaveParamProcesso()] = $processo;
        }

        return $params;
    }

    /**
     * `eventos[]` do drill — `{evento, data_hora, descricao, usuario, documentos[]}`, medido.
     *
     * O texto é a `descricao` e **só ela**: `evento` é o número sequencial do ato e `usuario` é a
     * matrícula do servidor, que muda sem que nada tenha acontecido no processo. Incluí-los no
     * texto faria o hash `(data, texto)` mudar à toa e cada varredura inventar movimentação nova.
     *
     * ⚠️ Registro da RELAÇÃO (busca por documento) não tem `eventos` — devolve `[]`, que é a
     * falha segura: "nada a comparar" não gera alerta, enquanto inventar movimentação a partir de
     * campo desconhecido alarmaria a carteira inteira na primeira varredura.
     *
     * @param  array<string,mixed>  $registro
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array
    {
        $eventos = $registro['eventos'] ?? null;

        if (! is_array($eventos)) {
            return [];
        }

        $saida = [];
        foreach ($eventos as $evento) {
            if (! is_array($evento)) {
                continue;
            }

            $texto = preg_replace('/\s+/u', ' ', trim((string) ($evento['descricao'] ?? '')));
            $bruta = (string) ($evento['data_hora'] ?? '');

            // `data_hora` vem `dd/mm/aaaa HH:MM:SS`. `DataBr::parse` só reconhece `dd/mm/aaaa`
            // EXATO; com a hora colada ele cai no Carbon, que lê `03/08/2026` como 8 de março.
            if (preg_match('#(\d{2}/\d{2}/\d{4})#', $bruta, $m) === 1) {
                $bruta = $m[1];
            }

            $data = $bruta !== '' ? DataBr::parse($bruta) : null;

            if ($texto === '' || $data === null) {
                continue;
            }

            $saida[] = ['data' => $data->toDateString(), 'texto' => $texto];
        }

        usort($saida, fn (array $a, array $b) => strcmp($b['data'], $a['data']));

        return $saida;
    }
}
