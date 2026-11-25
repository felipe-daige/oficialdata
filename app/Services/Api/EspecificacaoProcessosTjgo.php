<?php

namespace App\Services\Api;

class EspecificacaoProcessosTjgo extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'processos-tjgo';
    }

    public function chaveFonte(): ?string
    {
        return 'tjgo_projudi_processos';
    }

    public function nome(): string
    {
        return 'Processos judiciais: TJGO';
    }

    public function resumo(): string
    {
        return 'Processos públicos por CPF/CNPJ no Projudi TJGO, com busca padrão ou arquivados.';
    }

    public function descricao(): array
    {
        return ['Uma página por consulta, nos graus declarados pelas fichas públicas.',
            'Envie status_processo=arquivado para o recorte explícito; omitir usa a busca padrão. Os recortes podem se sobrepor.',
            'Não é certidão e não garante todo o acervo. Sigilo, acervos físicos e SEEU não estão cobertos.'];
    }

    protected function jurisdicao(): array
    {
        return ['GO'];
    }

    protected function nomeOrgao(): string
    {
        return 'Tribunal de Justiça do Estado de Goiás';
    }

    protected function siteOrgao(): ?string
    {
        return 'https://www.tjgo.jus.br/';
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function integravel(): bool
    {
        return true;
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Documento completo e válido da parte.', 'exemplo' => '00000000000191'],
            ['nome' => 'pagina', 'tipo' => 'integer', 'obrigatorio' => false, 'descricao' => 'Página de 1 a 40; padrão 1. Cada página é uma consulta cobrada.', 'exemplo' => 1],
            ['nome' => 'status_processo', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'arquivado para o recorte explícito; omita para padrão. Situação individual vem da ficha atual.', 'exemplo' => 'arquivado'],
            // `finalidade` esteve nesta tabela de 29/10 a 09/11/2026, porque o cadastro de PF nova
            // a exigia (LGPD) e o `422` era imprevisível para o integrador. O campo saiu da API
            // inteira em 09/11 por decisão do Felipe — não recolocar aqui.
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Positiva, Negativa ou Indeterminado no recorte recebido.'],
            // Uma linha só, sem `registros[].x`: `ConsultaApiTest` lê cada caminho com `data_get`, que
            // não entende `[]`. As colunas ficam na descrição e o exemplo concluído mostra a linha.
            ['caminho' => 'registros', 'tipo' => 'array', 'descricao' => 'Processos desta página, até 15. Cada linha traz `processo` (número CNJ) e, quando a origem informa, `instancia`, `classe`, `assunto`, `foro`, `vara` e `distribuicao`.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Limites e paginação; não representa total histórico.'],
            ['caminho' => 'pagina_atual', 'tipo' => 'integer', 'descricao' => 'Página efetivamente consultada.'],
            ['caminho' => 'total_paginas', 'tipo' => 'integer', 'descricao' => 'Total de páginas anunciado pela origem para este recorte.'],
            ['caminho' => 'tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Existem páginas adicionais; cada consulta deve ser solicitada separadamente.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '00000000000191', 'status_processo' => 'arquivado', 'pagina' => 1];
    }

    /**
     * O `202` do aceite, como em toda API assíncrona (21/11/2026). Até aqui este método devolvia o
     * `data[0]` do resultado solto, sem envelope, e a página mostrava isso como resposta do POST.
     */
    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita e em execução.',
            'header' => ['billable' => true, 'price' => 0.33, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [[
                'protocolo' => '4713',
                'estado' => 'processando',
                'consultar_em' => '/v1/consultas/4713',
                'intervalo_consulta_segundos' => 10,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    /** `data[0]` do `200`: o exemplo do acompanhamento na página e no OpenAPI. Valores ilustrativos. */
    public function exemploConcluido(): ?array
    {
        return [
            'status' => 'Positiva',
            'registros' => [[
                'processo' => '5123456-78.2023.8.09.0051',
                'instancia' => '1º grau',
                'classe' => 'Procedimento Comum Cível',
                'assunto' => 'Indenização por Dano Material',
                'foro' => 'Goiânia',
                'vara' => '3ª Vara Cível',
                'distribuicao' => '14/03/2023',
            ]],
            'mensagem' => '1 processo(s) nesta página. O tribunal tem 3 páginas de resultados (até 15 cada), as demais podem ser carregadas.',
            'pagina_atual' => 1,
            'total_paginas' => 3,
            'tem_mais_paginas' => true,
        ];
    }

    public function notas(): array
    {
        return [['titulo' => 'Cobertura e cobrança', 'nivel' => 'info', 'paragrafos' => [
            'Cada POST inicia uma consulta nova e retorna protocolo; acompanhamento usa GET. Exige conta liberada, escopo e saldo.',
            'Uma página por chamada. Não há varredura automática de todas as páginas nesta API; orçamento e execução usam o mesmo critério.',
            'Esta versão aceita CPF/CNPJ. OAB e número são consultas disponíveis na tela/admin, fora deste contrato de API.',
        ]]];
    }

    /** A documentação canônica diz "por página" em vez de "por consulta" (21/11/2026). */
    public function unidadeDePreco(): string
    {
        return 'página';
    }

    /** Texto sob os números de limites; antes era um ramo `$tjgo` dentro da view. */
    public function observacaoLimites(): string
    {
        return 'Cada chamada consulta uma página. A vazão do TJGO ainda não foi medida; respeite a paginação.';
    }
}
