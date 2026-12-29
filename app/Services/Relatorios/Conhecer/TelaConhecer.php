<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Relatorios\TrilhaRelatorio;
use App\Support\NomeFonte;
use App\Support\Pdf\TextoComprovante;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * O que a página do Conhecer mostra: a espera, a falha ou o resultado. Tudo sai do pedido e da trilha dele, e
 * nada do que é só nosso (caminho de arquivo, custo, texto de erro) vai para a tela.
 */
class TelaConhecer
{
    private const EM_CURSO = ['processando', 'espera', 'aguardando_retorno'];

    public function __construct(
        private ResultadoConhecer $resultado,
        private ComposicaoConhecer $composicao,
        private TrilhaRelatorio $trilha,
        private PdfConhecer $pdf,
        private DocumentoSemRequerente $entrega,
    ) {}

    /** @return array<string, mixed> */
    public function dados(RelatorioPedido $pedido): array
    {
        $estado = match (true) {
            $pedido->status === RelatorioPedido::STATUS_PRONTO => 'pronto',
            $pedido->status === RelatorioPedido::STATUS_AGUARDANDO_DADOS => 'nascimento',
            $pedido->aberto() => 'espera',
            default => 'falhou',
        };
        $arquivo = $estado === 'pronto' && $pedido->arquivo_path !== null;
        $nome = (string) (($pedido->dados_identificacao ?? [])['nome'] ?? $pedido->nome_informado ?? '');

        return [
            'id' => $pedido->id,
            'estado' => $estado,
            'produto' => $pedido->rotuloTipo(),
            'pergunta' => $pedido->pergunta(),
            'url' => route('app.relatorios.resultado', ['id' => $pedido->id], false),
            'alvo' => ['nome' => TextoComprovante::nome($nome), 'documento' => $pedido->documentoFormatado(), 'tipo_pessoa' => $pedido->tipo_pessoa],
            'espera' => $estado === 'espera' ? Cache::remember("relatorio-espera:{$pedido->id}", 3, fn () => $this->espera($pedido)) : null,
            'nascimento' => $estado !== 'nascimento' ? null : [
                'aviso' => empty(($pedido->dados_identificacao ?? [])['nascimento_iso']) ? 'Não encontramos a data de nascimento deste CPF.' : 'A Receita Federal não confirmou a data de nascimento.',
                'url' => route('app.relatorios.dados', ['id' => $pedido->id], false),
            ],
            'falha' => $estado === 'falhou' ? $this->falha($pedido) : null,
            // Pedido antigo ou incompleto não derruba a página: ela oferece o PDF, que já está pronto.
            'resultado' => $estado === 'pronto' ? $this->tentar($pedido, fn () => $this->resultado($pedido)) : null,
            'pdf' => $arquivo ? ['baixar' => route('app.relatorios.baixar', ['id' => $pedido->id], false), 'ver' => route('app.relatorios.visualizar', ['id' => $pedido->id], false)] : null,
            'pdf_expirado' => data_get($pedido->composicao, 'retencao.excluido_em') !== null,
            'devolvido' => $estado === 'pronto' ? PdfConhecer::devolvido($pedido) : null,
        ];
    }

    /** Os bytes do comprovante de uma fonte do pedido, já sem quem pediu; `null` quando não há o que entregar. */
    public function comprovante(RelatorioPedido $pedido, string $chave): ?string
    {
        if ($pedido->status !== RelatorioPedido::STATUS_PRONTO) {
            return null;
        }
        $fonte = collect($this->resultado->montar($pedido)['fontes'])->firstWhere('chave', $chave);
        $anexo = $fonte !== null ? $this->pdf->anexo(GerarRelatorioJob::dadosDosLotes($pedido->todosLotes()), $fonte, (int) $pedido->user_id) : null;

        return $anexo !== null ? $this->entrega->bytesParaEntrega($anexo['caminho'], $chave) : null;
    }

    private function resultado(RelatorioPedido $pedido): array
    {
        $r = $this->resultado->montar($pedido);
        $lotes = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        $marcas = [];
        $r['fontes'] = array_map(function (array $f) use ($pedido, $lotes, &$marcas) {
            $prova = $this->pdf->anexo($lotes, $f, (int) $pedido->user_id) !== null;

            return array_diff_key($f, ['comprovante' => 0]) + [
                'visual' => PdfConhecer::visual($f),
                // A mesma conta de `totais`.
                'respondeu' => ResultadoConhecer::respondeu($f) && ResultadoConhecer::respondeu($f['do_alvo']),
                'marca' => self::marca($f['chave'], $marcas),
                'comprovante_url' => $prova ? route('app.relatorios.comprovante', ['id' => $pedido->id, 'fonte' => $f['chave']], false) : null,
            ];
        }, $r['fontes']);
        $partes = array_column($r['fontes'], 'parte', 'chave');
        $r['achados'] = array_map(function (array $a) use ($pedido, $partes) {
            $fonte = $this->fonteDoAchado($pedido, $a['chave']);

            return $a + ['fonte' => $fonte, 'parte' => ['cadeia' => 'vinculos', 'razao' => 'identidade'][$a['chave']] ?? $partes[$fonte] ?? 'integridade'];
        }, $r['achados']);

        return $r + ['marcas' => $marcas, 'listas' => ResultadoConhecer::listas()];
    }

    /** Achado de sócio não traz a fonte na chave: ela é a lista em que o nome dele apareceu. */
    private function fonteDoAchado(RelatorioPedido $pedido, string $chave): ?string
    {
        [$inicio, $i] = explode(':', $chave, 2) + [1 => ''];

        return match ($inicio) {
            'socio' => ResultadoConhecer::listas()[data_get($pedido->composicao, "listas_socios.achados.{$i}.lista")] ?? null,
            'cadastro' => $pedido->tipo_pessoa === 'PJ' ? 'cadastro' : 'cadastro_pf',
            'cadeia', 'razao' => null,
            default => $inicio,
        };
    }

    /** A mesma marca serve a várias fontes: a tela recebe cada desenho uma vez. */
    private static function marca(string $chave, array &$marcas): int
    {
        $desenho = DesenhoConhecer::logo($chave);
        $i = array_search($desenho, $marcas, true);
        if ($i === false) {
            $marcas[] = $desenho;
        }

        return $i === false ? count($marcas) - 1 : $i;
    }

    /**
     * Quem já respondeu, por pergunta. A pergunta só fica pronta com a última resposta dela, e a cor e o texto são
     * os do próprio resultado.
     *
     * @return array{partes: list<array<string, mixed>>, feitas: int, total: int, chegou: ?array<string, mixed>}
     */
    private function espera(RelatorioPedido $pedido): array
    {
        $pj = $pedido->tipo_pessoa === 'PJ';
        $comp = (array) $pedido->composicao;
        $etapas = array_flip(array_keys(RelatorioPedido::ETAPAS));
        $atual = $pedido->status === RelatorioPedido::STATUS_FILA ? -1 : ($etapas[$pedido->etapa] ?? 0);
        $previsto = [
            RelatorioPedido::ETAPA_IDENTIFICACAO => [$pj ? 'cadastro' : 'cadastro_pf', ...($pj ? [] : ['participacao_societaria'])],
            RelatorioPedido::ETAPA_PRINCIPAL => isset($comp['principal']) ? array_merge(...array_values($comp['principal']))
                : $this->composicao->principal($pedido->tipo_pessoa, (bool) data_get($comp, 'opcoes.credito', false)),
            RelatorioPedido::ETAPA_PROCESSOS => isset($comp['processos']) ? array_merge(...array_values($comp['processos']))
                : $this->composicao->processos(data_get($pedido->ufs, 0), $pedido->tipo_pessoa),
            RelatorioPedido::ETAPA_MONTAGEM => [...ComposicaoConhecer::BASE_LOCAL[$pedido->tipo_pessoa], ...($pj ? ['pep_cgu'] : [])],
        ];

        $emCurso = $respondidas = [];
        foreach ($this->tentar($pedido, fn () => $this->trilha->montar($pedido))['etapas'] ?? [] as $etapa) {
            foreach ($etapa['origens'] as $o) {
                $emCurso[$o['chave']] = ($emCurso[$o['chave']] ?? false) || in_array($o['estado'], self::EM_CURSO, true);
                $respondidas[$o['chave']] = max($respondidas[$o['chave']] ?? '', (string) $o['em']);
            }
        }
        $cadastro = $pj && $atual > 0 && isset(GerarRelatorioJob::dadosDosLotes($pedido->todosLotes())['razao_social']);
        $lendo = $feitas = $por = [];
        foreach ($previsto as $etapa => $chaves) {
            foreach (array_unique($chaves) as $chave) {
                $parte = $this->composicao->parteDe($chave);
                $passou = $etapas[$etapa] < $atual;
                $por[$parte][$chave] = match (true) {
                    // O cadastro chega dentro do lote principal: antes disso a resposta dele ainda não é final.
                    $chave === 'cadastro' => $passou && ($cadastro || $atual > $etapas[RelatorioPedido::ETAPA_PRINCIPAL]),
                    // Na empresa, cargo público é procurado nos sócios, e a busca deles vem por último.
                    $etapa === RelatorioPedido::ETAPA_MONTAGEM => isset($comp[$pj && $chave === 'pep_cgu' ? 'listas_socios' : 'listas']),
                    isset($emCurso[$chave]) => ! $emCurso[$chave],
                    default => $passou,
                };
                $lendo[$parte] = ($lendo[$parte] ?? false) || $etapas[$etapa] === $atual || ($chave === 'cadastro' && $passou);
                if ($por[$parte][$chave]) {
                    $feitas[] = $chave;
                }
            }
        }
        if ($pj) {
            $lendo['vinculos'] = $atual === $etapas[RelatorioPedido::ETAPA_MONTAGEM];
        }

        $r = $feitas !== [] ? $this->tentar($pedido, fn () => $this->resultado->montar($pedido)) : null;
        $prontas = array_column($r['partes'] ?? [], null, 'chave');
        $partes = [];
        foreach (ResultadoConhecer::PERGUNTAS[$pedido->tipo_pessoa] as $chave => $pergunta) {
            $lista = $por[$chave] ?? [];
            $n = count(array_filter($lista));
            $ok = match (true) {
                // A empresa espera a busca dos sócios; pergunta sem fonte alguma não segura a espera.
                $chave === 'vinculos' && $pj => isset($comp['cadeia'], $comp['listas_socios']),
                $chave === 'integridade' && $pj => $n === count($lista) && isset($comp['listas_socios']),
                default => $n === count($lista) && ($lista !== [] || $atual >= $etapas[RelatorioPedido::ETAPA_PROCESSOS]),
            };
            $partes[] = ['chave' => $chave, 'pergunta' => $pergunta, 'feitas' => $n, 'total' => count($lista),
                'estado' => $ok ? 'pronta' : ($n > 0 || ($lendo[$chave] ?? false) ? 'lendo' : 'fila'),
                'tom' => $ok ? ($prontas[$chave]['tom'] ?? 'sem') : null, 'resposta' => $ok ? ($prontas[$chave]['resposta'] ?? 'Respondida') : null];
        }

        arsort($respondidas);
        $ultima = collect(array_keys(array_filter($respondidas)))->first(fn (string $c) => in_array($c, $feitas, true));
        $fonte = collect($r['fontes'] ?? [])->firstWhere('chave', $ultima);

        return ['partes' => $partes, 'feitas' => count($feitas), 'total' => array_sum(array_map(count(...), $por)),
            'chegou' => $fonte === null ? null : ['chave' => $ultima, 'nome' => NomeFonte::curto($ultima), 'rotulo' => $fonte['do_alvo']['rotulo'],
                'visual' => PdfConhecer::visual($fonte), 'marca' => DesenhoConhecer::logo($ultima)]];
    }

    /** @return array{motivo: string, devolvido: ?string, isento: bool} */
    private function falha(RelatorioPedido $pedido): array
    {
        return [
            // O texto gravado no pedido é de trabalho: só o motivo que ajuda quem pediu é dito.
            'motivo' => str_contains((string) $pedido->erro, 'não devolveu este CNPJ')
                ? 'A Receita Federal não encontrou este CNPJ. Confira o número.' : 'Não conseguimos montar este relatório.',
            'devolvido' => $pedido->estornado_em !== null && ! $pedido->isento() ? TextoComprovante::reais($pedido->preco_cobrado) : null,
            'isento' => $pedido->isento() || (float) $pedido->preco_cobrado <= 0,
        ];
    }

    private function tentar(RelatorioPedido $pedido, \Closure $ler): ?array
    {
        try {
            return $ler();
        } catch (\Throwable $e) {
            Log::warning('relatorio: tela do Conhecer sem parte dos dados', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);

            return null;
        }
    }
}
