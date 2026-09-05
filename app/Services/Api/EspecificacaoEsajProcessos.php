<?php

namespace App\Services\Api;

/**
 * Base das APIs de CONSULTA PROCESSUAL sobre o e-SAJ — a relação de processos de uma parte, lida
 * direto do portal público do tribunal.
 *
 * 🔴 **Integração nossa ponta a ponta, sem provedor no caminho.** O portal responde a HTTP direto:
 * não há navegador, credencial nem contrato de terceiro. O que se vende é o que a
 * {@see \App\Services\Api\CatalogoApisProprias} chama de próprio — o teste do "trocar a base URL
 * pela do provedor" não passa, porque provedor não existe deste lado.
 *
 * 🔴 **Entrega ESTRITAMENTE MAIS que a fonte paga do mesmo acervo.** Medição de 2026-09-01, mesmo
 * processo nas duas origens: campos idênticos, movimentações de **5 para 105**, atos com teor de
 * **1 para 8**. O teto de 5 é do endpoint do provedor, não do portal.
 *
 * ⚠️ **Uma spec por tribunal E por grau, não um parâmetro.** 1º e 2º graus são acervos distintos
 * (`cpopg` / `cposg`), com URL e disponibilidade próprias, e cada host precisou do seu smoke —
 * na medição de 2026-09-01 três portais da mesma família recusaram conexão ou devolveram `403`.
 * Publicar um parâmetro `tribunal` prometeria cobertura que ninguém mediu.
 *
 * Contrato e armadilhas do parsing: {@see \App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase}.
 */
abstract class EspecificacaoEsajProcessos extends EspecificacaoApiBase
{
    /** Sigla do tribunal em minúsculas, como em `consultas.providers.esaj.portais` (ex.: `tjsp`). */
    abstract protected function tribunal(): string;

    /** UF do tribunal, para `jurisdicao()`. */
    abstract protected function uf(): string;

    /** Estado por extenso COM a preposição (`de São Paulo`, `do Acre`) — ver a fonte homônima. */
    abstract protected function estadoPorExtenso(): string;

    /** 1 ou 2. Decide `cpopg`/`cposg` lá embaixo e o rótulo aqui em cima. */
    abstract protected function grau(): int;

    public function slug(): string
    {
        return sprintf('processos-%s-%s-grau', $this->tribunal(), $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function chaveFonte(): ?string
    {
        return sprintf('%s_esaj_%s_grau', $this->tribunal(), $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function nome(): string
    {
        return sprintf('Processos judiciais — %s %dº grau', strtoupper($this->tribunal()), $this->grau());
    }

    public function resumo(): string
    {
        return sprintf(
            'Relação de processos de um CPF/CNPJ no %dº grau do %s, com partes, andamento e teor dos atos.',
            $this->grau(),
            strtoupper($this->tribunal()),
        );
    }

    public function descricao(): array
    {
        return [
            sprintf(
                'Responde "o que existe contra ou a favor deste documento no %s": a relação de processos em '
                    .'que ele figura como parte no %dº grau, com classe, assunto, foro, vara, valor da causa, '
                    .'partes e a linha do tempo do feito.',
                strtoupper($this->tribunal()),
                $this->grau(),
            ),
            'Aceita os dois endereçamentos: o CPF/CNPJ da parte (devolve a relação, paginada) ou o número '
                .'CNJ de um processo (devolve a ficha daquele feito, sem paginar).',
            'Leitura direta do portal público do tribunal — não é certidão, não tem validade nem fé pública. '
                .'A origem é gratuita; o preço cobre a automação, o parsing e o arquivamento.',
        ];
    }

    protected function jurisdicao(): array
    {
        return [$this->uf()];
    }

    protected function nomeOrgao(): string
    {
        return sprintf('Tribunal de Justiça %s (%s)', $this->estadoPorExtenso(), strtoupper($this->tribunal()));
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da parte. Com ou sem máscara. '
                    .'Obrigatório quando `processo` não for enviado.',
                'exemplo' => '02558157000162',
            ],
            [
                'nome' => 'processo',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Número CNJ do processo. Quando presente VENCE o documento: endereçar um '
                    .'processo é exato e não pagina. Obrigatório quando `cpf_cnpj` não for enviado.',
                'exemplo' => '0041913-62.2006.8.26.0224',
            ],
            [
                'nome' => 'pagina',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'Página da relação por documento. O portal devolve 25 processos por página; '
                    .'o padrão é 1.',
                'exemplo' => 1,
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`. Parte sem processo é resposta, não falha.'],
            ['caminho' => 'total_processos', 'tipo' => 'integer', 'descricao' => 'Quantos processos o portal contou para o documento — o total da relação, não o da página.'],
            ['caminho' => 'processos[].numero', 'tipo' => 'string', 'descricao' => 'Número CNJ do processo.'],
            ['caminho' => 'processos[].classe', 'tipo' => 'string', 'descricao' => 'Classe processual, como o tribunal a nomeia.'],
            ['caminho' => 'processos[].assunto', 'tipo' => 'string', 'descricao' => 'Assunto do feito.'],
            ['caminho' => 'processos[].foro', 'tipo' => 'string', 'descricao' => 'Foro/comarca onde o processo tramita.'],
            ['caminho' => 'processos[].vara', 'tipo' => 'string', 'descricao' => 'Vara e, quando o portal a publica, o juiz.'],
            ['caminho' => 'processos[].situacao', 'tipo' => 'string', 'descricao' => 'Situação do cabeçalho ("Extinto", "Cancelado", "Tramitação prioritária"). Não existe na fonte paga do mesmo acervo.'],
            ['caminho' => 'processos[].partes[]', 'tipo' => 'array', 'descricao' => 'Partes com o RÓTULO que o tribunal usou (`reqda`, `exectda`, `perito`…), não uma lista fechada de polos.'],
            ['caminho' => 'processos[].movimentacoes[]', 'tipo' => 'array', 'descricao' => 'Linha do tempo do feito, com o teor do ato embutido quando o portal o publica.'],
            ['caminho' => 'processos[].janela_movimentacoes', 'tipo' => 'string', 'descricao' => '🔴 Declaração de JANELA da origem. Presente quando a captura veio por uma porta que mostra só os últimos eventos — sem este campo, uma trilha decepada é indistinguível de uma completa.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando lemos o portal, em ISO-8601.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '02558157000162'];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'total_processos' => 12,
            'processos' => [
                [
                    'numero' => '0041913-62.2006.8.26.0224',
                    'classe' => 'Procedimento Comum Cível',
                    'assunto' => 'Prestação de Serviços',
                    'foro' => 'Foro de Guarulhos',
                    'vara' => '3ª Vara Cível',
                    'situacao' => 'Extinto',
                    'partes' => [
                        ['nome' => 'Fulano de Tal', 'rotulo' => 'reqte'],
                        ['nome' => 'Empresa Exemplo S.A.', 'rotulo' => 'reqda'],
                    ],
                    'movimentacoes' => [
                        ['data' => '2026-08-14', 'movimento' => 'Certidão de Publicação Expedida'],
                    ],
                ],
            ],
            'consultado_em' => '2026-09-02T10:12:44-03:00',
        ];
    }

    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'É PESQUISA processual: leitura do portal público, sem número de validade, sem '
                        .'assinatura e sem fé pública. Não substitui a certidão de distribuição do tribunal, '
                        .'e apresentá-la como tal em processo ou due diligence é erro do integrador.',
                ],
            ],
            [
                'titulo' => 'A relação é da PARTE, e o portal casa o documento como texto',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O portal indexa por documento de QUALQUER parte do processo — inclusive terceiros, '
                        .'peritos e interessados. Um processo devolvido não significa que o alvo é autor ou réu: '
                        .'confira `partes[].rotulo` antes de atribuir posição.',
                    'A relação vem paginada de 25 em 25. Documento de parte grande passa de mil processos: '
                        .'pagine até `total_processos`, não pare na primeira página.',
                ],
            ],
        ], $this->notasDoTribunal());
    }

    /**
     * Notas próprias do tribunal — cobertura aberta, grau ausente, saída por proxy.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    protected function notasDoTribunal(): array
    {
        return [];
    }
}
