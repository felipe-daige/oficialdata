<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Support\DataBr;

/**
 * DataJud (CNJ) — o HISTÓRICO completo de um processo, por número.
 *
 * ## O buraco que ela tapa
 *
 * 🔴 **A consulta pública do PJe corta os movimentos em 15 e não pagina o resto** (medido em
 * 2026-09-02 em 6 processos do TJMG: 43, 156, 99, 106, 71 e 16 declarados — todos exibiram 15).
 * O e-SAJ entrega a trilha inteira; o PJe, não. Esta fonte fecha a diferença: no
 * `1260282-31.1999.8.13.0024` ela devolve **699 movimentos** (2002→2026), unindo as 17 peças do
 * processo — 1º grau, apelação, embargos, REsp, RExt e agravos.
 *
 * ## 🔴 NÃO é `FonteProcessual`, e isso é a decisão central desta classe
 *
 * Ela implementa `Fonte` e mais nada. O `TribunalRouter` só enxerga `FonteProcessual`, então **o
 * monitoramento nunca a escolhe** — e é exatamente o que se quer: a base do CNJ tem 2 a 4 semanas
 * de atraso (medido: 16 dias no melhor caso do TJMG, 40 noutro, **170 dias** no TJSP). Alertar em
 * cima disso avisaria o cliente três semanas depois do ato. Quem alerta é o e-SAJ/PJe, ao vivo;
 * esta aqui completa a história por trás.
 *
 * Se um dia alguém a fizer `FonteProcessual` para "aumentar a cobertura", terá transformado o
 * produto de monitoramento num relatório atrasado sem que nenhum teste reclame. É o motivo deste
 * parágrafo existir.
 *
 * ## Onde ela ganha e onde não vale a pena
 *
 * | tribunal | fonte ao vivo | DataJud |
 * |---|---|---|
 * | TJMG (PJe) | 15 movimentos (janela) | **699**, 16 dias de atraso |
 * | TJSP (e-SAJ) | 105 movimentos, ao vivo | 98, **170 dias** de atraso |
 *
 * Em tribunal de e-SAJ ela não acrescenta: a fonte ao vivo já entrega mais e mais novo. O ganho
 * está na família PJe, onde a origem corta a trilha.
 *
 * ⚠️ **Só por NÚMERO.** O documento do DataJud não tem polo, parte, CPF/CNPJ nem advogado — não
 * serve para descobrir processo de alguém. Quem descobre é o e-SAJ e o PJe.
 */
class DataJudHistoricoFonte implements Fonte, FonteAutoDescrita, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'datajud_historico';
    }

    public function provider(): string
    {
        return 'datajud';
    }

    public function slug(): string
    {
        return 'datajud/processo';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return ['processos'];
    }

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

    /** API pública do CNJ: sem token pago, sem captcha, sem proxy. Não há fatura do outro lado. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function grupoDaVitrine(): string
    {
        return 'processual';
    }

    public function siglaCurta(): string
    {
        return 'CNJ-HIST';
    }

    public function origemPorExtenso(): string
    {
        return 'A base processual do Conselho Nacional de Justiça (DataJud)';
    }

    /**
     * Pronta quando há chave configurada E a fonte foi liberada.
     *
     * ⚠️ A chave pública do CNJ **rotaciona** — a anterior foi revogada e passou a devolver
     * `unable to find apikey`. Sem chave a fonte não consulta: melhor indisponível que uma
     * sequência de 401 apresentada ao cliente como "nada consta".
     */
    public function pronta(): bool
    {
        return trim((string) config('consultas.providers.datajud.api_key')) !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return strlen((string) ($this->params($alvo)['processo'] ?? '')) === 20;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O histórico do CNJ é endereçado pelo NÚMERO do processo (20 dígitos), não pela parte.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                'mensagem' => 'O CNJ não tem este processo. ⚠️ A base tem 2 a 4 semanas de atraso — processo recente pode ainda não ter entrado.',
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco(['status' => 'INDISPONIVEL', 'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([])]);
        }

        if ($status !== 'sucesso') {
            return [];
        }

        $registro = $raw['data'][0]['processos'][0] ?? [];
        $movs = $this->movimentacoesDe($registro);
        $defasagem = $registro['defasagem_dias'] ?? null;

        return $this->bloco([
            'status' => $movs === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $movs === [],
            'total_registros' => count($movs),
            'registros' => [array_filter([
                'processo' => (string) ($registro['numero_processo'] ?? ''),
                'classe' => (string) ($registro['classe'] ?? ''),
                'assunto' => (string) ($registro['assunto'] ?? ''),
                'orgao_julgador' => (string) ($registro['orgao_julgador'] ?? ''),
                'distribuicao' => (string) ($registro['data_distribuicao'] ?? ''),
                // As peças que formaram a trilha: é o que explica 699 movimentos num processo cuja
                // tela do tribunal mostra 15.
                'pecas' => (string) ($registro['total_pecas'] ?? ''),
                'total_movimentacoes' => (string) count($movs),
                'atualizado_ate' => (string) ($registro['atualizado_ate'] ?? ''),
            ], fn (string $v) => $v !== '')],
            /*
             * 🔴 O atraso vai na MENSAGEM, não só num campo. É o que impede a tela de apresentar
             * uma trilha de semanas atrás como se fosse de hoje — e a conclusão errada que se tira
             * disso ("nada aconteceu desde então") é justamente o oposto do que o produto vende.
             */
            'mensagem' => $this->mensagem(count($movs), is_int($defasagem) ? $defasagem : null),
        ]);
    }

    /**
     * Movimentos já vêm normalizados do provider (`data` + `texto`), unidos entre as peças.
     *
     * @param  array<string, mixed>  $registro
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array
    {
        $saida = [];

        foreach ((array) ($registro['movimentacoes'] ?? []) as $movimento) {
            if (! is_array($movimento)) {
                continue;
            }

            $data = DataBr::parse((string) ($movimento['data'] ?? ''));
            $texto = trim((string) ($movimento['texto'] ?? ''));

            if ($data === null || $texto === '') {
                continue;
            }

            $saida[] = ['data' => $data->toDateString(), 'texto' => $texto];
        }

        return $saida;
    }

    private function mensagem(int $total, ?int $defasagemDias): string
    {
        if ($total === 0) {
            return 'Nenhuma movimentação no histórico do CNJ para este processo.';
        }

        $frase = sprintf('%d movimentação(ões) no histórico oficial do CNJ.', $total);

        return $defasagemDias === null
            ? $frase
            : $frase.sprintf(' ⚠️ Base atualizada há %d dia(s) — para o que aconteceu depois, veja a consulta ao vivo do tribunal.', $defasagemDias);
    }

    /** @return array<string, string> */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'classe' => 'Classe',
            'assunto' => 'Assunto',
            'orgao_julgador' => 'Órgão julgador',
            'distribuicao' => 'Distribuição',
            'pecas' => 'Peças reunidas',
            'total_movimentacoes' => 'Movimentações',
            'atualizado_ate' => 'Base do CNJ até',
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
