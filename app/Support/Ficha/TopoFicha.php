<?php

namespace App\Support\Ficha;

/**
 * O topo do início com menos texto (desenho aprovado pelo Felipe no canvas, 10/12/2026).
 *
 * - As 4 folhas que passam no palco, uma por aba (Comprar, Vender, Alugar, Captar), 5,5 s cada. A ordem
 *   dos sinais (amarelo, verde, vermelho, amarelo) é a que o CSS segue para acender o sinal da esquerda
 *   (`fi-sinal--*` em `public/css/ficha.css`): mudou aqui, muda lá.
 * - A faixa "Feito para": um público por imagem (IA, 10/12/2026, em `public/images/ficha/publicos`).
 * Exemplos ilustrativos, sem preço (o início só fala de dinheiro nos planos). Sem travessão.
 */
final class TopoFicha
{
    /** Segundos de cada folha no palco. O ciclo inteiro é 4 vezes isto. */
    public const SEGUNDOS = 5.5;

    /**
     * @return list<array{aba: string, titulo: string, meta: string, tom: string, carimbo: string, linhas: list<array{0: string, 1: string, 2: string}>}>
     */
    public static function folhas(): array
    {
        return [
            ['aba' => 'Comprar', 'titulo' => 'Posso comprar?', 'meta' => 'Matrícula 48.213 · 4º RI de São Paulo', 'tom' => 'amarelo', 'carimbo' => 'Atenção',
                'linhas' => [['verde', 'Matrícula', 'Sem ônus'], ['amarelo', 'Vendedor', '1 protesto'], ['verde', 'Processos', 'Nada consta'], ['verde', 'IPTU', 'Em dia']]],
            ['aba' => 'Vender', 'titulo' => 'Posso comprar?', 'meta' => 'Matrícula 31.507 · 2º RI de Curitiba', 'tom' => 'verde', 'carimbo' => 'Sem trava',
                'linhas' => [['verde', 'Matrícula', 'Sem ônus'], ['verde', 'Vendedor', 'Nada consta'], ['verde', 'Processos', 'Nada consta'], ['verde', 'IPTU', 'Em dia']]],
            ['aba' => 'Alugar', 'titulo' => 'Posso alugar?', 'meta' => 'Inquilino e fiador · pessoas físicas', 'tom' => 'vermelho', 'carimbo' => 'Alerta',
                'linhas' => [['verde', 'Processos do inquilino', 'Nada consta'], ['verde', 'Protestos e crédito', 'Regular'], ['vermelho', 'Imóvel do fiador', 'Penhora']]],
            ['aba' => 'Captar', 'titulo' => 'Pronto para anunciar', 'meta' => 'Matrícula 17.902 · 1º RI de Belo Horizonte', 'tom' => 'amarelo', 'carimbo' => 'Atenção',
                'linhas' => [['verde', 'Dono na matrícula', 'Confere'], ['verde', 'Ônus', 'Sem ônus'], ['verde', 'Processos do dono', 'Nada consta'], ['amarelo', 'IPTU', '2 em atraso']]],
        ];
    }

    /**
     * A folha verde ("Sem trava") parada, desenhada no fechamento do início e no lado das telas de conta
     * (`ficha.partials.folha-pilha`, 13/12/2026, no lugar das imagens 3D). A mesma do palco, para os dados
     * não divergirem.
     *
     * @return array{aba: string, titulo: string, meta: string, tom: string, carimbo: string, linhas: list<array{0: string, 1: string, 2: string}>}
     */
    public static function folhaSemTrava(): array
    {
        foreach (self::folhas() as $folha) {
            if ($folha['tom'] === 'verde') {
                return $folha;
            }
        }

        throw new \LogicException('O palco perdeu a folha verde.');
    }

    /**
     * @return list<array{imagem: string, nome: string, href: string}>
     */
    public static function publicos(): array
    {
        return [
            ['imagem' => 'corretores', 'nome' => 'Corretores e imobiliárias', 'href' => '#fichas'],
            ['imagem' => 'compradores', 'nome' => 'Quem compra', 'href' => MarcaFicha::url('/produtos/posso-comprar')],
            ['imagem' => 'vendedores', 'nome' => 'Quem vende', 'href' => MarcaFicha::url('/produtos/pronto-para-anunciar')],
            ['imagem' => 'locadores', 'nome' => 'Quem aluga', 'href' => MarcaFicha::url('/produtos/posso-alugar')],
            ['imagem' => 'advogados', 'nome' => 'Advogados', 'href' => '#documentos'],
        ];
    }
}
