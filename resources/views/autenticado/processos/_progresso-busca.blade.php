@php
    $terminadas = collect($fontesDoLote)->whereIn('estado', ['concluida', 'vazio', 'parcial', 'erro', 'indisponivel', 'sem_atualizacao'])->count();
    $responderam = collect($fontesDoLote)->whereIn('estado', ['concluida', 'vazio', 'parcial'])->count();
    $semResposta = collect($fontesDoLote)->whereIn('estado', ['erro', 'indisponivel', 'sem_atualizacao'])->count();
@endphp
<x-processos.acompanhamento
    prefixo="banner-progresso"
    :titulo="$concluido ? 'Resultados prontos para sua revisão.' : 'A busca avança. Os processos aparecem.'"
    :estado="$concluido ? 'Busca encerrada' : 'Consultando tribunais'"
    :detalhe="$concluido ? 'Confira os resultados e o estado de cada fonte.' : 'Você pode abrir os processos disponíveis enquanto a busca continua.'"
    :centro="['rotulo' => 'Busca por documento / parte', 'tipo' => 'Alvo da consulta',
        'nome' => $alvoSelecionado['nome'] ?? 'Parte consultada',
        'documento' => isset($alvoSelecionado['documento']) ? \App\Support\Documento::formatar($alvoSelecionado['documento']) : '']"
    :fontes="$fontesDoLote"
    :contador="['feitos' => $terminadas, 'total' => count($fontesDoLote), 'unidade' => 'fontes/graus encerrados',
        'decorrido' => max(0, (int) $lote->created_at->diffInSeconds($lote->processado_em ?? now()))]"
    :fracao="count($fontesDoLote) ? $terminadas / count($fontesDoLote) : null"
    :final="$concluido"
    :atencao="$semResposta > 0 || ($erroLote ?? false)"
    :resumo="$paginacao['total'].' processos disponíveis · '.$responderam.' fontes responderam'.($semResposta ? ' · '.$semResposta.' sem resposta' : '')"
    :dados="$concluido ? [] : ['lote' => $lote->id, 'alvo' => $alvoSelecionado['chave'] ?? '', 'tab' => $tabBusca ?? '', 'processos-timeline' => '']"
/>
