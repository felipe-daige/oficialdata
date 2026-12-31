<?php

namespace App\Support\Pdf;

/** Textos do resultado por fonte e desfecho. A mesma frase serve no papel e na tela. */
final class FrasesResultado
{
    private const PADRAO = [
        'Consta' => 'A fonte apontou uma ocorrência na consulta.',
        'Nada Consta' => 'Nenhuma ocorrência no recorte consultado.',
        'Encontrado' => 'A fonte devolveu dados para a busca informada.',
        'Não Encontrado' => 'Nenhum registro no recorte consultado.',
        'Sem Emissão' => 'A fonte respondeu sem emitir a certidão. Isso não indica débito.',
        'Em Andamento' => 'A fonte recebeu o pedido e ainda prepara a resposta.',
        'Fora do Ar' => 'A fonte não respondeu no momento da consulta.',
    ];

    /** A palavra que o papel mostra para o estado, a mesma do selo da tela. */
    public static function rotulo(string $estado): string
    {
        return $estado === 'Fora do Ar' ? 'Sem Resposta' : $estado;
    }

    // Fontes processuais entre as 20 mais consultadas. O alcance é o do sistema e grau consultados.
    private const TRIBUNAIS = [
        'tjmg_eproc_primeiro_grau' => 'eproc do TJMG, 1º grau',
        'trf6_eproc_processos' => 'eproc do TRF6',
        'tjsp_esaj_primeiro_grau' => 'e-SAJ do TJSP, 1º grau',
        'tjsp_esaj_segundo_grau' => 'e-SAJ do TJSP, 2º grau',
        'tjms_esaj_segundo_grau' => 'e-SAJ do TJMS, 2º grau',
        'tjsc_eproc_primeiro_grau' => 'eproc do TJSC, 1º grau',
        'tjsc_eproc_segundo_grau' => 'eproc do TJSC, 2º grau',
        'trf4_processos_primeiro_grau' => 'TRF4, 1º grau',
        'trf4_processos_segundo_grau' => 'TRF4, 2º grau',
        'tjmg_eproc_segundo_grau' => 'eproc do TJMG, 2º grau',
        'tjmt_processos' => 'TJMT',
    ];

    private const FONTES = [
        'cnd_estadual' => [
            'Nada Consta' => 'A Fazenda estadual atesta regularidade no período da certidão.',
            'Consta' => 'A Fazenda estadual emitiu uma certidão positiva.',
            'Sem Emissão' => 'A Fazenda estadual respondeu sem emitir a certidão.',
        ],
        'cadastro' => [
            'Encontrado' => 'A Receita Federal identificou a empresa pelo CNPJ.',
            'Não Encontrado' => 'Nenhuma empresa localizada com o CNPJ informado.',
        ],
        'bcb_valores_receber' => [
            'Encontrado' => 'O Banco Central indicou valores a receber.',
            'Não Encontrado' => 'O Banco Central não localizou valores a receber.',
        ],
        'investigativa_cpf' => [
            'Encontrado' => 'Vínculos associados ao CPF na base consultada.',
            'Não Encontrado' => 'A base consultada não localizou dados para este CPF.',
        ],
        'cndt' => [
            'Nada Consta' => 'A certidão atesta regularidade perante a Justiça do Trabalho.',
            'Consta' => 'O TST apontou pendências trabalhistas na certidão.',
            'Sem Emissão' => 'O TST respondeu sem emitir a certidão trabalhista.',
        ],
        'pesquisa_previa_bens' => [
            'Encontrado' => 'A pesquisa não confirma propriedade atual.',
            'Não Encontrado' => 'A pesquisa não comprova ausência de imóveis.',
        ],
        'cnd_federal' => [
            'Nada Consta' => 'A Receita e a PGFN atestam regularidade fiscal federal.',
            'Consta' => 'A Receita e a PGFN emitiram uma certidão positiva.',
            'Sem Emissão' => 'A Receita não emitiu a certidão online. Isso não indica débito.',
        ],
        'participacao_societaria' => [
            'Encontrado' => 'Vínculos com empresas na base de sócios da Receita.',
            'Não Encontrado' => 'Nenhum vínculo na competência e no critério pesquisados.',
        ],
        'crf_fgts' => [
            'Nada Consta' => 'A Caixa atesta regularidade do empregador perante o FGTS.',
            'Consta' => 'A Caixa apontou pendências relativas ao FGTS.',
            'Sem Emissão' => 'A Caixa respondeu sem emitir o certificado do FGTS.',
        ],
        'pgfn_devedores' => [
            'Consta' => 'Dívidas com a União em cobrança pela PGFN.',
            'Nada Consta' => 'O documento não aparece na lista consultada da PGFN.',
        ],
        'protestos' => [
            'Consta' => 'Títulos protestados nos cartórios consultados.',
            'Nada Consta' => 'Nenhum protesto nos cartórios consultados.',
        ],
    ];

    public static function de(string $chave, string $estado): string
    {
        if (isset(self::TRIBUNAIS[$chave])) {
            $origem = self::TRIBUNAIS[$chave];

            return match ($estado) {
                'Encontrado' => "Processos localizados no {$origem}.",
                'Não Encontrado' => "Nenhum processo localizado no {$origem}.",
                default => self::PADRAO[$estado],
            };
        }

        return self::FONTES[$chave][$estado] ?? self::PADRAO[$estado];
    }
}
