<?php

namespace App\Services\Consultas\Contracts;

/**
 * A fonte cuja etapa 1 é HUMANA declara aqui **onde** o operador entra e **o que** ele faz lá.
 *
 * 🔴 Existe porque o contrário já aconteceu: em 2026-09-09 a fila de atendimento assistido mostrava
 * o número do pedido, o CPF/CNPJ do consulente e um campo de protocolo — e mais nada. Nem o link do
 * portal, nem os passos, nem **o dado que endereça a consulta**. A UNAI e a SVMA são emitidas sobre
 * o IMÓVEL, pelo SQL; quem fosse protocolar teria de caçar o número fora da tela. Seis fontes na
 * mesma situação, cada uma com um balcão diferente (SP156, SEI do IEF/MG, cartório de registro
 * civil, CETESB), e o conhecimento de qual é qual vivia só na cabeça de quem construiu.
 *
 * 🔴 **O roteiro mora na FONTE, nunca numa lista no blade.** É a mesma lição do `PaletteRegistry` e
 * do `AbasConta`: lista paralela num template envelhece calada, e fonte assistida nova nasceria sem
 * instrução sem ninguém perceber — que é exatamente como este buraco surgiu. Implementar esta
 * interface é o que faz a tela do operador saber ensinar.
 *
 * ⚠️ **Nada aqui é credencial.** O roteiro é público: endereço do portal e a sequência de cliques.
 * Login e senha do operador não passam por aqui e não vão para a tela.
 */
interface FonteAtendimentoAssistido
{
    /**
     * Endereço onde o pedido é protocolado. É um link que o operador clica.
     *
     * Sempre o ponto de ENTRADA do serviço (a página do serviço no portal), nunca a home do órgão:
     * a diferença é o operador chegar na tela certa ou caçar o serviço num menu.
     */
    public function portalOperador(): string;

    /**
     * O nome do órgão/balcão que emite, como o operador o encontra na origem.
     *
     * Serve ao caso em que o portal é compartilhado por vários serviços (o SP156 atende a cidade
     * inteira): sem isto, dois pedidos de fontes diferentes chegam com o mesmo link e nenhuma pista
     * de para onde ir depois de entrar.
     */
    public function balcaoOperador(): string;

    /**
     * Os passos, na ordem, em linguagem de quem vai executar.
     *
     * Curto e imperativo — cada item é uma ação. Não é documentação do produto: é o que a pessoa lê
     * às 9h da manhã com a fila aberta.
     *
     * @return list<string>
     */
    public function passosOperador(): array;

    /**
     * O que o operador precisa ter em mãos, com o rótulo que a ORIGEM usa no formulário.
     *
     * 🔴 A chave é a do `params()` da fonte e o valor é o rótulo — e o rótulo tem de ser o da
     * origem, não o nosso. O SP156 pede "Código de Contribuinte"; chamar de "SQL" na tela do
     * operador o faria procurar um campo que não existe no formulário.
     *
     * 🔴 **O PRIMEIRO campo é o SUJEITO da consulta, e a ordem aqui não é estética.** É ele que a
     * tela põe em destaque, porque é o que se digita na origem para achar o que se procura. Na UNAI
     * e na SVMA isso é o IMÓVEL (o Código de Contribuinte) — **não** o CPF/CNPJ de quem consulta;
     * no óbito é o NOME do falecido. A fila liderava com o documento do consulente e mandava o
     * operador procurar o imóvel no rodapé do card: ele lia em destaque um número que não serve
     * para pesquisar nada naquele portal.
     *
     * @return array<string, string>
     */
    public function camposOperador(): array;
}
