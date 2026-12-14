<?php

namespace App\Support\Landing;

/**
 * Os seis assuntos da home ("O que você descobre") aplicados ao catálogo público, para o filtro do
 * catálogo em janela (09/12/2026). Pessoas e Empresas seguem o documento que a fonte aceita (CPF ou
 * CNPJ); os outros quatro seguem o GRUPO da fonte, com exceção por chave quando o grupo é largo
 * demais (o histórico veicular mora em "Patrimônio e ativos").
 *
 * Grupo novo no catálogo não entra em assunto nenhum sozinho: continua achável por Pessoas/Empresas
 * e pela busca. Se um rótulo de grupo mudar, o teste unitário quebra de propósito.
 */
final class AssuntosCatalogo
{
    public const ROTULOS = [
        'pessoas' => 'Pessoas',
        'empresas' => 'Empresas',
        'imoveis' => 'Imóveis',
        'veiculos' => 'Veículos',
        'juridico' => 'Jurídico',
        'dividas' => 'Dívidas e restrições',
    ];

    private const POR_GRUPO = [
        'imoveis' => ['Registro de imóveis', 'Imóvel rural'],
        'juridico' => ['Certidões judiciais', 'Pesquisa processual'],
        'dividas' => ['Passivo e insolvência', 'Integridade e sanções', 'Ambiental'],
    ];

    private const POR_CHAVE = [
        'veiculos' => ['historico_veicular'],
    ];

    /**
     * Chip de "Explore por assunto" (chave de `advocacia.grupos`) que a tela inicial pré-marca ao
     * abrir Consultas por um assunto. Empresas e Veículos não têm chip próprio: Empresas lê pelo
     * documento, e Veículos abre a entrada da placa.
     */
    private const CHIP_NO_CATALOGO = [
        'pessoas' => 'pessoa_fisica',
        'imoveis' => 'imoveis_registro',
        'juridico' => 'judicial',
        'dividas' => 'passivo',
    ];

    public static function chipNoCatalogo(?string $assunto): ?string
    {
        return self::CHIP_NO_CATALOGO[(string) $assunto] ?? null;
    }

    /**
     * @param  array{chave:string, grupo:string, tipos_pessoa:list<string>}  $fonte
     * @return list<string>
     */
    public static function de(array $fonte): array
    {
        $tipos = (array) ($fonte['tipos_pessoa'] ?? []);
        $assuntos = [];
        foreach (array_keys(self::ROTULOS) as $assunto) {
            $casa = match ($assunto) {
                'pessoas' => in_array('PF', $tipos, true),
                'empresas' => in_array('PJ', $tipos, true),
                default => in_array($fonte['grupo'] ?? '', self::POR_GRUPO[$assunto] ?? [], true)
                    || in_array($fonte['chave'] ?? '', self::POR_CHAVE[$assunto] ?? [], true),
            };
            if ($casa) {
                $assuntos[] = $assunto;
            }
        }

        return $assuntos;
    }

    /**
     * @param  iterable<array{chave:string, grupo:string, tipos_pessoa:list<string>}>  $fontes
     * @return array<string, int>
     */
    public static function contagens(iterable $fontes): array
    {
        $total = array_fill_keys(array_keys(self::ROTULOS), 0);
        foreach ($fontes as $fonte) {
            foreach (self::de($fonte) as $assunto) {
                $total[$assunto]++;
            }
        }

        return $total;
    }
}
