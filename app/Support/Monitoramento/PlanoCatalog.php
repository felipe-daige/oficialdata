<?php

namespace App\Support\Monitoramento;

use App\Support\Kyc\ComposicaoKycEmpresa;

final class PlanoCatalog
{
    /**
     * Catálogo canônico dos planos de consulta CNPJ.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'codigo' => 'gratuito',
                'nome' => 'Gratuito',
                'descricao' => 'Cartão de visita do CNPJ: confirma que a empresa existe, está ativa e tem endereço válido',
                'consultas_incluidas' => [
                    'situacao_cadastral',
                    'dados_cadastrais',
                    'endereco',
                ],
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 0.0,
                'is_gratuito' => true,
                'is_active' => true,
                'ordem' => 1,
            ],
            [
                'codigo' => 'validacao',
                'nome' => 'Validação',
                'descricao' => 'Raio-X cadastral completo com parecer fiscal automático: regime tributário, histórico no Simples, QSA detalhado, CNAEs secundários e sinalizações para o contador',
                'consultas_incluidas' => [
                    'situacao_cadastral',
                    'dados_cadastrais',
                    'endereco',
                    'cnaes',
                    'cnaes_secundarios',
                    'qsa',
                    'qsa_detalhado',
                    'regime_tributario',
                    'historico_simples',
                    'capital_social',
                    'natureza_juridica',
                    'porte',
                    'data_inicio_atividade',
                    'parecer_fiscal',
                ],
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 3.00,
                'is_gratuito' => false,
                'is_active' => true,
                'ordem' => 2,
            ],
            [
                'codigo' => 'licitacao',
                'nome' => 'Licitação',
                'descricao' => 'Validação com CND Federal para editais e contratos',
                'consultas_incluidas' => [
                    'situacao_cadastral',
                    'dados_cadastrais',
                    'endereco',
                    'cnaes',
                    'qsa',
                    'regime_tributario',
                    'cnd_federal',
                    'crf_fgts',
                    'cndt',
                ],
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 3, 'chave' => 'certidoes_federais', 'label' => 'Certidões Federais'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 4.00,
                'is_gratuito' => false,
                'is_active' => true,
                'ordem' => 3,
            ],
            [
                'codigo' => 'compliance',
                'nome' => 'Compliance',
                'descricao' => 'Regularidade fiscal e trabalhista completa',
                'consultas_incluidas' => [
                    'situacao_cadastral',
                    'dados_cadastrais',
                    'endereco',
                    'cnaes',
                    'qsa',
                    'regime_tributario',
                    'sintegra',
                    'cnd_federal',
                    'crf_fgts',
                    'cndt',
                    'cnd_estadual',
                    'cnd_municipal',
                ],
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 3, 'chave' => 'certidoes_federais', 'label' => 'Certidões Federais'],
                    ['numero' => 4, 'chave' => 'certidoes_estaduais', 'label' => 'Certidões Estaduais/Municipais'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 5.00,
                'is_gratuito' => false,
                'is_active' => true,
                'ordem' => 4,
            ],
            [
                'codigo' => 'due_diligence',
                'nome' => 'Due Diligence',
                'descricao' => 'Compliance ampliado com certidões federais, estaduais e municipais',
                'consultas_incluidas' => [
                    'situacao_cadastral',
                    'dados_cadastrais',
                    'endereco',
                    'cnaes',
                    'qsa',
                    'regime_tributario',
                    'sintegra',
                    'cnd_federal',
                    'crf_fgts',
                    'cndt',
                    'cnd_estadual',
                    'cnd_municipal',
                ],
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 3, 'chave' => 'certidoes_federais', 'label' => 'Certidões Federais'],
                    ['numero' => 4, 'chave' => 'certidoes_estaduais', 'label' => 'Certidões Estaduais/Municipais'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 7.00,
                'is_gratuito' => false,
                'is_active' => false,
                'ordem' => 5,
            ],
            [
                'codigo' => 'enterprise',
                'nome' => 'Enterprise',
                'descricao' => 'Raio-X completo do CNPJ',
                'consultas_incluidas' => [
                    'situacao_cadastral',
                    'dados_cadastrais',
                    'endereco',
                    'cnaes',
                    'qsa',
                    'regime_tributario',
                    'sintegra',
                    'cnd_federal',
                    'crf_fgts',
                    'cnd_estadual',
                    'cnd_municipal',
                    'cndt',
                ],
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 3, 'chave' => 'certidoes_federais', 'label' => 'Certidões Federais'],
                    ['numero' => 4, 'chave' => 'certidoes_estaduais', 'label' => 'Certidões Estaduais/Municipais'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 2.40,
                'is_gratuito' => false,
                'is_active' => false,
                'ordem' => 99,
            ],
            // KYC de empresa: só a entrada de catálogo (nome, descrição). 🔴 `is_active` false PARA SEMPRE:
            // ligado, entra nas listas de plano e nos aceites antigos, que cobram `custo_creditos` fixo e
            // rodam tudo sem prazo. Quem vende é a tela própria e a API, pelo `PrecoKyc`; quem abre é a
            // spec (`EspecificacaoKycEmpresa`).
            [
                'codigo' => 'kyc_empresa',
                'nome' => 'KYC de empresa',
                'descricao' => 'Processos, cobranças, dívidas e débito trabalhista do CNPJ, com 5 minutos por CNPJ a partir do início do processamento dele',
                'consultas_incluidas' => ComposicaoKycEmpresa::fontes(),
                'etapas' => [
                    ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
                    ['numero' => 2, 'chave' => 'cadastrais', 'label' => 'Dados cadastrais'],
                    ['numero' => 3, 'chave' => 'dividas_cobrancas', 'label' => 'Dívidas e cobranças'],
                    ['numero' => 4, 'chave' => 'processos', 'label' => 'Processos'],
                    ['numero' => 0, 'chave' => 'finalizacao', 'label' => 'Salvando resultados'],
                ],
                'custo_creditos' => 2.90,
                'is_gratuito' => false,
                'is_active' => false,
                'ordem' => 6,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function forCodigo(?string $codigo): ?array
    {
        if ($codigo === null || $codigo === '') {
            return null;
        }

        foreach (self::definitions() as $definition) {
            if ($definition['codigo'] === $codigo) {
                return $definition;
            }
        }

        return null;
    }
}
