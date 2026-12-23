{{-- Exemplo local da base. Não tem rota nem faz consultas. --}}
@include('pdf._topo', [
    'titulo' => 'Comprovante de Consulta',
    'numero' => $numero ?? 'OD-7K4P-2QX9',
    'lembrete' => $lembrete ?? 'Consulta de Exemplo',
])

@include('pdf._secao', ['icone' => 'lista', 'titulo' => $secao ?? 'Dados da Consulta'])

@include('pdf._procedencia', [
    'consultadoEm' => $emitidoEm->subMinute(),
    'resposta' => 'Recebida e Guardada',
    'endereco' => 'exemplo.test/consulta',
    'sha256' => $sha256 ?? hash('sha256', 'Resposta de exemplo'),
])
