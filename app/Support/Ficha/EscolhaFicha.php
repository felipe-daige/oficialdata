<?php

namespace App\Support\Ficha;

/** Situações e itens conferidos nos relatórios do início e da conta. */
final class EscolhaFicha
{
    /** Ícone da linha da folha por tom (nomes de `ficha.partials.icone`), usado pelo palco do topo. */
    public const ICONE_TOM = ['verde' => 'certo-circulo', 'amarelo' => 'triangulo', 'vermelho' => 'alerta', 'info' => 'info'];

    /** @return array<string, array{situacao: string, frase: string, confere: list<array{0: string, 1: string}>}> */
    public static function opcoes(): array
    {
        return [
            'posso-comprar' => ['situacao' => 'Vou comprar ou vender', 'frase' => 'Diz se dá para fechar negócio e o que resolver antes de assinar.',
                'confere' => [['perfil', 'Vendedor'], ['livro', 'Matrícula'], ['balanca', 'Processos'], ['recibo', 'IPTU']]],
            'pronto-para-anunciar' => ['situacao' => 'Vou captar um imóvel', 'frase' => 'Mostra o que pode travar a venda e entrega o texto do anúncio.',
                'confere' => [['perfil', 'Dono'], ['cadeado', 'Ônus'], ['balanca', 'Processos'], ['recibo', 'IPTU']]],
            'posso-alugar' => ['situacao' => 'Vou alugar', 'frase' => 'Confere inquilino e fiador e sugere a garantia do contrato.',
                'confere' => [['perfil', 'Inquilino'], ['cartao', 'Crédito'], ['balanca', 'Processos'], ['casa', 'Fiador']]],
            'vigia-ate-a-escritura' => ['situacao' => 'Já dei o sinal', 'frase' => 'Avisa se aparecer problema entre o sinal e a assinatura.',
                'confere' => [['balanca', 'Processos'], ['alerta', 'Protestos'], ['livro', 'Matrícula'], ['sino', 'Avisos']]],
            'kit-da-escritura' => ['situacao' => 'Vou para a escritura', 'frase' => 'As certidões que o tabelião pede, emitidas e reunidas num PDF.',
                'confere' => [['certificado', 'Inteiro teor'], ['balanca', 'Cíveis'], ['predio', 'Trabalhista'], ['recibo', 'IPTU']]],
            'imoveis-da-pessoa' => ['situacao' => 'Vou investigar uma pessoa', 'frase' => 'Onde o CPF ou CNPJ aparece em cartórios e cadastros de bens.',
                'confere' => [['casa', 'Cartórios'], ['mapa', 'Terras rurais'], ['predio', 'Da União'], ['dinheiro', 'A receber']]],
        ];
    }
}
