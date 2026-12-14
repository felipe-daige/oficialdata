<?php

namespace App\Services\Api;

/**
 * API de processos do TJGO, uma por grau (Felipe, 01/12/2026: consultas sempre separadas). A combinada
 * `processos-tjgo` saiu em 03/12/2026; só a conta admin a chamava.
 */
abstract class EspecificacaoProcessosTjgoBase extends EspecificacaoApiBase
{
    abstract protected function grau(): int;

    public function slug(): string
    {
        return sprintf('processos-tjgo-%s-grau', $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function chaveFonte(): ?string
    {
        return sprintf('tjgo_projudi_processos_%s_grau', $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function nome(): string
    {
        return sprintf('Processos judiciais: TJGO %dº grau', $this->grau());
    }

    public function resumo(): string
    {
        return sprintf('Processos públicos por CPF/CNPJ no %dº grau do Projudi TJGO, com busca padrão ou arquivados.', $this->grau());
    }

    public function descricao(): array
    {
        return ['Cada consulta lê até 150 processos da relação do tribunal, abre a ficha pública de cada um e devolve os do grau desta API.',
            'No TJGO o recurso corre nos autos de origem, com o mesmo número: o processo que subiu ao tribunal aparece nas APIs dos dois graus.',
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
            ['nome' => 'pagina', 'tipo' => 'integer', 'obrigatorio' => false, 'descricao' => 'Página de 1 a 40; padrão 1. Cada página lê mais 150 processos da relação e é uma consulta cobrada.', 'exemplo' => 1],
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
            ['caminho' => 'registros', 'tipo' => 'array', 'descricao' => 'Processos do grau nesta página. Cada linha traz `processo` (número CNJ) e, quando a origem informa, `instancia`, `classe`, `assunto`, `foro`, `vara` e `distribuicao`.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Limites e paginação; não representa total histórico.'],
            ['caminho' => 'pagina_atual', 'tipo' => 'integer', 'descricao' => 'Página efetivamente consultada.'],
            ['caminho' => 'total_paginas', 'tipo' => 'integer', 'descricao' => 'Total de páginas desta consulta (cada uma lê até 150 processos da relação do tribunal).'],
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
                'instancia' => $this->grau() === 2 ? '2º grau: 10ª Câmara Cível' : '1º grau',
                'classe' => 'Procedimento Comum Cível',
                'assunto' => 'Indenização por Dano Material',
                'foro' => 'Goiânia',
                'vara' => $this->grau() === 2 ? '10ª Câmara Cível' : '3ª Vara Cível',
                'distribuicao' => '14/03/2023',
            ]],
            'mensagem' => "1 processo(s) com tramitação no {$this->grau()}º grau entre os 150 lidos na relação do tribunal. A relação tem 28 páginas, dos dois graus juntos; as demais podem ser carregadas.",
            'pagina_atual' => 1,
            'total_paginas' => 3,
            'tem_mais_paginas' => true,
        ];
    }

    public function notas(): array
    {
        return [['titulo' => 'Cobertura e cobrança', 'nivel' => 'info', 'paragrafos' => [
            'Cada POST inicia uma consulta nova e retorna protocolo; acompanhamento usa GET. Exige conta liberada, escopo e saldo.',
            'Uma página por chamada, com até 150 processos da relação. Acima disso, peça as páginas seguintes: `tem_mais_paginas` diz se existem. Orçamento e execução usam o mesmo critério.',
            'Sem nenhum processo do grau e com mais páginas, o status é Indeterminado, nunca Negativa. Processo cuja ficha o tribunal não abriu fica fora e é contado na mensagem.',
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
        return 'Cada chamada lê até 150 processos e pode levar alguns minutos em partes com muitos processos; respeite a paginação.';
    }
}
