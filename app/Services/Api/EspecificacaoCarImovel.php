<?php

namespace App\Services\Api;

/**
 * CAR — dados e polígono do imóvel no Cadastro Ambiental Rural, pelo número do CAR.
 *
 * Operação NOSSA desde 2026-10-20: a fonte lê o WFS público do GeoServer do SICAR
 * (`SicarWfsProvider`), sem provedor no meio, sem captcha e sem RPA. Antes disso era revenda
 * InfoSimples e não podia estar neste catálogo. Contrato: `docs/provedores/sicar/README.md`.
 *
 * 🔴 `integravel()` acompanha o provider: se a fonte voltar para a revenda por env, a porta fecha
 * junto — revenda não entra neste catálogo.
 */
class EspecificacaoCarImovel extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'car-imovel';
    }

    public function chaveFonte(): ?string
    {
        return 'car_imovel';
    }

    public function nome(): string
    {
        return 'CAR — dados e polígono do imóvel';
    }

    public function resumo(): string
    {
        return 'Situação, condição, área, município e o polígono do imóvel no Cadastro Ambiental Rural, pelo número do CAR.';
    }

    public function descricao(): array
    {
        return [
            'Responde "este CAR existe, em que situação está e onde fica o imóvel": situação do cadastro '
                .'(ativo, pendente, suspenso, cancelado), condição da análise, área em hectares, módulos '
                .'fiscais, município e UF.',
            'Devolve também o polígono do imóvel em GeoJSON (SIRGAS 2000), pronto para mapa ou cruzamento '
                .'geográfico.',
            'Leitura direta da base pública do SICAR. O preço cobre a operação e o arquivamento.',
        ];
    }

    public function integravel(): bool
    {
        return app(\App\Services\Consultas\FonteRegistry::class)->get('car_imovel')?->provider() === 'sicar_wfs';
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF ou CNPJ a quem a consulta fica associada no seu cadastro (o titular ou o interessado). '
                    .'Não é enviado ao SICAR: a base pública não tem titular.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'car',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Número de inscrição do imóvel no CAR, como no recibo do SICAR (UF-código do município-código do imóvel). '
                    .'Com ou sem os pontos.',
                'exemplo' => 'MG-3103405-4266.D811.310B.4471.B6F1.8330.051D.1255',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Obrigatória (mínimo 10 caracteres) quando `cpf_cnpj` é um CPF que ainda não está no seu cadastro.',
                'exemplo' => 'Due diligence ambiental de imóvel rural',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO` ou `NAO_ENCONTRADO` (número que não existe no SICAR).'],
            ['caminho' => 'identificadores.car', 'tipo' => 'string', 'descricao' => 'Número do CAR como o SICAR o guarda, sem pontos.'],
            ['caminho' => 'dados.status_cadastro', 'tipo' => 'string', 'descricao' => 'Situação do cadastro: Ativo, Pendente, Suspenso ou Cancelado. É do CADASTRO, não regularidade ambiental do titular.'],
            ['caminho' => 'dados.condicao_cadastro', 'tipo' => 'string', 'descricao' => 'Fase da análise pelo órgão estadual (ex.: "Aguardando análise").'],
            ['caminho' => 'dados.area', 'tipo' => 'number', 'descricao' => 'Área declarada, em hectares.'],
            ['caminho' => 'dados.modulos_fiscais', 'tipo' => 'number', 'descricao' => 'Área em módulos fiscais do município.'],
            ['caminho' => 'dados.tipo', 'tipo' => 'string', 'descricao' => 'Imóvel Rural, Assentamento de Reforma Agrária ou Território de Povos e Comunidades Tradicionais.'],
            ['caminho' => 'dados.municipio', 'tipo' => 'string', 'descricao' => 'Município do imóvel.'],
            ['caminho' => 'dados.uf', 'tipo' => 'string', 'descricao' => 'UF do imóvel.'],
            ['caminho' => 'dados.criacao_data', 'tipo' => 'string', 'descricao' => 'Data de criação do registro no SICAR (dd/mm/aaaa).'],
            ['caminho' => 'dados.atualizacao_data', 'tipo' => 'string', 'descricao' => 'Data da última atualização no SICAR (dd/mm/aaaa).'],
            ['caminho' => 'dados.coordenadas_total', 'tipo' => 'integer', 'descricao' => 'Quantidade de vértices do polígono.'],
            ['caminho' => 'geometria', 'tipo' => 'object', 'descricao' => 'Polígono GeoJSON (`MultiPolygon`, SIRGAS 2000 / EPSG:4674). Ausente em imóvel com mais de 5.000 vértices.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando consultamos a origem, em ISO-8601.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '12345678000190', 'car' => 'MG-3103405-4266.D811.310B.4471.B6F1.8330.051D.1255'];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['car' => 'MG-3103405-4266D811310B4471B6F18330051D1255'],
            'dados' => [
                'municipio' => 'Araçuaí',
                'uf' => 'MG',
                'area' => 684.5179,
                'modulos_fiscais' => 10.531,
                'tipo' => 'Imóvel Rural',
                'status_cadastro' => 'Ativo',
                'condicao_cadastro' => 'Aguardando análise',
                'criacao_data' => '27/12/2022',
                'atualizacao_data' => '31/12/2022',
                'coordenadas_total' => 106,
            ],
            'geometria' => [
                'type' => 'MultiPolygon',
                'coordinates' => [[[[-41.92761259, -16.66711086], [-41.92670082, -16.66797392], [-41.92761259, -16.66711086]]]],
            ],
            'mensagem' => 'Imóvel localizado no Cadastro Ambiental Rural.',
            'consultado_em' => '2026-10-20T13:43:38-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'A busca é pelo número do CAR, nunca pelo CPF/CNPJ',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A base pública do SICAR não tem titular, CPF nem CNPJ. Sem o número do CAR (recibo de '
                        .'inscrição) não há como localizar o imóvel; a consulta sem `car` não é executada nem cobrada.',
                ],
            ],
            [
                'titulo' => 'Situação do cadastro não é regularidade ambiental',
                'nivel' => 'atencao',
                'paragrafos' => [
                    '"Ativo" diz que o cadastro existe e está vigente. Reserva Legal, APP e passivo ambiental '
                        .'estão no demonstrativo do CAR, que é outra consulta.',
                ],
            ],
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'info',
                'paragrafos' => [
                    'O SICAR não emite documento por esta via. O que volta é a leitura estruturada da base '
                        .'pública, com a data em que foi feita, e um comprovante nosso da consulta.',
                ],
            ],
        ];
    }
}
