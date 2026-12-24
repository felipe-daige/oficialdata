<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoMultiFonte;
use App\Services\Api\Kyc\ResultadoKycEmpresa;
use App\Support\Kyc\ComposicaoKycEmpresa;

/**
 * KYC de empresa: um CNPJ, cadastro, dívida ativa, cobranças, trabalhista e processos numa chamada.
 *
 * Multi-fonte como a busca nacional (`chaveFonte()` nulo; o lote se identifica por
 * `resultado_resumo.api_slug`). Só admin até o smoke pago de ponta a ponta.
 *
 * Spec: docs/plataforma/api/kyc-empresa.md.
 */
class EspecificacaoKycEmpresa extends EspecificacaoApiBase implements EspecificacaoMultiFonte
{
    public const SLUG = 'kyc-empresa';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function chaveFonte(): ?string
    {
        return null;
    }

    public function somenteAdmin(): bool
    {
        return true;
    }

    public function fontesPara(string $tipoPessoa, int $userId): array
    {
        return $tipoPessoa === 'PJ' ? ComposicaoKycEmpresa::fontes() : [];
    }

    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    public function nome(): string
    {
        return 'KYC de empresa';
    }

    public function resumo(): string
    {
        return 'Cadastro, dívida ativa, cobranças, débitos trabalhistas e processos de um CNPJ numa chamada só.';
    }

    public function descricao(): array
    {
        return [
            'Uma chamada consulta o CNPJ na Receita, na dívida ativa da União, no bureau de crédito Quod, '
                .'na certidão trabalhista e nos processos dos tribunais pelo CNJ, e devolve um veredito com a '
                .'contagem por bloco.',
            'A consulta é assíncrona: o aceite devolve um protocolo, e o resultado se acompanha em '
                .'`GET /v1/consultas/{protocolo}`.',
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CNPJ da empresa, com ou sem máscara. Só CNPJ.',
                'exemplo' => '19131243000197',
            ],
            [
                'nome' => 'blocos',
                'tipo' => 'array',
                'obrigatorio' => false,
                'descricao' => 'Partes a consultar: `dividas`, `cobrancas`, `trabalhista`, `processos`. O `cadastro` '
                    .'entra sempre e não é cobrado. Omitido, vêm todas. É preciso ao menos uma parte paga.',
                'exemplo' => ['cobrancas', 'processos'],
            ],
            [
                'nome' => 'cliente_id',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'A quem a empresa consultada fica associada no seu cadastro. Omitido, vale a empresa própria.',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'protocolo', 'tipo' => 'string', 'descricao' => 'Protocolo da consulta.'],
            ['caminho' => 'documento', 'tipo' => 'string', 'descricao' => 'CNPJ consultado, mascarado (`***0197`).'],
            ['caminho' => 'consultado_em', 'tipo' => 'string', 'descricao' => 'Quando a consulta rodou.', 'nulo' => true],
            ['caminho' => 'partes', 'tipo' => 'array', 'descricao' => 'Partes pagas pedidas.'],
            ['caminho' => 'devolvido', 'tipo' => 'number', 'descricao' => 'Valor que voltou ao saldo pelas partes não consultadas.'],
            ['caminho' => 'veredito', 'tipo' => 'string', 'descricao' => '`sem_apontamentos`, `com_apontamentos` ou `incompleto` (alguma parte sem resposta).'],
            ['caminho' => 'resumo', 'tipo' => 'string', 'descricao' => 'Frase pronta com a contagem por bloco.'],
            ['caminho' => 'blocos.{parte}.situacao', 'tipo' => 'string', 'descricao' => '`consultado` ou `nao_consultado`. Bloco não consultado não traz contagem.'],
            ['caminho' => 'blocos.{parte}.apontamento', 'tipo' => 'boolean', 'descricao' => '`true` quando o bloco tem apontamento.', 'nulo' => true],
            ['caminho' => 'blocos.processos.itens', 'tipo' => 'array', 'descricao' => 'Processos encontrados, com o tribunal de cada um.', 'nulo' => true],
            ['caminho' => 'blocos.processos.tribunais_nao_consultados', 'tipo' => 'array', 'descricao' => 'Tribunais sem resposta, não cobrados.', 'nulo' => true],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197'];
    }

    public function exemploResposta(): array
    {
        return [
            'protocolo' => '4711',
            'documento' => '***0197',
            'consultado_em' => '2026-12-23T14:02:10-03:00',
            'partes' => ['dividas', 'cobrancas', 'trabalhista', 'processos'],
            'devolvido' => 0.0,
            'veredito' => 'sem_apontamentos',
            'resumo' => 'sem processos, sem cobranças, sem dívida ativa, sem débitos trabalhistas',
            'blocos' => [
                'cadastro' => ['situacao' => 'consultado', 'apontamento' => false, 'razao_social' => 'Empresa Exemplo Ltda', 'situacao_cadastral' => 'ATIVA'],
                'dividas' => ['situacao' => 'consultado', 'apontamento' => false, 'quantidade' => 0],
                'cobrancas' => ['situacao' => 'consultado', 'apontamento' => false],
                'trabalhista' => ['situacao' => 'consultado', 'apontamento' => false, 'certidao' => 'Negativa'],
                'processos' => ['situacao' => 'consultado', 'apontamento' => false, 'parcial' => false, 'quantidade' => 0],
            ],
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Parte sem resposta não é cobrada',
                'nivel' => 'info',
                'paragrafos' => [
                    'Cada CNPJ tem prazo de 5 minutos, contados do início do processamento dele. O que não responder a tempo, ou falhar na origem, sai como '
                        .'`nao_consultado` e o valor da parte volta ao saldo. Parte sem resposta nunca vira "nada consta".',
                ],
            ],
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Cobranças vêm de base privada de crédito e processos vêm de pesquisa pública. O resultado apoia a '
                        .'decisão, sem fé pública.',
                ],
            ],
        ];
    }

    /** @param  list<string>  $partes */
    public function projetarResposta(array $dados, array $partes = []): array
    {
        return ResultadoKycEmpresa::projetar($dados, $partes);
    }

    /** Preço publicado = o pacote; fechada, "a definir" como toda spec. */
    public function precos(array $contexto = []): array
    {
        return ['BR' => $this->integravel() ? round((float) config('api.kyc_empresa.preco'), 2) : null];
    }

    public function limites(): array
    {
        $medido = app(LatenciaFonteService::class)->medirApi(self::SLUG);

        return [
            'latencia_p50_s' => $medido['latencia_p50_s'],
            'latencia_p95_s' => $medido['latencia_p95_s'],
            'teto_hora' => null,
            'timeout_maximo_s' => (int) config('api.kyc_empresa.prazo_segundos'),
            'intervalo_consulta_segundos' => 30,
        ];
    }
}
