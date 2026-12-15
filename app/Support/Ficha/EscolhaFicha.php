<?php

namespace App\Support\Ficha;

/**
 * As fichas do início, "O que você vai fazer?" (cartões, desenho aprovado pelo Felipe no canvas, 10/12/2026).
 *
 * Regras:
 * - as opções seguem o andamento do negócio: "Antes do negócio" (comprar, captar, alugar), em cartões com o
 *   que cada ficha confere em ícones (`confere`), e "Depois do sinal" (vigia e kit da escritura), numa linha
 *   abaixo. Nos cartões, a ordem é pessoa, assunto principal, Processos e complemento. Ficha com o portão
 *   fechado aparece "Em breve", sem pedir;
 * - a folha de exemplo do PDF saiu daqui e foi para o topo, que a mostra animada (`TopoFicha`);
 * - sem preço nem valor em reais: o início só fala de dinheiro na seção de planos;
 * - "Quais imóveis essa pessoa tem?" não é opção: vira link abaixo (bens por CPF é investigação).
 * Texto lido pelo cliente, sem travessão.
 */
final class EscolhaFicha
{
    public const GRUPOS = ['antes' => 'Antes do negócio', 'depois' => 'Depois do sinal'];

    /** Ícone da linha da folha por tom (nomes de `ficha.partials.icone`), usado pelo palco do topo. */
    public const ICONE_TOM = ['verde' => 'certo-circulo', 'amarelo' => 'triangulo', 'vermelho' => 'alerta', 'info' => 'info'];

    /** A ficha que fica fora da escolha e vira link abaixo dela. */
    public const BENS = 'imoveis-da-pessoa';

    /**
     * @return array<string, array{grupo: string, rotulo: string, curto: string, confere: list<array{0: string, 1: string}>}>
     */
    public static function opcoes(): array
    {
        return [
            'posso-comprar' => [
                'grupo' => 'antes', 'rotulo' => 'Vou comprar ou vender', 'curto' => 'Comprar ou vender',
                'confere' => [['perfil', 'Vendedor'], ['livro', 'Matrícula'], ['balanca', 'Processos'], ['recibo', 'IPTU']],
            ],
            'pronto-para-anunciar' => [
                'grupo' => 'antes', 'rotulo' => 'Vou captar um imóvel', 'curto' => 'Captar',
                'confere' => [['perfil', 'Dono'], ['cadeado', 'Ônus'], ['balanca', 'Processos'], ['recibo', 'IPTU']],
            ],
            'posso-alugar' => [
                'grupo' => 'antes', 'rotulo' => 'Vou alugar', 'curto' => 'Alugar',
                'confere' => [['perfil', 'Inquilino'], ['cartao', 'Crédito'], ['balanca', 'Processos'], ['casa', 'Fiador']],
            ],
            'vigia-ate-a-escritura' => ['grupo' => 'depois', 'rotulo' => 'Vou acompanhar até assinar', 'curto' => 'Até a escritura', 'confere' => []],
            'kit-da-escritura' => ['grupo' => 'depois', 'rotulo' => 'Vou para a escritura', 'curto' => 'Escritura', 'confere' => []],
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
