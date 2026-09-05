<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Support\DataBr;

/**
 * Justiça do Trabalho — consulta processual UNIFICADA (`tribunal/trt/processo`).
 *
 * É a única fonte processual do catálogo que cobre um segmento inteiro do CNJ numa classe só: um
 * endpoint, 22 regionais. Entrou pelo monitoramento, não pela consulta à la carte, e a distinção
 * é o ponto inteiro desta classe.
 *
 * ## Por que ela existe apesar de `docs/provedores/infosimples/README.md` §8.4 dizer o contrário
 *
 * Aquela seção descartou `tribunal/trt/processo` com o argumento correto para o produto errado:
 * **"não aceita CPF/CNPJ, só `grau` + `numero_processo` — é drill-down, não busca por parte"**.
 * Verdade, e fatal para a consulta por documento, que é como a vertical advocacia vende fonte.
 *
 * Só que o MONITORAMENTO não busca por parte: ele reconsulta processos que o usuário já cadastrou
 * pelo número, para diferenciar movimentações. Drill por número não é a limitação da fonte — é
 * exatamente o contrato de que o monitoramento precisa. O mesmo endpoint que é inútil num produto
 * é o produto no outro.
 *
 * Consequência prática: `aceitaBuscaPorDocumento()` é `false` e a `VarreduraProcessos` deixa de
 * tentar o agrupamento por parte para este tribunal. Cada processo trabalhista é uma chamada — o
 * desconto de "25 processos da mesma parte por uma consulta" do e-SAJ não existe aqui. Também por
 * isso a fonte **não entra no catálogo à la carte** (`config/advocacia.php`): não há como um
 * usuário comprá-la informando um CNPJ, e oferecê-la ali seria vender o que não se entrega.
 *
 * ## Cobertura declarada ≠ cobertura provada
 *
 * O endpoint anuncia as 22 regionais com slug próprio no catálogo (TRT1–22 e TRT24; TRT3/MG e
 * TRT23/MT não existem em lugar nenhum do catálogo InfoSimples). Declarar as 22 aqui de uma vez
 * repetiria o erro que derrubou `trf2_processos`: **param publicado não é prova de índice**. Cada
 * regional é um PJe distinto por trás da mesma fachada, e só um `200` prova que aquele acervo
 * responde.
 *
 * Por isso `tribunaisAtendidos()` devolve apenas as regionais em
 * `advocacia.trt_regioes_provadas` — abrir uma nova é uma linha de env depois do smoke, sem
 * deploy, e o `TribunalRouter::motivoNaoCobre()` responde a verdade ("ainda não monitoramos este
 * tribunal") para as demais ANTES de cobrar. Cobertura estreita e honesta vende; cobertura ampla
 * e falsa perde prazo do cliente.
 *
 * ## Contrato
 *
 * Params (doc pública, 2026-08-01, consultada antes de qualquer chamada paga): `grau` e
 * `numero_processo`, ambos obrigatórios. Nenhum aceita documento da parte.
 *
 * Saída — MEDIDA no smoke `200` de 2026-08-01 (R$ 0,20 billable, processo 1000100-78.2019.5.02.0037,
 * TRT2, 2,9s). O `data[0]` é UM processo e tem 5 chaves: `detalhes`, `itens`, `expedientes`, `trt`
 * e `site_receipt`. Os campos do processo ficam **aninhados em `detalhes`** — a doc pública lista
 * os nomes soltos e induz ao shape flat, que não é o real.
 *
 * - `detalhes`: `processo`, `orgao_julgador`, `data_autuacao`, `data_distribuicao`, `valor_causa`,
 *   `normalizado_valor_causa` (numérico), `assuntos[]` (`descricao` + `assunto_principal` bool),
 *   `polo_ativo[]`/`polo_passivo[]` (`nome`, `tipo`, `representantes[]`), `outros_interessados[]`,
 *   `indeferimento_justica_gratuita`;
 * - `itens[]` (178 no smoke): **as movimentações**, já da mais nova para a mais antiga, com
 *   `titulo` (teor do ato), `data` (`dd/mm/aaaa HH:MM`) e `id_documento` (nulo no público);
 * - `expedientes[]` (44 no smoke): intimações/notificações — `destinatario`, `tipo`, `meio`,
 *   `data_criacao`, `data_ciencia`;
 * - `trt`: a regional que respondeu (`"TRT-2"`), útil para conferir o roteamento;
 * - `site_receipt`: **comprovante HTML** — a maioria das fontes processuais não devolve nenhum.
 *
 * ⚠️ **Duas armadilhas do shape, ambas medidas:**
 *
 * 1. `detalhes.processo` vem PREFIXADO pela classe — `"ACPCiv 1000100-78.2019.5.02.0037"`, não o
 *    número puro. O casamento com o acervo passa por `Processo::normalizarNumero()`, que só olha
 *    dígitos, então funciona; comparar string crua não funcionaria.
 * 2. **Os nomes das partes vêm ABREVIADOS** pelo PJe público (`"R. A. S. E. R. S. A."`), só os
 *    advogados vêm por extenso. Serve para monitorar movimentação; **não serve** para identificar
 *    quem litiga — e é mais uma razão para a fonte não ser vendida como busca por parte.
 *
 * Base `FonteDadosInfoSimples` e **não** `FonteListaInfoSimples` de propósito: numa fonte de lista
 * o `612` significa "nada consta", veredito de regularidade. Aqui a resposta é um processo
 * específico, e `612` significa "este número não foi encontrado" — que não diz nada sobre a
 * situação de ninguém. Emitir `Negativa` a partir dele seria a mesma classe de bug do
 * `certidao_tcu` (base limpa contada como ocorrência), invertida.
 */
class TrtProcessosFonte extends FonteDadosInfoSimples implements FonteProcessual
{
    // Só o mapeamento de campos aproveita o trait — `registrosDe()` é sobrescrito logo abaixo
    // porque aqui não existe relação: o `data[0]` já É o processo. O alias existe porque método
    // de trait entra na PRÓPRIA classe: sem ele, `parent::dadosProcessoDe()` não acharia nada.
    use ProcessosDeRelacaoSimples {
        dadosProcessoDe as private dadosProcessoPadrao;
    }

    public function chave(): string
    {
        return 'trt_processos';
    }

    public function slug(): string
    {
        return 'tribunal/trt/processo';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * A busca é pelo NÚMERO do processo, não pelo documento de ninguém — o tipo de pessoa do alvo
     * é irrelevante aqui. Declarar os dois evita que um filtro por tipo de pessoa esconda a fonte
     * do monitoramento de um cliente PF.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.trt_processos', 1.00);
    }

    /**
     * Regionais com `200` PROVADO por smoke, em segmentos `J.TR` do CNJ (Justiça do Trabalho é
     * `J=5`; `TR` é o número da região — TRT2 → `5.02`).
     *
     * Fonte da verdade é `advocacia.trt_regioes_provadas`, não uma constante: regional nova entra
     * por env depois do smoke, sem deploy, e regional que quebrar na origem sai do mesmo jeito.
     *
     * @return list<string>
     */
    public function tribunaisAtendidos(): array
    {
        $regioes = (array) config('advocacia.trt_regioes_provadas', []);

        $saida = [];
        foreach ($regioes as $regiao) {
            $numero = (int) preg_replace('/\D/', '', (string) $regiao);

            // TRT3 (MG) e TRT23 (MT) não existem no catálogo InfoSimples, nem individualmente nem
            // sob a unificada. Env com valor fora da faixa não pode virar cobertura declarada.
            if ($numero < 1 || $numero > 24 || $numero === 3 || $numero === 23) {
                continue;
            }

            $saida[] = sprintf('5.%02d', $numero);
        }

        return array_values(array_unique($saida));
    }

    /**
     * O endpoint recebe `grau` explícito e atende os dois. Diferente do TJSP, onde 1º e 2º grau
     * são endpoints (e acervos) separados: aqui é a mesma chamada com outro valor de param.
     */
    public function grausAtendidos(): array
    {
        return [1, 2];
    }

    /**
     * O único modo de endereçamento que a fonte tem. Sem número não há consulta possível — não é
     * uma otimização, é o contrato do endpoint.
     */
    public function aceitaNumeroProcesso(): bool
    {
        return true;
    }

    /**
     * ⚠️ `false`, e é o motivo de a `VarreduraProcessos` precisar perguntar antes de agrupar.
     *
     * Mandar `cnpj` para cá não devolve "nada consta": devolve `607`/`608` por param faltante —
     * **cobrado**. O agrupamento por parte que economiza chamadas no e-SAJ, aplicado aqui, queima
     * dinheiro em toda varredura e não traz um processo sequer.
     */
    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }

    public function chaveParamProcesso(): string
    {
        return 'numero_processo';
    }

    public function chaveNumeroNoRegistro(): string
    {
        return 'processo';
    }

    /**
     * Sem número no alvo a chamada é fadada — INDISPONÍVEL sem cobrar, em vez de um `607` pago.
     * Mesmo gate da CND Municipal sem inscrição e do TJRJ sem comarca.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return preg_replace('/\D/', '', (string) ($alvo['processo'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta processual trabalhista é endereçada pelo número do processo — '
            .'a Justiça do Trabalho não indexa busca por CPF/CNPJ da parte neste endpoint.';
    }

    /**
     * `grau` e `numero_processo`, nada mais.
     *
     * Não chama `parent::params()` de propósito: a base injeta `cnpj`/`cpf` do alvo, param que
     * este endpoint não publica. Param desconhecido é a rota mais cara de errar — `606`/`607` são
     * billable, então o excesso custa igual à falta.
     *
     * Dígitos apenas, sem máscara: é a grafia que o TJSP aceitou e a que o acervo interno guarda
     * (`Processo::normalizarNumero`). Se a origem exigir a máscara, o `607` dirá — e o custo dessa
     * descoberta é uma chamada, contra o risco permanente de mandar as duas coisas erradas.
     */
    public function params(array $alvo): array
    {
        $grau = (int) ($alvo['grau'] ?? 1);

        return [
            'grau' => in_array($grau, [1, 2], true) ? $grau : 1,
            'numero_processo' => preg_replace('/\D/', '', (string) ($alvo['processo'] ?? '')),
        ];
    }

    /**
     * O `data[0]` já é o processo — não há relação para varrer. Devolver um único registro mantém
     * o contrato do `FonteProcessual` sem fingir que existe uma lista.
     *
     * O registro é `detalhes` ACHATADO com as coleções e o `trt` ao lado: o resto do contrato
     * (`chaveNumeroNoRegistro`, `movimentacoesDe`, `dadosProcessoDe`) fala em campos de UM
     * registro, e obrigá-los a saber do aninhamento espalharia o shape da origem por 3 métodos.
     *
     * `grau` vem do `header.parameters` — a origem ecoa o que foi pedido, e é a única fonte da
     * informação: o número CNJ não carrega grau e o corpo não o repete.
     *
     * Guard contra resposta truncada: um `200` sem o número do processo dentro não é um processo,
     * é lixo. Deixar passar geraria um registro vazio no acervo do cliente.
     *
     * @param  array<string,mixed>  $raw
     * @return list<array<string,mixed>>
     */
    public function registrosDe(array $raw): array
    {
        $data = $raw['data'][0] ?? null;

        if (! is_array($data)) {
            return [];
        }

        $detalhes = is_array($data['detalhes'] ?? null) ? $data['detalhes'] : [];

        if (trim((string) ($detalhes['processo'] ?? '')) === '') {
            return [];
        }

        $grau = $raw['header']['parameters']['grau'] ?? null;

        return [$detalhes + array_filter([
            'itens' => is_array($data['itens'] ?? null) ? $data['itens'] : null,
            'expedientes' => is_array($data['expedientes'] ?? null) ? $data['expedientes'] : null,
            'trt' => $data['trt'] ?? null,
            'grau' => is_numeric($grau) ? (int) $grau : null,
        ], fn ($v) => $v !== null)];
    }

    /**
     * Acrescenta ao mapeamento padrão o que só existe neste endpoint: a CLASSE, que não tem campo
     * próprio e vem prefixada no número (`"ACPCiv 1000100-78..."`), e o assunto PRINCIPAL, que
     * chega numa coleção com flag em vez de um campo escalar.
     *
     * O `grau` sobrescreve o do trait: lá ele é `grausAtendidos()[0]`, um chute fixo que aqui
     * seria sempre 1 — e esta fonte atende os dois graus na mesma chamada.
     *
     * @param  array<string,mixed>  $registro
     * @return array<string,mixed>
     */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = $this->dadosProcessoPadrao($registro);

        $numero = trim((string) ($registro['processo'] ?? ''));
        if (preg_match('/^(\S+)\s+\d/u', $numero, $m) === 1) {
            $dados['classe'] ??= $m[1];
        }

        foreach ((array) ($registro['assuntos'] ?? []) as $assunto) {
            if (is_array($assunto) && ($assunto['assunto_principal'] ?? false)) {
                $dados['assunto'] ??= $assunto['descricao'] ?? null;
                break;
            }
        }

        if (is_numeric($registro['grau'] ?? null)) {
            $dados['grau'] = (int) $registro['grau'];
        }

        return array_filter($dados, fn ($v) => $v !== null);
    }

    /**
     * `itens[]` é a lista de movimentações: `{data, id_documento, titulo}`. O `titulo` é o teor do
     * ato ("Sentença", "Ata da Audiência"...), que é o que o alerta mostra ao usuário.
     *
     * Ordem: a origem não garante nenhuma, e o contrato pede da mais nova para a mais antiga —
     * então ordenamos aqui em vez de confiar. `DataBr::parse` e não `Carbon::parse`: a origem manda
     * `dd/mm/aaaa` e o Carbon lê `03/08/2026` como 8 de março, o que injeta movimentação "nova"
     * no diff e dispara alerta falso.
     *
     * @param  array<string,mixed>  $registro
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array
    {
        $itens = $registro['itens'] ?? null;

        if (! is_array($itens)) {
            return [];
        }

        $saida = [];
        foreach ($itens as $item) {
            if (! is_array($item)) {
                continue;
            }

            $texto = trim((string) ($item['titulo'] ?? ''));
            $bruta = (string) ($item['data'] ?? '');

            // O campo pode vir com hora colada ("01/02/2026 14:30"); `DataBr::parse` só reconhece
            // `dd/mm/aaaa` exato e cairia no Carbon, que troca mês por dia.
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

    /** O PJe nomeia o valor da causa `valor_causa`, com o numérico em `normalizado_valor_causa`. */
    protected function chavesValorAcao(): array
    {
        return ['normalizado_valor_causa', 'valor_causa'];
    }

    /**
     * `expedientes` (44 no smoke) preservado no acervo: intimação com `data_ciencia` é o que
     * dispara prazo, e é dado já pago que o resumo descartaria. `itens` fica de fora de propósito
     * — vira `processo_movimentacoes`, tabela própria; guardá-lo aqui também duplicaria 178
     * linhas dentro do jsonb do processo.
     */
    protected function chavesExtras(): array
    {
        return ['expedientes'];
    }

    /**
     * Resumo do processo para a ficha. `itens` e `expedientes` ficam de fora do bloco: são o dado
     * volumoso, já capturado como movimentação pelo acervo (`processo_movimentacoes`), e duplicá-lo
     * no jsonb do resultado engorda a linha sem acrescentar nada.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    protected function mapearSucesso(array $data): array
    {
        $detalhes = is_array($data['detalhes'] ?? null) ? $data['detalhes'] : [];

        $campos = [
            'processo', 'assuntos', 'orgao_julgador', 'valor_causa',
            'normalizado_valor_causa', 'data_autuacao', 'data_distribuicao',
            'polo_ativo', 'polo_passivo', 'outros_interessados',
            'indeferimento_justica_gratuita',
        ];

        $dados = array_filter(
            array_intersect_key($detalhes, array_flip($campos)),
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );

        // Contagem das movimentações, não as movimentações: elas vivem em
        // `processo_movimentacoes` e repetir 178 linhas no jsonb do resultado só engorda a linha.
        $movimentacoes = is_array($data['itens'] ?? null) ? count($data['itens']) : 0;

        return [
            'identificadores' => array_filter([
                'processo' => $detalhes['processo'] ?? null,
                'orgao_julgador' => $detalhes['orgao_julgador'] ?? null,
                'tribunal' => $data['trt'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => $dados,
            'mensagem' => $dados === []
                ? 'A origem respondeu sem os dados do processo.'
                : sprintf(
                    'Processo localizado na Justiça do Trabalho com %d movimentação(ões) registrada(s).',
                    $movimentacoes,
                ),
        ];
    }
}
