<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Support\Egresso\Egresso;

/**
 * Base das consultas processuais sobre a **API pública do PJe da Justiça do Trabalho**.
 *
 * Contrato e medições: `docs/produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md`.
 * O fluxo de três saltos e as armadilhas estão em
 * {@see \App\Services\Consultas\Providers\PjeConsultaApiProvider}.
 *
 * ## O que esta família abre
 *
 * **22 TRTs, 1º e 2º grau no mesmo host** — 44 pares tribunal+grau, contra os 20 que o produto
 * inteiro tinha antes. Até 2026-09-02 a Justiça do Trabalho era UM tribunal (TRT2) por uma fonte
 * PAGA (`trt_processos`, InfoSimples, R$ 1,00, só por número). Os outros 23 não tinham nada.
 *
 * ## 🔴 Só por NÚMERO — e isso é medido, não presumido
 *
 * `aceitaBuscaPorDocumento()` é `false` em toda a família. O endpoint existe
 * (`/processos/consultaterceiros`, com `cpfParte`, `cnpjParte`, `nomeParte` e `oabAdvProcesso`),
 * mas devolve `400 SJT-004 "Token de autenticação não informado"` sem login, e a rota do SPA tem
 * `canActivate`. Descoberta por CPF/CNPJ na Justiça do Trabalho continua sendo o DJEN.
 *
 * ⚠️ Isso a torna fonte de MONITORAMENTO, não de prospecção — `VigilanciaPartes` não a escolhe,
 * porque `cobreDestinoPorDocumento()` filtra por essa mesma pergunta.
 *
 * ## O que ela entrega a mais que a fonte paga que existia
 *
 * | | `trt_processos` (R$ 1,00) | esta família (R$ 0,015) |
 * |---|---|---|
 * | tribunais | 1 (TRT2) | **22**, nos dois graus |
 * | movimentos | — | **a trilha inteira** (215 no TRT24, 151 no TRT15) |
 * | partes | — | os dois polos com advogados e o CPF/CNPJ da parte |
 * | prazo | — | `expedientes[]` com `dataCriacao` **e** `dataCiencia` |
 *
 * 🔴 **Não corta em 15 movimentos.** O teto de 15 era do PJe LEGADO, lido por navegador
 * e retirado do projeto em 2026-09-14. Este é outro software e outra porta.
 *
 * ## O custo, e por que ele não é R$ 0,00
 *
 * Um token de 2Captcha **por processo** — o `captchaToken` não reusa entre processos, medido.
 * É a segunda família de robô próprio que sai do nosso caixa, depois da `trf6_eproc_processos`.
 */
abstract class PjeConsultaApiProcessosFonteBase implements Fonte, FonteAutoDescrita, FonteProcessual, FonteSemComprovanteDaOrigem
{
    use ProcessosDeRelacaoSimples {
        dadosProcessoDe as private dadosProcessoDeRelacaoSimples;
    }

    /** Chave do tribunal em `consultas.providers.pje_consulta_api.portais` (ex.: `trt2`). */
    abstract protected function tribunal(): string;

    /** Região por extenso, sem a sigla: `da 2ª Região (São Paulo)`. */
    abstract protected function regiaoPorExtenso(): string;

    /** `1` ou `2`. Os dois graus moram no MESMO host — quem separa é o `X-Grau-Instancia`. */
    abstract protected function grau(): int;

    public function provider(): string
    {
        return 'pje_consulta_api';
    }

    public function slug(): string
    {
        return sprintf(
            'pje-consulta-api/%s/%s',
            $this->tribunal(),
            $this->grau() === 2 ? 'segundo-grau' : 'primeiro-grau',
        );
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    /** Pesquisa de acervo, não emissão — o grupo que carrega o chip "Não é certidão". */
    public function grupoDaVitrine(): string
    {
        return 'processual';
    }

    /** `TRT2-1` / `TRT2-2`. Deriva do par que a fonte declara — não há lista a manter. */
    public function siglaCurta(): string
    {
        return strtoupper($this->tribunal()).'-'.$this->grau();
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional do Trabalho '.$this->regiaoPorExtenso()
            .' ('.strtoupper($this->tribunal()).' — '.$this->grau().'º grau)';
    }

    /**
     * Só o número, e é o contrato inteiro desta origem.
     *
     * `documento` NÃO entra: mandá-lo não devolveria "nada consta", devolveria a mesma ficha
     * ignorando o campo — e a varredura por parte acharia que consultou.
     */
    public function params(array $alvo): array
    {
        return array_filter([
            'processo' => preg_replace('/\D/', '', (string) ($alvo['processo'] ?? '')),
        ], fn ($v) => $v !== '' && $v !== null);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Um token de 2Captcha por processo, do nosso caixa.
     *
     * Declarar `0.0` aqui faria `VigilanciaPartes::fonteComEscadaPropria()` precificar como se
     * fosse grátis — ela trata robô próprio como custo zero por padrão.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.pje_consulta_api.custo_captcha', 0.015);
    }

    /**
     * Pronta quando o portal está configurado, a chave foi liberada E a saída residencial existe.
     *
     * 🔴 A terceira trava não é zelo: sem IP residencial a origem devolve `403` de 919 bytes em
     * TODO caminho, de qualquer IP de datacenter. Com `RPA_PROXY_RESIDENCIAL_ATIVO=false` esta
     * família inteira responde `retry` — e uma fonte que só sabe dar `retry` não pode estar no
     * roteador dizendo que cobre o tribunal.
     */
    public function pronta(): bool
    {
        $portal = config('consultas.providers.pje_consulta_api.portais.'.$this->tribunal());

        return is_array($portal)
            && (string) ($portal['url'] ?? '') !== ''
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ($this->params($alvo)['processo'] ?? '') !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta ao PJe da Justiça do Trabalho precisa do número do processo.';
    }

    public function aceitaNumeroProcesso(): bool
    {
        return true;
    }

    /**
     * 🔴 `false`, e é MEDIDO.
     *
     * `/processos/consultaterceiros` aceita `cpfParte`/`cnpjParte`/`oabAdvProcesso` e devolve
     * `400 SJT-004` sem login; a rota do SPA tem `canActivate`. Declarar `true` faria a
     * `VarreduraProcessos` agrupar por parte e queimar um captcha por grupo sem trazer processo
     * nenhum — exatamente o defeito que a nota do `FonteProcessual` descreve para o `trt_processos`.
     */
    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }

    public function chaveParamProcesso(): string
    {
        return 'processo';
    }

    public function chaveNumeroNoRegistro(): string
    {
        return 'numero_processo';
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    protected function chavesExtras(): array
    {
        return [
            'assuntos', 'orgao_julgador', 'situacao', 'segredo_justica', 'justica_gratuita',
            // O `id` interno do tribunal, que endereça a ficha. Guardado porque uma reconsulta com
            // ele pula o salto de `dadosbasicos`.
            'id_origem',
            'polo_ativo', 'polo_passivo', 'polo_outros',
            'documentos',
            // 🔴 A matéria-prima de PRAZO, que só esta família entrega estruturada. `ciencia_em` é
            // de onde o prazo corre — `criado_em` não é (CPC 224 §2º).
            'expedientes',
        ];
    }

    /**
     * Igual ao caso comum, com DUAS correções que esta origem exige.
     *
     * 1. `distribuicao_em`: `ProcessosDeRelacaoSimples::primeiraData()` só reconhece `dd/mm/aaaa`,
     *    e aqui a origem manda ISO. Sem esta linha o campo nasceria `null` numa ficha que tem a
     *    data — some em silêncio, que é o pior jeito de faltar.
     * 2. `grau`: o comum usa `grausAtendidos()[0]`, e aqui o grau veio do CABEÇALHO da chamada e
     *    está gravado no registro. Ler do registro é ler o que a origem respondeu, não o que a
     *    classe declarou.
     *
     * @param  array<string, mixed>  $registro
     * @return array<string, mixed>
     */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = $this->dadosProcessoDeRelacaoSimples($registro);

        $distribuicao = (string) ($registro['data_distribuicao'] ?? '');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $distribuicao) === 1) {
            $dados['distribuicao_em'] = $distribuicao.' 00:00:00';
        }

        if (($grau = (int) ($registro['grau'] ?? 0)) > 0) {
            $dados['grau'] = $grau;
        }

        return $dados;
    }

    /**
     * As movimentações já vêm no shape final do parser — aqui só se garante o contrato.
     *
     * A origem entrega ISO e da mais nova para a mais antiga, então não há o `DataBr::parse` que
     * as outras processuais precisam. O que se faz é descartar linha sem data ou sem texto: uma
     * movimentação sem data viraria "hoje" no diff e alerta falso num produto de prazo.
     *
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array
    {
        $linhas = $registro['movimentacoes'] ?? [];

        if (! is_array($linhas)) {
            return [];
        }

        $saida = [];

        foreach ($linhas as $linha) {
            if (! is_array($linha)) {
                continue;
            }

            $data = trim((string) ($linha['data'] ?? ''));
            $texto = trim((string) ($linha['texto'] ?? ''));

            if ($texto === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1) {
                continue;
            }

            $saida[] = ['data' => $data, 'texto' => $texto];
        }

        return $saida;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                // Descritivo: não constar NESTE tribunal e NESTE grau não afirma ausência de
                // processo trabalhista no país — a cobertura é de um par tribunal+grau por fonte.
                'mensagem' => 'Este processo não consta no acervo consultado deste Tribunal Regional do Trabalho.',
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        if ($status !== 'sucesso') {
            // retry/fatal ficam na trilha `_fontes_erro` do job, como nas demais processuais.
            return [];
        }

        $registros = $this->registrosDe($raw);
        $total = (int) (($raw['data'][0]['total_encontrado'] ?? null) ?? count($registros));

        return $this->bloco([
            'status' => $registros === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $registros === [],
            'total_registros' => $total,
            'registros' => array_map(fn (array $r) => $this->linha($r), $registros),
            'mensagem' => $registros === []
                ? 'Este processo não consta no acervo consultado.'
                : 'Processo localizado.',
            'consultado_em' => now()->toIso8601String(),
        ]);
    }

    /**
     * Uma linha do comprovante.
     *
     * @param  array<string, mixed>  $registro
     * @return array<string, string>
     */
    private function linha(array $registro): array
    {
        $movimentacoes = $this->movimentacoesDe($registro);
        $ultima = $movimentacoes[0] ?? null;

        return array_filter([
            'processo' => (string) ($registro['numero_processo'] ?? ''),
            'classe' => (string) ($registro['classe'] ?? ''),
            'assunto' => (string) ($registro['assunto'] ?? ''),
            'orgao_julgador' => (string) ($registro['orgao_julgador'] ?? ''),
            'situacao' => (string) ($registro['situacao'] ?? ''),
            'distribuicao' => (string) ($registro['data_distribuicao'] ?? ''),
            'valor_acao' => isset($registro['valor_acao'])
                ? 'R$ '.number_format((float) $registro['valor_acao'], 2, ',', '.')
                : '',
            'partes' => sprintf(
                '%d no polo ativo, %d no passivo',
                count((array) ($registro['polo_ativo'] ?? [])),
                count((array) ($registro['polo_passivo'] ?? [])),
            ),
            'ultima_movimentacao' => $ultima === null
                ? ''
                : $ultima['data'].' — '.mb_strimwidth($ultima['texto'], 0, 180, '…'),
            /*
             * Número seco, SEM o "de N" que o PJe legado imprimia.
             *
             * 🔴 Lá a origem corta em 15 e declara o total; aqui ela entrega a trilha inteira, e
             * escrever "215 de 215" sugeriria um corte que não existe. A convenção do produto é a
             * ausência de declaração de janela quando a captura é completa.
             */
            'total_movimentacoes' => (string) count($movimentacoes),
        ], fn (string $v) => $v !== '');
    }

    /**
     * A origem não emite documento — responde JSON. O comprovante é nosso, com estas colunas.
     *
     * ⚠️ Coluna nova aqui exige rótulo: chave sem rótulo é descartada em silêncio pelo presenter.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'classe' => 'Classe',
            'assunto' => 'Assunto',
            'orgao_julgador' => 'Órgão julgador',
            'situacao' => 'Situação',
            'distribuicao' => 'Distribuição',
            'valor_acao' => 'Valor da causa',
            'partes' => 'Partes',
            'ultima_movimentacao' => 'Última movimentação',
            'total_movimentacoes' => 'Movimentações',
        ];
    }

    /** @param array<string, mixed> $dados */
    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
