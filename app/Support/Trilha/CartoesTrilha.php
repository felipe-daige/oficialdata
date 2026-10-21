<?php

namespace App\Support\Trilha;

use App\Support\Dinheiro;

/**
 * Os números de cada aba da trilha admin, em cartões (redesenho de 21/10/2026 —
 * docs/produtos/admin/trilha-redesenho.md). Antes eram uma frase corrida no cabeçalho de cada
 * lista; os valores e as regras são os mesmos, só a forma muda.
 *
 * Cada cartão: `rotulo`, `valor` (já formatado), `apoio` (linha de baixo), `tom` (pinta o valor:
 * verde/vermelho/ambar), `apoio_tom` (só `ambar`: aviso de medição), `titulo` (dica) e `href`.
 *
 * @phpstan-type Cartao array{rotulo: string, valor: string, apoio?: ?string, tom?: ?string, apoio_tom?: ?string, titulo?: ?string, href?: ?string}
 */
class CartoesTrilha
{
    /** @return list<Cartao> */
    public static function pedidos(object $resumo, int $pedidos): array
    {
        $cartoes = [
            ['rotulo' => 'Pedidos', 'valor' => self::numero($pedidos),
                'apoio' => self::numero((int) $resumo->alvos).' '.((int) $resumo->alvos === 1 ? 'alvo' : 'alvos')],
            ['rotulo' => 'Custo provedor', 'valor' => Dinheiro::brl((float) $resumo->custo),
                // Margem cheia por falta de medição é a mentira mais convincente de uma tela de dinheiro.
                'apoio' => $resumo->custo_medido ? 'o que nos custou' : self::numero((int) $resumo->lotes_sem_custo).' sem custo medido',
                'apoio_tom' => $resumo->custo_medido ? null : 'ambar',
                'titulo' => 'Ledger provedor_custos — o que o fornecedor faturou de nós. Lote anterior a 08/09/2026 não tem o vínculo gravado e entra como não medido.'],
            ['rotulo' => 'Cobrado', 'valor' => Dinheiro::brl((float) $resumo->cobrado),
                'apoio' => (float) $resumo->bonus > 0 ? Dinheiro::brl((float) $resumo->bonus).' em bônus' : null,
                'titulo' => 'O débito do lote inteiro, menos o que foi estornado. Bônus: a parte que saiu de saldo promocional.'],
            ['rotulo' => 'Receita', 'valor' => Dinheiro::brl((float) $resumo->receita),
                'apoio' => $resumo->receita_medida ? 'cobrado sem bônus' : self::numero((int) $resumo->lotes_sem_receita).' sem receita medida',
                'apoio_tom' => $resumo->receita_medida ? null : 'ambar'],
            ['rotulo' => 'Margem', 'valor' => Dinheiro::brl((float) $resumo->margem),
                'tom' => (float) $resumo->margem < 0 ? 'vermelho' : 'verde', 'apoio' => 'receita − custo',
                'titulo' => 'Só clientes: contas internas (admin, e-mail do domínio próprio, smoke) ficam fora do dinheiro, como no painel admin.'],
        ];
        // Uso nosso fica fora da margem, mas não some: é dinheiro que saiu.
        if ((int) $resumo->lotes_internos > 0) {
            $cartoes[] = ['rotulo' => 'Uso interno', 'valor' => Dinheiro::brl((float) $resumo->custo_interno),
                'apoio' => self::numero((int) $resumo->lotes_internos).' '.((int) $resumo->lotes_internos === 1 ? 'pedido' : 'pedidos'),
                'titulo' => 'Lotes de contas internas: fora do custo, do cobrado e da margem ao lado.'];
        }

        return $cartoes;
    }

    /** @return list<Cartao> */
    public static function certidoes(object $contagem, object $resumo): array
    {
        return [
            ['rotulo' => 'Em monitoramento', 'valor' => self::numero($contagem->ativos), 'tom' => 'verde'],
            ['rotulo' => 'Pausadas', 'valor' => self::numero($contagem->pausados), 'tom' => $contagem->pausados > 0 ? 'ambar' : null],
            ['rotulo' => 'Encerradas', 'valor' => self::numero($contagem->encerrados)],
            ['rotulo' => 'Disparos', 'valor' => self::numero((int) $resumo->lotes), 'apoio' => 'no período'],
            ['rotulo' => 'Cobrado', 'valor' => Dinheiro::brl((float) $resumo->cobrado), 'apoio' => 'nos disparos'],
        ];
    }

    /** @return list<Cartao> */
    public static function processos(object $contagem, object $resumo, float $custo): array
    {
        $tipo = $contagem->por_tipo;

        return [
            ['rotulo' => 'Em monitoramento', 'valor' => self::numero($contagem->ativos), 'tom' => 'verde',
                'apoio' => $tipo['processo'].' '.($tipo['processo'] === 1 ? 'processo' : 'processos')
                    .' · '.$tipo['parte'].' '.($tipo['parte'] === 1 ? 'parte' : 'partes')
                    .' · '.$tipo['oab'].' OAB'],
            ['rotulo' => 'Pausados', 'valor' => self::numero($contagem->pausados), 'tom' => $contagem->pausados > 0 ? 'ambar' : null],
            ['rotulo' => 'Encerrados', 'valor' => self::numero($contagem->encerrados)],
            ['rotulo' => 'Verificações', 'valor' => self::numero((int) $resumo->verificacoes),
                'apoio' => (int) $resumo->com_novidade.' com novidade'],
            ['rotulo' => 'Sem resposta', 'valor' => self::numero((int) $resumo->sem_resposta),
                'tom' => (int) $resumo->sem_resposta > 0 ? 'vermelho' : null, 'apoio' => 'ou adiadas'],
            ['rotulo' => 'Cobrado líquido', 'valor' => Dinheiro::brl((float) $resumo->liquido),
                'apoio' => 'custo '.Dinheiro::brl($custo),
                'titulo' => 'Cobrado '.Dinheiro::brl((float) $resumo->cobrado).' − estornado '.Dinheiro::brl((float) $resumo->estornado)
                    .'. Custo: ledger provedor_custos, origem monitoramento e vigilância de parte, no mesmo recorte.'
                    .((int) $resumo->sem_valor > 0 ? ' '.(int) $resumo->sem_valor.' verificação(ões) sem valor registrado.' : '')],
        ];
    }

    /** @return list<Cartao> */
    public static function fora(object $resumo, string $hrefSemCliente): array
    {
        return [
            ['rotulo' => 'Chamadas', 'valor' => self::numero((int) $resumo->chamadas)],
            ['rotulo' => 'Custo', 'valor' => Dinheiro::brl((float) $resumo->custo)],
            ['rotulo' => 'Sem cliente', 'valor' => self::numero((int) $resumo->sem_cliente),
                'tom' => (int) $resumo->sem_cliente > 0 ? 'vermelho' : null,
                'apoio' => Dinheiro::brl((float) $resumo->custo_sem_cliente), 'href' => $hrefSemCliente,
                'titulo' => 'Chamada sem lote nem conta, fora das origens conhecidas.'],
        ];
    }

    private static function numero(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }
}
