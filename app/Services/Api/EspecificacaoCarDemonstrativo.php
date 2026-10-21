<?php

namespace App\Services\Api;

/**
 * CAR — demonstrativo da situação do imóvel: Reserva Legal, APP, uso restrito e passivo.
 *
 * Operação NOSSA desde 2026-10-20: consulta pública do `car.gov.br` com reCAPTCHA v2 comprado por
 * nós (`SicarDemonstrativoProvider`). `integravel()` lê o provider da fonte: se ela voltar para a
 * revenda por env, a porta fecha junto. Contrato: `docs/provedores/sicar/README.md`.
 */
class EspecificacaoCarDemonstrativo extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'car-demonstrativo';
    }

    public function chaveFonte(): ?string
    {
        return 'car_demonstrativo';
    }

    public function nome(): string
    {
        return 'CAR — demonstrativo (Reserva Legal e APP)';
    }

    public function resumo(): string
    {
        return 'Reserva Legal, APP, uso restrito, cobertura do solo e passivo ambiental declarados no CAR, pelo número do CAR.';
    }

    public function descricao(): array
    {
        return [
            'Responde "a Reserva Legal deste imóvel está regular e quanto há de APP": a pergunta que trava '
                .'compra de fazenda, crédito rural e due diligence ambiental.',
            'Traz situação e condição do cadastro, áreas de Reserva Legal (declarada, proposta, averbada), '
                .'APP, uso restrito, cobertura do solo e o passivo ou excedente de Reserva Legal.',
            'Leitura do demonstrativo público do SICAR. O preço cobre a operação e o arquivamento.',
        ];
    }

    public function integravel(): bool
    {
        $provider = app(\App\Services\Consultas\FonteRegistry::class)->get('car_demonstrativo')?->provider();

        return $provider !== null && $provider !== 'infosimples';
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
                    .'Não é enviado ao SICAR.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'car',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Número de inscrição do imóvel no CAR, como no recibo do SICAR. Com ou sem os pontos.',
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
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO` ou `NAO_ENCONTRADO`.'],
            ['caminho' => 'identificadores.car', 'tipo' => 'string', 'descricao' => 'Número do CAR consultado.'],
            ['caminho' => 'dados.situacao', 'tipo' => 'string', 'descricao' => 'Situação do cadastro (Ativo, Pendente, Suspenso, Cancelado).'],
            ['caminho' => 'dados.condicao_cadastro', 'tipo' => 'string', 'descricao' => 'Fase da análise pelo órgão estadual.'],
            ['caminho' => 'dados.area', 'tipo' => 'number', 'descricao' => 'Área do imóvel, em hectares.'],
            ['caminho' => 'dados.reserva_legal_situacao', 'tipo' => 'string', 'descricao' => 'Situação da Reserva Legal (ex.: não analisada, aprovada).'],
            ['caminho' => 'dados.reserva_legal_minima', 'tipo' => 'number', 'descricao' => 'Reserva Legal mínima exigida por lei para o imóvel, em hectares.'],
            ['caminho' => 'dados.reserva_legal_declarada', 'tipo' => 'number', 'descricao' => 'Reserva Legal declarada, em hectares.'],
            ['caminho' => 'dados.area_preservacao_permanente', 'tipo' => 'number', 'descricao' => 'APP, em hectares.'],
            ['caminho' => 'dados.area_uso_restrito', 'tipo' => 'number', 'descricao' => 'Área de uso restrito, em hectares.'],
            ['caminho' => 'dados.passivo_reserva_legal', 'tipo' => 'number', 'descricao' => 'Positivo = excedente de vegetação; negativo = passivo (déficit) de Reserva Legal, em hectares. Convenção do SICAR.'],
            ['caminho' => 'dados.sobreposicao_terra_indigena', 'tipo' => 'number', 'descricao' => 'Área sobreposta a terra indígena, em hectares. Também `sobreposicao_unidade_conservacao`, `sobreposicao_assentamento` e `sobreposicao_outros_imoveis`.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase descritiva, nunca veredito de regularidade.'],
            ['caminho' => 'documento_url', 'tipo' => 'string', 'descricao' => 'PDF oficial do SICAR ("Demonstrativo da Situação das Informações Declaradas no CAR"). Se a origem não o gerar, é o comprovante da OficialData (`comprovante_sintetico: true`).'],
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
            // Demonstrativo real de Araçuaí/MG, colhido em 2026-10-20.
            'dados' => [
                'situacao' => 'Ativo',
                'condicao_cadastro' => 'Aguardando análise',
                'area' => 684.5179,
                'modulos_fiscais' => 10.531,
                'municipio' => 'Araçuaí',
                'uf' => 'MG',
                'registro_data' => '26/03/2021',
                'retificacao_data' => '27/12/2022',
                'area_preservacao_permanente' => 0.0,
                'area_uso_restrito' => 0.0,
                'reserva_legal_situacao' => 'Não Analisada',
                'reserva_legal_minima' => 135.9059,
                'reserva_legal_declarada' => 0.0,
                'passivo_reserva_legal' => -135.9059,
                'solo_area_nativa' => 0.0,
                'solo_servidao_administrativa' => 4.988470975401066,
                'sobreposicao_outros_imoveis' => 5.5878,
                'sobreposicao_terra_indigena' => 0.0,
            ],
            'mensagem' => 'Situação do cadastro: Ativo. Condição: Aguardando análise.',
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
                    'Sem o número do CAR (recibo de inscrição) não há como localizar o imóvel; a consulta sem `car` '
                        .'não é executada nem cobrada.',
                ],
            ],
            [
                'titulo' => 'Tempo: a origem exige reCAPTCHA',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Cada consulta resolve um reCAPTCHA no site do SICAR antes de ler o demonstrativo. Na medição '
                        .'de 20/10/2026 o desafio levou 95 s; o PDF oficial pede um segundo desafio e ~20 s de geração. Conte com 1 a 3 minutos. '
                        .'A chamada é assíncrona: acompanhe pelo protocolo ou pelo webhook.',
                ],
            ],
            [
                'titulo' => 'Números declarados, não laudo',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'As áreas são as que o SICAR publica para o cadastro, sem soma ou derivação nossa. Enquanto a '
                        .'condição for "Aguardando análise", são declaração do proprietário, não aprovação do órgão.',
                ],
            ],
        ];
    }
}
