<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\FonteRegistry;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A última etapa: lê os lotes do pedido, aplica o semáforo, escreve a leitura e gera o PDF.
 *
 * Tudo aqui é leitura do que o motor já gravou — nenhuma chamada a origem. O PDF guarda a
 * PROVENIÊNCIA de cada dado (fonte, data, comprovante) e separa o que é registro oficial do que é
 * indício de base privada.
 */
class MontarRelatorio
{
    /** Processos mostrados por tribunal quando a relação é grande: os mais recentes + os de maior valor. */
    private const PROCESSOS_RECENTES = 20;

    private const PROCESSOS_MAIOR_VALOR = 10;

    public function __construct(
        private LeitorResultados $leitor,
        private Semaforo $semaforo,
        private LeituraRelatorio $leitura,
        private FonteRegistry $registry,
    ) {}

    public function gerar(RelatorioPedido $pedido): void
    {
        $dados = $this->dados($pedido);

        $pdf = PdfReport::render('reports.relatorio.essencial', $dados)->output();

        $nome = Str::slug('relatorio-'.($dados['alvo']['nome'] ?: $pedido->documento).'-'.$pedido->id).'-'.now()->format('Ymd-His');
        $path = "arquivos/{$pedido->user_id}/{$nome}.pdf";
        Storage::disk('local')->put($path, $pdf);

        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => $dados['semaforo']['cor'],
            'achados' => $dados['achados'],
            'leitura_ia' => $dados['leitura']['texto'],
            'arquivo_path' => $path,
            'hash_doc' => $dados['hash'],
            'paginas' => preg_match_all('#/Type\s*/Page[^s]#', $pdf) ?: null,
            'concluido_em' => now(),
            'erro' => null,
        ]);

        Log::info('relatorio: pronto', ['pedido' => $pedido->id, 'semaforo' => $dados['semaforo']['cor'], 'path' => $path]);
    }

    /** O payload completo do PDF. Público para teste e para pré-visualização. */
    public function dados(RelatorioPedido $pedido): array
    {
        $resultados = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes(), $pedido);
        $comp = (array) ($pedido->composicao ?? []);
        $ident = (array) ($pedido->dados_identificacao ?? []);
        $pf = $pedido->tipo_pessoa === 'PF';

        // Uma linha por fonte pedida, na ordem em que o relatório as apresenta.
        $linhas = [];
        foreach ($this->fontesDoPedido($pedido) as $chave => $uf) {
            $situacao = $this->leitor->situacao($resultados, $chave);
            $linhas[$chave] = [
                'chave' => $chave,
                'rotulo' => NomeFonte::de($chave),
                'uf' => $uf,
                'grupo' => $this->leitor->grupoDe($chave),
                'situacao' => $situacao,
                'status_texto' => $this->leitor->statusTexto($resultados, $chave),
                'bloco' => $this->leitor->bloco($resultados, $chave) ?? [],
                'comprovante' => $this->leitor->comprovante($resultados, $chave) !== null,
                'motivo_exclusao' => $this->motivoExclusao($resultados, $chave),
                'em' => $this->leitor->metaDe($resultados, $chave)['em'] ?? null,
            ];
        }

        // Protesto com datas respondeu: ele substitui o resumo (mesmos títulos, com data). Sem isto o
        // PDF mostraria o mesmo protesto duas vezes e o semáforo contaria dois gatilhos.
        if (isset($linhas['protestos'], $linhas['protestos_resumo'])
            && $linhas['protestos']['situacao'] !== LeitorResultados::NAO_RESPONDEU) {
            unset($linhas['protestos_resumo']);
        }

        // Situação cadastral entra no semáforo como item próprio (§6: inapta/baixada/óbito = vermelho).
        $itensSemaforo = array_values($linhas);
        $situacaoCadastral = (string) ($ident['situacao'] ?? $resultados['situacao_cadastral'] ?? '');
        if ($this->leitor->situacaoCadastralIrregular($situacaoCadastral) || ! empty($ident['falecido'])) {
            $itensSemaforo[] = [
                'chave' => $pf ? 'cadastro_pf' : 'cadastro',
                'rotulo' => ! empty($ident['falecido']) ? 'óbito registrado na Receita' : mb_strtolower($situacaoCadastral),
                'grupo' => 'cadastral',
                'situacao' => LeitorResultados::POSITIVA,
            ];
        }

        $semaforo = $this->semaforo->avaliar($itensSemaforo);
        $paginacao = (array) ($comp['paginacao'] ?? []);

        $processos = [];
        foreach ($linhas as $chave => $linha) {
            if ($linha['grupo'] !== 'processos') {
                continue;
            }
            $processos[] = $this->blocoProcessos($linha, $resultados, $paginacao);
        }

        $nome = (string) ($ident['nome'] ?? $resultados['razao_social'] ?? $pedido->nome_informado ?? '');
        $porGrupo = fn (array $grupos) => array_values(array_filter($linhas, fn ($l) => in_array($l['grupo'], $grupos, true)));

        $naoResponderam = array_values(array_filter($linhas, fn ($l) => $l['situacao'] === LeitorResultados::NAO_RESPONDEU && $l['grupo'] !== 'privada'));
        $naoConsultadas = array_values(array_filter($linhas, fn ($l) => $l['situacao'] === LeitorResultados::NAO_CONSULTADA));
        foreach ((array) ($comp['indisponiveis'] ?? []) as $chave) {
            $naoConsultadas[] = ['chave' => $chave, 'rotulo' => NomeFonte::de($chave), 'motivo_exclusao' => 'Fonte fora do ar ou pausada na origem no momento do pedido.', 'uf' => null];
        }

        $achados = array_slice(array_column($semaforo['gatilhos'], 'texto'), 0, 5);
        if ($achados === []) {
            $respondidas = count(array_filter($linhas, fn ($l) => in_array($l['situacao'], [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA, LeitorResultados::INDETERMINADA], true)));
            $achados = ["Nenhum apontamento nas {$respondidas} fontes oficiais que responderam."];
        }

        $hash = PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento);

        $dados = [
            'pedido' => $pedido,
            'alvo' => [
                'nome' => $nome,
                'documento' => Documento::formatar($pedido->documento) ?? $pedido->documento,
                'tipo_pessoa' => $pedido->tipo_pessoa,
                'ufs' => (array) $pedido->ufs,
                'finalidade' => $pedido->finalidade,
            ],
            'semaforo' => $semaforo + ['rotulo' => Semaforo::rotulo($semaforo['cor']), 'hex' => Semaforo::hex($semaforo['cor'])],
            'achados' => $achados,
            'identificacao' => $pf ? $this->identificacaoPf($resultados, $ident) : $this->identificacaoPj($resultados),
            'vinculos' => $pf ? $this->vinculosPf($resultados) : $this->vinculosPj($resultados),
            'certidoes' => $porGrupo(['fiscal', 'trabalhista', 'judicial_federal', 'tj_civel', 'tj_criminal', 'tj_falencia']),
            'processos' => $processos,
            'dividas' => $porGrupo(['divida', 'protesto']),
            'sancoes' => $porGrupo(['sancao']),
            'privada' => $pf ? $this->privada($resultados) : null,
            'nao_responderam' => $naoResponderam,
            'nao_consultadas' => $naoConsultadas,
            'ufs_sem_cobertura' => (array) ($comp['ufs_sem_cobertura'] ?? []),
            'totais' => [
                'consultadas' => count(array_filter($linhas, fn ($l) => $l['situacao'] !== LeitorResultados::NAO_CONSULTADA)),
                'nao_responderam' => count($naoResponderam),
            ],
            'emitidoEm' => \App\Support\HoraBr::agora(),
            'hash' => $hash,
            'rotuloPrivada' => (string) config('relatorios.rotulo_base_privada', 'Base privada · indício'),
        ];

        $dados['leitura'] = $this->leitura->escrever($this->fatosParaLeitura($dados));

        return $dados;
    }

    /** O recorte que a IA lê: sem bloco cru, sem endereço, só o que o relatório afirma. */
    public function fatosParaLeitura(array $dados): array
    {
        $resumo = fn (array $linhas) => array_map(fn ($l) => [
            'fonte' => $l['rotulo'], 'uf' => $l['uf'], 'resultado' => $l['situacao'], 'status' => $l['status_texto'],
        ], $linhas);

        return [
            'alvo' => ['nome' => $dados['alvo']['nome'], 'tipo' => $dados['alvo']['tipo_pessoa'] === 'PF' ? 'pessoa física' : 'empresa', 'ufs' => $dados['alvo']['ufs']],
            'semaforo' => ['cor' => $dados['semaforo']['cor'], 'rotulo' => $dados['semaforo']['rotulo'], 'gatilhos' => array_map(fn ($g) => ['texto' => $g['texto']], $dados['semaforo']['gatilhos'])],
            'certidoes' => $resumo($dados['certidoes']),
            'processos' => array_map(fn ($p) => ['tribunal' => $p['rotulo'], 'total' => $p['total'], 'aviso' => $p['aviso']], $dados['processos']),
            'dividas' => $resumo($dados['dividas']),
            'sancoes' => $resumo($dados['sancoes']),
            'totais' => $dados['totais'],
        ];
    }

    /**
     * Toda fonte que o pedido pediu, com a UF do lote em que rodou.
     *
     * @return array<string, ?string>
     */
    private function fontesDoPedido(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $saida = [];

        foreach (['principal', 'processos'] as $etapa) {
            foreach ((array) ($comp[$etapa] ?? []) as $uf => $fontes) {
                foreach ((array) $fontes as $chave) {
                    $saida[(string) $chave] ??= (string) $uf ?: null;
                }
            }
        }

        if ($pedido->tipo_pessoa === 'PF') {
            $saida = ['investigativa_cpf' => null, 'participacao_societaria' => null] + $saida;
        }

        return $saida;
    }

    private function motivoExclusao(array $dados, string $chave): ?string
    {
        foreach ([$chave, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null] as $k) {
            if ($k !== null && isset($dados['_fontes_excluidas'][$k])) {
                return (string) ($dados['_fontes_excluidas'][$k]['detalhe'] ?? 'Não se aplica a este alvo.');
            }
        }

        return null;
    }

    private function blocoProcessos(array $linha, array $resultados, array $paginacao): array
    {
        $chave = $linha['chave'];
        $registros = $this->leitor->registros($resultados, $chave);
        $bloco = $linha['bloco'];

        $pag = $paginacao[$chave] ?? $paginacao[\App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? ''] ?? null;
        $porPagina = ($f = $this->registry->get($chave)) instanceof FontePaginada ? $f->paginasPorChamada() : null;

        $aviso = null;
        if ($pag !== null && (int) ($pag['restantes'] ?? 0) > 0) {
            $restantes = (int) $pag['restantes'];
            $estimativa = $porPagina ? ' (cerca de '.number_format($restantes * $porPagina, 0, ',', '.').' processos)' : '';
            $aviso = "Há mais {$restantes} ".($restantes === 1 ? 'página' : 'páginas')." nesta origem{$estimativa}. "
                .'O relatório buscou as '.(int) $pag['buscadas_ate'].' primeiras e mostra os mais recentes e os de maior valor; '
                .'o restante pode ser buscado à parte em Consultas.';
        } elseif (! empty($bloco['relacao_limitada']) || ! empty($bloco['tem_mais_paginas'])) {
            $aviso = 'A origem limitou a relação devolvida; pode haver mais processos além dos listados.';
        }

        $total = count($registros);

        return [
            'chave' => $chave,
            'rotulo' => $linha['rotulo'],
            'uf' => $linha['uf'],
            'situacao' => $linha['situacao'],
            'total' => $total,
            'total_origem' => $pag !== null && $porPagina ? (int) $pag['total_paginas'] * $porPagina : (int) ($bloco['total_registros'] ?? $total),
            'mostrados' => $this->selecionarProcessos($registros),
            'aviso' => $aviso,
        ];
    }

    /** Até 30: os mais recentes e, entre os demais, os de maior valor. */
    private function selecionarProcessos(array $registros): array
    {
        $normalizados = array_map(fn ($r) => $this->processo((array) $r), $registros);

        if (count($normalizados) <= self::PROCESSOS_RECENTES + self::PROCESSOS_MAIOR_VALOR) {
            usort($normalizados, fn ($a, $b) => $b['_ordem_data'] <=> $a['_ordem_data']);

            return $normalizados;
        }

        $porData = $normalizados;
        usort($porData, fn ($a, $b) => $b['_ordem_data'] <=> $a['_ordem_data']);
        $recentes = array_slice($porData, 0, self::PROCESSOS_RECENTES);
        $vistos = array_flip(array_column($recentes, 'numero'));

        $resto = array_values(array_filter($normalizados, fn ($p) => ! isset($vistos[$p['numero']])));
        usort($resto, fn ($a, $b) => $b['_valor'] <=> $a['_valor']);

        return array_merge($recentes, array_slice($resto, 0, self::PROCESSOS_MAIOR_VALOR));
    }

    private function processo(array $r): array
    {
        $numero = (string) ($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? '');
        $distribuicao = (string) ($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data_autuacao'] ?? '');
        $valor = (string) ($r['valor_acao'] ?? $r['valor_causa'] ?? $r['valor'] ?? '');

        $ordemData = 0;
        if (preg_match('#(\d{2})/(\d{2})/(\d{4})#', $distribuicao, $m)) {
            $ordemData = (int) ($m[3].$m[2].$m[1]);
        } elseif (preg_match('#(\d{4})-(\d{2})-(\d{2})#', $distribuicao, $m)) {
            $ordemData = (int) ($m[1].$m[2].$m[3]);
        }

        $valorNum = 0.0;
        if ($valor !== '') {
            $limpo = preg_replace('/[^\d,]/', '', $valor);
            $valorNum = (float) str_replace(',', '.', (string) $limpo);
        }

        $partes = (string) ($r['parte_consultada'] ?? $r['polo'] ?? '');
        if ($partes === '' && filled($r['partes'] ?? null)) {
            $partes = Str::limit((string) $r['partes'], 160);
        }

        return [
            'numero' => $numero,
            'classe' => (string) ($r['classe'] ?? ''),
            'assunto' => (string) ($r['assunto'] ?? ''),
            'local' => trim(implode(' · ', array_filter([(string) ($r['foro'] ?? ''), (string) ($r['vara'] ?? $r['orgao_julgador'] ?? '')]))),
            'distribuicao' => preg_replace('/\s+às.*$/u', '', $distribuicao),
            'valor' => $valor,
            'partes' => $partes,
            '_ordem_data' => $ordemData,
            '_valor' => $valorNum,
        ];
    }

    private function identificacaoPj(array $d): array
    {
        $end = (array) ($d['endereco'] ?? []);
        $cnaePrincipal = collect((array) ($d['cnaes'] ?? []))->firstWhere('principal', true);
        $capital = $d['capital_social'] ?? null;

        return array_filter([
            'Razão social' => $d['razao_social'] ?? null,
            'Nome fantasia' => $d['nome_fantasia'] ?? null,
            'Situação cadastral' => $d['situacao_cadastral'] ?? null,
            'Abertura' => $this->dataBr($d['data_inicio_atividade'] ?? null),
            'Natureza jurídica' => is_array($d['natureza_juridica'] ?? null) ? ($d['natureza_juridica']['descricao'] ?? null) : ($d['natureza_juridica'] ?? null),
            'Porte' => is_array($d['porte'] ?? null) ? ($d['porte']['descricao'] ?? null) : ($d['porte'] ?? null),
            'Capital social' => is_numeric($capital) ? 'R$ '.number_format((float) $capital, 2, ',', '.') : $capital,
            'Atividade principal' => $cnaePrincipal ? trim(($cnaePrincipal['codigo'] ?? '').' — '.($cnaePrincipal['descricao'] ?? '')) : null,
            'Regime tributário' => is_string($d['regime_tributario'] ?? null) ? $d['regime_tributario'] : null,
            'Endereço' => trim(implode(', ', array_filter([
                trim(($end['tipo_logradouro'] ?? '').' '.($end['logradouro'] ?? '')),
                $end['numero'] ?? null, $end['bairro'] ?? null,
                trim(($end['municipio'] ?? '').'/'.($end['uf'] ?? ''), '/'),
            ]))) ?: null,
        ], fn ($v) => filled($v));
    }

    private function identificacaoPf(array $d, array $ident): array
    {
        $cadastro = (array) ($this->leitor->bloco($d, 'cadastro_pf') ?? []);

        return array_filter([
            'Nome (Receita Federal)' => $cadastro['nome'] ?? null,
            'Situação do CPF' => $cadastro['situacao_cadastral'] ?? $cadastro['status'] ?? null,
            'Nascimento' => $cadastro['data_nascimento'] ?? $this->dataBr($ident['nascimento_iso'] ?? null),
            'Óbito' => ! empty($cadastro['falecido']) ? 'Registrado'.(filled($cadastro['ano_obito'] ?? null) ? ' ('.$cadastro['ano_obito'].')' : '') : null,
            'Confirmação' => ($ident['nascimento_confirmado'] ?? false)
                ? 'Data de nascimento conferida pela Receita Federal'
                : 'A Receita Federal não confirmou a identificação; nome e data vêm da base privada (indício)',
            'Nome (base privada)' => $cadastro === [] ? ($ident['nome'] ?? null) : null,
        ], fn ($v) => filled($v));
    }

    private function vinculosPj(array $d): array
    {
        return array_map(fn ($s) => [
            'nome' => (string) ($s['nome'] ?? ''),
            'documento' => (string) ($s['cpf_cnpj'] ?? ''),
            'qualificacao' => (string) ($s['qualificacao'] ?? ''),
            'desde' => $this->dataBr($s['data_entrada'] ?? null),
        ], (array) ($d['qsa'] ?? []));
    }

    private function vinculosPf(array $d): array
    {
        $bloco = (array) ($this->leitor->bloco($d, 'participacao_societaria') ?? []);

        return array_map(fn ($p) => [
            'nome' => (string) ($p['razao_social'] ?? ''),
            'documento' => Documento::formatar((string) ($p['cnpj'] ?? '')) ?? (string) ($p['cnpj'] ?? ''),
            'qualificacao' => (string) ($p['qualificacao_descricao'] ?? $p['qualificacao'] ?? ''),
            'desde' => $this->dataBr($p['data_entrada'] ?? null),
            'situacao' => (string) ($p['situacao_cadastral'] ?? ''),
        ], (array) ($bloco['participacoes'] ?? []));
    }

    /** Base privada: só identidade e endereço — telefone, e-mail e parentes ficam fora (minimização). */
    private function privada(array $d): ?array
    {
        $b = (array) ($this->leitor->bloco($d, 'investigativa_cpf') ?? []);
        if ($b === []) {
            return null;
        }

        return array_filter([
            'Nome' => $b['nome'] ?? null,
            'Nascimento' => $b['nascimento'] ?? null,
            'Situação informada' => $b['status_receita'] ?? null,
            'Endereços' => array_values(array_filter(array_map('strval', array_slice((array) ($b['enderecos'] ?? []), 0, 3)))),
        ], fn ($v) => filled($v));
    }

    private function dataBr(mixed $data): ?string
    {
        $data = trim((string) $data);
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $data, $m)) {
            return "{$m[3]}/{$m[2]}/{$m[1]}";
        }

        return $data !== '' ? $data : null;
    }

    /** Cor e rótulo do badge de cada situação — fonte única para o PDF e a tela. */
    public static function badge(string $situacao): array
    {
        return match ($situacao) {
            LeitorResultados::NEGATIVA => ['Nada consta', CertidaoBadge::HEX_REGULAR],
            LeitorResultados::POSITIVA => ['Consta', CertidaoBadge::HEX_IRREGULAR],
            LeitorResultados::INDETERMINADA => ['Sem veredito', CertidaoBadge::HEX_INDETERMINADO],
            LeitorResultados::NAO_RESPONDEU => ['Não respondeu', CertidaoBadge::HEX_FALHOU],
            default => ['Não consultada', CertidaoBadge::HEX_NEUTRO],
        };
    }
}
