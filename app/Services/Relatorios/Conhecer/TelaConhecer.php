<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Investigacao\ProcessosDaPessoa;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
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

    /**
     * `$previa`: com os tribunais ainda respondendo, mostra o que já saiu, sem PDF e sem resposta final.
     *
     * @return array<string, mixed>
     */
    public function dados(RelatorioPedido $pedido, bool $previa = false): array
    {
        $estado = match (true) {
            $pedido->status === RelatorioPedido::STATUS_PRONTO => 'pronto',
            $pedido->status === RelatorioPedido::STATUS_AGUARDANDO_DADOS => 'nascimento',
            $pedido->aberto() => 'espera',
            default => 'falhou',
        };
        $arquivo = $estado === 'pronto' && $pedido->arquivo_path !== null;
        $nome = (string) (($pedido->dados_identificacao ?? [])['nome'] ?? $pedido->nome_informado ?? '');

        // Dura mais que o intervalo da tela (4 s): várias abas não multiplicam a leitura.
        $espera = $estado === 'espera' ? $this->esperaEmCache($pedido) : null;
        $previa = $previa && ($espera['previa'] ?? false);

        return [
            'id' => $pedido->id,
            'estado' => $estado,
            'produto' => $pedido->rotuloTipo(),
            'pergunta' => $pedido->pergunta(),
            'url' => route('app.relatorios.resultado', ['id' => $pedido->id], false),
            'alvo' => ['nome' => TextoComprovante::nome($nome), 'documento' => $pedido->documentoFormatado(), 'tipo_pessoa' => $pedido->tipo_pessoa],
            'espera' => $espera !== null ? array_diff_key($espera, ['respondidas' => 0]) : null,
            'nascimento' => $estado !== 'nascimento' ? null : [
                'aviso' => empty(($pedido->dados_identificacao ?? [])['nascimento_iso']) ? 'Não encontramos a data de nascimento deste CPF.' : 'A Receita Federal não confirmou a data de nascimento.',
                'url' => route('app.relatorios.dados', ['id' => $pedido->id], false),
            ],
            'falha' => $estado === 'falhou' ? $this->falha($pedido) : null,
            // Pedido antigo ou incompleto não derruba a página: ela oferece o PDF, que já está pronto.
            'resultado' => match (true) {
                $estado === 'pronto' => $this->tentar($pedido, fn () => $this->resultado($pedido)),
                $previa => $this->tentar($pedido, fn () => $this->previa($pedido, $espera)),
                default => null,
            },
            'pdf' => $arquivo ? ['baixar' => route('app.relatorios.baixar', ['id' => $pedido->id], false), 'ver' => route('app.relatorios.visualizar', ['id' => $pedido->id], false)] : null,
            'pdf_expirado' => data_get($pedido->composicao, 'retencao.excluido_em') !== null,
            'devolvido' => $estado === 'pronto' ? PdfConhecer::devolvido($pedido) : null,
        ] + (CarteiraEstudio::permitido() ? ['gaveta_processo' => route('app.relatorios.gaveta-processo', ['id' => $pedido->id], false)] : []);
    }

    public function itemProcesso(RelatorioPedido $pedido, string $chave, ProcessosDaPessoa $leitor): ?array
    {
        if ($pedido->status !== RelatorioPedido::STATUS_PRONTO) {
            if (! $pedido->aberto()) {
                return null;
            }
            $espera = $this->esperaEmCache($pedido);
            if (! $espera['previa']) {
                return null;
            }
            $pedido = $this->pedidoDaPrevia($pedido, $espera);
        }

        return $this->resultado->itemProcesso($pedido, $chave, $leitor);
    }

    /** Os bytes do comprovante de uma fonte do pedido, já sem quem pediu; `null` quando não há o que entregar. */
    public function comprovante(RelatorioPedido $pedido, string $chave): ?string
    {
        if ($pedido->status !== RelatorioPedido::STATUS_PRONTO) {
            return null;
        }
        $lotes = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        $fonte = collect($this->resultado->montar($pedido, $lotes)['fontes'])->firstWhere('chave', $chave);
        $anexo = $fonte !== null ? $this->pdf->anexo($lotes, $fonte, (int) $pedido->user_id) : null;

        return $anexo !== null ? $this->entrega->bytesParaEntrega($anexo['caminho'], $chave) : null;
    }

    /** O resultado só com os tribunais que já responderam. Enquanto falta algum, nada aqui diz "nada consta" sobre processos. */
    private function previa(RelatorioPedido $pedido, array $espera): array
    {
        $r = $this->resultado($this->pedidoDaPrevia($pedido, $espera));
        ['feitas' => $feitas, 'total' => $total] = $espera['tribunais'];

        if (in_array($r['resposta']['codigo'], ['nada', 'falta'], true)) {
            $r['resposta'] = ['codigo' => 'falta', 'rotulo' => 'Ainda Procurando Processos', 'frase' => 'Até agora, nada encontrado. A resposta sai no fim da busca.'] + $r['resposta'];
        }
        $r['partes'] = array_map(fn (array $p) => $p['chave'] === 'processos' && in_array($p['tom'], ['ok', 'sem'], true)
            ? ['tom' => 'sem', 'resposta' => "Procurando, {$feitas} de {$total}"] + $p : $p, $r['partes']);
        // Comprovante e registro só saem com o relatório pronto.
        $r['fontes'] = array_map(fn (array $f) => ['comprovante_url' => null] + $f, $r['fontes']);

        return $r;
    }

    private function pedidoDaPrevia(RelatorioPedido $pedido, array $espera): RelatorioPedido
    {
        $comp = (array) $pedido->composicao;
        $comp['processos'] = array_map(fn (array $lista) => array_values(array_intersect($lista, $espera['respondidas'])), (array) ($comp['processos'] ?? []));

        return (clone $pedido)->forceFill(['composicao' => ['previa' => true] + $comp]);
    }

    private function resultado(RelatorioPedido $pedido): array
    {
        $lotes = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        $r = $this->resultado->montar($pedido, $lotes, gavetaProcesso: CarteiraEstudio::permitido());
        $r['fontes'] = array_map(function (array $f) use ($pedido, $lotes) {
            $prova = $this->pdf->anexo($lotes, $f, (int) $pedido->user_id) !== null;

            return array_diff_key($f, ['comprovante' => 0]) + [
                'visual' => PdfConhecer::visual($f),
                // A mesma conta de `totais`.
                'respondeu' => ResultadoConhecer::respondeu($f) && ResultadoConhecer::respondeu($f['do_alvo']),
                'marca' => DesenhoConhecer::endereco($f['chave']),
                'comprovante_url' => $prova ? route('app.relatorios.comprovante', ['id' => $pedido->id, 'fonte' => $f['chave']], false) : null,
            ];
        }, $r['fontes']);
        $partes = array_column($r['fontes'], 'parte', 'chave');
        $r['achados'] = array_map(function (array $a) use ($pedido, $partes) {
            $fonte = $this->fonteDoAchado($pedido, $a['chave']);

            return $a + ['fonte' => $fonte, 'parte' => ['cadeia' => 'vinculos', 'razao' => 'identidade'][$a['chave']] ?? $partes[$fonte] ?? 'integridade'];
        }, $r['achados']);

        return $r + ['listas' => ResultadoConhecer::listas()];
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

    private function esperaEmCache(RelatorioPedido $pedido): array
    {
        return Cache::remember("relatorio-espera:{$pedido->id}", 5, fn () => $this->espera($pedido));
    }

    /**
     * Quem já respondeu, por pergunta. A pergunta só fica pronta com a última resposta dela, e a cor e o texto são
     * os do próprio resultado.
     *
     * @return array{partes: list<array<string, mixed>>, feitas: int, total: int, tribunais: ?array{feitas: int, total: int}, previa: bool, respondidas: list<string>, demora: bool, chegou: ?array<string, mixed>}
     */
    private function espera(RelatorioPedido $pedido): array
    {
        $pj = $pedido->tipo_pessoa === 'PJ';
        $comp = (array) $pedido->composicao;
        $lotes = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        $etapas = array_flip(array_keys(RelatorioPedido::ETAPAS));
        $atual = $pedido->status === RelatorioPedido::STATUS_FILA ? -1 : ($etapas[$pedido->etapa] ?? 0);
        $uf = (string) (data_get($pedido->dados_identificacao, 'uf') ?: data_get($pedido->ufs, 0, ''));
        // O que a etapa ainda não gravou é o que ela vai pedir.
        $completa = $comp + [
            'principal' => [$uf => isset($comp['principal']) ? [] : $this->composicao->principal($pedido->tipo_pessoa, (bool) data_get($comp, 'opcoes.credito', false))],
            'processos' => isset($comp['processos']) ? [] : [ComposicaoConhecer::BRASIL => $this->composicao->processos($uf, $pedido->tipo_pessoa, (int) $pedido->user_id)],
        ];
        $foraDoAr = array_unique([...(array) ($comp['indisponiveis'] ?? []), ...isset($comp['principal'], $comp['processos']) ? [] : $this->composicao->indisponiveis()]);
        $previsto = (clone $pedido)->forceFill(['composicao' => array_replace($completa, ['indisponiveis' => $foraDoAr])]);
        $etapaDe = array_fill_keys($pj ? ['cadastro'] : ['cadastro_pf', 'participacao_societaria'], RelatorioPedido::ETAPA_IDENTIFICACAO)
            + array_fill_keys(array_merge(...array_values((array) $completa['principal'])), RelatorioPedido::ETAPA_PRINCIPAL)
            + array_fill_keys([...array_merge(...array_values((array) $completa['processos'])), 'busca_processos'], RelatorioPedido::ETAPA_PROCESSOS)
            + array_fill_keys([...ComposicaoConhecer::BASE_LOCAL[$pedido->tipo_pessoa], 'pep_cgu', 'busca_cadeia', 'busca_socios'], RelatorioPedido::ETAPA_MONTAGEM);

        $emCurso = $respondidas = [];
        foreach ($this->tentar($pedido, fn () => $this->trilha->montar($pedido))['etapas'] ?? [] as $etapa) {
            foreach ($etapa['origens'] as $o) {
                $emCurso[$o['chave']] = ($emCurso[$o['chave']] ?? false) || in_array($o['estado'], self::EM_CURSO, true);
                $respondidas[$o['chave']] = max($respondidas[$o['chave']] ?? '', (string) $o['em']);
            }
        }
        $cadastro = isset($lotes['razao_social']);
        // Sem lote, o pedido espera a vez de procurar nos tribunais.
        $procurando = $pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS) !== [];
        $lendo = $feitas = $por = [];
        foreach ($this->tentar($pedido, fn () => $this->resultado->previstas($previsto, $lotes)) ?? [] as $chave => $parte) {
            $etapa = $etapaDe[$chave] ?? ($parte === 'processos' ? RelatorioPedido::ETAPA_PROCESSOS : RelatorioPedido::ETAPA_PRINCIPAL);
            $passou = $etapas[$etapa] < $atual;
            $por[$parte][$chave] = match (true) {
                // O cadastro chega dentro do lote principal: antes disso a resposta dele ainda não é final.
                $chave === 'cadastro' => $passou && ($cadastro || $atual > $etapas[RelatorioPedido::ETAPA_PRINCIPAL]),
                // Na empresa, cargo público é procurado nos sócios, e a busca deles vem por último.
                $etapa === RelatorioPedido::ETAPA_MONTAGEM => isset($comp[$pj && ! in_array($chave, ComposicaoConhecer::BASE_LOCAL['PJ'], true) ? 'listas_socios' : 'listas']),
                isset($emCurso[$chave]) => ! $emCurso[$chave],
                default => $passou,
            };
            $lendo[$parte] = ($lendo[$parte] ?? false) || ($etapas[$etapa] === $atual && ($etapa !== RelatorioPedido::ETAPA_PROCESSOS || $procurando))
                || ($etapa === RelatorioPedido::ETAPA_MONTAGEM && $atual === $etapas[RelatorioPedido::ETAPA_PROCESSOS]) || ($chave === 'cadastro' && $passou);
            if ($por[$parte][$chave]) {
                $feitas[] = $chave;
            }
        }
        if ($pj) {
            $lendo['vinculos'] = $atual >= $etapas[RelatorioPedido::ETAPA_PROCESSOS];
        }

        // Um tribunal só conta quando todos os sistemas dele responderam.
        $porTribunal = [];
        foreach (ResultadoConhecer::nacional($previsto) ? $por['processos'] ?? [] : [] as $chave => $feita) {
            if (($t = ComposicaoConhecer::tribunal($chave)) !== null) {
                $porTribunal[$t] = ($porTribunal[$t] ?? true) && $feita;
            }
        }
        $tribunais = $porTribunal !== [] ? ['feitas' => count(array_filter($porTribunal)), 'total' => count($porTribunal)] : null;

        $r = $feitas !== [] ? $this->tentar($pedido, fn () => $this->resultado->montar($pedido, $lotes)) : null;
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
            $conta = $chave === 'processos' && $tribunais !== null ? $tribunais : ['feitas' => $n, 'total' => count($lista)];
            $partes[] = ['chave' => $chave, 'pergunta' => $pergunta] + $conta + [
                'estado' => $ok ? 'pronta' : ($n > 0 || ($lendo[$chave] ?? false) ? 'lendo' : 'fila'),
                'tom' => $ok ? ($prontas[$chave]['tom'] ?? 'sem') : null, 'resposta' => $ok ? ($prontas[$chave]['resposta'] ?? 'Respondida') : null];
        }

        // O tempo parado à espera da data de nascimento não é demora nossa.
        $desde = empty(($pedido->dados_identificacao ?? [])['nascimento_informado']) ? $pedido->created_at : $pedido->etapa_iniciada_em;
        arsort($respondidas);
        $ultima = collect(array_keys(array_filter($respondidas)))->first(fn (string $c) => in_array($c, $feitas, true));
        $fonte = collect($r['fontes'] ?? [])->firstWhere('chave', $ultima);

        return ['partes' => $partes, 'feitas' => count($feitas), 'total' => array_sum(array_map(count(...), $por)), 'tribunais' => $tribunais,
            'previa' => $tribunais !== null && $atual === $etapas[RelatorioPedido::ETAPA_PROCESSOS] && isset($comp['listas']) && (! $pj || isset($comp['listas_socios'])),
            'respondidas' => $feitas,
            // Os tribunais do Brasil todo levam até uma hora; as outras fontes, minutos.
            'demora' => $desde !== null && $desde->lt(now()->subMinutes($tribunais !== null ? 60 : 15)),
            'chegou' => $fonte === null ? null : ['chave' => $ultima, 'nome' => NomeFonte::curto($ultima), 'rotulo' => $fonte['do_alvo']['rotulo'],
                'visual' => PdfConhecer::visual($fonte), 'marca' => DesenhoConhecer::endereco($ultima)]];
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
