<?php

namespace App\Services\Monitoramento;

use App\Models\VigilanciaParte;

/** Apresenta somente o recorte provado, sem transformar falha/vazio nominal em ausência de ação. */
class EstadoVigilanciaTjsp
{
    public function apresentar(VigilanciaParte $v): ?array
    {
        if ($v->tribunal !== '8.26' || ! $v->relationLoaded('ultimaExecucaoTjsp') || ! $v->ultimaExecucaoTjsp) {
            return null;
        }
        $execucao = $v->ultimaExecucaoTjsp;
        $rotulos = [
            'cpopg' => 'e-SAJ · 1º grau', 'cposg' => 'e-SAJ · Câmaras', 'cposgcr' => 'e-SAJ · Colégio Recursal',
            'cpopg_foro506' => 'e-SAJ · 1º grau · Foro de Ribeirão Preto',
            'indice_distribuicao' => 'Índice de distribuições · '.$v->grau.'º grau', 'eproc_documental' => 'eproc · pesquisa pelo documento',
        ];
        $acervos = [];
        foreach ($execucao->acervos as $chave => $estado) {
            if (! is_array($estado)) {
                continue;
            }
            $status = $estado['status'] ?? 'pendente';
            $texto = match ($status) {
                'concluida' => ($estado['leituras'][1]['total'] ?? null) === 0
                    ? 'Nenhum registro na relação pública conferida.' : 'Relação pública conferida em duas leituras.',
                'parcial' => 'Parcial: este acervo não comprova cobertura completa.',
                'identidade_pendente' => 'Candidatos pelo nome; identidade pendente.',
                'indisponivel' => 'Indisponível nesta tentativa.',
                'erro' => 'Falha nesta tentativa; verificação pendente.',
                default => 'Leitura em andamento; há páginas ou verificações pendentes.',
            };
            if (($estado['motivo'] ?? '') === 'documento_nao_indexado') {
                $texto = 'Documento não indexado: não afirma ausência de processos.';
            } elseif (($estado['motivo'] ?? '') === 'acesso_documental_nao_homologado') {
                $texto = 'Pesquisa documental ainda não homologada neste acesso.';
            } elseif (($estado['motivo'] ?? '') === 'teto1000_origem') {
                $texto = 'Parcial: a relação geral atingiu o limite de 1000 registros da origem.';
            }
            if ($chave === 'cpopg_foro506') {
                $texto .= ' Somente este foro; demais foros e eproc não conferidos.';
            }
            $acervos[] = ['rotulo' => $rotulos[$chave] ?? $chave, 'texto' => $texto,
                'pagina' => $estado['pagina'] ?? null, 'passagem' => $estado['passagem'] ?? null];
        }
        $data = fn ($d) => $d?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? 'Ainda não comprovada';

        return [
            'titulo' => $execucao->status === 'indisponivel' ? 'Verificação indisponível' : 'Verificação parcial',
            'tentativa' => $data($v->tjsp_ultima_tentativa_em ?? $execucao->iniciada_em),
            'valida' => $data($v->tjsp_ultima_valida_em), 'completa' => $data($v->tjsp_ultima_completa_em),
            'acervos' => $acervos,
            'aviso' => 'A ausência de alerta não comprova ausência de novas ações. O recorte inclui apenas os acervos públicos indicados abaixo.',
        ];
    }
}
