<?php

namespace App\Support\Ficha;

/**
 * A escolha de ficha do início, "O que você vai fazer?" (desenho aprovado pelo Felipe em 09/12/2026).
 *
 * Cada opção mostra a FOLHA de exemplo do PDF, não uma lista do que a ficha confere. Regras:
 * - as opções seguem o andamento do negócio: "Antes do negócio" (comprar, captar, alugar) e "Depois do
 *   sinal" (vigia e kit da escritura). Ficha com o portão fechado aparece "Em breve", sem pedir;
 * - um sinal por ficha, para os três aparecerem: Captar verde, Comprar amarelo, Alugar vermelho. Cada
 *   exemplo segue a regra real: protesto do vendedor é amarelo (`SemaforoImovel`), penhora no imóvel do
 *   fiador é vermelho (`ParecerFiador`). A página de cada ficha tem o seu próprio exemplo (`PaginaFicha`);
 *   aqui é a vitrine dos sinais;
 * - a etiqueta da linha diz o que foi achado ("Nada consta", "1 protesto", "Penhora"), não a cor;
 * - sem preço nem valor em reais: o início só fala de dinheiro na seção de planos;
 * - "Quais imóveis essa pessoa tem?" não é opção: vira link abaixo (bens por CPF é investigação).
 * Texto lido pelo cliente, sem travessão. Tons: verde, amarelo, vermelho, info.
 */
final class EscolhaFicha
{
    public const GRUPOS = ['antes' => 'Antes do negócio', 'depois' => 'Depois do sinal'];

    /** Ícone da linha da folha por tom (nomes de `ficha.partials.icone`). */
    public const ICONE_TOM = ['verde' => 'certo-circulo', 'amarelo' => 'triangulo', 'vermelho' => 'alerta', 'info' => 'info'];

    /** A ficha que fica fora da escolha e vira link abaixo dela. */
    public const BENS = 'imoveis-da-pessoa';

    /**
     * @return array<string, array{grupo: string, rotulo: string, curto: string, folha: array{meta: string, tom: string, carimbo: string, data: string, linhas: list<array{0: string, 1: string, 2: string, 3: string}>, caixa: array{0: string, 1: string, 2: string}}}>
     */
    public static function opcoes(): array
    {
        return [
            'posso-comprar' => [
                'grupo' => 'antes', 'rotulo' => 'Vou comprar ou vender', 'curto' => 'Comprar ou vender',
                'folha' => [
                    'meta' => 'Matrícula 48.213 · 4º RI de São Paulo',
                    'tom' => 'amarelo', 'carimbo' => 'Atenção', 'data' => '03/12/2026',
                    'linhas' => [
                        ['verde', 'Matrícula', 'Sem penhora, hipoteca ou indisponibilidade', 'Sem ônus'],
                        ['amarelo', 'Vendedor', '1 protesto, de março de 2025', '1 protesto'],
                        ['verde', 'Processos', 'Nenhum contra o vendedor no TJSP e no TRF3', 'Nada consta'],
                        ['verde', 'IPTU', 'Sem débito na prefeitura', 'Em dia'],
                    ],
                    'caixa' => ['amarelo', 'O que fazer antes do sinal', 'Peça ao vendedor o comprovante de quitação do protesto, ou desconte o valor no preço.'],
                ],
            ],
            'pronto-para-anunciar' => [
                'grupo' => 'antes', 'rotulo' => 'Vou captar um imóvel', 'curto' => 'Captar',
                'folha' => [
                    'meta' => 'Matrícula 17.902 · 1º RI de Belo Horizonte',
                    'tom' => 'verde', 'carimbo' => 'Sem trava', 'data' => '03/12/2026',
                    'linhas' => [
                        ['verde', 'Dono na matrícula', 'Confere com quem vai vender', 'Confere'],
                        ['verde', 'Ônus', 'Hipoteca de 2015, cancelada em 2023', 'Sem ônus'],
                        ['verde', 'Processos do dono', 'Nenhum no TJMG e no TRF6', 'Nada consta'],
                        ['verde', 'IPTU', 'Sem débito na prefeitura', 'Em dia'],
                    ],
                    'caixa' => ['verde', 'Sem impedimento encontrado', 'Nada trava a venda nas bases consultadas. Guarde a ficha para mostrar ao comprador.'],
                ],
            ],
            'posso-alugar' => [
                'grupo' => 'antes', 'rotulo' => 'Vou alugar', 'curto' => 'Alugar',
                'folha' => [
                    'meta' => 'Inquilino e fiador · pessoas físicas',
                    'tom' => 'vermelho', 'carimbo' => 'Alerta', 'data' => '03/12/2026',
                    'linhas' => [
                        ['verde', 'Processos do inquilino', 'Nenhum encontrado', 'Nada consta'],
                        ['verde', 'Protestos e crédito', 'Nenhum protesto, crédito regular', 'Regular'],
                        ['vermelho', 'Imóvel do fiador', 'Matrícula 9.214, com penhora de 2024', 'Penhora'],
                    ],
                    'caixa' => ['vermelho', 'Fiador não serve como garantia', 'O imóvel dele está penhorado. Peça outro fiador, seguro fiança ou caução.'],
                ],
            ],
            'vigia-ate-a-escritura' => [
                'grupo' => 'depois', 'rotulo' => 'Vou acompanhar até assinar', 'curto' => 'Até a escritura',
                'folha' => [
                    'meta' => 'Escritura marcada para 18/12/2026',
                    'tom' => 'verde', 'carimbo' => 'Vigiando', 'data' => 'desde 03/12',
                    'linhas' => [
                        ['verde', 'Matrícula no início', 'Conferida em 03/12', 'Sem mudança'],
                        ['verde', 'Processos do vendedor', 'Nenhum novo desde o sinal', 'Nada novo'],
                        ['verde', 'Protestos do vendedor', 'Nenhum novo desde o sinal', 'Nada novo'],
                        ['info', 'Matrícula na véspera', 'Conferida de novo em 17/12', 'Agendada'],
                    ],
                    'caixa' => ['info', 'Se algo mudar', 'Você recebe o aviso por e-mail e WhatsApp, com o que apareceu.'],
                ],
            ],
            'kit-da-escritura' => [
                'grupo' => 'depois', 'rotulo' => 'Vou para a escritura', 'curto' => 'Escritura',
                'folha' => [
                    'meta' => 'Matrícula 48.213 · 4º RI do Rio de Janeiro',
                    'tom' => 'verde', 'carimbo' => 'Pronto', 'data' => '03/12/2026',
                    'linhas' => [
                        ['verde', 'Certidão de inteiro teor', 'Com fé pública', 'Emitida'],
                        ['verde', 'Trabalhista (CNDT)', 'No CPF do vendedor', 'Emitida'],
                        ['verde', 'Cível estadual e federal', 'No CPF do vendedor', 'Emitidas'],
                        ['verde', 'Protestos', 'Consulta nacional', 'Emitida'],
                    ],
                    'caixa' => ['info', 'Pronto para o tabelião', 'Tudo num PDF, com a lista do que saiu e de onde pedir o que faltar.'],
                ],
            ],
        ];
    }

    /**
     * As opções por grupo, cada uma somada ao produto (nome, pergunta, ícone, disponível), na ordem
     * dos grupos. Produto que não está na lista recebida some da escolha.
     *
     * @param  list<array<string, mixed>>  $produtos  `ProdutosFicha::todos()`
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function porGrupo(array $produtos): array
    {
        $porSlug = array_column($produtos, null, 'slug');
        $grupos = array_fill_keys(array_keys(self::GRUPOS), []);
        foreach (self::opcoes() as $slug => $opcao) {
            if (isset($porSlug[$slug])) {
                $grupos[$opcao['grupo']][$slug] = $opcao + $porSlug[$slug];
            }
        }

        return array_filter($grupos);
    }
}
