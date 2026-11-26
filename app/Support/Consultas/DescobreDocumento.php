<?php

namespace App\Support\Consultas;

/**
 * Fonte que PRODUZ o CPF a partir do nome não se oferece a um alvo que já é um CPF.
 *
 * 🔴 Conversa 50 (26/11/2026, Felipe): "diversas vezes investigo a pessoa e vem essa fonte CPF pelo nome
 * completo quando já tem o CPF". A regra é de OFERTA, num lugar só: tela de Consultas, catálogo, roteiro e
 * cesta da Clara. O contrato operacional da fonte (`aceitaPessoa`) segue PF e PJ de propósito: a API e o
 * canvas a usam com o documento do alvo da investigação e o nome de OUTRA pessoa (o sócio, a parte), e
 * para alvo empresa a oferta continua (achar o CPF do sócio que assinou o contrato).
 */
final class DescobreDocumento
{
    public const FONTES = ['busca_cpf_por_nome'];

    public static function descobreCpf(string $chave): bool
    {
        return in_array($chave, self::FONTES, true);
    }

    /**
     * Tipos de alvo a que a TELA oferece a fonte: quem descobre o CPF sai de PF.
     *
     * @param  list<string>  $tipos
     * @return list<string>
     */
    public static function tiposDeOferta(string $chave, array $tipos): array
    {
        return self::descobreCpf($chave) ? array_values(array_diff($tipos, ['PF'])) : array_values($tipos);
    }

    public static function motivo(): string
    {
        return 'O CPF deste alvo já é conhecido: a busca pelo nome serve para quem ainda não tem o documento.';
    }
}
