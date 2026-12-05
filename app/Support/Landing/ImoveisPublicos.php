<?php

namespace App\Support\Landing;

/**
 * Página pública "Imóveis e cartório" (`/solucoes/imoveis`, 04/12/2026): o que se vende do registro de imóveis,
 * agrupado pela necessidade do cliente. Texto das seções vem de `FerramentasPublicas::all()['imoveis']['opcoes']`;
 * os produtos, preço e "Em breve" vêm vivos de `ResumoFontesPublicas::catalogoPublico()`. Chave fora do catálogo
 * público (sem card, ou desativada no admin) simplesmente não aparece: nunca card vazio.
 */
final class ImoveisPublicos
{
    /** Ordem dentro de cada seção = ordem de leitura. Uma chave aparece numa seção só. */
    private const CHAVES = [
        'descobrir' => [
            'pesquisa_previa_bens', 'pesquisa_previa_nacional', 'registradores_pesquisa_qualificada', 'spu_dados_imoveis',
        ],
        'matricula' => [
            'registradores_matricula', 'registradores_certidao', 'registradores_certidao_situacao_juridica',
            'registradores_cadeia_dominial',
        ],
        'certidoes' => [
            'registradores_certidao_onus', 'registradores_certidao_vintenaria', 'registradores_certidao_propriedade',
            'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao', 'registradores_certidao_quesitos',
            'registradores_certidao_transcricao', 'registradores_documento_arquivado', 'registradores_certidao_pacto',
            'registradores_certidao_condominio', 'registradores_certidao_livro3_garantias',
            'registradores_certidao_livro3_auxiliar', 'registradores_certidao_agronegocio', 'spu_certidao_imoveis',
            'cnib_indisponibilidade',
        ],
        'vigiar' => ['registradores_monitor_registral'],
        'registrar' => ['registradores_eprotocolo'],
        'prefeitura-rural' => [
            'cnd_imovel_municipal', 'geosampa_imovel_notificado', 'car_imovel', 'car_demonstrativo', 'cafir_imovel',
        ],
    ];

    /**
     * @return list<array{ancora: string, rotulo: string, titulo: string, texto: string, itens: list<array<string, mixed>>}>
     */
    public static function secoes(): array
    {
        $catalogo = array_column(ResumoFontesPublicas::catalogoPublico(), null, 'chave');
        $secoes = [];

        foreach (FerramentasPublicas::all()['imoveis']['opcoes'] as [$ancora, $rotulo, $titulo, $texto]) {
            $itens = array_values(array_filter(array_map(
                fn (string $chave) => $catalogo[$chave] ?? null,
                self::CHAVES[$ancora] ?? [],
            )));
            if ($itens !== []) {
                $secoes[] = ['ancora' => $ancora, 'rotulo' => $rotulo, 'titulo' => $titulo, 'texto' => $texto, 'itens' => $itens];
            }
        }

        return $secoes;
    }
}
