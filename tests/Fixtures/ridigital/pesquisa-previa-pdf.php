<?php

// Dados fictícios para leitura/paginação do PDF; nenhuma consulta à origem.
return static function (int $quantidade = 1, bool $provisorio = false): array {
    return [
        'ocorrencia' => $quantidade > 0,
        'totalRegistros' => $quantidade,
        'mensagem' => $quantidade > 0 ? 'O documento aparece nos registros consultados. Indício sujeito a confirmação.' : 'Nenhuma matrícula localizada nas bases consultadas.',
        'pesquisadoNome' => $quantidade > 0 ? 'Pessoa de demonstração' : 'Empresa de Demonstração Ltda.',
        'pesquisadoDocumento' => $quantidade > 0 ? '52998224725' : '00000000000191',
        'solicitante' => 'OficialData — demonstração',
        'uf' => 'SP',
        'protocolo' => 'PB-DEMONSTRACAO-001',
        'dataPesquisa' => '16/10/2026 14:00',
        'imoveis' => array_map(static fn ($i) => [
            'matricula' => 'MAT-DEMO-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            'cartorio' => $i.'º Registro de Imóveis de Município de Demonstração',
            'cns' => '123456', 'uf' => 'SP',
            'acervo_incompleto' => $i === 2, 'indisponivel' => $i === 3,
        ], $quantidade > 0 ? range(1, $quantidade) : []),
        'cobertura' => ['cartorios_consultados' => 330, 'indisponiveis' => 6, 'acervo_incompleto' => 5,
            'linhas_na_origem' => 330 + max(0, $quantidade - 1), 'cidades_consultadas' => 250,
            'com_ocorrencia' => $quantidade, 'sem_ocorrencia' => 330 - $quantidade,
            'numeros_da_origem' => true, 'leitura_parcial' => $provisorio],
        'recibo' => ['valor' => '7.62', 'data_efetivacao' => '2026-10-16T17:00:00Z', 'protocolo' => 'RECIBO-DEMO-001'],
        'finalidade' => 'Investigação jurídica sobre o imóvel e sua titularidade',
        'nomeDigitadoManualmente' => true, 'statusOrigem' => 'Pesquisa realizada',
        'provisorio' => $provisorio, 'emitidoEm' => '16/10/2026 14:02',
        'hashDoc' => 'DEMONSTRACAO',
    ];
};
